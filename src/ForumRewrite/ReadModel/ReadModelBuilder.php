<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\CanonicalPathResolver;
use ForumRewrite\Canonical\PostReactionRecord;
use ForumRewrite\Canonical\PostRecord;
use ForumRewrite\Canonical\RecordReceipt;
use ForumRewrite\Canonical\PostRetractionRecord;
use ForumRewrite\Canonical\RetractedPosts;
use ForumRewrite\Canonical\ThreadLabelRecord;
use ForumRewrite\Canonical\ThreadSubjectRecord;
use ForumRewrite\Qdb\QdbVoteScoringPolicy;
use ForumRewrite\Security\SignatureCheckCache;
use ForumRewrite\SiteConfig;
use ForumRewrite\TagScore;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;

final class ReadModelBuilder
{
    private const HIDDEN_BOOTSTRAP_TAG = 'identity';
    /** @var array<string, float> */
    private array $timings = [];
    private int $invalidThreadLabelRecordCount = 0;
    private int $invalidPostReactionRecordCount = 0;
    private int $invalidThreadSubjectRecordCount = 0;
    /** @var array<int, array{created_at:string,thread_id:string,author_identity_id:?string,labels_added:list<string>,source_path:string,source_commit_sha:?string}> */
    private array $threadLabelActivityEvents = [];
    /** @var array<int, array{created_at:string,post_id:string,thread_id:string,author_identity_id:?string,tags:list<string>,board_tags_json:string,source_path:string,source_commit_sha:?string}> */
    private array $postReactionActivityEvents = [];
    /** @var list<array<string, string|null>> */
    private array $profileNameActivityEvents = [];
    /** @var array<string, ?string> */
    private array $sourceCommitShaByPath = [];
    private ?QdbVoteScoringPolicy $qdbVoteScoringPolicy = null;
    private ?string $attributionCutoff = null;
    private array $excludedPublicationPosts = [];

    /** Metadata keys a resumable build uses for its own progress; deleted before it finishes. */
    public const RESUME_KEY_PREFIX = 'resume_';
    private bool $resumable = false;
    /** @var array<string, true> */
    private array $finishedPhases = [];
    private ?PDO $pdo = null;
    /** @var array<string, mixed> values corpus phases pass on (posts, profiles, approval state…) */
    private array $corpus = [];
    private string $currentPhase = '';
    /** @var array<string, int> rows a loop's earlier attempt committed; its cursor never goes below */
    private array $writtenFloor = [];
    private static int $batchSize = 200;
    private ?float $deadline = null;
    private int $attempt = 1;
    private string $startingHead = '';
    private static ?\Closure $itemHookForTests = null;

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly CanonicalRecordRepository $canonicalRepository,
        private readonly string $rebuildReason = 'manual',
        private readonly ?\Closure $progressReporter = null,
        private readonly array $publicationExclusions = [],
    ) {
        SignatureCheckCache::useBeside($databasePath);
    }

    public function rebuild(): void
    {
        $databaseDir = dirname($this->databasePath);
        if (!is_dir($databaseDir)) {
            mkdir($databaseDir, 0777, true);
        }

        $pdo = new PDO('sqlite:' . $this->databasePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // The database file is downloadable; zero freed pages so a rebuild after a retraction
        // does not leave the retracted prose in the file's free list.
        $pdo->exec('PRAGMA secure_delete = ON');

        $this->timings = [];
        $this->invalidThreadLabelRecordCount = 0;
        $this->invalidPostReactionRecordCount = 0;
        $this->invalidThreadSubjectRecordCount = 0;
        $this->threadLabelActivityEvents = [];
        $this->postReactionActivityEvents = [];
        $this->profileNameActivityEvents = [];
        $this->sourceCommitShaByPath = [];
        $this->excludedPublicationPosts = $this->publicationExclusions;
        $this->pdo = $pdo;
        $this->corpus = [];
        $this->finishedPhases = $this->resumable ? $this->loadFinishedPhases($pdo) : [];
        $this->attempt = $this->resumable ? $this->previousAttempts($pdo) + 1 : 1;
        $this->startingHead = ($this->finishedPhases !== [] ? $this->resumeValue($pdo, 'head') : null)
            ?? ReadModelMetadata::repositoryHead($this->repositoryRoot);
        if ($this->resumable && $this->finishedPhases === []) {
            $this->scratch()->delete();
        }
        if ($this->finishedPhases !== []) {
            $this->reportProgress('Read model: resuming; already built: ' . implode(', ', array_keys($this->finishedPhases)) . '.');
            $this->restoreFromScratch();
        }
        if (!$this->resumable) {
            $pdo->beginTransaction();
        }
        try {
            $this->phase('create_schema', function () use ($pdo): void {
                $this->measure('drop_schema', fn (): mixed => $this->dropSchema($pdo));
                $this->measure('create_schema', fn (): mixed => $this->createSchema($pdo));
                if ($this->resumable) {
                    $pdo->prepare('INSERT INTO metadata (key, value) VALUES (:key, :value)')
                        ->execute(['key' => self::RESUME_KEY_PREFIX . 'head', 'value' => $this->startingHead]);
                }
            });
            $this->attributionCutoff = $this->measure('resolve_attribution_cutoff', fn (): ?string => VerifiedAttribution::resolveCutoff($this->repositoryRoot));

            // Corpus phases pass values to each other in memory; a resumable build also keeps
            // each phase's values in the scratch file so a later attempt can skip it.
            $this->corpusPhase('index_posts', fn (): array => ['posts' => $this->measure('index_posts', fn (): array => $this->indexPosts($pdo))]);
            $this->corpusPhase('index_profiles', fn (): array => ['profiles' => $this->measure('index_profiles', fn (): array => $this->indexProfiles($pdo))]);
            $this->corpusPhase('derive_approval_state', fn (): array => ['approvalState' => $this->measure('derive_approval_state', fn (): array => $this->deriveApprovalState($this->corpus['profiles'], $this->corpus['posts']))]);
            $this->corpusPhase('index_thread_labels', fn (): array => $this->none($this->measure('index_thread_labels', fn (): mixed => $this->indexThreadLabels($pdo, $this->corpus['approvalState']))));
            $this->corpusPhase('index_thread_subjects', fn (): array => $this->none($this->measure('index_thread_subjects', fn (): mixed => $this->indexThreadSubjects($pdo))));
            $this->corpusPhase('index_post_formats', fn (): array => $this->none($this->measure('index_post_formats', fn (): mixed => $this->indexPostFormats($pdo))));
            $this->corpusPhase('derive_post_attribution', fn (): array => ['postAttribution' => $this->measure('derive_post_attribution', fn (): array => $this->derivePostAttribution($this->corpus['posts']))]);
            $this->corpusPhase('derive_profile_counts', fn (): array => ['profileCounts' => $this->measure('derive_profile_counts', fn (): array => $this->deriveProfileCounts($this->corpus['profiles'], $this->corpus['posts'], $this->corpus['postAttribution']))]);
            $this->corpusPhase('link_post_authors', fn (): array => $this->none($this->measure('link_post_authors', fn (): mixed => $this->linkPostAuthors($pdo, $this->corpus['profiles'], $this->corpus['approvalState'], $this->corpus['profileCounts'], $this->corpus['postAttribution']))));
            $this->corpusPhase('index_post_reactions', fn (): array => $this->none($this->measure('index_post_reactions', fn (): mixed => $this->indexPostReactions($pdo, $this->corpus['approvalState']))));
            $this->corpusPhase('index_instance', fn (): array => $this->none($this->measure('index_instance', fn (): mixed => $this->indexInstance($pdo))));
            $this->corpusPhase('index_activity', fn (): array => $this->none($this->measure('index_activity', fn (): mixed => $this->indexActivity($pdo, $this->corpus['posts']))));
            // These source projections have all been written; do not retain
            // the corpus while building commit and signature evidence.
            $this->corpus = [];
            $this->threadLabelActivityEvents = [];
            $this->postReactionActivityEvents = [];
            $this->profileNameActivityEvents = [];
            $this->sourceCommitShaByPath = [];
            $this->phase('mark_activity_attribution', fn (): mixed => $this->measure('mark_activity_attribution', fn (): mixed => VerifiedAttribution::markActivity($pdo, $this->repositoryRoot, $this->attributionCutoff, false)));
            $this->phase('index_commits', fn (): mixed => $this->measure('index_commits', fn (): mixed => $this->indexCommits($pdo)));
            $this->phase('index_reaction_signatures', fn (): mixed => $this->measure('index_reaction_signatures', fn (): mixed => ReactionSignatureIndex::refresh($pdo, $this->repositoryRoot)));
            $this->phase('index_activity_evidence', fn (): mixed => $this->measure('index_activity_evidence', fn (): mixed => ActivityEvidenceIndex::refresh(
                $pdo,
                $this->repositoryRoot,
                $this->databasePath,
                fn (int $done, int $total) => $this->reportProgress("Read model: activity evidence ({$done}/{$total})."),
                // Rows still without evidence are the work left, so committing each batch is all
                // a resumed attempt needs.
                $this->resumable ? function (): void {
                    self::$itemHookForTests?->__invoke('activity_evidence');
                    $this->pdo->commit();
                    $this->pdo->beginTransaction();
                    $this->stopIfOutOfTime();
                } : null,
            )));
            $this->phase('finish', function () use ($pdo): void {
                \ForumRewrite\Security\KeyRetirement::apply($pdo, $this->repositoryRoot);
                if ($this->resumable) {
                    $this->reportPhaseTimes($pdo);
                    $pdo->exec("DELETE FROM metadata WHERE key LIKE '" . self::RESUME_KEY_PREFIX . "%'");
                }
                $this->measure('write_metadata', fn (): mixed => $this->writeMetadata($pdo));
                $this->measure('apply_verified_attribution', fn (): mixed => VerifiedAttribution::sync($pdo, $this->repositoryRoot, $this->attributionCutoff));
            }, final: true);
            if ($this->resumable) {
                $this->scratch()->delete();
            }
            if (!$this->resumable) {
                $this->measure('commit_read_model', fn (): bool => $pdo->commit());
            }
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        } finally {
            $this->pdo = null;
        }
    }

    /**
     * Build in resumable steps: each phase commits on its own and records itself in `metadata`,
     * so a build that was killed continues from its last finished phase. Only for a private
     * candidate file; a live database must not be left half-built.
     */
    public function resumable(): self
    {
        $this->resumable = true;
        return $this;
    }

    /**
     * Stop a resumable build at the first committed batch or phase after this time (from
     * microtime(true)), by throwing {@see ReadModelSliceEnded}. For page requests that advance a
     * rebuild a few seconds at a time when no worker can run it.
     */
    public function stopAfter(?float $deadline): self
    {
        $this->deadline = $deadline;
        return $this;
    }

    private function outOfTime(): bool
    {
        return $this->deadline !== null && microtime(true) >= $this->deadline;
    }

    private function stopIfOutOfTime(): void
    {
        if ($this->resumable && $this->outOfTime()) {
            $this->reportProgress('Read model: slice ended; the next request continues.');
            throw new ReadModelSliceEnded('The rebuild slice ended; call again to continue.');
        }
    }

    /** Prefix of the progress lines that list a resumable build's phase times, for the Deploy page. */
    public const PHASE_TIMES_PREFIX = 'Read model: phase times:';

    private function resumeValue(PDO $pdo, string $name): ?string
    {
        $query = $pdo->prepare('SELECT value FROM metadata WHERE key = :key');
        $query->execute(['key' => self::RESUME_KEY_PREFIX . $name]);
        $value = $query->fetchColumn();

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function previousAttempts(PDO $pdo): int
    {
        if ($this->finishedPhases === []) {
            return 0;
        }
        $query = $pdo->prepare('SELECT value FROM metadata WHERE key = :key');
        $query->execute(['key' => self::RESUME_KEY_PREFIX . 'attempt']);

        return (int) ($query->fetchColumn() ?: 0);
    }

    /**
     * Reports how long each phase took, and which attempt finished it, in progress lines of at
     * most 300 characters (the task queue's limit): "index_posts 1.2 s (attempt 2), …".
     */
    private function reportPhaseTimes(PDO $pdo): void
    {
        $query = $pdo->prepare('SELECT key, value FROM metadata WHERE key LIKE :prefix ORDER BY rowid');
        $query->execute(['prefix' => self::RESUME_KEY_PREFIX . 'time:%']);
        $parts = [];
        foreach ($query->fetchAll(PDO::FETCH_KEY_PAIR) as $key => $value) {
            [$milliseconds, $attempt] = array_pad(explode('|', (string) $value), 2, '1');
            $parts[] = substr((string) $key, strlen(self::RESUME_KEY_PREFIX . 'time:')) . ' '
                . number_format((int) $milliseconds / 1000, 1, '.', '') . ' s' . ($attempt === '1' ? '' : " (attempt {$attempt})");
        }
        $line = '';
        foreach ($parts as $part) {
            if ($line !== '' && strlen(self::PHASE_TIMES_PREFIX . ' ' . $line . ', ' . $part) > 290) {
                $this->reportProgress(self::PHASE_TIMES_PREFIX . ' ' . $line);
                $line = '';
            }
            $line .= ($line === '' ? '' : ', ') . $part;
        }
        if ($line !== '') {
            $this->reportProgress(self::PHASE_TIMES_PREFIX . ' ' . $line);
        }
    }

    /** @return array<string, true> phases a previous attempt finished, from the file's metadata */
    private function loadFinishedPhases(PDO $pdo): array
    {
        $exists = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'metadata'")->fetchColumn();
        if ($exists === false) {
            return [];
        }
        $query = $pdo->prepare('SELECT key FROM metadata WHERE key LIKE :prefix');
        $query->execute(['prefix' => self::RESUME_KEY_PREFIX . 'phase:%']);
        $phases = [];
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $key) {
            $phases[substr((string) $key, strlen(self::RESUME_KEY_PREFIX . 'phase:'))] = true;
        }

        return $phases;
    }

    private function phase(string $name, \Closure $work, bool $final = false): void
    {
        $this->currentPhase = $name;
        if (!$this->resumable) {
            $work();
            return;
        }
        if (isset($this->finishedPhases[$name])) {
            $this->reportProgress("Read model: {$name} already built; skipped.");
            return;
        }
        $this->pdo->beginTransaction();
        $startedAt = hrtime(true);
        $work();
        if (!$final) {
            $insert = $this->pdo->prepare('INSERT OR REPLACE INTO metadata (key, value) VALUES (:key, :value)');
            $insert->execute(['key' => self::RESUME_KEY_PREFIX . 'phase:' . $name, 'value' => gmdate('c')]);
            // This attempt's time for the phase; an earlier, killed attempt's share isn't counted.
            $insert->execute(['key' => self::RESUME_KEY_PREFIX . 'time:' . $name, 'value' => round((hrtime(true) - $startedAt) / 1e6) . '|' . $this->attempt]);
            $insert->execute(['key' => self::RESUME_KEY_PREFIX . 'attempt', 'value' => (string) $this->attempt]);
        }
        $this->pdo->commit();
        $this->finishedPhases[$name] = true;
        if (!$final) {
            $this->stopIfOutOfTime();
        }
    }

    /**
     * A corpus phase: its returned values join the in-memory corpus for later phases, and a
     * resumable build saves them with the builder's running state before committing.
     *
     * @param \Closure():array<string, mixed> $work
     */
    private function corpusPhase(string $name, \Closure $work): void
    {
        $this->phase($name, function () use ($name, $work): void {
            $values = $work();
            $this->corpus = array_merge($this->corpus, $values);
            if ($this->resumable) {
                $this->scratch()->append($name, $values, $this->runningState());
            }
        });
    }

    /**
     * Parses each item through $parse, reusing results an earlier attempt at this phase saved.
     * A resumable build saves results every batch, so a killed parse loses at most one batch.
     * $parse must be a pure function of its item: results are replayed, not side effects.
     *
     * @param array<int|string, mixed> $items
     * @param \Closure(mixed, int|string):mixed $parse
     * @return array<int|string, mixed> results keyed like $items
     */
    private function parsedInBatches(string $loop, array $items, \Closure $parse): array
    {
        $key = 'parse:' . $this->currentPhase . ':' . $loop;
        $saved = $this->resumable ? $this->scratch()->batches($key) : [];
        if ($saved !== []) {
            $this->reportProgress('Read model: ' . str_replace('_', ' ', $loop) . ': reusing ' . count($saved) . ' parsed in an earlier attempt.');
        }
        $results = [];
        $pending = [];
        foreach ($this->progressItems($loop, $items) as $itemKey => $item) {
            if (array_key_exists($itemKey, $saved)) {
                $results[$itemKey] = $saved[$itemKey];
                continue;
            }
            $results[$itemKey] = $pending[$itemKey] = $parse($item, $itemKey);
            self::$itemHookForTests?->__invoke($loop);
            if ($this->resumable && (count($pending) >= self::$batchSize || $this->outOfTime())) {
                $this->scratch()->appendBatch($key, $pending);
                $pending = [];
                $this->stopIfOutOfTime();
            }
        }
        if ($this->resumable && $pending !== []) {
            $this->scratch()->appendBatch($key, $pending);
        }

        return $results;
    }

    /**
     * Rows an earlier attempt at this phase already committed in $loop: the loop still runs
     * over them (later rows depend on running totals) but must not write them again.
     */
    private function writtenBefore(string $loop): int
    {
        if (!$this->resumable) {
            return 0;
        }
        $query = $this->pdo->prepare('SELECT value FROM metadata WHERE key = :key');
        $query->execute(['key' => $this->cursorKey($loop)]);
        $written = (int) ($query->fetchColumn() ?: 0);
        $this->writtenFloor[$loop] = $written;
        if ($written > 0) {
            $this->reportProgress('Read model: ' . str_replace('_', ' ', $loop) . ": {$written} rows written in an earlier attempt.");
        }

        return $written;
    }

    /** After row $count of $loop: commit every batch, with the count, so a kill loses one batch at most. */
    private function wroteRows(string $loop, int $count): void
    {
        self::$itemHookForTests?->__invoke($loop);
        if (!$this->resumable || $count <= ($this->writtenFloor[$loop] ?? 0) || ($count % self::$batchSize !== 0 && !$this->outOfTime())) {
            return;
        }
        $this->pdo->prepare('INSERT OR REPLACE INTO metadata (key, value) VALUES (:key, :value)')
            ->execute(['key' => $this->cursorKey($loop), 'value' => (string) $count]);
        $this->pdo->commit();
        $this->pdo->beginTransaction();
        $this->stopIfOutOfTime();
    }

    private function cursorKey(string $loop): string
    {
        return self::RESUME_KEY_PREFIX . 'cursor:' . $this->currentPhase . ':' . $loop;
    }

    /** Called after each parsed item and written row, so tests can stop a build mid-batch. */
    public static function useItemHookForTests(?\Closure $hook): void
    {
        self::$itemHookForTests = $hook;
    }

    /** Rows per committed batch in a resumable build; small in tests so batches are exercised. */
    public static function useBatchSizeForTests(int $size): void
    {
        self::$batchSize = max(1, $size);
    }

    /**
     * A value computed in one blocking call, kept in the scratch file so a later attempt at
     * the same phase (or the next page-request slice) doesn't compute it again.
     */
    private function rememberedValue(string $name, \Closure $compute): mixed
    {
        if (!$this->resumable) {
            return $compute();
        }
        $key = 'value:' . $this->currentPhase . ':' . $name;
        $saved = $this->scratch()->batches($key);
        if (array_key_exists('value', $saved)) {
            return $saved['value'];
        }
        $value = $compute();
        $this->scratch()->appendBatch($key, ['value' => $value]);
        $this->stopIfOutOfTime();

        return $value;
    }

    /** @return array<string, mixed> for a phase that leaves nothing but rows and running state */
    private function none(mixed $result): array
    {
        return [];
    }

    private function scratch(): ReadModelResumeScratch
    {
        return new ReadModelResumeScratch($this->databasePath . '.resume');
    }

    /** Corpus phases, in order; each saves a scratch entry before its commit. */
    private const CORPUS_PHASES = [
        'index_posts', 'index_profiles', 'derive_approval_state', 'index_thread_labels', 'index_thread_subjects',
        'index_post_formats', 'derive_post_attribution', 'derive_profile_counts', 'link_post_authors',
        'index_post_reactions', 'index_instance', 'index_activity',
    ];

    /**
     * Loads what finished corpus phases saved. When the scratch file lost an entry for one
     * (deleted, or cut short), the file can't be continued, so the build starts over.
     */
    private function restoreFromScratch(): void
    {
        $saved = $this->scratch()->load($this->finishedPhases);
        $missing = array_diff(array_keys(array_intersect_key($this->finishedPhases, array_flip(self::CORPUS_PHASES))), array_keys($saved['phases']));
        if ($missing !== []) {
            $this->reportProgress('Read model: saved values missing for ' . implode(', ', $missing) . '; starting this file over.');
            $this->finishedPhases = [];
            $this->attempt = 1;
            $this->scratch()->delete();
            return;
        }
        $this->corpus = isset($this->finishedPhases['index_activity']) ? [] : $saved['values'];
        foreach ($saved['state'] ?? [] as $name => $value) {
            $this->{$name} = $value;
        }
    }

    /** Builder fields corpus phases add to and later phases read; saved after every corpus phase. */
    private function runningState(): array
    {
        return [
            'invalidThreadLabelRecordCount' => $this->invalidThreadLabelRecordCount,
            'invalidPostReactionRecordCount' => $this->invalidPostReactionRecordCount,
            'invalidThreadSubjectRecordCount' => $this->invalidThreadSubjectRecordCount,
            'threadLabelActivityEvents' => $this->threadLabelActivityEvents,
            'postReactionActivityEvents' => $this->postReactionActivityEvents,
            'profileNameActivityEvents' => $this->profileNameActivityEvents,
            'sourceCommitShaByPath' => $this->sourceCommitShaByPath,
        ];
    }

    /**
     * @return array<string, float>
     */
    public function timings(): array
    {
        return $this->timings;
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
     * Drop every table the schema defines, before createSchema() recreates them,
     * so an in-place rebuild over an existing database does not collide.
     *
     * The table list is derived from ReadModelSchema::statements() rather than
     * hand-maintained: previously this method held a hardcoded DROP list that had
     * to be kept in sync with the CREATE TABLE statements by hand, and a forgotten
     * entry caused in-place rebuilds to fail with "table <name> already exists"
     * (this bit the viewer_tags addition). Deriving it means adding a table to the
     * schema automatically drops it on rebuild. Indexes need no DROP — dropping a
     * table drops its indexes. No read-model table declares a foreign key, so drop
     * order is immaterial.
     */
    private function dropSchema(PDO $pdo): void
    {
        foreach (ReadModelSchema::tableNames() as $table) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $table);
        }
    }

    private function createSchema(PDO $pdo): void
    {
        foreach (ReadModelSchema::statements() as $statement) {
            $pdo->exec($statement);
        }
    }

    /**
     * @return array<int, array{post_id:string,created_at:string,thread_id:string,parent_id:?string,subject:?string,body:string,board_tags_json:string,thread_type:?string,author_identity_id:?string,source_path:string,source_commit_sha:?string,sequence_number:int}>
     */
    private function indexPosts(PDO $pdo): array
    {
        $insertPost = $pdo->prepare(
            'INSERT INTO posts (post_id, created_at, thread_id, parent_id, subject, body, board_tags_json, thread_type, agent_response_json, body_format, theme, author_identity_id, retracted_at, retraction_class, retraction_attribution, ported_from, ported_author, ported_created_at, ported_by, author_label, sequence_number)
             VALUES (:post_id, :created_at, :thread_id, :parent_id, :subject, :body, :board_tags_json, :thread_type, :agent_response_json, :body_format, :theme, :author_identity_id, :retracted_at, :retraction_class, :retraction_attribution, :ported_from, :ported_author, :ported_created_at, :ported_by, :author_label, :sequence_number)'
        );
        $insertThread = $pdo->prepare(
            'INSERT INTO threads (root_post_id, root_post_created_at, last_activity_at, subject, body_preview, reply_count, last_post_id, board_tags_json, thread_labels_json, score_total, vote_count, event_date, event_location, event_link, event_time, event_end_date, event_when, event_end_time, retracted_at, retraction_class, retraction_attribution)
             VALUES (:root_post_id, :root_post_created_at, :last_activity_at, :subject, :body_preview, :reply_count, :last_post_id, :board_tags_json, :thread_labels_json, :score_total, :vote_count, :event_date, :event_location, :event_link, :event_time, :event_end_date, :event_when, :event_end_time, :retracted_at, :retraction_class, :retraction_attribution)'
        );

        $removals = \ForumRewrite\Canonical\AcceptedRemoval::all($this->repositoryRoot);
        $retractions = $this->loadPostRetractions();
        $paths = $this->findRelativePaths('records/posts');
        $parsedPosts = [];
        $this->measure('resolve_legacy_post_creation_times', fn () => $this->canonicalRepository->preloadLegacyPostCreatedAts($paths));
        $this->measure('resolve_post_source_commits', fn () => $this->preloadSourceCommitShas($paths, 'records/posts'));

        $parsed = $this->parsedInBatches('parsing_post_records', $paths, function (string $relativePath, int $index) use ($removals, $retractions): ?array {
            $record = $this->canonicalRepository->loadPost($relativePath);
            if (($removals[$record->postId]['operation'] ?? null) === 'delete') return null;
            $threadId = $record->threadId ?? $record->postId;
            // An author retraction suppresses prose at index time so no later ingest path can restore it.
            $retractedAt = $this->retractionTimestampFor($record, $retractions);
            $isRetracted = $retractedAt !== null;
            return [
                'post_id' => $record->postId,
                'created_at' => RecordReceipt::effectiveCreatedAt($this->repositoryRoot, $relativePath, $record->createdAt),
                'thread_id' => $threadId,
                'parent_id' => $record->parentId,
                'subject' => $isRetracted ? null : $record->subject,
                'body' => $isRetracted ? '' : $record->body,
                'retracted_at' => $retractedAt,
                'retraction_class' => $isRetracted ? $retractions[$record->postId]->classification : null,
                'retraction_attribution' => $isRetracted ? ($retractions[$record->postId]->attribution ?? $retractions[$record->postId]->classification) : null,
                'board_tags_json' => json_encode($record->boardTags, JSON_THROW_ON_ERROR),
                'thread_type' => $record->threadType,
                'agent_response_json' => $record->agentResponse === null ? null : json_encode($record->agentResponse, JSON_THROW_ON_ERROR),
                'body_format' => $record->bodyFormat,
                'theme' => $isRetracted ? null : $record->theme,
                'author_identity_id' => $record->authorIdentityId,
                'imported_score_seed' => $record->importedScoreSeed,
                'imported_vote_count_seed' => $record->importedVoteCountSeed,
                'event_date' => $isRetracted ? null : $record->eventDate,
                'event_location' => $isRetracted ? null : $record->eventLocation,
                'event_link' => $isRetracted ? null : $record->eventLink,
                'event_time' => $isRetracted ? null : $record->eventTime,
                'event_end_date' => $isRetracted ? null : $record->eventEndDate,
                'event_when' => $isRetracted ? null : $record->eventWhen,
                'event_end_time' => $isRetracted ? null : $record->eventEndTime,
                'author_label' => (!$isRetracted ? $record->ported?->authorLabel() : null) ?? 'guest',
            ] + \ForumRewrite\Canonical\PortedSource::columns($isRetracted ? null : $record->ported) + [
                'source_path' => $relativePath,
                'source_commit_sha' => $this->sourceCommitShaForPath($relativePath),
                'source_order' => $index + 1,
            ];
        });
        $parsedPosts = array_values(array_filter($parsed, static fn (?array $post): bool => $post !== null));
        unset($parsed);

        foreach ($removals as $id => $removal) {
            if ($removal['operation'] !== 'delete') continue;
            $meta = $removal['post'];
            // Keep the placeholder where its file sorted, so deleting a reply does not move it
            // in its thread (and matches the targeted update in IncrementalReadModelUpdater).
            $originalPath = \ForumRewrite\Canonical\CanonicalPathResolver::postCandidates($id)[0];
            $low = 0; $high = count($paths);
            while ($low < $high) { $mid = intdiv($low + $high, 2); if (strcmp($paths[$mid], $originalPath) < 0) $low = $mid + 1; else $high = $mid; }
            $parsedPosts[] = [
                'post_id' => $id, 'created_at' => $meta['created_at'], 'thread_id' => $meta['thread_id'],
                'parent_id' => $meta['parent_id'], 'subject' => null, 'body' => '',
                'retracted_at' => $removal['accepted_at'], 'retraction_class' => $removal['classification'] ?? 'operator', 'retraction_attribution' => $removal['attribution'] ?? 'operator',
                'board_tags_json' => '[]', 'thread_type' => $meta['thread_type'] ?? null, 'agent_response_json' => null, 'body_format' => null, 'theme' => null,
                'author_identity_id' => $meta['author_identity_id'], 'imported_score_seed' => 0, 'imported_vote_count_seed' => 0,
                'event_date' => null, 'event_location' => null, 'event_link' => null, 'event_time' => null, 'event_end_date' => null, 'event_when' => null, 'event_end_time' => null,
                'source_path' => isset($removal['signed_request']) ? \ForumRewrite\Canonical\AcceptedRetraction::path($id) : \ForumRewrite\Canonical\LabelRemoval::path($id), 'source_commit_sha' => null, 'source_order' => $low + 0.5,
            ];
        }

        if ($this->excludedPublicationPosts !== []) {
            $parsedPosts = PublicationPostFilter::apply($parsedPosts, $this->excludedPublicationPosts);
        }

        $this->measure('sort_posts', function () use (&$parsedPosts): void {
            usort($parsedPosts, static function (array $left, array $right): int {
                if ($left['thread_id'] !== $right['thread_id']) {
                    return $left['thread_id'] <=> $right['thread_id'];
                }

                $leftIsRoot = $left['post_id'] === $left['thread_id'];
                $rightIsRoot = $right['post_id'] === $right['thread_id'];
                if ($leftIsRoot !== $rightIsRoot) {
                    return $leftIsRoot ? -1 : 1;
                }

                return $left['source_order'] <=> $right['source_order'];
            });
        });

        // Peak memory is the post corpus, so keep one copy of it: move each post out of
        // $parsedPosts before changing it, keep only the fields later phases read, and
        // write each thread summary as soon as its thread ends (posts are sorted by
        // thread). qdb's tens of thousands of single-post threads exhausted 128 MB.
        $posts = [];
        $summary = null;
        $written = $this->writtenBefore('writing_post_records');
        foreach ($this->progressItems('writing_post_records', array_keys($parsedPosts)) as $index) {
            $post = $parsedPosts[$index];
            unset($parsedPosts[$index]);
            $post['sequence_number'] = $index + 1;
            $write = $index >= $written;
            $write && $insertPost->execute([
                'post_id' => $post['post_id'],
                'created_at' => $post['created_at'],
                'thread_id' => $post['thread_id'],
                'parent_id' => $post['parent_id'],
                'subject' => $post['subject'],
                'body' => $post['body'],
                'board_tags_json' => $post['board_tags_json'],
                'thread_type' => $post['thread_type'],
                'agent_response_json' => $post['agent_response_json'],
                'body_format' => $post['body_format'],
                'theme' => $post['theme'],
                'author_identity_id' => $post['author_identity_id'],
                'retracted_at' => $post['retracted_at'],
                'retraction_class' => $post['retraction_class'],
                'retraction_attribution' => $post['retraction_attribution'],
                'ported_from' => $post['ported_from'] ?? null,
                'ported_author' => $post['ported_author'] ?? null,
                'ported_created_at' => $post['ported_created_at'] ?? null,
                'ported_by' => $post['ported_by'] ?? null,
                'author_label' => $post['author_label'] ?? 'guest',
                'sequence_number' => $post['sequence_number'],
            ]);

            if ($summary !== null && $summary['root_post_id'] !== $post['thread_id']) {
                $write && $insertThread->execute($summary);
                $summary = null;
            }
            if ($summary === null) {
                $summary = [
                    'root_post_id' => $post['thread_id'],
                    'root_post_created_at' => $post['created_at'],
                    'last_activity_at' => $post['created_at'],
                    'subject' => $post['subject'],
                    'body_preview' => $this->preview(\ForumRewrite\Support\PostText::plainPreview($post['body'], $post['body_format'])),
                    'reply_count' => 0,
                    'last_post_id' => $post['post_id'],
                    'board_tags_json' => $post['board_tags_json'],
                    'thread_labels_json' => '[]',
                    'score_total' => $post['imported_score_seed'] ?? 0,
                    'vote_count' => $post['imported_vote_count_seed'] ?? 0,
                    'event_date' => $post['event_date'],
                    'event_location' => $post['event_location'],
                    'event_link' => $post['event_link'],
                    'event_time' => $post['event_time'],
                    'event_end_date' => $post['event_end_date'],
                    'event_when' => $post['event_when'],
                    'event_end_time' => $post['event_end_time'],
                    'retracted_at' => $post['retracted_at'],
                    'retraction_class' => $post['retraction_class'],
                    'retraction_attribution' => $post['retraction_attribution'],
                ];
            }
            if ($post['post_id'] !== $post['thread_id']) {
                $summary['reply_count']++;
            }
            if ($post['created_at'] > $summary['last_activity_at']) {
                $summary['last_activity_at'] = $post['created_at'];
            }
            $summary['last_post_id'] = $post['post_id'];

            $posts[] = [
                'post_id' => $post['post_id'],
                'created_at' => $post['created_at'],
                'thread_id' => $post['thread_id'],
                'parent_id' => $post['parent_id'],
                'subject' => $post['subject'],
                'body' => $post['body'],
                'body_format' => $post['body_format'],
                'board_tags_json' => $post['board_tags_json'],
                'thread_type' => $post['thread_type'],
                'author_identity_id' => $post['author_identity_id'],
                'author_label' => $post['author_label'] ?? 'guest',
                'retracted_at' => $post['retracted_at'],
                'source_path' => $post['source_path'],
                'source_commit_sha' => $post['source_commit_sha'],
                'sequence_number' => $post['sequence_number'],
            ];
            $write && $this->wroteRows('writing_post_records', $index + 1);
        }
        if ($summary !== null) {
            $insertThread->execute($summary);
        }

        return $posts;
    }

    /**
     * @return array<string, PostRetractionRecord>
     */
    private function loadPostRetractions(): array
    {
        // Only accepted shared-format receipts grant deletion; old suppression records are unsupported.
        return [];
    }

    /**
     * See RetractedPosts::applies() for when a retraction takes effect.
     *
     * @param array<string, PostRetractionRecord> $retractions
     */
    private function retractionTimestampFor(PostRecord $post, array $retractions): ?string
    {
        $retraction = $retractions[$post->postId] ?? null;

        return RetractedPosts::applies($post, $retraction) ? $retraction->createdAt : null;
    }

    /**
     * @param array<string, array{approved_by_identity_id:?string,approved_by_profile_slug:?string,approved_by_label:?string}> $approvalState
     */
    private function indexThreadLabels(PDO $pdo, array $approvalState): void
    {
        $knownRootThreads = [];
        $seedScoreByThread = [];
        $seedVoteCountByThread = [];
        foreach ($pdo->query('SELECT root_post_id, score_total, vote_count FROM threads') as $row) {
            $rootPostId = (string) $row['root_post_id'];
            $knownRootThreads[$rootPostId] = true;
            $seedScoreByThread[$rootPostId] = (int) $row['score_total'];
            $seedVoteCountByThread[$rootPostId] = (int) $row['vote_count'];
        }
        $records = [];
        $viewerTagRows = [];
        $labelFiles = [];

        $inactive = $this->rememberedValue('inactive_labels', fn (): array => $this->measure('resolve_inactive_labels', fn (): array => \ForumRewrite\Canonical\LabelOwnership::inactive($this->repositoryRoot)));
        $paths = $this->findRelativePaths('records/thread-labels');
        $parsed = $this->parsedInBatches('parsing_thread_label_records', $paths, function (string $relativePath): ThreadLabelRecord|false {
            try {
                return $this->canonicalRepository->loadThreadLabel($relativePath);
            } catch (CanonicalRecordParseException) {
                return false;
            }
        });
        foreach ($parsed as $index => $record) {
            $relativePath = $paths[$index];
            if ($record === false) {
                $this->invalidThreadLabelRecordCount++;
                continue;
            }
            // Every parsed file, active or not: delete-record finds a thread's labels here.
            $labelFiles[$relativePath] = $record->threadId;
            // viewer_tags mirrors ViewerTagLookup::threadTags()'s file scan, which applies
            // no inactive/publication exclusion: project every loaded record's labels.
            if ($record->authorIdentityId !== null) {
                foreach ($record->labels as $label) {
                    $viewerTagRows[] = ['thread-labels', $record->threadId, $record->authorIdentityId, $label];
                }
            }
            if (isset($this->excludedPublicationPosts[$record->sourcePostId ?? ''])) continue;
            if (!isset($inactive[$record->recordId])) $records[] = $record;
        }
        unset($parsed);
        $this->writeViewerTags($pdo, $viewerTagRows);
        \ForumRewrite\ReadModel\ThreadLabelFileIndex::write($pdo, $labelFiles);

        $this->measure('sort_thread_labels', function () use (&$records): void {
            usort($records, static function (ThreadLabelRecord $left, ThreadLabelRecord $right): int {
                if ($left->createdAt !== $right->createdAt) {
                    return $left->createdAt <=> $right->createdAt;
                }

                return $left->recordId <=> $right->recordId;
            });
        });

        $this->measure('resolve_thread_label_source_commits', fn () => $this->preloadSourceCommitShas(
            array_map(static fn (ThreadLabelRecord $record): string => CanonicalPathResolver::threadLabel($record->recordId), $records),
            'records/thread-labels',
        ));

        $labelsByThread = [];
        $scoreByThread = [];
        $countedApprovedScoredTagsByThread = [];
        $verifiedScoreByThread = [];
        $countedVerifiedScoredTagsByThread = [];
        $voteCountByThread = [];
        $countedVoteTagsByThread = [];
        $eligibleByThread = [];
        foreach ($this->progressItems('deriving_thread_label_records', $records) as $record) {
            if (!isset($knownRootThreads[$record->threadId])) {
                $this->invalidThreadLabelRecordCount++;
                continue;
            }

            $labelsByThread[$record->threadId] ??= [];
            $scoreByThread[$record->threadId] ??= $seedScoreByThread[$record->threadId] ?? 0;
            $countedApprovedScoredTagsByThread[$record->threadId] ??= [];
            $verifiedScoreByThread[$record->threadId] ??= $seedScoreByThread[$record->threadId] ?? 0;
            $countedVerifiedScoredTagsByThread[$record->threadId] ??= [];
            $recordCountsVerified = null;
            $voteCountByThread[$record->threadId] ??= $seedVoteCountByThread[$record->threadId] ?? 0;
            $countedVoteTagsByThread[$record->threadId] ??= [];
            $labelsAdded = [];
            foreach ($record->labels as $label) {
                if (!isset($labelsByThread[$record->threadId][$label])) {
                    $labelsByThread[$record->threadId][$label] = true;
                    $labelsAdded[] = $label;
                } elseif ($label === 'like') {
                    // Activity records contributions, even when the effective label already exists.
                    $labelsAdded[] = $label;
                }

                if ($record->authorIdentityId !== null && $this->countsThreadLabelTowardVoteTotal($label)) {
                    $voteDedupeKey = $this->threadVoteDedupeKey($record->authorIdentityId, $label);
                    if (!isset($countedVoteTagsByThread[$record->threadId][$voteDedupeKey])) {
                        $countedVoteTagsByThread[$record->threadId][$voteDedupeKey] = true;
                        $voteCountByThread[$record->threadId]++;
                    }
                }

                if ($record->authorIdentityId === null || !isset($approvalState[$record->authorIdentityId]) || !$this->isScoredThreadLabel($label)) {
                    continue;
                }

                $dedupeKey = $this->threadVoteDedupeKey($record->authorIdentityId, $label);
                $recordCountsVerified ??= VerifiedAttribution::countsThreadLabel($this->repositoryRoot, $this->attributionCutoff, $record);
                if ($recordCountsVerified && !isset($countedVerifiedScoredTagsByThread[$record->threadId][$dedupeKey])) {
                    $countedVerifiedScoredTagsByThread[$record->threadId][$dedupeKey] = true;
                    $verifiedScoreByThread[$record->threadId] += $this->threadLabelScoreValue($label);
                    $eligibleByThread[$record->threadId][$record->authorIdentityId][$label] = SignalEligibility::VERIFIED;
                }
                if (isset($countedApprovedScoredTagsByThread[$record->threadId][$dedupeKey])) {
                    continue;
                }

                $countedApprovedScoredTagsByThread[$record->threadId][$dedupeKey] = true;
                $scoreByThread[$record->threadId] += $this->threadLabelScoreValue($label);
                $eligibleByThread[$record->threadId][$record->authorIdentityId][$label] ??= SignalEligibility::CLAIMED;
            }

            if ($labelsAdded !== []) {
                sort($labelsAdded);
                $this->threadLabelActivityEvents[] = [
                    'created_at' => RecordReceipt::effectiveCreatedAt($this->repositoryRoot, CanonicalPathResolver::threadLabel($record->recordId), $record->createdAt),
                    'thread_id' => $record->threadId,
                    'author_identity_id' => $record->authorIdentityId,
                    'labels_added' => $labelsAdded,
                    'source_path' => CanonicalPathResolver::threadLabel($record->recordId),
                    'source_commit_sha' => $this->sourceCommitShaForPath(CanonicalPathResolver::threadLabel($record->recordId)),
                ];
            }
        }

        $updateThread = $pdo->prepare(
            'UPDATE threads
             SET thread_labels_json = :thread_labels_json,
                 score_total = :score_total,
                 claimed_score_total = :score_total,
                 verified_score_total = :verified_score_total,
                 vote_count = :vote_count
             WHERE root_post_id = :root_post_id'
        );

        $written = $this->writtenBefore('writing_thread_labels');
        $count = 0;
        foreach ($this->progressItems('writing_thread_labels', $knownRootThreads) as $threadId => $_present) {
            if ($count++ < $written) continue;
            $this->wroteRows('writing_thread_labels', $count - 1);
            $labels = array_keys($labelsByThread[$threadId] ?? []);
            sort($labels);
            $updateThread->execute([
                'thread_labels_json' => json_encode($labels, JSON_THROW_ON_ERROR),
                'score_total' => $scoreByThread[$threadId] ?? ($seedScoreByThread[$threadId] ?? 0),
                'verified_score_total' => $verifiedScoreByThread[$threadId] ?? ($seedScoreByThread[$threadId] ?? 0),
                'vote_count' => $voteCountByThread[$threadId] ?? ($seedVoteCountByThread[$threadId] ?? 0),
                'root_post_id' => $threadId,
            ]);
        }
        $this->measure('write_thread_label_eligibility', fn () => SignalEligibility::apply($pdo, 'thread-labels', $eligibleByThread));
    }

    /** Later post-format records override the format each post was written with. */
    private function indexPostFormats(PDO $pdo): void
    {
        $records = [];
        foreach ($this->findRelativePaths('records/post-formats') as $relativePath) {
            if (!str_ends_with($relativePath, '.txt')) {
                continue;
            }
            try {
                $records[] = $this->canonicalRepository->loadPostFormat($relativePath);
            } catch (CanonicalRecordParseException) {
                continue;
            }
        }
        PostFormatChanges::apply($pdo, PostFormatChanges::latestByPost($records));
    }

    private function indexThreadSubjects(PDO $pdo): void
    {
        $rootThreadRows = $pdo->query('SELECT root_post_id, subject, retracted_at FROM threads')->fetchAll();
        $knownRootThreads = [];
        $currentSubjectByThread = [];
        $retractedThreads = [];
        foreach ($rootThreadRows as $row) {
            $rootPostId = (string) $row['root_post_id'];
            $knownRootThreads[$rootPostId] = true;
            $currentSubjectByThread[$rootPostId] = $row['subject'];
            if ($row['retracted_at'] !== null) {
                $retractedThreads[$rootPostId] = true;
            }
        }

        $recordsByThread = [];
        $paths = $this->findRelativePaths('records/thread-subjects');
        foreach ($this->progressItems('parsing_thread_subject_records', $paths) as $index => $relativePath) {
            try {
                $record = $this->canonicalRepository->loadThreadSubject($relativePath);
            } catch (CanonicalRecordParseException) {
                $this->invalidThreadSubjectRecordCount++;
                continue;
            }
            if (!isset($knownRootThreads[$record->threadId])) {
                $this->invalidThreadSubjectRecordCount++;
                continue;
            }
            if (isset($retractedThreads[$record->threadId])) {
                continue;
            }
            $recordsByThread[$record->threadId][] = $record;
        }

        if ($recordsByThread === []) {
            return;
        }

        $updateThread = $pdo->prepare('UPDATE threads SET subject = :subject, subject_author_identity_id = :author WHERE root_post_id = :root_post_id');
        $updatePost = $pdo->prepare('UPDATE posts SET subject = :subject WHERE post_id = :post_id');
        foreach ($this->progressItems('deriving_thread_subject_records', $recordsByThread) as $threadId => $records) {
            $rootSubject = $currentSubjectByThread[$threadId];
            $resolved = ThreadSubjectState::resolve(
                $rootSubject,
                ThreadSubjectState::sort($records),
                fn (ThreadSubjectRecord $record): bool => ThreadSubjectState::sourceActive($this->repositoryRoot, $pdo, $record),
            );
            if ($resolved['subject'] === $rootSubject && $resolved['author'] === null) {
                continue;
            }
            $updateThread->execute(['subject' => $resolved['subject'], 'author' => $resolved['author'], 'root_post_id' => $threadId]);
            $updatePost->execute(['subject' => $resolved['subject'], 'post_id' => $threadId]);
        }
    }

    /**
     * @param array<string, array{approved_by_identity_id:?string,approved_by_profile_slug:?string,approved_by_label:?string}> $approvalState
     */
    private function indexPostReactions(PDO $pdo, array $approvalState): void
    {
        $knownPosts = [];
        foreach ($pdo->query('SELECT post_id, thread_id, author_label, board_tags_json FROM posts') as $row) {
            $knownPosts[(string) $row['post_id']] = [
                'thread_id' => (string) $row['thread_id'],
                'author_label' => (string) $row['author_label'],
                'board_tags_json' => (string) $row['board_tags_json'],
            ];
        }

        $records = [];
        $viewerTagRows = [];
        $paths = $this->findRelativePaths('records/post-reactions');
        $parsed = $this->parsedInBatches('parsing_post_reaction_records', $paths, function (string $relativePath): PostReactionRecord|false {
            try {
                return $this->canonicalRepository->loadPostReaction($relativePath);
            } catch (CanonicalRecordParseException) {
                return false;
            }
        });
        foreach ($parsed as $record) {
            if ($record === false) {
                $this->invalidPostReactionRecordCount++;
                continue;
            }
            $records[] = $record;
            // viewer_tags mirrors ViewerTagLookup::postTags()'s file scan over every loaded record.
            if ($record->authorIdentityId !== null) {
                foreach ($record->tags as $tag) {
                    $viewerTagRows[] = ['post-reactions', $record->postId, $record->authorIdentityId, $tag];
                }
            }
        }
        unset($parsed);
        $this->writeViewerTags($pdo, $viewerTagRows);

        $this->measure('sort_post_reactions', function () use (&$records): void {
            usort($records, static function (PostReactionRecord $left, PostReactionRecord $right): int {
                if ($left->createdAt !== $right->createdAt) {
                    return $left->createdAt <=> $right->createdAt;
                }

                return $left->recordId <=> $right->recordId;
            });
        });

        $this->measure('resolve_post_reaction_source_commits', fn () => $this->preloadSourceCommitShas(
            array_map(static fn (PostReactionRecord $record): string => CanonicalPathResolver::postReaction($record->recordId), $records),
            'records/post-reactions',
        ));

        $tagsByPost = [];
        $scoreByPost = [];
        $flaggersByPost = [];
        $countedApprovedScoredTagsByPost = [];
        $verifiedScoreByPost = [];
        $verifiedFlaggersByPost = [];
        $countedVerifiedScoredTagsByPost = [];
        $eligibleByPost = [];
        $reactionRecordsByPost = [];
        foreach ($this->progressItems('deriving_post_reaction_records', $records) as $record) {
            if (!isset($knownPosts[$record->postId])) {
                continue;
            }
            $reactionRecordsByPost[$record->postId][] = $record;

            $this->postReactionActivityEvents[] = [
                'created_at' => RecordReceipt::effectiveCreatedAt($this->repositoryRoot, CanonicalPathResolver::postReaction($record->recordId), $record->createdAt),
                'post_id' => $record->postId,
                'thread_id' => $knownPosts[$record->postId]['thread_id'],
                'author_identity_id' => $record->authorIdentityId,
                'tags' => $record->tags,
                'board_tags_json' => $knownPosts[$record->postId]['board_tags_json'],
                'source_path' => CanonicalPathResolver::postReaction($record->recordId),
                'source_commit_sha' => $this->sourceCommitShaForPath(CanonicalPathResolver::postReaction($record->recordId)),
            ];

            $tagsByPost[$record->postId] ??= [];
            $scoreByPost[$record->postId] ??= 0;
            $flaggersByPost[$record->postId] ??= [];
            $countedApprovedScoredTagsByPost[$record->postId] ??= [];
            $verifiedScoreByPost[$record->postId] ??= 0;
            $verifiedFlaggersByPost[$record->postId] ??= [];
            $countedVerifiedScoredTagsByPost[$record->postId] ??= [];
            $recordCountsVerified = null;
            foreach ($record->tags as $tag) {
                $tagsByPost[$record->postId][$tag] = true;

                if ($record->authorIdentityId === null || !isset($approvalState[$record->authorIdentityId])) {
                    continue;
                }

                $recordCountsVerified ??= VerifiedAttribution::counts($this->repositoryRoot, $this->attributionCutoff, CanonicalPathResolver::postReaction($record->recordId), $record->authorIdentityId, $record->createdAt);
                if ($tag === 'flag') {
                    $flaggersByPost[$record->postId][$record->authorIdentityId] = true;
                    $eligibleByPost[$record->postId][$record->authorIdentityId]['flag'] ??= SignalEligibility::CLAIMED;
                    if ($recordCountsVerified) {
                        $verifiedFlaggersByPost[$record->postId][$record->authorIdentityId] = true;
                        $eligibleByPost[$record->postId][$record->authorIdentityId]['flag'] = SignalEligibility::VERIFIED;
                    }
                }

                if (!TagScore::isScoredTag($tag)) {
                    continue;
                }

                $dedupeKey = $record->authorIdentityId . ':' . $tag;
                if ($recordCountsVerified && !isset($countedVerifiedScoredTagsByPost[$record->postId][$dedupeKey])) {
                    $countedVerifiedScoredTagsByPost[$record->postId][$dedupeKey] = true;
                    $verifiedScoreByPost[$record->postId] += TagScore::scoreValueForTag($tag);
                    $eligibleByPost[$record->postId][$record->authorIdentityId][$tag] = SignalEligibility::VERIFIED;
                }
                if (isset($countedApprovedScoredTagsByPost[$record->postId][$dedupeKey])) {
                    continue;
                }

                $countedApprovedScoredTagsByPost[$record->postId][$dedupeKey] = true;
                $scoreByPost[$record->postId] += TagScore::scoreValueForTag($tag);
                $eligibleByPost[$record->postId][$record->authorIdentityId][$tag] ??= SignalEligibility::CLAIMED;
            }
        }
        $this->measure('write_post_reaction_eligibility', fn () => SignalEligibility::apply($pdo, 'post-reactions', $eligibleByPost));

        $updatePost = $pdo->prepare(
            'UPDATE posts
             SET post_tags_json = :post_tags_json,
                 resolution_state = :resolution_state,
                 resolution_set_at = :resolution_set_at,
                 resolution_set_by = :resolution_set_by,
                 post_score_total = :post_score_total,
                 approved_flag_count = :approved_flag_count,
                 claimed_post_score_total = :post_score_total,
                 verified_post_score_total = :verified_post_score_total,
                 claimed_approved_flag_count = :approved_flag_count,
                 verified_approved_flag_count = :verified_approved_flag_count,
                 is_hidden = :is_hidden,
                 hidden_reason = :hidden_reason
             WHERE post_id = :post_id'
        );

        $written = $this->writtenBefore('writing_post_reactions');
        $count = 0;
        foreach ($this->progressItems('writing_post_reactions', $knownPosts) as $postId => $post) {
            if ($count++ < $written) continue;
            $this->wroteRows('writing_post_reactions', $count - 1);
            $tags = array_keys($tagsByPost[$postId] ?? []);
            sort($tags);
            $approvedFlagCount = count($flaggersByPost[$postId] ?? []);
            $isHidden = $approvedFlagCount > 0 && $post['author_label'] === 'reply-agent';
            $resolution = PostResolution::derive($reactionRecordsByPost[$postId] ?? [], $approvalState, \ForumRewrite\Support\Tagsets::forRepository($this->repositoryRoot));
            $updatePost->execute([
                'post_tags_json' => json_encode($tags, JSON_THROW_ON_ERROR),
                'resolution_state' => $resolution['state'],
                'resolution_set_at' => $resolution['set_at'],
                'resolution_set_by' => $resolution['set_by'],
                'post_score_total' => $scoreByPost[$postId] ?? 0,
                'approved_flag_count' => $approvedFlagCount,
                'verified_post_score_total' => $verifiedScoreByPost[$postId] ?? 0,
                'verified_approved_flag_count' => count($verifiedFlaggersByPost[$postId] ?? []),
                'is_hidden' => $isHidden ? 1 : 0,
                'hidden_reason' => $isHidden ? 'approved_flagged_reply_agent' : null,
                'post_id' => $postId,
            ]);
        }
    }

    /**
     * Insert projected viewer-tag rows (record_family, target_id, author_identity_id, tag).
     * INSERT OR IGNORE dedupes repeat (identity, target, tag) across multiple records,
     * matching the set semantics of the file-scan lookups.
     *
     * @param list<array{0:string,1:string,2:string,3:string}> $rows
     */
    private function writeViewerTags(PDO $pdo, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $insert = $pdo->prepare(
            'INSERT OR IGNORE INTO viewer_tags (record_family, target_id, author_identity_id, tag)
             VALUES (:record_family, :target_id, :author_identity_id, :tag)'
        );
        foreach ($rows as [$recordFamily, $targetId, $authorIdentityId, $tag]) {
            $insert->execute([
                'record_family' => $recordFamily,
                'target_id' => $targetId,
                'author_identity_id' => $authorIdentityId,
                'tag' => $tag,
            ]);
        }
    }

    /**
     * @return array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}>
     */
    private function indexProfiles(PDO $pdo): array
    {
        $insertProfile = $pdo->prepare(
            'INSERT INTO profiles (
                identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint,
                bootstrap_post_id, bootstrap_thread_id, public_key, bootstrap_username_token, has_name_history
             ) VALUES (
                :identity_id, :profile_slug, :username, :username_token, :fallback_label, :signer_fingerprint,
                :bootstrap_post_id, :bootstrap_thread_id, :public_key, :bootstrap_username_token, :has_name_history
             )'
        );
        $insertUsernameRoute = $pdo->prepare(
            'INSERT INTO username_routes (username_token, identity_id) VALUES (:username_token, :identity_id)'
        );

        $paths = $this->findRelativePaths('records/identity');
        $nameHistory = ProfileNames::history($this->repositoryRoot);
        $profiles = [];
        $claimedUsernameTokens = [];
        foreach ($this->progressItems('parsing_identity_records', $paths) as $index => $relativePath) {
            $identity = $this->canonicalRepository->loadIdentity($relativePath);
            $publicKeyPath = 'records/public-keys/openpgp-' . $identity->signerFingerprint . '.asc';
            if (!is_file($this->repositoryRoot . '/' . $publicKeyPath)) {
                $publicKeyPath = 'records/public-keys/openpgp-' . strtolower($identity->signerFingerprint) . '.asc';
            }

            $publicKey = $this->canonicalRepository->loadPublicKey($publicKeyPath);
            $bootstrapUsername = $identity->username !== '' ? $identity->username : 'guest';
            $previousUsername = $bootstrapUsername;
            foreach ($nameHistory[$identity->identityId] ?? [] as $nameRecord) {
                $namePath = 'records/profile-names/' . $nameRecord['Record-ID'] . '.txt';
                $this->profileNameActivityEvents[] = [
                    'created_at' => $nameRecord['Created-At'],
                    'identity_id' => $identity->identityId,
                    'previous_username' => $previousUsername,
                    'username' => $nameRecord['Username'],
                    'source_path' => $namePath,
                    'source_commit_sha' => $this->sourceCommitShaForPath($namePath),
                ];
                $previousUsername = $nameRecord['Username'];
            }
            $username = $previousUsername;
            $usernameToken = strtolower($username);
            $fallbackLabel = $username . '-' . substr(strtolower($identity->signerFingerprint), 0, 8);
            $profile = [
                'identity_id' => $identity->identityId,
                'profile_slug' => $identity->identitySlug(),
                'username' => $username,
                'username_token' => $usernameToken,
                'fallback_label' => $fallbackLabel,
                'signer_fingerprint' => $identity->signerFingerprint,
                'bootstrap_post_id' => $identity->bootstrapByPost,
                'bootstrap_thread_id' => $identity->bootstrapByThread,
                'public_key' => $publicKey->armoredKey,
                'bootstrap_username_token' => strtolower($bootstrapUsername),
                'has_name_history' => isset($nameHistory[$identity->identityId]) ? 1 : 0,
            ];

            $insertProfile->execute($profile);
            if (!isset($claimedUsernameTokens[$usernameToken])) {
                $insertUsernameRoute->execute([
                    'username_token' => $usernameToken,
                    'identity_id' => $identity->identityId,
                ]);
                $claimedUsernameTokens[$usernameToken] = true;
            }

            $profiles[$identity->identityId] = [
                'identity_id' => $identity->identityId,
                'profile_slug' => $identity->identitySlug(),
                'username' => $username,
                'username_token' => $usernameToken,
                'bootstrap_post_id' => $identity->bootstrapByPost,
                'bootstrap_thread_id' => $identity->bootstrapByThread,
            ];
        }

        return $profiles;
    }

    /**
     * @param array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}> $profiles
     * @param array<string, array{approved_by_identity_id:?string,approved_by_profile_slug:?string,approved_by_label:?string}> $approvalState
     * @param array<string, array{post_count:int,thread_count:int}> $profileCounts
     */
    private function linkPostAuthors(PDO $pdo, array $profiles, array $approvalState, array $profileCounts, array $postAttribution): void
    {
        $markUnverified = $pdo->prepare('UPDATE posts SET attribution_verified = 0 WHERE post_id = ?');
        foreach (array_keys(array_filter($postAttribution, static fn (bool $verified): bool => !$verified)) as $postId) {
            $markUnverified->execute([$postId]);
        }
        $updatePost = $pdo->prepare(
            'UPDATE posts
             SET author_identity_id = :author_identity_id, author_profile_slug = :author_profile_slug, author_label = :author_label
             WHERE post_id = :bootstrap_post_id OR author_identity_id = :author_identity_id'
        );
        $updateProfileCounts = $pdo->prepare(
            'UPDATE profiles
             SET is_approved = :is_approved,
                 approved_by_identity_id = :approved_by_identity_id,
                 approved_by_profile_slug = :approved_by_profile_slug,
                 approved_by_label = :approved_by_label,
                 post_count = :post_count,
                 thread_count = :thread_count,
                 claimed_post_count = :post_count,
                 claimed_thread_count = :thread_count,
                 verified_post_count = :verified_post_count,
                 verified_thread_count = :verified_thread_count
             WHERE identity_id = :identity_id'
        );

        foreach ($this->progressItems('linking_author_profiles', $profiles) as $profile) {
            $updatePost->execute([
                'author_identity_id' => $profile['identity_id'],
                'author_profile_slug' => $profile['profile_slug'],
                'author_label' => $profile['username'],
                'bootstrap_post_id' => $profile['bootstrap_post_id'],
            ]);

            $counts = $profileCounts[$profile['identity_id']] ?? ['post_count' => 0, 'thread_count' => 0, 'verified_post_count' => 0, 'verified_thread_count' => 0];
            $approval = $approvalState[$profile['identity_id']] ?? [
                'approved_by_identity_id' => null,
                'approved_by_profile_slug' => null,
                'approved_by_label' => null,
            ];
            $updateProfileCounts->execute([
                'is_approved' => isset($approvalState[$profile['identity_id']]) ? 1 : 0,
                'approved_by_identity_id' => $approval['approved_by_identity_id'],
                'approved_by_profile_slug' => $approval['approved_by_profile_slug'],
                'approved_by_label' => $approval['approved_by_label'],
                'post_count' => $counts['post_count'],
                'thread_count' => $counts['thread_count'],
                'verified_post_count' => $counts['verified_post_count'],
                'verified_thread_count' => $counts['verified_thread_count'],
                'identity_id' => $profile['identity_id'],
            ]);
        }
    }

    private function indexInstance(PDO $pdo): void
    {
        $instance = $this->canonicalRepository->loadInstancePublic('records/instance/public.txt');
        $stmt = $pdo->prepare(
            'INSERT INTO instance_public (
                singleton, instance_name, admin_name, admin_contact, retention_policy, install_date, body
             ) VALUES (
                1, :instance_name, :admin_name, :admin_contact, :retention_policy, :install_date, :body
             )'
        );
        $stmt->execute([
            'instance_name' => $instance->headers['Instance-Name'],
            'admin_name' => $instance->headers['Admin-Name'],
            'admin_contact' => $instance->headers['Admin-Contact'],
            'retention_policy' => $instance->headers['Retention-Policy'],
            'install_date' => $instance->headers['Install-Date'],
            'body' => $instance->body,
        ]);
    }

    /**
     * @param array<int, array{post_id:string,created_at:string,thread_id:string,parent_id:?string,subject:?string,body:string,board_tags_json:string,thread_type:?string,author_identity_id:?string,source_path:string,source_commit_sha:?string,sequence_number:int}> $posts
     */
    private function indexActivity(PDO $pdo, array $posts): void
    {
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
        // One cursor across every loop below: they insert into activity in a fixed order.
        $written = $this->writtenBefore('writing_activity');
        $rows = 0;
        $insertActivity = function (array $row) use ($stmt, $written, &$rows): void {
            if ($rows++ >= $written) {
                $stmt->execute($row);
                $this->wroteRows('writing_activity', $rows);
            }
        };
        $postsById = [];

        foreach ($this->progressItems('writing_post_activity', $posts) as $post) {
            $postsById[$post['post_id']] = $post;
            $author = $this->resolveActivityAuthor($pdo, $post['author_identity_id']);
            $recordFamily = $this->activityRecordFamilyForPost($post);
            $kind = match ($recordFamily) {
                'identity_bootstrap' => 'identity_bootstrap',
                'approval' => 'approval',
                'identity' => 'identity',
                'invitation' => 'invitation',
                default => $post['post_id'] === $post['thread_id'] ? 'thread' : 'reply',
            };
            $label = $this->activityLabelForPost($post);
            $receipt = in_array($kind, ['approval', 'invitation'], true)
                ? \ForumRewrite\Security\ApprovalAcceptance::read($this->repositoryRoot, $post['source_path']) : null;
            $insertActivity([
                'created_at' => $receipt['accepted_at'] ?? $post['created_at'],
                'kind' => $kind,
                'record_family' => $recordFamily,
                'action_key' => $post['source_path'],
                'post_id' => $post['post_id'],
                'thread_id' => $post['thread_id'],
                'label' => $label,
                'board_tags_json' => $post['board_tags_json'],
                'author_identity_id' => $post['author_identity_id'],
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $post['source_path'],
                'source_commit_sha' => $post['source_commit_sha'],
            ]);
        }

        foreach ($this->progressItems('writing_thread_label_activity', $this->threadLabelActivityEvents) as $event) {
            $thread = $postsById[$event['thread_id']] ?? null;
            if ($thread === null) {
                continue;
            }

            $author = $this->resolveActivityAuthor($pdo, $event['author_identity_id']);
            $insertActivity([
                'created_at' => $event['created_at'],
                'kind' => 'thread_label_add',
                'record_family' => 'thread_label',
                'action_key' => $event['source_path'],
                'post_id' => $event['thread_id'],
                'thread_id' => $event['thread_id'],
                'label' => 'Labels added: ' . implode(', ', $event['labels_added']),
                'board_tags_json' => $thread['board_tags_json'],
                'author_identity_id' => $event['author_identity_id'],
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $event['source_path'],
                'source_commit_sha' => $event['source_commit_sha'],
            ]);
        }

        foreach ($this->progressItems('writing_post_reaction_activity', $this->postReactionActivityEvents) as $event) {
            $author = $this->resolveActivityAuthor($pdo, $event['author_identity_id']);
            $insertActivity([
                'created_at' => $event['created_at'],
                'kind' => 'post_reaction_add',
                'record_family' => 'post_reaction',
                'action_key' => $event['source_path'],
                'post_id' => $event['post_id'],
                'thread_id' => $event['thread_id'],
                'label' => 'Tags added: ' . implode(', ', $event['tags']),
                'board_tags_json' => $event['board_tags_json'],
                'author_identity_id' => $event['author_identity_id'],
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $event['source_path'],
                'source_commit_sha' => $event['source_commit_sha'],
            ]);
        }

        foreach ($this->progressItems('writing_profile_name_activity', $this->profileNameActivityEvents) as $event) {
            $author = $this->resolveActivityAuthor($pdo, $event['identity_id']);
            $insertActivity([
                'created_at' => $event['created_at'],
                'kind' => 'profile_name_change',
                'record_family' => 'profile_name',
                'action_key' => $event['source_path'],
                'post_id' => null,
                'thread_id' => null,
                'label' => 'Changed username from ' . $event['previous_username'] . ' to ' . $event['username'],
                'board_tags_json' => '["identity","profile-name"]',
                'author_identity_id' => $event['identity_id'],
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $event['source_path'],
                'source_commit_sha' => $event['source_commit_sha'],
            ]);
        }

        $signedFeatureFlagEvents = $this->measure('derive_signed_flag_activity', fn () => $this->featureFlagChangeActivityEvents());
        $signedCommitShas = [];
        foreach ($this->progressItems('writing_signed_flag_activity', $signedFeatureFlagEvents) as $event) {
            $signedCommitShas[$event['source_commit_sha']] = true;
            $author = $this->resolveActivityAuthor($pdo, $event['operator_identity_id']);
            $insertActivity([
                'created_at' => $event['created_at'],
                'kind' => 'site_feature_flag',
                'record_family' => 'instance_feature_flags',
                'action_key' => $event['source_path'] . '@' . $event['source_commit_sha'],
                'post_id' => null,
                'thread_id' => null,
                'label' => 'Set feature flag ' . $event['flag_key'] . '=' . ($event['value'] ? 'true' : 'false'),
                'board_tags_json' => '["site"]',
                'author_identity_id' => $event['operator_identity_id'],
                'author_profile_slug' => $author['author_profile_slug'],
                'author_username_token' => $author['author_username_token'],
                'author_label' => $author['author_label'],
                'author_is_approved' => $author['author_is_approved'],
                'source_path' => $event['source_path'],
                'source_commit_sha' => $event['source_commit_sha'],
            ]);
        }

        foreach ($this->progressItems('writing_legacy_flag_activity', $this->measure('read_legacy_flag_activity', fn () => $this->featureFlagActivityEvents($signedCommitShas))) as $event) {
            $insertActivity([
                'created_at' => $event['created_at'],
                'kind' => 'site_feature_flag',
                'record_family' => 'instance_feature_flags',
                'action_key' => CanonicalPathResolver::featureFlags() . '@' . $event['source_commit_sha'],
                'post_id' => null,
                'thread_id' => null,
                'label' => $event['label'],
                'board_tags_json' => '["site"]',
                'author_identity_id' => null,
                'author_profile_slug' => null,
                'author_username_token' => null,
                'author_label' => 'site configuration',
                'author_is_approved' => 1,
                'source_path' => CanonicalPathResolver::featureFlags(),
                'source_commit_sha' => $event['source_commit_sha'],
            ]);
        }
    }

    /**
     * Populates the `commits` table from a single `git log` invocation
     * (not one call per commit - the per-commit `git diff-tree` cost this
     * app already pays elsewhere is exactly what this table exists to
     * avoid paying at request time). Uses `\x1f` (unit separator) to split
     * fields (retaining the legacy parser contract), and `--raw` for
     * tree-change counts, without computing unused line stats.
     * Commits without a diff (including default merge output) retain zero counts.
     */
    private function indexCommits(PDO $pdo): void
    {
        if (!is_dir($this->repositoryRoot . '/.git')) return;
        $insert = $pdo->prepare(
            'INSERT INTO commits (sha, author_name, author_email, committed_at, subject, file_count)
             VALUES (:sha, :author_name, :author_email, :committed_at, :subject, :file_count)'
        );
        $this->measure('read_commit_history', function () use ($insert): void {
            $this->measure('processing_commit_history_lines', function () use ($insert): void {
                $written = $this->writtenBefore('writing_commits');
                $rows = 0;
                foreach ((new CommitHistoryReader())->rows($this->repositoryRoot) as $row) {
                    if ($rows++ >= $written) {
                        $insert->execute($row);
                        $this->wroteRows('writing_commits', $rows);
                    }
                }
            });
        });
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

    /**
     * @param array{board_tags_json:string} $post
     */
    private function activityRecordFamilyForPost(array $post): string
    {
        $boardTags = json_decode($post['board_tags_json'], true);
        if (!is_array($boardTags) || !in_array('identity', $boardTags, true)) {
            return 'post';
        }

        if (in_array('invitation', $boardTags, true)) {
            return 'invitation';
        }

        if (in_array('internal', $boardTags, true)) {
            return 'identity_bootstrap';
        }

        if (in_array('approval', $boardTags, true)) {
            return 'approval';
        }

        return 'identity';
    }

    /** @param array{subject:?string,body:string,board_tags_json:string} $post */
    private function activityLabelForPost(array $post): string
    {
        if (($post['retracted_at'] ?? null) !== null) {
            return 'Deleted post';
        }

        $boardTags = json_decode($post['board_tags_json'], true);
        if (is_array($boardTags) && in_array('invitation', $boardTags, true)
            && preg_match('/^Invitation-Action: (issue|revoke|redeem)$/m', $post['body'], $action)
            && preg_match('/^Verification-Hash: (sha256:[a-f0-9]{64})$/m', $post['body'], $hash)) {
            return 'Invitation ' . $action[1] . ': ' . $hash[1];
        }

        return $post['subject'] ?? $this->preview(\ForumRewrite\Support\PostText::plainPreview($post['body'], $post['body_format'] ?? null));
    }

    private function writeMetadata(PDO $pdo): void
    {
        $stmt = $pdo->prepare('INSERT INTO metadata (key, value) VALUES (:key, :value)');
        $metadata = array_merge(ReadModelMetadata::expectedSchemaIdentity(), [
            'repository_root' => $this->repositoryRoot,
            // The HEAD this build started from, not the HEAD now: a commit that landed during
            // the build isn't in it, so validation must see it as behind and build again.
            'repository_head' => $this->startingHead,
            'rebuilt_at' => gmdate('c'),
            'rebuild_reason' => $this->rebuildReason,
            'thread_label_invalid_count' => (string) $this->invalidThreadLabelRecordCount,
            'post_reaction_invalid_count' => (string) $this->invalidPostReactionRecordCount,
            'thread_subject_invalid_count' => (string) $this->invalidThreadSubjectRecordCount,
        ]);

        if ($metadata['repository_head'] === 'no-git') {
            $metadata['canonical_fingerprint'] = ReadModelMetadata::canonicalFingerprint($this->repositoryRoot);
        }

        foreach ($metadata as $key => $value) {
            $stmt->execute([
                'key' => $key,
                'value' => $value,
            ]);
        }
    }

    /**
     * @return string[]
     */
    private function findRelativePaths(string $relativeDirectory): array
    {
        $basePath = $this->repositoryRoot . '/' . $relativeDirectory;
        if (!is_dir($basePath)) {
            return [];
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basePath, FilesystemIterator::SKIP_DOTS)
        );
        $paths = [];
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }

            $relativePath = substr($item->getPathname(), strlen($this->repositoryRoot) + 1);
            if (!str_ends_with($relativePath, '.txt')) {
                continue;
            }

            $paths[] = $relativePath;
        }

        sort($paths);

        return $paths;
    }

    private function preview(string $body): string
    {
        $line = strtok($body, "\n");
        return $line === false ? '' : $line;
    }

    private function sourceCommitShaForPath(string $relativePath): ?string
    {
        if (array_key_exists($relativePath, $this->sourceCommitShaByPath)) {
            return $this->sourceCommitShaByPath[$relativePath];
        }

        if (!is_dir($this->repositoryRoot . '/.git')) {
            $this->sourceCommitShaByPath[$relativePath] = null;
            return null;
        }

        $command = sprintf(
            'git -C %s log -1 --format=%%H -- %s 2>/dev/null',
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($relativePath),
        );
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        $commitSha = trim((string) ($output[0] ?? ''));
        $this->sourceCommitShaByPath[$relativePath] = $exitCode === 0
            && preg_match('/^[A-Fa-f0-9]{40}$/', $commitSha) === 1
            ? $commitSha
            : null;

        return $this->sourceCommitShaByPath[$relativePath];
    }

    /**
     * Resolves the latest commit for every requested path with one Git history
     * walk. Calling `git log -1` once per post makes a large rebuild spend most
     * of its time starting Git processes rather than parsing canonical records.
     *
     * @param list<string> $relativePaths
     */
    private function preloadSourceCommitShas(array $relativePaths, string $pathspec): void
    {
        if ($relativePaths === [] || !is_dir($this->repositoryRoot . '/.git')) {
            return;
        }

        $unresolvedPaths = [];
        foreach ($relativePaths as $relativePath) {
            if (!array_key_exists($relativePath, $this->sourceCommitShaByPath)) {
                $unresolvedPaths[$relativePath] = true;
            }
        }

        if ($unresolvedPaths === []) {
            return;
        }
        // One blocking Git read that can't be split into batches: a resumable build keeps its
        // result so a later attempt (or page-request slice) doesn't read it again.
        $savedKey = 'source_history:' . $this->currentPhase . ':' . $pathspec . ':' . hash('sha256', implode("\n", array_keys($unresolvedPaths)));
        $saved = $this->resumable ? $this->scratch()->batches($savedKey) : [];
        if ($saved !== []) {
            unset($saved['']);
            $this->sourceCommitShaByPath = array_merge($this->sourceCommitShaByPath, $saved);
            return;
        }
        $before = $this->sourceCommitShaByPath;

        $command = sprintf(
            'git -C %s log %s --format=%%H --name-only -- %s 2>/dev/null',
            escapeshellarg($this->repositoryRoot),
            // Combined diffs include merge resolutions, but not paths unchanged
            // from a parent. Preserve the established post-history behavior.
            $pathspec === 'records/posts' ? '' : '-c',
            escapeshellarg($pathspec),
        );
        $output = [];
        $exitCode = 0;
        $this->measure('read_source_history', static function () use ($command, &$output, &$exitCode): bool {
            exec($command, $output, $exitCode);
            return $exitCode === 0;
        });

        if ($exitCode !== 0) {
            foreach (array_keys($unresolvedPaths) as $relativePath) {
                $this->sourceCommitShaByPath[$relativePath] = null;
            }

            return;
        }

        $commitSha = null;
        foreach ($output as $line) {
            if (preg_match('/^[A-Fa-f0-9]{40}$/', $line) === 1) {
                $commitSha = strtolower($line);
                continue;
            }

            if ($commitSha === null || !isset($unresolvedPaths[$line])) {
                continue;
            }

            $this->sourceCommitShaByPath[$line] = $commitSha;
            unset($unresolvedPaths[$line]);
        }

        foreach (array_keys($unresolvedPaths) as $relativePath) {
            $this->sourceCommitShaByPath[$relativePath] = null;
        }
        if ($this->resumable) {
            $this->scratch()->appendBatch($savedKey, array_diff_key($this->sourceCommitShaByPath, $before) ?: ['' => null]);
        }
    }

    /**
     * @param array<string, true> $excludedCommitShas
     * @return list<array{created_at:string,label:string,source_commit_sha:string}>
     */
    private function featureFlagActivityEvents(array $excludedCommitShas = []): array
    {
        $path = CanonicalPathResolver::featureFlags();
        if (!is_file($this->repositoryRoot . '/' . $path) || !is_dir($this->repositoryRoot . '/.git')) {
            return [];
        }

        $command = [
            'git',
            '-C',
            $this->repositoryRoot,
            'log',
            '--format=%cI%x00%H%x00%s',
            '--',
            $path,
        ];
        $output = [];
        $exitCode = 0;
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $exitCode);
        if ($exitCode !== 0) {
            return [];
        }

        $events = [];
        foreach ($output as $line) {
            $parts = explode("\0", $line, 3);
            if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '') {
                continue;
            }
            if (isset($excludedCommitShas[$parts[1]])) {
                continue;
            }

            $subject = trim($parts[2]);
            $events[] = [
                'created_at' => $parts[0],
                'label' => $subject !== '' ? $subject : 'Updated site feature flags',
                'source_commit_sha' => $parts[1],
            ];
        }

        return $events;
    }

    /**
     * @return list<array{created_at:string,flag_key:string,value:bool,operator_identity_id:string,source_path:string,source_commit_sha:string}>
     */
    private function featureFlagChangeActivityEvents(): array
    {
        $records = [];
        $paths = $this->findRelativePaths('records/feature-flag-changes');
        $this->measure('resolve_feature_flag_source_commits', fn () => $this->preloadSourceCommitShas($paths, 'records/feature-flag-changes'));
        foreach ($this->progressItems('parsing_feature_flag_changes', $paths) as $relativePath) {
            try {
                $record = $this->canonicalRepository->loadFeatureFlagChange($relativePath);
            } catch (CanonicalRecordParseException) {
                continue;
            }
            $commitSha = $this->sourceCommitShaForPath($relativePath);
            if ($commitSha === null) {
                continue;
            }
            $records[] = [
                'created_at' => $record->createdAt,
                'flag_key' => $record->flagKey,
                'value' => $record->value,
                'operator_identity_id' => $record->operatorIdentityId,
                'source_path' => CanonicalPathResolver::featureFlagChange($record->recordId),
                'source_commit_sha' => $commitSha,
            ];
        }
        $this->measure('sort_feature_flag_activity', function () use (&$records): void {
            usort($records, static fn (array $left, array $right): int => [$left['created_at'], $left['source_path']] <=> [$right['created_at'], $right['source_path']]);
        });

        return $records;
    }

    /**
     * @param array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}> $profiles
     * @param array<int, array{post_id:string,created_at:string,thread_id:string,parent_id:?string,subject:?string,body:string,board_tags_json:string,thread_type:?string,author_identity_id:?string,source_path:string,source_commit_sha:?string,sequence_number:int}> $posts
     * @return array<string, array{approved_by_identity_id:?string,approved_by_profile_slug:?string,approved_by_label:?string}>
     */
    private function deriveApprovalState(array $profiles, array $posts): array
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
        $pass = 0;
        while ($changed) {
            $this->reportProgress('Read model: approval pass ' . ++$pass . '.');
            $changed = false;
            foreach ($this->progressItems('checking_approval_posts', $posts) as $post) {
                $targetIdentityId = $this->extractApprovalTargetIdentityId($post);
                if ($targetIdentityId !== null && isset($post['source_path'])) {
                    \ForumRewrite\Security\ApprovalAcceptance::read($this->repositoryRoot, $post['source_path']);
                }
                if ($targetIdentityId === null || !isset($profiles[$targetIdentityId]) || isset($approved[$targetIdentityId])) {
                    continue;
                }

                $approverIdentityId = $post['author_identity_id'];
                if ($approverIdentityId === null || !isset($approved[$approverIdentityId])) {
                    continue;
                }

                if ($approverIdentityId === $targetIdentityId) {
                    continue;
                }

                $targetProfile = $profiles[$targetIdentityId];
                if ($post['thread_id'] !== $targetProfile['bootstrap_thread_id']) {
                    continue;
                }

                if ($post['parent_id'] !== $targetProfile['bootstrap_post_id']) {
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
            foreach ($this->progressItems('checking_invitation_candidates', $this->invitationApprovalCandidates($posts)) as $candidate) {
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
     * @return list<string>
     */
    /**
     * @param array<int, array{thread_id:string,parent_id:?string,body:string,board_tags_json:string,author_identity_id:?string}> $posts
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
        $identityIds = [];
        foreach ($this->findRelativePaths('records/approval-seeds') as $relativePath) {
            $identityIds[] = $this->canonicalRepository->loadApprovalSeed($relativePath)->approvedIdentityId;
        }

        sort($identityIds);

        return $identityIds;
    }

    /**
     * @param array{post_id:string,created_at:string,thread_id:string,parent_id:?string,subject:?string,body:string,board_tags_json:string,thread_type:?string,author_identity_id:?string,source_path:string,source_commit_sha:?string,sequence_number:int} $post
     */
    private function extractApprovalTargetIdentityId(array $post): ?string
    {
        return \ForumRewrite\Security\ApprovalTarget::fromPost($post);
    }

    /**
     * @param array<int, array{post_id:string,created_at:string,thread_id:string,parent_id:?string,subject:?string,body:string,board_tags_json:string,thread_type:?string,author_identity_id:?string,source_path:string,source_commit_sha:?string,sequence_number:int}> $posts
     * @return array<string, bool> whether each post counts as its named author's under verified attribution
     */
    private function derivePostAttribution(array $posts): array
    {
        $verified = [];
        foreach ($this->progressItems('deriving_post_attribution', $posts) as $post) {
            $verified[$post['post_id']] = VerifiedAttribution::countsPost(
                $this->repositoryRoot,
                $this->attributionCutoff,
                $post['source_path'],
                $post['author_identity_id'],
                $post['created_at'],
            );
        }

        return $verified;
    }

    /**
     * @param array<string, array{identity_id:string,profile_slug:string,username:string,username_token:string,bootstrap_post_id:string,bootstrap_thread_id:string}> $profiles
     * @param array<int, array{post_id:string,created_at:string,thread_id:string,parent_id:?string,subject:?string,body:string,board_tags_json:string,thread_type:?string,author_identity_id:?string,source_path:string,source_commit_sha:?string,sequence_number:int}> $posts
     * @param array<string, bool> $postAttribution
     * @return array<string, array{post_count:int,thread_count:int,verified_post_count:int,verified_thread_count:int}>
     */
    private function deriveProfileCounts(array $profiles, array $posts, array $postAttribution): array
    {
        $counts = [];
        $bootstrapPostOwners = [];
        foreach ($this->progressItems('initializing_profile_counts', $profiles) as $identityId => $profile) {
            $counts[$identityId] = ['post_count' => 0, 'thread_count' => 0, 'verified_post_count' => 0, 'verified_thread_count' => 0];
            $bootstrapPostOwners[$profile['bootstrap_post_id']] = $identityId;
        }

        foreach ($this->progressItems('counting_profile_posts', $posts) as $post) {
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
                if (($postAttribution[$post['post_id']] ?? true) || ($bootstrapPostOwners[$post['post_id']] ?? null) === $identityId) {
                    $counts[$identityId]['verified_post_count']++;
                    $counts[$identityId]['verified_thread_count'] += $isThread ? 1 : 0;
                }
            }
        }

        return $counts;
    }

    private function isHiddenBootstrapBoardTagsJson(string $boardTagsJson): bool
    {
        $boardTags = json_decode($boardTagsJson, true);
        if (!is_array($boardTags)) {
            return false;
        }

        return in_array(self::HIDDEN_BOOTSTRAP_TAG, $boardTags, true);
    }

    private function measure(string $name, callable $callback): mixed
    {
        $startedAt = hrtime(true);
        $succeeded = false;
        $this->reportProgress('Read model: ' . str_replace('_', ' ', $name) . '...');
        try {
            $result = $callback();
            $succeeded = $result !== false;
            return $result;
        } finally {
            $this->reportDuration($name, $startedAt, $succeeded);
        }
    }

    /** Preserve keys and report completed work even when a loop skips a record. */
    private function progressItems(string $name, array $items): \Generator
    {
        $startedAt = hrtime(true);
        $label = 'Read model: ' . str_replace('_', ' ', $name);
        $total = count($items);
        $completed = 0;
        $succeeded = false;
        $this->reportBatchStart($label, $total);
        try {
            foreach ($items as $key => $item) {
                yield $key => $item;
                $this->reportBatchProgress($label, ++$completed, $total);
            }
            $succeeded = true;
        } finally {
            $this->reportDuration($name, $startedAt, $succeeded);
        }
    }

    private function reportDuration(string $name, int $startedAt, bool $succeeded): void
    {
        $duration = round((hrtime(true) - $startedAt) / 1000000, 1);
        $this->timings[$name] = round(($this->timings[$name] ?? 0.0) + $duration, 1);
        $this->reportProgress(sprintf(
            'Read model: %s %s (%.1f ms).',
            str_replace('_', ' ', $name),
            $succeeded ? 'complete' : 'failed',
            $duration,
        ));
    }

    private function reportProgress(string $message): void
    {
        if ($this->progressReporter !== null) {
            ($this->progressReporter)($message);
        }
    }

    private function reportBatchStart(string $label, int $total): void
    {
        $this->reportProgress("{$label} (0/{$total}).");
    }

    private function reportBatchProgress(string $label, int $completed, int $total): void
    {
        if ($completed === $total || $completed % max(100, (int) ceil($total / 100)) === 0) {
            $this->reportProgress("{$label} ({$completed}/{$total}).");
        }
    }
}
