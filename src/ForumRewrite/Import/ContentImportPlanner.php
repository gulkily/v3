<?php

declare(strict_types=1);

namespace ForumRewrite\Import;

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\LegacyPostTimestamp;
use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\PostRecordParser;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ForumRewrite\Canonical\{RecordLimits, RecordSizeException, RecordReadException};
use ForumRewrite\Support\OperationLimitException;

/** Builds a byte-preserving, additive public-content merge without mutating either repository. */
final class ContentImportPlanner
{
    private int $dependencyVisits = 0;

    /**
     * $withApprovals also imports approval and invitation posts and their acceptance
     * receipts. They stay inert until a key that wrote them is approved here, so
     * local seeds remain the only authority. Seeds and other authority stay excluded.
     */
    /** $progress, when given, receives `Progress: plan <done>/<total>` lines while source files are read. */
    public function __construct(private readonly bool $withApprovals = false, private readonly ?\Closure $progress = null) {}

    /** @internal Test hook: diagnostic work counter; enables deterministic complexity regression checks. */
    public function dependencyVisits(): int { return $this->dependencyVisits; }

    public static function files(string $root): array
    {
        $paths = [];
        if (!is_dir($root . '/records')) {
            throw new RuntimeException('Repository is missing records/.');
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/records', FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $path = substr($file->getPathname(), strlen($root) + 1);
                if (!mb_check_encoding($path, 'UTF-8')) throw new RuntimeException('Unsupported filename encoding in records/.');
                $paths[] = $path;
            }
        }
        sort($paths);
        return $paths;
    }

    public function plan(string $source, string $destination): array
    {
        // Progress counts two passes over the local records plus one over the source's.
        $localFiles = self::files($destination);
        $sourceFiles = self::files($source);
        $work = 2 * count($localFiles) + count($sourceFiles);
        $worked = 0;
        $tick = function () use (&$worked, $work): void {
            if (++$worked % 250 === 0) {
                $this->progress?->__invoke('Progress: plan ' . $worked . '/' . $work);
            }
        };
        $this->progress?->__invoke('Progress: plan 0/' . $work);
        // Local limit violations must fail before tolerant identity/removal discovery.
        foreach ($localFiles as $localPath) {
            $tick();
            if (ArchiveRecordCatalog::isRecordPath($localPath) || ArchiveRecordCatalog::isSignaturePath($localPath)) {
                RecordLimits::assertFile($destination . '/' . $localPath);
            }
        }
        $removals = \ForumRewrite\Canonical\AcceptedRemoval::all($destination);
        $reactionRemovals = \ForumRewrite\Canonical\AcceptedRemoval::reactions($destination);
        $target = [];
        foreach ($localFiles as $path) {
            $tick();
            $key = ArchiveRecordCatalog::identityKey($destination, $path);
            if ($key !== null) {
                $target[$key][] = $path;
            }
        }
        foreach ($removals as $id => $removal) if ($removal['operation'] === 'delete') $target['post:' . $id] = [];
        $entries = [];
        $byKey = [];
        foreach ($sourceFiles as $path) {
            $tick();
            $entry = $this->describe($source, $path, $destination);
            $entry['hash'] = hash_file('sha256', $source . '/' . $path);
            $postPath = preg_replace('/\.(?:asc|sig)$/D', '', $path);
            if (str_starts_with($postPath, 'records/posts/') && ($removals[basename($postPath, '.txt')]['operation'] ?? null) === 'delete') {
                $entry = [...$entry, 'state' => 'duplicate', 'reason' => 'Source removed locally; structural placeholder retained', 'dependencies' => []];
            }
            // A reaction retracted here stays retracted: an import never brings it back.
            if ((str_starts_with($postPath, 'records/post-reactions/') || str_starts_with($postPath, 'records/thread-labels/'))
                && isset($reactionRemovals[basename($postPath, '.txt')])) {
                $entry = [...$entry, 'state' => 'duplicate', 'reason' => 'Reaction retracted locally', 'dependencies' => []];
            }
            // Directory membership alone also matches detached signatures. Only
            // apply record policy to records; companions follow their parent in
            // dependency propagation below. Keep validation context identical to describe().
            if (str_starts_with($path, 'records/thread-labels/') && ArchiveRecordCatalog::isRecordPath($path)
                && $entry['state'] === 'import') {
                $label = (new CanonicalRecordRepository($source, requireLegacyTimestampMetadata: true,
                    signatureKeyFallbackRoot: $destination))->loadThreadLabel($path);
                if ($label->sourcePostId !== null && ($removals[$label->sourcePostId]['operation'] ?? null) === 'delete') {
                    $entry = [...$entry, 'state' => 'excluded', 'reason' => 'Label source was removed locally'];
                }
                foreach ($removals as $removed) {
                    if (isset($removed['labels'][$path]) && $removed['operation'] === 'delete') {
                        $entry = [...$entry, 'state' => 'excluded', 'reason' => 'Generated label withdrawn by local removal evidence'];
                    }
                }
            }

            if ($entry['state'] === 'import') {
                $key = $entry['key'];
                $existing = $target[$key] ?? [];
                if (file_exists($destination . '/' . $path)) {
                    $existing[] = $path;
                }
                if ($existing !== []) {
                    $entry['state'] = 'duplicate';
                    foreach (array_unique($existing) as $other) {
                        if (is_link($destination . '/' . $other) || !is_file($destination . '/' . $other)
                            || hash_file('sha256', $destination . '/' . $other) !== $entry['hash']) {
                            $entry['state'] = 'conflict';
                            $entry['reason'] = 'Existing path or canonical identity has different bytes';
                            break;
                        }
                    }
                }
                if (str_starts_with($key, 'post-timestamp:')) {
                    $metadata = LegacyPostTimestamp::read($source . '/' . $path);
                    foreach ($target['post:' . $metadata['post_id']] ?? [] as $postPath) {
                        $local = (new CanonicalRecordRepository($destination))->loadPost($postPath);
                        if ($local->createdAt !== $metadata['created_at']) {
                            $entry['state'] = 'conflict';
                            $entry['reason'] = 'Existing post has a different creation timestamp';
                        }
                    }
                }
                if (isset($byKey[$key])) {
                    $previous = $byKey[$key];
                    if ($entries[$previous]['hash'] === $entry['hash']) {
                        $entry['state'] = 'duplicate';
                    } else {
                        $entry['state'] = $entries[$previous]['state'] = 'conflict';
                        $entry['reason'] = $entries[$previous]['reason'] = 'Divergent source records share an identity';
                    }
                } else {
                    $byKey[$key] = $path;
                }
            }
            $entries[$path] = $entry;
        }
        // Rejected/excluded files still exist: retain their claimed identities so
        // dependents can explain the actual rejection instead of calling them absent.
        foreach ($entries as $path => $entry) {
            if ($entry['key'] !== null) { $byKey[$entry['key']] ??= $path; }
        }
        // Each rejected entry wakes only its dependents, rather than rescanning
        // the entire archive for every link in an adversarially ordered chain.
        $reverse = [];
        foreach ($entries as $path => $entry) {
            foreach ($entry['dependencies'] as $dependency) {
                if (isset($byKey[$dependency])) $reverse[$byKey[$dependency]][$path] = true;
            }
            if (isset($entry['record'])) {
                $reverse[$entry['record']][$path] = true;
                $reverse[$path][$entry['record']] = true;
            }
        }
        $queue = new \SplQueue();
        $queued = [];
        foreach ($entries as $path => $_) { $queue->enqueue($path); $queued[$path] = true; }
        $this->dependencyVisits = 0;
        while (!$queue->isEmpty()) {
                $path = $queue->dequeue(); unset($queued[$path]);
                if (!isset($entries[$path])) continue;
                $entry = $entries[$path];
                $this->dependencyVisits++;
                if (!in_array($entry['state'], ['import', 'duplicate'], true)) {
                    continue;
                }
                $reason = null;
                $blockedBy = null;
                $state = 'invalid';
                foreach ($entry['dependencies'] as $dependency) {
                    $this->dependencyVisits++;
                    $sourcePath = $byKey[$dependency] ?? null;
                    if ($sourcePath !== null) {
                        if (!in_array($entries[$sourcePath]['state'], ['import', 'duplicate'], true)) {
                            $blockedBy = $sourcePath;
                            $excluded = $entries[$sourcePath]['state'] === 'excluded';
                            $reason = ($excluded ? 'Excluded dependency: ' : 'Rejected dependency: ') . $dependency . ' (' . $sourcePath . ')';
                            if ($excluded && str_starts_with($entry['key'], 'post-timestamp:')) {
                                $state = 'excluded';
                                $reason = 'Timestamp for excluded post';
                            }
                            break;
                        }
                    } elseif (!isset($target[$dependency])) {
                        $reason = 'Missing dependency: ' . $dependency;
                        break;
                    }
                }
                if (isset($entry['record'])) {
                    $parent = $entries[$entry['record']] ?? null;
                    if ($parent === null || !in_array($parent['state'], ['import', 'duplicate'], true)) {
                        $reason = $parent === null ? 'Signature record is absent' : 'Signature record is rejected';
                        $blockedBy = $parent === null ? null : $entry['record'];
                        if (($parent['state'] ?? '') === 'excluded') {
                            $state = 'excluded';
                            $reason = 'Signature for excluded record';
                        }
                    } elseif ($parent['state'] === 'duplicate' && $entry['state'] === 'import'
                        && !is_file($destination . '/' . $entry['record'])) {
                        $reason = 'Duplicate record uses a different path; signature requires manual association';
                        $blockedBy = null;
                    }
                } else {
                    foreach (['.asc', '.sig'] as $suffix) {
                        if (isset($entries[$path . $suffix]) && !in_array($entries[$path . $suffix]['state'], ['import', 'duplicate'], true)) {
                            $reason = 'Detached signature is rejected';
                            $blockedBy = $path . $suffix;
                            break;
                        }
                    }
                }
                if ($reason !== null) {
                    $entries[$path]['state'] = $state;
                    $entries[$path]['reason'] = $reason;
                    if ($blockedBy !== null) {
                        $entries[$path]['blocked_by'] = $blockedBy;
                        $entries[$path]['root_cause'] = $entries[$blockedBy]['root_cause'] ?? $blockedBy;
                    }
                    foreach ($reverse[$path] ?? [] as $dependent => $_) {
                        if (!isset($queued[$dependent])) { $queue->enqueue($dependent); $queued[$dependent] = true; }
                    }
                }
        }
        return $entries;
    }

    private static function reason(\Throwable $error): string
    {
        $message = $error->getMessage();
        // A malformed header can be as large as the record; do not retain one
        // full input-sized exception per rejected entry in the report/journal.
        return strlen($message) > 1024 ? mb_strcut($message, 0, 1024, 'UTF-8') . ' [truncated]' : $message;
    }

    private function describe(string $root, string $path, ?string $keyFallbackRoot = null): array
    {
        $entry = ['state' => 'import', 'reason' => '', 'key' => ArchiveRecordCatalog::pathIdentityKey($path), 'dependencies' => []];
        if (ArchiveRecordCatalog::isRecordPath($path) || ArchiveRecordCatalog::isSignaturePath($path)) {
            try { RecordLimits::assertFile($root . '/' . $path); }
            catch (RecordSizeException $error) { return [...$entry, 'state' => 'invalid', 'reason' => self::reason($error)]; }
        }
        if (preg_match('#^records/(post-retractions|post-retraction-acceptances)/post-retraction-([A-Za-z0-9][A-Za-z0-9._-]*)\.txt(?:\.asc)?$#D', $path, $match)) {
            $id = $match[2];
            try {
                $incoming = \ForumRewrite\Canonical\AcceptedRetraction::read($root, $id);
                $local = $keyFallbackRoot === null ? null : \ForumRewrite\Canonical\AcceptedRetraction::read($keyFallbackRoot, $id);
                if ($incoming === null || $local === null || $incoming !== $local) throw new RuntimeException('Retraction requires matching local acceptance evidence; imported records grant no authority.');
                return [...$entry, 'state' => 'duplicate', 'reason' => 'Already accepted local retraction'];
            } catch (OperationLimitException|RecordReadException $error) { throw $error; } catch (RuntimeException|\JsonException $error) { return [...$entry, 'state' => 'invalid', 'reason' => self::reason($error)]; }
        }
        if (str_starts_with($path, 'records/post-removals/')) {
            try {
                $id = basename($path, '.txt');
                $accepted = $keyFallbackRoot === null ? null : \ForumRewrite\Canonical\LabelRemoval::read($keyFallbackRoot, $id);
                if ($accepted === null || RecordLimits::read($root . '/' . $path) !== RecordLimits::read($keyFallbackRoot . '/' . $path)) {
                    throw new RuntimeException('Removal evidence requires matching existing local acceptance; imported receipts grant no authority.');
                }
                return [...$entry, 'state' => 'duplicate', 'reason' => 'Already accepted local removal evidence'];
            } catch (OperationLimitException|RecordReadException $error) { throw $error; } catch (RuntimeException|\JsonException $error) { return [...$entry, 'state' => 'invalid', 'reason' => self::reason($error)]; }
        }
        if (ArchiveRecordCatalog::isSignaturePath($path) && !ArchiveRecordCatalog::isRecordPath($path)) {
            $record = substr($path, 0, -4);
            if (!is_file($root . '/' . $record)) {
                return [...$entry, 'state' => 'invalid', 'reason' => 'Signature record is absent: ' . $record, 'record' => $record];
            }
            $parent = $this->describe($root, $record, $keyFallbackRoot);
            if ($parent['state'] !== 'import') {
                $parent['blocked_by'] = $record;
                $parent['root_cause'] = $record;
            }
            return [...$parent, 'key' => $parent['key'] === null ? null : 'signature:' . $parent['key'] . ':' . substr($path, -4), 'record' => $record];
        }
        if ($this->withApprovals && preg_match('#^records/approval-acceptances/([A-Za-z0-9][A-Za-z0-9._-]*)\.(?:txt|json)$#D', $path, $match) === 1) {
            try {
                // Validates the receipt against the exact grant bytes it names.
                if (\ForumRewrite\Security\ApprovalAcceptance::read($root, \ForumRewrite\Security\ApprovalAcceptance::grantPath($root, $match[1])) === null) {
                    throw new RuntimeException('Approval receipt is unreadable.');
                }
                return [...$entry, 'key' => ArchiveRecordCatalog::identityKey($root, $path) ?? ArchiveRecordCatalog::pathIdentityKey($path),
                    'dependencies' => ['post:' . $match[1]]];
            } catch (OperationLimitException|RecordReadException $error) { throw $error; } catch (RuntimeException|\JsonException $error) {
                return [...$entry, 'state' => 'invalid', 'reason' => self::reason($error)];
            }
        }
        if (preg_match('#^records/(instance|approval-seeds|approval-acceptances|key-retirements|key-retirement-acceptances|private-access-confirmations|private-access-confirmation-acceptances|feature-flag-changes|operator-grants|attribution-cutoffs|private-messages|invitations)/#', $path)) {
            return [...$entry, 'state' => 'excluded', 'reason' => 'Instance authority, settings, or private data'];
        }
        if (!ArchiveRecordCatalog::isRecordPath($path)) {
            return [...$entry, 'state' => 'unsupported', 'reason' => 'Unsupported record family or path'];
        }
        if (is_file($root . '/' . $path) && filesize($root . '/' . $path) > 16 * 1024 * 1024) {
            return [...$entry, 'state' => 'invalid', 'reason' => 'Record exceeds 16 MiB parser limit'];
        }
        try {
            $repository = new CanonicalRecordRepository($root, requireLegacyTimestampMetadata: true, signatureKeyFallbackRoot: $keyFallbackRoot);
            if (str_starts_with($path, 'records/posts/')) {
                $contents = (string) RecordLimits::read($root . '/' . $path);
                $post = $repository->loadPost($path); // Includes path and timestamp metadata validation.
                try {
                    (new PostRecordParser())->parse($contents);
                } catch (CanonicalRecordParseException $error) {
                    if ($error->getMessage() !== 'Missing required post header: Created-At') { throw $error; }
                    $entry['dependencies'][] = 'post-timestamp:' . $post->postId;
                }
                if (!$this->withApprovals && ((in_array('identity', $post->boardTags, true) && in_array('approval', $post->boardTags, true))
                    || in_array('invitation', $post->boardTags, true))) {
                    return [...$entry, 'state' => 'excluded', 'reason' => 'Approval or invitation authority post'];
                }
                foreach ([$post->threadId, $post->parentId] as $id) {
                    if ($id !== null) {
                        $entry['dependencies'][] = 'post:' . $id;
                    }
                }
                $author = $post->authorIdentityId;
            } elseif (str_starts_with($path, 'records/post-timestamps/')) {
                $metadata = LegacyPostTimestamp::read($root . '/' . $path);
                $entry['dependencies'][] = 'post:' . $metadata['post_id'];
            } elseif (str_starts_with($path, 'records/identity/')) {
                $record = $repository->loadIdentity($path);
                $entry['dependencies'] = ['post:' . $record->bootstrapByPost, 'post:' . $record->bootstrapByThread];
            } elseif (str_starts_with($path, 'records/public-keys/')) {
                $repository->loadPublicKey($path);
            } elseif (str_starts_with($path, 'records/post-authors/')) {
                $record = $repository->loadPostAuthor($path);
                $entry['dependencies'][] = 'post:' . $record->targetPostId;
                $entry['dependencies'][] = 'post:' . $record->sourcePostId;
                $entry['dependencies'][] = 'identity:' . $record->assignedIdentityId;
                $author = $record->authorIdentityId;
            } else {
                $record = match (explode('/', $path)[1]) {
                    'thread-subjects' => $repository->loadThreadSubject($path),
                    'thread-labels' => $repository->loadThreadLabel($path),
                    'post-reactions' => $repository->loadPostReaction($path),
                    'post-retractions' => $repository->loadPostRetraction($path),
                };
                $entry['dependencies'][] = 'post:' . ($record->threadId ?? $record->postId);
                $author = $record->authorIdentityId;
                if ($record instanceof \ForumRewrite\Canonical\PostRetractionRecord) {
                    if ($author === \ForumRewrite\Canonical\PostRetractionRecord::GUEST_AUTHOR) $author = null;
                    $contents = (string) RecordLimits::read($root . '/' . $path);
                    if (\ForumRewrite\Security\ReactionSignature::status($root, $path, $contents,
                        $record->signerIdentityId(), $keyFallbackRoot) !== 'verified') {
                        throw new RuntimeException('Imported retractions require a verified actor signature.');
                    }
                    if ($record->classification === 'operator') $entry['dependencies'][] = 'identity:' . $record->signerIdentityId();
                }
            }
            if (isset($author)) {
                $entry['dependencies'][] = 'identity:' . $author;
            }
            $entry['key'] = preg_match('#^records/(thread-labels|post-reactions|post-retractions)/#', $path)
                ? ArchiveRecordCatalog::pathIdentityKey($path) : ArchiveRecordCatalog::identityKey($root, $path);
            if ($entry['key'] === null) {
                throw new RuntimeException('Unrecognized canonical identity');
            }
        } catch (OperationLimitException|RecordReadException $error) { throw $error; } catch (RuntimeException|\JsonException $error) {
            $entry['state'] = 'invalid';
            $entry['reason'] = self::reason($error);
        }
        return $entry;
    }
}
