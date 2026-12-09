<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/RebuildHistoryFixture.php';
require_once __DIR__ . '/Support/ReadModelSnapshot.php';

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBusy;
use ForumRewrite\ReadModel\ReadModelConnection;
use ForumRewrite\TaskQueue\ReadModelRebuildTaskHandler;

/** Queued rebuilds build beside the live file and never drop a write that lands mid-build. */
final class ReadModelRebuildTaskHandlerTest
{
    public function testWriteDuringBuildIsCaughtUpWithoutBuildingAgain(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $messages = $this->runHandler($fixture, $db, commitsDuringBuilds: 1);

            assertSame(1, $this->count($messages, 'Read model: caught up 1 commit'));
            assertSame(0, $this->count($messages, 'building again'));
            assertSame(0, $this->count($messages, 'building under the write lock'));
            $this->assertCurrent($fixture, $db);
        });
    }

    public function testBuildsUnderTheLockAfterRepeatedChangesItCannotCatchUp(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $messages = $this->runHandler($fixture, $db, commitsDuringBuilds: ReadModelRebuildTaskHandler::UNLOCKED_ATTEMPTS, unmapped: true);

            assertSame(ReadModelRebuildTaskHandler::UNLOCKED_ATTEMPTS, $this->count($messages, 'landed during the build; building again'));
            assertSame(ReadModelRebuildTaskHandler::UNLOCKED_ATTEMPTS, $this->count($messages, 'catch-up falls back to building again: no catch-up for records/unknown-'));
            assertSame(1, $this->count($messages, 'building under the write lock'));
            $this->assertCurrent($fixture, $db);
        });
    }

    public function testReadersKeepTheOldFileWhileTheBuildRuns(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $reader = new PDO('sqlite:' . $db);
            $headBefore = $reader->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn();
            $sawOldDuringBuild = false;
            $handler = new ReadModelRebuildTaskHandler($fixture->repository, $db, null,
                function (int $taskId, string $message) use ($db, &$sawOldDuringBuild, $headBefore): void {
                    if (str_starts_with($message, 'Read model: validating candidate...')) {
                        $live = (new ReadModelConnection($db, 0))->open();
                        $sawOldDuringBuild = $live->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn() === $headBefore;
                    }
                });
            $fixture->write('thread-labels', 200);
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'before queued rebuild');

            $handler(1);

            assertTrue($sawOldDuringBuild, 'a reader during the build reads the old file without waiting');
            $this->assertCurrent($fixture, $db);
        });
    }

    public function testACommitLandingJustBeforeTheMetadataWriteIsNotLostWhenStartingFresh(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $this->runHandlerCommittingBeforeMetadata($fixture, $db);
            $this->assertCurrentWithEveryCommit($fixture, $db);
        });
    }

    public function testACommitLandingJustBeforeTheMetadataWriteIsNotLostWhenResuming(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            // A killed worker left a candidate with finished phases for this HEAD.
            try {
                (new ReadModelCandidateBuilder($fixture->repository, $db, 'test', static function (string $message): void {
                    if (str_contains($message, 'index posts complete')) throw new RuntimeException('worker killed');
                }, true))->build();
            } catch (RuntimeException) {
            }
            $this->runHandlerCommittingBeforeMetadata($fixture, $db);
            $this->assertCurrentWithEveryCommit($fixture, $db);
        });
    }

    /** The review's reproduction: commit a record when the build is about to stamp its metadata. */
    private function runHandlerCommittingBeforeMetadata(RebuildHistoryFixture $fixture, string $db): void
    {
        $committed = false;
        (new ReadModelRebuildTaskHandler($fixture->repository, $db, null,
            static function (int $taskId, string $message) use ($fixture, &$committed): void {
                if (!$committed && $message === 'Read model: write metadata...') {
                    $committed = true;
                    $fixture->write('thread-labels', 400);
                    $fixture->git('add', '.');
                    $fixture->git('commit', '-qm', 'lands before the metadata write');
                }
            }))(1);
        assertTrue($committed, 'the commit was injected');
    }

    private function assertCurrentWithEveryCommit(RebuildHistoryFixture $fixture, string $db): void
    {
        $this->assertCurrent($fixture, $db);
        $head = $fixture->git('rev-parse', 'HEAD');
        $pdo = (new ReadModelConnection($db))->open();
        assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM commits WHERE sha = '{$head}'")->fetchColumn(), 'the late commit is in the commits table');
        $clean = dirname($db) . '/clean.sqlite3';
        (new ReadModelBuilder($fixture->repository, $clean, new CanonicalRecordRepository($fixture->repository)))->rebuild();
        // The late commit is caught up, not built again, so row IDs differ as after a live write.
        assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($clean, true), ReadModelSnapshot::take($db, true)));
    }

    public function testTheNextWorkerContinuesAKilledWorkersCandidate(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $fixture->write('thread-labels', 300);
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'schema bump stand-in');
            $killed = new ReadModelRebuildTaskHandler($fixture->repository, $db, null,
                static function (int $taskId, string $message): void {
                    if (str_contains($message, 'index commits complete')) throw new RuntimeException('worker killed');
                });
            try {
                $killed(1);
                throw new LogicException('the first worker should have died');
            } catch (RuntimeException $error) {
                assertSame('worker killed', $error->getMessage());
            }
            assertSame(1, count(glob(dirname($db) . '/.' . basename($db) . '.resume-*.sqlite3') ?: []));

            $messages = [];
            (new ReadModelRebuildTaskHandler($fixture->repository, $db, null,
                static function (int $taskId, string $message) use (&$messages): void { $messages[] = $message; }))(2);

            assertSame(1, $this->count($messages, 'index_posts already built; skipped.'));
            assertSame(0, $this->count($messages, 'parsing post records'));
            $this->assertCurrent($fixture, $db);
        });
    }

    public function testLeftoverCandidatesAreRemovedButOneInUseIsKept(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $prefix = dirname($db) . '/.' . basename($db);
            $stale = $prefix . '.resume-0000000000000000.sqlite3';
            file_put_contents($stale, 'old schema');
            file_put_contents($stale . '.resume', 'scratch');
            file_put_contents($stale . '.lock', '');
            $busy = $prefix . '.resume-1111111111111111.sqlite3';
            file_put_contents($busy, 'another process');
            $held = ReadModelCandidateBuilder::lock($busy);
            $oldOneOff = $prefix . '.candidate-abc.sqlite3';
            file_put_contents($oldOneOff, 'old');
            touch($oldOneOff, time() - 2 * 86400);
            $newOneOff = $prefix . '.candidate-def.sqlite3';
            file_put_contents($newOneOff, 'new');
            try {
                (new ReadModelRebuildTaskHandler($fixture->repository, $db))(1);
                assertSame(false, is_file($stale) || is_file($stale . '.resume') || is_file($stale . '.lock'));
                assertSame(true, is_file($busy));
                assertSame(false, is_file($oldOneOff));
                assertSame(true, is_file($newOneOff));
            } finally {
                flock($held, LOCK_UN);
                fclose($held);
            }
        });
    }

    public function testAWorkerWaitsForOneStillHoldingTheCandidateThenGivesUp(): void
    {
        $this->withFixture(function (RebuildHistoryFixture $fixture, string $db): void {
            $held = ReadModelCandidateBuilder::lock(ReadModelCandidateBuilder::resumablePath($fixture->repository, $db));
            $messages = [];
            try {
                (new ReadModelRebuildTaskHandler($fixture->repository, $db, null,
                    static function (int $taskId, string $message) use (&$messages): void { $messages[] = $message; }, busyWaitSeconds: 1))(1);
                throw new LogicException('expected the candidate to stay busy');
            } catch (ReadModelCandidateBusy) {
                assertSame(true, $this->count($messages, 'waiting for the previous attempt to stop') >= 1);
            } finally {
                flock($held, LOCK_UN);
                fclose($held);
            }
        });
    }

    /** @return list<string> */
    /** @param bool $unmapped commit a file the catch-up can't map, so it falls back to building again */
    private function runHandler(RebuildHistoryFixture $fixture, string $db, int $commitsDuringBuilds, bool $unmapped = false): array
    {
        $messages = [];
        $commits = 0;
        $handler = new ReadModelRebuildTaskHandler($fixture->repository, $db, null,
            function (int $taskId, string $message) use ($fixture, &$messages, &$commits, $commitsDuringBuilds, $unmapped): void {
                $messages[] = $message;
                // Validation runs after the build reads every record: commit just before it.
                if (str_starts_with($message, 'Read model: validating candidate...') && $commits < $commitsDuringBuilds) {
                    $fixture->write('thread-labels', 100 + $commits);
                    if ($unmapped) {
                        file_put_contents($fixture->repository . '/records/unknown-' . $commits . '.txt', "x\n");
                    }
                    $fixture->git('add', '.');
                    $fixture->git('commit', '-qm', 'landed mid-build ' . $commits);
                    $commits++;
                }
            });
        $handler(1);
        assertSame($commitsDuringBuilds, $commits);

        return $messages;
    }

    private function assertCurrent(RebuildHistoryFixture $fixture, string $db): void
    {
        $pdo = (new ReadModelConnection($db))->open();
        assertSame($fixture->git('rev-parse', 'HEAD'), $pdo->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn());
        assertSame([], glob(dirname($db) . '/.' . basename($db) . '.candidate-*') ?: []);
        assertSame([], glob(dirname($db) . '/.' . basename($db) . '.resume-*') ?: []);
    }

    /** @param list<string> $messages */
    private function count(array $messages, string $needle): int
    {
        return count(array_filter($messages, static fn (string $m): bool => str_contains($m, $needle)));
    }

    private function withFixture(callable $test): void
    {
        $fixture = new RebuildHistoryFixture(labels: 2);
        $db = $fixture->root . '/state/read.sqlite3';
        mkdir(dirname($db), 0777, true);
        try {
            (new ReadModelBuilder($fixture->repository, $db, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            $test($fixture, $db);
        } finally {
            $fixture->remove();
        }
    }
}
