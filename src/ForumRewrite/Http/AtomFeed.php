<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\PostLocation;
use ForumRewrite\View\TemplateRenderer;

/**
 * Atom 1.0 (RFC 4287) feed building - string formatting, no Application state.
 * Shared by the board, thread, Activity and QDB feeds. Links are absolute on
 * the request's origin (TemplateRenderer::absoluteOrigin()).
 *
 * A feed is asked for with `?format=atom`; the older `?format=rss` address
 * serves the same Atom feed so existing subscriptions keep working
 * (docs/plans/rss_feeds_checklist.md).
 */
final class AtomFeed
{
    public const FORMAT = 'atom';
    public const CONTENT_TYPE = 'application/atom+xml; charset=utf-8';

    /** Every feed carries at most its newest this many entries, as Activity does. */
    public const ENTRY_LIMIT = 100;

    /** The day entry IDs were first minted; part of every tag URI, so it never changes. */
    private const TAG_DATE = '2026-12-12';

    /** @param array<string, mixed> $query */
    public static function requested(array $query): bool
    {
        return in_array($query['format'] ?? null, [self::FORMAT, 'rss'], true);
    }

    /** A page's feed address: its path with `format=atom` added. */
    public static function address(string $path): string
    {
        return $path . (str_contains($path, '?') ? '&' : '?') . 'format=' . self::FORMAT;
    }

    /**
     * @param list<string> $entries From entry().
     * @param string $selfPath The feed's own address, e.g. /threads/<id>?format=atom.
     * @param string $pagePath The HTML page the feed follows, e.g. /threads/<id>.
     * @param list<string> $updatedTimes Each entry's updated time, for the feed's own.
     */
    public static function feed(string $title, string $selfPath, string $pagePath, array $entries, array $updatedTimes = []): string
    {
        $latest = null;
        foreach ($updatedTimes as $time) {
            $timestamp = strtotime($time);
            if ($timestamp !== false && ($latest === null || $timestamp > $latest)) $latest = $timestamp;
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<feed xmlns="http://www.w3.org/2005/Atom">'
            . '<title>' . self::escape($title) . '</title>'
            . '<id>' . self::escape(self::absolute($selfPath)) . '</id>'
            . '<updated>' . gmdate(DATE_ATOM, $latest ?? 0) . '</updated>'
            . '<link rel="self" type="application/atom+xml" href="' . self::escape(self::absolute($selfPath)) . '"/>'
            . '<link rel="alternate" type="text/html" href="' . self::escape(self::absolute($pagePath)) . '"/>'
            . '<author><name>' . self::escape(self::siteName()) . '</name></author>'
            . implode('', $entries)
            . '</feed>';
    }

    /**
     * @param string $idKey Stable entry key, such as `post/<post id>`; becomes a tag URI.
     * @param string $updated The entry's time as stored (any strtotime() form).
     */
    public static function entry(string $title, string $link, string $idKey, string $content, string $updated, ?string $author = null): string
    {
        if (str_contains($content, \ForumRewrite\Images\ImageReference::PREFIX)) {
            $content .= "\nImage files are not included in this feed; view the post online.";
        }
        $timestamp = strtotime($updated);

        return '<entry>'
            . '<title type="text">' . self::escape($title) . '</title>'
            . '<link rel="alternate" type="text/html" href="' . self::escape(self::absolute($link)) . '"/>'
            . '<id>' . self::escape(self::tagUri($idKey)) . '</id>'
            . '<updated>' . gmdate(DATE_ATOM, $timestamp === false ? 0 : $timestamp) . '</updated>'
            . ($author !== null && $author !== '' ? '<author><name>' . self::escape($author) . '</name></author>' : '')
            . '<content type="text">' . self::escape($content) . '</content>'
            . '</entry>';
    }

    /**
     * A post's text for an entry: with $locationShown (the site's post location flag), a
     * `Post-Location:` line becomes a closing "Location: ..." line, as the page shows it.
     */
    public static function postText(string $body, bool $locationShown): string
    {
        $location = $locationShown ? PostLocation::fromBody($body) : null;
        if ($location === null) {
            return trim($body);
        }

        return trim(PostLocation::withoutLine($body)) . "\n\nLocation: " . $location['display'];
    }

    /** The first words of a post, on one line, for an entry title. */
    public static function excerpt(string $body, int $length = 60): string
    {
        $lines = array_filter(
            preg_split('/\R/u', PostLocation::withoutLine($body)) ?: [],
            // Skip blank lines and lines that are only hashtags.
            static fn (string $line): bool => preg_match('/^\s*(#[\p{L}\p{N}_-]+\s*)*$/u', $line) !== 1,
        );
        $text = trim((string) preg_replace('/\s+/u', ' ', implode(' ', $lines)));
        if (mb_strlen($text) <= $length) return $text;
        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > $length / 2) $cut = mb_substr($cut, 0, $space);

        return rtrim($cut, " ,.;:") . '…';
    }

    /** The feed's own updated time as a Unix time, for Last-Modified; null when absent. */
    public static function lastModified(string $xml): ?int
    {
        if (preg_match('#<updated>([^<]+)</updated>#', $xml, $match) !== 1) {
            return null;
        }
        $timestamp = strtotime($match[1]);

        return $timestamp === false || $timestamp <= 0 ? null : $timestamp;
    }

    /**
     * Whether a feed reader's conditional request already has this feed: a matching
     * If-None-Match (checked as pages check it), or, without one, an If-Modified-Since
     * no older than the feed's own updated time.
     */
    public static function unchangedFor(string $xml, string $etag): bool
    {
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) !== '') {
            return \ForumRewrite\Host\HtmlResponseCache::requestMatches($etag);
        }
        $since = strtotime((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        $modified = self::lastModified($xml);

        return $since !== false && $modified !== null && $since >= $modified;
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function absolute(string $link): string
    {
        return TemplateRenderer::absoluteOrigin() . $link;
    }

    private static function tagUri(string $key): string
    {
        $host = parse_url(TemplateRenderer::absoluteOrigin(), PHP_URL_HOST);

        return 'tag:' . (is_string($host) && $host !== '' ? $host : 'localhost') . ',' . self::TAG_DATE . ':' . $key;
    }

    private static function siteName(): string
    {
        $profile = SiteProfileRegistry::active();

        return (string) ($profile['appName'] ?? $profile['displayName']);
    }
}
