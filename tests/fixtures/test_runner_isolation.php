<?php

declare(strict_types=1);

// Loaded only by subprocess behavior checks, never registered in the main suite.
// Each class reports the temporary folder and task queue its worker sees and writes to both,
// as tests that keep a read model in the temporary folder or run the queue executor would.
final class RunnerIsolationFixtureFirstTest
{
    public function testReportsQueue(): void
    {
        reportAndUseTestState();
    }
}

final class RunnerIsolationFixtureSecondTest
{
    public function testReportsQueue(): void
    {
        reportAndUseTestState();
    }
}

function reportAndUseTestState(): void
{
    $path = (string) getenv('FORUM_TASK_QUEUE_DATABASE_PATH');
    @mkdir(dirname($path), 0700, true);
    file_put_contents($path, 'used');
    file_put_contents(sys_get_temp_dir() . '/forum-rewrite.lock', '');
    fwrite(STDOUT, 'temp: ' . sys_get_temp_dir() . "\n" . 'queue: ' . $path . "\n");
}

require dirname(__DIR__) . '/run.php';
