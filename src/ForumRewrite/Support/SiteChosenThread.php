<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Canonical\ThreadLabelRecordParser;
use ForumRewrite\ReadModel\ThreadLabelFileIndex;
use ForumRewrite\Security\ApprovalPolicy;
use PDO;

/**
 * A thread an operator chooses from the web UI by tagging it (in the opening post or any reply,
 * which makes a thread label). When several threads carry the tag, the one an operator tagged
 * most recently wins; a tag from anyone else is ignored. Retracting the tagging post takes the
 * thread out. With no tagged thread, the caller's profile value is the fallback.
 * Used by {@see SupportThread} (#support-wall) and {@see ReportThread} (#agent-reports).
 */
final class SiteChosenThread
{
    /** @var array<string, ?string> per process, keyed by repository HEAD and database */
    private static array $memo = [];

    public static function resolve(string $repositoryRoot, ?string $databasePath, string $label, ?string $fallback): ?string
    {
        $key = $label . "\0" . (string) $fallback . "\0" . $repositoryRoot . "\0" . (string) $databasePath . "\0" . \ForumRewrite\ReadModel\ReadModelMetadata::repositoryHead($repositoryRoot);
        if (!array_key_exists($key, self::$memo)) {
            self::$memo[$key] = self::tagged($repositoryRoot, $databasePath, $label) ?? $fallback;
        }

        return self::$memo[$key];
    }

    /** For tests that change records or profiles between requests in one process. */
    public static function forget(): void
    {
        self::$memo = [];
    }

    private static function tagged(string $repositoryRoot, ?string $databasePath, string $label): ?string
    {
        if ($databasePath === null || !is_file($databasePath)) {
            return null;
        }
        try {
            $pdo = new PDO('sqlite:' . $databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            // Threads whose effective labels carry the tag, as the tag pages read them.
            $candidates = $pdo->prepare("SELECT threads.root_post_id FROM threads
                JOIN posts ON posts.post_id = threads.root_post_id
                WHERE posts.retracted_at IS NULL
                  AND EXISTS (SELECT 1 FROM json_each(threads.thread_labels_json) WHERE type = 'text' AND lower(value) = :label)");
            $candidates->execute(['label' => $label]);
            $threadIds = array_map('strval', $candidates->fetchAll(PDO::FETCH_COLUMN));
            if ($threadIds === []) {
                return null;
            }
            $retracted = $pdo->prepare('SELECT retracted_at IS NOT NULL FROM posts WHERE post_id = :post');
        } catch (\PDOException) {
            return null;
        }

        $parser = new ThreadLabelRecordParser();
        $best = null;
        $bestAt = '';
        foreach ($threadIds as $threadId) {
            // The read model's file index, or, while it is behind the repository, the files themselves.
            $paths = ThreadLabelFileIndex::paths($databasePath, $repositoryRoot, $threadId) ?? self::labelFilesFor($repositoryRoot, $threadId);
            foreach ($paths as $path) {
                $contents = @file_get_contents($repositoryRoot . '/' . $path);
                if ($contents === false) {
                    continue;
                }
                try {
                    $record = $parser->parse($contents);
                } catch (\Throwable) {
                    continue;
                }
                if ($record->operation !== 'add' || !in_array($label, array_map('strtolower', $record->labels), true)
                    || $record->authorIdentityId === null || !ApprovalPolicy::isActiveOperator($repositoryRoot, $record->authorIdentityId)) {
                    continue;
                }
                // A tag made by a post that was since retracted no longer counts.
                if ($record->sourcePostId !== null) {
                    $retracted->execute(['post' => $record->sourcePostId]);
                    if ((int) $retracted->fetchColumn() === 1) {
                        continue;
                    }
                }
                if ($best === null || strcmp($record->createdAt, $bestAt) > 0) {
                    $best = $threadId;
                    $bestAt = $record->createdAt;
                }
            }
        }

        return $best;
    }

    /** @return list<string> repository-relative label files naming the thread */
    private static function labelFilesFor(string $repositoryRoot, string $threadId): array
    {
        $paths = [];
        foreach (glob($repositoryRoot . '/records/thread-labels/*.txt') ?: [] as $file) {
            $contents = @file_get_contents($file);
            if ($contents !== false && preg_match('/^Thread-ID: ' . preg_quote($threadId, '/') . '$/m', $contents) === 1) {
                $paths[] = 'records/thread-labels/' . basename($file);
            }
        }

        return $paths;
    }
}
