<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Write\StaticArtifactInvalidator;

/**
 * A write that could not update the read model does not rebuild it (write_path Stage 3). It
 * marks the read model stale with {@see self::REASON} and returns; pages keep serving the read
 * model as it was. A worker (or, with no worker, the next page request) then calls
 * {@see self::catchUp()}: the live file catches up from the files the missed commits touched,
 * and only when that cannot map the changes is the read model built again.
 *
 * The marker says which update gave up first and why, the newest missed commit, the threads to
 * refresh in high-traffic mode and where the generated pages are, so whoever catches up can
 * clear pages rendered while the read model was behind.
 */
final class PendingWriteUpdate
{
    public const REASON = 'write_update_pending';
    private const MAX_THREADS = 50;

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
    ) {
    }

    /**
     * Marks the read model as waiting for `$commitSha`. An older marker of this kind keeps its
     * first update and cause; a marker of any other kind is left alone (it needs a full build).
     *
     * @param list<string> $artifactRoots
     * @param bool $canCatchUp false when the live file may be half updated and must be built again
     */
    public function mark(string $update, string $cause, string $message, string $commitSha, array $artifactRoots, ?string $threadId = null, bool $canCatchUp = true): void
    {
        $marker = new ReadModelStaleMarker($this->databasePath);
        $existing = $marker->read();
        if ($marker->exists() && ($existing['reason'] ?? null) !== self::REASON) {
            return;
        }
        $threads = array_values(array_filter(explode(' ', $existing['threads'] ?? '')));
        if ($threadId !== null && !in_array($threadId, $threads, true) && count($threads) < self::MAX_THREADS) {
            $threads[] = $threadId;
        }
        $marker->mark([
            'reason' => self::REASON,
            'update' => $existing['update'] ?? $update,
            'cause' => $existing['cause'] ?? $cause,
            'message' => $existing['message'] ?? mb_substr($message, 0, 300),
            'commit_sha' => $commitSha,
            'marked_at' => $existing['marked_at'] ?? gmdate('c'),
            'writes' => (string) ((int) ($existing['writes'] ?? 0) + 1),
            'catch_up' => ($existing['catch_up'] ?? 'yes') === 'no' || !$canCatchUp ? 'no' : 'yes',
            'threads' => implode(' ', $threads),
            'artifact_roots' => implode(PATH_SEPARATOR, $artifactRoots),
        ]);
    }

    /**
     * Brings the live read model up to HEAD for a marker of this kind. The caller holds the
     * write lock. True when the read model is current again and the marker is gone; false when
     * there is no such marker or the changes need a full build (the marker then stays).
     *
     * @param (\Closure(string): void)|null $report
     * @param bool $refreshPages false when the caller calls {@see self::refreshPages()} itself,
     *        after it has released the lock
     */
    public function catchUp(?\Closure $report = null, bool $refreshPages = true): bool
    {
        $marker = new ReadModelStaleMarker($this->databasePath);
        $pending = $this->pending();
        if ($pending === null || ($pending['catch_up'] ?? 'yes') !== 'yes') {
            return false;
        }
        $log = new RebuildLog($this->databasePath);
        $startedAt = hrtime(true);
        try {
            ReadModelCandidateBuilder::assertValid($this->repositoryRoot, $this->databasePath, false);
            $result = (new ReadModelCatchUp($this->repositoryRoot, $report))->catchUp($this->databasePath);
        } catch (\Throwable $error) {
            $log->caughtUp(false, 0, (hrtime(true) - $startedAt) / 1e6, $error->getMessage());
            $marker->mark(['catch_up' => 'no', 'catch_up_error' => mb_substr($error->getMessage(), 0, 300)] + $pending);

            return false;
        }
        $milliseconds = (hrtime(true) - $startedAt) / 1e6;
        if (!$result->caughtUp) {
            // Tried once: later writes and requests leave it to the worker's build.
            $log->caughtUp(false, 0, $milliseconds, $result->reason);
            $marker->mark(['catch_up' => 'no', 'catch_up_error' => mb_substr($result->reason, 0, 300)] + $pending);

            return false;
        }
        $marker->clear();
        $log->caughtUp(true, $result->commits, $milliseconds);
        if ($refreshPages) {
            $this->refreshPages($pending);
        }

        return true;
    }

    /**
     * The marker of this kind, or null. Read it before a full build, which deletes the marker,
     * and pass it to {@see self::refreshPages()} afterwards.
     *
     * @return array<string, string>|null
     */
    public function pending(): ?array
    {
        $pending = (new ReadModelStaleMarker($this->databasePath))->read();

        return ($pending['reason'] ?? null) === self::REASON ? $pending : null;
    }

    /**
     * Pages saved while the read model was behind lack the pending writes: clear them, and
     * refresh the threads' pages in high-traffic mode. Never throws.
     *
     * @param array<string, string>|null $pending what {@see self::pending()} returned
     */
    public function refreshPages(?array $pending): void
    {
        if ($pending === null) {
            return;
        }
        try {
            $roots = array_values(array_filter(explode(PATH_SEPARATOR, $pending['artifact_roots'] ?? '')));
            if ($roots !== []) {
                (new StaticArtifactInvalidator(...$roots))->invalidateSavedPages();
            }
            foreach (array_filter(explode(' ', $pending['threads'] ?? '')) as $threadId) {
                \ForumRewrite\Host\HighTrafficSafety::afterPost($this->repositoryRoot, $this->databasePath, $threadId);
            }
        } catch (\Throwable $error) {
            error_log('Read model: clearing pages after a catch-up failed: ' . $error->getMessage());
        }
    }
}
