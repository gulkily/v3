<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

final class TaskQueueStoreTest
{
    public function testEnqueueDeduplicatesOutstandingTask(): void
    {
        $store = $this->store();
        $first = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        $second = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');

        assertSame(true, $first['enqueued']);
        assertSame(false, $second['enqueued']);
        assertSame($first['id'], $second['id']);
    }

    public function testALateRequeueLeavesANewerClaimRunning(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteTaskQueueStore($pdo);
        $task = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        $id = (int) $task['id'];
        $store->claimNext(1, $id);
        // The first slice's claim, then it goes silent long enough to be released.
        $original = '2026-01-01T00:00:00+00:00';
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '{$original}' WHERE id = {$id}");
        assertSame('requeued', $store->releaseStalledTask($id));
        $replacement = $store->claimNext(1, $id)[0];
        assertSame(false, $replacement['claimed_at'] === $original);

        $late = $store->requeueClaimed($id, $original);

        assertSame('running', $late['status']);
        assertSame($replacement['claimed_at'], $late['claimed_at']);
        assertSame((int) $replacement['attempts'], (int) $late['attempts']);
        assertSame('completed', $store->markCompleted($id, (string) $replacement['claimed_at'])['status']);
    }

    public function testPhaseTimesComeFromTheRebuildsSummaryLinesSlowestFirst(): void
    {
        $store = $this->store();
        $task = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        $other = $store->enqueue(SqliteTaskQueueStore::PUBLISH_OFFLINE_SNAPSHOT, 'offline');
        $store->recordTaskProgress((int) $task['id'], 'Read model: index posts complete (1244.0 ms).');
        $store->recordTaskProgress((int) $task['id'], 'Read model: phase times: create_schema 0.0 s, index_posts 1.2 s, index_thread_labels 6.7 s (attempt 2)');
        $store->recordTaskProgress((int) $task['id'], 'Read model: phase times: index_activity_evidence 3.6 s (attempt 3)');
        $store->recordTaskProgress((int) $other['id'], 'Read model: phase times: index_posts 99.0 s');

        assertSame([
            ['phase' => 'index_thread_labels', 'seconds' => 6.7, 'attempt' => 2],
            ['phase' => 'index_activity_evidence', 'seconds' => 3.6, 'attempt' => 3],
            ['phase' => 'index_posts', 'seconds' => 1.2, 'attempt' => 1],
            ['phase' => 'create_schema', 'seconds' => 0.0, 'attempt' => 1],
        ], $store->phaseTimes((int) $task['id']));
        assertSame([], $store->phaseTimes(999));
    }

    public function testEnqueueDeduplicatesOutstandingFastScoreSweep(): void
    {
        $store = $this->store();
        $first = $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score');
        $second = $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score');

        assertSame(true, $first['enqueued']);
        assertSame(false, $second['enqueued']);
        assertSame($first['id'], $second['id']);
    }

    public function testEnqueueDeduplicatesOutstandingOfflineSnapshotPublication(): void
    {
        $store = $this->store();
        $first = $store->enqueue(SqliteTaskQueueStore::PUBLISH_OFFLINE_SNAPSHOT, 'offline-snapshot');
        $second = $store->enqueue(SqliteTaskQueueStore::PUBLISH_OFFLINE_SNAPSHOT, 'offline-snapshot');

        assertSame(true, $first['enqueued']);
        assertSame(false, $second['enqueued']);
        assertSame($first['id'], $second['id']);
    }

    public function testRequeueClaimedDoesNotSpendAWorkerFailureAttempt(): void
    {
        $store = $this->store();
        $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score');
        $claimed = $store->claimNext()[0];

        $requeued = $store->requeueClaimed($claimed['id']);

        assertSame('queued', $requeued['status']);
        assertSame(0, $requeued['attempts']);
    }

    public function testClaimIsAtomicAndIncrementsAttemptCount(): void
    {
        $store = $this->store();
        $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');

        $first = $store->claimNext();
        $second = $store->claimNext();

        assertSame(1, count($first));
        assertSame('running', $first[0]['status']);
        assertSame(1, $first[0]['attempts']);
        assertSame(true, $first[0]['claimed']);
        assertSame([], $second);
    }

    public function testRetryableFailureReturnsTaskToQueueUntilAttemptLimit(): void
    {
        $store = $this->store();
        $task = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model', 2);

        $claimed = $store->claimNext()[0];
        $retry = $store->markFailed($claimed['id'], 'temporary', 'Try again.', true);
        $lastClaim = $store->claimNext()[0];
        $failed = $store->markFailed($lastClaim['id'], 'temporary', 'Still unavailable.', true);

        assertSame('queued', $retry['status']);
        assertSame(1, $retry['attempts']);
        assertSame('failed', $failed['status']);
        assertSame(2, $failed['attempts']);
        assertSame($task['id'], $failed['id']);
    }

    public function testRecoverAbandonedRunningTaskRequeuesIt(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteTaskQueueStore($pdo);
        $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        $claimed = $store->claimNext()[0];
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '2000-01-01T00:00:00+00:00' WHERE id = " . $claimed['id']);
        assertSame(1, $claimed['attempts']);

        $recovered = $store->recoverAbandonedRunning();
        $task = $store->findById($claimed['id']);

        assertSame(1, $recovered);
        assertSame('queued', $task['status']);
        assertSame('worker_interrupted', $task['failure_code']);
    }

    public function testRebuildWithRecentProgressIsAliveHoweverOldItsClaim(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteTaskQueueStore($pdo);
        $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        $claimed = $store->claimNext()[0];
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '2000-01-01T00:00:00+00:00' WHERE id = " . $claimed['id']);
        $store->recordTaskProgress($claimed['id'], 'Read model: index posts (100/200).');

        assertSame(0, $store->recoverAbandonedRunning());
        assertSame('running', $store->findById($claimed['id'])['status']);
        assertSame('alive', $store->releaseStalledTask($claimed['id']));
    }

    public function testSilentRunningRebuildIsRequeuedThenFailsOnItsLastAttempt(): void
    {
        $store = $this->store();
        $request = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, 2);
        $taskId = $request['task']['id'];
        $now = time();

        $store->claimNext();
        $store->recordTaskProgress($taskId, 'Read model: index posts...');
        assertSame('alive', $store->releaseStalledTask($taskId, null, 120, $now));
        assertSame('requeued', $store->releaseStalledTask($taskId, null, 120, $now + 121));
        $task = $store->findById($taskId);
        assertSame('queued', $task['status']);
        assertSame('worker_interrupted', $task['failure_code']);
        assertTrue(str_contains((string) $task['failure_message'], 'No progress since'));

        $store->claimNext();
        assertSame('failed', $store->releaseStalledTask($taskId, null, 120, $now + 300));
        assertSame('failed', $store->findById($taskId)['status']);
        assertSame('blocked', $store->automaticRecoveryStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON)['status']);
    }

    public function testQueuedTaskWhoseWorkerNeverStartedSpendsAnAttempt(): void
    {
        $store = $this->store();
        $request = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, 2);
        $taskId = $request['task']['id'];
        $launchedAt = gmdate('c', time() - 200);

        assertSame('alive', $store->releaseStalledTask($taskId, gmdate('c')));
        assertSame('requeued', $store->releaseStalledTask($taskId, $launchedAt));
        assertSame(1, $store->findById($taskId)['attempts']);
        assertSame('failed', $store->releaseStalledTask($taskId, $launchedAt));
        assertSame('finished', $store->releaseStalledTask($taskId, $launchedAt));
    }

    public function testQueuedTaskThatAWorkerRanAndHandedBackKeepsItsAttempts(): void
    {
        $store = $this->store();
        $request = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON);
        $taskId = $request['task']['id'];
        $launchedAt = gmdate('c', time() - 200);
        $store->claimNext();
        $store->recordTaskProgress($taskId, 'Read model: worker started.');
        $store->markFailed($taskId, 'read_model_rebuild_failed', 'Test failure.', true);

        assertSame('requeued', $store->releaseStalledTask($taskId, $launchedAt));
        assertSame(1, $store->findById($taskId)['attempts']);
    }

    public function testTaskHeartbeatIsTheNewestProgressSinceTheClaim(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteTaskQueueStore($pdo);
        $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        $claimed = $store->claimNext()[0];
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '2000-01-01T00:00:00+00:00' WHERE id = " . $claimed['id']);
        $pdo->exec("INSERT INTO task_queue_progress_events (task_id, message, created_at) VALUES (" . $claimed['id'] . ", 'old', '1999-01-01T00:00:00+00:00')");

        assertSame('2000-01-01T00:00:00+00:00', $store->taskHeartbeatAt($claimed['id']));
        $store->recordTaskProgress($claimed['id'], 'new');
        assertTrue($store->taskHeartbeatAt($claimed['id']) > '2026-01-01');
    }

    public function testRejectsUnknownTaskType(): void
    {
        $store = $this->store();

        try {
            $store->enqueue('shell_command', 'anything');
        } catch (InvalidArgumentException $exception) {
            assertSame('Unsupported internal task type: shell_command', $exception->getMessage());
            return;
        }

        throw new RuntimeException('Expected unsupported task type to be rejected.');
    }

    public function testExecutorRunHistoryCapturesSafeTaskOutcomes(): void
    {
        $store = $this->store();
        $run = $store->startExecutorRun();
        $completed = $store->completeExecutorRun($run['id'], [
            'recovered' => 0,
            'claimed' => 1,
            'completed' => 1,
            'continued' => 0,
            'retried' => 0,
            'failed' => 0,
        ], [['id' => 9, 'status' => 'completed', 'failure_code' => null]]);

        assertSame('completed', $completed['status']);
        assertTrue($completed['completed_at'] !== null);
        assertSame(1, $completed['summary']['claimed']);
        assertSame([['id' => 9, 'status' => 'completed', 'failure_code' => null]], $completed['task_outcomes']);
        assertSame($run['id'], $store->recentExecutorRuns(1)[0]['id']);
    }

    public function testExecutorHeartbeatDistinguishesFreshAndStaleCompletedRuns(): void
    {
        $store = $this->store();
        $run = $store->startExecutorRun();
        $completed = $store->completeExecutorRun($run['id'], [
            'recovered' => 0,
            'claimed' => 0,
            'completed' => 0,
            'continued' => 0,
            'retried' => 0,
            'failed' => 0,
        ], []);

        assertSame('fresh', $store->executorHeartbeatStatus(120, strtotime($completed['completed_at']))['status']);
        assertSame('stale', $store->executorHeartbeatStatus(120, strtotime($completed['completed_at']) + 121)['status']);
    }

    public function testAutomaticRebuildCircuitBlocksAfterTerminalFailureUntilReset(): void
    {
        $store = $this->store();
        $first = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, 1);
        $same = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, 1);
        $claimed = $store->claimNext()[0];
        $store->markFailed($claimed['id'], 'test_failure', 'Test failure.', true);

        assertSame('queued', $first['status']);
        assertSame('already_outstanding', $same['status']);
        assertSame($first['task']['id'], $same['task']['id']);
        assertSame('blocked', $store->automaticRecoveryStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON)['status']);
        assertSame('blocked', $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON)['status']);
        assertSame(true, $store->resetAutomaticRecovery(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON));
        assertSame('queued', $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON)['status']);
    }

    public function testAutomaticRebuildCircuitOpensForAnAbandonedFinalAttempt(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteTaskQueueStore($pdo);
        $request = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, 1);
        $claimed = $store->claimNext()[0];
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '2000-01-01T00:00:00+00:00' WHERE id = " . $claimed['id']);

        assertSame(1, $store->recoverAbandonedRunning());
        assertSame($request['task']['id'], $claimed['id']);
        assertSame('blocked', $store->automaticRecoveryStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON)['status']);
    }

    public function testAutomaticRecoveryReservesOnlyOneDetachedLaunchPerTask(): void
    {
        $store = $this->store();
        $request = $store->requestAutomaticRebuild(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON);
        $taskId = $request['task']['id'];

        $launchId = $store->reserveAutomaticRecoveryLaunch(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, $taskId);

        assertTrue($launchId !== null);
        assertSame(null, $store->reserveAutomaticRecoveryLaunch(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, $taskId));
        assertSame('starting', $store->automaticRecoveryLaunchStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, $taskId));

        $store->completeAutomaticRecoveryLaunch($launchId, 'launched');

        assertSame('launched', $store->automaticRecoveryLaunchStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, $taskId));
    }

    public function testPruneHistoryRetainsActiveTaskAndBoundsTerminalRecords(): void
    {
        $store = $this->store();
        $first = $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'first');
        $store->markCompleted($store->claimNext()[0]['id']);
        $second = $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'second');
        $store->markCompleted($store->claimNext()[0]['id']);
        $active = $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'active');
        $store->recordTaskProgress($first['id'], 'first checkpoint');
        $store->recordTaskProgress($second['id'], 'second checkpoint');
        $firstRun = $store->startExecutorRun();
        $store->completeExecutorRun($firstRun['id'], $this->emptyRunSummary(), []);
        $secondRun = $store->startExecutorRun();
        $store->completeExecutorRun($secondRun['id'], $this->emptyRunSummary(), []);

        $pruned = $store->pruneHistory(1, 1, 1);

        assertSame(1, $pruned['tasks']);
        assertSame(1, $pruned['executor_runs']);
        assertSame(1, $pruned['progress_events']);
        assertSame(null, $store->findById($first['id']));
        assertSame('completed', $store->findById($second['id'])['status']);
        assertSame('queued', $store->findById($active['id'])['status']);
        assertSame(1, count($store->recentExecutorRuns(10)));
        assertSame('second checkpoint', $store->recentTaskProgress(10)[0]['message']);
    }

    /** @return array{recovered:int,claimed:int,completed:int,continued:int,retried:int,failed:int} */
    private function emptyRunSummary(): array
    {
        return ['recovered' => 0, 'claimed' => 0, 'completed' => 0, 'continued' => 0, 'retried' => 0, 'failed' => 0];
    }

    private function store(): SqliteTaskQueueStore
    {
        return new SqliteTaskQueueStore(new PDO('sqlite::memory:'));
    }
}
