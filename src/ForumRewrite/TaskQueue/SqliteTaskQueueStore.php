<?php

declare(strict_types=1);

namespace ForumRewrite\TaskQueue;

use InvalidArgumentException;
use PDO;

final class SqliteTaskQueueStore
{
    public const REBUILD_READ_MODEL = 'rebuild_read_model';
    public const RETRACTION_SWEEP = 'retraction_sweep';
    public const FAST_SCORE_SWEEP = 'fast_score_sweep';
    public const LOCAL_SCORE_SWEEP = 'local_score_sweep';
    public const LOCAL_META_TRAIN = 'local_meta_train';
    public const PUBLISH_OFFLINE_SNAPSHOT = 'publish_offline_snapshot';
    public const AGENT_REPLY = 'agent_reply';
    /** Operator-requested application deploy; claimed ahead of all other queued work. */
    public const APP_UPDATE = 'app_update';
    public const INSTANCE_IMPORT = 'instance_import';
    /** Sends waiting DM and reply notices (PushNotifier); one outstanding task, key `push-notify`. */
    public const PUSH_NOTIFY = 'push_notify';
    public const EXECUTOR_HEARTBEAT_FRESHNESS_SECONDS = 120;
    public const READ_MODEL_SCHEMA_RECOVERY_REASON = 'read_model_schema';
    public const TERMINAL_TASK_HISTORY_LIMIT = 100;
    public const EXECUTOR_RUN_HISTORY_LIMIT = 100;
    public const TASK_PROGRESS_HISTORY_LIMIT = 250;
    /**
     * A running rebuild with no progress line for this long counts as dead. Well above the longest
     * normal gap between lines (measured in docs/plans/rebuild_liveness).
     */
    public const STALLED_TASK_SILENT_SECONDS = 120;

    public function __construct(
        private readonly PDO $pdo,
        bool $ensureSchema = true,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        if ($ensureSchema) {
            $this->ensureSchema();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function enqueue(string $type, string $deduplicationKey, int $maxAttempts = 3): array
    {
        $this->assertAllowedType($type);
        $deduplicationKey = trim($deduplicationKey);
        if ($deduplicationKey === '') {
            throw new InvalidArgumentException('Task deduplication key is required.');
        }

        $maxAttempts = max(1, $maxAttempts);

        return $this->withImmediateTransaction(
            fn (): array => $this->enqueueWithinTransaction($type, $deduplicationKey, $maxAttempts)
        );
    }

    /**
     * @return array{status:string,task:?array<string, mixed>}
     */
    public function requestAutomaticRebuild(string $reason, int $maxAttempts = 3): array
    {
        $this->assertRecoveryReason($reason);

        return $this->withImmediateTransaction(function () use ($reason, $maxAttempts): array {
            $state = $this->recoveryStateWithinTransaction($reason);
            if ($state['status'] === 'blocked') {
                return ['status' => 'blocked', 'task' => null];
            }

            $task = $this->enqueueWithinTransaction(self::REBUILD_READ_MODEL, 'read-model', $maxAttempts);
            $now = gmdate('c');
            $upsert = $this->pdo->prepare(
                'INSERT INTO automatic_recovery_state (reason, status, task_id, updated_at, opened_at)
                 VALUES (:reason, :status, :task_id, :updated_at, NULL)
                 ON CONFLICT(reason) DO UPDATE SET
                    status = excluded.status,
                    task_id = excluded.task_id,
                    updated_at = excluded.updated_at,
                    opened_at = NULL'
            );
            $upsert->execute([
                'reason' => $reason,
                'status' => 'pending',
                'task_id' => $task['id'],
                'updated_at' => $now,
            ]);

            return ['status' => $task['enqueued'] ? 'queued' : 'already_outstanding', 'task' => $task];
        });
    }

    public function resetAutomaticRecovery(string $reason): bool
    {
        $this->assertRecoveryReason($reason);

        return $this->withImmediateTransaction(function () use ($reason): bool {
            $stmt = $this->pdo->prepare(
                'UPDATE automatic_recovery_state
                 SET status = :status, task_id = NULL, updated_at = :updated_at, opened_at = NULL
                 WHERE reason = :reason AND status = :blocked'
            );
            $stmt->execute([
                'status' => 'idle',
                'updated_at' => gmdate('c'),
                'reason' => $reason,
                'blocked' => 'blocked',
            ]);

            return $stmt->rowCount() === 1;
        });
    }

    /**
     * @return array{status:string,task_id:?int}
     */
    public function automaticRecoveryStatus(string $reason): array
    {
        $this->assertRecoveryReason($reason);
        $state = $this->recoveryStateWithinTransaction($reason);

        return ['status' => $state['status'], 'task_id' => $state['task_id']];
    }

    /**
     * Reserves the one detached-worker launch allowed for this recovery task.
     *
     * @return int|null The launch record id, or null when another request already reserved it.
     */
    public function reserveAutomaticRecoveryLaunch(string $reason, int $taskId): ?int
    {
        $this->assertRecoveryReason($reason);

        return $this->withImmediateTransaction(function () use ($reason, $taskId): ?int {
            $stmt = $this->pdo->prepare(
                'INSERT INTO automatic_recovery_launches (reason, task_id, status, created_at, completed_at)
                 VALUES (:reason, :task_id, :status, :created_at, NULL)
                 ON CONFLICT(reason, task_id) DO NOTHING'
            );
            $stmt->execute([
                'reason' => $reason,
                'task_id' => $taskId,
                'status' => 'starting',
                'created_at' => gmdate('c'),
            ]);

            return $stmt->rowCount() === 1 ? (int) $this->pdo->lastInsertId() : null;
        });
    }

    public function completeAutomaticRecoveryLaunch(int $launchId, string $status): void
    {
        if (!in_array($status, ['launched', 'failed', 'disabled', 'unavailable'], true)) {
            throw new InvalidArgumentException('Invalid automatic recovery launch status.');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE automatic_recovery_launches
             SET status = :status, completed_at = :completed_at
             WHERE id = :id AND status = :starting'
        );
        $stmt->execute([
            'id' => $launchId,
            'status' => $status,
            'starting' => 'starting',
            'completed_at' => gmdate('c'),
        ]);
    }

    /** When the recovery circuit for $reason opened (its rebuild used up its attempts), or null. */
    public function automaticRecoveryOpenedAt(string $reason): ?string
    {
        $this->assertRecoveryReason($reason);
        $stmt = $this->pdo->prepare('SELECT opened_at FROM automatic_recovery_state WHERE reason = :reason AND status = :blocked');
        $stmt->execute(['reason' => $reason, 'blocked' => 'blocked']);
        $openedAt = $stmt->fetchColumn();

        return is_string($openedAt) && $openedAt !== '' ? $openedAt : null;
    }

    /** How many tasks of $type failed for good at or after $since. */
    public function failedTaskCountSince(string $type, string $since): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM internal_tasks WHERE type = :type AND status = :failed AND completed_at >= :since'
        );
        $stmt->execute(['type' => $type, 'failed' => 'failed', 'since' => $since]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * The detached-worker start recorded for this recovery task: its status and when it was
     * started (completed_at, else created_at for a start still in progress).
     *
     * @return array{id:int,status:string,started_at:string}|null
     */
    public function automaticRecoveryLaunch(string $reason, int $taskId): ?array
    {
        $this->assertRecoveryReason($reason);
        $stmt = $this->pdo->prepare(
            'SELECT id, status, COALESCE(completed_at, created_at) AS started_at FROM automatic_recovery_launches
             WHERE reason = :reason AND task_id = :task_id'
        );
        $stmt->execute(['reason' => $reason, 'task_id' => $taskId]);
        $row = $stmt->fetch();

        return $row === false ? null : ['id' => (int) $row['id'], 'status' => (string) $row['status'], 'started_at' => (string) $row['started_at']];
    }

    /**
     * Claims the right to start another worker for this task after the last one died, reusing its
     * launch record. Only one caller wins for a given previous start.
     *
     * @return int|null the launch id to complete, or null when another request already restarted it
     */
    public function reuseAutomaticRecoveryLaunch(string $reason, int $taskId, string $previousStartedAt): ?int
    {
        $this->assertRecoveryReason($reason);

        return $this->withImmediateTransaction(function () use ($reason, $taskId, $previousStartedAt): ?int {
            $stmt = $this->pdo->prepare(
                'UPDATE automatic_recovery_launches
                 SET status = :starting, created_at = :now, completed_at = NULL
                 WHERE reason = :reason AND task_id = :task_id AND COALESCE(completed_at, created_at) = :previous'
            );
            $stmt->execute([
                'starting' => 'starting',
                'now' => gmdate('c'),
                'reason' => $reason,
                'task_id' => $taskId,
                'previous' => $previousStartedAt,
            ]);
            if ($stmt->rowCount() !== 1) {
                return null;
            }
            $id = $this->pdo->prepare('SELECT id FROM automatic_recovery_launches WHERE reason = :reason AND task_id = :task_id');
            $id->execute(['reason' => $reason, 'task_id' => $taskId]);

            return (int) $id->fetchColumn();
        });
    }

    public function automaticRecoveryLaunchStatus(string $reason, int $taskId): ?string
    {
        $this->assertRecoveryReason($reason);
        $stmt = $this->pdo->prepare(
            'SELECT status FROM automatic_recovery_launches
             WHERE reason = :reason AND task_id = :task_id'
        );
        $stmt->execute(['reason' => $reason, 'task_id' => $taskId]);
        $status = $stmt->fetchColumn();

        return is_string($status) ? $status : null;
    }

    public function recordTaskProgress(int $taskId, string $message): void
    {
        if ($taskId < 1) {
            throw new InvalidArgumentException('Task id is required for progress.');
        }

        $message = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message) ?? '');
        if ($message === '') {
            throw new InvalidArgumentException('Task progress message is required.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO task_queue_progress_events (task_id, message, created_at)
             VALUES (:task_id, :message, :created_at)'
        );
        $stmt->execute([
            'task_id' => $taskId,
            'message' => substr($message, 0, 300),
            'created_at' => gmdate('c'),
        ]);
    }

    /** @return array<string, mixed>|null */
    public function latestTaskProgress(int $taskId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, task_id, message, created_at
             FROM task_queue_progress_events
             WHERE task_id = :task_id
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute(['task_id' => $taskId]);
        $event = $stmt->fetch();

        return $event === false ? null : $event;
    }

    /**
     * One task's newest progress lines, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function taskProgress(int $taskId, int $limit = 40): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, task_id, message, created_at
             FROM task_queue_progress_events
             WHERE task_id = :task_id
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('task_id', $taskId, PDO::PARAM_INT);
        $stmt->bindValue('limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return array_reverse($stmt->fetchAll());
    }

    /** @return list<array<string, mixed>> */
    /**
     * A finished rebuild's phase times, from its "Read model: phase times:" progress lines,
     * slowest first. Empty when the lines were pruned or the rebuild wasn't resumable.
     *
     * @return list<array{phase: string, seconds: float, attempt: int}>
     */
    public function phaseTimes(int $taskId): array
    {
        $prefix = \ForumRewrite\ReadModel\ReadModelBuilder::PHASE_TIMES_PREFIX;
        $stmt = $this->pdo->prepare(
            'SELECT message FROM task_queue_progress_events
             WHERE task_id = :task_id AND substr(message, 1, :length) = :prefix
             ORDER BY id ASC'
        );
        $stmt->execute(['task_id' => $taskId, 'length' => strlen($prefix), 'prefix' => $prefix]);
        $times = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $message) {
            foreach (explode(', ', trim(substr((string) $message, strlen($prefix)))) as $part) {
                if (preg_match('/^([a-z_]+) (\d+(?:\.\d+)?) s(?: \(attempt (\d+)\))?$/', $part, $match) === 1) {
                    $times[$match[1]] = ['phase' => $match[1], 'seconds' => (float) $match[2], 'attempt' => (int) ($match[3] ?? 1)];
                }
            }
        }
        usort($times, static fn (array $a, array $b): int => $b['seconds'] <=> $a['seconds'] ?: strcmp($a['phase'], $b['phase']));

        return $times;
    }

    /**
     * How long the last finished task of this type before $beforeId took, from queued to done
     * (restarts included: what a visitor waited). Null when there is none or its times are missing.
     */
    public function previousCompletedDuration(string $type, int $beforeId): ?int
    {
        $this->assertAllowedType($type);
        $stmt = $this->pdo->prepare(
            "SELECT requested_at, completed_at FROM internal_tasks
             WHERE type = :type AND status = 'completed' AND id < :before_id
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['type' => $type, 'before_id' => $beforeId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $requested = strtotime((string) ($row['requested_at'] ?? ''));
        $completed = strtotime((string) ($row['completed_at'] ?? ''));

        return $requested === false || $completed === false ? null : max(0, $completed - $requested);
    }

    public function recentTaskProgress(int $limit = 25): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, task_id, message, created_at
             FROM task_queue_progress_events
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Retains only bounded terminal history. Active tasks and recovery state are never deleted.
     *
     * @return array{tasks:int,executor_runs:int,progress_events:int,launches:int}
     */
    public function pruneHistory(
        int $terminalTaskLimit = self::TERMINAL_TASK_HISTORY_LIMIT,
        int $executorRunLimit = self::EXECUTOR_RUN_HISTORY_LIMIT,
        int $progressLimit = self::TASK_PROGRESS_HISTORY_LIMIT,
    ): array {
        $terminalTaskLimit = max(1, $terminalTaskLimit);
        $executorRunLimit = max(1, $executorRunLimit);
        $progressLimit = max(1, $progressLimit);

        return $this->withImmediateTransaction(function () use ($terminalTaskLimit, $executorRunLimit, $progressLimit): array {
            $deleteTerminalTasks = $this->pdo->prepare(
                'DELETE FROM internal_tasks
                 WHERE status IN (:completed, :failed)
                   AND id NOT IN (
                       SELECT id FROM internal_tasks
                       WHERE status IN (:completed_recent, :failed_recent)
                       ORDER BY id DESC
                       LIMIT :limit
                   )'
            );
            $deleteTerminalTasks->bindValue('completed', 'completed');
            $deleteTerminalTasks->bindValue('failed', 'failed');
            $deleteTerminalTasks->bindValue('completed_recent', 'completed');
            $deleteTerminalTasks->bindValue('failed_recent', 'failed');
            $deleteTerminalTasks->bindValue('limit', $terminalTaskLimit, PDO::PARAM_INT);
            $deleteTerminalTasks->execute();

            $deleteExecutorRuns = $this->pdo->prepare(
                'DELETE FROM task_queue_executor_runs
                 WHERE completed_at IS NOT NULL
                   AND id NOT IN (
                       SELECT id FROM task_queue_executor_runs
                       WHERE completed_at IS NOT NULL
                       ORDER BY id DESC
                       LIMIT :limit
                   )'
            );
            $deleteExecutorRuns->bindValue('limit', $executorRunLimit, PDO::PARAM_INT);
            $deleteExecutorRuns->execute();

            $deleteProgress = $this->pdo->prepare(
                'DELETE FROM task_queue_progress_events
                 WHERE id NOT IN (
                     SELECT id FROM task_queue_progress_events
                     ORDER BY id DESC
                     LIMIT :limit
                 )'
            );
            $deleteProgress->bindValue('limit', $progressLimit, PDO::PARAM_INT);
            $deleteProgress->execute();

            $deleteLaunches = $this->pdo->prepare(
                'DELETE FROM automatic_recovery_launches
                 WHERE status != :starting
                   AND id NOT IN (
                     SELECT id FROM automatic_recovery_launches
                     WHERE status != :starting_recent
                     ORDER BY id DESC
                     LIMIT :limit
                 )'
            );
            $deleteLaunches->bindValue('starting', 'starting');
            $deleteLaunches->bindValue('starting_recent', 'starting');
            $deleteLaunches->bindValue('limit', $terminalTaskLimit, PDO::PARAM_INT);
            $deleteLaunches->execute();

            return [
                'tasks' => $deleteTerminalTasks->rowCount(),
                'executor_runs' => $deleteExecutorRuns->rowCount(),
                'progress_events' => $deleteProgress->rowCount(),
                'launches' => $deleteLaunches->rowCount(),
            ];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function claimNext(int $limit = 1, ?int $taskId = null): array
    {
        $limit = max(1, $limit);

        return $this->withImmediateTransaction(function () use ($limit, $taskId): array {
            $select = $this->pdo->prepare(
                'SELECT id
                 FROM internal_tasks
                 WHERE status = :status AND attempts < max_attempts AND (:task_id IS NULL OR id = :task_id)
                 ORDER BY CASE WHEN type = :priority_type THEN 0 ELSE 1 END, requested_at ASC, id ASC
                 LIMIT :limit'
            );
            $select->bindValue('status', 'queued');
            $select->bindValue('task_id', $taskId, $taskId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $select->bindValue('limit', $limit, PDO::PARAM_INT);
            $select->bindValue('priority_type', self::APP_UPDATE);
            $select->execute();

            $claimed = [];
            foreach ($select->fetchAll() as $row) {
                $update = $this->pdo->prepare(
                    'UPDATE internal_tasks
                     SET status = :running, attempts = attempts + 1, claimed_at = :claimed_at
                     WHERE id = :id AND status = :queued AND attempts < max_attempts'
                );
                $update->execute([
                    'running' => 'running',
                    'claimed_at' => gmdate('c'),
                    'id' => (int) $row['id'],
                    'queued' => 'queued',
                ]);
                if ($update->rowCount() !== 1) {
                    continue;
                }

                $task = $this->findById((int) $row['id']);
                if ($task !== null) {
                    $task['claimed'] = true;
                    $claimed[] = $task;
                }
            }

            return $claimed;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, type, deduplication_key, status, attempts, max_attempts, requested_at, claimed_at,
                    completed_at, failure_code, failure_message
             FROM internal_tasks
             WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 25): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, type, deduplication_key, status, attempts, max_attempts, requested_at, claimed_at,
                    completed_at, failure_code, failure_message
             FROM internal_tasks
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return array_map(fn (array $row): array => $this->hydrate($row), $stmt->fetchAll());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestByType(string $type): ?array
    {
        $this->assertAllowedType($type);

        $stmt = $this->pdo->prepare(
            'SELECT id, type, deduplication_key, status, attempts, max_attempts, requested_at, claimed_at,
                    completed_at, failure_code, failure_message
             FROM internal_tasks
             WHERE type = :type
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute(['type' => $type]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * @return array{queued:int,running:int,completed:int,failed:int}
     */
    public function counts(): array
    {
        $counts = [
            'queued' => 0,
            'running' => 0,
            'completed' => 0,
            'failed' => 0,
        ];
        $rows = $this->pdo->query(
            'SELECT status, COUNT(*) AS task_count
             FROM internal_tasks
             GROUP BY status'
        )->fetchAll();
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $row['task_count'];
            }
        }

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    public function startExecutorRun(): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO task_queue_executor_runs (status, started_at)
             VALUES (:status, :started_at)'
        );
        $stmt->execute([
            'status' => 'running',
            'started_at' => gmdate('c'),
        ]);

        return $this->requiredExecutorRun((int) $this->pdo->lastInsertId());
    }

    /**
     * @param array{recovered:int,claimed:int,completed:int,continued:int,retried:int,failed:int} $summary
     * @param list<array{id:int,status:string,failure_code:?string}> $taskOutcomes
     * @return array<string, mixed>
     */
    public function completeExecutorRun(int $id, array $summary, array $taskOutcomes): array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE task_queue_executor_runs
             SET status = :status, completed_at = :completed_at, summary_json = :summary_json,
                 task_outcomes_json = :task_outcomes_json
             WHERE id = :id AND status = :running'
        );
        $stmt->execute([
            'status' => 'completed',
            'completed_at' => gmdate('c'),
            'summary_json' => json_encode($summary, JSON_THROW_ON_ERROR),
            'task_outcomes_json' => json_encode($taskOutcomes, JSON_THROW_ON_ERROR),
            'id' => $id,
            'running' => 'running',
        ]);

        return $this->requiredExecutorRun($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function failExecutorRun(int $id, string $failureCode): array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE task_queue_executor_runs
             SET status = :status, completed_at = :completed_at, failure_code = :failure_code
             WHERE id = :id AND status = :running'
        );
        $stmt->execute([
            'status' => 'failed',
            'completed_at' => gmdate('c'),
            'failure_code' => substr($failureCode, 0, 100),
            'id' => $id,
            'running' => 'running',
        ]);

        return $this->requiredExecutorRun($id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentExecutorRuns(int $limit = 25): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, status, started_at, completed_at, failure_code, summary_json, task_outcomes_json
             FROM task_queue_executor_runs
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return array_map(fn (array $row): array => $this->hydrateExecutorRun($row), $stmt->fetchAll());
    }

    /**
     * @return array{status:string,last_completed_at:?string}
     */
    public function executorHeartbeatStatus(
        int $freshnessSeconds = self::EXECUTOR_HEARTBEAT_FRESHNESS_SECONDS,
        ?int $now = null,
    ): array {
        $run = $this->recentExecutorRuns(1)[0] ?? null;
        if ($run === null) {
            return ['status' => 'not_observed', 'last_completed_at' => null];
        }

        if ($run['status'] === 'running') {
            return ['status' => 'running', 'last_completed_at' => null];
        }

        if ($run['status'] !== 'completed' || $run['completed_at'] === null) {
            return ['status' => 'failed', 'last_completed_at' => null];
        }

        $completedAt = strtotime((string) $run['completed_at']);
        $referenceTime = $now ?? time();
        if ($completedAt === false || $completedAt < $referenceTime - max(1, $freshnessSeconds)) {
            return ['status' => 'stale', 'last_completed_at' => (string) $run['completed_at']];
        }

        return ['status' => 'fresh', 'last_completed_at' => (string) $run['completed_at']];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param string|null $claimedAt the claim the caller holds; when given, a worker whose claim was
     *        released (it went silent and another worker took over) cannot close the task
     */
    public function markCompleted(int $id, ?string $claimedAt = null): array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE internal_tasks
             SET status = :status, completed_at = :completed_at, failure_code = NULL, failure_message = NULL
             WHERE id = :id AND status = :running AND (:claimed_at IS NULL OR claimed_at = :claimed_at)'
        );
        $stmt->execute([
            'status' => 'completed',
            'completed_at' => gmdate('c'),
            'id' => $id,
            'running' => 'running',
            'claimed_at' => $claimedAt,
        ]);
        if ($stmt->rowCount() !== 1) {
            return $this->requiredTask($id);
        }

        $task = $this->requiredTask($id);
        $this->resolveAutomaticRecoveryForCompletedTask($id);

        return $task;
    }

    /**
     * Returns a claimed task to the queue without using one of its failure
     * attempts. This is for a deliberately bounded task that has more normal
     * work to continue, not a retry after an error.
     *
     * @param string|null $claimedAt as for {@see self::markCompleted()}: only that claim is
     *        handed back, so a late caller can't requeue a newer claim on the same task
     * @return array<string, mixed>
     */
    public function requeueClaimed(int $id, ?string $claimedAt = null): array
    {
        $stmt = $this->pdo->prepare(
            'UPDATE internal_tasks
             SET status = :status, attempts = MAX(attempts - 1, 0), requested_at = :requested_at,
                 claimed_at = NULL, completed_at = NULL, failure_code = NULL, failure_message = NULL
             WHERE id = :id AND status = :running AND (:claimed_at IS NULL OR claimed_at = :claimed_at)'
        );
        $stmt->execute([
            'status' => 'queued',
            'requested_at' => gmdate('c'),
            'id' => $id,
            'running' => 'running',
            'claimed_at' => $claimedAt,
        ]);

        return $this->requiredTask($id);
    }

    /**
     * @return array<string, mixed>
     */
    /** @param string|null $claimedAt as for {@see self::markCompleted()} */
    public function markFailed(int $id, string $failureCode, string $failureMessage, bool $retryable, ?string $claimedAt = null): array
    {
        $task = $this->requiredTask($id);
        if ($task['status'] !== 'running' || ($claimedAt !== null && $task['claimed_at'] !== $claimedAt)) {
            return $task;
        }

        $willRetry = $retryable && $task['attempts'] < $task['max_attempts'];
        $stmt = $this->pdo->prepare(
            'UPDATE internal_tasks
             SET status = :status, completed_at = :completed_at, failure_code = :failure_code,
                 failure_message = :failure_message, claimed_at = NULL
             WHERE id = :id AND status = :running'
        );
        $stmt->execute([
            'status' => $willRetry ? 'queued' : 'failed',
            'completed_at' => $willRetry ? null : gmdate('c'),
            'failure_code' => substr($failureCode, 0, 100),
            'failure_message' => substr($failureMessage, 0, 500),
            'id' => $id,
            'running' => 'running',
        ]);

        $updated = $this->requiredTask($id);
        if ($updated['status'] === 'failed') {
            $this->openAutomaticRecoveryCircuitForTask($id);
        }

        return $updated;
    }

    /**
     * When a running task last showed signs of life: its newest progress line written since it
     * was claimed, else the claim itself. Null when the task is not running.
     */
    public function taskHeartbeatAt(int $taskId): ?string
    {
        $task = $this->findById($taskId);
        if ($task === null || $task['status'] !== 'running' || $task['claimed_at'] === null) {
            return null;
        }

        return $this->latestProgressSince($taskId, (string) $task['claimed_at']) ?? (string) $task['claimed_at'];
    }

    /**
     * Decides whether a task's worker has died and, if so, frees the task for another worker.
     *
     * A running task is dead when it has shown no progress for $silentSeconds. A queued task whose
     * worker was started at $launchedAt is dead when that start is older than $silentSeconds and
     * nothing has written a progress line since: the worker never ran, so the start costs one
     * attempt (a worker that claims the task already spends one).
     *
     * @return 'alive'|'requeued'|'failed'|'finished' alive: leave it; requeued: start a worker;
     *         failed: attempts are used up (the recovery circuit is open); finished: nothing to do
     */
    public function releaseStalledTask(
        int $taskId,
        ?string $launchedAt = null,
        int $silentSeconds = self::STALLED_TASK_SILENT_SECONDS,
        ?int $now = null,
    ): string {
        $cutoff = gmdate('c', ($now ?? time()) - max(1, $silentSeconds));

        return $this->withImmediateTransaction(function () use ($taskId, $launchedAt, $cutoff): string {
            $task = $this->findById($taskId);
            if ($task === null || !in_array($task['status'], ['queued', 'running'], true)) {
                return 'finished';
            }

            if ($task['status'] === 'running') {
                $heartbeat = $this->latestProgressSince($taskId, (string) $task['claimed_at']) ?? (string) $task['claimed_at'];
                if ($heartbeat >= $cutoff) {
                    return 'alive';
                }
                $message = 'No progress since ' . $heartbeat . '; the worker stopped.';
                $attempts = $task['attempts'];
            } else {
                if ($launchedAt === null || $launchedAt >= $cutoff) {
                    return 'alive';
                }
                if ($this->latestProgressSince($taskId, $launchedAt) !== null) {
                    // A worker ran it and handed it back to the queue (a retryable failure).
                    return 'requeued';
                }
                $message = 'The worker started at ' . $launchedAt . ' never picked up the task.';
                $attempts = $task['attempts'] + 1;
            }

            $failed = $attempts >= $task['max_attempts'];
            $update = $this->pdo->prepare(
                'UPDATE internal_tasks
                 SET status = :status, attempts = :attempts, claimed_at = NULL, completed_at = :completed_at,
                     failure_code = :failure_code, failure_message = :failure_message
                 WHERE id = :id AND status IN (\'queued\', \'running\')'
            );
            $update->execute([
                'status' => $failed ? 'failed' : 'queued',
                'attempts' => $attempts,
                'completed_at' => $failed ? gmdate('c') : null,
                'failure_code' => 'worker_interrupted',
                'failure_message' => substr($message, 0, 500),
                'id' => $taskId,
            ]);
            if ($failed) {
                $this->openAutomaticRecoveryCircuitForTask($taskId);
            }

            return $failed ? 'failed' : 'requeued';
        });
    }

    public function recoverAbandonedRunning(int $olderThanSeconds = 900): int
    {
        $cutoff = gmdate('c', time() - max(1, $olderThanSeconds));

        // Rebuilds go by their progress lines, not their claim's age: a long rebuild that keeps
        // reporting is alive however old its claim, and a silent one is dead well before 900 s.
        $released = 0;
        $running = $this->pdo->prepare('SELECT id FROM internal_tasks WHERE status = :running AND type = :type');
        $running->execute(['running' => 'running', 'type' => self::REBUILD_READ_MODEL]);
        foreach ($running->fetchAll(PDO::FETCH_COLUMN) as $rebuildId) {
            $released += $this->releaseStalledTask((int) $rebuildId) === 'alive' ? 0 : 1;
        }

        return $released + $this->withImmediateTransaction(function () use ($cutoff): int {
            $retry = $this->pdo->prepare(
                'UPDATE internal_tasks
                 SET status = :queued, claimed_at = NULL, failure_code = :failure_code, failure_message = :failure_message
                 WHERE status = :running AND claimed_at < :cutoff AND attempts < max_attempts AND type <> :rebuild'
            );
            $retry->execute([
                'queued' => 'queued',
                'failure_code' => 'worker_interrupted',
                'failure_message' => 'A worker claim expired before completion.',
                'running' => 'running',
                'cutoff' => $cutoff,
                'rebuild' => self::REBUILD_READ_MODEL,
            ]);
            $recovered = $retry->rowCount();

            $fail = $this->pdo->prepare(
                'UPDATE internal_tasks
                 SET status = :failed, completed_at = :completed_at, failure_code = :failure_code,
                     failure_message = :failure_message
                 WHERE status = :running AND claimed_at < :cutoff AND attempts >= max_attempts AND type <> :rebuild'
            );
            $fail->execute([
                'failed' => 'failed',
                'completed_at' => gmdate('c'),
                'failure_code' => 'worker_interrupted',
                'failure_message' => 'A worker claim expired after the final allowed attempt.',
                'running' => 'running',
                'cutoff' => $cutoff,
                'rebuild' => self::REBUILD_READ_MODEL,
            ]);

            if ($fail->rowCount() > 0) {
                $openCircuit = $this->pdo->prepare(
                    'UPDATE automatic_recovery_state
                     SET status = :status, updated_at = :updated_at, opened_at = :opened_at
                     WHERE status = :pending AND task_id IN (
                        SELECT id FROM internal_tasks
                        WHERE status = :failed AND failure_code = :failure_code
                     )'
                );
                $now = gmdate('c');
                $openCircuit->execute([
                    'status' => 'blocked',
                    'updated_at' => $now,
                    'opened_at' => $now,
                    'pending' => 'pending',
                    'failed' => 'failed',
                    'failure_code' => 'worker_interrupted',
                ]);
            }

            return $recovered + $fail->rowCount();
        });
    }

    /** The newest progress line for a task written at or after $since, or null. */
    private function latestProgressSince(int $taskId, string $since): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT MAX(created_at) FROM task_queue_progress_events WHERE task_id = :task_id AND created_at >= :since'
        );
        $stmt->execute(['task_id' => $taskId, 'since' => $since]);
        $latest = $stmt->fetchColumn();

        return is_string($latest) && $latest !== '' ? $latest : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findOutstanding(string $type, string $deduplicationKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, type, deduplication_key, status, attempts, max_attempts, requested_at, claimed_at,
                    completed_at, failure_code, failure_message
             FROM internal_tasks
             WHERE type = :type AND deduplication_key = :deduplication_key
               AND status IN ("queued", "running")
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([
            'type' => $type,
            'deduplication_key' => $deduplicationKey,
        ]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function enqueueWithinTransaction(string $type, string $deduplicationKey, int $maxAttempts): array
    {
        $this->assertAllowedType($type);
        if (trim($deduplicationKey) === '') throw new InvalidArgumentException('Task key required.');
        $maxAttempts = max(1, $maxAttempts);
        $existing = $this->findOutstanding($type, $deduplicationKey);
        if ($existing !== null) {
            $existing['enqueued'] = false;
            return $existing;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO internal_tasks (type, deduplication_key, status, attempts, max_attempts, requested_at)
             VALUES (:type, :deduplication_key, :status, 0, :max_attempts, :requested_at)'
        );
        $insert->execute([
            'type' => $type,
            'deduplication_key' => $deduplicationKey,
            'status' => 'queued',
            'max_attempts' => $maxAttempts,
            'requested_at' => gmdate('c'),
        ]);

        $task = $this->findById((int) $this->pdo->lastInsertId());
        if ($task === null) {
            throw new \RuntimeException('Unable to load queued task.');
        }

        $task['enqueued'] = true;
        return $task;
    }

    /**
     * @return array{status:string,task_id:?int}
     */
    private function recoveryStateWithinTransaction(string $reason): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT status, task_id FROM automatic_recovery_state WHERE reason = :reason'
        );
        $stmt->execute(['reason' => $reason]);
        $state = $stmt->fetch();

        return $state === false
            ? ['status' => 'idle', 'task_id' => null]
            : ['status' => (string) $state['status'], 'task_id' => $state['task_id'] === null ? null : (int) $state['task_id']];
    }

    private function resolveAutomaticRecoveryForCompletedTask(int $taskId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE automatic_recovery_state
             SET status = :status, task_id = NULL, updated_at = :updated_at, opened_at = NULL
             WHERE task_id = :task_id AND status = :pending'
        );
        $stmt->execute([
            'status' => 'idle',
            'updated_at' => gmdate('c'),
            'task_id' => $taskId,
            'pending' => 'pending',
        ]);
    }

    private function openAutomaticRecoveryCircuitForTask(int $taskId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE automatic_recovery_state
             SET status = :status, updated_at = :updated_at, opened_at = :opened_at
             WHERE task_id = :task_id AND status = :pending'
        );
        $now = gmdate('c');
        $stmt->execute([
            'status' => 'blocked',
            'updated_at' => $now,
            'opened_at' => $now,
            'task_id' => $taskId,
            'pending' => 'pending',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requiredTask(int $id): array
    {
        $task = $this->findById($id);
        if ($task === null) {
            throw new InvalidArgumentException('Task does not exist: ' . $id);
        }

        return $task;
    }

    /**
     * @return array<string, mixed>
     */
    private function requiredExecutorRun(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, status, started_at, completed_at, failure_code, summary_json, task_outcomes_json
             FROM task_queue_executor_runs
             WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $run = $stmt->fetch();
        if ($run === false) {
            throw new InvalidArgumentException('Executor run does not exist: ' . $id);
        }

        return $this->hydrateExecutorRun($run);
    }

    private function assertAllowedType(string $type): void
    {
        if (!in_array($type, [self::RETRACTION_SWEEP, self::REBUILD_READ_MODEL, self::FAST_SCORE_SWEEP, self::LOCAL_SCORE_SWEEP, self::LOCAL_META_TRAIN, self::PUBLISH_OFFLINE_SNAPSHOT, self::AGENT_REPLY, self::APP_UPDATE, self::INSTANCE_IMPORT, self::PUSH_NOTIFY], true)) {
            throw new InvalidArgumentException('Unsupported internal task type: ' . $type);
        }
    }

    private function assertRecoveryReason(string $reason): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,99}$/', $reason) !== 1) {
            throw new InvalidArgumentException('Invalid automatic recovery reason.');
        }
    }

    private function ensureSchema(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS internal_tasks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                type TEXT NOT NULL,
                deduplication_key TEXT NOT NULL,
                status TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                max_attempts INTEGER NOT NULL,
                requested_at TEXT NOT NULL,
                claimed_at TEXT NULL,
                completed_at TEXT NULL,
                failure_code TEXT NULL,
                failure_message TEXT NULL
            )'
        );
        $this->pdo->exec(
            "CREATE UNIQUE INDEX IF NOT EXISTS internal_tasks_outstanding_unique
             ON internal_tasks (type, deduplication_key)
             WHERE status IN ('queued', 'running')"
        );
        $this->pdo->exec(
            'CREATE INDEX IF NOT EXISTS internal_tasks_claimable
             ON internal_tasks (status, requested_at, id)'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS task_queue_executor_runs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                status TEXT NOT NULL,
                started_at TEXT NOT NULL,
                completed_at TEXT NULL,
                failure_code TEXT NULL,
                summary_json TEXT NOT NULL DEFAULT \'{}\',
                task_outcomes_json TEXT NOT NULL DEFAULT \'[]\'
            )'
        );
        $this->pdo->exec(
            'CREATE INDEX IF NOT EXISTS task_queue_executor_runs_recent
             ON task_queue_executor_runs (id DESC)'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS automatic_recovery_state (
                reason TEXT PRIMARY KEY,
                status TEXT NOT NULL,
                task_id INTEGER NULL,
                updated_at TEXT NOT NULL,
                opened_at TEXT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS automatic_recovery_launches (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reason TEXT NOT NULL,
                task_id INTEGER NOT NULL,
                status TEXT NOT NULL,
                created_at TEXT NOT NULL,
                completed_at TEXT NULL,
                UNIQUE (reason, task_id)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS task_queue_progress_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                task_id INTEGER NOT NULL,
                message TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE INDEX IF NOT EXISTS task_queue_progress_events_task_recent
             ON task_queue_progress_events (task_id, id DESC)'
        );
    }

    /**
     * @template T
     * @param callable():T $callback
     * @return T
     */
    private function withImmediateTransaction(callable $callback): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $callback();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $throwable) {
            try {
                $this->pdo->exec('ROLLBACK');
            } catch (\Throwable) {
                // Preserve the original task-store error when SQLite already
                // ended the transaction after a statement failure.
            }

            throw $throwable;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['attempts'] = (int) $row['attempts'];
        $row['max_attempts'] = (int) $row['max_attempts'];

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrateExecutorRun(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['summary'] = json_decode((string) $row['summary_json'], true, 512, JSON_THROW_ON_ERROR);
        $row['task_outcomes'] = json_decode((string) $row['task_outcomes_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($row['summary_json'], $row['task_outcomes_json']);

        return $row;
    }
}
