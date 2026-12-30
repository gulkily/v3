<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * Level rules for the Community row, as plain functions of the numbers each
 * source gives, so they can be tested without the stores. Reasons never say
 * where to act: the module links there (StatusModules::link()).
 */
final class CommunityRules
{
    /** Fastmod's work queue reads caution above this many actionable items. */
    public const FASTMOD_BACKLOG_LIMIT = 200;

    public static function keys(StatusResult $base, int $pending): StatusResult
    {
        return $pending > 0
            ? $base->withLevel(StatusResult::TODO, $pending . ' waiting', '')
            : $base->withLevel(StatusResult::NONE, 'none waiting', '');
    }

    /** @param list<int> $receivedAt upload times (Unix seconds) */
    public static function reports(StatusResult $base, bool $enabled, ?array $receivedAt, int $now): StatusResult
    {
        if (!$enabled) {
            return $base->withLevel(StatusResult::OFF, 'off', 'Usage reports are turned off.');
        }
        if ($receivedAt === null) {
            return $base->withLevel(StatusResult::NONE, 'none yet', '');
        }
        $recent = count(array_filter($receivedAt, static fn (int $at): bool => $at >= $now - 86400));

        return $recent > 0
            ? $base->withLevel(StatusResult::TODO, $recent . ' today', count($receivedAt) . ' kept.')
            : $base->withLevel(StatusResult::NONE, count($receivedAt) . ' kept', 'None in the last day.');
    }

    public static function staged(StatusResult $base, int $staged): StatusResult
    {
        return $staged > 0
            ? $base->withLevel(StatusResult::TODO, $staged . ' staged', '')
            : $base->withLevel(StatusResult::NONE, 'none', '');
    }

    /** @param array{pending:int,running:int,failed:int}|null $work */
    public static function fastmod(StatusResult $base, bool $enabled, ?array $work): StatusResult
    {
        if (!$enabled) {
            return $base->withLevel(StatusResult::OFF, 'off', 'Fast scoring is turned off.');
        }
        if ($work === null) {
            return $base->withLevel(StatusResult::NONE, 'no queue yet', '');
        }
        $value = $work['pending'] . ' pending · ' . $work['failed'] . ' failed';
        if ($work['pending'] > self::FASTMOD_BACKLOG_LIMIT) {
            return $base->withLevel(StatusResult::CAUTION, $value, 'Over ' . self::FASTMOD_BACKLOG_LIMIT . ' waiting.');
        }

        return $base->withLevel(StatusResult::NONE, $value, '');
    }

    public static function traffic(StatusResult $base, ?int $visits, string $mode): StatusResult
    {
        if ($visits === null) {
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', '');
        }
        $value = $visits . ($visits === 1 ? ' visit' : ' visits');

        return $mode === 'high-traffic'
            ? $base->withLevel(StatusResult::TODO, 'static serving on', $value . '.')
            : $base->withLevel(StatusResult::NONE, $value, '');
    }
}
