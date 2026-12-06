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
     * @return 'updating'|'rebuilding'|'maintenance' what a visitor should be told meanwhile
     */
    public function request(string $reason): string
    {
        try {
            $queueDirectory = dirname($this->path());
            if (!is_dir($queueDirectory) && !mkdir($queueDirectory, 0777, true) && !is_dir($queueDirectory)) {
                return 'maintenance';
            }

            $store = $this->store();
            $request = $store->requestAutomaticRebuild($reason);
            if ($request['status'] === 'blocked') {
                return 'maintenance';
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
                return 'maintenance';
            }

            // The worker we started may have died: silent while running, or never picked the task
            // up. Then free the task and start one more, within the task's attempts.
            $outcome = $store->releaseStalledTask($taskId, $launch['started_at']);
            if ($outcome === 'failed') {
                return 'maintenance';
            }
            if ($outcome !== 'requeued') {
                return 'rebuilding';
            }
            $launchId = $store->reuseAutomaticRecoveryLaunch($reason, $taskId, $launch['started_at']);

            return $launchId === null ? 'rebuilding' : $this->startWorker($store, $launchId, $reason);
        } catch (Throwable) {
            return 'maintenance';
        }
    }

    /** @return 'rebuilding'|'maintenance' */
    private function startWorker(SqliteTaskQueueStore $store, int $launchId, string $reason): string
    {
        $launcher = $this->launcher ?? new DetachedTaskQueueLauncher($this->projectRoot, $this->path());
        // A schema rebuild always gets a worker: no page works until it is done.
        $launchStatus = $reason === self::SCHEMA_REASON ? $launcher->launchForRebuild() : $launcher->launchQueuedWorker();
        $store->completeAutomaticRecoveryLaunch($launchId, $launchStatus);

        return $launchStatus === 'launched' ? 'rebuilding' : 'maintenance';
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
