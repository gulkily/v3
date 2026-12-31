<?php

declare(strict_types=1);

namespace ForumRewrite\TaskQueue;

use ForumRewrite\ReadModel\ReadModelCandidateBehindHead;
use ForumRewrite\ReadModel\ReadModelCandidateBusy;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelCandidatePromoter;
use ForumRewrite\ReadModel\ReadModelCatchUp;
use ForumRewrite\ReadModel\PendingWriteUpdate;
use ForumRewrite\Support\ExecutionLock;

/**
 * Rebuilds the read model in the background without blocking readers or writers: it builds a
 * new file while the site keeps serving and accepting writes, then swaps it in under the write
 * lock. When writes landed during the build, the new file catches up from the files those commits
 * touched (without the lock, then the last commits under it) instead of building again. Only
 * when the catch-up can't map the changes does it build again; after
 * {@see self::UNLOCKED_ATTEMPTS} such misses it builds once under the lock, which always finishes.
 *
 * Before any of that, when writes left their update to this worker ({@see PendingWriteUpdate}),
 * the live file itself catches up under the write lock, and no build runs if that works.
 *
 * The new file is resumable: a worker started after this one died continues it from its last
 * committed batch instead of starting over.
 */
final class ReadModelRebuildTaskHandler
{
    public const UNLOCKED_ATTEMPTS = 2;

    /** @var (callable():void)|null */
    private $enqueueOfflineSnapshotPublication;
    /** @var (callable(int, string):void)|null */
    private $progressReporter;

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        ?callable $enqueueOfflineSnapshotPublication = null,
        ?callable $progressReporter = null,
        private readonly int $busyWaitSeconds = 60,
    ) {
        $this->enqueueOfflineSnapshotPublication = $enqueueOfflineSnapshotPublication;
        $this->progressReporter = $progressReporter;
    }

    public function __invoke(int $taskId): void
    {
        $report = function (string $message) use ($taskId): void {
            if ($this->progressReporter !== null) {
                ($this->progressReporter)($taskId, $message);
            }
        };

        // Writes that left their update to this worker: catch the live file up from the files
        // their commits touched. Only when that can't map the changes does a build follow.
        $pendingWrites = new PendingWriteUpdate($this->repositoryRoot, $this->databasePath);
        $pending = $pendingWrites->pending();
        $caughtUp = $this->executionLock()->withExclusiveLock(fn (): bool => $pendingWrites->catchUp($report));
        if ($caughtUp) {
            $report('Read model: caught up; no rebuild needed');
            $this->afterRebuild();

            return;
        }

        $swapped = false;
        for ($attempt = 1; $attempt <= self::UNLOCKED_ATTEMPTS && !$swapped; $attempt++) {
            $swapped = $this->buildThenSwap($report);
            if (!$swapped) {
                $report('Read model: new commits landed during the build; building again');
            }
        }
        if (!$swapped) {
            $report('Read model: building under the write lock');
            $this->executionLock()->withExclusiveLock(function () use ($report): void {
                $this->promote($this->buildCandidate($report), $report);
            });
        }

        $report('Read model: rebuild complete; new file in use');
        $pendingWrites->refreshPages($pending);
        $this->afterRebuild();
    }

    private function afterRebuild(): void
    {
        if ($this->enqueueOfflineSnapshotPublication !== null) {
            try {
                ($this->enqueueOfflineSnapshotPublication)();
            } catch (\Throwable) {
                error_log('Offline snapshot publication enqueue failed after a queued read-model rebuild.');
            }
        }
    }

    /**
     * Builds without the lock, then swaps under it, catching up first when posts landed. False
     * when the catch-up couldn't map the changes, so the caller builds again.
     */
    private function buildThenSwap(\Closure $report): bool
    {
        try {
            $candidatePath = $this->buildCandidate($report);
        } catch (ReadModelCandidateBehindHead $behind) {
            if ($behind->candidatePath === null) {
                return false;
            }
            $candidatePath = $behind->candidatePath; // still behind: the rest is caught up under the lock
        }

        try {
            return $this->executionLock()->withExclusiveLock(function () use ($candidatePath, $report): bool {
                if (!(new ReadModelCatchUp($this->repositoryRoot, $report))->catchUp($candidatePath)->caughtUp) {
                    return false;
                }
                try {
                    $this->promote($candidatePath, $report);
                    return true;
                } catch (ReadModelCandidateBehindHead) {
                    return false;
                }
            });
        } finally {
            ReadModelCandidateBuilder::remove($candidatePath);
        }
    }

    private function promote(string $candidatePath, \Closure $report): void
    {
        try {
            (new ReadModelCandidatePromoter($this->repositoryRoot, $this->databasePath, $report))->promoteWhileLocked($candidatePath);
        } finally {
            ReadModelCandidateBuilder::remove($candidatePath);
        }
    }

    /**
     * Builds a resumable candidate: a worker started after this one was killed continues its
     * file. When a worker counted dead still holds the file, wait a little for it to stop.
     */
    private function buildCandidate(\Closure $report): string
    {
        $builder = new ReadModelCandidateBuilder($this->repositoryRoot, $this->databasePath, 'task_queue', $report, true, false, true);
        $deadline = time() + $this->busyWaitSeconds;
        while (true) {
            try {
                return $builder->build();
            } catch (ReadModelCandidateBusy $busy) {
                if (time() >= $deadline) {
                    throw $busy;
                }
                $report('Read model: waiting for the previous attempt to stop');
                sleep(min(5, max(1, $deadline - time())));
            }
        }
    }

    private function executionLock(): ExecutionLock
    {
        return new ExecutionLock(dirname($this->databasePath) . '/forum-rewrite.lock');
    }
}
