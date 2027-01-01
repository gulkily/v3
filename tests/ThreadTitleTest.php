<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Support\ThreadTitle;
use ForumRewrite\Images\ImageReference;

final class ThreadTitleTest
{
    public function testTikTokKeepsItsLinkAsTitleButRequestsTitleBackfill(): void
    {
        $url = 'https://www.tiktok.com/@scout2015/video/6718335390845095173';
        assertSame($url, ThreadTitle::displayTitle('', $url, 'thread-1', 80, true));
        assertSame('tiktok', ThreadTitle::bareMediaEmbedMatch('', $url)['provider']);
    }

    public function testSpotifyShowsItsLinkUntilTheFetchedTitleIsBackfilled(): void
    {
        foreach (['track', 'album', 'playlist'] as $kind) {
            $url = 'https://open.spotify.com/' . $kind . '/11dFghVXANMlKmJXsNCbNl';
            assertSame($url, ThreadTitle::displayTitle('', $url, 'thread-1', 80, true));
            assertSame('spotify', ThreadTitle::bareMediaEmbedMatch('', $url)['provider']);
            assertSame('My album', ThreadTitle::displayTitle('My album', $url, 'thread-1', 80, true));
        }
    }

    public function testFirstLineTitlesNeedTheFlagAndALinkOnItsOwnFirstLine(): void
    {
        $link = 'https://www.youtube.com/watch?v=mNLeVUCLrLo';
        $withNote = $link . "\nthis one goes hard";
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', $withNote));
        assertSame('youtube', ThreadTitle::bareMediaEmbedMatch('', $withNote, true)['provider']);
        assertSame('soundcloud', ThreadTitle::bareMediaEmbedMatch('', "https://soundcloud.com/forss/flickermood  \n\nnote", true)['provider']);
        assertSame('youtube', ThreadTitle::bareMediaEmbedMatch('', $link, true)['provider'], 'a bare link still matches with the flag on');
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', 'listen: ' . $withNote, true), 'text before the link');
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', $link . ' this one goes hard', true), 'text on the same line');
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', $withNote . "\nhttps://open.spotify.com/track/11dFghVXANMlKmJXsNCbNl", true), 'a second embed');
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('Set by hand', $withNote, true));
        // Display titles don't depend on the flag: text after the link reads as today.
        assertSame(false, ThreadTitle::displayTitle('', $withNote, 'thread-1', 80, true) === 'Untitled');
    }

    public function testHashtagOnlyFirstLineGivesWayToTheNextLine(): void
    {
        // PF-20261104-F76: a first line of only hashtags is skipped when more text follows.
        assertSame('Calendar week view please', ThreadTitle::displayTitle('', "#meta #feature-request\nCalendar week view please", 'thread-1'));
        assertSame('Second line third', ThreadTitle::displayTitle('', "\n  #meta  \r\n\nSecond line\nthird", 'thread-1'));
        assertSame('#meta #issue', ThreadTitle::displayTitle('', "#meta #issue\n\n", 'thread-1'), 'nothing follows, so the tags stay');
        assertSame('Set by hand', ThreadTitle::displayTitle('Set by hand', "#meta\nbody", 'thread-1'));
        assertSame('note about #meta here more', ThreadTitle::displayTitle('', "note about #meta here\nmore", 'thread-1'), 'a hashtag mid-line is text');
        assertSame('#meta see this more', ThreadTitle::displayTitle('', "#meta see this\nmore", 'thread-1'), 'a line with words is not a tag line');
        assertSame('Body text #meta', ThreadTitle::displayTitle('', "Body text\n#meta", 'thread-1'), 'a closing tag line is unchanged');
        assertSame('Only the first #b', ThreadTitle::displayTitle('', "#a\nOnly the first\n#b", 'thread-1'));
        $image = ImageReference::line(['sha256' => str_repeat('a', 64), 'type' => 'png', 'bytes' => 100, 'width' => 20, 'height' => 10, 'description' => '']);
        assertSame('Caption', ThreadTitle::displayTitle('', "#meme\n$image\nCaption", 'thread-1'));
        assertSame('#meme', ThreadTitle::displayTitle('', "#meme\n$image", 'thread-1'), 'a tagged image keeps its tags as title, as before');
    }

    public function testShortsRemainEligibleForExistingTitleBackfill(): void
    {
        $url = 'https://youtube.com/shorts/M7lc1UVf-VE';
        assertSame('Untitled', ThreadTitle::displayTitle('', $url, 'thread-1', 80, true));
        assertSame('youtube', ThreadTitle::bareMediaEmbedMatch('', $url)['provider']);
        assertSame('My own title', ThreadTitle::displayTitle('My own title', $url, 'thread-1', 80, true));
    }

    public function testImageOnlyTitleUsesFriendlyFallback(): void
    {
        foreach (['png', 'jpg'] as $type) {
            foreach (['', 'A photo description'] as $description) {
                $body = ImageReference::line(['sha256' => str_repeat('a', 64), 'type' => $type, 'bytes' => 100, 'width' => 20, 'height' => 10, 'description' => $description]);
                foreach ([false, true] as $mediaEnabled) {
                    assertSame('Image', ThreadTitle::displayTitle(' ', "\n$body\n\n", 'thread-1', 80, $mediaEnabled));
                }
                assertSame('My photo', ThreadTitle::displayTitle('My photo', $body, 'thread-1'));
                assertSame('Accompanying text', ThreadTitle::displayTitle('', "Accompanying text\n$body", 'thread-1'));
                assertSame('Accompanying text', ThreadTitle::displayTitle('', "$body\nAccompanying text", 'thread-1'));
            }
        }
    }

    public function testMalformedImageReferenceRemainsOrdinaryTitleText(): void
    {
        assertSame('Image-v1: invalid reference', ThreadTitle::displayTitle('', 'Image-v1: invalid reference', 'thread-1'));
    }

    public function testDisplayTitlePrefersSubject(): void
    {
        assertSame('Explicit subject', ThreadTitle::displayTitle(' Explicit subject ', 'Body text', 'thread-1'));
    }

    public function testDisplayTitleFallsBackToBodyExcerpt(): void
    {
        assertSame(
            'This is the first meaningful line of the thread body',
            ThreadTitle::displayTitle('', "  This is the first meaningful line\nof the thread body  ", 'thread-1')
        );
    }

    public function testDisplayTitleTruncatesLongBodyAtWordBoundary(): void
    {
        assertSame(
            'This body is long enough to need a deterministic title excerpt for the board...',
            ThreadTitle::displayTitle('', 'This body is long enough to need a deterministic title excerpt for the board listing and RSS output.', 'thread-1')
        );
    }

    public function testDisplayTitleFallsBackToThreadIdWhenSubjectAndBodyAreEmpty(): void
    {
        assertSame('thread-1', ThreadTitle::displayTitle('', '', 'thread-1'));
    }

    public function testDisplayTitleIgnoresBareMediaUrlWhenFlagIsOff(): void
    {
        assertSame(
            'https://www.youtube.com/watch?v=mNLeVUCLrLo',
            ThreadTitle::displayTitle('', 'https://www.youtube.com/watch?v=mNLeVUCLrLo', 'thread-1')
        );
        assertSame(
            'https://www.youtube.com/watch?v=mNLeVUCLrLo',
            ThreadTitle::displayTitle('', 'https://www.youtube.com/watch?v=mNLeVUCLrLo', 'thread-1', 80, false)
        );
    }

    public function testDisplayTitleShowsUntitledForBareMediaUrlWhenFlagIsOn(): void
    {
        assertSame(
            'Untitled',
            ThreadTitle::displayTitle('', 'https://www.youtube.com/watch?v=mNLeVUCLrLo', 'thread-1', 80, true)
        );
        assertSame(
            'Untitled',
            ThreadTitle::displayTitle('', '  https://www.instagram.com/p/Cabc123XYZ/  ', 'thread-1', 80, true)
        );
    }

    public function testDisplayTitleFlagOnLeavesOrdinaryTextExcerptUnchanged(): void
    {
        assertSame(
            'This is the first meaningful line of the thread body',
            ThreadTitle::displayTitle('', "  This is the first meaningful line\nof the thread body  ", 'thread-1', 80, true)
        );
    }

    public function testDisplayTitleFlagOnLeavesExistingSubjectUnchanged(): void
    {
        assertSame(
            'Explicit subject',
            ThreadTitle::displayTitle(' Explicit subject ', 'https://www.youtube.com/watch?v=mNLeVUCLrLo', 'thread-1', 80, true)
        );
    }

    public function testDisplayTitleFlagOnLeavesUrlWithExtraTextUnchanged(): void
    {
        assertSame(
            'https://www.youtube.com/watch?v=mNLeVUCLrLo check this out',
            ThreadTitle::displayTitle('', 'https://www.youtube.com/watch?v=mNLeVUCLrLo check this out', 'thread-1', 80, true)
        );
    }

    public function testBareMediaEmbedMatchReturnsMatchForBareUrlWithNoSubject(): void
    {
        $match = ThreadTitle::bareMediaEmbedMatch('', '  https://www.youtube.com/watch?v=mNLeVUCLrLo  ');

        assertSame('youtube', $match['provider']);
        assertSame('mNLeVUCLrLo', $match['embedId']);
        assertSame('https://www.youtube.com/watch?v=mNLeVUCLrLo', $match['url']);
    }

    public function testBareMediaEmbedMatchReturnsNullWhenSubjectIsPresent(): void
    {
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('Has a subject', 'https://www.youtube.com/watch?v=mNLeVUCLrLo'));
    }

    public function testBareMediaEmbedMatchReturnsNullWhenBodyHasExtraText(): void
    {
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', 'check this out https://www.youtube.com/watch?v=mNLeVUCLrLo'));
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', 'https://www.youtube.com/watch?v=mNLeVUCLrLo check this out'));
    }

    public function testBareMediaEmbedMatchReturnsNullForOrdinaryTextOrUnrecognizedUrl(): void
    {
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', 'Just some ordinary text.'));
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', 'https://example.com/not-a-recognized-provider'));
        assertSame(null, ThreadTitle::bareMediaEmbedMatch('', ''));
    }
}
