<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use RuntimeException;

/**
 * What a resumable build's finished phases left in memory, kept in a file beside the candidate
 * so a later attempt can skip those phases. An internal cache, not a human-facing record:
 * entries are PHP's own serialized form, appended one per finished phase.
 *
 * A phase's entry is written just before its database commit. An attempt killed between the
 * two leaves an entry for a phase the database doesn't list as finished; loading ignores it,
 * and the rerun's later entry wins.
 */
final class ReadModelResumeScratch
{
    public function __construct(private readonly string $path)
    {
    }

    /**
     * @param array<string, true> $finishedPhases
     * @return array{values: array<string, mixed>, state: ?array<string, mixed>, phases: array<string, true>}
     *         values left by finished phases, the builder state after the last of them, and
     *         which finished phases have an entry (a lost or damaged file leaves some without)
     */
    public function load(array $finishedPhases): array
    {
        $values = [];
        $state = null;
        $phases = [];
        foreach ($this->entries(truncateTail: true) as [$phase, $phaseValues, $phaseState]) {
            if (!isset($finishedPhases[$phase])) {
                continue;
            }
            $values = array_merge($values, $phaseValues);
            $state = $phaseState;
            $phases[$phase] = true;
        }

        return ['values' => $values, 'state' => $state, 'phases' => $phases];
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $state
     */
    public function append(string $phase, array $values, array $state): void
    {
        $data = serialize([$phase, $values, $state]);
        $handle = fopen($this->path, 'ab');
        if ($handle === false) {
            throw new RuntimeException('Unable to write the read-model resume file: ' . $this->path);
        }
        try {
            $entry = strlen($data) . "\n" . $data;
            // A short write (disk full) must fail here, not leave a phase that looks saved.
            if (fwrite($handle, $entry) !== strlen($entry) || !fflush($handle)) {
                throw new RuntimeException('Unable to write the read-model resume file: ' . $this->path);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Saves part of a loop's results inside an unfinished phase. Batch entries never count as a
     * finished phase; results are pure functions of their items, so any saved batch is valid.
     *
     * @param array<int|string, mixed> $results
     */
    public function appendBatch(string $key, array $results): void
    {
        $this->append('batch:' . $key, $results, []);
    }

    /** @return array<int|string, mixed> every saved result for $key, keyed like the loop's items */
    public function batches(string $key): array
    {
        $results = [];
        foreach ($this->entries(truncateTail: true) as [$entryKey, $values]) {
            if ($entryKey === 'batch:' . $key) {
                $results = $values + $results;
            }
        }

        return $results;
    }

    public function delete(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
        }
    }

    /** @return \Generator<int, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>}> */
    private function entries(bool $truncateTail): \Generator
    {
        if (!is_file($this->path)) {
            return;
        }
        $handle = fopen($this->path, 'r+b');
        if ($handle === false) {
            throw new RuntimeException('Unable to read the read-model resume file: ' . $this->path);
        }
        try {
            $complete = 0;
            while (($header = fgets($handle)) !== false) {
                $length = (int) $header;
                $data = $length > 0 ? fread($handle, $length) : '';
                if (!is_string($data) || strlen($data) !== $length || !str_ends_with($header, "\n")) {
                    break;
                }
                $entry = @unserialize($data);
                if (!is_array($entry) || count($entry) !== 3) {
                    break;
                }
                $complete = ftell($handle);
                yield $entry;
            }
            // A kill mid-append leaves a partial entry; cut it so new entries line up.
            if ($truncateTail && $complete < (int) fstat($handle)['size']) {
                ftruncate($handle, $complete);
            }
        } finally {
            fclose($handle);
        }
    }
}
