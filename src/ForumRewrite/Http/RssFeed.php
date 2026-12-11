<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * Minimal RSS 2.0 XML building - string formatting, no Application state.
 * Links are absolute on the request's origin (TemplateRenderer::absoluteOrigin()).
 * Shared by the board, thread, activity, and tag RSS feeds. See
 * docs/plans/codebase_cleanup_audit_findings_v1.md, Phase 2.
 */
final class RssFeed
{
    /**
     * @param string[] $items
     */
    public static function feed(string $title, string $link, array $items): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<rss version="2.0"><channel><title>' . self::escape($title) . '</title>'
            . '<link>' . self::escape(self::absolute($link)) . '</link>'
            . '<description>' . self::escape($title . ' feed') . '</description>'
            . implode('', $items)
            . '</channel></rss>';
    }

    public static function item(string $title, string $link, string $description, ?string $publishedAt = null): string
    {
        if (str_contains($description, \ForumRewrite\Images\ImageReference::PREFIX)) { $description .= "\nImage files are not included in this feed; view the post online."; }
        $item = '<item><title>' . self::escape($title) . '</title>'
            . '<link>' . self::escape(self::absolute($link)) . '</link>'
            . '<description>' . self::escape($description) . '</description>';

        if ($publishedAt !== null && $publishedAt !== '') {
            $timestamp = strtotime($publishedAt);
            if ($timestamp !== false) {
                $item .= '<pubDate>' . self::escape(gmdate(DATE_RSS, $timestamp)) . '</pubDate>';
            }
        }

        return $item . '</item>';
    }

    private static function absolute(string $link): string
    {
        return \ForumRewrite\View\TemplateRenderer::absoluteOrigin() . $link;
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
