<?php

declare(strict_types=1);

use ForumRewrite\Deploy\Prebuild;
use ForumRewrite\Deploy\PrebuildFailed;
use ForumRewrite\Deploy\PrebuildTaskHandler;

require_once __DIR__ . '/../autoload.php';

/** The worker's side of a prebuild: run the incoming code's build and relay what it prints. */
final class PrebuildTaskHandlerTest
{
    public function testEachLineBecomesProgressAndTheCandidateIsRecorded(): void
    {
        [$root, $prebuild] = $this->preparing();
        $candidate = $root . '/.model.sqlite.prebuild-0123456789abcdef.sqlite3';
        touch($candidate);
        $progress = [];
        $commands = [];
        $handler = new PrebuildTaskHandler($prebuild, static function (string $line) use (&$progress): void {
            $progress[] = $line;
        }, static function (array $command, \Closure $report) use ($candidate, &$commands): array {
            $commands[] = $command;
            $report('Read model: posts (1/2)');
            $report('Candidate: ' . $candidate);
            return ['code' => 0, 'lines' => ['Read model: posts (1/2)', 'Candidate: ' . $candidate]];
        });

        $handler->run();

        assertSame('prebuild-candidate', $commands[0][2]);
        assertSame($prebuild->exportPath(str_repeat('b', 40)) . '/scripts/task_queue.php', $commands[0][1]);
        assertSame(true, in_array('--database-path=' . $prebuild->databasePath(), $commands[0], true));
        assertSame('Preparing update to bbbbbbbbbbbb: building its site data', $progress[0]);
        assertSame('Read model: posts (1/2)', $progress[1]);
        assertSame('Preparing update: site data built', $progress[count($progress) - 1]);
        assertSame($candidate, $prebuild->record()['Candidate']);
    }

    public function testAFailedBuildFailsTheTaskWithWhatItPrintedLast(): void
    {
        [, $prebuild] = $this->preparing();
        $handler = new PrebuildTaskHandler($prebuild, static function (): void {
        }, static fn (): array => ['code' => 255, 'lines' => ['Read model: labels', 'PHP Fatal error: out of memory']]);

        $message = '';
        try {
            $handler->run();
        } catch (PrebuildFailed $failed) {
            $message = $failed->getMessage();
        }

        assertStringContains('Building the site data for bbbbbbbbbbbb failed (exit 255)', $message);
        assertStringContains('out of memory', $message);
        assertSame(false, isset($prebuild->record()['Candidate']));
    }

    public function testContentMovingDuringTheBuildBuildsAgain(): void
    {
        [$root, $prebuild] = $this->preparing();
        $candidate = $root . '/candidate.sqlite3';
        touch($candidate);
        $runs = 0;
        $handler = new PrebuildTaskHandler($prebuild, static function (): void {
        }, static function () use (&$runs, $candidate): array {
            $runs++;
            return $runs === 1 ? ['code' => 3, 'lines' => ['Behind: new commits landed during the build']] : ['code' => 0, 'lines' => ['Candidate: ' . $candidate]];
        });

        $handler->run();

        assertSame(2, $runs);
        assertSame($candidate, $prebuild->record()['Candidate']);
    }

    public function testABuildStillBehindAfterCatchingUpHandsItsFileOn(): void
    {
        [$root, $prebuild] = $this->preparing();
        $kept = $root . '/kept.sqlite3';
        touch($kept);
        $runs = 0;
        $handler = new PrebuildTaskHandler($prebuild, static function (): void {
        }, static function () use (&$runs, $kept): array {
            $runs++;
            return ['code' => 3, 'lines' => ['Read model: caught up 2 commits', 'Behind: ' . $kept]];
        });

        $handler->run();

        assertSame(1, $runs, 'no second build: the switch catches up the rest');
        assertSame($kept, $prebuild->record()['Candidate']);
    }

    public function testContentThatKeepsMovingFailsAfterTheAllowedTries(): void
    {
        [, $prebuild] = $this->preparing();
        $handler = new PrebuildTaskHandler($prebuild, static function (): void {
        }, static fn (): array => ['code' => 3, 'lines' => ['Behind:']]);

        $failed = false;
        try {
            $handler->run();
        } catch (PrebuildFailed) {
            $failed = true;
        }

        assertSame(true, $failed);
    }

    public function testAPrebuildStoppedDuringTheBuildEndsQuietly(): void
    {
        [, $prebuild] = $this->preparing();
        $progress = [];
        $handler = new PrebuildTaskHandler($prebuild, static function (string $line) use (&$progress): void {
            $progress[] = $line;
        }, static function () use ($prebuild): array {
            $prebuild->clear(); // Deploy without preparing, meanwhile
            return ['code' => 137, 'lines' => ['Killed']];
        });

        $handler->run();

        assertSame('Preparing update: stopped', $progress[count($progress) - 1]);
        assertSame(null, $prebuild->record());
    }

    public function testStreamPassesLinesAsTheyArriveAndKeepsTheExitCode(): void
    {
        $seen = [];
        $result = PrebuildTaskHandler::stream([PHP_BINARY, '-r', 'echo "one\n"; fflush(STDOUT); fwrite(STDERR, "two\n"); exit(2);'],
            static function (string $line) use (&$seen): void {
                $seen[] = $line;
            });

        assertSame(2, $result['code']);
        assertSame(['one', 'two'], $seen);
        assertSame(['one', 'two'], $result['lines']);
    }

    public function testPageRequestsPokeARunningPrebuildAtMostOnceAMinute(): void
    {
        [$root] = $this->preparing();
        $before = getenv('FORUM_TASK_QUEUE_AUTO_START');
        putenv('FORUM_TASK_QUEUE_AUTO_START=false');
        try {
            assertSame(true, Prebuild::pokeIfDue($root, 1000));
            assertSame(false, Prebuild::pokeIfDue($root, 1030));
            assertSame(true, Prebuild::pokeIfDue($root, 1061));
            (new Prebuild($root))->clear();
            assertSame(false, Prebuild::pokeIfDue($root, 2000));
        } finally {
            putenv($before === false ? 'FORUM_TASK_QUEUE_AUTO_START' : 'FORUM_TASK_QUEUE_AUTO_START=' . $before);
        }
    }

    /** @return array{0: string, 1: Prebuild} a project root with a prebuild record and an export */
    private function preparing(): array
    {
        $root = sys_get_temp_dir() . '/prebuild-task-' . bin2hex(random_bytes(6));
        mkdir($root . '/state', 0777, true);
        $prebuild = new Prebuild($root, null, static fn (): bool => true, static fn (): string => 'updating');
        $target = str_repeat('b', 40);
        mkdir($prebuild->exportPath($target) . '/scripts', 0777, true);
        touch($prebuild->exportPath($target) . '/scripts/task_queue.php');
        $prebuild->update(['Target-Commit' => $target, 'Old-Commit' => str_repeat('a', 40), 'Action' => 'deploy', 'Step' => Prebuild::STEP_BUILDING]);

        return [$root, $prebuild];
    }
}
