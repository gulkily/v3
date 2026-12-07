<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Host\WaitProgress;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

/** The wait page's progress comes from the task queue only. */
final class WaitProgressTest
{
    public function testTheNewestStepWithACountWins(): void
    {
        assertSame(['index posts', 12400, 30000], WaitProgress::currentStep([
            'Read model: slice ended; the next request continues.',
            'Read model: index posts (12400/30000).',
            'Read model: index commits...',
        ]));
        assertSame(['index commits', null, null], WaitProgress::currentStep([
            'Read model: index commits...',
            'Read model: index posts (30000/30000).',
        ]));
        // Duration and summary lines name no current step.
        assertSame([null, null, null], WaitProgress::currentStep([
            'Read model: index posts (1244.0 ms).',
            'Read model: phase times: index_posts 1.2 s',
        ]));
    }

    public function testTimeLeftNeedsAPreviousRebuildAndDisappearsOnceOverrun(): void
    {
        assertSame(null, WaitProgress::secondsLeft(null, 30));
        assertSame(150, WaitProgress::secondsLeft(180, 30));
        assertSame(null, WaitProgress::secondsLeft(180, 180));
        assertSame(null, WaitProgress::secondsLeft(180, 400));
    }

    public function testTextsNeverShowSeconds(): void
    {
        $progress = new WaitProgress('index posts', 12400, 30000, 250, 170);
        assertSame('Index posts: 12,400 of 30,000', $progress->stepText());
        assertSame('Started 4 minutes ago', $progress->startedText());
        assertSame('About 3 minutes left', $progress->timeLeftText());
        assertSame('About a minute left', (new WaitProgress(null, null, null, 10, 40))->timeLeftText());
        assertSame(null, (new WaitProgress(null, null, null, 10, null))->timeLeftText());
        assertSame(null, (new WaitProgress(null, null, null, 10, null))->stepText());
        assertSame('Started less than a minute ago', (new WaitProgress(null, null, null, 10, null))->startedText());
    }

    public function testCurrentRebuildReadsTheQueueAndThePreviousRebuildsTotal(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteTaskQueueStore($pdo);
        assertSame(null, WaitProgress::forCurrentRebuild($store));

        $first = (int) $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model')['id'];
        $claimed = $store->claimNext(1, $first)[0];
        $store->markCompleted($first, (string) $claimed['claimed_at']);
        $pdo->exec("UPDATE internal_tasks SET requested_at = '2026-12-01T10:00:00+00:00', completed_at = '2026-12-01T10:05:00+00:00' WHERE id = {$first}");
        assertSame(null, WaitProgress::forCurrentRebuild($store), 'a finished rebuild is not current');

        $current = (int) $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model')['id'];
        $pdo->exec("UPDATE internal_tasks SET requested_at = '2026-12-07T10:00:00+00:00' WHERE id = {$current}");
        $store->recordTaskProgress($current, 'Read model: index commits...');
        $store->recordTaskProgress($current, 'Read model: index posts (50/200).');

        $progress = WaitProgress::forCurrentRebuild($store, strtotime('2026-12-07T10:01:00+00:00'));
        assertSame('Index posts: 50 of 200', $progress?->stepText());
        assertSame(60, $progress?->elapsedSeconds);
        assertSame(240, $progress?->secondsLeft);
        assertSame($current, $progress?->taskId);
        assertSame(300, $store->previousCompletedDuration(SqliteTaskQueueStore::REBUILD_READ_MODEL, $current));
        assertSame(null, $store->previousCompletedDuration(SqliteTaskQueueStore::REBUILD_READ_MODEL, $first));
    }
}
