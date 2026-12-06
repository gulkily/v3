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

    private ?SqliteTaskQueueStore $store = null;

    /** @var array<string, string>|null */
    private ?array $failure = null;

    private static ?bool $requestsMayRebuildSchemaForTests = null;

    public function __construct(
        private readonly string $projectRoot,
        private readonly ?string $queuePath = null,
        private readonly ?DetachedTaskQueueLauncher $launcher = null,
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
        try {
            $queueDirectory = dirname($this->path());
            if (!is_dir($queueDirectory) && !mkdir($queueDirectory, 0777, true) && !is_dir($queueDirectory)) {
                $this->failure = ['reason' => 'queue_unwritable', 'error' => 'Cannot create the task queue directory.'];
                return 'maintenance';
            }

            $store = $this->store();
            $request = $store->requestAutomaticRebuild($reason);
            if ($request['status'] === 'blocked') {
                return $this->failed($store, 'attempts_used_up', $store->automaticRecoveryStatus($reason)['task_id']);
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
                return $this->failed($store, 'worker_unavailable', $taskId, $launch['status']);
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

    /** @return 'failed' */
    private function failed(SqliteTaskQueueStore $store, string $reason, ?int $taskId, ?string $launchStatus = null): string
    {
        $task = $taskId === null ? null : $store->findById($taskId);
        $this->failure = array_filter([
            'reason' => $reason,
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

        return $launchStatus === 'launched' ? 'rebuilding' : $this->failed($store, 'worker_unavailable', $store->automaticRecoveryStatus($reason)['task_id'], $launchStatus);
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
