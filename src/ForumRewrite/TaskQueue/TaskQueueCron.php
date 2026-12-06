<?php

declare(strict_types=1);

namespace ForumRewrite\TaskQueue;

/** The crontab line that runs the task worker every minute (`./v3 cron`, the Deploy page). */
final class TaskQueueCron
{
    public static function workerLine(string $projectRoot, ?string $logPath = null): string
    {
        $appRoot = realpath($projectRoot) ?: $projectRoot;
        $logPath ??= $projectRoot . '/state/private/task_queue_cron.log';

        return '* * * * * cd ' . escapeshellarg($appRoot)
            . ' && php scripts/task_queue.php run --quiet --limit=1 >> '
            . escapeshellarg($logPath) . ' 2>&1';
    }
}
