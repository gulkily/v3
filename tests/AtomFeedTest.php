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
