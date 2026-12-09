<?php

declare(strict_types=1);

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

/**
 * The incoming code's two prebuild commands: build a candidate for the copy still serving, then,
 * once that code is in place, promote it and do what a finished rebuild does.
 */
final class PrebuildCommandTest
{
    public function testBuildThenPromoteReplacesAnOldSchemaReadModel(): void
    {
        $fixture = new RebuildHistoryFixture(2);
        try {
            $live = $fixture->root . '/model.sqlite';
            $queue = $fixture->root . '/tasks.sqlite3';
            $this->oldSchemaModel($fixture, $live);

            [$buildCode, $buildOut] = $this->run('prebuild-candidate', $fixture, $live);
            $candidate = $this->candidateFrom($buildOut);
            assertSame(0, $buildCode);
            assertSame(ReadModelCandidateBuilder::prebuildPath($fixture->repository, $live), $candidate);
            assertSame('1', $this->metadata($live)['schema_version']); // building never promotes

            [$promoteCode, $promoteOut] = $this->run('prebuild-promote', $fixture, $live, ['--candidate=' . $candidate, '--queue-database-path=' . $queue]);
            assertSame(0, $promoteCode);
            assertStringContains('Promoted: ' . $candidate, $promoteOut);
            assertSame(true, ReadModelMetadata::hasExpectedSchemaIdentity($this->metadata($live)));
            assertSame('prebuild', $this->metadata($live)['rebuild_reason'] ?? null);
            assertSame([], ReadModelCandidateBuilder::prebuildCandidates($live));
            $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queue));
            assertSame(1, $store->counts()['queued']); // the offline snapshot, as after any rebuild
        } finally {
            $fixture->remove();
        }
    }

    public function testASecondBuildFindsTheFinishedCandidate(): void
    {
        $fixture = new RebuildHistoryFixture(1);
        try {
            $live = $fixture->root . '/model.sqlite';
            $this->oldSchemaModel($fixture, $live);
            [, $first] = $this->run('prebuild-candidate', $fixture, $live);
            [$code, $second] = $this->run('prebuild-candidate', $fixture, $live);

            assertSame(0, $code);
            assertStringContains('the previous attempt already finished this file', $second);
            assertSame($this->candidateFrom($first), $this->candidateFrom($second));
        } finally {
            $fixture->remove();
        }
    }

    public function testPromoteRefusesACandidateThatContentPassed(): void
    {
        $fixture = new RebuildHistoryFixture(1);
        try {
            $live = $fixture->root . '/model.sqlite';
            $this->oldSchemaModel($fixture, $live);
            [, $out] = $this->run('prebuild-candidate', $fixture, $live);
            $fixture->write('thread-labels', 40);
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'written during the build');

            [$code, $promoteOut] = $this->run('prebuild-promote', $fixture, $live,
                ['--candidate=' . $this->candidateFrom($out), '--queue-database-path=' . $fixture->root . '/tasks.sqlite3']);

            assertSame(3, $code);
            assertStringContains('Behind:', $promoteOut);
            assertSame('1', $this->metadata($live)['schema_version']);
        } finally {
            $fixture->remove();
        }
    }

    public function testABuildFindsAnEarlierFinishedCandidateAndCatchesItUp(): void
    {
        $fixture = new RebuildHistoryFixture(1);
        try {
            $live = $fixture->root . '/model.sqlite';
            $this->oldSchemaModel($fixture, $live);
            [, $first] = $this->run('prebuild-candidate', $fixture, $live);
            $fixture->write('thread-labels', 40);
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'written after the build');

            [$code, $second] = $this->run('prebuild-candidate', $fixture, $live);

            assertSame(0, $code, $second);
            assertStringContains('found a finished file from an earlier HEAD; catching it up', $second);
            assertStringContains('Read model: caught up 1 commit', $second);
            assertSame($this->candidateFrom($first), $this->candidateFrom($second));
            assertSame(ReadModelMetadata::repositoryHead($fixture->repository), $this->metadata($this->candidateFrom($second))['repository_head']);
            assertSame(1, count(ReadModelCandidateBuilder::prebuildCandidates($live)));
        } finally {
            $fixture->remove();
        }
    }

    public function testABuildOvertakenByPostsCatchesUpInsteadOfBuildingAgain(): void
    {
        $fixture = new RebuildHistoryFixture(1);
        $committed = false;
        try {
            $live = $fixture->root . '/model.sqlite';
            ReadModelBuilder::useItemHookForTests(static function () use ($fixture, &$committed): void {
                if ($committed) return;
                $committed = true;
                $fixture->write('thread-labels', 41);
                $fixture->git('add', '.');
                $fixture->git('commit', '-qm', 'written during the build');
            });
            $lines = [];
            $candidate = (new ReadModelCandidateBuilder($fixture->repository, $live, 'prebuild',
                static function (string $line) use (&$lines): void { $lines[] = $line; }, true, true, true))->build();
            ReadModelBuilder::useItemHookForTests(null);

            assertSame(true, $committed);
            assertSame(true, in_array('Read model: caught up 1 commit', $lines, true), implode(' | ', $lines));
            ReadModelCandidateBuilder::assertValid($fixture->repository, $candidate);
        } finally {
            ReadModelBuilder::useItemHookForTests(null);
            $fixture->remove();
        }
    }

    public function testTheCatchUpCommandCatchesUpOrNamesWhyNot(): void
    {
        $fixture = new RebuildHistoryFixture(1);
        try {
            $live = $fixture->root . '/model.sqlite';
            $this->oldSchemaModel($fixture, $live);
            [, $out] = $this->run('prebuild-candidate', $fixture, $live);
            $candidate = $this->candidateFrom($out);
            $fixture->write('thread-labels', 40);
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'a label');

            [$code, $caught] = $this->run('prebuild-catchup', $fixture, $live, ['--candidate=' . $candidate]);
            assertSame(0, $code, $caught);
            assertStringContains('Caught-Up: 1 commit', $caught);

            file_put_contents($fixture->repository . '/records/unknown-family.txt', "x\n");
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'unknown');
            [$code, $fallback] = $this->run('prebuild-catchup', $fixture, $live, ['--candidate=' . $candidate]);
            assertSame(4, $code, $fallback);
            assertStringContains('Fallback: no catch-up for records/unknown-family.txt', $fallback);
        } finally {
            $fixture->remove();
        }
    }

    public function testCleanupByTheServingCodeKeepsAPrebuildCandidate(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $live = $fixture->root . '/model.sqlite';
            $prebuild = (string) ReadModelCandidateBuilder::prebuildPath($fixture->repository, $live);
            $resume = (string) ReadModelCandidateBuilder::resumablePath($fixture->repository, $live);
            touch($prebuild);
            touch($resume);

            assertSame(1, ReadModelCandidateBuilder::removeOrphans($live));
            assertSame(true, is_file($prebuild));
            assertSame(false, is_file($resume));
            assertSame([$prebuild], ReadModelCandidateBuilder::prebuildCandidates($live));
            assertSame(1, ReadModelCandidateBuilder::removeOrphans($live, null, null, true));
            assertSame(false, is_file($prebuild));
        } finally {
            $fixture->remove();
        }
    }

    public function testBuildNeedsBothPaths(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            [$code, $out, $err] = $this->runRaw('prebuild-candidate --repository-root=' . escapeshellarg($fixture->repository));
            assertSame(true, $code !== 0);
            assertStringContains('needs --repository-root and --database-path', $out . $err);
        } finally {
            $fixture->remove();
        }
    }

    /** A live read model as the code still serving would have it: same content, older schema. */
    private function oldSchemaModel(RebuildHistoryFixture $fixture, string $live): void
    {
        (new ReadModelBuilder($fixture->repository, $live, new CanonicalRecordRepository($fixture->repository)))->rebuild();
        (new PDO('sqlite:' . $live))->exec("UPDATE metadata SET value = '1' WHERE key = 'schema_version'");
    }

    /** @return array<string, string> */
    private function metadata(string $path): array
    {
        return (new PDO('sqlite:' . $path))->query('SELECT key, value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function candidateFrom(string $output): string
    {
        return preg_match('/^Candidate: (.+)$/m', $output, $m) === 1 ? $m[1] : '';
    }

    /**
     * @param list<string> $extra
     * @return array{0: int, 1: string, 2: string}
     */
    private function run(string $command, RebuildHistoryFixture $fixture, string $live, array $extra = []): array
    {
        $arguments = array_map('escapeshellarg', ['--repository-root=' . $fixture->repository, '--database-path=' . $live, ...$extra]);

        return $this->runRaw($command . ' ' . implode(' ', $arguments));
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function runRaw(string $arguments): array
    {
        $command = 'FORUM_WAIT_PAGE_AUTO_REFRESH=0 FORUM_TASK_QUEUE_AUTO_START=false '
            . escapeshellarg(PHP_BINARY) . ' scripts/task_queue.php ' . $arguments;
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out, $err];
    }
}
