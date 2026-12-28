<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Support\PostLocation;
use ForumRewrite\Support\ThreadTitle;
use ForumRewrite\View\MediaEmbedRenderer;

/** post_location: a Post-Location line puts a location on any post. */
final class PostLocationTest
{
    public function testOnlyAWholeValidLineCountsAndOnlyTheFirst(): void
    {
        $body = "On I-84 east.\n\nPost-Location: 41.80296 -72.54595\nPost-Location: 1.0 2.0\n";
        $location = PostLocation::fromBody($body);
        assertSame('41.80296 -72.54595', $location['value']);
        assertSame('41.8030° N, 72.5460° W', $location['display']);
        assertSame("On I-84 east.\n\nPost-Location: 1.0 2.0\n", PostLocation::withoutLine($body));

        foreach ([
            'Use a Post-Location: 41.8 -72.5 line.',   // not the whole line
            'Post-Location: 41.8,-72.5',               // not the format
            'Post-Location: 95.0 -72.5',               // out of range
            'Post-Location: Vernon, CT',               // a place name
            'post-location: 41.8 -72.5',               // case matters, as for Photo- lines
        ] as $text) {
            assertSame(null, PostLocation::fromBody($text), $text);
        }
        assertSame('Post-Location: 41.80296 -72.54595', PostLocation::line('41.80296, -72.54595'));
        assertSame(null, PostLocation::line('north of Hartford'));
    }

    public function testShownUnderThePostWhileTheFlagIsOn(): void
    {
        $body = "Passing Vernon.\nPost-Location: 41.80296 -72.54595";
        $old = MediaEmbedRenderer::$postLocationEnabled;
        try {
            MediaEmbedRenderer::$postLocationEnabled = true;
            $html = (new MediaEmbedRenderer())->render($body, false);
            assertStringContains('Passing Vernon.', $html);
            assertStringContains('<span class="post-location" data-post-location="41.80296 -72.54595"><span class="meta">Location</span> <span>41.8030° N, 72.5460° W</span></span>', $html);
            assertSame(false, str_contains($html, 'Post-Location:'));
            // Markdown posts get the same line under their content.
            assertStringContains('class="post-location"', (new MediaEmbedRenderer())->render($body, false, false, false, true));

            MediaEmbedRenderer::$postLocationEnabled = false;
            $plain = (new MediaEmbedRenderer())->render($body, false);
            assertStringContains('Post-Location: 41.80296 -72.54595', $plain);
            assertSame(false, str_contains($plain, 'post-location'));
        } finally {
            MediaEmbedRenderer::$postLocationEnabled = $old;
        }
    }

    public function testTitlesAndExcerptsLeaveTheLineOut(): void
    {
        assertSame('Passing Vernon.', ThreadTitle::displayTitle('', "Passing Vernon.\nPost-Location: 41.80296 -72.54595", 'thread-1', 80));
        assertSame('thread-1', ThreadTitle::displayTitle('', 'Post-Location: 41.80296 -72.54595', 'thread-1', 80));
    }

    public function testQuillLocationOptionWritesTheSameLine(): void
    {
        $script = 'import importlib.util,sys; s=importlib.util.spec_from_file_location("q", sys.argv[1]); q=importlib.util.module_from_spec(s); s.loader.exec_module(q);'
            . ' print(q.location_line("41.80296, -72.54595")); print(q.location_line("north of Hartford"))';
        exec('python3 -c ' . escapeshellarg($script) . ' ' . escapeshellarg(dirname(__DIR__) . '/public/quill.py') . ' 2>&1', $output, $code);
        assertSame(0, $code);
        assertSame(['Post-Location: 41.80296 -72.54595', 'None'], $output);
    }

    public function testFeedsShowTheLocationAsThePageDoes(): void
    {
        $root = sys_get_temp_dir() . '/post-location-feed-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $reply = $root . '/repo/records/posts/reply-001.txt';
        file_put_contents($reply, rtrim((string) file_get_contents($reply)) . "\nPost-Location: 42.3675 -71.1140\n");
        $old = getenv('FORUM_POST_LOCATION_ENABLED');
        $feed = static function () use ($root): string {
            @unlink($root . '/read.sqlite3');
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/threads/root-001?format=atom');
            return (string) ob_get_clean();
        };
        try {
            putenv('FORUM_POST_LOCATION_ENABLED=true');
            $xml = simplexml_load_string($feed());
            $content = (string) $xml->entry[0]->content;
            assertStringContains("\n\nLocation: 42.3675° N, 71.1140° W", $content);
            assertSame(false, str_contains($content, 'Post-Location:'));
            assertSame(false, str_contains((string) $xml->entry[0]->title, 'Location'));
            putenv('FORUM_POST_LOCATION_ENABLED=false');
            $content = (string) simplexml_load_string($feed())->entry[0]->content;
            assertStringContains('Post-Location: 42.3675 -71.1140', $content);
        } finally {
            putenv($old === false ? 'FORUM_POST_LOCATION_ENABLED' : 'FORUM_POST_LOCATION_ENABLED=' . $old);
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testComposerOffersAddLocationWhileTheFlagIsOn(): void
    {
        $root = sys_get_temp_dir() . '/post-location-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $old = getenv('FORUM_POST_LOCATION_ENABLED');
        $guestKeys = getenv('FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED');
        $page = static function () use ($root): string {
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/threads/');
            return (string) ob_get_clean();
        };
        try {
            putenv('FORUM_POST_LOCATION_ENABLED=true');
            $html = $page();
            assertStringContains('class="post-location-add"', $html);
            assertStringContains('post_location_compose', $html);
            // Without automatic guest keys the board loads signing on demand, and still needs this script.
            putenv('FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED=false');
            $html = $page();
            putenv($guestKeys === false ? 'FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED' : 'FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED=' . $guestKeys);
            assertStringContains('lazy_compose_signing', $html);
            assertStringContains('post_location_compose', $html);
            putenv('FORUM_POST_LOCATION_ENABLED=false');
            assertSame(false, str_contains($page(), 'post-location-add'));
        } finally {
            putenv($old === false ? 'FORUM_POST_LOCATION_ENABLED' : 'FORUM_POST_LOCATION_ENABLED=' . $old);
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
