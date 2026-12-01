<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * Level rules for the Community row, as plain functions of the numbers each
 * source gives, so they can be tested without the stores.
 */
final class CommunityRules
{
    /** Fastmod's work queue reads caution above this many actionable items. */
    public const FASTMOD_BACKLOG_LIMIT = 200;

    public static function keys(StatusResult $base, int $pending): StatusResult
    {
        return $pending > 0
            ? $base->withLevel(StatusResult::TODO, $pending . ' waiting', $pending === 1 ? 'One key is waiting for approval in Tools → User Access.' : $pending . ' keys are waiting for approval in Tools → User Access.')
            : $base->withLevel(StatusResult::NONE, 'none waiting', '');
    }

    /** @param list<int> $receivedAt upload times (Unix seconds) */
    public static function reports(StatusResult $base, bool $enabled, ?array $receivedAt, int $now): StatusResult
    {
        if (!$enabled) {
            return $base->withLevel(StatusResult::OFF, 'off', 'Usage reports are turned off.');
        }
        if ($receivedAt === null) {
            return $base->withLevel(StatusResult::NONE, 'none yet', 'No report has been uploaded.');
        }
        $recent = count(array_filter($receivedAt, static fn (int $at): bool => $at >= $now - 86400));

        return $recent > 0
            ? $base->withLevel(StatusResult::TODO, $recent . ' today', $recent . ' usage ' . ($recent === 1 ? 'report' : 'reports') . ' arrived in the last day. ' . count($receivedAt) . ' kept in all.')
            : $base->withLevel(StatusResult::NONE, count($receivedAt) . ' kept', 'None in the last day.');
    }

    public static function staged(StatusResult $base, int $staged): StatusResult
    {
        return $staged > 0
            ? $base->withLevel(StatusResult::TODO, $staged . ' staged', $staged . ' signed ' . ($staged === 1 ? 'post is' : 'posts are') . ' kept until the author signs a fix. See /staged/.')
            : $base->withLevel(StatusResult::NONE, 'none', '');
    }

    /** @param array{pending:int,running:int,failed:int}|null $work */
    public static function fastmod(StatusResult $base, bool $enabled, ?array $work): StatusResult
    {
        if (!$enabled) {
            return $base->withLevel(StatusResult::OFF, 'off', 'Fast scoring is turned off.');
        }
        if ($work === null) {
            return $base->withLevel(StatusResult::NONE, 'no queue yet', 'Nothing has been queued for scoring.');
        }
        $value = $work['pending'] . ' pending · ' . $work['failed'] . ' failed';
        if ($work['pending'] > self::FASTMOD_BACKLOG_LIMIT) {
            return $base->withLevel(StatusResult::CAUTION, $value, 'More than ' . self::FASTMOD_BACKLOG_LIMIT . ' posts are waiting to be scored.');
        }

        return $base->withLevel(StatusResult::NONE, $value, '');
    }

    public static function traffic(StatusResult $base, ?int $visits, string $mode): StatusResult
    {
        if ($visits === null) {
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', 'No visitor statistics recorded on this instance.');
        }
        $value = $visits . ($visits === 1 ? ' visit' : ' visits') . ($mode === 'high-traffic' ? ' · high traffic on' : '');

        return $base->withLevel(StatusResult::NONE, $value, '');
    }
}
