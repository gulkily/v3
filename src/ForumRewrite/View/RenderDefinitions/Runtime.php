<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/**
 * What compiled render definitions call in PHP (render_definitions cycle). Each public method has a
 * twin in public/assets/render/helpers.js, checked by RenderDefinitionsParityTest, except those marked
 * server-only.
 */
final class Runtime
{
    /** PHP's truthiness, which the JavaScript twin copies: null, false, '', '0', 0 and [] are false. */
    public static function truthy(mixed $value): bool
    {
        return (bool) $value;
    }

    /** @var ?array<string, mixed> */
    private static ?array $pieces = null;

    /**
     * Starts keeping the server pieces that rendered rows read (server('key', ...)), so the same row
     * can be drawn in the browser: the snapshot (device_lists) and RenderDefinitionsParityTest use it.
     */
    public static function recordPieces(): void
    {
        self::$pieces = [];
    }

    /** @return array<string, mixed> the pieces kept since recordPieces(); stops keeping them */
    public static function takePieces(): array
    {
        $pieces = self::$pieces ?? [];
        self::$pieces = null;

        return $pieces;
    }

    /** Server-only: the value of server('key', ...), kept while recording. */
    public static function piece(string $key, mixed $value): mixed
    {
        if (self::$pieces !== null) {
            self::$pieces[$key] = $value;
        }

        return $value;
    }

    /** PHP's string cast for output: null and false are '', true is '1'. */
    public static function s(mixed $value): string
    {
        return is_array($value) ? '' : (string) $value;
    }

    /** in_array($value, (array) $list, true) */
    public static function contains(mixed $list, mixed $value): bool
    {
        return in_array($value, (array) $list, true);
    }

    /** \ForumRewrite\Calendar\EventTimes::display on the thread page (start–end), else the start time. */
    public static function eventTime(mixed $thread, mixed $range): string
    {
        $thread = is_array($thread) ? $thread : [];

        return $range ? \ForumRewrite\Calendar\EventTimes::display($thread) : (string) ($thread['event_time'] ?? '');
    }

    /** Whether an author-written link may be a clickable link: http(s) only. */
    public static function isHttp(mixed $link): bool
    {
        return preg_match('#^https?://#i', self::s($link)) === 1;
    }

    /**
     * The π line's tags: the thread's board tags and labels, once each, without general and identity.
     *
     * @return list<string>
     */
    public static function moreTags(mixed $thread): array
    {
        $thread = is_array($thread) ? $thread : [];

        return array_values(array_unique(array_filter(
            array_merge((array) ($thread['board_tags'] ?? []), (array) ($thread['thread_labels'] ?? [])),
            static fn ($tag): bool => is_string($tag) && $tag !== '' && !in_array($tag, ['general', 'identity'], true),
        )));
    }

    /** PledgeCampaign's status word on a board row: '' while the campaign is open. */
    public static function pledgeStatusLabel(mixed $status): string
    {
        return match (self::s($status)) {
            \ForumRewrite\View\PledgeCampaign::STATUS_COMPLETE => 'Complete',
            \ForumRewrite\View\PledgeCampaign::STATUS_GOAL_REACHED => 'Goal reached',
            default => '',
        };
    }

    /**
     * Server-only: a board row's one-line excerpt. Image references and their photo details are data,
     * not text; a campaign row leaves out its goal line, as the thread page does; a row with a player
     * (Music) leaves out the link it plays.
     */
    public static function rowExcerpt(mixed $thread, mixed $rowPlayer, mixed $rowPlayerLink): string
    {
        $thread = is_array($thread) ? $thread : [];
        $excerpt = trim((string) preg_replace(
            '/^' . preg_quote(\ForumRewrite\Images\ImageReference::PREFIX, '/') . '.*(?:\nPhoto-(?:' . implode('|', \ForumRewrite\Images\ImageReference::PHOTO_DETAIL_LABELS) . '): .*)*$/m',
            '',
            (string) ($thread['body_preview'] ?? ''),
        ));
        if (is_array($thread['pledge_campaign'] ?? null)) {
            $excerpt = trim(\ForumRewrite\Support\PledgeLines::hide($excerpt, \ForumRewrite\Support\PledgeLines::GOAL));
        }
        if (self::s($rowPlayer) !== '' && $rowPlayerLink !== null) {
            $excerpt = trim(str_replace(self::s($rowPlayerLink), '', $excerpt));
        }

        return $excerpt;
    }
}
