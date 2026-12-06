<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\TaskQueue\DetachedTaskQueueLauncher;

final class DetachedTaskQueueLauncherTest
{
    public function testLauncherUsesOnlyTheApplicationQueueWorkerWhenEnabled(): void
    {
        $previous = getenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=true');
        $command = '';

        try {
            $launcher = new DetachedTaskQueueLauncher(
                dirname(__DIR__),
                '/tmp/private queue.sqlite3',
                static function (string $candidate) use (&$command): bool {
                    $command = $candidate;
                    return true;
                },
            );

            assertSame('launched', $launcher->launchQueuedWorker());
        } finally {
            $previous === false ? putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED') : putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=' . $previous);
        }

        assertStringContains('scripts/task_queue.php', $command);
        assertStringContains('run --quiet --limit=1', $command);
        assertStringContains('--queue-database-path=', $command);
        assertStringNotContains('FORUM_TASK_QUEUE_EMERGENCY_LAUNCHER', $command);
    }

    public function testLauncherDoesNotStartAProcessWhenDisabled(): void
    {
        $previous = getenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        $started = false;

        try {
            $launcher = new DetachedTaskQueueLauncher(
                dirname(__DIR__),
                '/tmp/queue.sqlite3',
                static function () use (&$started): bool {
                    $started = true;
                    return true;
                },
            );

            assertSame('disabled', $launcher->launchQueuedWorker());
        } finally {
            $previous === false ? putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED') : putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=' . $previous);
        }

        assertSame(false, $started);
    }

    public function testRealStartLogsTheWorkersOutputAndExitStatus(): void
    {
        $root = sys_get_temp_dir() . '/launcher-log-' . bin2hex(random_bytes(6));
        mkdir($root . '/scripts', 0777, true);
        mkdir($root . '/queue');
        file_put_contents($root . '/scripts/task_queue.php', "<?php fwrite(STDERR, \"PHP Fatal error: Allowed memory size exhausted\\n\"); exit(3);\n");
        $queuePath = $root . '/queue/tasks.sqlite3';
        try {
            assertSame('launched', (new DetachedTaskQueueLauncher($root, $queuePath))->launchForRebuild());
            $log = DetachedTaskQueueLauncher::workerLogPath($queuePath);
            for ($i = 0; $i < 100 && !str_contains((string) @file_get_contents($log), 'exited'); $i++) {
                usleep(50000);
            }
            $tail = DetachedTaskQueueLauncher::logTail($queuePath);

            assertSame(3, count($tail));
            assertStringContains('=== worker started at ', $tail[0]);
            assertStringContains('Allowed memory size exhausted', $tail[1]);
            assertStringContains('=== worker exited with status 3 at ', $tail[2]);
            assertSame(['=== worker exited with status 3 at ' . substr($tail[2], 35)], DetachedTaskQueueLauncher::logTail($queuePath, 1));
        } finally {
            array_map('unlink', glob($root . '/queue/*') ?: []);
            @unlink($root . '/scripts/task_queue.php');
            @rmdir($root . '/queue');
            @rmdir($root . '/scripts');
            @rmdir($root);
        }
    }

    public function testLogIsRotatedPastItsLimitAndMissingLogHasNoTail(): void
    {
        $root = sys_get_temp_dir() . '/launcher-rotate-' . bin2hex(random_bytes(6));
        mkdir($root . '/scripts', 0777, true);
        file_put_contents($root . '/scripts/task_queue.php', "<?php exit(0);\n");
        $queuePath = $root . '/tasks.sqlite3';
        $log = DetachedTaskQueueLauncher::workerLogPath($queuePath);
        try {
            assertSame([], DetachedTaskQueueLauncher::logTail($queuePath));
            file_put_contents($log, str_repeat("old line\n", 40000));
            (new DetachedTaskQueueLauncher($root, $queuePath))->launchForRebuild();

            assertTrue(is_file($log . '.1'), 'the full log moved aside');
            assertTrue(filesize($log) < 1000, 'the new log starts small');
        } finally {
            for ($i = 0; $i < 100 && !str_contains((string) @file_get_contents($log), 'exited'); $i++) {
                usleep(50000);
            }
            @unlink($log);
            @unlink($log . '.1');
            @unlink($root . '/scripts/task_queue.php');
            @rmdir($root . '/scripts');
            @rmdir($root);
        }
    }

    public function testAutomaticRebuildStartsCanBeTurnedOff(): void
    {
        putenv('FORUM_TASK_QUEUE_AUTO_START=false');
        try {
            $launcher = new DetachedTaskQueueLauncher(dirname(__DIR__), '/tmp/queue.sqlite3', static fn (): bool => true);
            assertSame('disabled', $launcher->launchForRebuild());
        } finally {
            putenv('FORUM_TASK_QUEUE_AUTO_START');
        }
    }
}
