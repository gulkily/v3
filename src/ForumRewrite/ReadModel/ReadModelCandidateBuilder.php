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
     */
    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $liveDatabasePath,
        private readonly string $rebuildReason = 'manual',
        private readonly ?\Closure $progressReporter = null,
        private readonly bool $resumable = false,
    ) {
    }

    public function build(): string
    {
        $directory = dirname($this->liveDatabasePath);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create read-model candidate directory: ' . $directory);
        }

        $candidatePath = $this->resumable ? self::resumablePath($this->repositoryRoot, $this->liveDatabasePath) : null;
        if ($candidatePath === null) {
            return $this->buildOnce($directory . '/.' . basename($this->liveDatabasePath)
                . '.candidate-' . bin2hex(random_bytes(8)) . '.sqlite3');
        }

        $lock = self::lock($candidatePath);
        try {
            $removed = self::removeOrphans($this->liveDatabasePath, $candidatePath);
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
        $head = ReadModelMetadata::repositoryHead($repositoryRoot);
        if (!preg_match('/^[0-9a-f]{40,64}$/', $head)) {
            return null;
        }
        $identity = ReadModelMetadata::expectedSchemaIdentity();
        $key = substr(hash('sha256', implode("\n", [$identity['schema_version'], $identity['schema_fingerprint'], $head, $repositoryRoot])), 0, 16);

        return dirname($liveDatabasePath) . '/.' . basename($liveDatabasePath) . '.resume-' . $key . '.sqlite3';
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
     * one-off ones older than a day. A candidate whose lock is held is in use and kept.
     *
     * @return int candidates removed
     */
    public static function removeOrphans(string $liveDatabasePath, ?string $keep = null, ?int $now = null): int
    {
        $prefix = dirname($liveDatabasePath) . '/.' . basename($liveDatabasePath);
        $candidates = [];
        foreach (glob($prefix . '.resume-*.sqlite3*') ?: [] as $file) {
            if (preg_match('/^(.*\.resume-[0-9a-f]{16}\.sqlite3)/', $file, $match)) {
                $candidates[$match[1]] = true;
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
        } catch (\Throwable $throwable) {
            self::remove($candidatePath);
            throw $throwable;
        }

        return $candidatePath;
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
