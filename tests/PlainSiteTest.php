<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ProfilePresentationContent;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\LocalRepositoryBootstrap;

require __DIR__ . '/../autoload.php';

/**
 * A new install with no FORUM_SITE_ID is the plain site: its pages, manifest, busy page and
 * push titles carry no ZenMemes branding.
 */
final class PlainSiteTest
{
    private const BRAND = '/zen ?memes/i';

    public function testAFreshInstallShowsNoZenMemesBranding(): void
    {
        putenv('FORUM_SITE_ID');
        $application = $this->freshInstall();
        $pages = ['/', '/threads/', '/threads/root-001', '/recent/', '/about/', '/tools/', '/tools/preferences/', '/docs/', '/agent/', '/agent/start/', '/users/', '/calendar/', '/llms.txt', '/skill.md', '/api/', '/manifest.webmanifest'];
        foreach ($pages as $path) {
            $html = $this->render($application, $path);
            assertTrue($html !== '', $path . ' rendered nothing');
            // /docs/ lists the repository's own plan folders, whose names can mention ZenMemes
            // (calendar_test_zenmemes_zone). That is the codebase's history, not site branding.
            $html = preg_replace('#<a href="/docs/\?folder=docs%2Fplans%2F[^"]*">.*?</a>#s', '', $html) ?? $html;
            if (preg_match(self::BRAND, $html, $match, PREG_OFFSET_CAPTURE) === 1) {
                throw new RuntimeException($path . ' names ZenMemes: …' . substr($html, max(0, $match[0][1] - 60), 140) . '…');
            }
        }

        // About is the short, unbranded variant: none of ZenMemes' own About copy.
        $about = $this->render($application, '/about/');
        assertStringContains('This is a discussion board.', $about);
        foreach (['extraordinary people', 'durable local internet', 'continuous social graph'] as $zenmemesCopy) {
            assertStringNotContains($zenmemesCopy, $about);
        }

        $board = $this->render($application, '/');
        assertStringContains('href="/assets/favicon-plain', $board);
        assertStringNotContains('apple-touch-icon', $board);
        assertStringNotContains('class="zen-strip"', $board);
        assertStringContains('data-auto-light-theme="light" data-auto-dark-theme="dark"', $board);
    }

    public function testBusyCopyAndPushTitlesNameTheActiveSite(): void
    {
        putenv('FORUM_SITE_ID');
        $plain = SiteProfileRegistry::active();
        assertSame('Temporarily Busy', ProfilePresentationContent::busy($plain)['heading']);
        assertSame('Plain', \ForumRewrite\Http\PushApiController::testPayload()['title']);
        assertSame('Plain', \ForumRewrite\Push\PushNotifier::overflowPayload([['kind' => 'dm', 'actor' => 'a']])['title']);

        putenv('FORUM_SITE_ID=zenmemes');
        try {
            assertSame('Meme Oven Is Busy', ProfilePresentationContent::busy(SiteProfileRegistry::active())['heading']);
            assertSame('ZenMemes', \ForumRewrite\Http\PushApiController::testPayload()['title']);
        } finally {
            putenv('FORUM_SITE_ID');
        }
    }

    private function freshInstall(): Application
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-plain-site-' . bin2hex(random_bytes(6));
        LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__), $root . '/repository');
        (new ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new CanonicalRecordRepository($root . '/repository')))->rebuild();

        return new Application(dirname(__DIR__), $root . '/repository', $root . '/read.sqlite3');
    }

    private function render(Application $application, string $requestUri): string
    {
        $_SERVER['HTTP_HOST'] = 'localhost';
        ob_start();
        $application->handle('GET', $requestUri);

        return (string) ob_get_clean();
    }
}
