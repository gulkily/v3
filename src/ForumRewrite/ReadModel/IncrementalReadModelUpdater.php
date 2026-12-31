<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\CanonicalPathResolver;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\RecordReceipt;
use ForumRewrite\Canonical\IdentityBootstrapRecord;
use ForumRewrite\Canonical\PostReactionRecord;
use ForumRewrite\Canonical\PostRecord;
use ForumRewrite\Canonical\ThreadLabelRecord;
use ForumRewrite\Canonical\ThreadSubjectRecord;
use ForumRewrite\Qdb\QdbVoteScoringPolicy;
use ForumRewrite\Security\SignatureCheckCache;
use ForumRewrite\SiteConfig;
use ForumRewrite\TagScore;
use PDO;
use RuntimeException;

class IncrementalReadModelUpdater
{
    /** @var list<string> label files seen by the last loadThreadLabelRecords() call */
    private array $lastThreadLabelFiles = [];

    private const HIDDEN_BOOTSTRAP_TAG = 'identity';
    private ?QdbVoteScoringPolicy $qdbVoteScoringPolicy = null;
    /** @var array<string,int> Counts, not durations; kept outside Server-Timing. */
    private array $identityUpdateMetrics = [];
    /** @var array<string,array<string,mixed>> Profiles whose derived values changed. */
    private array $identityChangedProfiles = [];

    /** @return array<string,int> */
    public function identityUpdateMetrics(): array
    {
        return $this->identityUpdateMetrics;
    }

    public function __construct(
        private readonly string $databasePath,
        private readonly string $repositoryRoot,
    ) {
        SignatureCheckCache::useBeside($databasePath);
    }

    private function qdbVoteScoringPolicy(): ?QdbVoteScoringPolicy
    {
        if (SiteConfig::siteName() !== 'qdb') {
            return null;
        }

        return $this->qdbVoteScoringPolicy ??= QdbVoteScoringPolicy::forReadModel($this->databasePath);
    }

    private function countsThreadLabelTowardVoteTotal(string $tag): bool
    {
        return $this->qdbVoteScoringPolicy()?->countsTowardVoteTotal($tag) ?? TagScore::countsTowardVoteTotal($tag);
    }

    private function isScoredThreadLabel(string $tag): bool
    {
        return $this->qdbVoteScoringPolicy()?->isScoredTag($tag) ?? TagScore::isScoredTag($tag);
    }

    private function threadLabelScoreValue(string $tag): int
    {
        return $this->qdbVoteScoringPolicy()?->scoreValueForTag($tag) ?? TagScore::scoreValueForTag($tag);
    }

    private function threadVoteDedupeKey(string $identityId, string $tag): string
    {
        return $this->qdbVoteScoringPolicy()?->isVoteTag($tag) ? $identityId : $identityId . ':' . $tag;
    }

    /**
     * @return array<string, float>
     */
    public function applyIdentityLink(IdentityBootstrapRecord $record, string $commitSha): array
    {
        $timings = [];
        $this->identityUpdateMetrics = ['profiles_considered' => 0, 'posts_considered' => 0,
            'profile_rows_updated' => 0, 'activity_update_statements' => 0, 'activity_row_updates' => 0];
        $this->identityChangedProfiles = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            $profile = $this->measure($timings, 'insert_profile', fn (): array => $this->insertProfile($pdo, $record));
            // A freshly created bootstrap post is authored by this identity, so
            // its author profile must exist before the post can be materialized.
            $this->measure($timings, 'ensure_bootstrap_post', fn (): mixed => $this->ensureBootstrapPost($pdo, $record));
            $this->measure($timings, 'ensure_username_route', fn (): mixed => $this->ensureUsernameRoute($pdo, $profile));
            $this->measure($timings, 'link_posts', fn (): mixed => $this->linkIdentityPosts($pdo, $profile));
            $this->measure($timings, 'link_activity', fn (): mixed => $this->linkIdentityActivity($pdo, $profile));
            ActivityEvidenceIndex::invalidateIdentity($pdo, $this->repositoryRoot, $profile['identity_id']);
            $this->measure($timings, 'refresh_profile_state', function () use ($pdo, &$timings): void {
                $this->refreshProfileState($pdo, $timings);
            });
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $this->measure($timings, 'transaction_commit', fn (): bool => $pdo->commit());
            $this->identityUpdateMetrics['process_peak_memory_bytes'] = memory_get_peak_usage(true);

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * A member's latest verified name record was just committed: update everything that copies
     * the name, in one transaction, so the read model equals a full rebuild (registration_speed).
     * The name lives in the profile row, the author label on the member's posts and activity,
     * the approver label on profiles they approved, one "Changed username" activity row, and the
     * username routes of the old and new token.
     *
     * @return array{timings:array<string, float>,profile_slug:string,previous_username:string,username:string,approvee_slugs:list<string>,thread_ids:list<string>,post_ids:list<string>}
     */
    public function applyProfileName(string $identityId, string $commitSha): array
    {
        $timings = [];
        $history = $this->measure($timings, 'name_history', fn (): array => ProfileNames::history($this->repositoryRoot)[$identityId] ?? []);
        if ($history === []) {
            throw new RuntimeException('No verified name record for ' . $identityId . '.');
        }
        $latest = $history[array_key_last($history)];
        $identity = (new CanonicalRecordRepository($this->repositoryRoot))->loadIdentity(CanonicalPathResolver::identity(substr($identityId, 8)));
        $previousUsername = count($history) > 1
            ? $history[count($history) - 2]['Username']
            : ($identity->username !== '' ? $identity->username : 'guest');
        $username = $latest['Username'];
        $namePath = 'records/profile-names/' . $latest['Record-ID'] . '.txt';

        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        try {
            $before = $pdo->prepare('SELECT profile_slug, username_token, bootstrap_post_id, bootstrap_thread_id FROM profiles WHERE identity_id = :identity_id');
            $before->execute(['identity_id' => $identityId]);
            $row = $before->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RuntimeException('No profile for ' . $identityId . ' in the read model.');
            }
            $profile = [
                'identity_id' => $identityId,
                'profile_slug' => (string) $row['profile_slug'],
                'username' => $username,
                'username_token' => strtolower($username),
                'bootstrap_post_id' => (string) $row['bootstrap_post_id'],
                'bootstrap_thread_id' => (string) $row['bootstrap_thread_id'],
            ];

            $this->measure($timings, 'profile_update', function () use ($pdo, $profile, $identity): void {
                $pdo->prepare(
                    'UPDATE profiles SET username = :username, username_token = :username_token,
                        fallback_label = :fallback_label, has_name_history = 1
                     WHERE identity_id = :identity_id'
                )->execute([
                    'username' => $profile['username'],
                    'username_token' => $profile['username_token'],
                    'fallback_label' => $profile['username'] . '-' . substr(strtolower($identity->signerFingerprint), 0, 8),
                    'identity_id' => $profile['identity_id'],
                ]);
            });
            $this->measure($timings, 'link_posts', fn (): mixed => $this->linkIdentityPosts($pdo, $profile));
            $this->measure($timings, 'link_activity', fn (): mixed => $this->linkIdentityActivity($pdo, $profile));
            $approvees = $this->measure($timings, 'approver_labels', function () use ($pdo, $profile): array {
                $pdo->prepare('UPDATE profiles SET approved_by_label = :label WHERE approved_by_identity_id = :identity_id')
                    ->execute(['label' => $profile['username'], 'identity_id' => $profile['identity_id']]);
                $slugs = $pdo->prepare('SELECT profile_slug FROM profiles WHERE approved_by_identity_id = :identity_id ORDER BY profile_slug');
                $slugs->execute(['identity_id' => $profile['identity_id']]);

                return array_map('strval', $slugs->fetchAll(PDO::FETCH_COLUMN));
            });
            $this->measure($timings, 'name_activity', function () use ($pdo, $profile, $latest, $previousUsername, $namePath): void {
                // A retried save must not add the row twice.
                $pdo->prepare("DELETE FROM activity WHERE record_family = 'profile_name' AND action_key = :action_key")
                    ->execute(['action_key' => $namePath]);
                $author = $this->loadAuthorProfile($pdo, $profile['identity_id']);
                $row = ProfileNames::activityRow([
                    'created_at' => $latest['Created-At'],
                    'identity_id' => $profile['identity_id'],
                    'previous_username' => $previousUsername,
                    'username' => $profile['username'],
                    'source_path' => $namePath,
                    // As the rebuild records it: the commit that last touched the record.
                    'source_commit_sha' => $this->sourceCommitShaForPath($namePath),
                ], [
                    'author_profile_slug' => $author['profile_slug'],
                    'author_username_token' => $author['username_token'],
                    'author_label' => $author['label'],
                    'author_is_approved' => $author['is_approved'],
                ]);
                $pdo->prepare(
                    'INSERT INTO activity (
                        created_at, kind, record_family, action_key, post_id, thread_id, label, board_tags_json,
                        author_identity_id, author_profile_slug, author_username_token, author_label, author_is_approved,
                        source_path, source_commit_sha
                     ) VALUES (
                        :created_at, :kind, :record_family, :action_key, :post_id, :thread_id, :label, :board_tags_json,
                        :author_identity_id, :author_profile_slug, :author_username_token, :author_label, :author_is_approved,
                        :source_path, :source_commit_sha
                     )'
                )->execute($row);
            });
            $this->measure($timings, 'username_routes', function () use ($pdo, $row, $profile): void {
                UsernameRoutes::refresh($pdo, (string) $row['username_token']);
                UsernameRoutes::refresh($pdo, $profile['username_token']);
            });
            // No ActivityEvidenceIndex::invalidateIdentity() here, unlike applyIdentityLink(): indexed
            // evidence holds signatures, files and keys, never a username, so a new name leaves it as
            // is. The new name row has no evidence yet; writeMetadata() fills it (name_save_evidence).
            $threads = $pdo->prepare('SELECT DISTINCT thread_id FROM posts WHERE author_identity_id = :identity_id ORDER BY thread_id');
            $threads->execute(['identity_id' => $identityId]);
            $threadIds = array_map('strval', $threads->fetchAll(PDO::FETCH_COLUMN));
            $postIds = [];
            $inThread = $pdo->prepare('SELECT post_id FROM posts WHERE thread_id = :thread_id');
            foreach ($threadIds as $threadId) {
                $inThread->execute(['thread_id' => $threadId]);
                array_push($postIds, ...array_map('strval', $inThread->fetchAll(PDO::FETCH_COLUMN)));
            }
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $this->measure($timings, 'transaction_commit', fn (): bool => $pdo->commit());
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }

        return [
            'timings' => $timings,
            'profile_slug' => $profile['profile_slug'],
            'previous_username' => $previousUsername,
            'username' => $username,
            'approvee_slugs' => $approvees,
            'thread_ids' => $threadIds,
            'post_ids' => $postIds,
        ];
    }

    /**
     * @return array<string, float>
     */
    public function applyPostWrite(PostRecord $record, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            $author = $this->measure($timings, 'load_author_profile', fn (): array => $this->loadAuthorProfile($pdo, $record->authorIdentityId));
            $sequenceNumber = $this->measure($timings, 'next_sequence_number', fn (): int => $this->nextSequenceNumber($pdo));
            $boardTagsJson = json_encode($record->boardTags, JSON_THROW_ON_ERROR);
            $hidden = $this->isHiddenBootstrapBoardTags($record->boardTags);

            $this->measure($timings, 'insert_post', function () use ($pdo, $record, $author, $sequenceNumber, $boardTagsJson): void {
                $stmt = $pdo->prepare(
                    'INSERT INTO posts (
                        post_id, created_at, thread_id, parent_id, subject, body, board_tags_json,
                        thread_type, agent_response_json, body_format, theme, author_identity_id, author_profile_slug, author_label, ported_from, ported_author, ported_created_at, ported_by, sequence_number
                     ) VALUES (
                        :post_id, :created_at, :thread_id, :parent_id, :subject, :body, :board_tags_json,
                        :thread_type, :agent_response_json, :body_format, :theme, :author_identity_id, :author_profile_slug, :author_label, :ported_from, :ported_author, :ported_created_at, :ported_by, :sequence_number
                     )'
                );
                $stmt->execute([
                    'post_id' => $record->postId,
                    'created_at' => $this->effectivePostCreatedAt($record),
                    'thread_id' => $record->threadId ?? $record->postId,
                    'parent_id' => $record->parentId,
                    'subject' => $record->subject,
                    'body' => $record->body,
                    'board_tags_json' => $boardTagsJson,
                    'thread_type' => $record->threadType,
                    'agent_response_json' => $record->agentResponse === null ? null : json_encode($record->agentResponse, JSON_THROW_ON_ERROR),
                    'body_format' => $record->bodyFormat,
                    'theme' => $record->theme,
                    'author_identity_id' => $record->authorIdentityId,
                    'author_profile_slug' => $author['profile_slug'],
                    'author_label' => $record->ported?->authorLabel() ?? $author['label'],
                    'sequence_number' => $sequenceNumber,
                ] + \ForumRewrite\Canonical\PortedSource::columns($record->ported));
            });

            $verified = $this->measure($timings, 'mark_post_attribution', fn (): bool => $this->markPostAttribution($pdo, $record));

            if ($record->isReply()) {
                $this->measure($timings, 'update_thread', fn (): mixed => $this->updateThreadForReply($pdo, $record));
            } else {
                $this->measure($timings, 'insert_thread', fn (): mixed => $this->insertThread($pdo, $record, $boardTagsJson));
            }

            $this->measure($timings, 'upsert_activity', fn (): mixed => $this->insertActivity($pdo, $record, $boardTagsJson, $commitSha));
            $this->measure($timings, 'mark_activity_attribution', fn (): mixed => $this->markActivityAttribution($pdo, $record->threadId ?? $record->postId));

            if ($record->authorIdentityId !== null && !$hidden) {
                $this->measure($timings, 'update_profile_counts', fn (): mixed => $this->updateProfileCounts($pdo, $record, $verified));
            }

            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * Applies an accepted operator removal (`delete-record`) without a rebuild: the post
     * becomes the same placeholder a rebuild writes, its thread's labels are re-derived
     * from the remaining label files (read through `thread_label_files`, no directory
     * scan), and rows that came from removed label files go away. Callers fall back to a
     * full rebuild when this throws.
     *
     * @param array<string, mixed> $removal LabelRemoval::read() record with operation `delete`
     * @param list<string> $removedLabelPaths label files the removal deleted
     * @return array<string, float>
     */
    public function applyPostRemoval(array $removal, string $receiptPath, array $removedLabelPaths, string $commitSha): array
    {
        return $this->applyPostRemovals([[$removal, $receiptPath, $removedLabelPaths]], $commitSha);
    }

    /**
     * Applies several removals accepted in one commit, in one transaction: placeholder rows per
     * post, then each affected thread's label state and title once.
     *
     * @param list<array{0: array<string, mixed>, 1: string, 2: list<string>}> $removals
     *        [accepted removal record, receipt path, removed label paths]
     * @return array<string, float>
     */
    public function applyPostRemovals(array $removals, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        /** @var array<string, array{labels: list<string>, reply: bool}> $threads */
        $threads = [];

        try {
            foreach ($removals as [$removal, $receiptPath, $removedLabelPaths]) {
                $postId = (string) $removal['source_id'];
                $meta = $removal['post'];
                $threadId = (string) $meta['thread_id'];
                $isRoot = $postId === $threadId;
                $threads[$threadId] ??= ['labels' => [], 'reply' => false];
                $threads[$threadId]['labels'] = array_merge($threads[$threadId]['labels'], $removedLabelPaths);
                if (!$isRoot) $threads[$threadId]['reply'] = true;

                $row = $pdo->prepare('SELECT board_tags_json, is_hidden FROM posts WHERE post_id = :id');
                $row->execute(['id' => $postId]);
                $existing = $row->fetch();
                $row->closeCursor();
                if (!is_array($existing)) throw new RuntimeException('Removed post is not in the read model.');
                $tags = json_decode((string) $existing['board_tags_json'], true);
                if ((int) $existing['is_hidden'] !== 0 || (is_array($tags) && in_array('identity', $tags, true))) {
                    throw new RuntimeException('Identity and hidden posts need a full rebuild.');
                }
                $retraction = [
                    'at' => (string) $removal['accepted_at'],
                    'class' => (string) ($removal['classification'] ?? 'operator'),
                    'attribution' => (string) ($removal['attribution'] ?? 'operator'),
                ];

                $this->measure($timings, 'write_placeholder_post', function () use ($pdo, $postId, $meta, $retraction): void {
                    $pdo->prepare('UPDATE posts SET subject = NULL, body = \'\', board_tags_json = \'[]\', thread_type = :thread_type,
                            agent_response_json = NULL, body_format = NULL, theme = NULL, ported_from = NULL, ported_author = NULL, ported_created_at = NULL, ported_by = NULL, retracted_at = :at, retraction_class = :class,
                            retraction_attribution = :attribution WHERE post_id = :id')
                        ->execute(['thread_type' => $meta['thread_type'] ?? null, 'id' => $postId] + $retraction);
                });
                $this->measure($timings, 'write_placeholder_activity', function () use ($pdo, $postId, $isRoot, $receiptPath): void {
                    $pdo->prepare('UPDATE activity SET kind = :kind, record_family = \'post\', action_key = :receipt, label = \'Deleted post\',
                            board_tags_json = \'[]\', source_path = :receipt, source_commit_sha = NULL
                         WHERE post_id = :id AND record_family = \'post\' AND kind IN (\'thread\', \'reply\')')
                        ->execute(['kind' => $isRoot ? 'thread' : 'reply', 'receipt' => $receiptPath, 'id' => $postId]);
                    $pdo->prepare('UPDATE activity SET board_tags_json = \'[]\' WHERE post_id = :id AND kind = \'post_reaction_add\'')
                        ->execute(['id' => $postId]);
                });
                if ($isRoot) {
                    $this->measure($timings, 'write_placeholder_thread', function () use ($pdo, $threadId, $retraction): void {
                        $pdo->prepare('UPDATE threads SET subject = NULL, subject_author_identity_id = NULL, body_preview = \'\', board_tags_json = \'[]\',
                                event_date = NULL, event_location = NULL, event_link = NULL, event_time = NULL, event_end_date = NULL, event_when = NULL, event_end_time = NULL,
                                retracted_at = :at, retraction_class = :class, retraction_attribution = :attribution
                             WHERE root_post_id = :thread')
                            ->execute(['thread' => $threadId] + $retraction);
                    });
                }
            }

            foreach ($threads as $threadId => ['labels' => $removedLabelPaths]) {
                $removed = array_flip($removedLabelPaths);
                $paths = $this->measure($timings, 'load_thread_label_paths', function () use ($pdo, $threadId, $removed): array {
                    $select = $pdo->prepare('SELECT record_path FROM thread_label_files WHERE thread_id = :thread ORDER BY record_path');
                    $select->execute(['thread' => $threadId]);
                    return array_values(array_filter(array_map('strval', $select->fetchAll(PDO::FETCH_COLUMN)),
                        fn (string $path): bool => !isset($removed[$path]) && is_file($this->repositoryRoot . '/' . $path)));
                });
                $knownCommits = $this->measure($timings, 'load_label_activity_commits', function () use ($pdo, $threadId): array {
                    $select = $pdo->prepare('SELECT action_key, source_commit_sha FROM activity WHERE kind = \'thread_label_add\' AND thread_id = :thread');
                    $select->execute(['thread' => $threadId]);
                    return $select->fetchAll(PDO::FETCH_KEY_PAIR);
                });
                $this->refreshThreadLabelState($pdo, (string) $threadId, $paths, $knownCommits, $timings);
                $this->measure($timings, 'forget_removed_labels', function () use ($pdo, $removedLabelPaths): void {
                    ThreadLabelFileIndex::forget($pdo, $removedLabelPaths);
                    $delete = $pdo->prepare('DELETE FROM reaction_signatures WHERE source_path = :path');
                    foreach ($removedLabelPaths as $path) $delete->execute(['path' => $path]);
                });
            }
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
        $pdo = null;

        foreach ($threads as $threadId => ['reply' => $reply]) {
            // A deleted reply may have been the source of the thread's current title.
            if ($reply) $timings += $this->applyThreadSubjectWrite((string) $threadId, $commitSha);
        }
        // A deleted `author:` reply moves its post back, which needs a full rebuild.
        $removedIds = array_map(static fn (array $removal): string => (string) $removal[0]['source_id'], $removals);
        foreach (PostAuthorState::loadAll($this->repositoryRoot) as $records) {
            foreach ($records as $record) {
                if (in_array($record->sourcePostId, $removedIds, true) || in_array($record->targetPostId, $removedIds, true)) {
                    throw new RuntimeException('A removed post took part in an author change; rebuilding.');
                }
            }
        }

        return $timings;
    }

    /**
     * Re-derives one thread's label state from the given label files: labels and scores,
     * viewer tags, eligibility and label activity. Shared by label writes and removals.
     *
     * @param list<string> $paths
     * @param array<string, ?string> $knownCommits
     * @param array<string, float> $timings
     */
    private function refreshThreadLabelState(PDO $pdo, string $threadId, array $paths, array $knownCommits, array &$timings): void
    {
        $thread = $this->measure($timings, 'load_thread', fn (): array => $this->loadThread($pdo, $threadId));
        $records = $this->measure($timings, 'load_thread_label_records', fn (): array => $this->loadThreadLabelRecords($threadId, $paths));
        $approvedIdentityIds = $this->measure($timings, 'load_approved_identity_ids', fn (): array => $this->loadApprovedIdentityIds($pdo));
        $rootSeed = $this->measure($timings, 'load_root_seed', fn (): array => $this->loadRootImportedSeed($threadId));
        $labelState = $this->measure(
            $timings,
            'derive_thread_label_state',
            fn (): array => $this->deriveThreadLabelState($threadId, $records, $approvedIdentityIds, $rootSeed['score'], $rootSeed['vote_count'], VerifiedAttribution::storedCutoff($pdo))
        );
        $this->measure($timings, 'update_thread_labels', fn (): mixed => $this->updateThreadLabels($pdo, $threadId, $labelState['labels'], $labelState['score_total'], $labelState['verified_score_total'], $labelState['vote_count']));
        $this->measure($timings, 'refresh_thread_label_viewer_tags', fn (): mixed => $this->refreshViewerTagsForTarget($pdo, 'thread-labels', $threadId, $paths));
        $this->measure($timings, 'write_thread_label_eligibility', fn (): mixed => SignalEligibility::apply($pdo, 'thread-labels', [$threadId => $labelState['eligible']]));
        $this->measure($timings, 'refresh_thread_label_activity', fn (): mixed => $this->refreshThreadLabelActivity($pdo, $thread, $labelState['activity_events'], $knownCommits));
        $this->measure($timings, 'mark_activity_attribution', fn (): mixed => $this->markActivityAttribution($pdo, $threadId));
    }

    /**
     * @return array<string, float>
     */
    public function applyThreadLabelWrite(string $threadId, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            $thread = $this->measure($timings, 'load_thread', fn (): array => $this->loadThread($pdo, $threadId));
            $records = $this->measure($timings, 'load_thread_label_records', fn (): array => $this->loadThreadLabelRecords($threadId));
            ThreadLabelFileIndex::replaceThread($pdo, $threadId, $this->lastThreadLabelFiles);
            $approvedIdentityIds = $this->measure($timings, 'load_approved_identity_ids', fn (): array => $this->loadApprovedIdentityIds($pdo));
            $rootSeed = $this->measure($timings, 'load_root_seed', fn (): array => $this->loadRootImportedSeed($threadId));
            $labelState = $this->measure(
                $timings,
                'derive_thread_label_state',
                fn (): array => $this->deriveThreadLabelState($threadId, $records, $approvedIdentityIds, $rootSeed['score'], $rootSeed['vote_count'], VerifiedAttribution::storedCutoff($pdo))
            );

            $this->measure(
                $timings,
                'update_thread_labels',
                fn (): mixed => $this->updateThreadLabels($pdo, $threadId, $labelState['labels'], $labelState['score_total'], $labelState['verified_score_total'], $labelState['vote_count'])
            );
            $this->measure(
                $timings,
                'refresh_thread_label_viewer_tags',
                fn (): mixed => $this->refreshViewerTagsForTarget($pdo, 'thread-labels', $threadId)
            );
            $this->measure(
                $timings,
                'write_thread_label_eligibility',
                fn (): mixed => SignalEligibility::apply($pdo, 'thread-labels', [$threadId => $labelState['eligible']])
            );
            $this->measure(
                $timings,
                'refresh_thread_label_activity',
                fn (): mixed => $this->refreshThreadLabelActivity($pdo, $thread, $labelState['activity_events'])
            );
            $this->measure($timings, 'mark_activity_attribution', fn (): mixed => $this->markActivityAttribution($pdo, $threadId));
            ReactionSignatureIndex::refresh($pdo, $this->repositoryRoot, 'thread-labels');
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * @return array<string, float>
     */
    /**
     * Re-applies every format record for one post after a new one is committed.
     *
     * @return array<string, float>
     */
    public function applyPostFormatWrite(string $postId, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        try {
            $records = $this->measure($timings, 'load_post_format_records', fn (): array => (new \ForumRewrite\Canonical\CanonicalRecordRepository($this->repositoryRoot))->loadPostFormatsFor($postId));
            $this->measure($timings, 'apply_post_formats', fn (): mixed => PostFormatChanges::apply($pdo, PostFormatChanges::latestByPost($records)));
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    public function applyThreadSubjectWrite(string $threadId, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            if ($this->threadIsRetracted($pdo, $threadId)) {
                $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
                $pdo->commit();

                return $timings;
            }

            $this->measure($timings, 'load_thread_subject', fn (): ?string => $this->loadThreadSubjectColumn($pdo, $threadId));
            $rootSubject = $this->measure($timings, 'load_thread_root_subject', fn (): ?string => $this->loadRootPostSubject($threadId));
            $records = $this->measure($timings, 'load_thread_subject_records', fn (): array => $this->loadThreadSubjectRecords($threadId));
            $resolved = $this->measure(
                $timings,
                'derive_thread_subject_state',
                fn (): array => ThreadSubjectState::resolve(
                    $rootSubject,
                    $records,
                    fn (ThreadSubjectRecord $record): bool => ThreadSubjectState::sourceActive($this->repositoryRoot, $pdo, $record),
                )
            );
            $this->measure($timings, 'update_thread_subject', fn (): mixed => $this->updateThreadSubject($pdo, $threadId, $resolved['subject'], $resolved['author']));
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * Moves a guest post onto the account an operator's `author:` reply named (PostAuthorState).
     * Only the common case is handled here: a guest post with no named author gets its
     * first account. Anything else (moving it back after a retraction, or off an account an
     * unsigned post named) changes two accounts' counts, so it throws and the caller rebuilds.
     *
     * @return array<string, float>
     */
    public function applyPostAuthorWrite(string $postId, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            $records = $this->measure($timings, 'load_post_author_records', fn (): array => PostAuthorState::loadAll($this->repositoryRoot)[$postId] ?? []);
            $record = $this->measure($timings, 'derive_post_author_state', fn (): ?\ForumRewrite\Canonical\PostAuthorRecord => PostAuthorState::resolve($this->repositoryRoot, $pdo, $records));
            $stmt = $pdo->prepare('SELECT post_id, thread_id, author_identity_id, is_hidden FROM posts WHERE post_id = :post_id');
            $stmt->execute(['post_id' => $postId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            if (!is_array($row)) {
                throw new RuntimeException('Incremental post-author update could not find the post.');
            }
            $current = $row['author_identity_id'] === null ? null : (string) $row['author_identity_id'];
            if ($record === null || ($current !== null && $current !== $record->assignedIdentityId) || (int) $row['is_hidden'] !== 0) {
                throw new RuntimeException('Moving a post back, or off a named account, needs a full rebuild.');
            }
            if ($current === null) {
                $author = $this->loadAuthorProfile($pdo, $record->assignedIdentityId);
                $this->measure($timings, 'update_post_author', function () use ($pdo, $postId, $author, $record): void {
                    $pdo->prepare(
                        'UPDATE posts SET author_identity_id = :identity_id, author_profile_slug = :profile_slug, author_label = :label,
                             attribution_verified = 1, attribution_counted = 1
                         WHERE post_id = :post_id'
                    )->execute(['identity_id' => $record->assignedIdentityId, 'profile_slug' => $author['profile_slug'],
                        'label' => $author['label'], 'post_id' => $postId]);
                });
                $this->measure($timings, 'update_profile_counts', function () use ($pdo, $row, $record): void {
                    $isThread = (string) $row['post_id'] === (string) $row['thread_id'] ? 1 : 0;
                    $stmt = $pdo->prepare(
                        'UPDATE profiles
                         SET post_count = post_count + 1, thread_count = thread_count + :thread,
                             claimed_post_count = claimed_post_count + 1, claimed_thread_count = claimed_thread_count + :thread,
                             verified_post_count = verified_post_count + 1, verified_thread_count = verified_thread_count + :thread
                         WHERE identity_id = :identity_id'
                    );
                    $stmt->execute(['thread' => $isThread, 'identity_id' => $record->assignedIdentityId]);
                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException('Incremental post-author update could not update profile counts.');
                    }
                });
            }
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * @return array<string, float>
     */
    /**
     * @param list<string>|null $writtenPaths reaction records this write added. With them, only
     *        the post's own records are read: those its activity rows name, plus these. Without
     *        them, every post reaction record is scanned.
     */
    public function applyPostReactionWrite(string $postId, string $commitSha, ?array $writtenPaths = null): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            $post = $this->measure($timings, 'load_post', fn (): array => $this->loadPostReactionTarget($pdo, $postId));
            $knownPaths = $writtenPaths === null ? null : $this->knownPostReactionPaths($pdo, $postId, $writtenPaths);
            $records = $this->measure($timings, 'load_post_reaction_records', fn (): array => $knownPaths === null
                ? $this->loadPostReactionRecords($postId)
                : $this->loadPostReactionRecordsFrom($knownPaths, $postId));
            $approvedIdentityIds = $this->measure($timings, 'load_approved_identity_ids', fn (): array => $this->loadApprovedIdentityIds($pdo));
            $state = $this->measure(
                $timings,
                'derive_post_reaction_state',
                fn (): array => $this->derivePostReactionState($postId, $post['author_label'], $records, $approvedIdentityIds, VerifiedAttribution::storedCutoff($pdo), VerifiedAttribution::storedEnabled($pdo) ?? false)
            );

            $this->measure(
                $timings,
                'update_post_reactions',
                fn (): mixed => $this->updatePostReactions($pdo, $postId, $state)
            );
            $this->measure(
                $timings,
                'refresh_post_reaction_viewer_tags',
                fn (): mixed => $this->refreshViewerTagsForTarget($pdo, 'post-reactions', $postId, $knownPaths)
            );
            $this->measure(
                $timings,
                'write_post_reaction_eligibility',
                fn (): mixed => SignalEligibility::apply($pdo, 'post-reactions', [$postId => $state['eligible']])
            );
            $this->measure(
                $timings,
                'refresh_post_reaction_activity',
                fn (): mixed => $this->refreshPostReactionActivity($pdo, $post, $records, $commitSha)
            );
            $this->measure($timings, 'mark_activity_attribution', fn (): mixed => $this->markActivityAttribution($pdo, $post['thread_id']));
            $this->measure($timings, 'refresh_post_reaction_signatures', fn (): mixed => $writtenPaths === null
                ? ReactionSignatureIndex::refresh($pdo, $this->repositoryRoot, 'post-reactions')
                : ReactionSignatureIndex::refreshPaths($pdo, $this->repositoryRoot, $writtenPaths));
            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * Adds the activity rows a full build writes for feature-flag changes (see
     * {@see FeatureFlagActivity}), skipping rows already present, so a repeated catch-up adds
     * nothing twice.
     *
     * @param list<array{created_at:string,flag_key:string,value:bool,operator_identity_id:string,source_path:string,source_commit_sha:string}> $signed
     * @param list<array{created_at:string,label:string,source_commit_sha:string}> $snapshots
     * @return array<string, float>
     */
    public function applyFeatureFlagActivity(array $signed, array $snapshots, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        try {
            $rows = [];
            foreach ($signed as $event) {
                $rows[] = FeatureFlagActivity::signedRow($event, $this->resolveActivityAuthor($pdo, $event['operator_identity_id']));
            }
            foreach ($snapshots as $event) {
                $rows[] = FeatureFlagActivity::snapshotRow($event);
            }
            $exists = $pdo->prepare('SELECT 1 FROM activity WHERE action_key = :key AND kind = \'site_feature_flag\'');
            foreach ($rows as $row) {
                $exists->execute(['key' => $row['action_key']]);
                $present = $exists->fetchColumn() !== false;
                $exists->closeCursor();
                if ($present) {
                    continue;
                }
                $columns = array_keys($row);
                $pdo->prepare('INSERT INTO activity (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);
            }
            $this->writeMetadata($pdo, $commitSha);
            $pdo->commit();

            return $timings;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * A key was retired. Retirement is applied to the profiles on every metadata write
     * ({@see self::writeMetadata()}), last, the same way a full build applies it last; this is
     * that step alone.
     *
     * @return array<string, float>
     */
    public function applyKeyRetirementWrite(string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        try {
            $this->measure($timings, 'apply_key_retirements', fn () => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @return array{timings:array<string,float>,changed_identity_ids:list<string>} */
    public function applyApprovalSeedWrite(string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        try {
            $changed = $this->refreshApprovalDerivedState($pdo, $timings);
            $this->measure($timings, 'refresh_approval_sensitive_post_reactions', fn () => $this->refreshApprovalSensitivePostReactions($pdo, $changed));
            $this->writeMetadata($pdo, $commitSha);
            if ($commitSha === 'no-git') {
                $stmt = $pdo->prepare('INSERT OR REPLACE INTO metadata (key, value) VALUES (?, ?)');
                $stmt->execute(['canonical_fingerprint', ReadModelMetadata::canonicalFingerprint($this->repositoryRoot)]);
            }
            $pdo->commit();
            return ['timings' => $timings, 'changed_identity_ids' => $changed];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * After the site tagsets change, recompute the posts whose state could change: those
     * with a stored state, and those with a mark that is now a state tag.
     * @return array{timings:array<string,float>,changed_post_ids:list<string>}
     */
    public function applyTagsetsWrite(string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();
        try {
            $changed = $this->measure($timings, 'refresh_tagset_post_states', fn (): array => $this->refreshTagsetPostStates($pdo));
            $this->writeMetadata($pdo, $commitSha);
            $pdo->commit();

            return ['timings' => $timings, 'changed_post_ids' => $changed];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @return list<string> posts whose state changed */
    private function refreshTagsetPostStates(PDO $pdo): array
    {
        $stateTags = array_fill_keys(\ForumRewrite\Support\Tagsets::forRepository($this->repositoryRoot)->exclusiveTags(), true);
        $targets = [];
        foreach ($pdo->query('SELECT post_id FROM posts WHERE resolution_state IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $postId) {
            $targets[(string) $postId] = true;
        }
        $recordsByPost = [];
        foreach ($this->loadPostReactionRecords(null) as $record) {
            $recordsByPost[$record->postId][] = $record;
            if (array_intersect_key(array_flip($record->tags), $stateTags) !== []) {
                $targets[$record->postId] = true;
            }
        }
        $approved = $this->loadApprovedIdentityIds($pdo);
        $cutoff = VerifiedAttribution::storedCutoff($pdo);
        $verified = VerifiedAttribution::storedEnabled($pdo) ?? false;
        $select = $pdo->prepare('SELECT author_label, resolution_state, resolution_set_by FROM posts WHERE post_id = ?');
        $changed = [];
        foreach (array_keys($targets) as $postId) {
            $select->execute([$postId]);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            $select->closeCursor();
            if (!is_array($row)) {
                continue;
            }
            $state = $this->derivePostReactionState($postId, (string) $row['author_label'], $recordsByPost[$postId] ?? [], $approved, $cutoff, $verified);
            $this->updatePostReactions($pdo, $postId, $state);
            SignalEligibility::apply($pdo, 'post-reactions', [$postId => $state['eligible']]);
            if ($state['resolution']['state'] !== $row['resolution_state'] || $state['resolution']['set_by'] !== $row['resolution_set_by']) {
                $changed[] = $postId;
            }
        }

        return $changed;
    }

    /** @param array<string,float> $timings @return list<string> */
    private function refreshApprovalDerivedState(PDO $pdo, array &$timings): array
    {
        $changedIdentityIds = $this->measure(
            $timings,
            'refresh_approval_state',
            fn (): array => $this->refreshApprovalState($pdo)
        );

        if ($changedIdentityIds !== []) {
            $this->measure(
                $timings,
                'refresh_approval_sensitive_thread_scores',
                fn (): mixed => $this->refreshApprovalSensitiveThreadScores($pdo, $changedIdentityIds)
            );
            $this->measure(
                $timings,
                'refresh_changed_activity_authors',
                fn (): mixed => $this->refreshActivityAuthors($pdo, $changedIdentityIds)
            );
        }
        return $changedIdentityIds;
    }

    /** @param list<string> $identityIds */
    private function refreshApprovalSensitivePostReactions(PDO $pdo, array $identityIds): void
    {
        if ($identityIds === []) {
            return;
        }
        $targets = [];
        $recordsByPost = [];
        $identityLookup = array_fill_keys($identityIds, true);
        foreach ($this->loadPostReactionRecords(null) as $record) {
            $recordsByPost[$record->postId][] = $record;
            if (isset($identityLookup[$record->authorIdentityId ?? ''])) {
                $targets[$record->postId] = true;
            }
        }
        $approved = $this->loadApprovedIdentityIds($pdo);
        foreach (array_keys($targets) as $postId) {
            $stmt = $pdo->prepare('SELECT author_label FROM posts WHERE post_id = ?');
            $stmt->execute([$postId]);
            $author = $stmt->fetchColumn();
            if ($author !== false) {
                $state = $this->derivePostReactionState($postId, $author, $recordsByPost[$postId], $approved, VerifiedAttribution::storedCutoff($pdo), VerifiedAttribution::storedEnabled($pdo) ?? false);
                $this->updatePostReactions($pdo, $postId, $state);
                SignalEligibility::apply($pdo, 'post-reactions', [$postId => $state['eligible']]);
            }
        }
    }

    /**
     * @return array<string, float>
     */
    public function applyApprovalWrite(PostRecord $record, string $commitSha): array
    {
        $timings = [];
        $pdo = (new ReadModelConnection($this->databasePath))->open();
        $pdo->beginTransaction();

        try {
            $author = $this->measure($timings, 'load_author_profile', fn (): array => $this->loadAuthorProfile($pdo, $record->authorIdentityId));
            $sequenceNumber = $this->measure($timings, 'next_sequence_number', fn (): int => $this->nextSequenceNumber($pdo));
            $boardTagsJson = json_encode($record->boardTags, JSON_THROW_ON_ERROR);

            $this->measure(
                $timings,
                'insert_post',
                fn (): mixed => $this->insertPostRow($pdo, $record, $author, $sequenceNumber, $boardTagsJson)
            );
            $this->markPostAttribution($pdo, $record);
            $this->measure($timings, 'update_thread', fn (): mixed => $this->updateThreadForReply($pdo, $record));
            $this->measure($timings, 'upsert_activity', fn (): mixed => $this->insertActivity($pdo, $record, $boardTagsJson, $commitSha));
            $this->markActivityAttribution($pdo, $record->threadId ?? $record->postId);
            $this->refreshApprovalDerivedState($pdo, $timings);

            $this->measure($timings, 'write_metadata', fn (): mixed => $this->writeMetadata($pdo, $commitSha));
            $pdo->commit();

            return $timings;
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * @return array{profile_slug:?string,username_token:?string,label:string,is_approved:int}
     */
    private function loadAuthorProfile(PDO $pdo, ?string $identityId): array
    {
        if ($identityId === null) {
            return [
                'profile_slug' => null,
                'username_token' => null,
                'label' => 'guest',
                'is_approved' => 0,
            ];
        }

        $stmt = $pdo->prepare(
            'SELECT profile_slug, username, username_token, COALESCE(is_approved, 0) AS is_approved
             FROM profiles WHERE identity_id = :identity_id'
        );
        $stmt->execute(['identity_id' => $identityId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Incremental read-model update could not resolve author profile.');
        }

        return [
            'profile_slug' => (string) $row['profile_slug'],
            'username_token' => (string) $row['username_token'],
            'label' => (string) $row['username'],
            'is_approved' => (int) $row['is_approved'],
        ];
    }

    private function nextSequenceNumber(PDO $pdo): int
    {
        $value = $pdo->query('SELECT COALESCE(MAX(sequence_number), 0) + 1 FROM posts')->fetchColumn();
        return max(1, (int) $value);
    }

    private function ensureBootstrapPost(PDO $pdo, IdentityBootstrapRecord $identity): void
    {
        $stmt = $pdo->prepare('SELECT 1 FROM posts WHERE post_id = :post_id');
        $stmt->execute(['post_id' => $identity->bootstrapByPost]);
        if ($stmt->fetchColumn() !== false) {
            return;
        }

        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $bootstrapPost = $repository->loadPost(CanonicalPathResolver::post($identity->bootstrapByPost));
        $author = $this->loadAuthorProfile($pdo, $bootstrapPost->authorIdentityId);
        $sequenceNumber = $this->nextSequenceNumber($pdo);
        $boardTagsJson = json_encode($bootstrapPost->boardTags, JSON_THROW_ON_ERROR);

        $this->insertPostRow($pdo, $bootstrapPost, $author, $sequenceNumber, $boardTagsJson);
        if ($bootstrapPost->isReply()) {
            $this->updateThreadForReply($pdo, $bootstrapPost);
        } else {
            $this->insertThread($pdo, $bootstrapPost, $boardTagsJson);
        }

        $this->insertActivity(
            $pdo,
            $bootstrapPost,
            $boardTagsJson,
            $this->sourceCommitShaForPath($this->postSourcePath($bootstrapPost->postId)) ?? 'no-git'
        );
        if ($bootstrapPost->authorIdentityId !== null && !$this->isHiddenBootstrapBoardTags($bootstrapPost->boardTags)) {
            $this->updateProfileCounts($pdo, $bootstrapPost);
        }
    }

    /**
     * @return array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}
     */
    private function insertProfile(PDO $pdo, IdentityBootstrapRecord $identity): array
    {
        $username = ProfileNames::latest($this->repositoryRoot)[$identity->identityId]['Username'] ?? ($identity->username !== '' ? $identity->username : 'guest');
        $usernameToken = strtolower($username);
        $profile = [
            'identity_id' => $identity->identityId,
            'profile_slug' => $identity->identitySlug(),
            'username' => $username,
            'username_token' => $usernameToken,
            'fallback_label' => $username . '-' . substr(strtolower($identity->signerFingerprint), 0, 8),
            'signer_fingerprint' => $identity->signerFingerprint,
            'bootstrap_post_id' => $identity->bootstrapByPost,
            'bootstrap_thread_id' => $identity->bootstrapByThread,
            'public_key' => $identity->armoredPublicKey,
            'bootstrap_username_token' => strtolower($identity->username !== '' ? $identity->username : 'guest'),
            'has_name_history' => isset(ProfileNames::latest($this->repositoryRoot)[$identity->identityId]) ? 1 : 0,
        ];

        $stmt = $pdo->prepare(
            'INSERT INTO profiles (
                identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint,
                bootstrap_post_id, bootstrap_thread_id, public_key, bootstrap_username_token, has_name_history
             ) VALUES (
                :identity_id, :profile_slug, :username, :username_token, :fallback_label, :signer_fingerprint,
                :bootstrap_post_id, :bootstrap_thread_id, :public_key, :bootstrap_username_token, :has_name_history
             )'
        );
        $stmt->execute($profile);

        return [
            'identity_id' => $profile['identity_id'],
            'profile_slug' => $profile['profile_slug'],
            'username' => $profile['username'],
            'username_token' => $profile['username_token'],
            'bootstrap_post_id' => $profile['bootstrap_post_id'],
            'bootstrap_thread_id' => $profile['bootstrap_thread_id'],
        ];
    }

    /**
     * @param array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string} $profile
     */
    private function ensureUsernameRoute(PDO $pdo, array $profile): void
    {
        // Same rule as a rebuild: a newcomer whose ID sorts first takes a shared name's route.
        UsernameRoutes::refresh($pdo, $profile['username_token']);
    }

    /**
     * @param array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string} $profile
     */
    private function linkIdentityPosts(PDO $pdo, array $profile): void
    {
        $stmt = $pdo->prepare(
            'UPDATE posts
             SET author_identity_id = :author_identity_id,
                 author_profile_slug = CASE WHEN attribution_counted = 1 THEN :author_profile_slug ELSE NULL END,
                 author_label = :author_label
             WHERE post_id = :bootstrap_post_id OR author_identity_id = :author_identity_id'
        );
        $stmt->execute([
            'author_identity_id' => $profile['identity_id'],
            'author_profile_slug' => $profile['profile_slug'],
            'author_label' => $profile['username'],
            'bootstrap_post_id' => $profile['bootstrap_post_id'],
        ]);
    }

    /**
     * @param array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string} $profile
     */
    private function linkIdentityActivity(PDO $pdo, array $profile, ?array $approval = null): void
    {
        $approved = $approval ?? $this->loadProfileApprovalFields($pdo, $profile['identity_id']);
        $stmt = $pdo->prepare(
            'UPDATE activity
             SET author_profile_slug = :author_profile_slug,
                 author_username_token = :author_username_token,
                 author_label = :author_label,
                 author_is_approved = :author_is_approved
             WHERE author_identity_id = :author_identity_id
               AND (author_profile_slug IS NOT :author_profile_slug
                 OR author_username_token IS NOT :author_username_token
                 OR author_label IS NOT :author_label
                 OR author_is_approved IS NOT :author_is_approved)'
        );
        $stmt->execute([
            'author_identity_id' => $profile['identity_id'],
            'author_profile_slug' => $profile['profile_slug'],
            'author_username_token' => $profile['username_token'],
            'author_label' => $profile['username'],
            'author_is_approved' => $approved['is_approved'],
        ]);
        if ($this->identityUpdateMetrics !== []) {
            $this->identityUpdateMetrics['activity_update_statements']++;
            $this->identityUpdateMetrics['activity_row_updates'] += $stmt->rowCount();
        }
    }

    private function refreshProfileState(PDO $pdo, array &$timings): void
    {
        $profiles = $this->measure($timings, 'profile_load', fn (): array => $this->loadProfiles($pdo));
        $this->identityUpdateMetrics['profiles_considered'] = count($profiles);
        if ($profiles === []) {
            return;
        }

        $posts = $this->measure($timings, 'profile_posts_load', fn (): array => $this->loadPostsForProfileDerivation($pdo));
        $this->identityUpdateMetrics['posts_considered'] = count($posts);
        $approvalState = $this->measure($timings, 'profile_approval_derive', fn (): array => $this->deriveApprovalState($posts, $profiles));
        $profileCounts = $this->measure($timings, 'profile_counts_derive', fn (): array => $this->deriveProfileCounts($posts, $profiles));

        $this->measure($timings, 'profile_rows_update', function () use ($pdo, $profiles, $approvalState, $profileCounts): void {
            $update = $pdo->prepare(
                'UPDATE profiles
                 SET is_approved = :is_approved,
                     approved_by_identity_id = :approved_by_identity_id,
                     approved_by_profile_slug = :approved_by_profile_slug,
                     approved_by_label = :approved_by_label,
                     post_count = :post_count,
                     thread_count = :thread_count,
                     claimed_post_count = :claimed_post_count,
                     claimed_thread_count = :claimed_thread_count,
                     verified_post_count = :verified_post_count,
                     verified_thread_count = :verified_thread_count
                 WHERE identity_id = :identity_id
                   AND (is_approved IS NOT :is_approved
                     OR approved_by_identity_id IS NOT :approved_by_identity_id
                     OR approved_by_profile_slug IS NOT :approved_by_profile_slug
                     OR approved_by_label IS NOT :approved_by_label
                     OR post_count IS NOT :post_count
                     OR thread_count IS NOT :thread_count
                     OR claimed_post_count IS NOT :claimed_post_count
                     OR claimed_thread_count IS NOT :claimed_thread_count
                     OR verified_post_count IS NOT :verified_post_count
                     OR verified_thread_count IS NOT :verified_thread_count)'
            );
            $enabled = VerifiedAttribution::storedEnabled($pdo) ?? false;

            foreach ($profiles as $identityId => $profile) {
                $approval = $approvalState[$identityId] ?? [
                    'approved_by_identity_id' => null,
                    'approved_by_profile_slug' => null,
                    'approved_by_label' => null,
                ];
                $counts = $profileCounts[$identityId] ?? ['post_count' => 0, 'thread_count' => 0, 'verified_post_count' => 0, 'verified_thread_count' => 0];
                $update->execute([
                    'is_approved' => isset($approvalState[$identityId]) ? 1 : 0,
                    'approved_by_identity_id' => $approval['approved_by_identity_id'],
                    'approved_by_profile_slug' => $approval['approved_by_profile_slug'],
                    'approved_by_label' => $approval['approved_by_label'],
                    'post_count' => $enabled ? $counts['verified_post_count'] : $counts['post_count'],
                    'thread_count' => $enabled ? $counts['verified_thread_count'] : $counts['thread_count'],
                    'claimed_post_count' => $counts['post_count'],
                    'claimed_thread_count' => $counts['thread_count'],
                    'verified_post_count' => $counts['verified_post_count'],
                    'verified_thread_count' => $counts['verified_thread_count'],
                    'identity_id' => $identityId,
                ]);
                $this->identityUpdateMetrics['profile_rows_updated'] += $update->rowCount();
                if ($update->rowCount() > 0) {
                    $this->identityChangedProfiles[$identityId] = $profile + ['is_approved' => isset($approvalState[$identityId]) ? 1 : 0];
                }
            }
        });

        $this->measure($timings, 'profile_activity_refresh', function () use ($pdo): void {
            foreach ($this->identityChangedProfiles as $profile) {
                $this->linkIdentityActivity($pdo, $profile, ['is_approved' => $profile['is_approved']]);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function refreshApprovalState(PDO $pdo): array
    {
        $profiles = $this->loadProfiles($pdo);
        if ($profiles === []) {
            return [];
        }

        $posts = $this->loadPostsForProfileDerivation($pdo);
        $approvalState = $this->deriveApprovalState($posts, $profiles);
        $currentApprovalState = $this->loadCurrentApprovalState($pdo);
        $changedIdentityIds = [];

        $update = $pdo->prepare(
            'UPDATE profiles
             SET is_approved = :is_approved,
                 approved_by_identity_id = :approved_by_identity_id,
                 approved_by_profile_slug = :approved_by_profile_slug,
                 approved_by_label = :approved_by_label
             WHERE identity_id = :identity_id'
        );

        foreach ($profiles as $identityId => $profile) {
            $approval = $approvalState[$identityId] ?? [
                'approved_by_identity_id' => null,
                'approved_by_profile_slug' => null,
                'approved_by_label' => null,
            ];
            $nextState = [
                'is_approved' => isset($approvalState[$identityId]) ? 1 : 0,
                'approved_by_identity_id' => $approval['approved_by_identity_id'],
                'approved_by_profile_slug' => $approval['approved_by_profile_slug'],
                'approved_by_label' => $approval['approved_by_label'],
            ];
            $currentState = $currentApprovalState[$identityId] ?? [
                'is_approved' => 0,
                'approved_by_identity_id' => null,
                'approved_by_profile_slug' => null,
                'approved_by_label' => null,
            ];

            if ($currentState !== $nextState) {
                $changedIdentityIds[] = $identityId;
            }

            $update->execute([
                'is_approved' => $nextState['is_approved'],
                'approved_by_identity_id' => $nextState['approved_by_identity_id'],
                'approved_by_profile_slug' => $nextState['approved_by_profile_slug'],
                'approved_by_label' => $nextState['approved_by_label'],
                'identity_id' => $identityId,
            ]);
        }

        sort($changedIdentityIds);

        return $changedIdentityIds;
    }

    /**
     * @return array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}>
     */
    private function loadProfiles(PDO $pdo): array
    {
        $profiles = [];
        $rows = $pdo->query(
            'SELECT identity_id, profile_slug, username, username_token, bootstrap_post_id, bootstrap_thread_id
             FROM profiles ORDER BY profile_slug ASC'
        )->fetchAll();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $profiles[(string) $row['identity_id']] = [
                'identity_id' => (string) $row['identity_id'],
                'profile_slug' => (string) $row['profile_slug'],
                'username' => (string) $row['username'],
                'username_token' => (string) $row['username_token'],
                'bootstrap_post_id' => (string) $row['bootstrap_post_id'],
                'bootstrap_thread_id' => (string) $row['bootstrap_thread_id'],
            ];
        }

        return $profiles;
    }

    /**
     * @return array<string, array{is_approved:int,approved_by_identity_id:?string,approved_by_profile_slug:?string,approved_by_label:?string}>
     */
    private function loadCurrentApprovalState(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT identity_id, COALESCE(is_approved, 0) AS is_approved,
                    approved_by_identity_id, approved_by_profile_slug, approved_by_label
             FROM profiles'
        )->fetchAll();
        $approvalState = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $approvalState[(string) $row['identity_id']] = [
                'is_approved' => (int) $row['is_approved'],
                'approved_by_identity_id' => $row['approved_by_identity_id'] !== null ? (string) $row['approved_by_identity_id'] : null,
                'approved_by_profile_slug' => $row['approved_by_profile_slug'] !== null ? (string) $row['approved_by_profile_slug'] : null,
                'approved_by_label' => $row['approved_by_label'] !== null ? (string) $row['approved_by_label'] : null,
            ];
        }

        return $approvalState;
    }

    /**
     * @return list<array{post_id:string,thread_id:string,parent_id:?string,body:string,board_tags_json:string,author_identity_id:?string,sequence_number:int}>
     */
    private function loadPostsForProfileDerivation(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT post_id, created_at, thread_id, parent_id, body, board_tags_json, author_identity_id, sequence_number, attribution_verified
             FROM posts ORDER BY sequence_number ASC'
        )->fetchAll();
        $posts = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $posts[] = [
                'post_id' => (string) $row['post_id'],
                'created_at' => (string) $row['created_at'],
                'thread_id' => (string) $row['thread_id'],
                'parent_id' => $row['parent_id'] !== null ? (string) $row['parent_id'] : null,
                'body' => (string) $row['body'],
                'board_tags_json' => (string) $row['board_tags_json'],
                'author_identity_id' => $row['author_identity_id'] !== null ? (string) $row['author_identity_id'] : null,
                'sequence_number' => (int) $row['sequence_number'],
                'attribution_verified' => (int) $row['attribution_verified'] === 1,
                'source_path' => (str_contains((string) $row['board_tags_json'], '"approval"') || str_contains((string) $row['board_tags_json'], '"invitation"')
                    || \ForumRewrite\Security\KeyBootstrapReplay::isBootstrapRecord((string) $row['board_tags_json']))
                    ? $this->postSourcePath((string) $row['post_id']) : null,
            ];
        }

        return $posts;
    }

    /**
     * @param list<array{post_id:string,thread_id:string,parent_id:?string,body:string,board_tags_json:string,author_identity_id:?string,sequence_number:int}> $posts
     * @param array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}> $profiles
     * @return array<string, array{approved_by_identity_id:?string,approved_by_profile_slug:?string,approved_by_label:?string}>
     */
    private function deriveApprovalState(array $posts, array $profiles): array
    {
        $approved = [];
        foreach ($this->loadApprovalSeedIdentityIds() as $identityId) {
            $approved[$identityId] = [
                'approved_by_identity_id' => null,
                'approved_by_profile_slug' => null,
                'approved_by_label' => 'root',
            ];
        }

        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($posts as $post) {
                $targetIdentityId = $this->extractApprovalTargetIdentityId($post['board_tags_json'], $post['body']);
                if ($targetIdentityId !== null && isset($post['source_path'])) {
                    \ForumRewrite\Security\ApprovalAcceptance::read($this->repositoryRoot, $post['source_path']);
                }
                if ($targetIdentityId === null || !isset($profiles[$targetIdentityId]) || isset($approved[$targetIdentityId])) {
                    continue;
                }

                $approverIdentityId = $post['author_identity_id'];
                if ($approverIdentityId === null || !isset($approved[$approverIdentityId]) || $approverIdentityId === $targetIdentityId) {
                    continue;
                }

                $targetProfile = $profiles[$targetIdentityId];
                if ($post['thread_id'] !== $targetProfile['bootstrap_thread_id'] || $post['parent_id'] !== $targetProfile['bootstrap_post_id']) {
                    continue;
                }

                $approverProfile = $profiles[$approverIdentityId] ?? null;
                $approved[$targetIdentityId] = [
                    'approved_by_identity_id' => $approverIdentityId,
                    'approved_by_profile_slug' => $approverProfile['profile_slug'] ?? null,
                    'approved_by_label' => $approverProfile['username'] ?? $approverIdentityId,
                ];
                $changed = true;
            }
            foreach ($this->invitationApprovalCandidates($posts) as $candidate) {
                $targetIdentityId = $candidate['target_identity_id'];
                $approverIdentityId = $candidate['approver_identity_id'];
                if (!isset($profiles[$targetIdentityId]) || isset($approved[$targetIdentityId]) || !isset($approved[$approverIdentityId])) {
                    continue;
                }
                $targetProfile = $profiles[$targetIdentityId];
                if ($candidate['thread_id'] !== $targetProfile['bootstrap_thread_id'] || $candidate['parent_id'] !== $targetProfile['bootstrap_post_id']) {
                    continue;
                }
                $approverProfile = $profiles[$approverIdentityId] ?? null;
                $approved[$targetIdentityId] = [
                    'approved_by_identity_id' => $approverIdentityId,
                    'approved_by_profile_slug' => $approverProfile['profile_slug'] ?? null,
                    'approved_by_label' => $approverProfile['username'] ?? $approverIdentityId,
                ];
                $changed = true;
            }
        }

        return $approved;
    }

    /**
     * @param list<array{post_id:string,thread_id:string,parent_id:?string,body:string,board_tags_json:string,author_identity_id:?string,sequence_number:int}> $posts
     * @param array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}> $profiles
     * @return array<string, array{post_count:int,thread_count:int,verified_post_count:int,verified_thread_count:int}>
     */
    private function deriveProfileCounts(array $posts, array $profiles): array
    {
        $counts = [];
        $bootstrapPostOwners = [];
        foreach ($profiles as $identityId => $profile) {
            $counts[$identityId] = ['post_count' => 0, 'thread_count' => 0, 'verified_post_count' => 0, 'verified_thread_count' => 0];
            $bootstrapPostOwners[$profile['bootstrap_post_id']] = $identityId;
        }

        foreach ($posts as $post) {
            if ($this->isHiddenBootstrapBoardTagsJson($post['board_tags_json'])) {
                continue;
            }

            $owners = [];
            if ($post['author_identity_id'] !== null && isset($counts[$post['author_identity_id']])) {
                $owners[$post['author_identity_id']] = true;
            }
            if (isset($bootstrapPostOwners[$post['post_id']])) {
                $owners[$bootstrapPostOwners[$post['post_id']]] = true;
            }

            foreach (array_keys($owners) as $identityId) {
                $isThread = $post['post_id'] === $post['thread_id'];
                $counts[$identityId]['post_count']++;
                $counts[$identityId]['thread_count'] += $isThread ? 1 : 0;
                // A bootstrap post belongs to its identity's owner whatever its signature.
                if (($post['attribution_verified'] ?? true) || ($bootstrapPostOwners[$post['post_id']] ?? null) === $identityId) {
                    $counts[$identityId]['verified_post_count']++;
                    $counts[$identityId]['verified_thread_count'] += $isThread ? 1 : 0;
                }
            }
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    /**
     * @param list<array{thread_id:string,parent_id:?string,body:string,board_tags_json:string,author_identity_id:?string,sequence_number:int}> $posts
     * @return list<array{target_identity_id:string,approver_identity_id:string,thread_id:string,parent_id:?string}>
     */
    private function invitationApprovalCandidates(array $posts): array
    {
        // Session-vouched grants (key bootstrap) replay through the same checks as invitations.
        return array_merge(
            \ForumRewrite\Invitation\InvitationApprovalReplay::candidates($this->repositoryRoot, $posts),
            \ForumRewrite\Security\KeyBootstrapReplay::candidates($this->repositoryRoot, $posts),
        );
    }

    private function loadApprovalSeedIdentityIds(): array
    {
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $identityIds = [];
        foreach (glob($this->repositoryRoot . '/records/approval-seeds/*.txt') ?: [] as $path) {
            $identityIds[] = $repository->loadApprovalSeed('records/approval-seeds/' . basename($path))->approvedIdentityId;
        }

        sort($identityIds);

        return $identityIds;
    }

    private function extractApprovalTargetIdentityId(string $boardTagsJson, string $body): ?string
    {
        $boardTags = json_decode($boardTagsJson, true);
        if (!is_array($boardTags) || !in_array('identity', $boardTags, true) || !in_array('approval', $boardTags, true)) {
            return null;
        }

        if (preg_match('/^Approve-Identity-ID: (openpgp:[a-f0-9]{40})$/m', $body, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @return array{is_approved:int}
     */
    private function loadProfileApprovalFields(PDO $pdo, string $identityId): array
    {
        $stmt = $pdo->prepare('SELECT COALESCE(is_approved, 0) AS is_approved FROM profiles WHERE identity_id = :identity_id');
        $stmt->execute(['identity_id' => $identityId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return ['is_approved' => 0];
        }

        return ['is_approved' => (int) $row['is_approved']];
    }

    /**
     * @param array{profile_slug:?string,username_token:?string,label:string,is_approved:int} $author
     */
    private function insertPostRow(PDO $pdo, PostRecord $record, array $author, int $sequenceNumber, string $boardTagsJson): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO posts (
                post_id, created_at, thread_id, parent_id, subject, body, board_tags_json,
                thread_type, agent_response_json, body_format, theme, author_identity_id, author_profile_slug, author_label, ported_from, ported_author, ported_created_at, ported_by, sequence_number
             ) VALUES (
                :post_id, :created_at, :thread_id, :parent_id, :subject, :body, :board_tags_json,
                :thread_type, :agent_response_json, :body_format, :theme, :author_identity_id, :author_profile_slug, :author_label, :ported_from, :ported_author, :ported_created_at, :ported_by, :sequence_number
             )'
        );
        $stmt->execute([
            'post_id' => $record->postId,
            'created_at' => $this->effectivePostCreatedAt($record),
            'thread_id' => $record->threadId ?? $record->postId,
            'parent_id' => $record->parentId,
            'subject' => $record->subject,
            'body' => $record->body,
            'board_tags_json' => $boardTagsJson,
            'thread_type' => $record->threadType,
                    'agent_response_json' => $record->agentResponse === null ? null : json_encode($record->agentResponse, JSON_THROW_ON_ERROR),
            'body_format' => $record->bodyFormat,
                    'theme' => $record->theme,
            'author_identity_id' => $record->authorIdentityId,
            'author_profile_slug' => $author['profile_slug'],
            'author_label' => $record->ported?->authorLabel() ?? $author['label'],
            'sequence_number' => $sequenceNumber,
        ] + \ForumRewrite\Canonical\PortedSource::columns($record->ported));
    }

    private function insertThread(PDO $pdo, PostRecord $record, string $boardTagsJson): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO threads (
                root_post_id, root_post_created_at, last_activity_at, subject, body_preview, reply_count, last_post_id, board_tags_json, thread_labels_json, score_total, event_date, event_location, event_link, event_time, event_end_date, event_when, event_end_time
             ) VALUES (
                :root_post_id, :root_post_created_at, :last_activity_at, :subject, :body_preview, :reply_count, :last_post_id, :board_tags_json, :thread_labels_json, :score_total, :event_date, :event_location, :event_link, :event_time, :event_end_date, :event_when, :event_end_time
             )'
        );
        $stmt->execute([
            'root_post_id' => $record->postId,
            'root_post_created_at' => $this->effectivePostCreatedAt($record),
            'last_activity_at' => $this->effectivePostCreatedAt($record),
            'subject' => $record->subject,
            'body_preview' => $this->preview(\ForumRewrite\Support\PostText::plainPreview($record->body, $record->bodyFormat)),
            'reply_count' => 0,
            'last_post_id' => $record->postId,
            'board_tags_json' => $boardTagsJson,
            'thread_labels_json' => '[]',
            'score_total' => 0,
            'event_date' => $record->eventDate,
            'event_location' => $record->eventLocation,
            'event_link' => $record->eventLink,
            'event_time' => $record->eventTime,
            'event_end_date' => $record->eventEndDate,
            'event_end_time' => $record->eventEndTime,
            'event_when' => $record->eventWhen,
        ]);
    }

    private function updateThreadForReply(PDO $pdo, PostRecord $record): void
    {
        $threadId = $record->threadId;
        if ($threadId === null) {
            throw new RuntimeException('Reply record is missing thread_id.');
        }

        $stmt = $pdo->prepare(
            'UPDATE threads
             SET last_activity_at = CASE
                    WHEN :created_at > last_activity_at THEN :created_at
                    ELSE last_activity_at
                 END,
                 reply_count = reply_count + 1,
                 last_post_id = :last_post_id
             WHERE root_post_id = :thread_id'
        );
        $stmt->execute([
            'created_at' => $this->effectivePostCreatedAt($record),
            'last_post_id' => $record->postId,
            'thread_id' => $threadId,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Incremental read-model update could not resolve target thread.');
        }
    }

    private function activityRecordFamilyForPost(PostRecord $record): string
    {
        if (!in_array('identity', $record->boardTags, true)) {
            return 'post';
        }

        if (in_array('invitation', $record->boardTags, true)) {
            return 'invitation';
        }

        if (in_array('internal', $record->boardTags, true)) {
            return 'identity_bootstrap';
        }

        if (in_array('approval', $record->boardTags, true)) {
            return 'approval';
        }

        return 'identity';
    }

    private function activityKindForPost(PostRecord $record): string
    {
        return match ($this->activityRecordFamilyForPost($record)) {
            'identity_bootstrap' => 'identity_bootstrap',
            'approval' => 'approval',
            'identity' => 'identity',
            'invitation' => 'invitation',
            default => $record->isReply() ? 'reply' : 'thread',
        };
    }

    private function insertActivity(PDO $pdo, PostRecord $record, string $boardTagsJson, string $commitSha): void
    {
        $author = $this->loadAuthorProfile($pdo, $record->authorIdentityId);
        $receipt = in_array($this->activityKindForPost($record), ['approval', 'invitation'], true)
            ? \ForumRewrite\Security\ApprovalAcceptance::read($this->repositoryRoot, $this->postSourcePath($record->postId)) : null;
        $stmt = $pdo->prepare(
            'INSERT INTO activity (
                created_at, kind, record_family, action_key, post_id, thread_id, label, board_tags_json,
                author_identity_id, author_profile_slug, author_username_token, author_label, author_is_approved,
                source_path, source_commit_sha
             ) VALUES (
                :created_at, :kind, :record_family, :action_key, :post_id, :thread_id, :label, :board_tags_json,
                :author_identity_id, :author_profile_slug, :author_username_token, :author_label, :author_is_approved,
                :source_path, :source_commit_sha
             )'
        );
        $stmt->execute([
            'created_at' => $receipt['accepted_at'] ?? $this->effectivePostCreatedAt($record),
            'kind' => $this->activityKindForPost($record),
            'record_family' => $this->activityRecordFamilyForPost($record),
            'action_key' => $this->postSourcePath($record->postId),
            'post_id' => $record->postId,
            'thread_id' => $record->threadId ?? $record->postId,
            'label' => $this->activityLabelForPost($record),
            'board_tags_json' => $boardTagsJson,
            'author_identity_id' => $record->authorIdentityId,
            'author_profile_slug' => $author['profile_slug'],
            'author_username_token' => $author['username_token'],
            'author_label' => $author['label'],
            'author_is_approved' => $author['is_approved'],
            'source_path' => $this->postSourcePath($record->postId),
            'source_commit_sha' => $commitSha,
        ]);
    }

    private function activityLabelForPost(PostRecord $record): string
    {
        if (in_array('invitation', $record->boardTags, true)
            && preg_match('/^Invitation-Action: (issue|revoke|redeem)$/m', $record->body, $action)
            && preg_match('/^Verification-Hash: (sha256:[a-f0-9]{64})$/m', $record->body, $hash)) {
            return 'Invitation ' . $action[1] . ': ' . $hash[1];
        }

        return $record->subject ?? $this->preview(\ForumRewrite\Support\PostText::plainPreview($record->body, $record->bodyFormat));
    }

    /** Created-At, or the receipt time for a post that arrived with a skewed clock. */
    private function effectivePostCreatedAt(PostRecord $record): string
    {
        return RecordReceipt::effectiveCreatedAt($this->repositoryRoot, $this->postSourcePath($record->postId), $record->createdAt);
    }

    private function postSourcePath(string $postId): string
    {
        foreach (CanonicalPathResolver::postCandidates($postId) as $candidate) {
            if (is_file($this->repositoryRoot . '/' . $candidate)) {
                return $candidate;
            }
        }

        foreach ($this->postRecordPaths() as $candidate) {
            if (basename($candidate) === $postId . '.txt') {
                return $candidate;
            }
        }

        return CanonicalPathResolver::post($postId);
    }

    /**
     * @return list<string>
     */
    private function postRecordPaths(): array
    {
        $paths = [];
        $postsRoot = $this->repositoryRoot . '/records/posts';
        if (!is_dir($postsRoot)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($postsRoot, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile() || !str_ends_with($item->getFilename(), '.txt')) {
                continue;
            }

            $paths[] = str_replace('\\', '/', substr($item->getPathname(), strlen($this->repositoryRoot) + 1));
        }

        sort($paths);

        return $paths;
    }

    private function markActivityAttribution(PDO $pdo, string $threadId): void
    {
        VerifiedAttribution::markActivity($pdo, $this->repositoryRoot, VerifiedAttribution::storedCutoff($pdo), VerifiedAttribution::storedEnabled($pdo) ?? false, $threadId);
    }

    /** Sets the new post's verified marker and, with the flag on, drops the profile link of an unverified post. */
    private function markPostAttribution(PDO $pdo, PostRecord $record): bool
    {
        $verified = VerifiedAttribution::countsPost(
            $this->repositoryRoot,
            VerifiedAttribution::storedCutoff($pdo),
            $this->postSourcePath($record->postId),
            $record->authorIdentityId,
            $record->createdAt,
        );
        if (!$verified) {
            $enabled = VerifiedAttribution::storedEnabled($pdo) ?? false;
            $stmt = $pdo->prepare(
                'UPDATE posts
                 SET attribution_verified = 0,
                     attribution_counted = :counted,
                     author_profile_slug = CASE WHEN :counted = 1 THEN author_profile_slug ELSE NULL END
                 WHERE post_id = :post_id'
            );
            $stmt->execute(['counted' => $enabled ? 0 : 1, 'post_id' => $record->postId]);
        }

        return $verified;
    }

    private function updateProfileCounts(PDO $pdo, PostRecord $record, bool $verified = true): void
    {
        $identityId = $record->authorIdentityId;
        if ($identityId === null) {
            return;
        }

        $counted = $verified || !(VerifiedAttribution::storedEnabled($pdo) ?? false);
        $stmt = $pdo->prepare(
            'UPDATE profiles
             SET post_count = post_count + :counted,
                 thread_count = thread_count + :counted * :thread_increment,
                 claimed_post_count = claimed_post_count + 1,
                 claimed_thread_count = claimed_thread_count + :thread_increment,
                 verified_post_count = verified_post_count + :verified,
                 verified_thread_count = verified_thread_count + :verified * :thread_increment
             WHERE identity_id = :identity_id'
        );
        $stmt->execute([
            'counted' => $counted ? 1 : 0,
            'verified' => $verified ? 1 : 0,
            'thread_increment' => $record->isReply() ? 0 : 1,
            'identity_id' => $identityId,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Incremental read-model update could not update author profile counts.');
        }
    }

    public function writeMetadata(PDO $pdo, string $commitSha): void
    {
        \ForumRewrite\Security\KeyRetirement::apply($pdo, $this->repositoryRoot);
        ActivityEvidenceIndex::refresh($pdo, $this->repositoryRoot, $this->databasePath);
        $stmt = $pdo->prepare('INSERT OR REPLACE INTO metadata (key, value) VALUES (:key, :value)');
        $metadata = array_merge(ReadModelMetadata::expectedSchemaIdentity(), [
            'repository_root' => $this->repositoryRoot,
            'repository_head' => $commitSha,
            'rebuilt_at' => gmdate('c'),
            'rebuild_reason' => 'write_incremental',
        ]);

        foreach ($metadata as $key => $value) {
            $stmt->execute([
                'key' => $key,
                'value' => $value,
            ]);
        }
    }

    /**
     * @param list<string> $identityIds
     */
    private function refreshActivityAuthors(PDO $pdo, array $identityIds): void
    {
        $update = $pdo->prepare(
            'UPDATE activity
             SET author_profile_slug = :author_profile_slug,
                 author_username_token = :author_username_token,
                 author_label = :author_label,
                 author_is_approved = :author_is_approved
             WHERE author_identity_id = :author_identity_id'
        );

        foreach ($identityIds as $identityId) {
            $author = $this->resolveActivityAuthor($pdo, $identityId);
            $update->execute([
                'author_identity_id' => $identityId,
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
            ]);
        }
    }

    /**
     * @param list<string> $changedIdentityIds
     */
    private function refreshApprovalSensitiveThreadScores(PDO $pdo, array $changedIdentityIds): void
    {
        $identityLookup = array_fill_keys($changedIdentityIds, true);
        $affectedThreadIds = [];
        $recordsByThread = [];
        foreach ($this->loadThreadLabelRecords(null) as $record) {
            $recordsByThread[$record->threadId][] = $record;
            if (isset($identityLookup[$record->authorIdentityId ?? ''])) {
                $affectedThreadIds[$record->threadId] = true;
            }
        }
        if ($affectedThreadIds === []) {
            return;
        }

        $approvedIdentityIds = $this->loadApprovedIdentityIds($pdo);
        foreach (array_keys($affectedThreadIds) as $threadId) {
            if (!$this->threadExists($pdo, $threadId)) {
                continue;
            }

            $records = $recordsByThread[$threadId];
            $rootSeed = $this->loadRootImportedSeed($threadId);
            $labelState = $this->deriveThreadLabelState($threadId, $records, $approvedIdentityIds, $rootSeed['score'], $rootSeed['vote_count'], VerifiedAttribution::storedCutoff($pdo));
            $this->updateThreadScoreTotal($pdo, $threadId, $labelState['score_total'], $labelState['verified_score_total']);
            SignalEligibility::apply($pdo, 'thread-labels', [$threadId => $labelState['eligible']]);
        }
    }

    private function threadExists(PDO $pdo, string $threadId): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);

        return $stmt->fetchColumn() !== false;
    }

    private function updateThreadScoreTotal(PDO $pdo, string $threadId, int $scoreTotal, int $verifiedScoreTotal): void
    {
        $stmt = $pdo->prepare(
            'UPDATE threads
             SET score_total = :effective_score_total,
                 claimed_score_total = :score_total,
                 verified_score_total = :verified_score_total
             WHERE root_post_id = :thread_id'
        );
        $stmt->execute([
            'effective_score_total' => VerifiedAttribution::storedEnabled($pdo) ? $verifiedScoreTotal : $scoreTotal,
            'score_total' => $scoreTotal,
            'verified_score_total' => $verifiedScoreTotal,
            'thread_id' => $threadId,
        ]);
    }

    /**
     * @param string[] $boardTags
     */
    private function isHiddenBootstrapBoardTags(array $boardTags): bool
    {
        return in_array(self::HIDDEN_BOOTSTRAP_TAG, $boardTags, true);
    }

    private function preview(string $body): string
    {
        $line = strtok($body, "\n");
        return $line === false ? '' : $line;
    }

    private function sourceCommitShaForPath(string $relativePath): ?string
    {
        if (!is_dir($this->repositoryRoot . '/.git')) {
            return 'no-git';
        }

        $command = sprintf(
            'git -C %s log -1 --format=%%H -- %s 2>&1',
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($relativePath)
        );
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            return 'git-error';
        }

        $sha = trim(implode("\n", $output));
        return $sha !== '' ? $sha : null;
    }

    /**
     * @return array{root_post_id:string,board_tags_json:string}
     */
    private function loadThread(PDO $pdo, string $threadId): array
    {
        $stmt = $pdo->prepare('SELECT root_post_id, board_tags_json FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Incremental thread-label update could not resolve target thread.');
        }

        return [
            'root_post_id' => (string) $row['root_post_id'],
            'board_tags_json' => (string) $row['board_tags_json'],
        ];
    }

    /**
     * Refresh viewer_tags rows for a single (record family, target) to match the
     * builder projection: delete the target's rows, then re-insert from the full
     * unfiltered record scan (no inactive/publication exclusion), so the SQL
     * lookups stay byte-identical to the former file scan after an incremental
     * write. Author identity stored verbatim (no openpgp-/openpgp: normalization).
     */
    /** @param list<string>|null $paths the target's reaction files to read instead of scanning the directory */
    private function refreshViewerTagsForTarget(PDO $pdo, string $recordFamily, string $targetId, ?array $paths = null): void
    {
        $delete = $pdo->prepare(
            'DELETE FROM viewer_tags WHERE record_family = :family AND target_id = :target'
        );
        $delete->execute(['family' => $recordFamily, 'target' => $targetId]);

        $insert = $pdo->prepare(
            'INSERT OR IGNORE INTO viewer_tags (record_family, target_id, author_identity_id, tag)
             VALUES (:family, :target, :identity, :tag)'
        );
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $directory = $recordFamily === 'thread-labels' ? 'thread-labels' : 'post-reactions';
        $files = $paths === null
            ? (glob($this->repositoryRoot . '/records/' . $directory . '/*.txt') ?: [])
            : array_map(fn (string $path): string => $this->repositoryRoot . '/' . $path, $paths);
        foreach ($files as $path) {
            try {
                if ($recordFamily === 'thread-labels') {
                    $record = $repository->loadThreadLabel('records/thread-labels/' . basename($path));
                    if ($record->threadId !== $targetId || $record->authorIdentityId === null) {
                        continue;
                    }
                    $tags = $record->labels;
                } else {
                    $record = $repository->loadPostReaction('records/post-reactions/' . basename($path));
                    if ($record->postId !== $targetId || $record->authorIdentityId === null) {
                        continue;
                    }
                    $tags = $record->tags;
                }
            } catch (CanonicalRecordParseException) {
                continue;
            }

            foreach ($tags as $tag) {
                $insert->execute([
                    'family' => $recordFamily,
                    'target' => $targetId,
                    'identity' => $record->authorIdentityId,
                    'tag' => $tag,
                ]);
            }
        }
    }

    /**
     * @return list<ThreadLabelRecord>
     */
    /** @param list<string>|null $paths label files to read instead of scanning the directory */
    private function loadThreadLabelRecords(?string $threadId, ?array $paths = null): array
    {
        $inactive = \ForumRewrite\Canonical\LabelOwnership::inactive($this->repositoryRoot, $paths);
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $records = [];
        $this->lastThreadLabelFiles = [];
        $files = $paths === null
            ? (glob($this->repositoryRoot . '/records/thread-labels/*.txt') ?: [])
            : array_map(fn (string $path): string => $this->repositoryRoot . '/' . $path, $paths);
        foreach ($files as $path) {
            $relativePath = 'records/thread-labels/' . basename($path);
            try {
                $record = $repository->loadThreadLabel($relativePath);
            } catch (CanonicalRecordParseException) {
                continue;
            }

            if ($threadId !== null && $record->threadId !== $threadId) {
                continue;
            }
            // Active and inactive files alike, matching the rebuild's thread_label_files rows.
            $this->lastThreadLabelFiles[] = $relativePath;
            if (isset($inactive[$record->recordId])) continue;

            $records[] = $record;
        }

        usort($records, static function (ThreadLabelRecord $left, ThreadLabelRecord $right): int {
            if ($left->createdAt !== $right->createdAt) {
                return $left->createdAt <=> $right->createdAt;
            }

            return $left->recordId <=> $right->recordId;
        });

        return $records;
    }

    private function loadThreadSubjectColumn(PDO $pdo, string $threadId): ?string
    {
        $stmt = $pdo->prepare('SELECT subject FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Incremental thread-subject update could not resolve target thread.');
        }

        return $row['subject'];
    }

    /**
     * @return list<ThreadSubjectRecord>
     */
    private function loadThreadSubjectRecords(string $threadId): array
    {
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $records = [];
        foreach (glob($this->repositoryRoot . '/records/thread-subjects/*.txt') ?: [] as $path) {
            try {
                $record = $repository->loadThreadSubject('records/thread-subjects/' . basename($path));
            } catch (CanonicalRecordParseException) {
                continue;
            }

            if ($record->threadId !== $threadId) {
                continue;
            }

            $records[] = $record;
        }

        $records = ThreadSubjectState::sort($records);

        return $records;
    }

    /** The root post's own Subject header, the baseline every retitle can be withdrawn back to. */
    private function loadRootPostSubject(string $threadId): ?string
    {
        try {
            return (new CanonicalRecordRepository($this->repositoryRoot))->loadPost(CanonicalPathResolver::post($threadId))->subject;
        } catch (\Throwable) {
            return null;
        }
    }

    private function threadIsRetracted(PDO $pdo, string $threadId): bool
    {
        $stmt = $pdo->prepare('SELECT retracted_at FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);

        return $stmt->fetchColumn() !== null;
    }

    private function updateThreadSubject(PDO $pdo, string $threadId, ?string $subject, ?string $authorIdentityId): void
    {
        $updateThread = $pdo->prepare('UPDATE threads SET subject = :subject, subject_author_identity_id = :author WHERE root_post_id = :thread_id');
        $updateThread->execute([
            'subject' => $subject,
            'author' => $authorIdentityId,
            'thread_id' => $threadId,
        ]);

        $updatePost = $pdo->prepare('UPDATE posts SET subject = :subject WHERE post_id = :post_id');
        $updatePost->execute([
            'subject' => $subject,
            'post_id' => $threadId,
        ]);
    }

    /**
     * @return array{post_id:string,thread_id:string,author_label:string,board_tags_json:string}
     */
    private function loadPostReactionTarget(PDO $pdo, string $postId): array
    {
        $stmt = $pdo->prepare('SELECT post_id, thread_id, author_label, board_tags_json FROM posts WHERE post_id = :post_id');
        $stmt->execute(['post_id' => $postId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Incremental post-reaction update could not resolve target post.');
        }

        return [
            'post_id' => (string) $row['post_id'],
            'thread_id' => (string) $row['thread_id'],
            'author_label' => (string) $row['author_label'],
            'board_tags_json' => (string) $row['board_tags_json'],
        ];
    }

    /**
     * @return list<PostReactionRecord>
     */
    private function loadPostReactionRecords(?string $postId): array
    {
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $records = [];
        foreach (glob($this->repositoryRoot . '/records/post-reactions/*.txt') ?: [] as $path) {
            try {
                $record = $repository->loadPostReaction('records/post-reactions/' . basename($path));
            } catch (CanonicalRecordParseException) {
                continue;
            }

            if ($postId !== null && $record->postId !== $postId) {
                continue;
            }

            $records[] = $record;
        }

        return $this->sortPostReactionRecords($records);
    }

    /**
     * One post's reaction files without scanning the family: the files its activity rows
     * name, plus the files a write just added. Every incremental write and full rebuild
     * gives each record of a known post one post_reaction_add row. Files that are gone
     * are left out, as a scan would never see them.
     *
     * @param list<string> $writtenPaths
     * @return list<string>
     */
    private function knownPostReactionPaths(PDO $pdo, string $postId, array $writtenPaths): array
    {
        $statement = $pdo->prepare('SELECT source_path FROM activity WHERE kind = :kind AND post_id = :post_id');
        $statement->execute(['kind' => 'post_reaction_add', 'post_id' => $postId]);
        $paths = array_map(static fn (mixed $path): string => (string) $path, $statement->fetchAll(PDO::FETCH_COLUMN));

        return array_values(array_filter(
            array_unique(array_merge($paths, $writtenPaths)),
            fn (string $path): bool => str_starts_with($path, 'records/post-reactions/') && str_ends_with($path, '.txt')
                && is_file($this->repositoryRoot . '/' . $path),
        ));
    }

    /**
     * @param list<string> $paths
     * @return list<PostReactionRecord>
     */
    private function loadPostReactionRecordsFrom(array $paths, string $postId): array
    {
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        $records = [];
        foreach ($paths as $path) {
            try {
                $record = $repository->loadPostReaction($path);
            } catch (CanonicalRecordParseException) {
                continue;
            }
            if ($record->postId === $postId) {
                $records[] = $record;
            }
        }

        return $this->sortPostReactionRecords($records);
    }

    /**
     * @param list<PostReactionRecord> $records
     * @return list<PostReactionRecord>
     */
    private function sortPostReactionRecords(array $records): array
    {
        usort($records, static function (PostReactionRecord $left, PostReactionRecord $right): int {
            if ($left->createdAt !== $right->createdAt) {
                return $left->createdAt <=> $right->createdAt;
            }

            return $left->recordId <=> $right->recordId;
        });

        return $records;
    }

    /**
     * @param list<PostReactionRecord> $records
     * @param array<string, true> $approvedIdentityIds
     * @return array{tags:list<string>,resolution:array{state:?string,set_at:?string,set_by:?string},post_score_total:int,approved_flag_count:int,claimed_post_score_total:int,verified_post_score_total:int,claimed_approved_flag_count:int,verified_approved_flag_count:int,is_hidden:int,hidden_reason:?string}
     */
    private function derivePostReactionState(string $postId, string $authorLabel, array $records, array $approvedIdentityIds, ?string $cutoffAt, bool $verifiedEnabled): array
    {
        $tags = [];
        $scoreTotal = 0;
        $approvedFlaggers = [];
        $countedApprovedScoredTags = [];
        $verifiedScoreTotal = 0;
        $verifiedFlaggers = [];
        $countedVerifiedScoredTags = [];
        $eligible = [];

        foreach ($records as $record) {
            if ($record->postId !== $postId) {
                continue;
            }

            $recordCountsVerified = null;
            foreach ($record->tags as $tag) {
                $tags[$tag] = true;

                if ($record->authorIdentityId === null || !isset($approvedIdentityIds[$record->authorIdentityId])) {
                    continue;
                }

                $recordCountsVerified ??= VerifiedAttribution::counts($this->repositoryRoot, $cutoffAt, CanonicalPathResolver::postReaction($record->recordId), $record->authorIdentityId, $record->createdAt);
                if ($tag === 'flag') {
                    $approvedFlaggers[$record->authorIdentityId] = true;
                    $eligible[$record->authorIdentityId]['flag'] ??= SignalEligibility::CLAIMED;
                    if ($recordCountsVerified) {
                        $verifiedFlaggers[$record->authorIdentityId] = true;
                        $eligible[$record->authorIdentityId]['flag'] = SignalEligibility::VERIFIED;
                    }
                }

                if (!TagScore::isScoredTag($tag)) {
                    continue;
                }

                $dedupeKey = $record->authorIdentityId . ':' . $tag;
                if ($recordCountsVerified && !isset($countedVerifiedScoredTags[$dedupeKey])) {
                    $countedVerifiedScoredTags[$dedupeKey] = true;
                    $verifiedScoreTotal += TagScore::scoreValueForTag($tag);
                    $eligible[$record->authorIdentityId][$tag] = SignalEligibility::VERIFIED;
                }
                if (isset($countedApprovedScoredTags[$dedupeKey])) {
                    continue;
                }

                $countedApprovedScoredTags[$dedupeKey] = true;
                $scoreTotal += TagScore::scoreValueForTag($tag);
                $eligible[$record->authorIdentityId][$tag] ??= SignalEligibility::CLAIMED;
            }
        }

        $tagList = array_keys($tags);
        sort($tagList);
        $claimedFlagCount = count($approvedFlaggers);
        $verifiedFlagCount = count($verifiedFlaggers);
        $approvedFlagCount = $verifiedEnabled ? $verifiedFlagCount : $claimedFlagCount;
        $isHidden = $approvedFlagCount > 0 && $authorLabel === 'reply-agent';

        return [
            'tags' => $tagList,
            'resolution' => PostResolution::derive(array_filter($records, static fn (PostReactionRecord $r): bool => $r->postId === $postId), $approvedIdentityIds, \ForumRewrite\Support\Tagsets::forRepository($this->repositoryRoot)),
            'post_score_total' => $verifiedEnabled ? $verifiedScoreTotal : $scoreTotal,
            'approved_flag_count' => $approvedFlagCount,
            'claimed_post_score_total' => $scoreTotal,
            'verified_post_score_total' => $verifiedScoreTotal,
            'claimed_approved_flag_count' => $claimedFlagCount,
            'verified_approved_flag_count' => $verifiedFlagCount,
            'is_hidden' => $isHidden ? 1 : 0,
            'hidden_reason' => $isHidden ? 'approved_flagged_reply_agent' : null,
            'eligible' => $eligible,
        ];
    }

    /**
     * @param array{tags:list<string>,post_score_total:int,approved_flag_count:int,claimed_post_score_total:int,verified_post_score_total:int,claimed_approved_flag_count:int,verified_approved_flag_count:int,is_hidden:int,hidden_reason:?string} $state
     */
    private function updatePostReactions(PDO $pdo, string $postId, array $state): void
    {
        $stmt = $pdo->prepare(
            'UPDATE posts
             SET post_tags_json = :post_tags_json,
                 resolution_state = :resolution_state,
                 resolution_set_at = :resolution_set_at,
                 resolution_set_by = :resolution_set_by,
                 post_score_total = :post_score_total,
                 approved_flag_count = :approved_flag_count,
                 claimed_post_score_total = :claimed_post_score_total,
                 verified_post_score_total = :verified_post_score_total,
                 claimed_approved_flag_count = :claimed_approved_flag_count,
                 verified_approved_flag_count = :verified_approved_flag_count,
                 is_hidden = :is_hidden,
                 hidden_reason = :hidden_reason
             WHERE post_id = :post_id'
        );
        $stmt->execute([
            'post_tags_json' => json_encode($state['tags'], JSON_THROW_ON_ERROR),
            'resolution_state' => $state['resolution']['state'],
            'resolution_set_at' => $state['resolution']['set_at'],
            'resolution_set_by' => $state['resolution']['set_by'],
            'post_score_total' => $state['post_score_total'],
            'approved_flag_count' => $state['approved_flag_count'],
            'claimed_post_score_total' => $state['claimed_post_score_total'],
            'verified_post_score_total' => $state['verified_post_score_total'],
            'claimed_approved_flag_count' => $state['claimed_approved_flag_count'],
            'verified_approved_flag_count' => $state['verified_approved_flag_count'],
            'is_hidden' => $state['is_hidden'],
            'hidden_reason' => $state['hidden_reason'],
            'post_id' => $postId,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Incremental post-reaction update could not update target post.');
        }
    }

    /**
     * @param array{post_id:string,thread_id:string,board_tags_json:string} $post
     * @param list<PostReactionRecord> $records
     */
    private function refreshPostReactionActivity(PDO $pdo, array $post, array $records, string $commitSha): void
    {
        $delete = $pdo->prepare('DELETE FROM activity WHERE kind = :kind AND post_id = :post_id');
        $delete->execute([
            'kind' => 'post_reaction_add',
            'post_id' => $post['post_id'],
        ]);

        $insert = $pdo->prepare(
            'INSERT INTO activity (
                created_at, kind, record_family, action_key, post_id, thread_id, label, board_tags_json,
                author_identity_id, author_profile_slug, author_username_token, author_label, author_is_approved,
                source_path, source_commit_sha
             ) VALUES (
                :created_at, :kind, :record_family, :action_key, :post_id, :thread_id, :label, :board_tags_json,
                :author_identity_id, :author_profile_slug, :author_username_token, :author_label, :author_is_approved,
                :source_path, :source_commit_sha
             )'
        );

        foreach ($records as $record) {
            $sourcePath = CanonicalPathResolver::postReaction($record->recordId);
            $author = $this->resolveActivityAuthor($pdo, $record->authorIdentityId);
            $insert->execute([
                'created_at' => RecordReceipt::effectiveCreatedAt($this->repositoryRoot, $sourcePath, $record->createdAt),
                'kind' => 'post_reaction_add',
                'record_family' => 'post_reaction',
                'action_key' => $sourcePath,
                'post_id' => $post['post_id'],
                'thread_id' => $post['thread_id'],
                'label' => 'Tags added: ' . implode(', ', $record->tags),
                'board_tags_json' => $post['board_tags_json'],
                'author_identity_id' => $record->authorIdentityId,
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $sourcePath,
                'source_commit_sha' => $this->sourceCommitShaForPath($sourcePath),
            ]);
        }
    }

    /**
     * @return array<string, true>
     */
    private function loadApprovedIdentityIds(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT identity_id FROM profiles WHERE is_approved = 1')->fetchAll(PDO::FETCH_COLUMN);

        return array_fill_keys(array_map(static fn (mixed $value): string => (string) $value, $rows), true);
    }

    /**
     * @return array{score:int,vote_count:int}
     */
    private function loadRootImportedSeed(string $threadId): array
    {
        $repository = new CanonicalRecordRepository($this->repositoryRoot);
        if ((\ForumRewrite\Canonical\AcceptedRemoval::read($this->repositoryRoot, $threadId)['operation'] ?? null) === 'delete') {
            // A deleted root's placeholder carries no imported seed, as in a rebuild.
            return ['score' => 0, 'vote_count' => 0];
        }
        $post = $repository->loadPost(CanonicalPathResolver::post($threadId));

        return [
            'score' => $post->importedScoreSeed ?? 0,
            'vote_count' => $post->importedVoteCountSeed ?? 0,
        ];
    }

    /**
     * @param list<ThreadLabelRecord> $records
     * @param array<string, true> $approvedIdentityIds
     * @return array{labels:list<string>,score_total:int,verified_score_total:int,vote_count:int,activity_events:list<array{created_at:string,author_identity_id:?string,labels_added:list<string>,source_path:string}>}
     */
    private function deriveThreadLabelState(string $threadId, array $records, array $approvedIdentityIds, int $seedScore, int $seedVoteCount, ?string $cutoffAt): array
    {
        $labels = [];
        $scoreTotal = $seedScore;
        $verifiedScoreTotal = $seedScore;
        $countedVerifiedScoredTags = [];
        $voteCount = $seedVoteCount;
        $countedApprovedScoredTags = [];
        $countedVoteTags = [];
        $activityEvents = [];
        $eligible = [];

        foreach ($records as $record) {
            if ($record->threadId !== $threadId) {
                continue;
            }

            $labelsAdded = [];
            $recordCountsVerified = null;
            foreach ($record->labels as $label) {
                if (!isset($labels[$label])) {
                    $labels[$label] = true;
                    $labelsAdded[] = $label;
                } elseif ($label === 'like') {
                    // Activity records contributions, even when the effective label already exists.
                    $labelsAdded[] = $label;
                }

                if ($record->authorIdentityId !== null && $this->countsThreadLabelTowardVoteTotal($label)) {
                    $voteDedupeKey = $this->threadVoteDedupeKey($record->authorIdentityId, $label);
                    if (!isset($countedVoteTags[$voteDedupeKey])) {
                        $countedVoteTags[$voteDedupeKey] = true;
                        $voteCount++;
                    }
                }

                if ($record->authorIdentityId === null
                    || !isset($approvedIdentityIds[$record->authorIdentityId])
                    || !$this->isScoredThreadLabel($label)) {
                    continue;
                }

                $dedupeKey = $this->threadVoteDedupeKey($record->authorIdentityId, $label);
                $recordCountsVerified ??= VerifiedAttribution::countsThreadLabel($this->repositoryRoot, $cutoffAt, $record);
                if ($recordCountsVerified && !isset($countedVerifiedScoredTags[$dedupeKey])) {
                    $countedVerifiedScoredTags[$dedupeKey] = true;
                    $verifiedScoreTotal += $this->threadLabelScoreValue($label);
                    $eligible[$record->authorIdentityId][$label] = SignalEligibility::VERIFIED;
                }
                if (isset($countedApprovedScoredTags[$dedupeKey])) {
                    continue;
                }

                $countedApprovedScoredTags[$dedupeKey] = true;
                $scoreTotal += $this->threadLabelScoreValue($label);
                $eligible[$record->authorIdentityId][$label] ??= SignalEligibility::CLAIMED;
            }

            if ($labelsAdded !== []) {
                sort($labelsAdded);
                $activityEvents[] = [
                    'created_at' => RecordReceipt::effectiveCreatedAt($this->repositoryRoot, CanonicalPathResolver::threadLabel($record->recordId), $record->createdAt),
                    'author_identity_id' => $record->authorIdentityId,
                    'labels_added' => $labelsAdded,
                    'source_path' => CanonicalPathResolver::threadLabel($record->recordId),
                ];
            }
        }

        $labelList = array_keys($labels);
        sort($labelList);

        return [
            'labels' => $labelList,
            'score_total' => $scoreTotal,
            'verified_score_total' => $verifiedScoreTotal,
            'vote_count' => $voteCount,
            'activity_events' => $activityEvents,
            'eligible' => $eligible,
        ];
    }

    /**
     * @param list<string> $labels
     */
    private function updateThreadLabels(PDO $pdo, string $threadId, array $labels, int $scoreTotal, int $verifiedScoreTotal, int $voteCount): void
    {
        $stmt = $pdo->prepare(
            'UPDATE threads
             SET thread_labels_json = :thread_labels_json,
                 score_total = :effective_score_total,
                 claimed_score_total = :score_total,
                 verified_score_total = :verified_score_total,
                 vote_count = :vote_count
             WHERE root_post_id = :thread_id'
        );
        $stmt->execute([
            'thread_labels_json' => json_encode($labels, JSON_THROW_ON_ERROR),
            'effective_score_total' => VerifiedAttribution::storedEnabled($pdo) ? $verifiedScoreTotal : $scoreTotal,
            'score_total' => $scoreTotal,
            'verified_score_total' => $verifiedScoreTotal,
            'vote_count' => $voteCount,
            'thread_id' => $threadId,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Incremental thread-label update could not update target thread.');
        }
    }

    /**
     * @param array{root_post_id:string,board_tags_json:string} $thread
     * @param list<array{created_at:string,author_identity_id:?string,labels_added:list<string>,source_path:string}> $activityEvents
     */
    /** @param array<string, ?string> $knownCommits source path => commit SHA already recorded, to skip `git log` */
    private function refreshThreadLabelActivity(PDO $pdo, array $thread, array $activityEvents, array $knownCommits = []): void
    {
        $delete = $pdo->prepare('DELETE FROM activity WHERE kind = :kind AND thread_id = :thread_id');
        $delete->execute([
            'kind' => 'thread_label_add',
            'thread_id' => $thread['root_post_id'],
        ]);

        $insert = $pdo->prepare(
            'INSERT INTO activity (
                created_at, kind, record_family, action_key, post_id, thread_id, label, board_tags_json,
                author_identity_id, author_profile_slug, author_username_token, author_label, author_is_approved,
                source_path, source_commit_sha
             ) VALUES (
                :created_at, :kind, :record_family, :action_key, :post_id, :thread_id, :label, :board_tags_json,
                :author_identity_id, :author_profile_slug, :author_username_token, :author_label, :author_is_approved,
                :source_path, :source_commit_sha
             )'
        );

        foreach ($activityEvents as $event) {
            $author = $this->resolveActivityAuthor($pdo, $event['author_identity_id']);
            $sourceCommit = array_key_exists($event['source_path'], $knownCommits) ? $knownCommits[$event['source_path']] : $this->sourceCommitShaForPath($event['source_path']);
            $insert->execute([
                'created_at' => $event['created_at'],
                'kind' => 'thread_label_add',
                'record_family' => 'thread_label',
                'action_key' => $event['source_path'],
                'post_id' => $thread['root_post_id'],
                'thread_id' => $thread['root_post_id'],
                'label' => 'Labels added: ' . implode(', ', $event['labels_added']),
                'board_tags_json' => $thread['board_tags_json'],
                'author_identity_id' => $event['author_identity_id'],
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $event['source_path'],
                'source_commit_sha' => $sourceCommit !== null && preg_match('/^[a-f0-9]{40}$/', $sourceCommit) === 1 ? $sourceCommit : null,
            ]);
        }
    }

    /**
     * @return array{author_profile_slug:?string,author_username_token:?string,author_label:string,author_is_approved:int}
     */
    private function resolveActivityAuthor(PDO $pdo, ?string $identityId): array
    {
        if ($identityId === null) {
            return [
                'author_profile_slug' => null,
                'author_username_token' => null,
                'author_label' => 'guest',
                'author_is_approved' => 0,
            ];
        }

        $stmt = $pdo->prepare(
            'SELECT profile_slug, username, username_token, COALESCE(is_approved, 0) AS is_approved
             FROM profiles WHERE identity_id = :identity_id'
        );
        $stmt->execute(['identity_id' => $identityId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return [
                'author_profile_slug' => null,
                'author_username_token' => null,
                'author_label' => $identityId,
                'author_is_approved' => 0,
            ];
        }

        return [
            'author_profile_slug' => $row['profile_slug'] !== null ? (string) $row['profile_slug'] : null,
            'author_username_token' => $row['username_token'] !== null ? (string) $row['username_token'] : null,
            'author_label' => (string) $row['username'],
            'author_is_approved' => (int) $row['is_approved'],
        ];
    }

    private function isHiddenBootstrapBoardTagsJson(string $boardTagsJson): bool
    {
        $boardTags = json_decode($boardTagsJson, true);
        if (!is_array($boardTags)) {
            return false;
        }

        return in_array(self::HIDDEN_BOOTSTRAP_TAG, $boardTags, true);
    }

    /**
     * @param array<string, float> $timings
     */
    private function measure(array &$timings, string $name, callable $callback): mixed
    {
        $startedAt = hrtime(true);
        try {
            return $callback();
        } finally {
            $timings[$name] = round((hrtime(true) - $startedAt) / 1000000, 1);
        }
    }
}
