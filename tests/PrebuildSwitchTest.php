<?php

declare(strict_types=1);

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\Deploy\Prebuild;
use ForumRewrite\Deploy\PrebuildFailed;
use ForumRewrite\Deploy\PrebuildSwitch;
use ForumRewrite\Deploy\PrebuildSwitching;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelCandidatePromoter;
use ForumRewrite\ReadModel\ReadModelMetadata;

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

/**
 * The switch moves code and site data together under the write lock, and a crash anywhere in it
 * ends on one side or the other: finished by the next request, or handed back to the build.
 */
final class PrebuildSwitchTest
{
    public function testTheSwitchMovesCodeAndDataTogether(): void
    {
        $this->scenario(function (array $s): void {
            $progress = [];
            $this->switch($s)->run($this->candidate($s), static function (string $line) use (&$progress): void {
                $progress[] = $line;
            }, static fn (): ?string => throw new RuntimeException('no second build expected'));

            assertSame($s['target'], $this->head($s['app']));
            assertSame(true, ReadModelMetadata::hasExpectedSchemaIdentity($this->metadata($s['db'])));
            assertSame(null, $s['prebuild']->record());
            $history = (new AppUpdate($s['app']))->history();
            assertSame($s['target'], $history[0]['new_commit']);
            assertSame('deploy', $history[0]['action']);
            assertSame('openpgp:op', $history[0]['actor']);
            assertStringContains('after preparing its site data', (new AppUpdate($s['app']))->latestAttempt()['Message'] ?? '');
            assertSame('Preparing update: switched; new code and site data in use', $progress[count($progress) - 1]);
        });
    }

    public function testRequestsWaitOutOpcacheAfterTheSwitch(): void
    {
        $this->scenario(function (array $s): void {
            $this->switch($s)->run($this->candidate($s), static function (): void {
            }, static fn (): ?string => null);
            $switchedAt = (int) file_get_contents($s['prebuild']->settlePath());

            $busy = false;
            try {
                PrebuildSwitch::guard($s['app'], $switchedAt + PrebuildSwitch::settleSeconds());
            } catch (PrebuildSwitching) {
                $busy = true;
            }
            assertSame(true, $busy, 'old and new files may still mix: the busy page');

            PrebuildSwitch::guard($s['app'], $switchedAt + PrebuildSwitch::settleSeconds() + 1);
            assertSame(false, is_file($s['prebuild']->settlePath()));
        });
    }

    /** A target from before cycle 4b has no catch-up: the switch builds once under the lock, as in 4a. */
    public function testAPostWrittenDuringTheBuildIsThereAfterTheSwitch(): void
    {
        $this->scenario(function (array $s): void {
            $behind = $this->candidate($s);
            $s['fixture']->write('thread-labels', 70);
            $s['fixture']->git('add', '.');
            $s['fixture']->git('commit', '-qm', 'a post during the build');
            $builds = 0;

            $this->switch($s)->run($behind, static function (): void {
            }, function () use ($s, &$builds): ?string {
                $builds++;
                return $this->candidate($s);
            });

            assertSame(1, $builds);
            assertSame($s['fixture']->git('rev-parse', 'HEAD'), $this->metadata($s['db'])['repository_head']);
            assertSame($s['target'], $this->head($s['app']));
        });
    }

    public function testPostsWrittenDuringTheBuildAreCaughtUpUnderTheLockWithoutABuild(): void
    {
        $this->scenario(function (array $s): void {
            $behind = $this->candidate($s);
            $this->commitLabel($s, 70);
            $this->commitLabel($s, 71);
            $progress = [];

            $this->switch($s, null, $this->catchUp($s))->run($behind, static function (string $line) use (&$progress): void {
                $progress[] = $line;
            }, static fn (): ?string => throw new RuntimeException('no build expected'));

            assertSame($s['fixture']->git('rev-parse', 'HEAD'), $this->metadata($s['db'])['repository_head']);
            assertSame($s['target'], $this->head($s['app']));
            assertSame(true, in_array('Preparing update: catching up the posts written during the build', $progress, true));
        });
    }

    public function testACatchUpThatCannotMapTheChangesBuildsAgainWithoutTheLock(): void
    {
        $this->scenario(function (array $s): void {
            $behind = $this->candidate($s);
            file_put_contents($s['fixture']->repository . '/records/unknown-family.txt', "x\n");
            $s['fixture']->git('add', '.');
            $s['fixture']->git('commit', '-qm', 'an unmapped file');
            $builds = [];

            $this->switch($s, null, $this->catchUp($s))->run($behind, static function (): void {
            }, function () use ($s, &$builds): ?string {
                $builds[] = $this->lockIsFree($s);
                return $this->candidate($s);
            });

            assertSame([true], $builds, 'one build, with posting going on');
            assertSame($s['fixture']->git('rev-parse', 'HEAD'), $this->metadata($s['db'])['repository_head']);
            assertSame($s['target'], $this->head($s['app']));
        });
    }

    public function testWhenPostsKeepOutrunningTheBuildsTheLastOneHoldsTheLock(): void
    {
        $this->scenario(function (array $s): void {
            $behind = $this->candidate($s);
            $this->commitLabel($s, 70);
            $builds = [];
            $failingCatchUp = static fn (array $command): array => ['code' => 4, 'lines' => ['Fallback: test']];

            $this->switch($s, null, $failingCatchUp)->run($behind, static function (): void {
            }, function () use ($s, &$builds): ?string {
                $free = $this->lockIsFree($s);
                $builds[] = $free;
                $built = $this->candidate($s);
                if ($free) {
                    $this->commitLabel($s, 80 + count($builds)); // a post lands as it finishes
                }
                return $built;
            });

            assertSame([true, true, false], $builds);
            assertSame($s['fixture']->git('rev-parse', 'HEAD'), $this->metadata($s['db'])['repository_head']);
            assertSame($s['target'], $this->head($s['app']));
        });
    }

    public function testACrashAfterTheCodeMovedIsFinishedByTheNextRequest(): void
    {
        $this->scenario(function (array $s): void {
            $failed = '';
            try {
                $this->switch($s, static fn (): array => ['code' => 255, 'lines' => ['PHP Fatal error: killed']])
                    ->run($this->candidate($s), static function (): void {
                    }, static fn (): ?string => null);
            } catch (PrebuildFailed $failure) {
                $failed = $failure->getMessage();
            }
            assertStringContains('after the code moved (exit 255)', $failed);
            assertSame($s['target'], $this->head($s['app']));
            assertSame(Prebuild::STEP_CODE_MOVED, $s['prebuild']->record()['Step']);
            assertSame('1', $this->metadata($s['db'])['schema_version']);

            $busy = false;
            try {
                PrebuildSwitch::guard($s['app'], time());
            } catch (PrebuildSwitching) {
                $busy = true;
            }
            assertSame(true, $busy, 'a fresh switch mark gives the busy page');

            PrebuildSwitch::guard($s['app'], time() + PrebuildSwitch::STALE_SECONDS + 5, fn (Prebuild $p): PrebuildSwitch => $this->switch($s));

            assertSame(true, ReadModelMetadata::hasExpectedSchemaIdentity($this->metadata($s['db'])));
            assertSame(null, $s['prebuild']->record());
            assertSame($s['target'], (new AppUpdate($s['app']))->history()[0]['new_commit']);
        });
    }

    public function testACrashBeforeTheCodeMovedHandsTheSwitchBackToTheBuild(): void
    {
        $this->scenario(function (array $s): void {
            $s['prebuild']->update(['Candidate' => $this->candidate($s), 'Step' => Prebuild::STEP_SWITCHING, 'Switch-At' => gmdate('Y-m-d\TH:i:s\Z', time() - 600)]);

            PrebuildSwitch::guard($s['app'], null, fn (Prebuild $p): PrebuildSwitch => $this->switch($s));

            assertSame(Prebuild::STEP_BUILDING, $s['prebuild']->record()['Step']);
            assertSame($s['old'], $this->head($s['app']));
            assertSame('1', $this->metadata($s['db'])['schema_version']);
        });
    }

    public function testACodeMoveThatFailsLeavesTheOldCodeAndData(): void
    {
        $this->scenario(function (array $s): void {
            // The checkout moved over SSH meanwhile; the prebuilt commit no longer follows it.
            file_put_contents($s['app'] . '/hotfix.txt', "hotfix\n");
            $this->git($s['app'], ['add', '.']);
            $this->git($s['app'], ['commit', '-q', '-m', 'hotfix on the server']);
            $hotfix = $this->head($s['app']);
            $failed = '';
            try {
                $this->switch($s)->run($this->candidate($s), static function (): void {
                }, static fn (): ?string => null);
            } catch (PrebuildFailed $failure) {
                $failed = $failure->getMessage();
            }

            assertStringContains('no longer follows it', $failed);
            assertSame($hotfix, $this->head($s['app']));
            assertSame(Prebuild::STEP_BUILDING, $s['prebuild']->record()['Step']);
            assertSame('1', $this->metadata($s['db'])['schema_version']);
            PrebuildSwitch::guard($s['app']); // not switching: requests go on
        });
    }

    public function testRequestsGoOnWithoutAPrebuildOrWhileItBuilds(): void
    {
        $this->scenario(function (array $s): void {
            PrebuildSwitch::guard($s['app']);
            $s['prebuild']->clear();
            PrebuildSwitch::guard($s['app']);
            assertSame(true, true);
        });
    }

    private function switch(array $s, ?\Closure $promote = null, ?\Closure $catchUp = null): PrebuildSwitch
    {
        $promote ??= static function (array $command) use ($s): array {
            $candidate = '';
            foreach ($command as $argument) {
                if (str_starts_with($argument, '--candidate=')) {
                    $candidate = substr($argument, strlen('--candidate='));
                }
            }
            (new ReadModelCandidatePromoter($s['fixture']->repository, $s['db']))->promoteWhileLocked($candidate);
            return ['code' => 0, 'lines' => ['Promoted: ' . $candidate]];
        };
        $update = new AppUpdate($s['app'], null, static fn (): array => ['status' => 'current', 'message' => ''], $s['prebuild']);

        return new PrebuildSwitch($s['prebuild'], $update, $promote, 5, $catchUp);
    }

    /** Stands in for the incoming code's `prebuild-catchup`, in this process. */
    private function catchUp(array $s): \Closure
    {
        return static function (array $command) use ($s): array {
            $candidate = '';
            foreach ($command as $argument) {
                if (str_starts_with($argument, '--candidate=')) {
                    $candidate = substr($argument, strlen('--candidate='));
                }
            }
            $result = (new \ForumRewrite\ReadModel\ReadModelCatchUp($s['fixture']->repository))->catchUp($candidate);
            return $result->caughtUp ? ['code' => 0, 'lines' => ['Caught-Up: ' . $result->commits]] : ['code' => 4, 'lines' => ['Fallback: ' . $result->reason]];
        };
    }

    /** Whether the write lock is free right now (posting could go on). */
    private function lockIsFree(array $s): bool
    {
        $handle = fopen(dirname($s['db']) . '/forum-rewrite.lock', 'c');
        $free = flock($handle, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return $free;
    }

    private function commitLabel(array $s, int $i): void
    {
        $s['fixture']->write('thread-labels', $i);
        $s['fixture']->git('add', '.');
        $s['fixture']->git('commit', '-qm', 'a post during the build ' . $i);
    }

    private function candidate(array $s): string
    {
        return (new ReadModelCandidateBuilder($s['fixture']->repository, $s['db'], 'prebuild', null, true, true))->build();
    }

    private function scenario(callable $test): void
    {
        $fixture = new RebuildHistoryFixture(1);
        $db = $fixture->root . '/cache/model.sqlite';
        mkdir(dirname($db), 0777, true);
        $app = $fixture->root . '/app';
        mkdir($app, 0777, true);
        $this->git($app, ['init', '-q', '-b', 'main']);
        file_put_contents($app . '/.gitignore', "state/\n");
        file_put_contents($app . '/app.txt', "old\n");
        $this->git($app, ['add', '.']);
        $this->git($app, ['commit', '-q', '-m', 'old']);
        $old = $this->head($app);
        file_put_contents($app . '/app.txt', "new\n");
        $this->git($app, ['commit', '-q', '-am', 'schema bump']);
        $target = $this->head($app);
        $this->git($app, ['reset', '-q', '--hard', $old]);
        mkdir($app . '/state', 0777, true);

        (new ReadModelBuilder($fixture->repository, $db, new CanonicalRecordRepository($fixture->repository)))->rebuild();
        (new PDO('sqlite:' . $db))->exec("UPDATE metadata SET value = '1' WHERE key = 'schema_version'");

        $previous = ['FORUM_REPOSITORY_ROOT' => getenv('FORUM_REPOSITORY_ROOT'), 'FORUM_DATABASE_PATH' => getenv('FORUM_DATABASE_PATH')];
        putenv('FORUM_REPOSITORY_ROOT=' . $fixture->repository);
        putenv('FORUM_DATABASE_PATH=' . $db);
        try {
            $prebuild = new Prebuild($app, null, static fn (): bool => true, static fn (): string => 'updating');
            $prebuild->update(['Target-Commit' => $target, 'Old-Commit' => $old, 'Action' => 'deploy', 'Mode' => 'instant',
                'Actor' => 'openpgp:op', 'Started-At' => gmdate('Y-m-d\TH:i:s\Z'), 'Step' => Prebuild::STEP_BUILDING]);
            $test(['fixture' => $fixture, 'db' => $db, 'app' => $app, 'old' => $old, 'target' => $target, 'prebuild' => $prebuild]);
        } finally {
            foreach ($previous as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
            $fixture->remove();
        }
    }

    /** @return array<string, string> */
    private function metadata(string $db): array
    {
        return (new PDO('sqlite:' . $db))->query('SELECT key, value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function head(string $dir): string
    {
        return trim($this->git($dir, ['rev-parse', 'HEAD']));
    }

    /** @param list<string> $args */
    private function git(string $dir, array $args): string
    {
        $process = proc_open(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-C', $dir, ...$args],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('git ' . implode(' ', $args) . ' failed: ' . $err);
        }

        return $out;
    }
}
