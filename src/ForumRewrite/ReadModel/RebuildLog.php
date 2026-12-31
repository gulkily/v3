<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Support\BlockLog;

/**
 * Why each read-model rebuild happened: read_model_rebuilds.txt beside the live database (where
 * the stale marker lives), `Key: value` blocks, newest last. Rebuilds should not run in daily
 * operation, so each one says what started it.
 *
 * - `requested`: a page request found the read model unusable or behind (Application's
 *   ensureReadModel()), with the detailed reason and the stale marker's contents, which are
 *   deleted once the rebuild finishes. Repeats of the same request within REPEAT_SECONDS are
 *   skipped, since every page asks again until the rebuild is done.
 * - `started`, `finished`, `failed`: written by ReadModelBuilder for every full build, live file
 *   or candidate, with the builder's reason, where it ran and how long it took.
 * - `fallback`: a write could not update the read model in place (LocalWriteService), with
 *   which update it was and why. `Then: handed_off` means the write returned and left the
 *   update to a worker; `Then: rebuilt_in_write` (a retraction only) comes just before that
 *   write's `started` entry.
 * - `caught_up`, `catch_up_failed`: the read model was brought up to date from the files the
 *   missed commits touched (PendingWriteUpdate), or could not be and is built again.
 */
final class RebuildLog
{
    public const FILE = 'read_model_rebuilds.txt';
    public const REPEAT_SECONDS = 600;
    /** A schema mismatch follows a deploy that changed how data is stored. */
    public const PLANNED_REQUEST_REASONS = ['schema_identity_mismatch'];
    /** Builder reasons that mean a smaller update failed during daily operation. */
    public const UNPLANNED_BUILD_REASONS = ['write_refresh'];

    public function __construct(private readonly string $databasePath)
    {
    }

    public function path(): string
    {
        return dirname($this->databasePath) . '/' . self::FILE;
    }

    /** @param array<string, mixed>|null $staleMarker ReadModelStaleMarker::read() */
    public function requested(string $reason, ?array $staleMarker, string $requestPath, bool $workerAvailable, string $chosen, ?int $now = null): bool
    {
        $now ??= time();
        $fields = [
            'At' => gmdate('Y-m-d\\TH:i:s\\Z', $now),
            'Event' => 'requested',
            'Reason' => $reason,
            'Stale-Reason' => self::scalar($staleMarker['reason'] ?? null),
            'Stale-Commit' => self::scalar($staleMarker['commit_sha'] ?? null),
            'Stale-Message' => self::scalar($staleMarker['message'] ?? null),
            'Path' => $requestPath,
            'Worker' => $workerAvailable ? 'available' : 'none',
            'Chosen' => $chosen,
        ];
        $signature = implode('|', [$reason, $fields['Stale-Reason'], $fields['Stale-Commit'], $chosen]);
        if ($this->repeated($signature, $now)) {
            return false;
        }

        return BlockLog::append($this->path(), $fields);
    }

    public function started(string $reason, string $target, bool $resumable): void
    {
        BlockLog::append($this->path(), [
            'At' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'Event' => 'started',
            'Reason' => $reason,
            'Ran-In' => self::ranIn(),
            'Target' => basename($target),
            'Resumable' => $resumable ? 'yes' : 'no',
        ]);
    }

    public function finished(string $reason, string $target, float $milliseconds, int $attempt = 1, ?string $error = null): void
    {
        $fields = [
            'At' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'Event' => $error === null ? 'finished' : 'failed',
            'Reason' => $reason,
            'Ran-In' => self::ranIn(),
            'Target' => basename($target),
            'Duration-Ms' => (string) round($milliseconds),
            'Attempt' => (string) $attempt,
        ];
        if ($error !== null) {
            $fields['Error'] = mb_substr($error, 0, 300);
        }
        BlockLog::append($this->path(), $fields);
    }

    /**
     * A write gave up on its targeted update. `$cause` is `not_current` (the read model was
     * behind or unreadable before the write), `update_failed` (the update threw) or
     * `no_targeted_path` (this kind of change has no targeted update).
     */
    public function fallback(string $update, string $cause, string $reason, bool $handedOff = false): void
    {
        BlockLog::append($this->path(), [
            'At' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'Event' => 'fallback',
            'Update' => $update,
            'Cause' => $cause,
            'Reason' => mb_substr($reason, 0, 300),
            'Then' => $handedOff ? 'handed_off' : 'rebuilt_in_write',
            'Ran-In' => self::ranIn(),
        ]);
    }

    /** A catch-up of writes the read model had missed: done, or why it needs a full build. */
    public function caughtUp(bool $done, int $commits, float $milliseconds, ?string $error = null): void
    {
        $fields = [
            'At' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'Event' => $done ? 'caught_up' : 'catch_up_failed',
            'Reason' => PendingWriteUpdate::REASON,
            'Ran-In' => self::ranIn(),
            'Commits' => (string) $commits,
            'Duration-Ms' => (string) round($milliseconds),
        ];
        if ($error !== null) {
            $fields['Error'] = mb_substr($error, 0, 300);
        }
        BlockLog::append($this->path(), $fields);
    }

    /**
     * How many full builds started since `$since`, by the builder's reason, and how many
     * writes fell back, by update and cause. Most frequent first.
     *
     * @return array{builds: array<string, int>, fallbacks: array<string, int>}
     */
    public function countsByReason(int $since): array
    {
        $builds = [];
        $fallbacks = [];
        foreach ($this->entries(5000) as $entry) {
            if ((strtotime($entry['At'] ?? '') ?: 0) < $since) {
                break;
            }
            if (($entry['Event'] ?? '') === 'started') {
                $key = $entry['Reason'] ?? '-';
                $builds[$key] = ($builds[$key] ?? 0) + 1;
            } elseif (($entry['Event'] ?? '') === 'fallback') {
                $key = ($entry['Update'] ?? '-') . ' · ' . str_replace('_', ' ', $entry['Cause'] ?? '-');
                $fallbacks[$key] = ($fallbacks[$key] ?? 0) + 1;
            }
        }
        arsort($builds);
        arsort($fallbacks);

        return ['builds' => $builds, 'fallbacks' => $fallbacks];
    }

    /** @return list<array<string, string>> newest first */
    public function entries(int $limit = 20): array
    {
        return BlockLog::newest($this->path(), $limit);
    }

    /**
     * The newest entry since $since that daily operation should not have caused, or null.
     *
     * @return array<string, string>|null
     */
    public function newestUnplanned(int $since): ?array
    {
        foreach ($this->entries(200) as $entry) {
            $at = strtotime($entry['At'] ?? '') ?: 0;
            if ($at < $since) {
                return null;
            }
            if (self::unplanned($entry)) {
                return $entry;
            }
        }

        return null;
    }

    /** @param array<string, string> $entry */
    public static function unplanned(array $entry): bool
    {
        $reason = $entry['Reason'] ?? '';

        return match ($entry['Event'] ?? '') {
            'requested' => !in_array($reason, self::PLANNED_REQUEST_REASONS, true),
            'started' => in_array($reason, self::UNPLANNED_BUILD_REASONS, true),
            'fallback' => true,
            default => false,
        };
    }

    private function repeated(string $signature, int $now): bool
    {
        $lastPath = $this->path() . '.last';
        $last = is_file($lastPath) ? (string) @file_get_contents($lastPath) : '';
        [$lastSignature, $lastAt] = array_pad(explode("\t", trim($last), 2), 2, '0');
        if ($lastSignature === $signature && $now - (int) $lastAt < self::REPEAT_SECONDS) {
            return true;
        }
        @file_put_contents($lastPath, $signature . "\t" . $now . "\n", LOCK_EX);

        return false;
    }

    private static function ranIn(): string
    {
        return PHP_SAPI === 'cli' ? 'command line or worker' : 'page request';
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
