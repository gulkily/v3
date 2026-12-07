<?php

declare(strict_types=1);

namespace ForumRewrite\TaskQueue;

use ForumRewrite\ReadModel\ReadModelCandidateBehindHead;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBusy;
use ForumRewrite\ReadModel\ReadModelCandidatePromoter;
use ForumRewrite\ReadModel\ReadModelSliceEnded;

/**
 * One page request's share of a rebuild, for a host that can't start a worker: it continues
 * the resumable candidate for a few seconds, stops at a committed batch, and swaps the file in
 * once it is complete. The next request continues where this one stopped.
 */
final class ReadModelRebuildSlice
{
    /** Seconds of work per request, well under PHP's default 30 s limit. */
    public const BUDGET_SECONDS = 5.0;

    private static ?float $budgetForTests = null;

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly float $budgetSeconds = self::BUDGET_SECONDS,
    ) {
    }

    /** Tests shorten slices (0: stop at every commit) so a small rebuild takes many; null restores. */
    public static function useBudgetForTests(?float $seconds): void
    {
        self::$budgetForTests = $seconds;
    }

    /**
     * @param \Closure(string):void $report
     * @return 'done'|'more'|'busy' done when the new file is in use; busy when another request holds it
     */
    public function advance(\Closure $report): string
    {
        $builder = (new ReadModelCandidateBuilder($this->repositoryRoot, $this->databasePath, 'page_slice', $report, true))
            ->stopAfter(microtime(true) + (self::$budgetForTests ?? $this->budgetSeconds));
        try {
            $candidatePath = $builder->build();
        } catch (ReadModelSliceEnded) {
            return 'more';
        } catch (ReadModelCandidateBusy) {
            return 'busy';
        } catch (ReadModelCandidateBehindHead) {
            // New commits landed; the next slice starts a file for the new HEAD.
            return 'more';
        }

        try {
            (new ReadModelCandidatePromoter($this->repositoryRoot, $this->databasePath, $report))->promote($candidatePath);
        } catch (ReadModelCandidateBehindHead) {
            return 'more';
        } finally {
            ReadModelCandidateBuilder::remove($candidatePath);
        }
        $report('Read model: rebuild complete; new file in use');

        return 'done';
    }
}
