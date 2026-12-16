<?php

declare(strict_types=1);

namespace ForumRewrite\Calendar;

/**
 * An all-day event titled with one lowercase word ("vera", "cambridgeport", "somerville2")
 * names the day rather than happening on it, so the month grid shows it beside the date
 * instead of as one of the day's events. Digits may follow or mix in; any capital, space,
 * punctuation or start time keeps it an ordinary event.
 */
final class DayLabel
{
    public static function applies(array $event, string $title): bool
    {
        if ((string) ($event['event_time'] ?? '') !== '' || ($event['retracted_at'] ?? null) !== null) {
            return false;
        }

        return preg_match('/^(?=.*\p{Ll})[\p{Ll}\p{Nd}]+$/u', $title) === 1;
    }
}
