<?php

declare(strict_types=1);

namespace ForumRewrite\Deploy;

use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\Support\PhpCli;

/**
 * Moves code and site data together once a prebuild's candidate is ready. Under the read-model
 * write lock (no post lands meanwhile) it catches the candidate up with the incoming code's
 * `prebuild-catchup` (seconds: only the commits since the build), marks the record
 * `switching`, moves the code, marks it `code_moved`, has the new code swap the file in, logs the
 * deploy and clears the record.
 *
 * Page requests check the record first ({@see self::guard()}): while it says switching they get
 * the busy page, never the wrong-schema path. A mark older than {@see self::STALE_SECONDS} means
 * the switching worker died; the request finishes the switch, or hands it back to the worker
 * when the code never moved.
 */
final class PrebuildSwitch
{
    public const STALE_SECONDS = 120;

    /**
     * Rounds of "catch up under the lock; when it can't, build again outside it" before the
     * switch builds once while holding the lock (reads go on, posting waits).
     */
    public const CATCH_UP_ROUNDS = 3;

    /** Upper bound on the settle wait after a switch, whatever the PHP settings say. */
    public const MAX_SETTLE_SECONDS = 30;

    /** Classes this process needs after the code on disk changes, loaded while it is still its own. */
    private const PRELOAD = [
        PrebuildFailed::class,
        PrebuildSwitching::class,
        PhpCli::class,
        \ForumRewrite\ReadModel\ReadModelCandidateBuilder::class,
        \ForumRewrite\ReadModel\ReadModelConnection::class,
        \ForumRewrite\TaskQueue\SqliteTaskQueueStore::class,
    ];

    /**
     * @param (\Closure(list<string>): array{code: int, lines: list<string>})|null $runPromote runs
     *        the new code's `prebuild-promote`; tests stand in for the child process
     * @param (\Closure(list<string>): array{code: int, lines: list<string>})|null $runCatchUp runs
     *        the new code's `prebuild-catchup`; tests stand in for the child process
     */
    public function __construct(
        private readonly Prebuild $prebuild,
        private readonly AppUpdate $update,
        private readonly ?\Closure $runPromote = null,
        private readonly ?int $lockTimeoutSeconds = null,
        private readonly ?\Closure $runCatchUp = null,
    ) {
    }

    /**
     * @param \Closure(string): void $report
     * @param \Closure(): ?string $buildAgain builds a candidate; '' when posts overtook it and it
     *        couldn't catch up, null when the prebuild stopped
     */
    public function run(string $candidate, \Closure $report, \Closure $buildAgain): void
    {
        foreach (self::PRELOAD as $class) {
            class_exists($class);
        }
        for ($round = 1; ; $round++) {
            $lastRound = $round >= self::CATCH_UP_ROUNDS;
            $report('Preparing update: waiting for the write lock to switch');
            $next = $this->writeLock()->withExclusiveLock(function () use ($candidate, $report, $buildAgain, $lastRound): string {
                if ($this->prebuild->record() === null) {
                    $report('Preparing update: stopped');
                    return 'done';
                }
                if (!$this->isCurrent($candidate)) {
                    $caughtUp = $this->catchUpUnderLock($candidate, $report);
                    if (!$caughtUp && !$lastRound && $this->canCatchUp()) {
                        return 'build'; // release the lock, so posting goes on while it builds
                    }
                    if (!$caughtUp) {
                        $report('Preparing update: new posts landed; building once more while posting waits');
                        $candidate = (string) $buildAgain();
                        if ($candidate === '' && $this->prebuild->record() === null) {
                            $report('Preparing update: stopped');
                            return 'done';
                        }
                        if (!$this->isCurrent($candidate)) {
                            throw new PrebuildFailed('The site data built under the write lock is still behind the posts.');
                        }
                    }
                }
                $this->switchLocked($candidate, $report);
                return 'done';
            });
            if ($next === 'done') {
                return;
            }
            $report('Preparing update: building again while posting goes on');
            $built = $buildAgain();
            if ($built === null) {
                $report('Preparing update: stopped');
                return;
            }
            if ($built !== '') {
                $candidate = $built;
            }
        }
    }

    /** Caller holds the write lock and the candidate is current. */
    private function switchLocked(string $candidate, \Closure $report): void
    {
        $record = (array) $this->prebuild->record();
        $this->prebuild->update(['Candidate' => $candidate, 'Step' => Prebuild::STEP_SWITCHING, 'Switch-At' => gmdate('Y-m-d\TH:i:s\Z')]);
        $report('Preparing update: switching to ' . substr($record['Target-Commit'], 0, 12));
        $moved = $this->update->moveForPrebuild($record['Target-Commit'], $record['Action'] ?? 'deploy');
        if ($moved['outcome'] !== 'moved') {
            // Nothing switched: hand the record back to the build, keeping the candidate.
            $this->prebuild->update(['Step' => Prebuild::STEP_BUILDING, 'Switch-At' => '', 'Failure' => $moved['message']]);
            throw new PrebuildFailed('Switching the code failed: ' . $moved['message']);
        }
        $this->prebuild->update(['Step' => Prebuild::STEP_CODE_MOVED, 'Moved-From' => (string) $moved['old_commit']]);
        $this->promoteAndFinish($report, $moved['message']);
    }

    /**
     * Caller holds the write lock: the incoming code brings the candidate up to the posts that
     * landed since its build. False when it can't (an older target without the command, or
     * changes it can't map); the reason is in the progress lines.
     */
    private function catchUpUnderLock(string $candidate, \Closure $report): bool
    {
        if ($candidate === '' || !is_file($candidate) || !$this->canCatchUp()) {
            return false;
        }
        $report('Preparing update: catching up the posts written during the build');
        $record = (array) $this->prebuild->record();
        $command = [PhpCli::binary(), $this->prebuild->exportPath((string) $record['Target-Commit']) . '/scripts/task_queue.php', 'prebuild-catchup',
            '--candidate=' . $candidate,
            '--repository-root=' . $this->prebuild->repositoryRoot(),
            '--database-path=' . $this->prebuild->databasePath()];
        $result = $this->runCatchUp !== null ? ($this->runCatchUp)($command) : PrebuildTaskHandler::stream($command, $report);

        return $result['code'] === 0 && $this->isCurrent($candidate);
    }

    /** Whether the incoming code has `prebuild-catchup` (code from before cycle 4b does not). */
    private function canCatchUp(): bool
    {
        if ($this->runCatchUp !== null) {
            return true;
        }
        $record = $this->prebuild->record();
        $script = $record === null ? '' : $this->prebuild->exportPath((string) $record['Target-Commit']) . '/scripts/task_queue.php';

        return $script !== '' && is_file($script) && str_contains((string) file_get_contents($script), "'prebuild-catchup'");
    }

    /**
     * Run before a page request reads the read model. Returns when the request may go on.
     *
     * @param (\Closure(Prebuild): self)|null $makeSwitch builds the switch used to recover; tests only
     * @throws PrebuildSwitching while a switch runs
     */
    public static function guard(string $projectRoot, ?int $now = null, ?\Closure $makeSwitch = null): void
    {
        $prebuild = new Prebuild($projectRoot);
        self::guardSettling($prebuild, $now ?? time());
        if (!is_file($prebuild->recordPath())) {
            return;
        }
        $record = $prebuild->record();
        $step = $record['Step'] ?? '';
        if (!in_array($step, [Prebuild::STEP_SWITCHING, Prebuild::STEP_CODE_MOVED], true)) {
            return;
        }
        $since = strtotime($record['Switch-At'] ?? '') ?: 0;
        if (($now ?? time()) - $since <= self::STALE_SECONDS) {
            throw new PrebuildSwitching('The site is switching to its update.');
        }
        $switch = $makeSwitch !== null ? $makeSwitch($prebuild) : new self($prebuild, new AppUpdate($projectRoot), null, 1);
        $switch->recover();
    }

    /**
     * Just after a switch, a PHP process with OPcache may still run some old files beside new
     * ones until it rechecks their timestamps (`opcache.revalidate_freq`, 2 s by default). Such a
     * mix computes a schema identity that matches neither the old nor the new site data and
     * would queue a full rebuild. So requests keep getting the busy page until that recheck has
     * happened everywhere.
     */
    private static function guardSettling(Prebuild $prebuild, int $now): void
    {
        $mark = $prebuild->settlePath();
        if (!is_file($mark)) {
            return;
        }
        $switchedAt = (int) trim((string) @file_get_contents($mark));
        if ($now - $switchedAt <= self::settleSeconds()) {
            throw new PrebuildSwitching('The site is switching to its update.');
        }
        @unlink($mark);
    }

    /** Seconds after a switch during which this process may still run a mix of old and new code. */
    public static function settleSeconds(): int
    {
        $enabled = filter_var(ini_get(PHP_SAPI === 'cli' ? 'opcache.enable_cli' : 'opcache.enable'), FILTER_VALIDATE_BOOLEAN);
        if (!$enabled || !function_exists('opcache_get_status')) {
            return 1;
        }
        $revalidates = filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOLEAN);

        // Without timestamp checks old files stay until PHP reloads (the runbook says to reload);
        // waiting can't help, so only the switch itself is covered.
        return $revalidates ? min(self::MAX_SETTLE_SECONDS, max(0, (int) ini_get('opcache.revalidate_freq')) + 2) : 2;
    }

    /**
     * Finishes a switch whose worker died. When the code moved, the new code swaps the file in;
     * when it never moved, the record goes back to building and the task's next attempt switches.
     *
     * @throws PrebuildSwitching when another request is recovering it or it can't be finished yet
     */
    public function recover(): void
    {
        try {
            $this->writeLock()->withExclusiveLock(function (): void {
                $record = $this->prebuild->record();
                $step = $record['Step'] ?? '';
                if ($record === null || !in_array($step, [Prebuild::STEP_SWITCHING, Prebuild::STEP_CODE_MOVED], true)) {
                    return; // someone else finished it
                }
                $moved = $step === Prebuild::STEP_CODE_MOVED || $this->update->currentCommit() === $record['Target-Commit'];
                if (!$moved) {
                    $this->prebuild->update(['Step' => Prebuild::STEP_BUILDING, 'Switch-At' => '', 'Failure' => 'The switch stopped before the code moved.']);
                    return;
                }
                $this->promoteAndFinish(static function (): void {
                }, '');
            });
        } catch (PrebuildFailed $failed) {
            error_log('Prebuild recovery: ' . $failed->getMessage());
            throw new PrebuildSwitching('The site is finishing its update: ' . $failed->getMessage(), 0, $failed);
        } catch (\RuntimeException $busy) {
            if (str_starts_with($busy->getMessage(), 'Timed out waiting for execution lock: ')) {
                throw new PrebuildSwitching('The site is finishing its update.', 0, $busy);
            }
            throw $busy;
        }
    }

    /** Caller holds the write lock and the code is at the target. */
    private function promoteAndFinish(\Closure $report, string $note): void
    {
        $record = (array) $this->prebuild->record();
        $candidate = $record['Candidate'] ?? '';
        $command = [PhpCli::binary(), $this->update->appRoot() . '/scripts/task_queue.php', 'prebuild-promote',
            '--candidate=' . $candidate,
            '--repository-root=' . $this->prebuild->repositoryRoot(),
            '--database-path=' . $this->prebuild->databasePath(),
            '--caller-holds-lock'];
        $result = $this->runPromote !== null ? ($this->runPromote)($command) : PrebuildTaskHandler::stream($command, $report);
        if ($result['code'] !== 0) {
            // The record stays at code_moved: the next request after STALE_SECONDS tries again.
            throw new PrebuildFailed('Swapping in the new site data failed after the code moved (exit ' . $result['code'] . '): '
                . implode(' | ', array_slice($result['lines'], -3)));
        }
        @file_put_contents($this->prebuild->settlePath(), (string) time());
        $this->update->recordPrebuildSwitch($record, $record['Moved-From'] ?? $record['Old-Commit'] ?? '', $note);
        $this->prebuild->clear();
        $report('Preparing update: switched; new code and site data in use');
    }

    private function isCurrent(string $candidate): bool
    {
        if ($candidate === '' || !is_file($candidate)) {
            return false;
        }
        try {
            $pdo = new \PDO('sqlite:' . $candidate);
            $head = $pdo->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn();
        } catch (\Throwable) {
            return false;
        }

        return is_string($head) && $head === ReadModelMetadata::repositoryHead($this->prebuild->repositoryRoot());
    }

    private function writeLock(): ExecutionLock
    {
        return new ExecutionLock(dirname($this->prebuild->databasePath()) . '/forum-rewrite.lock', $this->lockTimeoutSeconds);
    }
}
