<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\TaskQueue\AutomaticReadModelRebuild;
use ForumRewrite\TaskQueue\DetachedTaskQueueLauncher;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

/** A page request restarts a rebuild worker that died, within the task's attempts. */
final class AutomaticReadModelRebuildTest
{
    private const REASON = SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON;

    public function testFirstRequestStartsOneWorkerAndALiveOneIsLeftAlone(): void
    {
        [$rebuild, , $starts] = $this->fixture();

        assertSame('rebuilding', $rebuild->request(self::REASON));
        assertSame('rebuilding', $rebuild->request(self::REASON));
        assertSame(1, $starts->count);
    }

    public function testSilentRunningWorkerIsReplacedOnce(): void
    {
        [$rebuild, $pdo, $starts] = $this->fixture();
        $rebuild->request(self::REASON);
        $store = new SqliteTaskQueueStore($pdo);
        $task = $store->claimNext()[0];
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '2000-01-01T00:00:00+00:00'");

        assertSame('rebuilding', $rebuild->request(self::REASON));
        assertSame('rebuilding', $rebuild->request(self::REASON));

        assertSame(2, $starts->count);
        $after = $store->findById($task['id']);
        assertSame('queued', $after['status']);
        assertSame('worker_interrupted', $after['failure_code']);
    }

    public function testWorkerThatNeverStartsUsesUpAttemptsThenStops(): void
    {
        [$rebuild, $pdo, $starts] = $this->fixture();
        $rebuild->request(self::REASON);
        for ($i = 0; $i < 3; $i++) {
            $pdo->exec("UPDATE automatic_recovery_launches SET created_at = '2000-01-01T00:00:00+00:00', completed_at = '2000-01-01T00:00:00+00:00'");
            $state = $rebuild->request(self::REASON);
        }

        assertSame('failed', $state);
        assertSame('attempts_used_up', $rebuild->failure()['reason']);
        assertSame('3 of 3', $rebuild->failure()['attempts']);
        assertStringContains('never picked up the task', $rebuild->failure()['error']);
        assertSame(3, $starts->count);
        assertSame('blocked', (new SqliteTaskQueueStore($pdo))->automaticRecoveryStatus(self::REASON)['status']);
    }

    public function testReplacedWorkerCannotCloseTheTask(): void
    {
        [$rebuild, $pdo] = $this->fixture();
        $rebuild->request(self::REASON);
        $store = new SqliteTaskQueueStore($pdo);
        $old = $store->claimNext()[0];
        $pdo->exec("UPDATE internal_tasks SET claimed_at = '2000-01-01T00:00:00+00:00'");
        $rebuild->request(self::REASON);
        $new = $store->claimNext()[0];

        assertSame('running', $store->markCompleted($old['id'], '2000-01-01T00:00:00+00:00')['status']);
        assertSame('running', $store->markFailed($old['id'], 'x', 'x', true, '2000-01-01T00:00:00+00:00')['status']);
        assertSame('completed', $store->markCompleted($new['id'], $new['claimed_at'])['status']);
    }

    public function testFailedRebuildTriesAgainAfterTheDelayAtMostThreeTimesADay(): void
    {
        [$rebuild, $pdo, $starts, $at] = $this->fixture();
        $rebuild->request(self::REASON);
        for ($i = 0; $i < 3; $i++) {
            $pdo->exec("UPDATE automatic_recovery_launches SET created_at = '2000-01-01T00:00:00+00:00', completed_at = '2000-01-01T00:00:00+00:00'");
            $rebuild->request(self::REASON);
        }
        assertSame('failed', $rebuild->request(self::REASON));
        // A time, not "none today". Not compared with today's date: within the last few minutes
        // before midnight UTC the next try falls on tomorrow (failed at 23:56Z, 2026-12-20).
        $nextTry = strtotime((string) $rebuild->failure()['next_try']);
        assertTrue($nextTry !== false && $nextTry >= time() - 5 && $nextTry <= time() + AutomaticReadModelRebuild::AUTOMATIC_RETRY_AFTER_SECONDS + 5, 'the page says when it tries again');
        $soon = $at(time() + 60);
        assertSame('failed', $soon->request(self::REASON));
        assertSame(3, $starts->count);

        $later = $at(time() + AutomaticReadModelRebuild::AUTOMATIC_RETRY_AFTER_SECONDS + 1);
        assertSame('rebuilding', $later->request(self::REASON));
        assertSame(4, $starts->count);

        // Three more rebuilds failed today: no more automatic tries.
        $store = new SqliteTaskQueueStore($pdo);
        $pdo->exec("UPDATE internal_tasks SET status = 'failed', completed_at = '" . gmdate('c') . "' WHERE status IN ('queued', 'running')");
        for ($i = 0; $i < 2; $i++) {
            $pdo->exec("INSERT INTO internal_tasks (type, deduplication_key, status, attempts, max_attempts, requested_at, completed_at) VALUES ('rebuild_read_model', 'old-$i', 'failed', 3, 3, '" . gmdate('c') . "', '" . gmdate('c') . "')");
        }
        $pdo->exec("UPDATE automatic_recovery_state SET status = 'blocked', opened_at = '" . gmdate('c', time() - 3600) . "'");
        assertSame('failed', $later->request(self::REASON));
        assertSame('none today', $later->failure()['next_try']);
        assertSame(4, $starts->count);
        assertSame('blocked', $store->automaticRecoveryStatus(self::REASON)['status']);
    }

    public function testHostThatCannotStartAWorkerIsTriedAgainAfterTheDelay(): void
    {
        [, $pdo, , $at, $launcherFor] = $this->fixture();
        $failing = new AutomaticReadModelRebuild(dirname(__DIR__), $this->queuePath, $launcherFor(false));
        assertSame('failed', $failing->request(self::REASON));
        assertSame('worker_unavailable', $failing->failure()['reason']);
        assertTrue(isset($failing->failure()['next_try']));
        assertSame('failed', $failing->request(self::REASON));

        $pdo->exec("UPDATE automatic_recovery_launches SET created_at = '2000-01-01T00:00:00+00:00', completed_at = '2000-01-01T00:00:00+00:00'");
        assertSame('rebuilding', $at(time())->request(self::REASON));
    }

    private string $queuePath = '';

    /** @return array{AutomaticReadModelRebuild, PDO, object, \Closure(int): AutomaticReadModelRebuild, \Closure(bool): DetachedTaskQueueLauncher} */
    private function fixture(): array
    {
        putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=true');
        $directory = sys_get_temp_dir() . '/automatic-rebuild-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $queuePath = $directory . '/tasks.sqlite3';
        $starts = new class {
            public int $count = 0;
        };
        $this->queuePath = $queuePath;
        $launcherFor = static fn (bool $succeeds): DetachedTaskQueueLauncher => new DetachedTaskQueueLauncher(dirname(__DIR__), $queuePath, static function () use ($starts, $succeeds): bool {
            $starts->count++;
            return $succeeds;
        });
        $launcher = $launcherFor(true);
        register_shutdown_function(static function () use ($directory): void {
            putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
            array_map('unlink', glob($directory . '/*') ?: []);
            @rmdir($directory);
        });

        $at = static fn (int $now): AutomaticReadModelRebuild => new AutomaticReadModelRebuild(dirname(__DIR__), $queuePath, $launcher, $now);

        return [new AutomaticReadModelRebuild(dirname(__DIR__), $queuePath, $launcher), new PDO('sqlite:' . $queuePath), $starts, $at, $launcherFor];
    }
}
