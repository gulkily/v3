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

    /** @return array{AutomaticReadModelRebuild, PDO, object} */
    private function fixture(): array
    {
        putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=true');
        $directory = sys_get_temp_dir() . '/automatic-rebuild-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $queuePath = $directory . '/tasks.sqlite3';
        $starts = new class {
            public int $count = 0;
        };
        $launcher = new DetachedTaskQueueLauncher(dirname(__DIR__), $queuePath, static function () use ($starts): bool {
            $starts->count++;
            return true;
        });
        register_shutdown_function(static function () use ($directory): void {
            putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
            array_map('unlink', glob($directory . '/*') ?: []);
            @rmdir($directory);
        });

        return [new AutomaticReadModelRebuild(dirname(__DIR__), $queuePath, $launcher), new PDO('sqlite:' . $queuePath), $starts];
    }
}
