<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Activity\ActivityService;
use ForumRewrite\Agent\PostWorkflowService;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Host\HtmlResponseCache;
use ForumRewrite\ReadModel\ReadModelConnection;
use ForumRewrite\Scoring\FastmodMetaRead;
use ForumRewrite\Scoring\FastScoreWorkflowFactory;
use ForumRewrite\Scoring\FastScoreWorkflowService;
use ForumRewrite\Scoring\FastScoreContextFactory;
use ForumRewrite\Scoring\FastScoreDatabaseConfig;
use ForumRewrite\Scoring\FastScoringConfig;
use ForumRewrite\Scoring\FastScoringRubricRevision;
use ForumRewrite\Scoring\SqliteFastScoreStore;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\PrivateConfig;
use ForumRewrite\Support\RequestTiming;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\TaskQueue\TaskQueueDatabaseConfig;
use ForumRewrite\View\TemplateRenderer;
use ForumRewrite\Write\LocalWriteService;
use PDO;
use RuntimeException;

/**
 * Bundles the framework-level dependencies nearly every route handler
 * needs - DB access, response senders, page rendering, and (for write
 * flows) request-body parsing, the write service, and timing/instrumentation
 * helpers - so route-group controllers extracted out of Application.php
 * (see docs/plans/codebase_cleanup_audit_plan_v1.md, Phase 2) can depend on
 * this instead of on Application itself. Built once per request by
 * Application::routeServices().
 *
 * The write-side members (writer(), requestData(), the timing helpers) were
 * added for the write-flow slice: grep confirmed each is shared across
 * 14-39 call sites spanning the whole write-API surface, not just compose -
 * the same "heavily shared framework layer" shape as the read-side members
 * already here, so they were folded in here rather than given a new home.
 *
 * The default viewer profile is resolved lazily via a bound closure
 * (Application::authenticatedViewerProfile(...)) rather than eagerly in the
 * constructor, so construction stays safe even before session bootstrap
 * runs (e.g. if a future caller builds this outside handle()) and CLI
 * scripts that only need pdo() never pay for a profile lookup they don't
 * use. It's still memoized after first use, since the answer can't change
 * mid-request.
 */
final class RouteServices
{
    private ?\ForumRewrite\Session\ViewerSessions $fallbackViewerSessions = null;

    private ?PDO $readConnection = null;
    private bool $tagsPrepared = false;
    private int|false|null $readConnectionInode = null;
    private bool $viewerProfileResolved = false;
    private ?array $resolvedViewerProfile = null;
    private bool $lenientViewerProfileResolved = false;
    private ?array $resolvedLenientViewerProfile = null;
    private ?ActivityService $activityService = null;

    /**
     * @param \Closure(): (array<string, mixed>|null) $viewerProfileResolver
     * @param \Closure(): (array<string, mixed>|null) $lenientViewerProfileResolver
     */
    public function __construct(
        private readonly string $databasePath,
        private readonly TemplateRenderer $renderer,
        private readonly string $routeSource,
        private readonly bool $approvedMembersOnlyEnabled,
        private readonly \Closure $viewerProfileResolver,
        private readonly string $repositoryRoot,
        private readonly string $projectRoot,
        private readonly ?string $artifactRoot,
        private readonly ?string $staticHtmlRoot,
        private readonly FeatureFlagEvaluator $featureFlags,
        private readonly \Closure $lenientViewerProfileResolver,
        private readonly bool $readModelAccessAllowed = true,
        /** @var (\Closure(): \ForumRewrite\Session\ViewerSessions)|null */
        private readonly ?\Closure $viewerSessions = null,
        private readonly ?int $readerWaitMilliseconds = null,
    ) {
    }

    /** Who is signed in for the current request (see ViewerSessions). */
    public function viewerSessions(): \ForumRewrite\Session\ViewerSessions
    {
        if ($this->viewerSessions !== null) {
            return ($this->viewerSessions)();
        }
        $projectRoot = $this->projectRoot;
        return $this->fallbackViewerSessions ??= new \ForumRewrite\Session\ViewerSessions(
            static fn (): \ForumRewrite\Session\ViewerSessionStore => new \ForumRewrite\Session\ViewerSessionStore(
                \ForumRewrite\Session\ViewerSessionDatabaseConfig::open($projectRoot, \ForumRewrite\Support\PrivateConfig::load($projectRoot))
            ),
            $_COOKIE,
            \ForumRewrite\Session\ViewerSessionCookie::requestIsHttps($_SERVER),
        );
    }

    public function highTrafficStatus(): array
    {
        try {
            return (new \ForumRewrite\Host\HighTrafficMode(new \ForumRewrite\Host\HighTrafficCache(
                $this->projectRoot,$this->repositoryRoot,$this->databasePath,\ForumRewrite\Support\DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT', $this->projectRoot) ?: $this->projectRoot . '/public')))->status();
        } catch (\Throwable $error) { return ['effective_mode'=>'unknown','error'=>$error->getMessage()]; }
    }
    public function changeHighTraffic(array $input, string $operator, bool $finalize): array
    {
        return $this->writer()->changeHighTraffic($input,$operator,$this->projectRoot,$finalize);
    }

    public function testingSelfApprovalEnabled(): bool
    {
        return (new \ForumRewrite\Support\TestingSelfApproval($this->projectRoot))->isEnabledForRequest();
    }

    public const TESTING_SELF_APPROVAL_COOKIE = 'testing_self_approval';

    /**
     * Like the session cookie, one name per scheme: a Secure cookie set over https would
     * otherwise stop http from storing its own and break testing Approve there.
     */
    public static function testingSelfApprovalCookieName(bool $https): string
    {
        return $https ? '__Host-' . self::TESTING_SELF_APPROVAL_COOKIE : self::TESTING_SELF_APPROVAL_COOKIE;
    }

    // Account renders the testing Approve button whenever testing approval is on, and shows it while
    // this browser's key waits. The token is a double-submit cookie rather than session data, so it
    // survives the session changes of signing in and out; the endpoint still requires the signed-in key.
    public function testingSelfApprovalToken(): ?string
    {
        if (!(new \ForumRewrite\Support\TestingSelfApproval($this->projectRoot))->isEnabledForRequest()) {
            return null;
        }
        $https = \ForumRewrite\Session\ViewerSessionCookie::requestIsHttps($_SERVER);
        $name = self::testingSelfApprovalCookieName($https);
        $token = (string) ($_COOKIE[$name] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/D', $token) === 1) {
            return $token;
        }
        if (headers_sent()) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        setcookie($name, $token, [
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => $https,
        ]);
        return $_COOKIE[$name] = $token;
    }

    public function pdo(): PDO
    {
        $read = $this->pdoWithoutTagSetup();
        if (!$this->tagsPrepared) {
            RequestTiming::measure('fastmod_tags', fn () => FastmodMetaRead::forApplication(
                $read, $this->projectRoot, $this->repositoryRoot));
            $this->tagsPrepared = true;
        }

        return $read;
    }

    /**
     * For queries whose result is independent of Fastmod labels. This is the same
     * connection as pdo(), so it may already have the temporary threads view.
     */
    public function pdoWithoutTagSetup(): PDO
    {
        if (!$this->readModelAccessAllowed) {
            throw new \LogicException('Documentation rendering must not access the forum read model.');
        }
        // A full rebuild swaps in a new file; a connection opened earlier in this request
        // would keep reading the old one, so reopen when the file changed underneath it.
        clearstatcache(true, $this->databasePath);
        $inode = @fileinode($this->databasePath);
        if ($this->readConnection !== null && $inode === $this->readConnectionInode) {
            return $this->readConnection;
        }
        $this->readConnection = RequestTiming::measure('db_open', fn () => (new ReadModelConnection($this->databasePath, $this->readerWaitMilliseconds))->open());
        $this->readConnectionInode = $inode;
        $this->tagsPrepared = false;

        return $this->readConnection;
    }

    public function withActiveIdentity(string $identityId, callable $callback): mixed
    {
        return \ForumRewrite\Support\PublicationLock::withLock($this->repositoryRoot, function () use ($identityId, $callback): mixed {
            \ForumRewrite\Security\KeyRetirement::assertActive($this->repositoryRoot, $identityId);
            return $callback();
        });
    }

    public function repositoryRoot(): string { return $this->repositoryRoot; }
    public function projectRoot(): string { return $this->projectRoot; }

    public function databasePath(): string
    {
        return $this->databasePath;
    }

    public function approvalHistory(): \ForumRewrite\ReadModel\ApprovalHistory
    {
        return new \ForumRewrite\ReadModel\ApprovalHistory($this->pdo(), $this->repositoryRoot);
    }

    public function featureFlags(): FeatureFlagEvaluator
    {
        return $this->featureFlags;
    }

    /**
     * Memoized per request (unlike pdo()/writer()) since ActivityService
     * owns request-scoped caches (activityCommitManifestCache,
     * sourceCommitFileManifestCache) that must survive across the many
     * calls one page render makes into it - see
     * docs/plans/activity_subsystem_extraction_plan_v1.md.
     */
    /**
     * With verified attribution on, an unsigned write naming someone is recorded but does not
     * count; the response says so and how to sign instead.
     */
    public function unsignedAttributionLines(string $kind, ?string $authorIdentityId, bool $signed): string
    {
        if ($signed || $authorIdentityId === null || $authorIdentityId === ''
            || !$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::VERIFIED_ATTRIBUTION)
            || \ForumRewrite\ReadModel\VerifiedAttribution::storedCutoff($this->pdo()) === null) {
            return '';
        }
        $how = $kind === 'post'
            ? 'Sign posts with /api/prepare_thread or /api/prepare_reply, then /api/create_prepared_post.'
            : 'Sign votes by sending canonical_record and detached_signature to the same route.';

        return "attribution=unsigned\nattribution_notice=Recorded as unsigned: it does not count toward scores, post counts or the profile. {$how}\n";
    }

    /**
     * `read_model_update=pending` when the write left its read-model update to a worker
     * (write_path): the record is committed, and pages show it within about a minute.
     *
     * @param array<string, mixed> $result
     */
    public function readModelUpdateLine(array $result): string
    {
        return ($result['read_model_update'] ?? null) === 'pending' ? "read_model_update=pending\n" : '';
    }

    /**
     * What an unsigned create stored, read back from the read model: status=ok alone
     * says the post exists, not who it is by or which tags it carries. Empty when the
     * row is not there yet (the read model can lag), so the response never fails on it.
     */
    public function storedPostLines(string $postId): string
    {
        try {
            $statement = $this->pdo()->prepare('SELECT author_label, author_identity_id, parent_id, board_tags_json FROM posts WHERE post_id = :post_id');
            $statement->execute(['post_id' => $postId]);
            $row = $statement->fetch();
        } catch (\Throwable) {
            return '';
        }
        if (!is_array($row)) {
            return '';
        }

        $lines = 'author=' . str_replace(["\r", "\n"], ' ', (string) $row['author_label']) . "\nsigned=no\n";
        if (($row['parent_id'] ?? null) === null) {
            $tags = json_decode((string) ($row['board_tags_json'] ?? '[]'), true);
            $lines .= 'board_tags=' . implode(' ', array_filter(is_array($tags) ? $tags : [], is_string(...))) . "\n";
        }
        if (trim((string) ($row['author_identity_id'] ?? '')) === '') {
            $lines .= "author_notice=Posted as guest. If you already have an identity here, recover its key and sign instead; see \"Before you post as guest\" in /llms.txt.\n";
        }

        return $lines;
    }

    /** @return array{cutoff_at:string,source:string,source_path:string}|null */
    public function attributionCutoff(): ?array
    {
        return \ForumRewrite\Security\AttributionCutoff::resolve($this->repositoryRoot);
    }

    /**
     * Root-approved means an approved profile whose key has a current approval
     * seed. Never compare approved_by_label: it is the approver's username,
     * and anyone can choose the username "root".
     *
     * @param array<string, mixed>|null $profile
     */
    public function profileIsActiveOperator(?array $profile): bool
    {
        $id = (string) ($profile['identity_id'] ?? '');
        return $id !== ''
            && ((int) ($profile['is_approved'] ?? 0)) === 1
            && \ForumRewrite\Security\ApprovalPolicy::isActiveOperator($this->repositoryRoot, $id);
    }

    /**
     * Approved and signed in with a viewer session. On a public site a viewer
     * profile can come from the identity hint cookie alone, which anyone can set
     * to any name, so anything given to members without a signature asks this.
     *
     * @param array<string, mixed>|null $viewerProfile
     */
    public static function signedInApproved(?array $viewerProfile): bool
    {
        return $viewerProfile !== null
            && ((int) ($viewerProfile['is_approved'] ?? 0)) === 1
            && ($viewerProfile['_authenticated_identity'] ?? false) === true;
    }

    public function securityReviewAllowed(): bool
    {
        $id = $this->viewerSessions()->identityId();
        if ($id === '' || !\ForumRewrite\Security\ApprovalPolicy::isActiveOperator($this->repositoryRoot, $id)) return false;
        $profile = \ForumRewrite\ReadModel\ProfileRepository::byIdentityId($this->pdo(), $id);
        return $profile !== null && (int) $profile['is_approved'] === 1;
    }

    public function activityService(): ActivityService
    {
        return $this->activityService ??= new ActivityService(
            $this->pdo(...),
            $this->repositoryRoot,
            $this->databasePath,
            $this->featureFlags->isEnabled(FeatureFlagRegistry::USERNAME_CHANGES_ENABLED),
            $this->securityReviewAllowed(...),
        );
    }

    public function writer(): LocalWriteService
    {
        return new LocalWriteService(
            $this->repositoryRoot,
            $this->databasePath,
            $this->artifactRoot ?? ($this->projectRoot . '/public'),
            new CanonicalRecordRepository($this->repositoryRoot),
            featureFlags: $this->featureFlags,
            additionalArtifactRoots: $this->additionalArtifactRoots(),
            enqueueRetractionSweep: function (): void {
                $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);
                if (!is_dir(dirname($queuePath)) && !mkdir(dirname($queuePath), 0700, true) && !is_dir(dirname($queuePath))) throw new RuntimeException('Cannot open cleanup queue.');
                (new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath)))->enqueue(SqliteTaskQueueStore::RETRACTION_SWEEP, 'retraction-sweep');
            },
            enqueueOfflineSnapshotPublication: function (): void {
                $this->enqueueOfflineSnapshotPublication();
            },
            // A write that could not update the read model leaves it to a worker (write_path).
            requestReadModelUpdate: function (): void {
                (new \ForumRewrite\TaskQueue\AutomaticReadModelRebuild($this->projectRoot))
                    ->request(\ForumRewrite\TaskQueue\AutomaticReadModelRebuild::STALE_REASON);
            },
            onPostPublished: $this->featureFlags->isEnabled(FeatureFlagRegistry::PUSH_ENABLED)
                ? fn (string $postId): int => $this->recordPushNotices(static fn (\ForumRewrite\Push\PushNotices $notices): int => $notices->recordReply($postId))
                : null,
        );
    }

    /**
     * Records push notices for a new reply or DM (FORUM_PUSH_ENABLED). Best effort: a failure is
     * logged and never reaches the poster.
     *
     * @param \Closure(\ForumRewrite\Push\PushNotices): int $record
     */
    public function recordPushNotices(\Closure $record): int
    {
        try {
            $config = PrivateConfig::load($this->projectRoot);
            $store = \ForumRewrite\Push\PushSubscriptionStore::open(\ForumRewrite\Push\PushStorageConfig::databasePath($this->projectRoot, $config));
            $host = strtolower((string) preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
            if ($host !== '') {
                $store->rememberSite('https://' . $host);
            }
            $site = $host !== '' ? 'https://' . $host : $store->site();
            if ($site === null) {
                return 0;
            }
            $notices = new \ForumRewrite\Push\PushNotices($this->pdo(), static fn (): \ForumRewrite\Push\PushSubscriptionStore => $store, $site, \ForumRewrite\SiteProfileRegistry::backlogClaimsThread());

            $recorded = $record($notices);
            if ($recorded > 0) {
                // The queue task is the fallback; the request itself sends once its response is out.
                $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);
                if (!is_dir(dirname($queuePath))) {
                    @mkdir(dirname($queuePath), 0700, true);
                }
                $task = (new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath)))->enqueue(SqliteTaskQueueStore::PUSH_NOTIFY, 'push-notify');
                \ForumRewrite\Push\PushAfterResponse::request((int) $task['id']);
            }

            return $recorded;
        } catch (\Throwable $error) {
            error_log('Push notice could not be recorded: ' . $error->getMessage());
            return 0;
        }
    }

    public function enqueueOfflineSnapshotPublication(): void
    {
        $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);
        $queueDirectory = dirname($queuePath);
        if (!is_dir($queueDirectory) && !mkdir($queueDirectory, 0777, true) && !is_dir($queueDirectory)) {
            throw new RuntimeException('Task queue directory is not writable.');
        }

        (new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath)))->enqueue(
            SqliteTaskQueueStore::PUBLISH_OFFLINE_SNAPSHOT,
            'offline-snapshot',
        );
    }

    /**
     * Not memoized (like writer()) - a fresh instance per call is fine,
     * since each caller builds and uses it within a single route-handler
     * invocation, and PostWorkflowService's own pdo() is separately lazy
     * within that lifetime. fetchPost()/fetchThreadPosts()/
     * llmExchangeRecorder() stay on Application (shared elsewhere - see
     * PostWorkflowService's own docblock), so callers pass them in.
     *
     * @param \Closure(string): (array<string, mixed>|null) $fetchPost
     * @param \Closure(string): array<int, array<string, mixed>> $fetchThreadPosts
     * @param \Closure(): (\ForumRewrite\Llm\LlmExchangeRecorder|null) $llmExchangeRecorderFactory
     */
    public function postWorkflowService(
        \Closure $fetchPost,
        \Closure $fetchThreadPosts,
        \Closure $llmExchangeRecorderFactory,
    ): PostWorkflowService {
        return new PostWorkflowService(
            $this->pdo(...),
            $this->projectRoot,
            $this->repositoryRoot,
            $this->databasePath,
            $this->artifactRoot,
            $this->staticHtmlRoot,
            $this->featureFlags,
            $this->writer(...),
            $fetchPost,
            $fetchThreadPosts,
            $llmExchangeRecorderFactory,
        );
    }

    public function fastmodSettingsView(): array
    {
        $config = FastScoringConfig::fromPrivateConfig(PrivateConfig::load($this->projectRoot));
        $rubrics = new \ForumRewrite\Scoring\FastmodRubrics($this->projectRoot, $config->promptPath);
        return ['rubrics' => $rubrics->templates(), 'introduction' => $rubrics->introduction(),
            'enabledRubrics' => (new \ForumRewrite\Scoring\FastmodSelection($this->projectRoot))->enabled($config),
            'rubricSources' => (new \ForumRewrite\Scoring\FastmodRubricSources($this->projectRoot))->sources()];
    }

    public function changeFastmodRubrics(array $input, string $operator, bool $finalize): array
    {
        return $this->writer()->changeFastmodRubrics($input, $operator, $this->projectRoot, $finalize);
    }

    /**
     * @param \Closure(string): (array<string, mixed>|null) $fetchPost
     * @param \Closure(): (\ForumRewrite\Llm\LlmExchangeRecorder|null) $llmExchangeRecorderFactory
     */
    public function fastScoreWorkflowService(
        \Closure $fetchPost,
        \Closure $llmExchangeRecorderFactory,
    ): FastScoreWorkflowService {
        return FastScoreWorkflowFactory::fromPrivateConfig(
            PrivateConfig::load($this->projectRoot),
            $this->projectRoot,
            $fetchPost,
            $llmExchangeRecorderFactory(),
        );
    }

    private function fastmodDatabaseEnabled(): bool
    {
        return $this->featureFlags->isEnabled(FeatureFlagRegistry::FASTMOD_DATABASE_ENABLED);
    }

    public function enqueueFastScoreForPublishedPost(string $postId, bool $newLocalPost = false): void
    {
        if (!$this->fastmodDatabaseEnabled()) {
            return;
        }
        $privateConfig = PrivateConfig::load($this->projectRoot);
        $config = FastScoringConfig::fromPrivateConfig($privateConfig);
        if (!$config->enabled || !$config->automaticEnqueue) {
            return;
        }

        $readPdo = $this->pdo();
        $fetchPost = static function (string $id) use ($readPdo): ?array {
            $stmt = $readPdo->prepare('SELECT post_id, thread_id, parent_id, subject, body FROM posts WHERE post_id = :post_id');
            $stmt->execute(['post_id' => $id]);
            $post = $stmt->fetch();
            return $post === false ? null : $post;
        };
        $post = $fetchPost($postId);
        if ($post === null) {
            throw new RuntimeException('Published post is not available in the read model for Fastmod enqueueing.');
        }
        $context = (new FastScoreContextFactory($fetchPost))->forPost($post);
        $scorePath = FastScoreDatabaseConfig::path($this->projectRoot, $privateConfig);
        $scoreDirectory = dirname($scorePath);
        if (!is_dir($scoreDirectory) && !mkdir($scoreDirectory, 0777, true) && !is_dir($scoreDirectory)) {
            throw new RuntimeException('Fastmod database directory is not writable.');
        }
        (new SqliteFastScoreStore(new PDO('sqlite:' . $scorePath)))->enqueueWork(
            $postId,
            (string) $context['content_hash'],
            FastScoringRubricRevision::fromConfig($config, $this->projectRoot),
        );

        $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);
        $queueDirectory = dirname($queuePath);
        if (!is_dir($queueDirectory) && !mkdir($queueDirectory, 0777, true) && !is_dir($queueDirectory)) {
            throw new RuntimeException('Task queue directory is not writable.');
        }
        (new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath)))->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score-sweep');
    }

    /**
     * The local meta score for this post's current text, with `stale` when an older model gave it.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>|null
     */
    public function latestLocalScoreForPost(array $post): ?array
    {
        if (!$this->fastmodDatabaseEnabled()) {
            return null;
        }
        try {
            $scorePath = FastScoreDatabaseConfig::path($this->projectRoot, PrivateConfig::load($this->projectRoot));
            $scores = \ForumRewrite\Scoring\LocalMetaScores::readOnly($scorePath);
            if ($scores === null) return null;
            $hash = (new FastScoreContextFactory(static fn (string $_): ?array => null))->contentHashForPost($post);
            $score = $scores->latestForPostContent((string) ($post['post_id'] ?? ''), $hash);
            if ($score === null) return null;
            $model = (new \ForumRewrite\Scoring\LocalMetaFiles($this->projectRoot))->loadModel();
            return $score + ['stale' => $model === null || $model->buildId() !== $score['model_build']];
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> the last training report and task states for Tools > Fastmod */
    public function localMetaView(): array
    {
        $files = new \ForumRewrite\Scoring\LocalMetaFiles($this->projectRoot);
        $report = $files->readReport();
        $tasks = ['train' => null, 'sweep' => null];
        $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);
        if (is_file($queuePath)) {
            try {
                $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
                $tasks = ['train' => $store->latestByType(SqliteTaskQueueStore::LOCAL_META_TRAIN),
                    'sweep' => $store->latestByType(SqliteTaskQueueStore::LOCAL_SCORE_SWEEP)];
            } catch (\Throwable) {
            }
        }
        return ['localReport' => $report === null ? null : \ForumRewrite\Scoring\LocalMetaFiles::parseReport($report),
            'localTasks' => $tasks, 'canRetrain' => $this->fastmodDatabaseEnabled() && $this->securityReviewAllowed()];
    }

    /** @return array<string, mixed> the queued (or already queued) training task */
    public function queueLocalMetaTrain(): array
    {
        if (!$this->fastmodDatabaseEnabled()) {
            throw new RuntimeException(FastScoreDatabaseConfig::OFF_MESSAGE);
        }
        $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);
        $directory = dirname($queuePath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Task queue directory is not writable.');
        }
        return (new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath)))->enqueue(SqliteTaskQueueStore::LOCAL_META_TRAIN, 'local-meta-train');
    }

    /** @param array<string, mixed> $post @return array<string, mixed>|null */
    public function latestFastScoreForPost(array $post): ?array
    {
        $postId = trim((string) ($post['post_id'] ?? ''));
        if ($postId === '' || !$this->fastmodDatabaseEnabled()) {
            return null;
        }

        $scorePath = FastScoreDatabaseConfig::path($this->projectRoot, PrivateConfig::load($this->projectRoot));
        if (!is_file($scorePath)) {
            return null;
        }

        try {
            $context = (new FastScoreContextFactory(static fn (string $_): ?array => null))->forPost($post);
            $result = (new SqliteFastScoreStore(new PDO('sqlite:' . $scorePath)))->latestForPostContent(
                $postId,
                (string) $context['content_hash'],
            );
            if ($result !== null) {
                try {
                    $config = FastScoringConfig::fromPrivateConfig(PrivateConfig::load($this->projectRoot));
                    $result['stale'] = $result['rubric_revision'] !== FastScoringRubricRevision::fromConfig($config, $this->projectRoot);
                } catch (\Throwable) {
                    $result['stale'] = true;
                }
            }
            return $result;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function requestData(array $query): array
    {
        $data = $query;

        foreach ($_POST as $key => $value) {
            $data[$key] = $value;
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $rawBody = (string) file_get_contents('php://input');

        return $this->mergeRequestBodyData($data, $contentType, $rawBody);
    }

    public function elapsedMilliseconds(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1000000, 1);
    }

    /**
     * @param array<string, mixed> $result
     * @param array<string, float|int> $timings
     * @return array<string, mixed>
     */
    public function mergeResultTimings(array $result, array $timings, int $totalStartedAt): array
    {
        $existing = isset($result['timings']) && is_array($result['timings'])
            ? $result['timings']
            : [];

        if (isset($existing['total']) && (is_int($existing['total']) || is_float($existing['total']))) {
            $existing['write_total'] = $existing['total'];
            unset($existing['total']);
        }

        $result['timings'] = array_merge($timings, $existing);
        $result['timings']['total'] = $this->elapsedMilliseconds($totalStartedAt);

        return $result;
    }

    /**
     * @param array<string, float|int> $timings
     * @return array<string, float|int>
     */
    public function timingsWithTotal(array $timings, int $totalStartedAt): array
    {
        $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

        return $timings;
    }

    /**
     * @param array<string, mixed> $result
     * @return list<string>
     */
    public function serverTimingHeaders(array $result): array
    {
        if (!isset($result['timings']) || !is_array($result['timings'])) {
            return [];
        }
        $value = RequestTiming::headerValue($result['timings']);

        return $value === null ? [] : ['Server-Timing: ' . $value];
    }

    /**
     * @return list<string>
     */
    public function noStoreHeaders(): array
    {
        return [
            'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
            'Pragma: no-cache',
            'Expires: 0',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function mergeRequestBodyData(array $data, string $contentType, string $rawBody): array
    {
        $normalizedContentType = strtolower(trim(explode(';', $contentType, 2)[0]));
        if ($rawBody === '') {
            return $data;
        }

        if ($normalizedContentType === 'application/json') {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                foreach ($decoded as $key => $value) {
                    if (is_string($key)) {
                        $data[$key] = $value;
                    }
                }
            }

            return $data;
        }

        if ($normalizedContentType === 'application/x-www-form-urlencoded') {
            $decoded = [];
            parse_str($rawBody, $decoded);
            foreach ($decoded as $key => $value) {
                if (is_string($key)) {
                    $data[$key] = $value;
                }
            }
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    private function additionalArtifactRoots(): array
    {
        $roots = [];
        if ($this->staticHtmlRoot !== null && $this->staticHtmlRoot !== ($this->artifactRoot ?? ($this->projectRoot . '/public'))) {
            $roots[] = $this->staticHtmlRoot;
        }

        return $roots;
    }

    /**
     * @param array<string, mixed> $pageData
     * @param string[] $scriptPaths
     */
    public function renderPageTemplate(
        string $pageTemplate,
        array $pageData,
        string $title,
        string $activeSection,
        array $scriptPaths = [],
        bool $allowPublicAuthenticationResume = true,
    ): string {
        if (!array_key_exists('viewerProfile', $pageData)) {
            $pageData['viewerProfile'] = $this->defaultViewerProfile();
        }
        $publicAuthenticationResume = $allowPublicAuthenticationResume
            && !$this->approvedMembersOnlyEnabled
            // A profile known only from the hint cookie is not signed in yet: resume as for no profile.
            && ($pageData['viewerProfile'] === null || ($pageData['viewerProfile']['_authenticated_identity'] ?? true) === false);

        return RequestTiming::measure('template', fn () => $this->renderer->renderPageTemplate(
            $pageTemplate,
            $pageData,
            $title,
            $activeSection,
            $scriptPaths,
            $this->routeSource,
            $publicAuthenticationResume,
        ));
    }

    public function navigationState(string $activeSection): array
    {
        return $this->renderer->navigationState($this->defaultViewerProfile(), $activeSection);
    }

    public function assetPath(string $path): string
    {
        return $this->renderer->assetPath($path);
    }

    /**
     * @param array<string, mixed> $pageData
     * @param string[] $scriptPaths
     * @param string[] $additionalCssPaths
     */
    public function renderStandalonePage(
        string $pageTemplate,
        array $pageData,
        string $title,
        string $bodyClass = '',
        array $scriptPaths = [],
        array $additionalCssPaths = [],
    ): string {
        if (!array_key_exists('viewerProfile', $pageData)) {
            $pageData['viewerProfile'] = $this->defaultLenientViewerProfile();
        }

        return $this->renderer->renderStandalonePage($pageTemplate, $pageData, $title, $bodyClass, $scriptPaths, $additionalCssPaths);
    }

    public function renderMessagePage(
        string $title,
        string $heading,
        string $message,
        string $activeSection,
        string $actionUrl = '',
        string $actionLabel = '',
        string $details = '',
        /** @var list<array{url: string, label: string}> */
        array $moreLinks = [],
    ): string {
        // A message page is the final response for an error or other
        // server-decided state. In particular, resuming an identity from a
        // 404 would navigate straight back to the same missing URL and loop.
        return $this->renderPageTemplate(
            'message.php',
            [
                'heading' => $heading,
                'message' => $message,
                'actionUrl' => $actionUrl,
                'actionLabel' => $actionLabel,
                'details' => $details,
                'moreLinks' => $moreLinks,
            ],
            $title,
            $activeSection,
            allowPublicAuthenticationResume: false,
        );
    }

    /** @param array<string, mixed> $data */
    public function renderFragment(string $partialPath, array $data): string
    {
        return $this->renderer->renderFragment($partialPath, $data);
    }

    public function notFound(): void
    {
        $this->sendHtml(
            $this->renderMessagePage(
                'Not Found',
                'Not Found',
                'There is no page at this address. The link may be mistyped, or what was here has moved.',
                'none',
                '/',
                'Back to the board',
                moreLinks: $this->featureFlags->isEnabled(FeatureFlagRegistry::TOYS_ENABLED) && \ForumRewrite\ActiveToyPacks::packs() !== []
                    ? [['url' => '/toys/', 'label' => 'Play with a toy']] : [],
            ),
            404
        );
    }

    /** @param string[] $headers */
    public function sendHtml(string $html, int $statusCode, array $headers = []): void
    {
        $etag = HtmlResponseCache::etag($html);
        $headers = array_merge([
            'Cache-Control: private, no-cache, must-revalidate, max-age=0',
            'Vary: Cookie',
            'ETag: ' . $etag,
        ], $headers);

        $noStore = false;
        foreach ($headers as $value) { if (str_contains(strtolower($value), 'no-store')) $noStore = true; }
        if ($statusCode === 200 && !$noStore && HtmlResponseCache::requestMatches($etag)) {
            http_response_code(304);
            foreach ($headers as $headerValue) {
                header($headerValue);
            }
            return;
        }

        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        foreach ($headers as $headerValue) {
            header($headerValue);
        }
        echo $html;
    }

    /** @param string[] $headers */
    public function sendText(string $text, int $statusCode, array $headers = []): void
    {
        if ($statusCode >= 400 && ApiErrors::isApi($_SERVER['REQUEST_URI'] ?? '') && ApiErrors::isBusy($text)) {
            $this->sendJson(ApiErrors::busy(), 503, ['Retry-After: 10']);
            return;
        }
        http_response_code($statusCode);
        header('Content-Type: text/plain; charset=utf-8');
        foreach ($headers as $headerValue) {
            header($headerValue);
        }
        echo $text;
    }

    /** Bytes already in memory (e.g. a fetched image), as the given type. @param string[] $headers */
    public function sendBinary(string $bytes, string $contentType, array $headers = []): void
    {
        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        foreach ($headers as $headerValue) {
            header($headerValue);
        }
        echo $bytes;
    }

    public function errorPayload(\Throwable $error): array
    {
        return ['status' => 'error', 'error' => $error->getMessage()] + ($error instanceof \ForumRewrite\Support\TextValidationException ? $error->details() : [])
            + ($error instanceof \ForumRewrite\Security\PublicOnlyKeyException ? ['reason' => 'public_only'] : []);
    }

    /** @param array<string, mixed> $payload
     * @param string[] $headers */
    /** $pretty puts one field per line, for responses people read in a browser. */
    public function sendJson(array $payload, int $statusCode, array $headers = [], bool $pretty = false): void
    {
        if ($statusCode >= 400 && ApiErrors::isBusy((string) ($payload['error'] ?? ''))) {
            $payload = ApiErrors::busy(); $statusCode = 503; $headers[] = 'Retry-After: 10';
        }
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $headerValue) {
            header($headerValue);
        }
        echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | ($pretty ? JSON_PRETTY_PRINT : 0)) . "\n";
    }

    /**
     * JSON a browser keeps in HTTP cache and checks on every use: an ETag over
     * the body, and 304 when the request already holds it. Same privacy
     * headers as pages.
     */
    public function sendRevalidatedJson(string $json): void
    {
        $etag = HtmlResponseCache::etag($json);
        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Cache-Control: private, no-cache, must-revalidate, max-age=0',
            'Vary: Cookie',
            'ETag: ' . $etag,
        ];
        http_response_code(HtmlResponseCache::requestMatches($etag) ? 304 : 200);
        foreach ($headers as $value) header($value);
        if (http_response_code() === 200) {
            echo $json;
        }
    }

    public function sendFeed(string $xml, int $statusCode): void
    {
        // Feed readers poll; answer a repeat poll with 304. Same privacy headers as pages.
        $etag = HtmlResponseCache::etag($xml);
        $modified = AtomFeed::lastModified($xml);
        $headers = [
            'Content-Type: ' . AtomFeed::CONTENT_TYPE,
            'Cache-Control: private, no-cache, must-revalidate, max-age=0',
            'Vary: Cookie',
            'ETag: ' . $etag,
            ...($modified !== null ? ['Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT'] : []),
        ];
        if ($statusCode === 200 && AtomFeed::unchangedFor($xml, $etag)) {
            http_response_code(304);
            foreach ($headers as $value) header($value);
            return;
        }
        http_response_code($statusCode);
        foreach ($headers as $value) header($value);
        echo $xml;
    }

    /** @param string[] $headers */
    public function sendRedirect(
        string $location,
        string $message,
        int $statusCode = 303,
        array $headers = [],
        string $activeSection = 'compose',
    ): void {
        http_response_code($statusCode);
        header('Location: ' . $location);
        header('Content-Type: text/html; charset=utf-8');
        foreach ($headers as $headerValue) {
            header($headerValue);
        }

        echo $this->renderPageTemplate(
            'redirect.php',
            [
                'location' => $location,
                'message' => $message,
            ],
            'Redirecting',
            $activeSection
        );
    }

    /** Streams an already admitted, caller-owned file without reopening or deleting its path. */
    public function sendDownloadStream($stream, string $contentType, string $filename): void
    {
        $stat = fstat($stream);
        if ($stat === false) throw new RuntimeException('Unable to determine download size.');
        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . (string) $stat['size']);
        fpassthru($stream);
    }

    public function sendDownload(string $path, string $contentType, string $filename, bool $deleteAfterSend = false): void
    {
        $size = filesize($path);
        if ($size === false) {
            if ($deleteAfterSend) {
                @unlink($path);
            }
            throw new RuntimeException('Unable to determine download size.');
        }

        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . (string) $size);
        readfile($path);

        if ($deleteAfterSend) {
            @unlink($path);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function defaultViewerProfile(): ?array
    {
        if (!$this->viewerProfileResolved) {
            $this->resolvedViewerProfile = ($this->viewerProfileResolver)();
            $this->viewerProfileResolved = true;
        }

        return $this->resolvedViewerProfile;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function defaultLenientViewerProfile(): ?array
    {
        if (!$this->lenientViewerProfileResolved) {
            $this->resolvedLenientViewerProfile = ($this->lenientViewerProfileResolver)();
            $this->lenientViewerProfileResolved = true;
        }

        return $this->resolvedLenientViewerProfile;
    }
}
