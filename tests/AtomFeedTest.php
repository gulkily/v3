<?php

declare(strict_types=1);

use ForumRewrite\Http\AtomFeed;

require __DIR__ . '/../autoload.php';

final class AtomFeedTest
{
    public function testBothFeedAddressesAreFeedRequests(): void
    {
        assertSame(true, AtomFeed::requested(['format' => 'atom']));
        assertSame(true, AtomFeed::requested(['format' => 'rss']));
        assertSame(false, AtomFeed::requested(['format' => 'json']));
        assertSame(false, AtomFeed::requested([]));
        assertSame('/threads/t-1?format=atom', AtomFeed::address('/threads/t-1'));
        assertSame('/activity/?view=all&format=atom', AtomFeed::address('/activity/?view=all'));
    }

    public function testExcerptIsTheFirstWordsOnOneLine(): void
    {
        assertSame('12:27 AM: Gerrys Landing Road.', AtomFeed::excerpt("12:27 AM: Gerrys Landing Road.\n\n#drivelog\n"));
        assertSame('Short and sweet', AtomFeed::excerpt("  Short\n and   sweet  "));
        $long = AtomFeed::excerpt('A complaint about Apple Maps: it does not show this fork clearly at all, which is a problem');
        assertSame(true, mb_strlen($long) <= 61);
        assertSame(true, str_ends_with($long, '…'));
        assertSame(false, str_contains($long, '  '));
        assertSame('', AtomFeed::excerpt("#zen #meme\n"));
    }

    public function testPostTextShowsALocationLineAsThePageDoes(): void
    {
        $body = "12:26 AM: on Memorial Drive.\n\n#drivelog\n\nPost-Location: 42.3675 -71.1140";
        assertSame("12:26 AM: on Memorial Drive.\n\n#drivelog\n\nLocation: 42.3675° N, 71.1140° W", AtomFeed::postText($body, true));
        assertSame($body, AtomFeed::postText($body, false));
        assertSame('No location here.', AtomFeed::postText("No location here.\n", true));
        assertSame('12:26 AM: on Memorial Drive.', AtomFeed::excerpt($body));
    }

    public function testRepeatPollsAreAnsweredFromTheEtagOrTheDate(): void
    {
        $xml = AtomFeed::feed('T', '/x?format=atom', '/x', [], ['2026-12-12T05:31:21Z']);
        assertSame(strtotime('2026-12-12T05:31:21Z'), AtomFeed::lastModified($xml));
        $saved = array_intersect_key($_SERVER, ['HTTP_IF_NONE_MATCH' => true, 'HTTP_IF_MODIFIED_SINCE' => true]);
        try {
            unset($_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE']);
            assertSame(false, AtomFeed::unchangedFor($xml, '"abc"'));
            $_SERVER['HTTP_IF_NONE_MATCH'] = '"zzz", "abc"';
            assertSame(true, AtomFeed::unchangedFor($xml, '"abc"'));
            $_SERVER['HTTP_IF_NONE_MATCH'] = '"old"';
            $_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'Sat, 12 Dec 2026 06:00:00 GMT';
            assertSame(false, AtomFeed::unchangedFor($xml, '"abc"'), 'a stale ETag wins over the date');
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
            assertSame(true, AtomFeed::unchangedFor($xml, '"abc"'));
            $_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'Sat, 12 Dec 2026 05:00:00 GMT';
            assertSame(false, AtomFeed::unchangedFor($xml, '"abc"'));
        } finally {
            unset($_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE']);
            $_SERVER = $saved + $_SERVER;
        }
    }

    public function testFeedsCarryTheirNewestHundredEntriesNewestFirst(): void
    {
        $root = sys_get_temp_dir() . '/atom-feed-limit-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $posts = $root . '/repo/records/posts/';
        for ($i = 1; $i <= 105; $i++) {
            $n = sprintf('%03d', $i);
            $time = gmdate('Y-m-d\TH:i:s\Z', strtotime('2026-06-01T00:00:00Z') + $i * 60);
            file_put_contents($posts . "reply-many-{$n}.txt", "Post-ID: reply-many-{$n}\nCreated-At: {$time}\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\n\nReply number {$n}.\n");
            file_put_contents($posts . "root-many-{$n}.txt", "Post-ID: root-many-{$n}\nCreated-At: {$time}\nBoard-Tags: general\nSubject: Thread {$n}\n\nThread number {$n}.\n");
        }
        try {
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            $render = static function (string $path) use ($root): \SimpleXMLElement {
                ob_start();
                (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', $path);
                $xml = simplexml_load_string((string) ob_get_clean());
                assertSame(true, $xml !== false, $path);
                return $xml;
            };
            $thread = $render('/threads/root-001?format=atom');
            assertSame(AtomFeed::ENTRY_LIMIT, count($thread->entry));
            assertSame('guest: Reply number 105.', (string) $thread->entry[0]->title);
            assertSame('guest: Reply number 006.', (string) $thread->entry[99]->title);
            $board = $render('/?format=atom');
            assertSame(AtomFeed::ENTRY_LIMIT, count($board->entry));
            assertSame('Thread 105', (string) $board->entry[0]->title);
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testEntriesEscapeTextAndCarryTagUriIds(): void
    {
        $entry = AtomFeed::entry('a < b & "c"', '/threads/t-1#post-r-1', 'post/r-1', "x <y>\n", '2026-12-12T05:31:21Z', 'claude-ilya-agent');
        $xml = simplexml_load_string('<feed xmlns="http://www.w3.org/2005/Atom">' . $entry . '</feed>');
        assertSame(true, $xml !== false);
        assertSame('a < b & "c"', (string) $xml->entry->title);
        assertSame("x <y>\n", (string) $xml->entry->content);
        assertSame('2026-12-12T05:31:21+00:00', (string) $xml->entry->updated);
        assertSame('claude-ilya-agent', (string) $xml->entry->author->name);
        assertSame(true, str_starts_with((string) $xml->entry->id, 'tag:'));
        assertSame(true, str_ends_with((string) $xml->entry->id, ',2026-12-12:post/r-1'));
    }
}
