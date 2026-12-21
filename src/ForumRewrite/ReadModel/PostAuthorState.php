<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\CanonicalPathResolver;
use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\PostAuthorRecord;
use ForumRewrite\Canonical\PostRecordParser;
use PDO;

/**
 * Which account a guest or unsigned post belongs to after operators' `author:` replies
 * (records/post-authors/). The newest record whose reply still stands wins; a retracted or
 * changed reply stops counting, the same rule ThreadSubjectState applies to `title:`.
 * Shared by the full rebuild, the incremental updater and the write-time check.
 */
final class PostAuthorState
{
    /** @return array<string, list<PostAuthorRecord>> records by target post ID, oldest first */
    public static function loadAll(string $repositoryRoot): array
    {
        $repository = new CanonicalRecordRepository($repositoryRoot);
        $byTarget = [];
        foreach (glob($repositoryRoot . '/records/post-authors/*.txt') ?: [] as $path) {
            try {
                $record = $repository->loadPostAuthor('records/post-authors/' . basename($path));
            } catch (CanonicalRecordParseException) {
                continue;
            }
            $byTarget[$record->targetPostId][] = $record;
        }
        foreach ($byTarget as $target => $records) {
            $byTarget[$target] = self::sort($records);
        }

        return $byTarget;
    }

    /** @param list<PostAuthorRecord> $records @return list<PostAuthorRecord> */
    public static function sort(array $records): array
    {
        usort($records, static fn (PostAuthorRecord $a, PostAuthorRecord $b): int
            => [$a->createdAt, $a->recordId] <=> [$b->createdAt, $b->recordId]);

        return $records;
    }

    /**
     * The newest record that still counts for a post, or null when none does.
     *
     * @param list<PostAuthorRecord> $sortedRecords
     */
    public static function resolve(string $repositoryRoot, PDO $pdo, array $sortedRecords): ?PostAuthorRecord
    {
        foreach (array_reverse($sortedRecords) as $record) {
            if (self::sourceActive($repositoryRoot, $pdo, $record) && self::eligibleTarget($repositoryRoot, $pdo, $record->targetPostId)) {
                return $record;
            }
        }

        return null;
    }

    /** The `author:` reply still stands: present, not retracted, unchanged, written by the record's author, a reply to the target. */
    public static function sourceActive(string $repositoryRoot, PDO $pdo, PostAuthorRecord $record): bool
    {
        $stmt = $pdo->prepare('SELECT parent_id, retracted_at FROM posts WHERE post_id = :post_id');
        $stmt->execute(['post_id' => $record->sourcePostId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!is_array($row) || $row['retracted_at'] !== null || (string) $row['parent_id'] !== $record->targetPostId) {
            return false;
        }
        $path = self::existingPostPath($repositoryRoot, $record->sourcePostId);
        if ($path === null) {
            return false;
        }
        $bytes = (string) file_get_contents($repositoryRoot . '/' . $path);
        if (!hash_equals($record->sourcePostSha256, hash('sha256', $bytes)) || !is_file($repositoryRoot . '/' . $path . '.asc')) {
            return false;
        }
        try {
            $post = (new PostRecordParser())->parse($bytes);
        } catch (CanonicalRecordParseException) {
            return false;
        }

        return $post->authorIdentityId === $record->authorIdentityId;
    }

    /**
     * A post can be moved only when nobody signed it: no detached signature beside it, not
     * retracted, and not an account's bootstrap post.
     */
    public static function eligibleTarget(string $repositoryRoot, PDO $pdo, string $postId): bool
    {
        $stmt = $pdo->prepare('SELECT retracted_at FROM posts WHERE post_id = :post_id');
        $stmt->execute(['post_id' => $postId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!is_array($row) || $row['retracted_at'] !== null) {
            return false;
        }
        $path = self::existingPostPath($repositoryRoot, $postId);
        if ($path === null || is_file($repositoryRoot . '/' . $path . '.asc')) {
            return false;
        }
        $bootstrap = $pdo->prepare('SELECT 1 FROM profiles WHERE bootstrap_post_id = :post_id LIMIT 1');
        $bootstrap->execute(['post_id' => $postId]);
        $isBootstrap = $bootstrap->fetchColumn() !== false;
        $bootstrap->closeCursor();

        return !$isBootstrap;
    }

    private static function existingPostPath(string $repositoryRoot, string $postId): ?string
    {
        foreach (CanonicalPathResolver::postCandidates($postId) as $relative) {
            if (is_file($repositoryRoot . '/' . $relative)) {
                return $relative;
            }
        }

        return null;
    }
}
