<?php

declare(strict_types=1);

require_once __DIR__ . '/SingleRequestHttpTest.php';

use ForumRewrite\Host\SavedWaitPage;
use ForumRewrite\Host\WaitPageContent;
use ForumRewrite\Host\WaitProgress;

/** The wait page saved in the site's layout, filled in while the read model is unavailable. */
final class SavedWaitPageTest
{
    public function testFillReplacesEverySlotAndAddsTheReloadScript(): void
    {
        $shell = '<html><head><title>' . SavedWaitPage::TITLE_SLOT . ' - Site</title></head><body><section data-v3-wait-format="' . SavedWaitPage::FORMAT . '">'
            . '<h1><!--v3-wait:heading--></h1><p><!--v3-wait:message--></p><!--v3-wait:progress--><!--v3-wait:details--><!--v3-wait:links--></section></body></html>';
        assertTrue(SavedWaitPage::usable($shell));

        $html = SavedWaitPage::fill($shell, WaitPageContent::forState('updating', [], new WaitProgress('index posts', 5, 10, 30, 90)), '<script>reload()</script>');

        assertStringContains('<title>Updating the site - Site</title>', $html);
        assertStringContains('<h1>Updating the site</h1>', $html);
        assertStringContains('Index posts: 5 of 10', $html);
        assertStringContains('<script>reload()</script></head>', $html);
        assertStringNotContains('<!--v3-wait:', $html);
        assertStringNotContains(SavedWaitPage::TITLE_SLOT, $html);
    }

    /** The layer links in a saved page lead back to the page asked for, not the CLI-only render route (a 404). */
    public function testLinksBackToTheRenderRouteLeadToThePageAskedFor(): void
    {
        $shell = '<html><head><title>' . SavedWaitPage::TITLE_SLOT . '</title></head><body>'
            . '<a href="/layer?toggle=advanced&amp;return=%2Finternal%2Fwait-page">π</a>'
            . '<a href="/layer?beginner=0&amp;return=%2Finternal%2Fwait-page">x</a>'
            . '<a href="/internal/wait-page" data-layer-reload>Reload</a>'
            . '<section data-v3-wait-format="' . SavedWaitPage::FORMAT . '"><!--v3-wait:heading--><!--v3-wait:message--><!--v3-wait:progress--><!--v3-wait:details--><!--v3-wait:links--></section></body></html>';
        $busy = WaitPageContent::forState('busy');

        $html = SavedWaitPage::fill($shell, $busy, '', '/threads/thread-1');
        assertStringNotContains('/internal/wait-page', $html);
        assertStringNotContains('%2Finternal%2Fwait-page', $html);
        assertStringContains('/layer?toggle=advanced&amp;return=%2Fthreads%2Fthread-1', $html);
        assertStringContains('/layer?beginner=0&amp;return=%2Fthreads%2Fthread-1', $html);
        assertStringContains('<a href="/threads/thread-1" data-layer-reload>', $html);

        foreach (['', '//evil.example/', SavedWaitPage::RENDER_ROUTE] as $unsafe) {
            $html = SavedWaitPage::fill($shell, $busy, '', $unsafe);
            assertStringContains('return=%2F"', $html, 'falls back to the home page for ' . var_export($unsafe, true));
            assertStringContains('<a href="/" data-layer-reload>', $html);
        }
        $html = SavedWaitPage::fill($shell, $busy, '', '/tags/"x"');
        assertStringContains('<a href="/tags/&quot;x&quot;" data-layer-reload>', $html);
    }

    public function testAPageFromAnotherFormatOrMissingASlotIsNotUsed(): void
    {
        $root = sys_get_temp_dir() . '/v3-saved-wait-' . bin2hex(random_bytes(4));
        mkdir($root);
        try {
            $page = new SavedWaitPage($root, $root);
            assertSame(null, $page->load());
            mkdir($page->directory, 0777, true);
            file_put_contents($page->pagePath(), '<head></head>' . SavedWaitPage::TITLE_SLOT . '<section data-v3-wait-format="0"><!--v3-wait:heading--></section>');
            assertSame(null, $page->load(), 'older format');
            $threw = false;
            try {
                $page->save('<head></head><p>no slots</p>');
            } catch (RuntimeException) {
                $threw = true;
            }
            assertTrue($threw, 'a page without its slots is never saved');
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    /** Rendered signed out through the real layout; served, filled, while the read model is locked. */
    public function testARefreshedPageIsServedInTheSiteLayoutWhileBusy(): void
    {
        [$server, $repo, $db, $root] = SingleRequestHttpTest::server();
        $checkout = new SavedWaitPage(dirname(__DIR__), $repo);
        try {
            [$headers] = self::get($server, SavedWaitPage::RENDER_ROUTE);
            assertStringContains('404', $headers[0]);

            putenv('FORUM_STATIC_HTML_ROOT=' . $root . '/static');
            putenv('FORUM_APPROVED_MEMBERS_ONLY=false');
            putenv('FORUM_LAYERED_INTERFACE_ENABLED=true');
            $checkout->refresh($repo, $db, $root . '/artifacts');
            $html = $checkout->load();
            assertTrue($html !== null, 'refresh saved a usable page');
            assertStringContains('href="' . SavedWaitPage::RENDER_ROUTE . '" data-layer-reload', (string) $html, 'the saved copy links back to the render route');
            assertStringContains('class="site-header', (string) $html);
            assertStringContains('data-v3-wait-format="' . SavedWaitPage::FORMAT . '"', (string) $html);

            $served = new SavedWaitPage($root, $repo);
            mkdir($served->directory, 0777, true);
            copy($checkout->pagePath(), $served->pagePath());

            $holder = new PDO('sqlite:' . $db);
            $holder->exec('BEGIN EXCLUSIVE');
            try {
                [$headers, $body] = self::get($server, '/threads/');
            } finally {
                $holder->exec('ROLLBACK');
                $holder = null;
            }
            assertStringContains('503', $headers[0]);
            assertStringContains('class="site-header', $body);
            assertStringContains('v3-wait-retry', $body);
            assertStringNotContains('<!--v3-wait:', $body);
            assertStringNotContains(SavedWaitPage::TITLE_SLOT, $body);
            assertStringNotContains(SavedWaitPage::RENDER_ROUTE, $body, 'no link leads to the CLI-only render route');
            assertStringNotContains(rawurlencode(SavedWaitPage::RENDER_ROUTE), $body);
            assertStringContains('href="/threads/" data-layer-reload', $body, 'Reload leads to the page asked for');

            // A page saved by older code links older stylesheets; their old addresses still lead to the current file.
            assertTrue(preg_match('#/assets/site\.([a-f0-9]{12})\.css#', $body, $match) === 1, 'the saved page links the fingerprinted stylesheet');
            $stale = str_replace($match[1], strrev($match[1]), $match[0]);
            $context = stream_context_create(['http' => ['method' => 'GET', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 40]]);
            file_get_contents($server->url . $stale, false, $context);
            assertStringContains('30', $http_response_header[0]);
            assertTrue(in_array('Location: ' . $match[0], $http_response_header, true), 'a stale stylesheet address redirects to the current one');
        } finally {
            putenv('FORUM_STATIC_HTML_ROOT');
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
            putenv('FORUM_LAYERED_INTERFACE_ENABLED');
            exec('rm -rf ' . escapeshellarg($checkout->directory));
            $server->close();
        }
    }

    /** @return array{0: list<string>, 1: string} */
    private static function get(FrontendTestServer $server, string $path): array
    {
        $context = stream_context_create(['http' => ['method' => 'GET', 'ignore_errors' => true, 'timeout' => 40]]);
        $body = (string) file_get_contents($server->url . $path, false, $context);

        return [$http_response_header, $body];
    }
}
