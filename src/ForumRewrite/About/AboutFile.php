<?php

declare(strict_types=1);

namespace ForumRewrite\About;

use RuntimeException;

/**
 * Reads a site's About page copy from resources/about/<name>.txt, so the
 * copy can be edited without touching PHP.
 *
 * Schema: about-v1. A header of `#` comments and `Link: <label> <address>`
 * lines (the "Find us" links, in order), then a line of three dashes, then
 * the paragraphs: blank lines separate them, line breaks inside one are
 * joined. Paragraphs are trusted inline HTML, like the PHP copy they
 * replace: the file lives in the repository, with no runtime write path.
 */
final class AboutFile
{
    /** @return array{paragraphs: list<string>, links: list<array{label: string, url: string}>} */
    public static function fromFile(string $path): array
    {
        $text = @file_get_contents($path);
        if (!is_string($text)) throw new RuntimeException('Cannot read About file: ' . $path);
        return self::parse($text, basename($path));
    }

    /** @return array{paragraphs: list<string>, links: list<array{label: string, url: string}>} */
    public static function parse(string $text, string $name = 'about file'): array
    {
        $lines = preg_split('/\r?\n/', $text) ?: [];
        $schemaSeen = false;
        $links = [];
        $number = 0;
        $divider = false;
        while ($lines !== []) {
            $line = array_shift($lines);
            $number++;
            $trimmed = trim($line);
            if ($trimmed === '---') { $divider = true; break; }
            if ($trimmed === '' || str_starts_with($trimmed, '#')) continue;
            if ($trimmed === 'Schema: about-v1') { $schemaSeen = true; continue; }
            if (preg_match('/^Link:\s*(.+?)\s+(\S+)$/', $trimmed, $match) === 1) {
                if (preg_match('#^(https?://|mailto:|/)\S+$#', $match[2]) !== 1) {
                    throw new RuntimeException("{$name} line {$number}: a Link needs a label, then an address starting with https://, mailto: or /.");
                }
                $links[] = ['label' => $match[1], 'url' => $match[2]];
                continue;
            }
            throw new RuntimeException("{$name} line {$number}: expected 'Schema: about-v1', a # comment, 'Link: <label> <address>', or '---'.");
        }
        if (!$schemaSeen) throw new RuntimeException("{$name}: missing 'Schema: about-v1' line.");
        if (!$divider) throw new RuntimeException("{$name}: missing the '---' line before the paragraphs.");

        $paragraphs = array_values(array_filter(array_map(
            static fn (string $paragraph): string => trim(preg_replace('/\s*\n\s*/', ' ', $paragraph) ?? ''),
            preg_split('/\n\s*\n/', trim(implode("\n", $lines))) ?: []
        ), static fn (string $paragraph): bool => $paragraph !== ''));
        if ($paragraphs === []) throw new RuntimeException("{$name}: no paragraphs after '---'.");

        return ['paragraphs' => $paragraphs, 'links' => $links];
    }
}
