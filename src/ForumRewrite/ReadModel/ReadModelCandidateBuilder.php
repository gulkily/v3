<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\CanonicalRecordRepository;
use PDO;
use RuntimeException;

final class ReadModelCandidateBuilder
{
    /** @var array<string, float> */
    private array $timings = [];
    private ?float $deadline = null;

    /**
     * @param bool $resumable build into a file named by schema and starting HEAD that a killed
     *                        attempt leaves behind, so the next attempt continues it (queued rebuilds)
     * @param bool $prebuild  resumable, but named for a deploy's prebuild: the incoming code builds it
     *                        for the running copy, and that copy's orphan cleanup must leave it alone
     */
    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $liveDatabasePath,
        private readonly string $rebuildReason = 'manual',
        private readonly ?\Closure $progressReporter = null,
        private readonly bool $resumable = false,
        private readonly bool $prebuild = false,
        private readonly bool $catchUp = false,
    ) {
    }

    /** Catch-up passes without the lock before a candidate still behind is handed back. */
    public const CATCH_UP_PASSES = 3;

    public function build(): string
    {
        $directory = dirname($this->liveDatabasePath);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create read-model candidate directory: ' . $directory);
        }

        if ($this->prebuild) {
            $candidatePath = self::prebuildPath($this->repositoryRoot, $this->liveDatabasePath);
            if ($candidatePath === null) {
                throw new RuntimeException('A prebuild needs a Git HEAD in the repository: ' . $this->repositoryRoot);
            }
        } else {
            $candidatePath = $this->resumable ? self::resumablePath($this->repositoryRoot, $this->liveDatabasePath) : null;
        }
        if ($candidatePath === null) {
            return $this->buildOnce($directory . '/.' . basename($this->liveDatabasePath)
                . '.candidate-' . bin2hex(random_bytes(8)) . '.sqlite3');
        }

        if ($this->catchUp) {
            $earlier = $this->catchUpEarlierCandidate($candidatePath);
            if ($earlier !== null) {
                return $earlier;
            }
        }

        $lock = self::lock($candidatePath);
        try {
            $removed = self::removeOrphans($this->liveDatabasePath, $candidatePath, null, $this->prebuild);
            if ($removed > 0) {
                $this->report("Read model: removed {$removed} leftover candidate file(s) from older attempts.");
            }
            return $this->buildResumable($candidatePath);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** A resumable build stops at its first commit after this time ({@see ReadModelBuilder::stopAfter()}). */
    public function stopAfter(?float $deadline): self
    {
        $this->deadline = $deadline;
        return $this;
    }

    /** @return array<string, float> phase timings of the last successful build */
    public function timings(): array
    {
        return $this->timings;
    }

    /**
     * The resumable candidate for the current schema and HEAD, or null when there is no Git
     * HEAD to name it by (then content can change without the name changing).
     */
    public static function resumablePath(string $repositoryRoot, string $liveDatabasePath): ?string
    {
        return self::namedPath($repositoryRoot, $liveDatabasePath, 'resume');
    }

    /**
     * The prebuild candidate for the current (incoming) schema and HEAD. Its own prefix keeps it
     * out of {@see self::removeOrphans()} as run by the code still serving, which would otherwise
     * delete it as a candidate of another schema.
     */
    public static function prebuildPath(string $repositoryRoot, string $liveDatabasePath): ?string
    {
        return self::namedPath($repositoryRoot, $liveDatabasePath, 'prebuild');
    }

    /** @return list<string> prebuild candidates beside the live database, of any schema or HEAD */
    public static function prebuildCandidates(string $liveDatabasePath): array
    {
        $prefix = dirname($liveDatabasePath) . '/.' . basename($liveDatabasePath);

        return array_values(preg_grep('/\.prebuild-[0-9a-f]{16}\.sqlite3$/', glob($prefix . '.prebuild-*.sqlite3') ?: []) ?: []);
    }

    private static function namedPath(string $repositoryRoot, string $liveDatabasePath, string $kind): ?string
    {
        $head = ReadModelMetadata::repositoryHead($repositoryRoot);
        if (!preg_match('/^[0-9a-f]{40,64}$/', $head)) {
            return null;
        }
        $identity = ReadModelMetadata::expectedSchemaIdentity();
        $key = substr(hash('sha256', implode("\n", [$identity['schema_version'], $identity['schema_fingerprint'], $head, $repositoryRoot])), 0, 16);

        return dirname($liveDatabasePath) . '/.' . basename($liveDatabasePath) . '.' . $kind . '-' . $key . '.sqlite3';
    }

    /** @return resource an exclusive lock on the candidate, held while one process builds it */
    public static function lock(string $candidatePath)
    {
        $handle = fopen($candidatePath . '.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Unable to open the read-model candidate lock: ' . $candidatePath . '.lock');
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new ReadModelCandidateBusy('Another process is building this read-model candidate: ' . basename($candidatePath));
        }

        return $handle;
    }

    /** Deletes a candidate and the files beside it (journal, resume scratch, lock). */
    public static function remove(string $candidatePath): void
    {
        foreach (['', '-journal', '-wal', '-shm', '.resume', '.lock'] as $suffix) {
            if (is_file($candidatePath . $suffix)) {
                @unlink($candidatePath . $suffix);
            }
        }
    }

    /**
     * Deletes candidates nothing will finish: resumable ones for another schema or HEAD, and
     * one-off ones older than a day. A candidate whose lock is held is in use and kept. Prebuild
     * candidates are left alone unless $prebuilds is set: only a prebuild cleans up after one.
     *
     * @return int candidates removed
     */
    public static function removeOrphans(string $liveDatabasePath, ?string $keep = null, ?int $now = null, bool $prebuilds = false): int
    {
        $prefix = dirname($liveDatabasePath) . '/.' . basename($liveDatabasePath);
        $candidates = [];
        foreach (glob($prefix . '.resume-*.sqlite3*') ?: [] as $file) {
            if (preg_match('/^(.*\.resume-[0-9a-f]{16}\.sqlite3)/', $file, $match)) {
                $candidates[$match[1]] = true;
            }
        }
        if ($prebuilds) {
            foreach (self::prebuildCandidates($liveDatabasePath) as $file) {
                $candidates[$file] = true;
            }
        }
        foreach (glob($prefix . '.candidate-*.sqlite3') ?: [] as $file) {
            if ((int) @filemtime($file) < ($now ?? time()) - 86400) {
                $candidates[$file] = true;
            }
        }
        $removed = 0;
        foreach (array_keys($candidates) as $candidate) {
            if ($candidate === $keep || self::inUse($candidate)) {
                continue;
            }
            self::remove($candidate);
            $removed++;
        }

        return $removed;
    }

    private static function inUse(string $candidatePath): bool
    {
        if (!is_file($candidatePath . '.lock')) {
            return false;
        }
        $handle = @fopen($candidatePath . '.lock', 'c');
        if ($handle === false) {
            return true;
        }
        $free = flock($handle, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return !$free;
    }

    private function buildResumable(string $candidatePath): string
    {
        if (is_file($candidatePath) && self::isValid($this->repositoryRoot, $candidatePath)) {
            $this->report('Read model: the previous attempt already finished this file.');
            return $candidatePath;
        }

        // A failure keeps the file: its finished phases are the next attempt's head start.
        $builder = $this->builder($candidatePath)->resumable()->stopAfter($this->deadline);
        $builder->rebuild();
        $this->timings = $builder->timings();

        try {
            (new RebuildProgress($this->progressReporter))->measure(
                'Read model: validating candidate',
                fn () => self::assertValid($this->repositoryRoot, $candidatePath),
            );
        } catch (ReadModelCandidateBehindHead $behind) {
            if (!$this->catchUp) {
                self::remove($candidatePath);
                throw $behind;
            }
            return $this->caughtUp($candidatePath);
        } catch (\Throwable $throwable) {
            self::remove($candidatePath);
            throw $throwable;
        }

        return $candidatePath;
    }

    /**
     * Brings a finished candidate that is behind HEAD up to it, in up to
     * {@see self::CATCH_UP_PASSES} passes (posts may keep landing). Returns it once current.
     * Throws {@see ReadModelCandidateBehindHead} carrying the kept file when posts kept coming,
     * so the caller can finish under the write lock; a catch-up that can't map the changes
     * deletes the file and throws a plain behind, so the caller builds again.
     */
    private function caughtUp(string $candidatePath): string
    {
        $catchUp = new ReadModelCatchUp($this->repositoryRoot, $this->progressReporter);
        for ($pass = 1; $pass <= self::CATCH_UP_PASSES; $pass++) {
            $result = $catchUp->catchUp($candidatePath);
            if (!$result->caughtUp) {
                self::remove($candidatePath);
                throw new ReadModelCandidateBehindHead('Read-model candidate could not catch up: ' . $result->reason);
            }
            if (self::isValid($this->repositoryRoot, $candidatePath)) {
                return $candidatePath;
            }
        }

        throw ReadModelCandidateBehindHead::kept($candidatePath, 'New commits kept landing while the read-model candidate caught up.');
    }

    /**
     * A finished candidate of this kind and schema from an earlier HEAD (a worker died after
     * building it, or posts landed since): caught up and returned instead of building again.
     * Null when there is none, it is in use, or it can't catch up (then it is deleted).
     */
    private function catchUpEarlierCandidate(string $currentPath): ?string
    {
        $prefix = dirname($this->liveDatabasePath) . '/.' . basename($this->liveDatabasePath);
        $kind = $this->prebuild ? 'prebuild' : 'resume';
        $files = preg_grep('/\.' . $kind . '-[0-9a-f]{16}\.sqlite3$/', glob($prefix . '.' . $kind . '-*.sqlite3') ?: []) ?: [];
        usort($files, static fn (string $a, string $b): int => (int) @filemtime($b) <=> (int) @filemtime($a));
        foreach ($files as $file) {
            if ($file === $currentPath || !self::isFinished($this->repositoryRoot, $file)) {
                continue;
            }
            try {
                $lock = self::lock($file);
            } catch (ReadModelCandidateBusy) {
                continue;
            }
            try {
                $this->report('Read model: found a finished file from an earlier HEAD; catching it up');
                return $this->caughtUp($file);
            } catch (ReadModelCandidateBehindHead $behind) {
                if ($behind->candidatePath !== null) {
                    throw $behind;
                }
                return null; // couldn't map the changes: deleted; build as usual
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        return null;
    }

    /** Finished for this schema and repository, at whatever HEAD. */
    private static function isFinished(string $repositoryRoot, string $candidatePath): bool
    {
        try {
            self::assertValid($repositoryRoot, $candidatePath, false);
            return ReadModelCatchUp::headOf($candidatePath) !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    private function buildOnce(string $candidatePath): string
    {
        try {
            $builder = $this->builder($candidatePath);
            $builder->rebuild();
            $this->timings = $builder->timings();
            (new RebuildProgress($this->progressReporter))->measure(
                'Read model: validating candidate',
                fn () => self::assertValid($this->repositoryRoot, $candidatePath),
            );

            return $candidatePath;
        } catch (\Throwable $throwable) {
            @unlink($candidatePath);
            throw $throwable;
        }
    }

    private function builder(string $candidatePath): ReadModelBuilder
    {
        return new ReadModelBuilder(
            $this->repositoryRoot,
            $candidatePath,
            new CanonicalRecordRepository($this->repositoryRoot),
            $this->rebuildReason,
            $this->progressReporter,
        );
    }

    private static function isValid(string $repositoryRoot, string $candidatePath): bool
    {
        try {
            self::assertValid($repositoryRoot, $candidatePath);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function report(string $message): void
    {
        if ($this->progressReporter !== null) {
            ($this->progressReporter)($message);
        }
    }

    public static function assertValid(string $repositoryRoot, string $candidatePath, bool $requireCurrentHead = true): void
    {
        $pdo = (new ReadModelConnection($candidatePath))->open();
        $metadata = $pdo->query('SELECT key, value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
        $expectedHead = $requireCurrentHead ? ReadModelMetadata::repositoryHead($repositoryRoot) : null;
        if (!ReadModelMetadata::hasExpectedSchemaIdentity($metadata)
            || ($metadata['repository_root'] ?? null) !== $repositoryRoot) {
            throw new RuntimeException('Read-model candidate metadata does not match the current repository.');
        }
        if ($requireCurrentHead && ($metadata['repository_head'] ?? null) !== $expectedHead) {
            throw new ReadModelCandidateBehindHead('Read-model candidate metadata does not match the current repository.');
        }

        $integrity = $pdo->query('PRAGMA quick_check')->fetchColumn();
        if ($integrity !== 'ok') {
            throw new RuntimeException('Read-model candidate failed SQLite integrity validation.');
        }
    }
}
