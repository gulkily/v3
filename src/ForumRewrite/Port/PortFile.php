<?php

declare(strict_types=1);

namespace ForumRewrite\Port;

use RuntimeException;

/**
 * A thread copied from another site, as the bookmarklet sends it.
 *
 * Plain text: a header block, then one block per item, each block separated by
 * a line that is exactly "%%". Every block is `Key: value` lines, a blank line,
 * then the item's text. A text line that starts with "%" is written with one
 * extra "%" in front, so "%%" alone always separates blocks.
 *
 *     Port-Format: hn-v1
 *     Thread-Title: My YC app: Dropbox
 *     Thread-Link: https://news.ycombinator.com/item?id=8863
 *     Points: 111
 *     Comment-Count: 25
 *     %%
 *     Item: 8863
 *     Author: dhouston
 *     Created-At: 2007-04-04T19:16:40Z
 *     Link: http://www.getdropbox.com/u/2/screencast.html
 *
 *     Text of the story, if any.
 *     %%
 *     Item: 8869
 *     Parent: 8863
 *     ...
 *
 * Points and Comment-Count are optional story statistics for the preview.
 * The first item is the root: the story, or the comment the user chose. Every
 * later item names a Parent that appears earlier in the file.
 *
 * The format names the source site: `hn-v1` for Hacker News, `lobsters-v1`
 * for Lobsters. The site decides what an item ID looks like and the address
 * each item gets (see SITES).
 */
final class PortFile
{
    public const FORMAT = 'hn-v1';
    public const LOBSTERS_FORMAT = 'lobsters-v1';
    public const MAX_ITEMS = 501;

    /**
     * Sites a port file may come from, by format: reader-facing name, item ID
     * pattern, and the story and comment address prefixes. Hacker News uses one
     * address for both; Lobsters' short links are /s/ for stories, /c/ for comments.
     */
    private const SITES = [
        self::FORMAT => [
            'name' => 'Hacker News',
            'id' => '[1-9][0-9]{0,11}',
            'story' => 'https://news.ycombinator.com/item?id=',
            'comment' => 'https://news.ycombinator.com/item?id=',
        ],
        self::LOBSTERS_FORMAT => [
            'name' => 'Lobsters',
            'id' => '[a-z0-9]{1,12}',
            'story' => 'https://lobste.rs/s/',
            'comment' => 'https://lobste.rs/c/',
        ],
    ];
    public const MAX_BYTES = 4_000_000;

    /** @param list<PortItem> $items */
    private function __construct(
        public readonly string $format,
        public readonly string $threadTitle,
        public readonly string $threadLink,
        public readonly array $items,
        public readonly ?int $points,
        public readonly ?int $sourceCommentCount,
    ) {
    }

    public static function parse(string $contents): self
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new RuntimeException('This thread is too large to port. Select one comment to port its replies.');
        }
        $contents = str_replace("\r\n", "\n", $contents);
        $blocks = self::splitBlocks($contents);
        if (count($blocks) < 2) {
            throw new RuntimeException('The page sent no thread.');
        }
        $header = self::parseBlock(array_shift($blocks))[0];
        $format = $header['Port-Format'] ?? '';
        if (!isset(self::SITES[$format])) {
            throw new RuntimeException('This bookmarklet is out of date. Copy it again from Tools → Bookmarklets.');
        }
        $site = self::SITES[$format];
        $threadTitle = self::line($header['Thread-Title'] ?? '', 'Thread-Title');
        $threadLink = $header['Thread-Link'] ?? '';
        if (self::storyId($format, $threadLink) === null) {
            throw new RuntimeException('Thread-Link must be a ' . $site['name'] . ' story address.');
        }
        if (count($blocks) > self::MAX_ITEMS) {
            throw new RuntimeException('This thread has more than ' . (self::MAX_ITEMS - 1) . ' comments. Select one comment to port it and its replies.');
        }

        $items = [];
        $seen = [];
        foreach ($blocks as $index => $block) {
            [$fields, $text] = self::parseBlock($block);
            $id = $fields['Item'] ?? '';
            if (preg_match('/^' . $site['id'] . '$/D', $id) !== 1) {
                throw new RuntimeException('Item ' . ($index + 1) . ' has no ' . $site['name'] . ' item ID.');
            }
            if (isset($seen[$id])) {
                throw new RuntimeException('Item ' . $id . ' appears twice.');
            }
            $parent = $fields['Parent'] ?? null;
            if ($index === 0 && $parent !== null) {
                $parent = null; // The root's own parent on the source site is not ported.
            }
            if ($index > 0 && ($parent === null || !isset($seen[$parent]))) {
                throw new RuntimeException('Comment ' . $id . ' replies to a comment that is not in the port.');
            }
            $author = $fields['Author'] ?? '';
            if (preg_match('/^(?:[A-Za-z0-9_-]{1,40}|\[deleted\])$/D', $author) !== 1) {
                throw new RuntimeException('Comment ' . $id . ' has no valid author.');
            }
            $createdAt = $fields['Created-At'] ?? '';
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $createdAt) !== 1) {
                throw new RuntimeException('Comment ' . $id . ' has no valid time.');
            }
            $link = $fields['Link'] ?? '';
            if ($link !== '' && preg_match('#^https?://[^\s]+$#D', $link) !== 1) {
                throw new RuntimeException('Item ' . $id . ' has an invalid link.');
            }
            $seen[$id] = true;
            $items[] = new PortItem($id, $parent, $author, $createdAt, self::line($fields['Title'] ?? '', 'Title'), $link, trim($text));
        }

        return new self(
            $format,
            $threadTitle,
            $threadLink,
            $items,
            self::optionalCount($header['Points'] ?? ''),
            self::optionalCount($header['Comment-Count'] ?? ''),
        );
    }

    /** Writes the format back out; the bookmarklet's JavaScript writes the same text. */
    public function toText(): string
    {
        $out = "Port-Format: {$this->format}\nThread-Title: {$this->threadTitle}\nThread-Link: {$this->threadLink}\n";
        if ($this->points !== null) {
            $out .= "Points: {$this->points}\n";
        }
        if ($this->sourceCommentCount !== null) {
            $out .= "Comment-Count: {$this->sourceCommentCount}\n";
        }
        foreach ($this->items as $item) {
            $out .= "%%\nItem: {$item->id}\n"
                . ($item->parent !== null ? "Parent: {$item->parent}\n" : '')
                . "Author: {$item->author}\nCreated-At: {$item->createdAt}\n"
                . ($item->title !== '' ? "Title: {$item->title}\n" : '')
                . ($item->link !== '' ? "Link: {$item->link}\n" : '')
                . "\n" . preg_replace('/^%/m', '%%', $item->text) . "\n";
        }
        return $out;
    }

    public function root(): PortItem
    {
        return $this->items[0];
    }

    public function commentCount(): int
    {
        return count($this->items) - 1;
    }

    /** The source site's reader-facing name, like "Hacker News". */
    public function siteName(): string
    {
        return self::SITES[$this->format]['name'];
    }

    /** The original address of an item in this port: the story's own page, or the comment's. */
    public function itemAddress(string $id): string
    {
        $site = self::SITES[$this->format];
        return ($id === $this->threadStoryId() ? $site['story'] : $site['comment']) . $id;
    }

    /** Whether the root is a comment the user chose rather than the story. */
    public function rootIsComment(): bool
    {
        return $this->threadStoryId() !== $this->root()->id;
    }

    private function threadStoryId(): string
    {
        return (string) self::storyId($this->format, $this->threadLink);
    }

    private static function storyId(string $format, string $address): ?string
    {
        $site = self::SITES[$format];
        return preg_match('#^' . preg_quote($site['story'], '#') . '(' . $site['id'] . ')$#D', $address, $m) === 1 ? $m[1] : null;
    }

    /** @return list<string> */
    private static function splitBlocks(string $contents): array
    {
        $blocks = [];
        $current = [];
        foreach (explode("\n", rtrim($contents, "\n")) as $line) {
            if ($line === '%%') {
                $blocks[] = $current;
                $current = [];
                continue;
            }
            $current[] = str_starts_with($line, '%%') ? substr($line, 1) : $line;
        }
        $blocks[] = $current;
        return array_map(static fn (array $lines): string => implode("\n", $lines), $blocks);
    }

    /** @return array{0: array<string, string>, 1: string} */
    private static function parseBlock(string $block): array
    {
        $parts = explode("\n\n", $block, 2);
        $fields = [];
        foreach (explode("\n", $parts[0]) as $line) {
            if ($line === '') {
                continue;
            }
            $colon = strpos($line, ': ');
            if ($colon === false) {
                throw new RuntimeException('The port file has a line without "Key: value".');
            }
            $fields[substr($line, 0, $colon)] = substr($line, $colon + 2);
        }
        return [$fields, $parts[1] ?? ''];
    }

    private static function optionalCount(string $value): ?int
    {
        return preg_match('/^\d{1,9}$/D', $value) === 1 ? (int) $value : null;
    }

    private static function line(string $value, string $field): string
    {
        $value = trim($value);
        if (str_contains($value, "\n") || mb_strlen($value) > 300) {
            throw new RuntimeException($field . ' must be one line of at most 300 characters.');
        }
        return $value;
    }
}
