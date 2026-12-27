<?php

declare(strict_types=1);

use ForumRewrite\Tools\Bookmarklets;

require __DIR__ . '/../autoload.php';

/** Each bookmarklet's source file packs onto one line with its settings filled in (docs/concepts/bookmarklets.md). */
final class BookmarkletsTest
{
    public function testEverySourceFileWorksAsCopiedAndPacksForAnyOriginAndMode(): void
    {
        foreach (Bookmarklets::kinds() as $kind) {
            $file = (string) file_get_contents(dirname(__DIR__) . '/' . Bookmarklets::sourceFile($kind));
            // Copied as-is from the repository, a source posts to the default site in the same window.
            bookmarkletsAssert(str_contains($file, "\n  var ORIGIN = \"" . Bookmarklets::DEFAULT_ORIGIN . "\";\n  var MODE = \"same-window\";\n"), $kind . ' settings lines');
            foreach (Bookmarklets::MODES as $mode) {
                $line = Bookmarklets::line($kind, $mode, 'http://localhost:8080');
                bookmarkletsAssert(str_starts_with($line, 'javascript:/*localhost:8080*/(function () { var ORIGIN = "http://localhost:8080"; var MODE = "' . $mode . '";'), $kind . ' ' . $mode . ' start');
                bookmarkletsAssert(preg_match('/[\r\n]/', $line) === 0, $kind . ' one line');
                bookmarkletsAssert(!str_contains($line, 'Source of the bookmarklets'), $kind . ' header comment dropped');
                bookmarkletsAssert(str_ends_with($line, '})();'), $kind . ' end');
            }
        }
        bookmarkletsAssert(str_contains(Bookmarklets::script('selection', 'same-window'), 'var KIND = "selection";'), 'KIND setting');
        bookmarkletsAssert(str_contains(Bookmarklets::script('hn-port', 'same-window'), 'var KIND = "all";'), 'Port HN sends every comment');
        bookmarkletsAssert(str_contains(Bookmarklets::script('hn-port-top', 'same-window'), 'var KIND = "top";'), 'Port HN top setting');
        // The default-origin script is what the page receives; the page swaps exactly this line.
        bookmarkletsAssert(substr_count(Bookmarklets::script('hn-port', 'new-window'), 'var ORIGIN = "https://zenmemes.com";') === 1, 'default origin line');
        // An origin can't break out of its string.
        bookmarkletsAssert(str_contains(Bookmarklets::script('tweet', 'same-window', "https://x\";alert(1);//"), 'var ORIGIN = "https://x\";alert(1);//";'), 'origin escaped');
    }

    public function testUnknownKindOrModeIsRefused(): void
    {
        foreach ([['nope', 'same-window'], ['clip', 'popup']] as [$kind, $mode]) {
            try {
                Bookmarklets::script($kind, $mode);
                throw new RuntimeException('Expected a refusal for ' . $kind . ' ' . $mode);
            } catch (InvalidArgumentException) {
            }
        }
    }
}

function bookmarkletsAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $message);
    }
}
