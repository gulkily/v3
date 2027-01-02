<?php

declare(strict_types=1);

namespace ForumRewrite\Offline;

use ForumRewrite\ReadModel\ThreadRowSupport;
use PDO;
use RuntimeException;

/**
 * Produces the deliberately small, public-only SQLite database used by the
 * offline reader. It never copies the application's full read model.
 */
final class PublicOfflineSnapshotBuilder
{
    public const SNAPSHOT_VERSION = '6';
    private ?array $sourcePostColumns = null;
    private array $excluded = [];
    public function __construct(private readonly ?string $projectRoot = null) {}

    /** Every public thread (offline_public_navigation): all that a reader browses is on the device. */
    public const EVERY_THREAD = PHP_INT_MAX;
    /** An optional cap for a site whose archive grows too large: pinned threads plus this many of the newest. */
    public const DEFAULT_THREAD_LIMIT = 200;
    public const DEFAULT_MAX_BYTES = 100 * 1024 * 1024;

    /**
     * @return array{generated_at:string,thread_count:int,post_count:int,public_key_count:int,size_bytes:int,image_packs:string}
     */
    public function build(
        string $sourcePath,
        string $targetPath,
        int $threadLimit = self::EVERY_THREAD,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
    ): array {
        if (!is_file($sourcePath)) throw new RuntimeException('Offline snapshot source database does not exist.');
        $source = new PDO('sqlite:file:' . $sourcePath . '?mode=ro');
        $columns = array_column($source->query('PRAGMA table_info(posts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        $this->excluded = in_array('retracted_at', $columns, true)
            ? array_fill_keys($source->query('SELECT post_id FROM posts WHERE retracted_at IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN), true) : [];
        $source = null;
        return $this->buildWhileLocked($sourcePath, $targetPath, $threadLimit, $maxBytes);
    }

    private function buildWhileLocked(string $sourcePath, string $targetPath, int $threadLimit, int $maxBytes): array
    {
        if (!is_file($sourcePath)) {
            throw new RuntimeException('Offline snapshot source database does not exist.');
        }
        if ($threadLimit < 1 || $maxBytes < 4096) {
            throw new RuntimeException('Offline snapshot limits must be positive and support at least one SQLite page.');
        }

        $targetDirectory = dirname($targetPath);
        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0777, true) && !is_dir($targetDirectory)) {
            throw new RuntimeException('Unable to create offline snapshot directory.');
        }

        $temporaryPath = $targetPath . '.tmp-' . bin2hex(random_bytes(8));
        $this->sourcePostColumns = null;
        $source = new PDO('sqlite:' . $sourcePath);
        $source->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try { $metaRepository=\ForumRewrite\ReadModel\ReadModelMetadata::readMetadata($source)['repository_root'] ?? null; }
        catch (\Throwable) { $metaRepository=null; } // Legacy standalone sources have no metadata.
        \ForumRewrite\Scoring\FastmodMetaRead::forApplication($source,$this->projectRoot ?? dirname(__DIR__,3),$metaRepository);
        $snapshot = new PDO('sqlite:' . $temporaryPath);
        $snapshot->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        try {
            $this->createSchema($snapshot, $maxBytes);
            $exclude = $snapshot->prepare('INSERT INTO excluded_posts (post_id) VALUES (?)');
            foreach (array_keys($this->excluded) as $id) $exclude->execute([$id]);
            $generatedAt = gmdate('Y-m-d\TH:i:s\Z');
            $snapshotThreads = $this->selectedThreadRows($source, $threadLimit);
            $this->writeMetadata($snapshot, [
                'snapshot_version' => self::SNAPSHOT_VERSION,
                'generated_at' => $generatedAt,
                'thread_limit' => $threadLimit === self::EVERY_THREAD ? 'all' : (string) $threadLimit,
                'max_bytes' => (string) $maxBytes,
            ]);

            $threadCount = 0;
            $postCount = 0;
            $selectedAuthorIdentityIds = [];
            foreach ($snapshotThreads as $thread) {

                $posts = $this->visiblePostsForThread($source, (string) $thread['root_post_id']);
                if ($posts === [] || ((string) $posts[0]['post_id'] !== (string) $thread['root_post_id'] && !isset($this->excluded[$thread['root_post_id']]))) {
                    continue;
                }

                if (isset($this->excluded[$thread['root_post_id']])) {
                    $thread['subject'] = null; $thread['body_preview'] = '';
                    $thread['author_label'] = ''; $thread['author_profile_slug'] = null;
                    $thread['thread_labels_json'] = '[]'; $thread['score_total'] = 0;
                }
                $thread['last_activity_at'] = $posts[array_key_last($posts)]['created_at'];
                try {
                    $snapshot->beginTransaction();
                    $this->insertThread($snapshot, $thread, $posts);
                    foreach ($posts as $post) {
                        $this->insertPost($snapshot, $post);
                        if (($post['author_identity_id'] ?? null) !== null) {
                            $selectedAuthorIdentityIds[(string) $post['author_identity_id']] = true;
                        }
                    }
                    $snapshot->commit();
                } catch (\Throwable $throwable) {
                    if ($snapshot->inTransaction()) {
                        $snapshot->rollBack();
                    }
                    if ($this->isSizeLimitFailure($throwable)) {
                        if ($this->isPinned($thread)) {
                            throw new RuntimeException('Pinned public threads exceed the offline snapshot size limit.', 0, $throwable);
                        }
                        break;
                    }

                    throw $throwable;
                }

                $threadCount++;
                $postCount += count($posts);
            }

            $this->insertUnavailableExpansions($snapshot, $source);
            $this->writeMetadata($snapshot, ['recent_rows' => $this->insertRecentRows($snapshot, $source, $metaRepository)]);
            $publicKeyCount = $this->insertPublicKeys($snapshot, $source, array_keys($selectedAuthorIdentityIds));

            $this->writeMetadata($snapshot, [
                'thread_count' => (string) $threadCount,
                'post_count' => (string) $postCount,
                'public_key_count' => (string) $publicKeyCount,
            ]);
            $snapshot = null;

            $size = filesize($temporaryPath);
            if ($size === false || $size > $maxBytes) {
                throw new RuntimeException('Offline snapshot exceeded its configured size limit.');
            }
            if (!rename($temporaryPath, $targetPath)) throw new RuntimeException('Unable to publish offline snapshot.');
            $this->writeManifest($targetPath, $generatedAt, $size);

            return [
                'generated_at' => $generatedAt,
                'thread_count' => $threadCount,
                'post_count' => $postCount,
                'public_key_count' => $publicKeyCount,
                'size_bytes' => $size,
                'image_packs' => OfflineImagePackSync::afterArchive($targetPath, $metaRepository, $this->projectRoot ?? dirname(__DIR__, 3)),
            ];
        } finally {
            $snapshot = null;
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    /**
     * Builds the small, newest-first import applied by a browser before its
     * next complete base replacement.
     *
     * @return array{generated_at:string,thread_count:int,post_count:int,public_key_count:int,size_bytes:int}
     */
    public function buildUpdate(string $sourcePath, string $targetPath): array
    {
        return $this->build($sourcePath, $targetPath, 20, 8 * 1024 * 1024);
    }

    private function createSchema(PDO $pdo, int $maxBytes): void
    {
        $pdo->exec('PRAGMA page_size = 4096');
        $pdo->exec('CREATE TABLE metadata (key TEXT PRIMARY KEY, value TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE threads (
            root_post_id TEXT PRIMARY KEY,
            root_post_created_at TEXT NOT NULL,
            last_activity_at TEXT NOT NULL,
            subject TEXT NULL,
            body_preview TEXT NOT NULL,
            reply_count INTEGER NOT NULL,
            last_post_id TEXT NOT NULL,
            board_tags_json TEXT NOT NULL,
            thread_labels_json TEXT NOT NULL,
            score_total INTEGER NOT NULL,
            author_label TEXT NOT NULL,
            author_profile_slug TEXT NULL
        )');
        $pdo->exec('CREATE TABLE posts (
            post_id TEXT PRIMARY KEY,
            created_at TEXT NOT NULL,
            thread_id TEXT NOT NULL,
            parent_id TEXT NULL,
            subject TEXT NULL,
            body TEXT NOT NULL,
            board_tags_json TEXT NOT NULL,
            thread_type TEXT NULL,
            agent_response_json TEXT NULL,
            author_label TEXT NOT NULL,
            author_profile_slug TEXT NULL,
            sequence_number INTEGER NOT NULL
        )');
        $pdo->exec('CREATE TABLE excluded_posts (post_id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE unavailable_expansions (post_id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE public_keys (
            identity_id TEXT PRIMARY KEY,
            signer_fingerprint TEXT NOT NULL,
            armored_key TEXT NOT NULL,
            is_approved INTEGER NOT NULL
        )');
        $pdo->exec('CREATE INDEX posts_thread_sequence_idx ON posts (thread_id, sequence_number, post_id)');
        $pdo->exec('PRAGMA max_page_count = ' . intdiv($maxBytes, 4096));
    }

    /**
     * Written only after the snapshot is in place, so the hash always
     * describes the published file. Replaced atomically like the snapshot.
     */
    private function writeManifest(string $snapshotPath, string $generatedAt, int $size): void
    {
        $manifestName = basename($snapshotPath) === 'snapshot.sqlite3'
            ? 'manifest.json'
            : basename($snapshotPath) . '.manifest.json';
        $manifestPath = dirname($snapshotPath) . '/' . $manifestName;
        $temporaryPath = $manifestPath . '.tmp-' . bin2hex(random_bytes(8));
        $manifest = json_encode([
            'snapshot_version' => self::SNAPSHOT_VERSION,
            'generated_at' => $generatedAt,
            'size_bytes' => $size,
            'sha256' => hash_file('sha256', $snapshotPath),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        if (file_put_contents($temporaryPath, $manifest) === false || !rename($temporaryPath, $manifestPath)) {
            @unlink($temporaryPath);
            throw new RuntimeException('Unable to publish offline snapshot manifest.');
        }
    }

    /** @param array<string, string> $metadata */
    private function writeMetadata(PDO $pdo, array $metadata): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO metadata (key, value) VALUES (:key, :value)
             ON CONFLICT(key) DO UPDATE SET value = excluded.value'
        );
        foreach ($metadata as $key => $value) {
            $statement->execute(['key' => $key, 'value' => $value]);
        }
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function visibleThreadRows(PDO $source): \Generator
    {
        $statement = $source->query(
            'SELECT threads.root_post_id, threads.root_post_created_at, threads.last_activity_at,
                    threads.subject, threads.body_preview, threads.board_tags_json,
                    threads.thread_labels_json, threads.score_total, posts.author_label,
                    posts.author_profile_slug
             FROM threads
             JOIN posts ON posts.post_id = threads.root_post_id
             WHERE posts.is_hidden = 0 AND ' . \ForumRewrite\ReadModel\ScoreVisibility::listedSql() . '
             ORDER BY threads.last_activity_at DESC, threads.root_post_id DESC'
        );
        try {
            while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                if (!ThreadRowSupport::isHiddenBootstrapBoardTagsJson((string) $row['board_tags_json'])) {
                    yield $row;
                }
            }
        } finally {
            $statement->closeCursor();
        }
    }

    /**
     * Keeps every visible pinned thread, then fills the remaining reading set
     * with the requested number of newest non-pinned threads. Pinned content
     * is selected first so the size cap cannot discard it in favor of a newer
     * ordinary thread.
     *
     * @return list<array<string, mixed>>
     */
    private function snapshotThreadRows(PDO $source, int $recentThreadLimit): array
    {
        return iterator_to_array($this->selectedThreadRows($source, $recentThreadLimit), false);
    }

    /**
     * The same selection, one row at a time: pinned threads in a first pass, then the newest others
     * up to the limit. Nothing is held between rows, so an archive of every thread stays within memory.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function selectedThreadRows(PDO $source, int $recentThreadLimit): \Generator
    {
        foreach ($this->visibleThreadRows($source) as $row) {
            if ($this->isPinned($row)) {
                yield $row;
            }
        }
        $recent = 0;
        foreach ($this->visibleThreadRows($source) as $row) {
            if ($this->isPinned($row)) {
                continue;
            }
            if ($recent >= $recentThreadLimit) {
                return;
            }
            $recent++;
            yield $row;
        }
    }

    /** @param array<string, mixed> $thread */
    private function isPinned(array $thread): bool
    {
        $labels = json_decode((string) ($thread['thread_labels_json'] ?? '[]'), true);

        return is_array($labels) && in_array('pinned', $labels, true);
    }

    /** @return list<array<string, mixed>> */
    private function visiblePostsForThread(PDO $source, string $threadId): array
    {
        $this->sourcePostColumns ??= array_column($source->query('PRAGMA table_info(posts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        $metadata = in_array('agent_response_json', $this->sourcePostColumns, true) ? 'agent_response_json' : 'NULL AS agent_response_json';
        $retracted = in_array('retracted_at', $this->sourcePostColumns, true) ? 'retracted_at AS source_retracted_at' : 'NULL AS source_retracted_at';
        $statement = $source->prepare(
            'SELECT post_id, created_at, thread_id, parent_id, subject, body, board_tags_json,
                    thread_type, author_identity_id, author_label, author_profile_slug, sequence_number, '
                . $metadata . ', ' . $retracted . '
             FROM posts
             WHERE thread_id = :thread_id AND is_hidden = 0
             ORDER BY sequence_number ASC, post_id ASC'
        );
        $statement->execute(['thread_id' => $threadId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $rows = array_values(array_filter($rows, fn (array $row): bool => !isset($this->excluded[$row['post_id']])));
        $byId = array_column($rows, null, 'post_id');
        $rows = array_values(array_filter($rows, static function (array $row) use ($byId): bool {
            if (ThreadRowSupport::isHiddenBootstrapBoardTagsJson((string) $row['board_tags_json'])) { return false; }
            $meta = json_decode((string) ($row['agent_response_json'] ?? ''), true);
            if (($meta['type'] ?? '') === 'scripture_expansion' && ($row['author_label'] ?? '') === 'reply-agent') {
                return \ForumRewrite\Canonical\AgentResponseMetadata::validExpansion($row,
                    $byId[$row['parent_id']] ?? null, $byId[$meta['source_post_id'] ?? ''] ?? null);
            }
            return true;
        }));
        foreach ($rows as &$row) { unset($row['source_retracted_at']); }
        return $rows;
    }

    private function insertUnavailableExpansions(PDO $snapshot, PDO $source): void
    {
        $columns = array_column($source->query('PRAGMA table_info(posts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (!in_array('agent_response_json', $columns, true)) { return; }
        $candidates = $source->query("SELECT * FROM posts WHERE agent_response_json IS NOT NULL AND author_label = 'reply-agent'")->fetchAll(PDO::FETCH_ASSOC);
        $find = $source->prepare('SELECT * FROM posts WHERE post_id = ?');
        $insert = $snapshot->prepare('INSERT OR IGNORE INTO unavailable_expansions (post_id) VALUES (?)');
        foreach ($candidates as $expansion) {
            $meta = json_decode($expansion['agent_response_json'], true);
            if (($meta['type'] ?? '') !== 'scripture_expansion') { continue; }
            $find->execute([$expansion['parent_id']]); $initial = $find->fetch(PDO::FETCH_ASSOC) ?: null; $find->closeCursor();
            $find->execute([$meta['source_post_id'] ?? '']); $original = $find->fetch(PDO::FETCH_ASSOC) ?: null; $find->closeCursor();
            $find->execute([$expansion['thread_id']]); $thread = $find->fetch(PDO::FETCH_ASSOC) ?: null; $find->closeCursor();
            if (isset($this->excluded[$expansion['post_id']]) || isset($this->excluded[$expansion['parent_id']])
                || isset($this->excluded[$meta['source_post_id'] ?? '']) || isset($this->excluded[$expansion['thread_id']])
                || $thread === null || !empty($thread['is_hidden']) || ($thread['retracted_at'] ?? null) !== null
                || !\ForumRewrite\Canonical\AgentResponseMetadata::validExpansion($expansion, $initial, $original)) {
                $insert->execute([$expansion['post_id']]);
            }
        }
    }

    /**
     * @param list<string> $selectedAuthorIdentityIds
     */
    private function insertPublicKeys(PDO $snapshot, PDO $source, array $selectedAuthorIdentityIds): int
    {
        $placeholders = implode(', ', array_fill(0, count($selectedAuthorIdentityIds), '?'));
        $where = 'is_approved = 1';
        if ($placeholders !== '') {
            $where .= ' OR identity_id IN (' . $placeholders . ')';
        }

        $statement = $source->prepare(
            'SELECT identity_id, signer_fingerprint, public_key, is_approved
             FROM profiles
             WHERE ' . $where . '
             ORDER BY identity_id ASC'
        );
        $statement->execute($selectedAuthorIdentityIds);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $insert = $snapshot->prepare(
            'INSERT INTO public_keys (identity_id, signer_fingerprint, armored_key, is_approved)
             VALUES (:identity_id, :signer_fingerprint, :armored_key, :is_approved)'
        );
        foreach ($rows as $row) {
            $insert->execute([
                'identity_id' => $row['identity_id'],
                'signer_fingerprint' => $row['signer_fingerprint'],
                'armored_key' => $row['public_key'],
                'is_approved' => $row['is_approved'],
            ]);
        }

        return count($rows);
    }

    /** @param array<string, mixed> $thread @param list<array<string, mixed>> $posts */
    /**
     * Recent's list for the offline reader (offline_public_navigation): the posts the live Recent
     * lists, chosen by its own query, so the device never works out eligibility. Only posts whose
     * thread is in this archive are kept, so every row opens a saved thread. Each row holds the
     * item RecentPageController::present() gives the `recent_entry` render definition; thumbnails
     * are left out, as image files are not in the archive.
     *
     * @return string what the archive's metadata says: the row count, "off" (flag off), or
     *     "unavailable: <reason>" for a source without the read model's Recent columns
     */
    private function insertRecentRows(PDO $snapshot, PDO $source, ?string $repositoryRoot): string
    {
        if (!$this->offlineRecentEnabled($repositoryRoot)) {
            return 'off';
        }
        try {
            $rows = $source->query(\ForumRewrite\ReadModel\RecentPostRepository::listSql(false));
        } catch (\PDOException $exception) {
            return 'unavailable: ' . $exception->getMessage();
        }
        $snapshot->exec('CREATE TABLE recent_rows (
            post_id TEXT PRIMARY KEY,
            thread_id TEXT NOT NULL,
            created_at TEXT NOT NULL,
            item_json TEXT NOT NULL
        )');
        $snapshot->exec('CREATE INDEX recent_rows_newest_idx ON recent_rows (created_at DESC, post_id DESC)');
        $saved = $snapshot->prepare('SELECT 1 FROM posts WHERE post_id = ? AND thread_id IN (SELECT root_post_id FROM threads)');
        $insert = $snapshot->prepare('INSERT INTO recent_rows (post_id, thread_id, created_at, item_json) VALUES (?, ?, ?, ?)');
        $count = 0;
        $snapshot->beginTransaction();
        try {
            while (($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
                $saved->execute([$row['post_id']]);
                $isSaved = $saved->fetchColumn() !== false;
                $saved->closeCursor();
                if (!$isSaved || $row['context_id'] === null) {
                    continue;
                }
                $item = \ForumRewrite\Http\RecentPageController::present([$row])[0];
                $insert->execute([$item['post_id'], $item['thread_id'], $item['created_at'], json_encode(
                    array_intersect_key($item, array_flip(self::RECENT_ITEM_FIELDS)),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
                )]);
                $count++;
            }
            $snapshot->commit();
        } catch (\Throwable $throwable) {
            if ($snapshot->inTransaction()) {
                $snapshot->rollBack();
            }
            throw $throwable;
        } finally {
            $rows->closeCursor();
        }

        return (string) $count;
    }

    /** What the `recent_entry` render definition reads from an item; `continues_thread` is set per page by the reader. */
    private const RECENT_ITEM_FIELDS = [
        'post_id', 'thread_id', 'created_at', 'is_reply', 'href', 'thread_href', 'context_title', 'excerpt',
        'author_label', 'author_profile_slug', 'author_username_token', 'author_is_approved', 'attribution_counted',
        'ported_from', 'ported_created_at',
    ];

    private function offlineRecentEnabled(?string $repositoryRoot): bool
    {
        $flag = \ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::OFFLINE_RECENT_ENABLED;
        $projectRoot = $this->projectRoot ?? dirname(__DIR__, 3);
        if ($repositoryRoot === null || !is_dir($repositoryRoot)) {
            // A standalone source has no site settings: the environment or the flag's default decides.
            return (new \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator(new \ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry(), []))->isEnabled($flag);
        }

        return \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled($flag);
    }

    private function insertThread(PDO $snapshot, array $thread, array $posts): void
    {
        $lastPost = $posts[array_key_last($posts)];
        $statement = $snapshot->prepare(
            'INSERT INTO threads (
                root_post_id, root_post_created_at, last_activity_at, subject, body_preview,
                reply_count, last_post_id, board_tags_json, thread_labels_json, score_total,
                author_label, author_profile_slug
            ) VALUES (
                :root_post_id, :root_post_created_at, :last_activity_at, :subject, :body_preview,
                :reply_count, :last_post_id, :board_tags_json, :thread_labels_json, :score_total,
                :author_label, :author_profile_slug
            )'
        );
        $statement->execute([
            'root_post_id' => $thread['root_post_id'],
            'root_post_created_at' => $thread['root_post_created_at'],
            'last_activity_at' => $thread['last_activity_at'],
            'subject' => $thread['subject'],
            'body_preview' => $thread['body_preview'],
            'reply_count' => max(0, count($posts) - 1),
            'last_post_id' => $lastPost['post_id'],
            'board_tags_json' => $thread['board_tags_json'],
            'thread_labels_json' => $thread['thread_labels_json'],
            'score_total' => $thread['score_total'],
            'author_label' => $thread['author_label'],
            'author_profile_slug' => $thread['author_profile_slug'],
        ]);
    }

    /** @param array<string, mixed> $post */
    private function insertPost(PDO $snapshot, array $post): void
    {
        $statement = $snapshot->prepare(
            'INSERT INTO posts (
                post_id, created_at, thread_id, parent_id, subject, body, board_tags_json,
                thread_type, agent_response_json, author_label, author_profile_slug, sequence_number
            ) VALUES (
                :post_id, :created_at, :thread_id, :parent_id, :subject, :body, :board_tags_json,
                :thread_type, :agent_response_json, :author_label, :author_profile_slug, :sequence_number
            )'
        );
        unset($post['author_identity_id']);
        $statement->execute($post);
    }

    private function isSizeLimitFailure(\Throwable $throwable): bool
    {
        return str_contains(strtolower($throwable->getMessage()), 'database or disk is full');
    }
}
