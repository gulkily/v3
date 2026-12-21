<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * Read model freshness: caution while it is not ready, warning when its rebuild task failed.
 * A ready read model still lights caution for UNPLANNED_HOURS after a rebuild that daily
 * operation caused (RebuildLog::unplanned()): those should not happen, so each one is a bug.
 */
final class RebuildCheck implements StatusCheck
{
    public const UNPLANNED_HOURS = 24;

    public function __construct(
        private readonly OperatorSnapshot $snapshot,
        private readonly ?\ForumRewrite\ReadModel\RebuildLog $rebuildLog = null,
        private readonly ?int $now = null,
    ) {
    }

    public function module(): string { return 'rebuild'; }

    public function area(): string { return 'site'; }

    public function source(): string { return '/api/read_model_status'; }

    public function run(): StatusResult
    {
        $snapshot = $this->snapshot->get();
        $readModel = $snapshot['read_model'];
        $rebuildTask = (string) ($snapshot['task_queue']['rebuild_task_status'] ?? 'absent');
        $status = (string) $readModel['status'];
        $base = new StatusResult($this->module(), $this->area(), StatusResult::NONE, $status, '', $this->source());

        if ($rebuildTask === 'failed') {
            return $base->withLevel(StatusResult::WARNING, 'rebuild failed', 'Last good rebuild ' . $readModel['rebuilt_at'] . '.');
        }
        if ($status === 'ready') {
            $unplanned = $this->rebuildLog?->newestUnplanned(($this->now ?? time()) - self::UNPLANNED_HOURS * 3600);
            if ($unplanned !== null) {
                return $base->withLevel(
                    StatusResult::CAUTION,
                    'unplanned rebuild',
                    ucfirst($unplanned['Event'] ?? 'requested') . ' ' . ($unplanned['At'] ?? '?') . ': ' . ($unplanned['Reason'] ?? '?') . '.',
                );
            }

            return $base->withLevel(StatusResult::NONE, 'ready', 'Rebuilt at ' . $readModel['rebuilt_at'] . '.');
        }

        $why = $readModel['stale_marker'] === 'present' ? 'stale: ' . $readModel['stale_reason'] : $status;
        $task = $rebuildTask === 'absent' ? 'no rebuild queued' : 'rebuild ' . $rebuildTask;

        return $base->withLevel(StatusResult::CAUTION, $why, ucfirst($task) . '.');
    }
}
