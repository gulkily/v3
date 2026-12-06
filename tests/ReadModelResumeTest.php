<?php

declare(strict_types=1);

use ForumRewrite\ReadModel\ActivityEvidenceIndex;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBusy;

require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

/**
 * A rebuild killed at any point and continued by a new attempt must give the same read model
 * as one uninterrupted build, table for table.
 */
final class ReadModelResumeTest
{
    public function testTwoCleanBuildsMatchSoTheComparisonIsMeaningful(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $first = $this->cleanBuild($fixture, 'first');
            $second = $this->cleanBuild($fixture, 'second');
            assertSame([], self::differences(self::dump($first), self::dump($second)));
            assertSame(true, count(self::dump($first)['posts']) > 0);
        });
    }

    public function testAKillAtAnyProgressLineResumesToTheSameReadModel(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $expected = self::dump($this->cleanBuild($fixture, 'clean'));
            $total = count($this->buildLines($fixture, 'count'));
            assertSame(true, $total > 40);

            $failures = [];
            foreach (self::killPoints($total) as $killAt) {
                $live = $fixture->root . '/kill-' . $killAt . '/model.sqlite';
                $this->killedBuild($fixture, $live, $killAt);
                $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
                $differences = self::differences($expected, self::dump($candidate));
                if ($differences !== []) {
                    $failures[] = "killed at line {$killAt} of {$total}: " . implode('; ', array_slice($differences, 0, 3));
                }
                assertSame([], glob(dirname($live) . '/*.resume') ?: [], 'scratch left after a finished build');
            }
            assertSame([], $failures);
        });
    }

    public function testAKillInsideABatchedLoopResumesToTheSameReadModelAndRepeatsAtMostOneBatch(): void
    {
        ReadModelBuilder::useBatchSizeForTests(2);
        ActivityEvidenceIndex::useBatchRowsForTests(3);
        try {
            $this->withFixture(function (RebuildHistoryFixture $fixture): void {
                $expected = self::dump($this->cleanBuild($fixture, 'clean'));
                $loops = [];
                ReadModelBuilder::useItemHookForTests(static function (string $loop) use (&$loops): void { $loops[] = $loop; });
                $this->buildLines($fixture, 'probe');
                $clean = array_count_values($loops);
                $total = count($loops);
                foreach (['parsing_post_records', 'writing_post_records', 'parsing_thread_label_records', 'writing_thread_labels', 'parsing_post_reaction_records', 'writing_post_reactions', 'writing_activity', 'writing_commits'] as $loop) {
                    assertSame(true, ($clean[$loop] ?? 0) >= 2, $loop . ' reaches a batch commit');
                }
                assertSame(true, ($clean['activity_evidence'] ?? 0) > 1, 'evidence commits more than once');

                $failures = [];
                for ($killAt = 1; $killAt < $total; $killAt++) {
                    $seen = 0;
                    ReadModelBuilder::useItemHookForTests(static function () use (&$seen, $killAt): void {
                        if (++$seen === $killAt) throw new SimulatedKill('killed at item ' . $killAt);
                    });
                    $live = $fixture->root . '/item-' . $killAt . '/model.sqlite';
                    try {
                        (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
                        $failures[] = "item {$killAt}: build finished before the kill";
                        continue;
                    } catch (SimulatedKill) {
                    }
                    $killedLoop = $loops[$killAt - 1];
                    $resumed = [];
                    ReadModelBuilder::useItemHookForTests(static function (string $loop) use (&$resumed): void { $resumed[] = $loop; });
                    $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
                    $differences = self::differences($expected, self::dump($candidate));
                    if ($differences !== []) {
                        $failures[] = "item {$killAt} ({$killedLoop}): " . implode('; ', array_slice($differences, 0, 3));
                    }
                    // Items of the killed loop done before the kill, minus what the resume redid.
                    $doneBefore = count(array_filter(array_slice($loops, 0, $killAt - 1), static fn (string $loop): bool => $loop === $killedLoop));
                    $redone = (array_count_values($resumed)[$killedLoop] ?? 0) - (($clean[$killedLoop] ?? 0) - $doneBefore);
                    if ($killedLoop !== 'activity_evidence' && $redone > 2) {
                        $failures[] = "item {$killAt} ({$killedLoop}): redid {$redone} items, more than one batch";
                    }
                }
                assertSame([], $failures);
            });
        } finally {
            ReadModelBuilder::useItemHookForTests(null);
            ReadModelBuilder::useBatchSizeForTests(200);
            ActivityEvidenceIndex::useBatchRowsForTests(200);
        }
    }

    public function testAResumedAttemptKilledEarlyKeepsItsPredecessorsWork(): void
    {
        ReadModelBuilder::useBatchSizeForTests(2);
        ActivityEvidenceIndex::useBatchRowsForTests(3);
        try {
            $this->withFixture(function (RebuildHistoryFixture $fixture): void {
                $expected = self::dump($this->cleanBuild($fixture, 'clean'));
                $total = 0;
                ReadModelBuilder::useItemHookForTests(static function () use (&$total): void { $total++; });
                $this->buildLines($fixture, 'probe');
                $failures = [];
                for ($killAt = 2; $killAt < $total; $killAt += 3) {
                    $live = $fixture->root . '/twice-' . $killAt . '/model.sqlite';
                    foreach ([$killAt, 1, 2] as $stopAt) {
                        $seen = 0;
                        ReadModelBuilder::useItemHookForTests(static function () use (&$seen, $stopAt): void {
                            if (++$seen === $stopAt) throw new SimulatedKill('killed');
                        });
                        try {
                            (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
                        } catch (SimulatedKill) {
                        }
                    }
                    ReadModelBuilder::useItemHookForTests(null);
                    try {
                        $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
                        $differences = self::differences($expected, self::dump($candidate));
                        if ($differences !== []) $failures[] = "{$killAt}: " . implode('; ', array_slice($differences, 0, 2));
                    } catch (Throwable $error) {
                        $failures[] = "{$killAt}: " . $error->getMessage();
                    }
                }
                assertSame([], $failures);
            });
        } finally {
            ReadModelBuilder::useItemHookForTests(null);
            ReadModelBuilder::useBatchSizeForTests(200);
            ActivityEvidenceIndex::useBatchRowsForTests(200);
        }
    }

    public function testAFinishedPhaseIsNotBuiltAgain(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $live = $fixture->root . '/skip/model.sqlite';
            $lines = $this->buildLines($fixture, 'probe');
            $killAt = self::firstLineAfter($lines, 'index commits complete');
            $this->killedBuild($fixture, $live, $killAt);

            $messages = [];
            (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', static function (string $message) use (&$messages): void { $messages[] = $message; }, true))->build();
            $output = implode("\n", $messages);
            assertSame(true, str_contains($output, 'index_posts already built; skipped.'));
            assertSame(true, str_contains($output, 'index_activity already built; skipped.'));
            assertSame(true, str_contains($output, 'index_commits already built; skipped.'));
            assertSame(false, str_contains($output, 'parsing post records'));
        });
    }

    public function testACorpusPhaseResumesFromTheScratchFileWithoutParsingAgain(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $expected = self::dump($this->cleanBuild($fixture, 'clean'));
            $live = $fixture->root . '/corpus/model.sqlite';
            $killAt = self::firstLineAfter($this->buildLines($fixture, 'probe'), 'index thread labels complete');
            $this->killedBuild($fixture, $live, $killAt);
            $scratch = ReadModelCandidateBuilder::resumablePath($fixture->repository, $live) . '.resume';
            assertSame(true, is_file($scratch));

            $messages = [];
            $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', static function (string $message) use (&$messages): void { $messages[] = $message; }, true))->build();
            $output = implode("\n", $messages);
            assertSame(false, str_contains($output, 'parsing post records'));
            assertSame(true, str_contains($output, 'index thread subjects'));
            assertSame([], self::differences($expected, self::dump($candidate)));
            assertSame(false, is_file($scratch));
        });
    }

    public function testAnEntryForAnUnfinishedPhaseAndATornTailAreIgnored(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $expected = self::dump($this->cleanBuild($fixture, 'clean'));
            $live = $fixture->root . '/torn/model.sqlite';
            $killAt = self::firstLineAfter($this->buildLines($fixture, 'probe'), 'derive approval state complete');
            $this->killedBuild($fixture, $live, $killAt);
            $scratch = ReadModelCandidateBuilder::resumablePath($fixture->repository, $live) . '.resume';
            // A killed attempt appended the next phase's entry but never committed it, then a
            // second one died mid-append.
            (new ForumRewrite\ReadModel\ReadModelResumeScratch($scratch))->append('index_thread_labels', [], ['threadLabelActivityEvents' => [['bogus' => true]]]);
            file_put_contents($scratch, "999\nhalf an ent", FILE_APPEND);

            $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
            assertSame([], self::differences($expected, self::dump($candidate)));
        });
    }

    public function testAResumedBuildReportsEachPhasesTimeAndTheAttemptThatFinishedIt(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $live = $fixture->root . '/times/model.sqlite';
            $killAt = self::firstLineAfter($this->buildLines($fixture, 'probe'), 'index thread labels complete');
            $this->killedBuild($fixture, $live, $killAt);
            $messages = [];
            (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', static function (string $message) use (&$messages): void { $messages[] = $message; }, true))->build();
            $lines = array_values(array_filter($messages, static fn (string $m): bool => str_starts_with($m, ReadModelBuilder::PHASE_TIMES_PREFIX)));
            assertSame(true, $lines !== []);
            $all = implode(', ', $lines);
            assertSame(1, preg_match('/index_posts \d+\.\d s(,|$)/', $all), $all);
            assertSame(1, preg_match('/index_thread_subjects \d+\.\d s \(attempt 2\)/', $all), $all);
            assertSame(1, preg_match('/index_activity_evidence \d+\.\d s \(attempt 2\)/', $all), $all);
            foreach ($lines as $line) assertSame(true, strlen($line) <= 300, $line);
        });
    }

    public function testALostScratchFileStartsTheFileOver(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $expected = self::dump($this->cleanBuild($fixture, 'clean'));
            $live = $fixture->root . '/lost/model.sqlite';
            $this->killedBuild($fixture, $live, self::firstLineAfter($this->buildLines($fixture, 'probe'), 'index profiles...') - 1);
            $scratch = ReadModelCandidateBuilder::resumablePath($fixture->repository, $live) . '.resume';
            assertSame(true, is_file($scratch));
            unlink($scratch);

            $messages = [];
            $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', static function (string $message) use (&$messages): void { $messages[] = $message; }, true))->build();
            assertSame(true, str_contains(implode("\n", $messages), 'saved values missing for index_posts; starting this file over.'));
            assertSame([], self::differences($expected, self::dump($candidate)));
        });
    }

    public function testAScratchEntryCutShortForAFinishedPhaseStartsTheFileOver(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $expected = self::dump($this->cleanBuild($fixture, 'clean'));
            $live = $fixture->root . '/cut/model.sqlite';
            $this->killedBuild($fixture, $live, self::firstLineAfter($this->buildLines($fixture, 'probe'), 'index thread labels complete'));
            $scratch = ReadModelCandidateBuilder::resumablePath($fixture->repository, $live) . '.resume';
            // Keep only part of the first entry (index_posts), as a short write would.
            $handle = fopen($scratch, 'r+b');
            $length = (int) fgets($handle);
            ftruncate($handle, ftell($handle) + intdiv($length, 2));
            fclose($handle);

            $messages = [];
            $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', static function (string $message) use (&$messages): void { $messages[] = $message; }, true))->build();
            assertSame(true, str_contains(implode("\n", $messages), 'starting this file over.'));
            assertSame([], self::differences($expected, self::dump($candidate)));
        });
    }

    public function testAFailedScratchWriteThrows(): void
    {
        if (!is_writable('/dev/full')) {
            return; // No device that always reports a full disk here.
        }
        $failed = false;
        try {
            (new ForumRewrite\ReadModel\ReadModelResumeScratch('/dev/full'))->append('index_posts', ['posts' => [str_repeat('x', 100000)]], []);
        } catch (RuntimeException) {
            $failed = true;
        }
        assertSame(true, $failed);
    }

    public function testASecondBuilderCannotWriteTheSameCandidate(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $live = $fixture->root . '/busy/model.sqlite';
            mkdir(dirname($live), 0777, true);
            $path = ReadModelCandidateBuilder::resumablePath($fixture->repository, $live);
            $lock = ReadModelCandidateBuilder::lock($path);
            try {
                $busy = false;
                try {
                    (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', null, true))->build();
                } catch (ReadModelCandidateBusy) {
                    $busy = true;
                }
                assertSame(true, $busy);
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        });
    }

    public function testANewHeadGetsANewCandidate(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture): void {
            $live = $fixture->root . '/head/model.sqlite';
            $before = ReadModelCandidateBuilder::resumablePath($fixture->repository, $live);
            $fixture->write('thread-labels', 500);
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'moves HEAD');
            assertSame(false, $before === ReadModelCandidateBuilder::resumablePath($fixture->repository, $live));
        });
    }

    /** @return list<int> every line near the start and end, every few in between */
    public static function killPoints(int $total): array
    {
        $points = [1, 2, 3];
        for ($line = 5; $line < $total; $line += max(1, intdiv($total, 60))) {
            $points[] = $line;
        }
        array_push($points, $total - 2, $total - 1);

        return array_values(array_unique(array_filter($points, static fn (int $line): bool => $line >= 1 && $line < $total)));
    }

    /** @param list<string> $lines */
    public static function firstLineAfter(array $lines, string $needle): int
    {
        foreach ($lines as $index => $line) {
            if (str_contains($line, $needle)) {
                return $index + 2;
            }
        }
        throw new RuntimeException('No progress line contains: ' . $needle);
    }

    /** Builds until the given progress line, then stops the way a killed process would. */
    private function killedBuild(RebuildHistoryFixture $fixture, string $live, int $killAt): void
    {
        $count = 0;
        $report = static function (string $message) use (&$count, $killAt): void {
            if (++$count === $killAt) {
                throw new SimulatedKill('killed at line ' . $killAt);
            }
        };
        try {
            (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', $report, true))->build();
        } catch (SimulatedKill) {
            return;
        }
        throw new RuntimeException("The build finished before line {$killAt}.");
    }

    /** @return list<string> */
    private function buildLines(RebuildHistoryFixture $fixture, string $name): array
    {
        $lines = [];
        $live = $fixture->root . '/' . $name . '/model.sqlite';
        (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test', static function (string $message) use (&$lines): void { $lines[] = $message; }, true))->build();

        return array_values(array_filter($lines, static fn (string $line): bool => !str_contains($line, 'validating candidate')));
    }

    private function cleanBuild(RebuildHistoryFixture $fixture, string $name): string
    {
        $live = $fixture->root . '/' . $name . '/model.sqlite';

        return (new ReadModelCandidateBuilder($fixture->repository, $live, 'resume_test'))->build();
    }

    /** @return array<string, list<string>> every table's rows, sorted; only the build time and random tokens are left out */
    public static function dump(string $database): array
    {
        $pdo = new PDO('sqlite:' . $database);
        $tables = [];
        foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $rows = [];
            foreach ($pdo->query('SELECT * FROM "' . $table . '"')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ($table === 'metadata' && $row['key'] === 'rebuilt_at') continue;
                if ($table === 'history_keys_revision') unset($row['token']); // random per build
                $rows[] = json_encode($row);
            }
            sort($rows);
            $tables[$table] = $rows;
        }

        return $tables;
    }

    /** @return list<string> */
    public static function differences(array $expected, array $actual): array
    {
        $differences = [];
        foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $table) {
            foreach (array_diff($expected[$table] ?? [], $actual[$table] ?? []) as $row) $differences[] = "{$table} missing {$row}";
            foreach (array_diff($actual[$table] ?? [], $expected[$table] ?? []) as $row) $differences[] = "{$table} extra {$row}";
            if (count($expected[$table] ?? []) !== count($actual[$table] ?? [])) $differences[] = "{$table} row count " . count($expected[$table] ?? []) . ' vs ' . count($actual[$table] ?? []);
        }

        return $differences;
    }

    private function withFixture(\Closure $test): void
    {
        $fixture = new RebuildHistoryFixture(8, 6, 2);
        try {
            $test($fixture);
        } finally {
            $fixture->remove();
        }
    }
}

final class SimulatedKill extends RuntimeException
{
}
