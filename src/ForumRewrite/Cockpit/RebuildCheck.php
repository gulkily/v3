<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** Read model freshness: caution while it is not ready, warning when its rebuild task failed. */
final class RebuildCheck implements StatusCheck
{
    public function __construct(private readonly OperatorSnapshot $snapshot)
    {
    }

    public function module(): string { return 'rebuild'; }

    public function area(): string { return 'site'; }

    public function source(): string { return 'curl -s /api/read_model_status   # status, stale_marker, rebuild_task_status'; }

    public function run(): StatusResult
    {
        $snapshot = $this->snapshot->get();
        $readModel = $snapshot['read_model'];
        $rebuildTask = (string) ($snapshot['task_queue']['rebuild_task_status'] ?? 'absent');
        $status = (string) $readModel['status'];
        $base = new StatusResult($this->module(), $this->area(), StatusResult::NONE, $status, '', $this->source());

        if ($rebuildTask === 'failed') {
            return $base->withLevel(StatusResult::WARNING, 'rebuild failed', 'The last read-model rebuild task failed. Rebuilt at ' . $readModel['rebuilt_at'] . '.');
        }
        if ($status === 'ready') {
            return $base->withLevel(StatusResult::NONE, 'ready', 'Rebuilt at ' . $readModel['rebuilt_at'] . '.');
        }

        $why = $readModel['stale_marker'] === 'present' ? 'stale: ' . $readModel['stale_reason'] : $status;
        $task = $rebuildTask === 'absent' ? 'no rebuild queued' : 'rebuild ' . $rebuildTask;

        return $base->withLevel(StatusResult::CAUTION, $why, 'The read model is ' . $status . '; ' . $task . '.');
    }
}
