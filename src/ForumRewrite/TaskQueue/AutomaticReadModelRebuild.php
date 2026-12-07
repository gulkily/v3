<?php

declare(strict_types=1);

namespace ForumRewrite\TaskQueue;

use PDO;
use Throwable;

/**
 * Hands a read-model rebuild to the task queue from a page request, so the request itself
 * never rebuilds. A worker runs it: cron when its heartbeat is fresh, otherwise one detached
 * worker when the host allows it ({@see DetachedTaskQueueLauncher}).
 */
final class AutomaticReadModelRebuild
{
    /** The read model is older than the repository but still readable. */
    public const STALE_REASON = 'read_model_stale';
    /** The read model cannot be read by this code (schema, root or file problem). */
    public const SCHEMA_REASON = SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON;

    /** A failed rebuild tries again on its own after this long ... */
    public const AUTOMATIC_RETRY_AFTER_SECONDS = 900;
    /** ... at most this many times a day, so a rebuild that can't succeed stops costing the host. */
    public const AUTOMATIC_RETRIES_PER_DAY = 3;

    private ?SqliteTaskQueueStore $store = null;

    /** @var array<string, string>|null */
    private ?array $failure = null;

    private string $reason = self::SCHEMA_REASON;

    private static ?bool $requestsMayRebuildSchemaForTests = null;

    public function __construct(
        private readonly string $projectRoot,
        private readonly ?string $queuePath = null,
        private readonly ?DetachedTaskQueueLauncher $launcher = null,
        /** Stands in for time() in tests. */
        private readonly ?int $now = null,
        /**
         * Advances a schema rebuild by one time-boxed slice inside this request, for hosts that
         * can't start a worker ({@see ReadModelRebuildSlice::advance()}). Null: report failed.
         *
         * @var (\Closure(\Closure(string):void):string)|null
         */
        private readonly ?\Closure $advanceRebuild = null,
        /** Runs once a page-request slice finishes the rebuild (saves the wait page); its errors are ignored. */
        private readonly ?\Closure $afterSliceRebuild = null,
    ) {
    }

    /**
     * Whether a page request may rebuild after a schema change itself. Only on the local server
     * and the CLI, which have no request time limit; behind a hosting web server (FastCGI, FPM,
     * Apache) the rebuild always runs in a worker.
     */
    public static function requestsMayRebuildSchema(): bool
    {
        return self::$requestsMayRebuildSchemaForTests ?? in_array(PHP_SAPI, ['cli', 'cli-server'], true);
    }

    /** Tests stand in for a hosting web server with false; null restores the real check. */
    public static function useRequestsMayRebuildSchemaForTests(?bool $may): void
    {
        self::$requestsMayRebuildSchemaForTests = $may;
    }

    /** True when a queued rebuild will run soon without this request doing it. */
    public function workerAvailable(): bool
    {
        if (getenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED') === 'true') {
            return true;
        }
        try {
            return is_file($this->path()) && $this->store()->executorHeartbeatStatus()['status'] === 'fresh';
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Queues one rebuild (repeat requests reuse it) and starts a worker when cron is not running.
     *
     * @return 'updating'|'rebuilding'|'failed'|'maintenance' what a visitor should be told meanwhile;
     *         after failed or maintenance, {@see self::failure()} says why
     */
    public function request(string $reason): string
    {
        $this->failure = null;
        $this->reason = $reason;
        try {
            $queueDirectory = dirname($this->path());
            if (!is_dir($queueDirectory) && !mkdir($queueDirectory, 0777, true) && !is_dir($queueDirectory)) {
                $this->failure = ['reason' => 'queue_unwritable', 'error' => 'Cannot create the task queue directory.'];
                return 'maintenance';
            }

            $store = $this->store();
            $request = $store->requestAutomaticRebuild($reason);
            if ($request['status'] === 'blocked') {
                if (!$this->retryAutomatically($store, $reason)) {
                    return $this->failed($store, 'attempts_used_up', $store->automaticRecoveryStatus($reason)['task_id']);
                }
                $request = $store->requestAutomaticRebuild($reason);
                if ($request['status'] === 'blocked') {
                    return $this->failed($store, 'attempts_used_up', $store->automaticRecoveryStatus($reason)['task_id']);
                }
            }

            if ($store->executorHeartbeatStatus()['status'] === 'fresh') {
                return 'updating';
            }

            $taskId = (int) $request['task']['id'];
            $launch = $store->automaticRecoveryLaunch($reason, $taskId);
            if ($launch === null) {
                $launchId = $store->reserveAutomaticRecoveryLaunch($reason, $taskId);
                return $launchId === null ? 'rebuilding' : $this->startWorker($store, $launchId, $reason);
            }
            if (!in_array($launch['status'], ['launched', 'starting'], true)) {
                // The host could not start a worker (disabled, unavailable or failed to spawn).
                // Starting one is cheap, so try again after the retry delay.
                $retryAt = strtotime($launch['started_at']) + self::AUTOMATIC_RETRY_AFTER_SECONDS;
                if ($retryAt > ($this->now ?? time())) {
                    return $this->withoutWorker($store, $taskId, $reason, $launch['status'], gmdate('Y-m-d\\TH:i:s\\Z', $retryAt));
                }
                $launchId = $store->reuseAutomaticRecoveryLaunch($reason, $taskId, $launch['started_at']);
                return $launchId === null ? 'rebuilding' : $this->startWorker($store, $launchId, $reason);
            }

            // The worker we started may have died: silent while running, or never picked the task
            // up. Then free the task and start one more, within the task's attempts.
            $outcome = $store->releaseStalledTask($taskId, $launch['started_at']);
            if ($outcome === 'failed') {
                return $this->failed($store, 'attempts_used_up', $taskId);
            }
            if ($outcome !== 'requeued') {
                return 'rebuilding';
            }
            $launchId = $store->reuseAutomaticRecoveryLaunch($reason, $taskId, $launch['started_at']);

            return $launchId === null ? 'rebuilding' : $this->startWorker($store, $launchId, $reason);
        } catch (Throwable $error) {
            $this->failure = ['reason' => 'queue_error', 'error' => get_class($error) . ': ' . $error->getMessage()];
            return 'maintenance';
        }
    }

    /**
     * Why the last request() answered failed or maintenance: a reason code and what is known
     * (attempts, the task's last error, the worker start's status). Null after other answers.
     *
     * @return array<string, string>|null
     */
    public function failure(): ?array
    {
        return $this->failure;
    }

    /**
     * Opens a blocked rebuild again once AUTOMATIC_RETRY_AFTER_SECONDS have passed since it failed,
     * unless AUTOMATIC_RETRIES_PER_DAY retries already failed in the last day.
     */
    private function retryAutomatically(SqliteTaskQueueStore $store, string $reason): bool
    {
        $next = $this->nextAutomaticRetry($store, $reason);
        if ($next === null || strtotime($next) > ($this->now ?? time())) {
            return false;
        }

        return $store->resetAutomaticRecovery($reason);
    }

    /** When a blocked rebuild will next try on its own, or null when it won't today. */
    private function nextAutomaticRetry(SqliteTaskQueueStore $store, string $reason): ?string
    {
        $openedAt = $store->automaticRecoveryOpenedAt($reason);
        if ($openedAt === null) {
            return null;
        }
        $failedToday = $store->failedTaskCountSince(SqliteTaskQueueStore::REBUILD_READ_MODEL, gmdate('c', ($this->now ?? time()) - 86400));
        if ($failedToday > self::AUTOMATIC_RETRIES_PER_DAY) {
            return null;
        }

        return gmdate('Y-m-d\\TH:i:s\\Z', strtotime($openedAt) + self::AUTOMATIC_RETRY_AFTER_SECONDS);
    }

    /** @return 'failed' */
    private function failed(SqliteTaskQueueStore $store, string $reason, ?int $taskId, ?string $launchStatus = null, ?string $nextTry = null): string
    {
        $task = $taskId === null ? null : $store->findById($taskId);
        if ($nextTry === null && $reason === 'attempts_used_up') {
            $nextTry = $this->nextAutomaticRetry($store, $this->reason) ?? 'none today';
        }
        $this->failure = array_filter([
            'reason' => $reason,
            'next_try' => $nextTry,
            'worker_start' => $launchStatus,
            'attempts' => $task === null ? null : $task['attempts'] . ' of ' . $task['max_attempts'],
            'error' => $task === null ? null : trim(($task['failure_code'] ?? '') . ': ' . ($task['failure_message'] ?? ''), ': '),
            'last_progress' => $task === null ? null : (($store->taskProgress($taskId, 1)[0]['message'] ?? null)),
            'since' => $task === null ? null : ($task['completed_at'] ?? $task['requested_at']),
        ], static fn ($value): bool => $value !== null && $value !== '');

        return 'failed';
    }

    /** @return 'rebuilding'|'failed' */
    private function startWorker(SqliteTaskQueueStore $store, int $launchId, string $reason): string
    {
        $launcher = $this->launcher ?? new DetachedTaskQueueLauncher($this->projectRoot, $this->path());
        // A schema rebuild always gets a worker: no page works until it is done.
        $launchStatus = $reason === self::SCHEMA_REASON ? $launcher->launchForRebuild() : $launcher->launchQueuedWorker();
        $store->completeAutomaticRecoveryLaunch($launchId, $launchStatus);

        return $launchStatus === 'launched'
            ? 'rebuilding'
            : $this->withoutWorker($store, (int) $store->automaticRecoveryStatus($reason)['task_id'], $reason, $launchStatus, gmdate('Y-m-d\\TH:i:s\\Z', ($this->now ?? time()) + self::AUTOMATIC_RETRY_AFTER_SECONDS));
    }

    /**
     * No worker could start. A schema rebuild then advances one slice inside this request, so
     * the page requests that keep arriving (the wait page reloads itself) finish it. Each slice
     * claims the task and hands it back unfinished without spending an attempt; a slice that
     * throws, or one the host cut off (silent), spends one.
     *
     * @return 'rebuilding'|'failed'
     */
    private function withoutWorker(SqliteTaskQueueStore $store, int $taskId, string $reason, string $launchStatus, string $nextTry): string
    {
        if ($this->advanceRebuild === null || $reason !== self::SCHEMA_REASON) {
            return $this->failed($store, 'worker_unavailable', $taskId, $launchStatus, $nextTry);
        }
        $task = $store->findById($taskId);
        if (($task['status'] ?? null) === 'running') {
            // Another request's slice, or one the host cut off without a word.
            $outcome = $store->releaseStalledTask($taskId);
            if ($outcome === 'failed') {
                return $this->failed($store, 'attempts_used_up', $taskId);
            }
            if ($outcome !== 'requeued') {
                return 'rebuilding';
            }
        }
        $claimed = $store->claimNext(1, $taskId);
        if ($claimed === []) {
            return ($store->findById($taskId)['status'] ?? null) === 'failed' ? $this->failed($store, 'attempts_used_up', $taskId) : 'rebuilding';
        }
        $claimedAt = (string) $claimed[0]['claimed_at'];
        try {
            $outcome = ($this->advanceRebuild)(static function (string $message) use ($store, $taskId): void {
                $store->recordTaskProgress($taskId, $message);
            });
        } catch (Throwable $error) {
            $task = $store->markFailed($taskId, 'rebuild_slice_failed', get_class($error) . ': ' . $error->getMessage(), true, $claimedAt);

            return $task['status'] === 'failed' ? $this->failed($store, 'attempts_used_up', $taskId) : 'rebuilding';
        }
        if ($outcome === 'done') {
            $store->markCompleted($taskId, $claimedAt);
            try {
                $this->afterSliceRebuild?->__invoke();
            } catch (Throwable) {
                // Optional follow-up; the rebuild is done either way.
            }
        } else {
            $store->requeueClaimed($taskId, $claimedAt);
        }

        return 'rebuilding';
    }

    private function path(): string
    {
        return TaskQueueDatabaseConfig::path($this->projectRoot, $this->queuePath);
    }

    private function store(): SqliteTaskQueueStore
    {
        return $this->store ??= new SqliteTaskQueueStore(new PDO('sqlite:' . $this->path()));
    }
}
