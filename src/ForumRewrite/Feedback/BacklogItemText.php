<?php

declare(strict_types=1);

namespace ForumRewrite\Feedback;

use ForumRewrite\Docs\PlatformDocsCatalog;
use ForumRewrite\Docs\PublicMarkdownRenderer;

/**
 * An item section as HTML for the item page (/backlog/<ID>). The post renderer
 * escapes the text and links bare URLs; this then links, in text outside links,
 * other items' IDs to their pages and repository paths to Platform Docs (under
 * docs/ and the root documents) or, for other files, to the repository on GitHub.
 */
final class BacklogItemText
{
    private const PATH = '(?<![\w/.-])((?:docs|src|templates|public|tests|scripts|resources|queries|prompts|contacts)/[\w.\/-]*\w\.[A-Za-z0-9]+|(?:README|CONTRIBUTING|AGENTS|BLESSING|PRINCIPLES)\.md)(#[\w-]+)?(?![\w\/-])';
    private const ID = '(?<![\w\/-])(PF-\d{8}-[FBO]\d{2,})(?![\w-])';

    /**
     * @param array<string, true> $knownIds IDs that have a page, so only those are linked
     * @param string|null $repository the site's repository address; files outside docs/ link there only on GitHub
     */
    public static function html(string $text, string $projectRoot, array $knownIds, ?string $repository): string
    {
        $html = PublicMarkdownRenderer::renderPost($text, false);
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $inLink = 0;
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                if (preg_match('/^<a[\s>]/i', $part) === 1) {
                    $inLink++;
                } elseif (preg_match('/^<\/a>/i', $part) === 1) {
                    $inLink = max(0, $inLink - 1);
                }
                continue;
            }
            if ($inLink > 0 || $part === '') {
                continue;
            }
            $parts[$index] = preg_replace_callback('~' . self::ID . '|' . self::PATH . '~', static function (array $m) use ($projectRoot, $knownIds, $repository): string {
                if (($m[1] ?? '') !== '') {
                    return isset($knownIds[$m[1]]) ? '<a href="/backlog/' . $m[1] . '">' . $m[1] . '</a>' : $m[0];
                }
                $href = self::pathHref($m[2], $m[3] ?? '', $projectRoot, $repository);
                return $href === null ? $m[0] : '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $m[0] . '</a>';
            }, $part) ?? $part;
        }

        return implode('', $parts);
    }

    /**
     * The Sources: lines: a URL is linked, a "Session: ..." line stays text.
     *
     * @return list<array{url: ?string, text: string}>
     */
    public static function sources(string $section): array
    {
        $sources = [];
        foreach (explode("\n", $section) as $line) {
            $text = trim(str_starts_with($line, '- ') ? substr($line, 2) : $line);
            if ($text === '') {
                continue;
            }
            $url = preg_match('~^https?://\S+$~', $text) === 1 && filter_var($text, FILTER_VALIDATE_URL) !== false ? $text : null;
            $sources[] = ['url' => $url, 'text' => $text];
        }

        return $sources;
    }

    /** The GitHub page for a file in the checkout, or null when the site's repository is not on GitHub. */
    public static function githubHref(?string $repository, string $path): ?string
    {
        if ($repository === null || !str_starts_with($repository, 'https://github.com/')) {
            return null;
        }

        return $repository . '/blob/main/' . implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    private static function pathHref(string $path, string $fragment, string $projectRoot, ?string $repository): ?string
    {
        if (str_contains($path, '..')) {
            return null;
        }
        $onSite = PlatformDocsCatalog::resolveLink('/' . $path . $fragment, null, $projectRoot);
        if ($onSite !== null) {
            return $onSite;
        }
        if (!is_file($projectRoot . '/' . $path)) {
            return null;
        }
        $github = self::githubHref($repository, $path);

        return $github === null ? null : $github . $fragment;
    }
}
