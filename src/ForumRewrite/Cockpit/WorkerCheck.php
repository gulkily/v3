<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** Task worker: warning when tasks wait and the worker isn't seen, caution when tasks failed. */
final class WorkerCheck implements StatusCheck
{
    public function __construct(private readonly OperatorSnapshot $snapshot)
    {
    }

    public function module(): string { return 'worker'; }

    public function area(): string { return 'site'; }

    public function source(): string { return 'SELECT status, COUNT(*) FROM internal_tasks GROUP BY status;   # state/private/internal_tasks.sqlite3'; }

    public function run(): StatusResult
    {
        $queue = $this->snapshot->get()['task_queue'];
        $base = new StatusResult($this->module(), $this->area(), StatusResult::NONE, '', '', $this->source());

        if ($queue['status'] === 'not_initialized') {
            return $base->withLevel(StatusResult::NONE, 'no queue yet', 'The task queue has not been created on this instance.');
        }
        if ($queue['status'] !== 'available') {
            return $base->withLevel(StatusResult::FAILED, 'unavailable', 'The task queue could not be read.', 'task_queue status=' . $queue['status']);
        }

        $queued = (int) $queue['queued'];
        $failed = (int) $queue['failed'];
        $executor = (string) $queue['executor_status'];
        $value = $queued . ' queued · ' . (int) $queue['running'] . ' running';
        $seen = in_array($executor, ['fresh', 'running'], true);

        if ($queued > 0 && !$seen) {
            return $base->withLevel(StatusResult::WARNING, $value, $queued . ' tasks are waiting and the worker is ' . str_replace('_', ' ', $executor) . '. Last completed run: ' . $queue['executor_last_completed_at'] . '.');
        }
        if ($failed > 0) {
            return $base->withLevel(StatusResult::CAUTION, $failed . ' failed', $failed . ' recent tasks failed. ' . $value . '.');
        }

        return $base->withLevel(StatusResult::NONE, $value, 'Worker ' . str_replace('_', ' ', $executor) . '.');
    }
}
