<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\AcceptedRemoval;
use ForumRewrite\Canonical\AcceptedRetraction;
use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\LabelRemoval;
use ForumRewrite\Canonical\RemovalTarget;
use PDO;

/**
 * Brings a read-model file built at an older HEAD up to the current HEAD without building
 * again. One diff between the two HEADs says which files changed; each touched post, thread
 * or reaction set is refreshed once from the files on disk through the incremental updater,
 * which is what a fresh build reads too. Anything it can't map (an unknown file, a kind that
 * live writes rebuild for, rewritten history) returns a fallback with the reason, and the
 * caller builds again.
 *
 * Safe to repeat: `repository_head` moves last, posts already present are skipped and every
 * other refresh recomputes its rows, so a catch-up killed halfway is simply run again.
 */
final class ReadModelCatchUp
{
    /** @var (\Closure(string): void)|null */
    private ?\Closure $report;

    public function __construct(
        private readonly string $repositoryRoot,
        ?\Closure $report = null,
    ) {
        $this->report = $report;
    }

    public function catchUp(string $databasePath): ReadModelCatchUpResult
    {
        $from = self::headOf($databasePath);
        $to = ReadModelMetadata::repositoryHead($this->repositoryRoot);
        if ($from === null || preg_match('/^[0-9a-f]{40}$/D', $from) !== 1 || preg_match('/^[0-9a-f]{40}$/D', $to) !== 1) {
            return ReadModelCatchUpResult::fallback('the site data or the content repository has no Git HEAD to start from');
        }
        if ($from === $to) {
            return ReadModelCatchUpResult::caughtUp(0);
        }
        if (!$this->isAncestor($from, $to)) {
            return ReadModelCatchUpResult::fallback('the content history was rewritten since ' . substr($from, 0, 12));
        }

        $commits = $this->commitsBetween($from, $to);
        $this->say('Read model: catching up ' . count($commits) . ' commit' . (count($commits) === 1 ? '' : 's'));
        $plan = $this->plan($from, $to, $commits);
        if (is_string($plan)) {
            $this->say('Read model: catch-up falls back to building again: ' . $plan);
            return ReadModelCatchUpResult::fallback($plan);
        }

        try {
            $this->apply($plan, $databasePath, $to);
        } catch (\Throwable $error) {
            $reason = 'refreshing the changes failed: ' . $error->getMessage();
            $this->say('Read model: catch-up falls back to building again: ' . $reason);
            return ReadModelCatchUpResult::fallback($reason);
        }
        $this->say('Read model: caught up ' . count($commits) . ' commit' . (count($commits) === 1 ? '' : 's'));

        return ReadModelCatchUpResult::caughtUp(count($commits));
    }

    /** The HEAD a read-model file was built or caught up to. */
    public static function headOf(string $databasePath): ?string
    {
        if (!is_file($databasePath)) {
            return null;
        }
        try {
            $value = (new ReadModelConnection($databasePath))->open()
                ->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn();
        } catch (\Throwable) {
            return null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Sorts the changed files into refresh steps. A string is the reason to build again.
     *
     * @param list<string> $commits oldest first
     * @return array<string, mixed>|string
     */
    private function plan(string $from, string $to, array $commits): array|string
    {
        $changes = $this->changedFiles($from, $to);
        $plan = ['posts' => [], 'removals' => []];
        $consumed = [];

        // Removals first: they own the deleted post, its labels and the request files.
        foreach ($changes as $path => $status) {
            if ($status !== 'A' || !preg_match('#^records/(post-removals|post-retraction-acceptances)/([^/]+)\.txt$#', $path, $match)) {
                continue;
            }
            $id = $match[2];
            if (RemovalTarget::family($id) !== 'post') {
                return 'a removed like or label (' . $id . ') needs a full build';
            }
            try {
                $removal = AcceptedRemoval::read($this->repositoryRoot, $id);
            } catch (\Throwable $error) {
                return 'the removal of ' . $id . ' could not be read: ' . $error->getMessage();
            }
            if ($removal === null) {
                return 'the removal of ' . $id . ' has no accepted record';
            }
            $receipt = AcceptedRetraction::read($this->repositoryRoot, $id) !== null ? AcceptedRetraction::path($id) : LabelRemoval::path($id);
            $labels = array_keys($removal['labels'] ?? []);
            $plan['removals'][$id] = [$removal, $receipt, $labels];
            foreach ([LabelRemoval::path($id), AcceptedRetraction::path($id), AcceptedRetraction::requestPath($id), AcceptedRetraction::requestPath($id) . '.asc', ...$labels, ...array_map(static fn (string $p): string => $p . '.asc', $labels)] as $owned) {
                $consumed[$owned] = true;
            }
            foreach ($changes as $other => $otherStatus) {
                if ($otherStatus === 'D' && preg_match('#^records/posts/(.+/)?' . preg_quote($id, '#') . '\.txt(\.asc)?$#', $other) === 1) {
                    $consumed[$other] = true;
                }
            }
        }

        $order = array_flip($this->firstAdded($from, $to, $commits));
        foreach ($changes as $path => $status) {
            if (isset($consumed[$path])) {
                continue;
            }
            if (str_ends_with($path, '.asc')) {
                // A signature travels with its record; on its own it changes what a build verifies.
                if (isset($changes[substr($path, 0, -4)])) {
                    continue;
                }
                return 'a signature changed on its own: ' . $path;
            }
            if (str_starts_with($path, 'records/posts/') && str_ends_with($path, '.txt')) {
                if ($status !== 'A') {
                    return 'an existing post file changed: ' . $path;
                }
                $plan['posts'][$path] = $order[$path] ?? PHP_INT_MAX;
                continue;
            }
            $reason = $this->planOther($plan, $path, $status, $from);
            if ($reason !== null) {
                return $reason;
            }
        }
        asort($plan['posts']);
        $plan['posts'] = array_keys($plan['posts']);

        return $plan;
    }

    /**
     * Kinds beyond posts and removals. Returns the reason to build again, or null when the
     * file was added to the plan.
     *
     * @param array<string, mixed> $plan
     */
    private function planOther(array &$plan, string $path, string $status, string $from): ?string
    {
        return 'no catch-up for ' . $path;
    }

    /** @param array<string, mixed> $plan */
    private function apply(array $plan, string $databasePath, string $to): void
    {
        $updater = new IncrementalReadModelUpdater($databasePath, $this->repositoryRoot);
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $pdo = (new ReadModelConnection($databasePath))->open();
        $present = $pdo->prepare('SELECT 1 FROM posts WHERE post_id = :id');
        $build = $pdo->query("SELECT key, value FROM metadata WHERE key IN ('rebuilt_at', 'rebuild_reason')")->fetchAll(PDO::FETCH_KEY_PAIR);

        foreach ($plan['posts'] as $path) {
            try {
                $record = $repository->loadPost($path);
            } catch (CanonicalRecordParseException $error) {
                throw new \RuntimeException('the new post ' . $path . ' could not be read: ' . $error->getMessage(), 0, $error);
            }
            $present->execute(['id' => $record->postId]);
            $exists = $present->fetchColumn() !== false;
            $present->closeCursor();
            if ($exists) {
                continue; // an earlier, interrupted catch-up already added it
            }
            $updater->applyPostWrite($record, $this->lastCommitFor($path) ?? $to);
        }
        if ($plan['removals'] !== []) {
            $updater->applyPostRemovals(array_values($plan['removals']), $to);
        }

        $pdo->beginTransaction();
        try {
            $updater->writeMetadata($pdo, $to);
            // Keep the build's own time and reason: the Deploy page reports the build.
            $keep = $pdo->prepare('INSERT OR REPLACE INTO metadata (key, value) VALUES (:key, :value)');
            foreach ($build as $key => $value) {
                $keep->execute(['key' => $key, 'value' => $value]);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @var array<string, string>|null newest commit per path in the range */
    private ?array $lastCommits = null;

    /** The last commit that touched a file, as a fresh build records it. */
    private function lastCommitFor(string $path): ?string
    {
        return $this->lastCommits[$path] ?? null;
    }

    /**
     * Changed files between the two HEADs, as path => A, M or D (renames split into D and A).
     *
     * @return array<string, string>
     */
    private function changedFiles(string $from, string $to): array
    {
        $output = $this->git(['diff', '--name-status', '--no-renames', '-z', $from, $to]);
        $parts = explode("\0", rtrim($output, "\0"));
        $changes = [];
        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            $status = $parts[$i][0] ?? '';
            $changes[$parts[$i + 1]] = $status === 'A' || $status === 'D' ? $status : 'M';
        }
        ksort($changes);

        return $changes;
    }

    /**
     * Files in the order their commits added them, oldest first; also remembers the newest
     * commit per path.
     *
     * @param list<string> $commits
     * @return list<string>
     */
    private function firstAdded(string $from, string $to, array $commits): array
    {
        $output = $this->git(['log', '--reverse', '--format=%x01%H', '--name-only', '-z', '--no-renames', $from . '..' . $to]);
        $order = [];
        $this->lastCommits = [];
        foreach (explode("\x01", $output) as $block) {
            $fields = array_values(array_filter(explode("\0", trim($block, "\n\0")), static fn (string $f): bool => $f !== ''));
            if ($fields === []) {
                continue;
            }
            $head = explode("\n", $fields[0], 2);
            $sha = trim($head[0]);
            $files = array_merge(isset($head[1]) ? [trim($head[1])] : [], array_slice($fields, 1));
            foreach ($files as $file) {
                $file = trim($file);
                if ($file === '') {
                    continue;
                }
                $order[$file] ??= count($order);
                $this->lastCommits[$file] = $sha;
            }
        }

        return array_keys($order);
    }

    /** @return list<string> oldest first */
    private function commitsBetween(string $from, string $to): array
    {
        return array_values(array_filter(explode("\n", trim($this->git(['rev-list', '--reverse', $from . '..' . $to])))));
    }

    private function isAncestor(string $from, string $to): bool
    {
        return $this->run(['merge-base', '--is-ancestor', $from, $to])['code'] === 0;
    }

    /** @param list<string> $args */
    private function git(array $args): string
    {
        $result = $this->run($args);
        if ($result['code'] !== 0) {
            throw new \RuntimeException('git ' . $args[0] . ' failed: ' . trim($result['output']));
        }

        return $result['output'];
    }

    /**
     * @param list<string> $args
     * @return array{code: int, output: string}
     */
    private function run(array $args): array
    {
        $process = proc_open(['git', '-C', $this->repositoryRoot, ...$args], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return ['code' => 127, 'output' => 'could not start git'];
        }
        $output = (string) stream_get_contents($pipes[1]);
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return ['code' => $code, 'output' => $code === 0 ? $output : $error];
    }

    private function say(string $message): void
    {
        if ($this->report !== null) {
            ($this->report)($message);
        }
    }
}
