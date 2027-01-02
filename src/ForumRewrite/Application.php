<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\Canonical\CanonicalPathResolver;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\SourcePathValidator;
use ForumRewrite\Http\AboutPageController;
use ForumRewrite\Http\ActivityPageController;
use ForumRewrite\Http\ApiTextController;
use ForumRewrite\Http\AuthApiController;
use ForumRewrite\Http\BoardPageController;
use ForumRewrite\Http\BoardViewOptions;
use ForumRewrite\Http\CodebaseStateController;
use ForumRewrite\Http\ComposeAndAccountKeyController;
use ForumRewrite\Http\ForteActivityController;
use ForumRewrite\Http\ForteBoardController;
use ForumRewrite\Http\ForteContentAndUserDetailApiController;
use ForumRewrite\Http\ForteProfileController;
use ForumRewrite\Http\ForteUserDirectoryController;
use ForumRewrite\Http\IdentityApprovalAndInvitationApiController;
use ForumRewrite\Http\IdentityHintController;
use ForumRewrite\Http\InstancePageController;
use ForumRewrite\Http\LlmExchangesController;
use ForumRewrite\Http\LobbyController;
use ForumRewrite\Http\MediaEmbedPreviewController;
use ForumRewrite\Http\OfflineReaderController;
use ForumRewrite\Http\PostWorkflowApiController;
use ForumRewrite\Http\PlatformDocsController;
use ForumRewrite\Http\PrivateMessageApiController;
use ForumRewrite\Http\PrivateMessagePageController;
use ForumRewrite\Http\ProfilePageController;
use ForumRewrite\Http\RouteServices;
use ForumRewrite\Http\SourceFileController;
use ForumRewrite\Http\TagApiController;
use ForumRewrite\Http\TagsPageController;
use ForumRewrite\Http\ThreadAndPostPageController;
use ForumRewrite\Http\ToolsPageController;
use ForumRewrite\Http\VisitorStatisticsController;
use ForumRewrite\Http\WritePostAndIdentityApiController;
use ForumRewrite\ReadModel\AuthoredContentRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCapabilityInspector;
use ForumRewrite\ReadModel\ReadModelConnection;
use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\ReadModel\ReadModelStaleMarker;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\ReadModel\ThreadRowSupport;
use ForumRewrite\Qdb\QdbExperience;
use ForumRewrite\Qdb\QdbExperienceRouteResult;
use ForumRewrite\Qdb\QdbBoardPolicy;
use ForumRewrite\Qdb\QdbVoteCaptionCatalog;
use ForumRewrite\Security\SignatureCheckCache;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\PrivateConfig;
use ForumRewrite\Support\ResumeTarget;
use ForumRewrite\Support\ThreadTitle;
use ForumRewrite\View\MediaEmbedPreviewCacheStore;
use ForumRewrite\View\MediaEmbedRenderer;
use ForumRewrite\View\TemplateRenderer;
use ForumRewrite\Write\LocalWriteService;
use ForumRewrite\Write\IdentityBootstrapTimingException;
use ForumRewrite\Llm\LlmExchangeDatabaseConfig;
use ForumRewrite\Llm\LlmExchangeRecorder;
use ForumRewrite\Llm\SqliteLlmExchangeStore;
use ForumRewrite\Messaging\PrivateMessageDatabaseConfig;
use ForumRewrite\Messaging\PrivateMessageStore;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\TaskQueue\TaskQueueDatabaseConfig;
use ForumRewrite\Security\OpenPgpKeyInspector;
use ForumRewrite\Security\OpenPgpSignatureVerifier;
use ForumRewrite\Statistics\VisitorStatisticsObserver;
use ForumRewrite\Statistics\VisitorStatisticsDatabaseConfig;
use ForumRewrite\Statistics\VisitorStatisticsStore;
use ForumRewrite\Tools\ToolsPageSupport;
use PDO;
use RuntimeException;

final class Application
{
    private const LOBBY_GATE_LOG_ROTATE_LINES = 1000;
    /** Who is signed in for the request being handled; replaced at the start of every handle(). */
    private ?\ForumRewrite\Session\ViewerSessions $viewerSessions = null;
    private ?string $appVersion = null;
    private bool $docsPage = false;
    private string $requestPath = '/';
    private ?FeatureFlagEvaluator $featureFlags = null;
    private ?RouteServices $routeServices = null;
    private ?LlmExchangeRecorder $llmExchangeRecorder = null;
    private bool $llmExchangeRecorderInitialized = false;
    private ?SqliteLlmExchangeStore $llmExchangeStore = null;
    private bool $llmExchangeStoreInitialized = false;
    private ?bool $commitsCapabilityAvailable = null;
    private ?SqliteTaskQueueStore $taskQueueStore = null;
    private bool $taskQueueStoreInitialized = false;
    private ?QdbExperience $qdbExperience = null;
    private ?VisitorStatisticsObserver $visitorStatisticsObserver = null;
    private ?VisitorStatisticsStore $visitorStatisticsStore = null;
    private ?PrivateMessageStore $privateMessageStore = null;

    public function __construct(
        private readonly string $projectRoot,
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly ?string $artifactRoot = null,
        private readonly ?string $staticHtmlRoot = null,
        private readonly string $routeSource = 'php-fallback',
        private readonly bool $allowReadModelRebuild = true,
        private readonly bool $requireCurrentReadModel = true,
        /** Page requests pass a short limit so a locked read model shows the busy page instead of hanging. */
        private readonly ?int $readerWaitMilliseconds = null,
    ) {
        SignatureCheckCache::useBeside($databasePath);
        \ForumRewrite\Qdb\QdbModeration::useRepository($repositoryRoot);
        \ForumRewrite\Support\Tagsets::useRepository($repositoryRoot);
    }

    /**
     * @param array<string, mixed> $requestRow
     * @return array<string, mixed>
     */
    public function retryAgentReplyRequest(string $postId, string $contentHash): array
    {
        return $this->postWorkflowService()->retryAgentReplyRequest($postId, $contentHash);
    }

    public function fulfillAgentReplyRequest(array $requestRow): array
    {
        return $this->postWorkflowService()->fulfillAgentReplyRequest($requestRow);
    }

    public function handle(string $method, string $requestUri): void
    {
        if (\ForumRewrite\Http\ClientDownload::serve($method, $requestUri, $this->projectRoot . "/public")) return;
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $this->requestPath = $path;
        $docsPage = $path === '/docs' || str_starts_with($path, '/docs/');
        if ($docsPage !== $this->docsPage) {
            $this->routeServices = null;
        }
        $this->docsPage = $docsPage;
        // Published image copies exist only while the site may publish them (one stat when there are none).
        // First, so every request that reaches the application enforces it.
        \ForumRewrite\Images\PublishedImages::forProject()->enforce($this->featureFlags());
        if ($path === '/api/text_rules') {
            if ($method !== 'GET') { $this->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405); return; }
            $this->sendJson(\ForumRewrite\Support\UnicodeTextPolicy::rules(
                $this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::UNICODE_AUTHORED_TEXT),
                $this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::EMOJI_AUTHORED_TEXT)
            ), 200);
            return;
        }
        if ($path === '/api/docs-version') {
            (new \ForumRewrite\Docs\DocsResponder($this->projectRoot, $this->docsStaticRoot()))->serve($method, $requestUri);
            return;
        }
        $query = [];
        parse_str((string) parse_url($requestUri, PHP_URL_QUERY), $query);
        $securityReviewRequest = ($query['view'] ?? '') === 'security'
            && in_array($path, ['/activity', '/activity/', '/forte/activity', '/forte/activity/', '/api/forte_activity_page', '/api/forte_activity_detail', '/api/forte_commit_detail'], true);
        // Every route sees the same answer to "who is signed in"; there is no route list.
        $this->viewerSessions = \ForumRewrite\Support\RequestTiming::measure('sessions', fn () => $this->openViewerSessions());
        $this->viewerSessions->retireLegacyCookie();

        if ($path === '/api/test_self_approval') {
            $this->testingSelfApproval($method);
            return;
        }

        if ($path === '/api/version') {
            $this->sendText($this->appVersion() . "\n", 200, [
                'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
                'Pragma: no-cache',
                'Expires: 0',
            ]);
            return;
        }

        if ($path === '/api/report_thread') {
            // Where agents send automatic trouble reports about this site; Quill asks before each report.
            $threadId = \ForumRewrite\Support\ReportThread::resolve($this->repositoryRoot, $this->databasePath);
            $this->sendText('Report-Thread: ' . ($threadId ?? 'none') . "\n", 200, $this->routeServices()->noStoreHeaders());
            return;
        }

        if ($path === '/internal/media-embeds/bandcamp-player') {
            (new \ForumRewrite\Http\BandcampPlayerController($this->routeServices(), new \ForumRewrite\View\BandcampPlayerResolver($this->projectRoot)))->resolve($method, $query);
            return;
        }

        if ($path === '/internal/instagram-clip/image') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::INSTAGRAM_CLIP_ENABLED)) {
                $this->routeServices()->sendText("Not found.\n", 404);
                return;
            }
            (new \ForumRewrite\Http\InstagramClipImageController($this->routeServices()))->image($method, $query);
            return;
        }

        if (preg_match('#^/internal/media-embeds/posters/([A-Za-z0-9_-]{11})\.jpg$#', $path, $posterMatch) === 1) {
            $this->mediaEmbedPreviewController()->poster($method, $posterMatch[1]);
            return;
        }

        if ($path === '/internal/media-embeds/warm-preview') {
            $this->mediaEmbedPreviewController()->warmPreview($method, $query);
            return;
        }

        if (is_dir($this->repositoryRoot . '/.git/signed-post-pending')) {
            $this->executionLock()->withExclusiveLock(function (): void {
                (new \ForumRewrite\Write\SignedPostTransaction($this->repositoryRoot))->recover();
            });
        }
        // Images need no read model. On public boards they keep loading while it rebuilds, for the
        // wait page's Zen meme and the saved copy; members-only boards keep their gate below.
        if (str_starts_with($path, '/images/') && !$this->approvedMembersOnlyEnabled()) {
            (new \ForumRewrite\Http\ImageController($this->routeServices(), $this->repositoryRoot, $this->featureFlags()))->serve($method, substr($path, strlen('/images/')));
            return;
        }

        \ForumRewrite\Support\RequestTiming::measure('read_model_check', fn () => $this->ensureReadModel());

        if ($path === '/local' && in_array($method, ['GET', 'HEAD'], true) && \ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER)) {
            $query = (string) parse_url($requestUri, PHP_URL_QUERY);
            header('Location: /local/' . ($query === '' ? '' : '?' . $query), true, 301);
            return;
        }
        if ($path === '/local/remote' && \ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER)) {
            (new \ForumRewrite\Http\LocalDevelopmentRemoteController($this->routeServices(), $this->localDevelopmentImport(),
                pullFactory: fn (): \ForumRewrite\Support\LocalMessagePull => new \ForumRewrite\Support\LocalMessagePull(
                    $this->privateMessageStore(),
                    new \ForumRewrite\Messaging\PrivateMessageHistorySyncStore(\ForumRewrite\Messaging\PrivateMessageHistorySyncDatabaseConfig::open($this->projectRoot, PrivateConfig::load($this->projectRoot))),
                    dirname(PrivateMessageDatabaseConfig::path($this->projectRoot, PrivateConfig::load($this->projectRoot))) . '/local_pull_progress.json',
                ),
                localStores: fn (): array => [$this->privateMessageStore(),
                    new \ForumRewrite\Messaging\PrivateMessageHistorySyncStore(\ForumRewrite\Messaging\PrivateMessageHistorySyncDatabaseConfig::open($this->projectRoot, PrivateConfig::load($this->projectRoot)))],
                connection: \ForumRewrite\Support\LocalConnection::forProject($this->projectRoot, PrivateConfig::load($this->projectRoot)),
            ))->handle($method);
            return;
        }
        if (\ForumRewrite\Support\LocalDevelopmentImport::isEntry($requestUri) && \ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER)) {
            (new \ForumRewrite\Http\LocalDevelopmentPageController($this->routeServices(),
                new \ForumRewrite\Support\LocalDevelopmentImport($this->repositoryRoot),
                $this->localImportRequests(),
                new \ForumRewrite\Import\LastImportSummary($this->repositoryRoot),
                \ForumRewrite\Support\FirstOperator::forProject($this->projectRoot, $this->repositoryRoot),
            ))->handle($method);
            return;
        }
        if (($method === 'GET' || $method === 'HEAD') && \ForumRewrite\Support\LocalDevelopmentImport::isHome($requestUri)
            && \ForumRewrite\SiteProfileRegistry::gettingStarted() && \ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER)
            && (new \ForumRewrite\Support\FreshLocalCopy(new \ForumRewrite\Import\LastImportSummary($this->repositoryRoot), fn (): \PDO => $this->routeServices()->pdo()))->isFresh()) {
            $this->sendHtml($this->renderGettingStarted(), 200, ['Cache-Control: no-store, private']);
            return;
        }

        // The home page's word address: from here on it is the home page, whichever one the site chose,
        // with the same views, feed, access rules and page theme as /. After Getting started, which a
        // fresh local copy shows only at a bare /.
        if ($path === '/home/' || $path === '/home') {
            $path = '/';
            $this->requestPath = $path;
        }

        if ($securityReviewRequest) {
            if (!$this->routeServices()->securityReviewAllowed()) {
                if (!str_starts_with($path, '/api/') && !\ForumRewrite\Http\AtomFeed::requested($query)) {
                    $this->sendHtml($this->routeServices()->renderPageTemplate(
                        'access_history_auth.php',
                        ['canSignIn' => $this->viewerSessions()->identityId() === '', 'authReturnTo' => $path . '?view=security', 'viewerProfile' => null],
                        'Access history', 'tools',
                        ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/private_site_auth.js', '/assets/access_history_auth.js'],
                        false,
                    ), 403, $this->routeServices()->noStoreHeaders());
                } else {
                    $this->sendText("Authenticated root-approved operator access required.\n", 403, $this->routeServices()->noStoreHeaders());
                }
                return;
            }
            if (\ForumRewrite\Http\AtomFeed::requested($query)) {
                $this->sendText("Operator security review is available as an authenticated page, not an RSS feed.\n", 406, $this->routeServices()->noStoreHeaders());
                return;
            }
            foreach ($this->routeServices()->noStoreHeaders() as $header) header($header);
        }


        $this->observeVisitorPageRequest($method, $path);

        // Gate the whole namespace before any messaging controller opens private storage.
        $messagingApi = $path === '/api/private_messages' || str_starts_with($path, '/api/private_messages/');
        $messagingPage = $path === '/messages' || str_starts_with($path, '/messages/');
        if (($messagingApi || $messagingPage) && !$this->featureFlags()->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED)) {
            $message = 'Private messaging is disabled on this server.';
            if ($messagingApi) {
                $this->sendJson(['status' => 'error', 'code' => 'messaging_disabled', 'error' => $message], 403, $this->routeServices()->noStoreHeaders());
            } else {
                $this->sendHtml($this->renderMessagePage('Messaging unavailable', 'Messaging unavailable', $message, 'messages'), 403, $this->routeServices()->noStoreHeaders());
            }
            return;
        }

        if ($this->approvedMembersOnlyEnabled() && $this->membersOnlyLobbyRedirect($method, $path, $query)) {
            $this->logLobbyGateDiagnostics('lobby_redirect', $method, $path);
            $this->sendRedirect('/lobby/', 'Entering lobby.', statusCode: 303, activeSection: 'account');
            return;
        }

        if ($this->approvedMembersOnlyEnabled() && !$this->membersOnlyRequestAllowed($method, $path)) {
            if (\ForumRewrite\Http\ApiErrors::isApi($path)) {
                $this->sendJson(['status'=>'error','code'=>'access_denied','error'=>'This instance requires an authenticated approved session. Use the existing registration, approval and authentication flow first.'],403);
                return;
            }
            if (!$this->isApplicationRoute($path)) {
                $this->notFound();
                return;
            }

            if ($this->shouldRenderAuthenticationResume($method, $path, $query)) {
                $this->logLobbyGateDiagnostics('resume', $method, $path);
                $this->sendHtml(
                    $this->renderAuthenticationResumePage(ResumeTarget::fromRequestUri($requestUri)),
                    401,
                );
                return;
            }

            $this->logLobbyGateDiagnostics('lobby_required_403', $method, $path);
            $this->sendHtml(
                $this->renderLobbyAccessRequiredPage(),
                403
            );
            return;
        }

        if (str_starts_with($path, \ForumRewrite\Http\AudioController::PATH_PREFIX)) {
            (new \ForumRewrite\Http\AudioController($this->routeServices(), $this->repositoryRoot, $this->featureFlags()))->serve($method, substr($path, strlen(\ForumRewrite\Http\AudioController::PATH_PREFIX)), $query);
            return;
        }

        if (str_starts_with($path, '/images/')) {
            (new \ForumRewrite\Http\ImageController($this->routeServices(), $this->repositoryRoot, $this->featureFlags()))->serve($method, substr($path, strlen('/images/')));
            return;
        }

        if ($path === '/api/set_identity_hint') {
            $this->identityHintController()->setIdentityHint($method, $query);
            return;
        }

        if ($path === '/api/clear_identity') {
            $sessionKey = $method === 'POST' ? $this->viewerSessions()->sessionKey() : '';
            $this->identityHintController()->clearIdentity($method);
            $this->forgetPushDevicesForSession($sessionKey);
            return;
        }

        if ($path === '/api/auth_challenge') {
            $this->authApiController()->authChallenge($method);
            return;
        }

        if ($path === '/api/authenticate_identity') {
            $this->authApiController()->authenticateIdentity($method, $query);
            return;
        }

        if ($path === '/api/auth_status') {
            $this->authApiController()->authenticationStatus($method);
            return;
        }

        if ($path === '/api/sign_in_readout') {
            $this->signInReadoutController()->readout($method);
            return;
        }

        if (in_array($path, ['/api/key_bootstrap_status', '/api/prepare_key_bootstrap', '/api/finalize_key_bootstrap'], true)) {
            $controller = new \ForumRewrite\Http\KeyBootstrapApiController($this->routeServices());
            match ($path) {
                '/api/key_bootstrap_status' => $controller->status($method),
                '/api/prepare_key_bootstrap' => $controller->prepare($method, $query),
                default => $controller->finalize($method, $query),
            };
            return;
        }

        if (str_starts_with($path, '/api/private_messages/history_sync/')) {
            (new \ForumRewrite\Http\PrivateMessageHistorySyncController($this->routeServices(), $this->authenticatedViewerProfile(...), function () {
                $config=PrivateConfig::load($this->projectRoot);
                $pdo=\ForumRewrite\Messaging\PrivateMessageHistorySyncDatabaseConfig::open($this->projectRoot,$config);
                return new \ForumRewrite\Messaging\PrivateMessageHistorySyncService($this->privateMessageStore(),new \ForumRewrite\Messaging\PrivateMessageHistorySyncStore($pdo),$this->routeServices()->pdo(),$this->repositoryRoot);
            }))->handle($method, substr($path,strlen('/api/private_messages/history_sync/')),$query);
            return;
        }

        if ($path === '/api/private_messages') {
            $this->privateMessageApiController()->send($method, $query);
            return;
        }

        if ($path === '/api/private_messages/inbox') {
            $this->privateMessageApiController()->inbox($method, $query);
            return;
        }

        if ($path === '/api/private_messages/export') {
            $this->privateMessageApiController()->export($method, $query);
            return;
        }

        if ($path === '/api/private_messages/sent') {
            $this->privateMessageApiController()->sent($method, $query);
            return;
        }

        if ($path === '/api/private_messages/conversation') {
            $this->privateMessageApiController()->conversation($method, $query);
            return;
        }

        if ($path === '/api/private_messages/unread') {
            $this->privateMessageApiController()->unread($method, $query);
            return;
        }
        if ($path === '/api/private_messages/read') {
            $this->privateMessageApiController()->read($method, $query);
            return;
        }

        if ($path === '/api/private_messages/conversations') {
            $this->privateMessageApiController()->conversations($method, $query);
            return;
        }

        if ($path === '/api/inbox/unread') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::INBOX_ENABLED)) {
                $this->sendJson(['status' => 'error', 'code' => 'inbox_disabled', 'error' => 'Unread is disabled on this server.'], 404, $this->routeServices()->noStoreHeaders());
                return;
            }
            $this->inboxPageController()->unread($method);
            return;
        }

        if ($path === '/api/inbox/catch_up') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::INBOX_ENABLED)) {
                $this->sendJson(['status' => 'error', 'code' => 'inbox_disabled', 'error' => 'Unread is disabled on this server.'], 404, $this->routeServices()->noStoreHeaders());
                return;
            }
            $this->inboxPageController()->apiCatchUp($method, $query);
            return;
        }

        if (in_array($path, ['/api/push/key', '/api/push/subscribe', '/api/push/unsubscribe', '/api/push/test', '/api/push/report'], true)) {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::PUSH_ENABLED)) {
                $this->sendJson(['status' => 'error', 'code' => 'push_disabled', 'error' => 'Notifications are off on this server.'], 404, $this->routeServices()->noStoreHeaders());
                return;
            }
            $controller = $this->pushApiController();
            match ($path) {
                '/api/push/key' => $controller->key($method),
                '/api/push/subscribe' => $controller->subscribe($method, $query),
                '/api/push/unsubscribe' => $controller->unsubscribe($method, $query),
                '/api/push/report' => $controller->report($method, $query),
                default => $controller->test($method, $query),
            };
            return;
        }

        // Inbox was the page's first name; its old address keeps working.
        if ($path === '/inbox' || $path === '/inbox/') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::INBOX_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $this->routeServices()->sendRedirect('/unread', 'Inbox is now Unread.', 301, [], 'inbox');
            return;
        }

        if ($path === '/unread' || $path === '/unread/') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::INBOX_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $this->inboxPageController()->show($method, $query);
            return;
        }

        if ($path === '/staged' || $path === '/staged/') {
            $this->stagedPageController()->show($method, $query);
            return;
        }

        if ($path === '/port' || $path === '/port/' || preg_match('#^/port/([a-f0-9]{12})$#D', $path, $portMatch) === 1) {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::THREAD_PORT_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            isset($portMatch[1]) ? $this->portPageController()->preview($method, $portMatch[1], $query) : $this->portPageController()->receive($method, $query);
            return;
        }

        if ($path === '/messages' || $path === '/messages/') {
            $this->privateMessagePageController()->conversations($method);
            return;
        }

        if ($path === '/api/private_messages/recipient_keys') {
            $this->privateMessageApiController()->recipientKeys($method, $query);
            return;
        }

        if ($path === '/messages/inbox') {
            $this->privateMessagePageController()->inbox($method);
            return;
        }

        if ($path === '/messages/sent') {
            $this->privateMessagePageController()->sent($method);
            return;
        }

        if (preg_match('#^/messages/conversation/([^/]+)/?$#', $path, $matches) === 1) {
            $this->privateMessagePageController()->conversation($method, $matches[1]);
            return;
        }

        if (preg_match('#^/account/confirm/([a-f0-9]{40})/?$#D', $path, $matches) === 1) {
            $this->privateMessagePageController()->confirmPage($method, $matches[1]);
            return;
        }

        if ($path === '/api/create_thread') {
            $this->writePostAndIdentityApiController()->createThread($method, $query);
            return;
        }

        if ($path === '/api/create_quote') {
            $this->writePostAndIdentityApiController()->createQuote($method, $query);
            return;
        }

        if ($path === '/api/prepare_thread') {
            $this->writePostAndIdentityApiController()->prepareThread($method, $query);
            return;
        }

        if ($path === '/api/prepare_quote') {
            $this->writePostAndIdentityApiController()->prepareQuote($method, $query);
            return;
        }

        if ($path === '/api/prepare_identity') {
            $this->writePostAndIdentityApiController()->prepareIdentity($method, $query);
            return;
        }

        if ($path === '/api/update_key') {
            $this->writePostAndIdentityApiController()->updateKey($method, $query);
            return;
        }

        if ($path === '/api/create_reply') {
            $this->writePostAndIdentityApiController()->createReply($method, $query);
            return;
        }

        if ($path === '/api/prepare_reply') {
            $this->writePostAndIdentityApiController()->prepareReply($method, $query);
            return;
        }

        if ($path === '/api/create_signed_post') {
            $this->writePostAndIdentityApiController()->createSignedPost($method, $query);
            return;
        }

        if ($path === '/api/create_pollyanna_post') {
            $this->writePostAndIdentityApiController()->createPollyannaPost($method, $query);
            return;
        }

        if ($path === '/api/create_prepared_post') {
            $this->writePostAndIdentityApiController()->createPreparedPost($method, $query);
            return;
        }

        if ($path === '/api/prepare_retraction') {
            $this->writePostAndIdentityApiController()->prepareRetraction($method, $query);
            return;
        }

        if ($path === '/api/create_prepared_retraction') {
            $this->writePostAndIdentityApiController()->createPreparedRetraction($method, $query);
            return;
        }

        if ($path === '/api/prepare_post_format') {
            $this->writePostAndIdentityApiController()->preparePostFormat($method, $query);
            return;
        }

        if ($path === '/api/create_prepared_post_format') {
            $this->writePostAndIdentityApiController()->createPreparedPostFormat($method, $query);
            return;
        }

        if ($path === '/api/create_identity') {
            $this->writePostAndIdentityApiController()->createIdentity($method, $query);
            return;
        }

        if ($path === '/api/analyze_post') {
            $this->postWorkflowApiController()->analyzePost($method, $query);
            return;
        }

        if ($path === '/api/score_post') {
            $this->postWorkflowApiController()->scorePost($method, $query);
            return;
        }

        if ($path === '/api/expand_agent_reply' || $path === '/api/agent_expansion_status') {
            $this->postWorkflowApiController()->scriptureExpansion($method, $query, $path === '/api/expand_agent_reply');
            return;
        }

        if ($path === '/api/generate_agent_reply') {
            $this->postWorkflowApiController()->generateAgentReply($method, $query);
            return;
        }

        if ($path === '/api/scripture_reply_status') {
            $this->postWorkflowApiController()->scriptureReplyStatus($method, $query);
            return;
        }

        if ($path === '/api/apply_thread_tag') {
            $this->tagApiController()->applyThreadTag($method, $query);
            return;
        }

        if ($path === '/api/apply_post_tag') {
            $this->tagApiController()->applyPostTag($method, $query);
            return;
        }

        if ($path === '/api/apply_signed_reaction') {
            $this->tagApiController()->applySignedReaction($method, $query);
            return;
        }

        if ($path === '/api/read_event_phrase') {
            (new \ForumRewrite\Http\EventPhraseApiController($this->routeServices(), $this->featureFlags()))->read($method, $query);
            return;
        }

        if ($path === '/api/feature_flags/navigation') {
            $this->toolsPageController()->featureFlagNavigation($method);
            return;
        }

        if ($path === '/api/prepare_high_traffic' || $path === '/api/finalize_high_traffic') {
            $this->toolsPageController()->highTrafficApi($method,$query,$path === '/api/finalize_high_traffic');
            return;
        }

        if ($path === '/api/preview_tagsets') {
            $this->toolsPageController()->previewTagsetsApi($method, $query);
            return;
        }

        if ($path === '/api/prepare_tagsets_change' || $path === '/api/finalize_tagsets_change') {
            $this->toolsPageController()->tagsetsChangeApi($method, $query, $path === '/api/finalize_tagsets_change');
            return;
        }

        if ($path === '/api/prepare_fastmod_rubrics' || $path === '/api/finalize_fastmod_rubrics') {
            $this->toolsPageController()->fastmodChangeApi($method, $query, $path === '/api/finalize_fastmod_rubrics');
            return;
        }

        if ($path === '/api/set_feature_flag') {
            $this->toolsPageController()->submitFeatureFlagApi($method, $query);
            return;
        }

        if ($path === '/api/prepare_feature_flag_change') {
            $this->toolsPageController()->prepareFeatureFlagChangeApi($method, $query);
            return;
        }

        if ($path === '/api/finalize_feature_flag_change') {
            $this->toolsPageController()->finalizeFeatureFlagChangeApi($method, $query);
            return;
        }

        if ($path === '/api/prepare_operator_grant' || $path === '/api/finalize_operator_grant') {
            $this->toolsPageController()->operatorGrantApi($method, $query, $path === '/api/finalize_operator_grant');
            return;
        }

        if ($path === '/api/prepare_attribution_cutoff' || $path === '/api/finalize_attribution_cutoff') {
            $this->toolsPageController()->attributionCutoffApi($method, $query, $path === '/api/finalize_attribution_cutoff');
            return;
        }

        if ($path === '/api/link_identity') {
            $this->composeAndAccountKeyController()->linkIdentityApi($method, $query);
            return;
        }

        if ($path === '/api/prepare_profile_name' || $path === '/api/finalize_profile_name') {
            $controller = $this->writePostAndIdentityApiController();
            if ($path === '/api/prepare_profile_name') $controller->prepareProfileName($method, $query);
            else $controller->finalizeProfileName($method, $query);
            return;
        }

        if ($path === '/api/approve_user') {
            $this->identityApprovalAndInvitationApiController()->approveUser($method);
            return;
        }

        if (in_array($path,['/api/prepare_private_access_confirmation','/api/confirm_private_access','/api/private_access_status'],true)) {
            $action = $path === '/api/private_access_status' ? 'status' : ($path === '/api/prepare_private_access_confirmation' ? 'prepare' : 'finalize');
            $this->identityApprovalAndInvitationApiController()->privateAccessConfirmation($method,$query,$action);
            return;
        }
        if (in_array($path,['/api/prepare_key_retirement','/api/finalize_key_retirement','/api/key_retirement_status'],true)) {
            $action = $path === '/api/key_retirement_status' ? 'status' : ($path === '/api/prepare_key_retirement' ? 'prepare' : 'finalize');
            $this->identityApprovalAndInvitationApiController()->keyRetirement($method,$query,$action);
            return;
        }

        if ($path === '/api/prepare_approval') {
            $this->identityApprovalAndInvitationApiController()->prepareApproval($method, $query);
            return;
        }

        if ($path === '/api/create_prepared_approval') {
            $this->identityApprovalAndInvitationApiController()->createPreparedApproval($method, $query);
            return;
        }

        if ($path === '/api/prepare_invitation') {
            $this->identityApprovalAndInvitationApiController()->prepareInvitation($method, $query);
            return;
        }

        if ($path === '/api/create_prepared_invitation') {
            $this->identityApprovalAndInvitationApiController()->createPreparedInvitation($method, $query);
            return;
        }

        if ($path === '/api/inspect_invitation') {
            $this->identityApprovalAndInvitationApiController()->inspectInvitation($method, $query);
            return;
        }

        if ($path === '/api/prepare_invitation_redemption') {
            $this->identityApprovalAndInvitationApiController()->prepareInvitationRedemption($method, $query);
            return;
        }

        if ($path === '/invites/' || $path === '/invites') {
            $this->sendHtml($this->lobbyController()->invitation($query), 200);
            return;
        }

        if ($path === '/compose/thread' && $method === 'POST') {
            $this->composeAndAccountKeyController()->submitComposeThread($query);
            return;
        }

        if ($path === '/add' && $method === 'POST') {
            $this->composeAndAccountKeyController()->submitComposeQuote($query);
            return;
        }

        if ($path === '/compose/reply' && $method === 'POST') {
            $this->composeAndAccountKeyController()->submitComposeReply($query);
            return;
        }

        if (($path === '/account/' || $path === '/account' || $path === '/account/key/' || $path === '/account/key') && $method === 'POST') {
            $this->composeAndAccountKeyController()->submitAccountKey($query);
            return;
        }

        if ($method === 'POST' && preg_match('#^/profiles/([^/]+)/approve/?$#', $path, $matches) === 1) {
            $this->handleApproveUserSubmit($matches[1], $query);
            return;
        }

        if (($path === '/tools/fastmod/' || $path === '/tools/fastmod') && $method === 'POST') {
            $this->toolsPageController()->fastmodSubmit($query);
            return;
        }

        if (($path === '/tools/operations/' || $path === '/tools/operations') && $method === 'POST') {
            $this->toolsPageController()->operationsSubmit($query);
            return;
        }

        if (($path === '/tools/deploy/' || $path === '/tools/deploy') && $method === 'POST') {
            $this->deployController()->submit($query);
            return;
        }

        if (($path === '/tools/import/' || $path === '/tools/import') && $method === 'POST'
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::INSTANCE_IMPORT_PAGE_ENABLED)) {
            $this->importController()->submit($query);
            return;
        }

        if (($path === '/tools/feature-flags/' || $path === '/tools/feature-flags') && $method === 'POST') {
            $this->toolsPageController()->submitFeatureFlagSubmit($query);
            return;
        }

        if ($path === '/tools/usage-log/upload' && $this->featureFlags()->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED)) {
            $this->usageReportsController()->upload(
                $method,
                $method === 'POST' ? (string) file_get_contents('php://input', length: 2 * \ForumRewrite\UsageReports\UsageReportStore::MAX_REPORT_BYTES + 1) : '',
                (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                time(),
            );
            return;
        }

        if ($path === '/api/get_like_state') {
            $this->apiTextController()->getLikeState($method, $query);
            return;
        }

        if ($method !== 'GET') {
            $this->sendHtml(
                $this->renderMessagePage(
                    'Method Not Allowed',
                    'Method Not Allowed',
                    'This address only accepts regular page visits, not form submissions.',
                    'none'
                ),
                405
            );
            return;
        }

        if ($this->qdbExperience()->rejects($path, $query)) {
            $this->notFound();
            return;
        }

        $qdbRoute = $this->qdbExperience()->dispatch($path, $query);
        if ($qdbRoute !== null) {
            $this->sendQdbExperienceResult($qdbRoute);
            return;
        }

        // A site whose home page is Gallery shows it at a bare /; the board stays at /threads/.
        if (($path === '/' || $path === '') && SiteProfileRegistry::homePage() === 'gallery'
            && array_intersect(['view', 'sort', 'with', 'page', 'format'], array_keys($query)) === []
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::IMAGE_GALLERY_ENABLED)) {
            $this->sendHtml((new \ForumRewrite\Http\RecentPageController($this->routeServices()))->gallery(title: SiteProfileRegistry::homeTitle()), 200);
            return;
        }

        // A site whose home page is discoveries shows its newest discovery at a bare /; the board
        // stays at /threads/. With the flag off, no discoveries or any error, / falls through to the board.
        if (($path === '/' || $path === '') && SiteProfileRegistry::homePage() === 'discoveries'
            && array_intersect(['view', 'sort', 'with', 'page', 'format'], array_keys($query)) === []
            && !$this->qdbExperience()->isEnabled()) {
            $html = (new \ForumRewrite\Http\DiscoveriesPageController($this->routeServices()))->render();
            if ($html !== null) {
                $this->sendHtml($html, 200);
                return;
            }
        }

        if ($path === '/' || $path === '' || $path === '/threads/' || $path === '/threads') {
            if (\ForumRewrite\Http\AtomFeed::requested($query)) {
                $this->sendFeed(
                    $this->qdbExperience()->isEnabled()
                        ? $this->qdbExperience()->rss()
                        : $this->boardPageController()->rss(),
                    200,
                );
                return;
            }

            $tag = in_array($path, ['/threads', '/threads/'], true) ? BoardViewOptions::normalizeTag($query['tag'] ?? null) : '';
            $location = $this->qdbExperience()->isEnabled() ? null : $this->boardPageController()->listWithLocation(
                (string) ($query['view'] ?? ''),
                (string) ($query['sort'] ?? 'newest'),
                $query['with'] ?? null,
                $tag,
            );
            if ($location !== null) {
                $this->sendRedirect($location, 'Opening that thread on the board.', 303, activeSection: 'board');
                return;
            }
            $this->sendHtml(
                $this->boardPageController()->board(
                    (string) ($query['view'] ?? ''),
                    (string) ($query['sort'] ?? 'newest'),
                    listPage: $query['page'] ?? null,
                    tag: $tag,
                    // The Zen memes open the home page only: not /threads/, and not a chosen view or sort.
                    zenHome: ($path === '/' || $path === '') && !isset($query['view']) && !isset($query['sort']),
                ),
                200
            );
            return;
        }

        if ($path === '/start/' || $path === '/start') {
            if (!\ForumRewrite\SiteProfileRegistry::gettingStarted()) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml($this->renderGettingStarted(), 200);
            return;
        }

        if ($path === '/find-your-people/' || $path === '/find-your-people' || str_starts_with($path, '/find-your-people/rooms/')) {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::THREE_TAPS_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            if (str_starts_with($path, '/find-your-people/rooms/')) {
                $roomKey = trim(substr($path, strlen('/find-your-people/rooms/')), '/');
                $threadId = (new \ForumRewrite\Support\ThreeTapsRoomSeeder(\ForumRewrite\Support\ThreeTapsRooms::shipped()))->existing($this->pdo())[$roomKey] ?? null;
                if ($threadId === null) {
                    $this->routeServices()->notFound();
                    return;
                }
                $this->sendRedirect('/threads/' . rawurlencode($threadId), 'Opening that room.', 303, activeSection: 'board');
                return;
            }
            $controller = new \ForumRewrite\Http\ThreeTapsPageController($this->renderPageTemplate(...), $this->pdo(), \ForumRewrite\Support\ThreeTapsRooms::shipped());
            $given = \ForumRewrite\Http\ThreeTapsPageController::answersFromQuery($query);
            $outcome = $given === null ? [] : $controller->resolve($given);
            if (isset($outcome['location'])) {
                $this->sendRedirect($outcome['location'], 'Opening your room.', 303, activeSection: 'board');
                return;
            }
            $this->sendHtml($controller->render($outcome['error'] ?? null), 200);
            return;
        }

        if ($path === '/about/' || $path === '/about') {
            $this->sendHtml($this->renderAbout(), 200);
            return;
        }

        if (in_array($path, ['/agent/', '/agent', '/agent/start/', '/agent/start'], true)) {
            if (!$this->renderer()->agentPageEnabled()) {
                $this->routeServices()->notFound();
                return;
            }
            if ($path === '/agent/start/' || $path === '/agent/start') {
                $controller = new \ForumRewrite\Http\AgentPageController($this->renderPageTemplate(...), $this->pdo());
                $this->sendHtml($controller->renderStart($this->approvedMembersOnlyEnabled(), $query['sort'] ?? null), 200);
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\AgentPageController($this->renderPageTemplate(...), $this->pdo()))->render($query['sort'] ?? null, $query['tag'] ?? null), 200);
            return;
        }

        if ($path === \ForumRewrite\Host\SavedWaitPage::RENDER_ROUTE) {
            // Only the CLI render worker renders the wait page to save it; visitors never see its slots.
            if (PHP_SAPI !== 'cli' || $method !== 'GET') {
                $this->sendText("Not found.\n", 404);
                return;
            }
            // The top Zen meme, saved with the page; its image is copied beside it by SavedWaitPage::refresh().
            $zen = \ForumRewrite\View\ZenStripModule::load($this->pdo(), $this->repositoryRoot, $this->featureFlags(), 1);
            $this->sendHtml($this->renderPageTemplate('wait.php', ['meme' => $zen['threads'][0] ?? null], \ForumRewrite\Host\SavedWaitPage::TITLE_SLOT, ''), 200);
            return;
        }

        if ($path === '/themes/' || $path === '/themes') {
            $this->sendHtml((new \ForumRewrite\Http\ThemeCatalogPageController($this->renderPageTemplate(...), $this->projectRoot, $this->featureFlags()))->render(), 200);
            return;
        }

        if (str_starts_with($path, '/docs/_download/')) {
            $sourcePath = \ForumRewrite\Docs\PlatformDocsCatalog::normalizePath(substr($path, strlen('/docs/_download/')));
            $file = $sourcePath === null ? null : \ForumRewrite\Docs\PlatformDocsCatalog::resolveSource($this->projectRoot, $sourcePath);
            if ($file === null) {
                $this->sendHtml($this->platformDocsController()->missing(), 404);
                return;
            }
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
            $this->routeServices()->sendDownload($file, 'application/octet-stream', basename($sourcePath));
            return;
        }

        if ($path === '/docs/_missing.html') {
            $this->sendHtml($this->platformDocsController()->missing(), 200);
            return;
        }

        if ($path === '/docs/_search.html') {
            $this->sendHtml($this->platformDocsController()->index([], true), 200);
            return;
        }

        if ($path === '/docs/_search.json') {
            $this->sendJson(['entries' => \ForumRewrite\Docs\PlatformDocsCatalog::inventory($this->projectRoot)], 200);
            return;
        }

        if ($path === '/docs/' || $path === '/docs') {
            $this->sendHtml($this->platformDocsController()->index($query), 200);
            return;
        }

        if (preg_match('#^/docs/(.+)$#', $path, $matches) === 1) {
            try {
                $document = $this->platformDocsController()->document($matches[1], $query);
            } catch (\ForumRewrite\Docs\MarkdownRenderingUnavailable $error) {
                error_log($error->getMessage() . ' ' . $error->getPrevious()?->getMessage());
                $this->sendHtml($this->routeServices()->renderMessagePage(
                    'Documentation unavailable',
                    'Documentation unavailable',
                    'The document could not be rendered. Retry after the operator restores the complete application package.',
                    'tools',
                ), 503, ['Retry-After' => '60']);
                return;
            }
            if ($document === null) {
                $this->sendHtml($this->platformDocsController()->missing(), 404);
                return;
            }

            $this->sendHtml($document, 200);
            return;
        }

        if ($path === '/lobby/' || $path === '/lobby') {
            $this->sendHtml($this->lobbyController()->lobby(), 200);
            return;
        }

        if ($path === '/instance/' || $path === '/instance' || $path === '/backup/' || $path === '/backup' || $path === '/tools/backup/' || $path === '/tools/backup') {
            $this->sendHtml($this->instancePageController()->renderBackup(), 200);
            return;
        }

        if ($path === '/tools/sqlite/' || $path === '/tools/sqlite') {
            $this->sendHtml($this->toolsPageController()->sqliteViewer(), 200);
            return;
        }

        // Private sites: the members' gate above has passed, so this viewer is an approved
        // member. The public path in FrontController stays off here; this copy is never shared.
        if ($this->approvedMembersOnlyEnabled() && ($method === 'GET' || $method === 'HEAD')
            && ($path === '/offline/snapshot.sqlite3' || $path === '/offline/update.sqlite3')) {
            $this->sendMembersOfflineSnapshot($path === '/offline/update.sqlite3');
            return;
        }

        // Offline image packs (offline_images): the part of one pack that a device does not have yet.
        // On a private site the members' gate above has passed.
        if (($method === 'GET' || $method === 'HEAD') && preg_match('#^/offline/images/(newest|[1-9][0-9]{0,8})\.pack$#D', $path, $matches) === 1) {
            $this->sendOfflineImagePack($matches[1], isset($query['from']) && ctype_digit((string) $query['from']) ? (int) $query['from'] : 0);
            return;
        }

        if ($path === '/offline/reader/' || $path === '/offline/reader') {
            $this->sendHtml($this->offlineReaderController()->reader(), 200);
            return;
        }

        if ($path === '/offline/missing/' || $path === '/offline/missing') {
            $this->sendHtml($this->offlineReaderController()->missing(), 200);
            return;
        }

        if ($path === '/offline/' || $path === '/offline') {
            $this->sendHtml($this->offlineReaderController()->health(), 200);
            return;
        }

        if ($path === '/tools/llm-exchanges/' || $path === '/tools/llm-exchanges') {
            $this->llmExchangesController()->list();
            return;
        }

        if (preg_match('#^/tools/llm-exchanges/(\d+)/?$#', $path, $matches) === 1) {
            $this->llmExchangesController()->detail((int) $matches[1]);
            return;
        }

        if (in_array($path, ['/downloads/images.zip', '/downloads/images.tar'], true)) {
            $this->instancePageController()->downloadImageBackup($method, 'images', isset($query['revision']) ? (string) $query['revision'] : null, $path === '/downloads/images.tar' ? 'tar' : 'zip');
            return;
        }

        if ($path === '/downloads/repository.tar.gz') {
            $this->instancePageController()->downloadRepository($method, 'tar.gz', isset($query['revision']) ? (string) $query['revision'] : null);
            return;
        }

        if ($path === '/downloads/repository.zip') {
            $this->instancePageController()->downloadRepository($method, 'zip', isset($query['revision']) ? (string) $query['revision'] : null);
            return;
        }

        if ($path === '/downloads/read_model.sqlite3') {
            $this->instancePageController()->downloadReadModelDatabase($method);
            return;
        }

        if ($path === '/downloads/sqlite_query_catalog.sql') {
            $this->instancePageController()->downloadSqliteQueryCatalog($method);
            return;
        }

        if ($path === '/recent/' || $path === '/recent') {
            $location = (new \ForumRewrite\Http\RecentPageController($this->routeServices()))->withLocation('recent', $query['with'] ?? null);
            if ($location !== null) {
                $this->sendRedirect($location, 'Opening that post in Recent.', 303, activeSection: 'recent');
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\RecentPageController($this->routeServices()))->board($query['page'] ?? null), 200);
            return;
        }

        if ($path === '/gallery/' || $path === '/gallery') {
            $flags = $this->featureFlags();
            $galleryEnabled = $flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::IMAGE_GALLERY_ENABLED);
            $controller = new \ForumRewrite\Http\RecentPageController($this->routeServices());
            if (($query['view'] ?? null) === 'zen') {
                $tags = SiteProfileRegistry::zenStripTags();
                if ($tags === [] || !$flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::ZEN_STRIP_ENABLED)) {
                    $this->routeServices()->notFound();
                } elseif (!$galleryEnabled) {
                    $this->sendRedirect('/tags/' . implode('+', $tags), 'Opening the Zen meme threads.', 302, activeSection: 'board');
                } else {
                    $this->sendHtml($controller->zenGallery($tags, $query['page'] ?? null), 200);
                }
                return;
            }
            if (!$galleryEnabled) {
                $this->routeServices()->notFound();
                return;
            }
            $location = $controller->withLocation('gallery', $query['with'] ?? null);
            if ($location !== null) {
                $this->sendRedirect($location, 'Opening that post in Gallery.', 303, activeSection: 'gallery');
                return;
            }
            $this->sendHtml($controller->gallery($query['page'] ?? null), 200);
            return;
        }

        if ($path === '/toys' || str_starts_with($path, '/toys/')) {
            $toys = $this->featureFlags()->isEnabled(FeatureFlagRegistry::TOYS_ENABLED)
                ? new \ForumRewrite\Http\ToysPageController($this->routeServices(), $this->projectRoot . '/public')
                : null;
            // What a toy is given of the site (toy_data): plain text, answered live, the same for everyone.
            $list = str_ends_with($path, '/data.txt') ? $toys?->data($path, fn (string $threadId): array => $this->fetchThreadPosts($threadId)) : null;
            if ($list !== null) {
                $this->routeServices()->sendText($list, 200, ['Cache-Control: no-cache']);
                return;
            }
            $html = $toys?->page($path);
            if ($html === null) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml($html, 200);
            return;
        }

        // Music was the page's first address; every old /music address keeps working.
        if ($path === '/music' || str_starts_with($path, '/music/')) {
            if (!SiteProfileRegistry::musicSection()) {
                $this->routeServices()->notFound();
                return;
            }
            $queryString = (string) parse_url($requestUri, PHP_URL_QUERY);
            $location = '/tracks' . substr($path, strlen('/music')) . ($queryString === '' ? '' : '?' . $queryString);
            $this->sendRedirect($location, 'Music is now at /tracks/.', 301, activeSection: 'music');
            return;
        }

        if ($path === '/tracks/slides/added.txt') {
            if (!SiteProfileRegistry::musicSection()
                || !$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_SLIDES_ENABLED)
                || !$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_QUEUE_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $answer = (new \ForumRewrite\Http\MusicPageController($this->routeServices()))->added($query['after'] ?? null);
            // The answer changes with every share, so a browser or proxy must ask again each time.
            $this->sendText($answer['text'], $answer['status'], ['Cache-Control: no-store']);
            return;
        }

        if ($path === '/tracks/slides' || preg_match('#^/tracks/slides/([^/]*)$#', $path, $slideMatch) === 1) {
            if (!SiteProfileRegistry::musicSection() || !$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_SLIDES_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $slideId = rawurldecode((string) ($slideMatch[1] ?? ''));
            $result = (new \ForumRewrite\Http\MusicPageController($this->routeServices()))->slides($slideId === '' ? null : $slideId);
            if (isset($result['location'])) {
                $this->sendRedirect($result['location'], 'Opening the queue from its newest track.', 303, activeSection: 'music');
                return;
            }
            $this->sendHtml((string) $result['html'], $result['status']);
            return;
        }

        if ($path === '/tracks/' || $path === '/tracks') {
            if (!SiteProfileRegistry::musicSection()) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\MusicPageController($this->routeServices()))->page($query['page'] ?? null, $query['queued'] ?? null), 200);
            return;
        }

        if ($path === '/backlog' || $path === '/backlog/') {
            if (!$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::BACKLOG_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\BacklogPageController($this->routeServices(), $this->projectRoot))->list($query, $this->resolveViewerProfileFromIdentityHint()), 200);
            return;
        }

        if ($path === '/backlog/board' || $path === '/backlog/board/') {
            if (!$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::BACKLOG_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\BacklogPageController($this->routeServices(), $this->projectRoot))->board($query), 200);
            return;
        }

        if ($path === '/backlog/plans' || $path === '/backlog/plans/' || $path === '/backlog/plans.txt') {
            if (!$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::BACKLOG_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $backlog = new \ForumRewrite\Http\BacklogPageController($this->routeServices(), $this->projectRoot);
            if ($path === '/backlog/plans.txt') {
                $this->sendText($backlog->plansText(), 200, ['Cache-Control: no-cache']);
                return;
            }
            $this->sendHtml($backlog->plans(), 200);
            return;
        }

        if ($path === '/backlog.txt' || $path === '/backlog/start.txt' || $path === '/backlog/claims.txt') {
            if (!$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::BACKLOG_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $backlog = new \ForumRewrite\Http\BacklogPageController($this->routeServices(), $this->projectRoot);
            // These answers change as claims are posted, so a browser or proxy must ask again each time.
            $fresh = ['Cache-Control: no-cache'];
            if ($path === '/backlog.txt') {
                $this->sendText($backlog->listText($query), 200, $fresh);
                return;
            }
            $answer = $path === '/backlog/claims.txt' ? $backlog->claimsText($query) : $backlog->startText($query);
            $this->sendText($answer['text'], $answer['status'], [...$fresh, ...$answer['headers']]);
            return;
        }

        if (preg_match('#^/backlog/(PF-\d{8}-[FBO]\d{2,})(\.txt|/)?$#D', $path, $matches) === 1) {
            if (!$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::BACKLOG_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $backlog = new \ForumRewrite\Http\BacklogPageController($this->routeServices(), $this->projectRoot);
            if (($matches[2] ?? '') === '.txt') {
                $text = $backlog->itemText($matches[1]);
                $this->sendText($text ?? "No such backlog item.\nThe list is at /backlog.txt.\n", $text === null ? 404 : 200, ['Cache-Control: no-cache']);
                return;
            }
            $html = $backlog->item($matches[1], $this->resolveViewerProfileFromIdentityHint());
            $this->sendHtml($html ?? $this->renderMessagePage('Not Found', 'Not Found', 'No such backlog item.', 'tools'), $html === null ? 404 : 200);
            return;
        }

        if ($path === '/backlog/start' || $path === '/backlog/start/') {
            if (!$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::BACKLOG_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $tidy = \ForumRewrite\Http\BacklogPageController::startRedirect($query, $requestUri);
            if ($tidy !== null) {
                $this->sendRedirect($tidy, $tidy === '/backlog' ? 'Pick at least one item to start.' : 'Opening the start page.', 303, [], 'tools');
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\BacklogPageController($this->routeServices(), $this->projectRoot))->start($query, $this->resolveViewerProfileFromIdentityHint()), 200);
            return;
        }

        if ($path === '/support/' || $path === '/support') {
            $supportThreadId = \ForumRewrite\Support\SupportThread::resolve($this->repositoryRoot, $this->databasePath);
            if ($supportThreadId === null || !$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PLEDGES_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml((new \ForumRewrite\Http\SupportPageController($this->routeServices(), $this->fetchThreadPosts(...)))->page($supportThreadId), 200);
            return;
        }

        if ($path === '/guestbook/' || $path === '/guestbook') {
            $guestbookThreadId = \ForumRewrite\Http\GuestbookPageController::threadId();
            if ($guestbookThreadId === null || !$this->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::GUESTBOOK_ENABLED)) {
                $this->routeServices()->notFound();
                return;
            }
            $html = (new \ForumRewrite\Http\GuestbookPageController($this->routeServices()))->book($guestbookThreadId, $query['page'] ?? null);
            if ($html === null) {
                $this->routeServices()->notFound();
                return;
            }
            $this->sendHtml($html, 200);
            return;
        }

        if ($path === '/activity/' || $path === '/activity') {
            if (\ForumRewrite\Http\AtomFeed::requested($query)) {
                $this->sendFeed($this->activityPageController()->rss((string) ($query['view'] ?? 'all')), 200);
                return;
            }

            $this->sendHtml($this->activityPageController()->board((string) ($query['view'] ?? 'all'), $query['page'] ?? null), 200, $securityReviewRequest ? $this->routeServices()->noStoreHeaders() : []);
            return;
        }

        if (preg_match('#^/approvals/root/([^/]+)/?$#', $path, $matches) === 1) {
            (new \ForumRewrite\Http\RootApprovalPageController($this->routeServices(), $this->repositoryRoot))->show($matches[1]);
            return;
        }

        if (preg_match('#^/tools/feature-flags/changes/([^/]+)/?$#', $path, $matches) === 1) {
            (new \ForumRewrite\Http\FeatureFlagChangePageController($this->routeServices(), $this->repositoryRoot))->show($matches[1]);
            return;
        }

        if (preg_match('#^/source/current/(.+)$#', $path, $matches) === 1) {
            $this->sourceFileController()->currentFile($matches[1]);
            return;
        }

        if (preg_match('#^/source/blob/([^/]+)/(.+)$#', $path, $matches) === 1) {
            $this->sourceFileController()->blob($matches[1], $matches[2]);
            return;
        }

        if (preg_match('#^/source/commits/([^/]+)$#', $path, $matches) === 1) {
            $this->sourceFileController()->commit($matches[1]);
            return;
        }

        // User Access lives on Users › Waiting; the old Tools addresses lead there.
        if (in_array($path, ['/tools/user-access', '/tools/user-access/', '/tools/user-access/pending', '/tools/user-access/pending/'], true)) {
            $this->routeServices()->sendRedirect('/users/pending', 'User Access is now Users › Waiting.', 301, $this->routeServices()->noStoreHeaders(), 'profiles');
            return;
        }
        if ($method === 'GET' && preg_match('#^/tools/user-access/profiles/([^/]+)/?$#', $path, $matches) === 1) {
            $html = $this->userAccessController()->profile($matches[1], $query);
            $this->sendHtml($html ?? $this->renderMessagePage('Not Found', 'Not Found', 'Account key not found.', 'tools'), $html === null ? 404 : 200, $this->routeServices()->noStoreHeaders());
            return;
        }
        if ($method === 'GET' && preg_match('#^/tools/user-access/accounts/([^/]+)/?$#', $path, $matches) === 1) {
            $html = $this->userAccessController()->account($matches[1], $query);
            $this->sendHtml($html ?? $this->renderMessagePage('Not Found', 'Not Found', 'Account not found.', 'tools'), $html === null ? 404 : 200, $this->routeServices()->noStoreHeaders());
            return;
        }

        if ($path === '/users/pending/' || $path === '/users/pending') {
            $this->userAccessController()->waiting($method, $query);
            return;
        }

        if ($path === '/users/' || $path === '/users') {
            $this->sendHtml($this->profilePageController()->directory($query), 200);
            return;
        }

        if ($path === '/tags/' || $path === '/tags') {
            $this->sendHtml($this->tagsPageController()->index(), 200);
            return;
        }

        if ($path === '/tools/' || $path === '/tools') {
            $this->sendHtml($this->toolsPageController()->index(), 200);
            return;
        }

        if ($path === '/tools/status.txt') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::OPERATOR_COCKPIT_ENABLED)) {
                $this->notFound();
                return;
            }
            $this->sendText(\ForumRewrite\Cockpit\StatusBoard::toText($this->operatorStatusResults()), 200, ['Cache-Control: no-store']);
            return;
        }

        if ($path === '/tools/bookmarklets/' || $path === '/tools/bookmarklets') {
            $this->sendHtml($this->toolsPageController()->bookmarklets(), 200);
            return;
        }

        if (preg_match('#^/tools/bookmarklets/([a-z]+(?:-[a-z]+)*)\.txt$#D', $path, $bookmarklet) === 1) {
            $text = $this->toolsPageController()->bookmarkletText($bookmarklet[1], \ForumRewrite\View\TemplateRenderer::requestOrigin());
            if ($text === null) {
                $this->notFound();
                return;
            }
            $this->sendText($text, 200, ['Cache-Control: no-store']);
            return;
        }

        if ($path === '/tools/preferences/' || $path === '/tools/preferences') {
            $this->sendHtml($this->toolsPageController()->preferences(), 200);
            return;
        }

        if ($path === '/tools/tag-unlocks/' || $path === '/tools/tag-unlocks') {
            $this->sendHtml($this->toolsPageController()->tagUnlocks(), 200);
            return;
        }

        if ($path === '/tools/outbox/' || $path === '/tools/outbox') {
            $this->sendHtml($this->toolsPageController()->outbox(), 200);
            return;
        }

        if (($path === '/tools/history/' || $path === '/tools/history')
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::VISIT_HISTORY_ENABLED)) {
            $this->sendHtml($this->toolsPageController()->history(), 200);
            return;
        }

        if (($path === '/tools/usage-log/' || $path === '/tools/usage-log')
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED)) {
            $this->usageReportsController()->log();
            return;
        }

        if ($path === '/tools/codebase/' || $path === '/tools/codebase') {
            $this->sendHtml($this->codebaseStateController()->render(), 200);
            return;
        }

        if ($path === '/tools/visitor-statistics/' || $path === '/tools/visitor-statistics') {
            $this->visitorStatisticsController()->render($query);
            return;
        }

        if (($path === '/tools/push-reports/' || $path === '/tools/push-reports')
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::PUSH_ENABLED)) {
            $this->pushApiController()->reportsPage($this->routeServices()->profileIsActiveOperator($this->authenticatedViewerProfile()));
            return;
        }

        if (($path === '/tools/usage-reports/' || $path === '/tools/usage-reports')
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED)) {
            $this->usageReportsController()->summary($query);
            return;
        }

        if ($path === '/tools/fastmod/' || $path === '/tools/fastmod') {
            $this->sendHtml($this->toolsPageController()->fastmod(), 200);
            return;
        }

        if ($path === '/tools/feature-flags/' || $path === '/tools/feature-flags') {
            $this->sendHtml($this->toolsPageController()->featureFlags(), 200);
            return;
        }

        if ($path === '/tools/operations/' || $path === '/tools/operations') {
            $this->sendHtml($this->toolsPageController()->operations(), 200);
            return;
        }

        if ($path === '/tools/deploy/' || $path === '/tools/deploy') {
            $this->sendHtml($this->deployController()->render(), 200, ['Cache-Control: no-store']);
            return;
        }

        if (($path === '/tools/import/' || $path === '/tools/import')
            && $this->featureFlags()->isEnabled(FeatureFlagRegistry::INSTANCE_IMPORT_PAGE_ENABLED)) {
            $this->sendHtml($this->importController()->render(), 200, ['Cache-Control: no-store']);
            return;
        }

        if ($path === '/compose/thread') {
            $this->sendHtml($this->composeAndAccountKeyController()->composeThread($query), 200);
            return;
        }

        if ($path === '/compose/reply') {
            $this->sendHtml($this->composeAndAccountKeyController()->composeReply($query), 200);
            return;
        }

        if ($path === '/account/' || $path === '/account' || $path === '/account/key/' || $path === '/account/key') {
            $this->sendHtml($this->composeAndAccountKeyController()->accountKey(), 200);
            return;
        }
        if ($path === '/account/sign-in/' || $path === '/account/sign-in') {
            $this->sendHtml($this->signInReadoutController()->page(), 200);
            return;
        }
        if ($path === '/account/key/share' && in_array($method, ['GET', 'HEAD'], true)) {
            $this->sendHtml($this->composeAndAccountKeyController()->accountKeyShare($query), 200);
            return;
        }

        if ($path === '/api/' || $path === '/api') {
            $this->apiTextController()->index();
            return;
        }

        if ($path === '/discover.txt') {
            $this->apiTextController()->discover($query);
            return;
        }

        if ($path === '/api/search') {
            $this->apiTextController()->search($query['q'] ?? null, $query['page'] ?? null);
            return;
        }

        if ($path === '/api/list_index') {
            $this->apiTextController()->listIndex();
            return;
        }

        if ($path === '/api/checkin') {
            if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::AGENT_CHECKIN_ENABLED)) {
                $this->sendText("error=The agent check-in is disabled on this server.\n", 404, $this->routeServices()->noStoreHeaders());
                return;
            }
            $this->agentCheckinController()->show($method, $query);
            return;
        }

        if ($path === '/api/get_thread') {
            $this->apiTextController()->getThread((string) ($query['thread_id'] ?? ''), ($query['include_authors'] ?? '') === '1');
            return;
        }

        if ($path === '/api/get_post') {
            $this->apiTextController()->getPost((string) ($query['post_id'] ?? ''));
            return;
        }

        if ($path === '/api/pending_keys') {
            $this->apiTextController()->pendingKeys($method);
            return;
        }

        if ($path === '/api/get_profile') {
            $this->apiTextController()->getProfile(
                trim((string) ($query['profile_slug'] ?? '')),
                trim((string) ($query['identity_id'] ?? '')),
            );
            return;
        }

        if ($path === '/api/forte_activity_page') {
            $this->forteActivityController()->paginationPage($query);
            return;
        }

        if ($path === '/api/forte_activity_detail') {
            $this->forteActivityController()->activityDetail($query);
            return;
        }

        if ($path === '/api/forte_commit_detail') {
            $this->forteActivityController()->commitDetail($query);
            return;
        }

        if ($path === '/api/get_forte_content_summary') {
            $this->forteContentAndUserDetailApiController()->contentSummary($query);
            return;
        }

        if ($path === '/api/forte_thread_detail') {
            $this->forteBoardController()->threadDetail(
                (string) ($query['thread_id'] ?? ''),
                (string) ($query['created_post_id'] ?? ''),
            );
            return;
        }

        if ($path === '/api/forte_thread_list') {
            $this->forteBoardController()->threadList();
            return;
        }

        if ($path === '/api/forte_user_detail') {
            $this->forteContentAndUserDetailApiController()->userDetail($query);
            return;
        }

        if ($path === '/api/get_username') {
            $usernameToken = strtolower(trim((string) ($query['username'] ?? '')));
            $this->apiTextController()->getUsername(
                $usernameToken,
                preg_match('/^[a-z0-9._-]{1,64}$/', $usernameToken) === 1 ? ProfileRepository::byUsernameToken($this->pdo(), $usernameToken) : [],
            );
            return;
        }

        if ($path === '/api/get_username_claim_cta') {
            $this->apiTextController()->usernameClaimCta();
            return;
        }

        if ($path === '/api/read_model_status') {
            $this->sendText($this->codebaseStateController()->apiStatus(), 200);
            return;
        }

        if (preg_match('#^/threads/([^/]+)\.ics$#', $path, $matches) === 1) {
            $ics = $this->calendarPageController()->eventFile($matches[1]);
            if ($ics !== null) {
                $this->sendText($ics, 200, [
                    'Content-Type: text/calendar; charset=utf-8',
                    'Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $matches[1]) . '.ics"',
                ]);
                return;
            }
        }

        if (preg_match('#^/threads/([^/]+)/?$#', $path, $matches) === 1) {
            if (\ForumRewrite\Http\AtomFeed::requested($query)) {
                $xml = $this->threadAndPostPageController()->threadFeed($matches[1]);
                if ($xml === null) {
                    $this->notFound();
                    return;
                }

                $this->sendFeed($xml, 200);
                return;
            }

            $html = $this->threadAndPostPageController()->thread($matches[1], (string) ($query['created_post_id'] ?? ''));
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/forte/?$#', $path) === 1) {
            $this->sendHtml($this->forteBoardController()->board(
                (string) ($query['tag'] ?? ''),
                (string) ($query['sort'] ?? ''),
                (string) ($query['dir'] ?? ''),
                (string) ($query['selected'] ?? ''),
                (string) ($query['created_post_id'] ?? ''),
            ), 200);
            return;
        }

        if ($path === '/forte/users/' || $path === '/forte/users') {
            $this->sendHtml($this->forteUserDirectoryController()->directory(
                (string) ($query['view'] ?? ''),
                (string) ($query['selected'] ?? ''),
                (string) ($query['sort'] ?? ''),
                (string) ($query['dir'] ?? ''),
            ), 200);
            return;
        }

        if ($path === '/forte/activity/' || $path === '/forte/activity') {
            $this->sendHtml($this->forteActivityController()->board(
                (string) ($query['view'] ?? ''),
                (string) ($query['selected'] ?? ''),
                (string) ($query['sort'] ?? ''),
                (string) ($query['dir'] ?? ''),
            ), 200, $securityReviewRequest ? $this->routeServices()->noStoreHeaders() : []);
            return;
        }

        if (preg_match('#^/forte/profiles/([^/]+)/?$#', $path, $matches) === 1) {
            $html = $this->forteProfileController()->profile($matches[1]);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/forte/user/([^/]+)/?$#', $path, $matches) === 1) {
            $html = $this->forteProfileController()->username($matches[1], $query);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if ($path === '/search') {
            $location = $this->boardPageController()->searchWithLocation($query['q'] ?? null, $query['with'] ?? null);
            if ($location !== null) {
                $this->sendRedirect($location, 'Opening that thread in the results.', 303, activeSection: 'search');
                return;
            }
            $this->sendHtml($this->boardPageController()->search($query['q'] ?? null, $query['page'] ?? null), 200);
            return;
        }

        if (preg_match('#^/calendar(?:/([a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*))?\.ics$#', $path, $matches) === 1) {
            $ics = $this->calendarPageController()->feed(($matches[1] ?? '') !== '' ? $matches[1] : null);
            if ($ics === null) {
                $this->notFound();
                return;
            }

            $this->sendText($ics, 200, ['Content-Type: text/calendar; charset=utf-8', 'Cache-Control: public, max-age=300']);
            return;
        }

        if ($path === '/calendar' || $path === '/calendar/') {
            $this->sendHtml($this->calendarPageController()->grid(null, $query['month'] ?? null), 200);
            return;
        }

        if (preg_match('#^/calendar/(?:([a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*)/)?(\d{4}-\d{2}-\d{2})/?$#', $path, $matches) === 1) {
            $html = $this->calendarPageController()->day($matches[1] !== '' ? $matches[1] : null, $matches[2]);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/calendar/([a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*)/?$#', $path, $matches) === 1) {
            $this->sendHtml($this->calendarPageController()->grid($matches[1], $query['month'] ?? null), 200);
            return;
        }

        if (preg_match('#^/tags/([a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*(?:\+[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*)*)/?$#', $path, $matches) === 1) {
            $location = $this->tagsPageController()->tagWithLocation($matches[1], $query['with'] ?? null);
            if ($location !== null) {
                $this->sendRedirect($location, 'Opening that thread in this tag.', 303, activeSection: 'board');
                return;
            }
            $html = $this->tagsPageController()->tag($matches[1], $query['page'] ?? null);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/records/([^/]+)/?$#', $path, $matches) === 1) {
            $html = $this->threadAndPostPageController()->record(rawurldecode($matches[1]));
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/posts/([^/]+)/?$#', $path, $matches) === 1) {
            $html = $this->threadAndPostPageController()->post($matches[1]);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/profiles/([^/]+)/?$#', $path, $matches) === 1) {
            $location = $this->profilePageController()->withLocation($matches[1], $query);
            if ($location !== null) {
                $this->sendRedirect($location, 'Opening that post on this profile.', 303, activeSection: 'profiles');
                return;
            }
            $html = $this->profilePageController()->profile($matches[1], isset($query['self']), $query);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        if (preg_match('#^/user/([^/]+)/?$#', $path, $matches) === 1) {
            if (\ForumRewrite\Http\AtomFeed::requested($query)) {
                $xml = $this->profilePageController()->usernameFeed($matches[1]);
                if ($xml === null) {
                    $this->notFound();
                    return;
                }
                $this->sendFeed($xml, 200);
                return;
            }
            $html = $this->profilePageController()->username($matches[1], $query);
            if ($html === null) {
                $this->notFound();
                return;
            }

            $this->sendHtml($html, 200);
            return;
        }

        // Layered interface: the beginner switch. Works without scripts: sets the cookie and returns to the page.
        // Old global-π links (?toggle=advanced) still land here; advanced stays off (each dialog has its own π).
        if ($path === \ForumRewrite\View\LayerSetting::SWITCH_PATH
            && \ForumRewrite\View\LayerSetting::enabled($this->featureFlags())) {
            $current = \ForumRewrite\View\LayerSetting::fromCookie(
                isset($_COOKIE[\ForumRewrite\View\LayerSetting::COOKIE]) ? (string) $_COOKIE[\ForumRewrite\View\LayerSetting::COOKIE] : null,
            );
            $next = \ForumRewrite\View\LayerSetting::applySwitch(
                $current,
                (string) ($query['toggle'] ?? ''),
                isset($query['beginner']) ? (string) $query['beginner'] : null,
                (int) floor(microtime(true) * 1000),
            );
            $secure = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
                || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $this->sendRedirect(
                \ForumRewrite\View\LayerSetting::safeReturnPath(isset($query['return']) ? (string) $query['return'] : null),
                isset($query['beginner']) && !isset($query['toggle'])
                    ? ($next['beginner'] ? 'Beginner shortcuts on.' : 'Beginner shortcuts off.')
                    : 'Look for the π in the corner of each page\'s main box.',
                303,
                [\ForumRewrite\View\LayerSetting::setCookieHeader($next, $secure), 'Cache-Control: private, no-store'],
            );
            return;
        }

        // Layered interface: the only per-visitor part of a page. Never cached across visitors.
        if ($path === \ForumRewrite\View\LayerSetting::STYLESHEET_PATH
            && \ForumRewrite\View\LayerSetting::enabled($this->featureFlags())) {
            $setting = \ForumRewrite\View\LayerSetting::fromCookie(
                isset($_COOKIE[\ForumRewrite\View\LayerSetting::COOKIE]) ? (string) $_COOKIE[\ForumRewrite\View\LayerSetting::COOKIE] : null,
            );
            $this->sendText(\ForumRewrite\View\LayerSetting::stylesheet($setting), 200, [
                'Content-Type: text/css; charset=utf-8',
                'Cache-Control: private, no-store',
                'Vary: Cookie',
                'X-Content-Type-Options: nosniff',
            ]);
            return;
        }

        if ($path === '/llms.txt') {
            $this->sendText($this->renderLlmsTxt(), 200);
            return;
        }

        // Allow-all, which crawlers already assumed from the old 404; agents get a pointer to /llms.txt.
        // A site pack with `Search-Indexing: off` asks every crawler to stay out.
        if ($path === '/robots.txt') {
            $this->sendText(\ForumRewrite\ActiveSitePack::searchIndexingAllowed()
                ? "User-agent: *\nAllow: /\n\n# Agents start at /llms.txt\n"
                : "User-agent: *\nDisallow: /\n", 200);
            return;
        }

        // The setup guide the Connect your agent prompt points at; only where agent access is on.
        if ($path === '/agent/setup.txt' && $this->renderer()->agentPageEnabled()) {
            $this->sendText($this->llmsTxtRenderer()->renderSetupGuide(\ForumRewrite\View\TemplateRenderer::requestOrigin()), 200);
            return;
        }

        if ($path === '/skill.md') {
            $this->sendText($this->llmsTxtRenderer()->renderSkill($this->appVersion(), (string) preg_replace('#^https?://#', '', \ForumRewrite\View\TemplateRenderer::requestOrigin())), 200, ['Content-Type: text/markdown; charset=utf-8']);
            return;
        }

        $qdbRoute = $this->qdbExperience()->dispatchUnmatched($path);
        if ($qdbRoute !== null) {
            $this->sendQdbExperienceResult($qdbRoute);
            return;
        }

        if (\ForumRewrite\Http\ApiErrors::isApi($path)) {
            $this->sendJson(['status' => 'error', 'error' => 'Unknown API route. See /api/.'], 404);
            return;
        }
        $this->notFound();
    }

    /**
     * Makes sure this request can read a usable read model without rebuilding it here when a
     * worker can do it instead:
     * - missing file: build it here (there is nothing older to show);
     * - stale marker or behind HEAD, same schema: show the existing data and queue a rebuild;
     * - wrong schema, wrong root or unreadable: queue a rebuild and show the update page.
     * With no worker available (no fresh cron heartbeat and no detached launch), the request
     * rebuilds as before, by building a new file and swapping it in.
     */
    private function ensureReadModel(): void
    {
        // A deploy's prebuild switching code and data: the busy page, never the wrong-schema path.
        \ForumRewrite\Deploy\PrebuildSwitch::guard($this->projectRoot);
        if (!is_file($this->databasePath)) {
            $this->logRebuildRequest('missing_database', false, 'in_request');
            $this->rebuildReadModelInRequest('missing_database');
            return;
        }

        $metadata = null;
        try {
            $metadata = \ForumRewrite\Support\RequestTiming::measure('rm_metadata', fn () => $this->readMetadata());
        } catch (\Throwable $error) {
            if (ReadModelConnection::isLocked($error)) {
                // A locked file is busy, not broken: show the busy page rather than rebuild.
                throw $error;
            }
        }

        if ($metadata === null) {
            $reason = 'metadata_unreadable';
        } elseif (($metadata['repository_root'] ?? null) !== $this->repositoryRoot) {
            $reason = 'repository_root_mismatch';
        } elseif (!\ForumRewrite\Support\RequestTiming::measure('rm_schema', fn () => ReadModelMetadata::hasExpectedSchemaIdentity($metadata))) {
            $reason = 'schema_identity_mismatch';
        } elseif ($this->staleMarker()->exists()) {
            $reason = 'stale_marker';
        } elseif ($this->requireCurrentReadModel
            && ($metadata['repository_head'] ?? null) !== \ForumRewrite\Support\RequestTiming::measure('rm_head', fn () => ReadModelMetadata::repositoryHead($this->repositoryRoot))) {
            $reason = 'repository_head_mismatch';
        } else {
            \ForumRewrite\Support\RequestTiming::measure('rm_attribution', fn () => $this->applyVerifiedAttributionFlag($metadata));
            return;
        }

        if (!$this->allowReadModelRebuild) {
            $this->logRebuildRequest($reason, false, 'refused_high_traffic');
            throw new \RuntimeException('High-traffic read model needs maintenance (' . $reason . '). Run ./v3 high-traffic prepare with the configured repository/database and retry refresh. Page rendering does not rebuild read models.');
        }

        $readable = in_array($reason, ['stale_marker', 'repository_head_mismatch'], true);
        if ($reason === 'repository_head_mismatch' && $this->caughtUpAfterWrite()) {
            // A write had committed and was still updating the read model; it has finished.
            $this->applyVerifiedAttributionFlag($metadata);
            return;
        }

        $automatic = new \ForumRewrite\TaskQueue\AutomaticReadModelRebuild(
            $this->projectRoot,
            // With no worker, page requests finish a schema rebuild a few seconds at a time.
            advanceRebuild: fn (\Closure $report): string => (new \ForumRewrite\TaskQueue\ReadModelRebuildSlice($this->repositoryRoot, $this->databasePath))->advance($report),
            afterSliceRebuild: fn (): bool => \ForumRewrite\Host\SavedWaitPage::startRefresh($this->projectRoot, $this->repositoryRoot, $this->databasePath, $this->artifactRoot ?? $this->projectRoot . '/public'),
        );
        // After a schema change no page works until the rebuild is done. Behind a hosting web
        // server, a rebuild inside a page request can be cut off by the host's time limit, after
        // which every later request starts again from zero, so a schema mismatch there always
        // gets a worker. The local server and the CLI may still rebuild in the request.
        $schemaNeedsWorker = $reason === 'schema_identity_mismatch'
            && !\ForumRewrite\TaskQueue\AutomaticReadModelRebuild::requestsMayRebuildSchema();
        $workerAvailable = $automatic->workerAvailable();
        if (!$schemaNeedsWorker && !$workerAvailable) {
            $this->logRebuildRequest($reason, false, 'in_request');
            $this->rebuildReadModelInRequest($reason);
            return;
        }

        $this->logRebuildRequest($reason, $workerAvailable, $readable ? 'queued_showing_existing' : 'queued_showing_update_page');
        $state = $automatic->request($readable
            ? \ForumRewrite\TaskQueue\AutomaticReadModelRebuild::STALE_REASON
            : \ForumRewrite\TaskQueue\AutomaticReadModelRebuild::SCHEMA_REASON);
        if ($readable) {
            $this->applyVerifiedAttributionFlag($metadata);
            return;
        }

        throw new \ForumRewrite\ReadModel\ReadModelUnavailable($state, $reason, $automatic->failure() ?? []);
    }

    /**
     * Waits for any write in progress (the normal lock wait) and reports whether the read model
     * then matches the repository. Usually true: the write commits first and updates the read
     * model before releasing the lock.
     */
    private function caughtUpAfterWrite(): bool
    {
        return $this->executionLock()->withExclusiveLock(function (): bool {
            try {
                $metadata = $this->readMetadata();
            } catch (\Throwable) {
                return false;
            }

            return ($metadata['repository_head'] ?? null) === ReadModelMetadata::repositoryHead($this->repositoryRoot)
                && !$this->staleMarker()->exists();
        });
    }

    /** One `requested` entry in the rebuild log, with the stale marker read before anything clears it. */
    private function logRebuildRequest(string $reason, bool $workerAvailable, string $chosen): void
    {
        try {
            (new \ForumRewrite\ReadModel\RebuildLog($this->databasePath))->requested(
                $reason,
                $this->staleMarker()->read(),
                $this->requestPath,
                $workerAvailable,
                $chosen,
            );
        } catch (\Throwable $error) {
            error_log('Could not log the rebuild request: ' . $error->getMessage());
        }
    }

    /** Fallback when no worker can rebuild: build a new file here and swap it in. */
    private function rebuildReadModelInRequest(string $reason): void
    {
        \ForumRewrite\Support\RequestTiming::measure('rebuild_in_request', fn () => $this->rebuildReadModelInRequestLocked($reason));
    }

    private function rebuildReadModelInRequestLocked(string $reason): void
    {
        $this->executionLock()->withExclusiveLock(function () use ($reason): void {
            if (is_file($this->databasePath)) {
                try {
                    $metadata = $this->readMetadata();
                    $currentRepositoryHead = ReadModelMetadata::repositoryHead($this->repositoryRoot);
                    if (!$this->staleMarker()->exists()
                        && ($metadata['repository_root'] ?? null) === $this->repositoryRoot
                        && ReadModelMetadata::hasExpectedSchemaIdentity($metadata)
                        && ($metadata['repository_head'] ?? null) === $currentRepositoryHead) {
                        return;
                    }
                } catch (\Throwable) {
                    // Rebuild while holding the lock if metadata is still unreadable.
                }
            }
            // Writes that left their update for later: catch up from their files, no build.
            $pendingWrites = new \ForumRewrite\ReadModel\PendingWriteUpdate($this->repositoryRoot, $this->databasePath);
            $pending = $pendingWrites->pending();
            if ($pendingWrites->catchUp()) {
                return;
            }

            $candidates = new \ForumRewrite\ReadModel\ReadModelCandidateBuilder($this->repositoryRoot, $this->databasePath, $reason);
            $candidatePath = $candidates->build();
            try {
                (new \ForumRewrite\ReadModel\ReadModelCandidatePromoter($this->repositoryRoot, $this->databasePath))->promoteWhileLocked($candidatePath);
                $pendingWrites->refreshPages($pending);
                return;
            } catch (\Throwable) {
                @unlink($candidatePath);
            }

            // The swap was refused (for example a leftover SQLite journal): rebuild in place.
            (new ReadModelBuilder(
                $this->repositoryRoot,
                $this->databasePath,
                new CanonicalRecordRepository($this->repositoryRoot),
                $reason,
            ))->rebuild();
            $this->staleMarker()->clear();
            $pendingWrites->refreshPages($pending);
        });
    }

    /**
     * The flag can also change outside the repository (environment), so the stored choice
     * of totals is compared on each request and swapped in place; no rebuild is needed.
     *
     * @param array<string, string> $metadata
     */
    private function applyVerifiedAttributionFlag(array $metadata): void
    {
        $enabled = \ForumRewrite\ReadModel\VerifiedAttribution::enabled($this->repositoryRoot);
        if (($metadata[\ForumRewrite\ReadModel\VerifiedAttribution::METADATA_ENABLED] ?? null) === ($enabled ? '1' : '0')) {
            return;
        }
        $this->executionLock()->withExclusiveLock(function () use ($enabled): void {
            $pdo = (new \ForumRewrite\ReadModel\ReadModelConnection($this->databasePath))->open();
            $pdo->beginTransaction();
            \ForumRewrite\ReadModel\VerifiedAttribution::apply($pdo, $enabled);
            $pdo->commit();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function codebaseStateController(): CodebaseStateController
    {
        return new CodebaseStateController(
            $this->routeServices(),
            $this->repositoryRoot,
            $this->databasePath,
            TaskQueueDatabaseConfig::path($this->projectRoot),
            $this->executionLock(),
            $this->staleMarker(),
            $this->projectRoot,
        );
    }

    /**
     * Runs the cockpit's checks and keeps any level change in
     * state/logs/status_history.txt.
     *
     * @return list<\ForumRewrite\Cockpit\StatusResult>
     */
    private function operatorStatusResults(): array
    {
        $results = $this->operatorStatusBoard()->run();
        (new \ForumRewrite\Cockpit\StatusHistory($this->projectRoot . '/state'))->record($results, gmdate('Y-m-d\\TH:i:s\\Z'));

        return $results;
    }

    private function operatorStatusBoard(): \ForumRewrite\Cockpit\StatusBoard
    {
        $collector = new \ForumRewrite\Support\OperatorStatusCollector(
            $this->repositoryRoot,
            $this->databasePath,
            TaskQueueDatabaseConfig::path($this->projectRoot),
            $this->executionLock(),
            $this->staleMarker(),
            $this->routeServices()->pdo(...),
        );

        return \ForumRewrite\Cockpit\StatusBoardFactory::create($collector->collect(...), $this->projectRoot, $this->operatorCommunityChecks(), new \ForumRewrite\ReadModel\RebuildLog($this->databasePath));
    }

    /**
     * The cockpit's Community row. Each check reads an existing store and never
     * creates one: a store that doesn't exist yet reads as empty, not as a failure.
     *
     * @return array<string, \ForumRewrite\Cockpit\StatusCheck>
     */
    private function operatorCommunityChecks(): array
    {
        $check = static fn (string $module, string $source, \Closure $rule): \ForumRewrite\Cockpit\ClosureCheck => new \ForumRewrite\Cockpit\ClosureCheck($module, 'community', $source, $rule);
        $rules = \ForumRewrite\Cockpit\CommunityRules::class;
        $privateConfig = fn (): array => PrivateConfig::load($this->projectRoot);

        return [
            'keys' => $check('keys', 'SELECT COUNT(*) FROM profiles WHERE is_approved = 0 AND retired_at IS NULL;', fn ($base) => $rules::keys($base, \ForumRewrite\ReadModel\ProfileRepository::pendingDirectoryCount($this->routeServices()->pdo()))),
            'reports' => $check('reports', 'SELECT COUNT(*) FROM usage_reports WHERE received_at > unixepoch() - 86400;', function ($base) use ($rules, $privateConfig) {
                $path = \ForumRewrite\UsageReports\UsageReportDatabaseConfig::path($this->projectRoot, $privateConfig());
                $enabled = $this->featureFlags()->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED);
                $times = $enabled && is_file($path) ? array_column($this->usageReportStore()->reports(), 'received_at') : null;

                return $rules::reports($base, $enabled, $times === [] ? null : $times, time());
            }),
            'staged' => $check('staged', '/staged/', fn ($base) => $rules::staged($base, count(\ForumRewrite\Write\StagedSubmissionStore::forInstance($this->databasePath, $this->repositoryRoot)->listFor(null)))),
            'fastmod' => $check('fastmod', 'SELECT state, COUNT(*) FROM fast_score_work GROUP BY state;', function ($base) use ($rules, $privateConfig) {
                $enabled = $this->featureFlags()->isEnabled(FeatureFlagRegistry::FAST_SCORING_ENABLED);
                $path = \ForumRewrite\Scoring\FastScoreDatabaseConfig::path($this->projectRoot, $privateConfig());
                $work = null;
                if ($enabled && is_file($path)) {
                    $counts = (new \ForumRewrite\Scoring\SqliteFastScoreStore(new PDO('sqlite:' . $path), false))->actionableWorkCountsByOrigin();
                    $work = ['pending' => 0, 'running' => 0, 'failed' => 0];
                    foreach ($counts as $byState) {
                        foreach ($byState as $state => $count) {
                            $work[$state] = ($work[$state] ?? 0) + $count;
                        }
                    }
                }

                return $rules::fastmod($base, $enabled, $work);
            }),
            'traffic' => $check('traffic', '/tools/visitor-statistics/', function ($base) use ($rules, $privateConfig) {
                $path = \ForumRewrite\Statistics\VisitorStatisticsDatabaseConfig::path($this->projectRoot, $privateConfig());
                $visits = is_file($path) ? (int) ($this->visitorStatisticsHourlySummary(1)['visits'] ?? 0) : null;

                return $rules::traffic($base, $visits, (string) ($this->routeServices()->highTrafficStatus()['effective_mode'] ?? 'normal'));
            }),
        ];
    }

    private function deployController(): \ForumRewrite\Http\DeployController
    {
        return new \ForumRewrite\Http\DeployController(
            $this->routeServices(),
            \ForumRewrite\Deploy\AppUpdate::forProject($this->projectRoot),
            TaskQueueDatabaseConfig::path($this->projectRoot),
            \ForumRewrite\Support\SourceRepository::fromProjectRoot($this->projectRoot),
            $this->projectRoot,
        );
    }

    private function importController(): \ForumRewrite\Http\ImportController
    {
        return new \ForumRewrite\Http\ImportController(
            $this->routeServices(),
            $this->repositoryRoot,
            TaskQueueDatabaseConfig::path($this->projectRoot),
            $this->importWorkerLauncher(),
        );
    }

    /** The Local development page's import requests; the page applies its own local guard first. */
    private function localImportRequests(): \ForumRewrite\Import\InstanceImportRequests
    {
        return new \ForumRewrite\Import\InstanceImportRequests(
            $this->repositoryRoot,
            TaskQueueDatabaseConfig::path($this->projectRoot),
            $this->importWorkerLauncher(),
        );
    }

    /** @return \Closure():string */
    private function importWorkerLauncher(): \Closure
    {
        $queuePath = TaskQueueDatabaseConfig::path($this->projectRoot);

        return fn (): string => (new \ForumRewrite\TaskQueue\DetachedTaskQueueLauncher($this->projectRoot, $queuePath))->launchForOperator();
    }

    private function calendarPageController(): \ForumRewrite\Http\CalendarPageController
    {
        return new \ForumRewrite\Http\CalendarPageController($this->routeServices(), $this->repositoryRoot);
    }

    private function tagsPageController(): TagsPageController
    {
        return new TagsPageController($this->routeServices());
    }

    private function boardPageController(): BoardPageController
    {
        return new BoardPageController(
            $this->routeServices(),
            $this->repositoryRoot,
            $this->resolveViewerProfileFromIdentityHint(...),
            $this->fetchThreadPosts(...),
        );
    }

    private function qdbExperience(): QdbExperience
    {
        return $this->qdbExperience ??= new QdbExperience(
            $this->boardPageController(),
            new QdbBoardPolicy(
                $this->repositoryRoot,
                $this->resolveViewerProfileFromIdentityHint(...),
                QdbVoteCaptionCatalog::forReadModel($this->databasePath),
                $this->routeServices()->pdoWithoutTagSetup(),
            ),
            $this->routeServices(),
            $this->threadAndPostPageController(),
        );
    }

    private function forteBoardController(): ForteBoardController
    {
        return new ForteBoardController(
            $this->routeServices(),
            $this->repositoryRoot,
            $this->resolveViewerProfileFromIdentityHint(...),
        );
    }

    private function forteProfileController(): ForteProfileController
    {
        return new ForteProfileController($this->routeServices());
    }

    private function forteUserDirectoryController(): ForteUserDirectoryController
    {
        return new ForteUserDirectoryController($this->routeServices());
    }

    /**
     * @param array<string, mixed> $thread
     */
    private function displayThreadTitle(array $thread): string
    {
        if (($thread['retracted_at'] ?? null) !== null) {
            return \ForumRewrite\Support\RetractedPostNotice::TITLE;
        }

        return ThreadTitle::displayTitle(
            (string) ($thread['subject'] ?? ''),
            \ForumRewrite\Support\PostText::plainPreview((string) ($thread['body_preview'] ?? $thread['body'] ?? ''), $thread['body_format'] ?? null),
            (string) ($thread['root_post_id'] ?? $thread['thread_id'] ?? $thread['post_id'] ?? ''),
            80,
            $this->featureFlags()->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED)
        );
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function renderProfilePage(array $profile, bool $self = false, ?string $notice = null, ?string $error = null, bool $accessManagement = false, array $query = []): string
    {
        $viewerProfile = $this->resolveViewerProfileFromIdentityHint();
        $isOwnProfile = $viewerProfile !== null
            && ((string) $viewerProfile['identity_id']) === ((string) $profile['identity_id']);
        $canApprove = $viewerProfile !== null
            && ((int) $viewerProfile['is_approved']) === 1
            && ((int) $profile['is_approved']) !== 1
            && empty($profile['retired_at'])
            && ((string) $viewerProfile['identity_id']) !== ((string) $profile['identity_id']);
        $approvalReview = null;
        if ($accessManagement && $canApprove) {
            try {
                $approvalReview = \ForumRewrite\Security\ApprovalPolicy::review(
                    (new \ForumRewrite\Security\ApprovalPolicy($this->pdo(), $this->repositoryRoot))->evaluate(
                        (string) $viewerProfile['identity_id'], (string) $profile['identity_id']
                    )
                );
            } catch (RuntimeException) {
                // Preparation remains authoritative and explains unavailable approval paths.
            }
        }
        $canPrivateMessage = $this->featureFlags()->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED)
            && $viewerProfile !== null
            && ((int) $viewerProfile['is_approved']) === 1
            && ((int) $profile['is_approved']) === 1
            && (string) ($viewerProfile['username_token'] ?? '') !== ''
            && (string) ($profile['username_token'] ?? '') !== ''
            && (string) $viewerProfile['username_token'] !== (string) $profile['username_token'];
        $pageTitleLabel = trim((string) ($profile['username'] ?? ''));
        if ($pageTitleLabel === '') {
            $pageTitleLabel = trim((string) ($profile['fallback_label'] ?? ''));
        }
        if ($pageTitleLabel === '') {
            $pageTitleLabel = (string) $profile['profile_slug'];
        }

        return $this->renderPageTemplate(
            $accessManagement ? 'user_access_profile.php' : 'profile.php',
            [
                'accessManagement' => $accessManagement,
                'retirementActors' => $accessManagement ? (new \ForumRewrite\Security\KeyRetirementPolicy($this->pdo(),$this->repositoryRoot))->presentationActors($profile) : [],
                'replacedKey' => $accessManagement ? \ForumRewrite\ReadModel\ReplacedKeys::forIdentity($this->pdo(), (string) $profile['identity_id']) : null,
                'operatorGrantActors' => $accessManagement ? \ForumRewrite\Security\ApprovalPolicy::operatorGrantActors($this->repositoryRoot, $profile) : [],
                'toolNavOptions' => \ForumRewrite\Tools\ToolsPageSupport::navOptions('user-access'),
                'profile' => $profile,
                'profileHistory' => $accessManagement ? [] : \ForumRewrite\Http\ProfileHistoryView::build($this->pdo(), $profile, $query),
                'approvalHistory' => $accessManagement ? $this->routeServices()->approvalHistory()->forKey($profile) : null,
                'self' => $self,
                'identityHint' => $_COOKIE['identity_hint'] ?? '',
                'notice' => $notice,
                'error' => $error,
                'viewerProfile' => $viewerProfile,
                'isOwnProfile' => $isOwnProfile,
                'canApprove' => $canApprove,
                'approvalReview' => $approvalReview,
                'canPrivateMessage' => $canPrivateMessage,
            ],
            $pageTitleLabel . ' - Profile',
            $accessManagement ? 'tools' : 'profiles',
            array_merge($accessManagement ? $this->identityScripts(['/assets/key_retirement.js', '/assets/operator_grant.js']) : ['/assets/public_key.js'], $accessManagement && $canApprove
                ? $this->identityScripts(['/assets/pending_approvals.js'])
                : ($canPrivateMessage
                    ? $this->identityScripts(['/assets/failure_details.js', '/assets/private_messages.js', '/assets/private_message_compose.js'])
                    : [])),
        );
    }

    private function userAccessController(): \ForumRewrite\Http\UserAccessController
    {
        return new \ForumRewrite\Http\UserAccessController(
            $this->routeServices(),
            $this->resolveViewerProfileFromIdentityHint(...),
            fn (array $profile, array $query): string => $this->renderProfilePage($profile, false, ($query['approval'] ?? '') === 'success' && (int) $profile['is_approved'] === 1 ? 'Approval complete.' : null, null, true),
        );
    }

    private function profilePageController(): ProfilePageController
    {
        return new ProfilePageController(
            $this->routeServices(),
            $this->resolveViewerProfileFromIdentityHint(...),
            $this->renderProfilePage(...),
        );
    }

    private function instancePageController(): InstancePageController
    {
        return new InstancePageController(
            $this->routeServices(),
            $this->repositoryRoot,
            $this->databasePath,
            $this->projectRoot,
            $this->fetchActivity(...),
        );
    }

    private function renderGettingStarted(): string
    {
        return $this->renderPageTemplate('getting_started.php', [
            'knownInstances' => \ForumRewrite\Import\KnownInstances::others((string) ($_SERVER['HTTP_HOST'] ?? '')),
            'importPageEnabled' => $this->featureFlags()->isEnabled(FeatureFlagRegistry::INSTANCE_IMPORT_PAGE_ENABLED),
            'localServer' => \ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER),
            'firstOperator' => $this->firstOperatorStep(),
        ], 'Getting started', 'board', ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/failure_details.js', '/assets/first_operator.js']);
    }

    /**
     * The welcome's first step on the loopback dev server: open (with the token for the
     * become_operator action) while only the demo key is an operator, else the operators'
     * fingerprints, so the browser holding one of them sees that it is the operator.
     *
     * @return array{open: bool, token: string, operators: list<string>}|null
     */
    private function firstOperatorStep(): ?array
    {
        if (!\ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER)) {
            return null;
        }
        $operators = \ForumRewrite\Support\FirstOperator::forProject($this->projectRoot, $this->repositoryRoot)->operators();

        return [
            'open' => $operators === [],
            'token' => $operators === [] ? $this->localDevelopmentImport()->token() : '',
            'operators' => array_values(array_map(static fn (string $id): string => substr($id, 8), array_filter(
                $operators, static fn (string $id): bool => preg_match('/^openpgp:[a-f0-9]{40}$/D', $id) === 1))),
        ];
    }

    private function renderAbout(): string
    {
        $flags = $this->featureFlags();

        return (new AboutPageController($this->renderPageTemplate(...), [
            'backup' => $flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::TEXT_BACKUP_ENABLED)
                || $flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::IMAGE_BACKUP_ENABLED),
            'agent' => $this->renderer()->agentPageEnabled(),
        ], \ForumRewrite\Support\SourceRepository::fromProjectRoot($this->projectRoot)))->render();
    }

    private function activityPageController(): ActivityPageController
    {
        return new ActivityPageController($this->routeServices());
    }

    private function postWorkflowApiController(): PostWorkflowApiController
    {
        return new PostWorkflowApiController(
            $this->routeServices(),
            $this->fetchPost(...),
            $this->fetchThreadPosts(...),
            $this->llmExchangeRecorder(...),
            $this->resolveViewerProfileFromIdentityHint(...),
        );
    }

    private function postWorkflowService(): \ForumRewrite\Agent\PostWorkflowService
    {
        return $this->routeServices()->postWorkflowService(
            $this->fetchPost(...),
            $this->fetchThreadPosts(...),
            $this->llmExchangeRecorder(...),
        );
    }

    private function threadAndPostPageController(): ThreadAndPostPageController
    {
        return new ThreadAndPostPageController(
            $this->routeServices(),
            $this->repositoryRoot,
            $this->fetchThread(...),
            $this->fetchThreadPosts(...),
            $this->fetchPost(...),
            $this->displayThreadTitle(...),
            $this->resolveViewerProfileFromIdentityHint(...),
            $this->llmExchangeRecorder(...),
            $this->viewerCanInspectLlmExchanges(...),
            $this->fetchLlmExchangesForPosts(...),
            $this->routeServices()->latestFastScoreForPost(...),
        );
    }

    private function sourceFileController(): SourceFileController
    {
        return new SourceFileController(
            $this->routeServices(),
            $this->repositoryRoot,
            $this->sourceCommitDetails(...),
        );
    }

    private function usageReportsController(): \ForumRewrite\Http\UsageReportsController
    {
        return new \ForumRewrite\Http\UsageReportsController(
            $this->routeServices(),
            $this->usageReportStore(...),
            function (): ?string {
                $username = trim((string) ($this->authenticatedViewerProfile()['username'] ?? ''));
                return $username !== '' ? $username : null;
            },
            fn (): bool => $this->routeServices()->profileIsActiveOperator($this->authenticatedViewerProfile()),
        );
    }

    private function pushApiController(): \ForumRewrite\Http\PushApiController
    {
        $config = PrivateConfig::load($this->projectRoot);
        $keys = new \ForumRewrite\Push\PushVapidKeys(\ForumRewrite\Push\PushStorageConfig::vapidKeyPath($this->projectRoot, $config));
        $host = strtolower((string) preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));

        return new \ForumRewrite\Http\PushApiController(
            $this->routeServices(),
            $this->authenticatedViewerProfile(...),
            fn (): \ForumRewrite\Push\PushSubscriptionStore => \ForumRewrite\Push\PushSubscriptionStore::open(\ForumRewrite\Push\PushStorageConfig::databasePath($this->projectRoot, $config)),
            $keys,
            // The VAPID contact is the site's own https address (Step 1, question 3).
            fn (): \ForumRewrite\Push\PushSender => new \ForumRewrite\Push\PushSender($keys, 'https://' . ($host !== '' ? $host : 'localhost')),
        );
    }

    /** Signing out turns off notifications on every device this session subscribed. Best effort. */
    private function forgetPushDevicesForSession(string $sessionKey): void
    {
        if ($sessionKey === '') {
            return;
        }
        $path = \ForumRewrite\Push\PushStorageConfig::databasePath($this->projectRoot, PrivateConfig::load($this->projectRoot));
        if (!is_file($path)) {
            return;
        }
        try {
            \ForumRewrite\Push\PushSubscriptionStore::open($path)->deleteForSession($sessionKey);
        } catch (\Throwable) {
            // A send still checks the session, so a missed delete never delivers.
        }
    }

    private function usageReportStore(): \ForumRewrite\UsageReports\UsageReportStore
    {
        $path = \ForumRewrite\UsageReports\UsageReportDatabaseConfig::path($this->projectRoot, PrivateConfig::load($this->projectRoot));
        $directory = dirname($path);
        if ($directory !== '' && !is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Usage report database directory is not writable: ' . $directory);
        }

        return new \ForumRewrite\UsageReports\UsageReportStore(new PDO('sqlite:' . $path));
    }

    private function toolsPageController(): ToolsPageController
    {
        return new ToolsPageController(
            $this->routeServices(),
            $this->featureFlags(),
            $this->resolveViewerProfileFromIdentityHint(...),
            $this->invalidateFeatureFlagsCache(...),
            fn (): ?array => $this->featureFlags()->isEnabled(FeatureFlagRegistry::OPERATOR_COCKPIT_ENABLED) ? $this->operatorStatusResults() : null,
        );
    }

    private function visitorStatisticsController(): VisitorStatisticsController
    {
        return new VisitorStatisticsController(
            $this->routeServices(),
            $this->viewerCanInspectVisitorStatistics(...),
            $this->visitorStatisticsSummary(...),
            $this->visitorStatisticsHourlySummary(...),
        );
    }

    private function platformDocsController(): PlatformDocsController
    {
        return new PlatformDocsController($this->routeServices(), $this->projectRoot);
    }

    private function offlineReaderController(): OfflineReaderController
    {
        return new OfflineReaderController($this->routeServices(), $this->staticHtmlRoot ?? '');
    }

    private function invalidateFeatureFlagsCache(): void
    {
        $this->featureFlags = null;
    }

    private function llmExchangesController(): LlmExchangesController
    {
        return new LlmExchangesController(
            $this->routeServices(),
            $this->viewerCanInspectLlmExchanges(...),
            $this->llmExchangeStore(...),
        );
    }

    private function viewerCanInspectLlmExchanges(): bool
    {
        $viewerProfile = $this->resolveViewerProfileFromIdentityHint();

        return $this->featureFlags()->isEnabled(FeatureFlagRegistry::LLM_CONVERSATION_UI_ENABLED)
            && RouteServices::signedInApproved($viewerProfile);
    }

    private function renderLlmsTxt(): string
    {
        return $this->llmsTxtRenderer()->render();
    }

    private function llmsTxtRenderer(): \ForumRewrite\Http\LlmsTxtRenderer
    {
        return new \ForumRewrite\Http\LlmsTxtRenderer(
            $this->featureFlags(),
            \ForumRewrite\Support\SourceRepository::fromProjectRoot($this->projectRoot),
            (string) \ForumRewrite\SiteProfileRegistry::active()['displayName'],
            \ForumRewrite\ProfilePresentationContent::siteDescription(\ForumRewrite\SiteProfileRegistry::active()),
            $this->renderer()->agentPageEnabled(),
            \ForumRewrite\Support\ReportThread::resolve($this->repositoryRoot, $this->databasePath),
        );
    }

    /**
     * @param array<string, mixed> $pageData
     * @param string[] $scriptPaths
     */
    private function renderPageTemplate(
        string $pageTemplate,
        array $pageData,
        string $title,
        string $activeSection,
        array $scriptPaths = [],
    ): string {
        return $this->routeServices()->renderPageTemplate($pageTemplate, $pageData, $title, $activeSection, $scriptPaths);
    }

    /**
     * The framework-level dependencies (DB access, response senders, page
     * rendering) shared by every route handler, bundled so route-group
     * controllers extracted out of this class can depend on this instead of
     * on Application itself. See src/ForumRewrite/Http/RouteServices.php.
     * Built once per request; Application's own send*()/render*()/pdo()
     * methods now delegate here too, so there's one implementation, not two
     * that can drift apart.
     */
    private function routeServices(): RouteServices
    {
        if ($this->routeServices === null) {
            $this->routeServices = new RouteServices(
                $this->databasePath,
                $this->renderer(),
                $this->routeSource,
                $this->approvedMembersOnlyEnabled(),
                $this->authenticatedViewerProfile(...),
                $this->repositoryRoot,
                $this->projectRoot,
                $this->artifactRoot,
                $this->staticHtmlRoot,
                $this->featureFlags(),
                $this->resolveViewerProfileFromIdentityHint(...),
                viewerSessions: $this->viewerSessions(...),
                readerWaitMilliseconds: $this->readerWaitMilliseconds,
            );
        }

        return $this->routeServices;
    }

    /**
     * Every page that needs browser-key signing loads these two scripts
     * first; callers add whatever page-specific scripts come after them.
     *
     * @param string[] $extra
     * @return string[]
     */
    private function identityScripts(array $extra = []): array
    {
        return array_merge([
            '/assets/openpgp_loader.js',
            '/assets/browser_signing.js',
        ], $extra);
    }

    private function renderer(): TemplateRenderer
    {
        return new TemplateRenderer(
            $this->projectRoot . '/templates',
            $this->docsPage ? $this->docsVersion() : $this->appVersion(),
            $this->featureFlags(),
            new MediaEmbedRenderer(previewCacheStore: MediaEmbedPreviewCacheStore::openAt($this->projectRoot), imageStore: new \ForumRewrite\Images\ImageStore($this->repositoryRoot), posterStore: $this->mediaEmbedPosterStore()),
            versionEndpoint: $this->docsPage ? '/api/docs-version' : '/api/version',
            versionStorageKey: $this->docsPage ? 'forum_pending_docs_version' : 'forum_pending_app_version',
            requestPath: fn (): string => $this->requestPath,
            pageVersion: $this->docsPage ? null : $this->appVersion() . ':' . ReadModelMetadata::repositoryHead($this->repositoryRoot),
            operatorFingerprints: fn (): array => \ForumRewrite\Security\ApprovalPolicy::activeOperatorFingerprints($this->repositoryRoot),
            supportThreadId: fn (): ?string => \ForumRewrite\Support\SupportThread::resolve($this->repositoryRoot, $this->databasePath),
            rapExpansions: fn (): array => \ForumRewrite\ReadModel\RapExpansionPosts::load($this->routeServices()->pdoWithoutTagSetup()),
        );
    }

    private function docsStaticRoot(): string
    {
        return $this->staticHtmlRoot ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_STATIC_HTML_ROOT', $this->projectRoot) ?: PresentationPathResolver::staticHtmlRoot($this->projectRoot, SiteProfileRegistry::active()));
    }

    private function docsVersion(): string
    {
        try {
            return (new \ForumRewrite\Docs\DocsReleaseLocator($this->docsStaticRoot()))->active()['version'] ?? 'unpublished';
        } catch (\Throwable) {
            return 'unpublished';
        }
    }

    private function featureFlags(): FeatureFlagEvaluator
    {
        if ($this->featureFlags === null) {
            $this->featureFlags = FeatureFlagEvaluator::forApplication($this->repositoryRoot, $this->projectRoot);
        }

        return $this->featureFlags;
    }

    private function llmExchangeRecorder(): ?LlmExchangeRecorder
    {
        if ($this->llmExchangeRecorderInitialized) {
            return $this->llmExchangeRecorder;
        }

        $this->llmExchangeRecorderInitialized = true;
        if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::LLM_CONVERSATION_RECORDING_ENABLED)) {
            return null;
        }

        $config = PrivateConfig::load($this->projectRoot);
        $path = LlmExchangeDatabaseConfig::path($this->projectRoot, $config);
        $directory = dirname($path);
        if ($directory !== '' && !is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('LLM exchange database directory is not writable: ' . $directory);
        }

        $this->llmExchangeRecorder = new LlmExchangeRecorder(new PDO('sqlite:' . $path), true, $this->repositoryRoot);

        return $this->llmExchangeRecorder;
    }

    private function llmExchangeStore(): ?SqliteLlmExchangeStore
    {
        if ($this->llmExchangeStoreInitialized) {
            return $this->llmExchangeStore;
        }

        $this->llmExchangeStoreInitialized = true;
        if (!$this->featureFlags()->isEnabled(FeatureFlagRegistry::LLM_CONVERSATION_UI_ENABLED)) {
            return null;
        }

        $config = PrivateConfig::load($this->projectRoot);
        $path = LlmExchangeDatabaseConfig::path($this->projectRoot, $config);
        if (!is_file($path)) {
            return null;
        }

        $this->llmExchangeStore = new SqliteLlmExchangeStore(new PDO('sqlite:' . $path), new \ForumRewrite\Llm\ExchangeVisibility($this->repositoryRoot));

        return $this->llmExchangeStore;
    }

    private function appVersion(): string
    {
        if ($this->appVersion !== null) {
            return $this->appVersion;
        }

        $this->appVersion = ReadModelMetadata::repositoryHead($this->projectRoot);

        return $this->appVersion;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchThread(string $threadId): ?array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT threads.root_post_id, threads.root_post_created_at, threads.last_activity_at, threads.subject, threads.body_preview, threads.retracted_at, threads.retraction_class, threads.retraction_attribution,
                    threads.reply_count, threads.last_post_id, threads.score_total, threads.vote_count, threads.board_tags_json, threads.thread_labels_json, posts.author_label, posts.ported_from, posts.ported_created_at, posts.author_profile_slug, posts.attribution_counted,
                    threads.event_date, threads.event_location, threads.event_link, threads.event_time, threads.event_end_date, threads.event_when, threads.event_end_time,
                    profiles.username_token AS author_username_token, COALESCE(CASE WHEN profiles.retired_at IS NOT NULL THEN profiles.was_approved ELSE profiles.is_approved END, 0) AS author_is_approved
             FROM threads
             JOIN posts ON posts.post_id = threads.root_post_id
             LEFT JOIN profiles ON profiles.identity_id = posts.author_identity_id
             WHERE threads.root_post_id = :thread_id'
        );
        $stmt->execute(['thread_id' => $threadId]);
        $thread = $stmt->fetch();

        if ($thread === false) {
            return null;
        }

        if ($thread['event_date'] !== null) {
            [$thread] = \ForumRewrite\Calendar\EventTimes::apply($this->pdo(), $this->repositoryRoot, [$thread]);
        }

        return $this->hydrateThreadRow($thread);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchThreadPosts(string $threadId, bool $includeAuthors = false): array
    {
        // Reuse get_post's earliest source row without a separate SQL call per post.
        // The existing activity_post_id_idx bounds each lookup to this post's activity.
        $authorSourceSelect = $includeAuthors ? ", (SELECT source_path FROM activity
            WHERE post_id = posts.post_id AND kind IN ('thread', 'reply') AND source_path IS NOT NULL
            ORDER BY id ASC LIMIT 1) AS author_source_path" : '';
        $stmt = $this->pdo()->prepare(
            'SELECT posts.post_id, posts.thread_id, posts.parent_id, posts.subject, posts.body, posts.body_format, posts.retracted_at, posts.retraction_class, posts.retraction_attribution, posts.author_identity_id, posts.author_label, posts.ported_from, posts.ported_created_at,
                    posts.created_at, posts.board_tags_json, posts.agent_response_json, posts.resolution_state, (SELECT COALESCE(NULLIF(profiles.username, \'\'), profiles.fallback_label) FROM profiles WHERE profiles.identity_id = posts.resolution_set_by) AS resolution_set_by_username,
                    posts.author_profile_slug, posts.attribution_counted, profiles.username_token AS author_username_token,
                    COALESCE(CASE WHEN profiles.retired_at IS NOT NULL THEN profiles.was_approved ELSE profiles.is_approved END, 0) AS author_is_approved,
                    profiles.public_key AS author_public_key' . $authorSourceSelect . '
             FROM posts
             LEFT JOIN profiles ON profiles.identity_id = posts.author_identity_id
             WHERE posts.thread_id = :thread_id
               AND posts.is_hidden = 0
             ORDER BY posts.sequence_number ASC'
        );
        $stmt->execute(['thread_id' => $threadId]);
        $posts = $stmt->fetchAll();
        if ($includeAuthors) {
            foreach ($posts as $index => $post) {
                if ((string) ($post['author_identity_id'] ?? '') !== '') {
                    $sourcePath = (string) ($post['author_source_path'] ?? '');
                    if ($sourcePath === '') {
                        $sourcePath = $this->postSourcePath((string) $post['post_id']);
                    }
                    $posts[$index]['source_signature_path'] = $this->sourceSignatureLink($sourcePath)['path'];
                }
            }
        }

        return $posts;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchPost(string $postId, bool $includeHidden = false): ?array
    {
        $hiddenWhere = $includeHidden ? '' : ' AND posts.is_hidden = 0';
        $stmt = $this->pdo()->prepare(
            'SELECT posts.post_id, posts.thread_id, posts.parent_id, posts.subject, posts.body, posts.retracted_at, posts.retraction_class, posts.retraction_attribution, posts.author_label, posts.ported_from, posts.ported_created_at,
                    posts.created_at, posts.board_tags_json, posts.post_score_total, posts.is_hidden, posts.hidden_reason, posts.resolution_state, (SELECT COALESCE(NULLIF(profiles.username, \'\'), profiles.fallback_label) FROM profiles WHERE profiles.identity_id = posts.resolution_set_by) AS resolution_set_by_username,
                    posts.author_identity_id, posts.author_profile_slug, posts.attribution_counted, posts.agent_response_json, posts.body_format, profiles.username_token AS author_username_token,
                    COALESCE(CASE WHEN profiles.retired_at IS NOT NULL THEN profiles.was_approved ELSE profiles.is_approved END, 0) AS author_is_approved,
                    profiles.public_key AS author_public_key
             FROM posts
             LEFT JOIN profiles ON profiles.identity_id = posts.author_identity_id
             WHERE posts.post_id = :post_id'
             . $hiddenWhere
        );
        $stmt->execute(['post_id' => $postId]);
        $post = $stmt->fetch();

        return $post === false ? null : $this->withPostSourceMetadata($post);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function withPostSourceMetadata(array $post): array
    {
        $sourcePath = $this->postSourcePath((string) $post['post_id']);
        $sourceCommitSha = $this->sourceCommitShaForPost((string) $post['post_id'], $sourcePath);
        $signature = $this->sourceSignatureLink($sourcePath);

        $post['source_path'] = $sourcePath;
        $post['source_commit_sha'] = $sourceCommitSha;
        $post['source_path_href'] = $this->sourcePathHref($sourcePath, $sourceCommitSha);
        $post['source_commit_href'] = $this->sourceCommitHref($sourceCommitSha);
        $post['source_signature_path'] = $signature['path'];
        $post['source_signature_href'] = $signature['href'];
        $post['source_signature_status'] = $this->sourceSignatureStatus(
            $sourcePath,
            (string) ($post['author_identity_id'] ?? ''),
            $signature['path']
        );

        return $this->withAuthorPublicKeyMetadata($post);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function withAuthorPublicKeyMetadata(array $post): array
    {
        $post['author_public_key_path'] = '';
        $post['author_public_key_href'] = '';
        if (trim((string) ($post['author_public_key'] ?? '')) === '') {
            return $post;
        }

        $identityId = strtolower(trim((string) ($post['author_identity_id'] ?? '')));
        if (preg_match('/^openpgp:([a-f0-9]{40})$/', $identityId, $matches) !== 1) {
            return $post;
        }

        $fingerprint = $matches[1];
        foreach ([strtoupper($fingerprint), $fingerprint] as $storedFingerprint) {
            $path = 'records/public-keys/openpgp-' . $storedFingerprint . '.asc';
            if (!$this->currentSourcePathExists($path)) {
                continue;
            }

            $post['author_public_key_path'] = $path;
            $post['author_public_key_href'] = '/source/current/' . $this->encodeSourcePathForUrl($path);
            break;
        }

        return $post;
    }

    private function postSourcePath(string $postId): string
    {
        $stmt = $this->pdo()->prepare(
            'SELECT source_path
             FROM activity
             WHERE post_id = :post_id
               AND kind IN (\'thread\', \'reply\')
               AND source_path IS NOT NULL
             ORDER BY id ASC
             LIMIT 1'
        );
        $stmt->execute(['post_id' => $postId]);
        $value = $stmt->fetchColumn();
        if (is_string($value) && $value !== '') {
            return $value;
        }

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

    private function sourceCommitShaForPost(string $postId, string $sourcePath): string
    {
        $stmt = $this->pdo()->prepare(
            'SELECT source_commit_sha
             FROM activity
             WHERE post_id = :post_id
               AND source_path = :source_path
             ORDER BY CASE WHEN kind IN (\'thread\', \'reply\') THEN 0 ELSE 1 END, id ASC
             LIMIT 1'
        );
        $stmt->execute([
            'post_id' => $postId,
            'source_path' => $sourcePath,
        ]);
        $value = $stmt->fetchColumn();

        return $value === false ? '' : (string) $value;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchProfileBySlug(string $slug): ?array
    {
        return \ForumRewrite\Security\KeyRetirement::profile($this->repositoryRoot, ProfileRepository::bySlug($this->routeServices()->pdoWithoutTagSetup(), $slug));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchProfileByIdentityId(string $identityId): ?array
    {
        return \ForumRewrite\Security\KeyRetirement::profile($this->repositoryRoot, ProfileRepository::byIdentityId($this->routeServices()->pdoWithoutTagSetup(), $identityId));
    }

    /**
     * @param array<int, array<string, mixed>> $posts
     * @return array<string, list<array<string, mixed>>>
     */
    private function fetchLlmExchangesForPosts(array $posts): array
    {
        $store = $this->llmExchangeStore();
        if ($store === null) {
            return [];
        }

        $exchanges = [];
        foreach ($posts as $post) {
            $postId = (string) ($post['post_id'] ?? '');
            if ($postId === '') {
                continue;
            }

            $rows = $store->forPost($postId, 20);
            if ($rows !== []) {
                $exchanges[$postId] = $rows;
            }
        }

        return $exchanges;
    }

    /**
     * @param array<string, mixed> $thread
     * @return array<string, mixed>
     */
    private function hydrateThreadRow(array $thread): array
    {
        return ThreadRowSupport::hydrateThreadRow($thread);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveViewerProfileFromIdentityHint(): ?array
    {
        if ($this->approvedMembersOnlyEnabled()) {
            return $this->lobbyViewerProfile();
        }

        $authenticatedIdentityId = $this->viewerSessions()->identityId();
        if ($authenticatedIdentityId !== '') {
            $authenticatedProfile = $this->fetchProfileByIdentityId($authenticatedIdentityId);
            if ($authenticatedProfile !== null) {
                $authenticatedProfile['_authenticated_identity'] = true;
                return $authenticatedProfile;
            }
        }

        $hint = strtolower(trim((string) ($_COOKIE['identity_hint'] ?? '')));
        if ($hint === '') {
            return null;
        }

        $profile = $this->profileForIdentityHint($hint);
        if ($profile !== null) {
            $profile['_authenticated_identity'] = false;
        }
        return $profile;
    }

    /**
     * The profile a name hint points at: a username's routed key, a key ID, or a profile slug.
     * The hint is unproven; callers must not treat the result as signed in.
     *
     * @return array<string, mixed>|null
     */
    private function profileForIdentityHint(string $hint): ?array
    {
        $stmt = $this->routeServices()->pdoWithoutTagSetup()->prepare('SELECT identity_id FROM username_routes WHERE username_token = :username_token');
        $stmt->execute(['username_token' => $hint]);
        $route = $stmt->fetch();
        if ($route !== false) {
            return $this->fetchProfileByIdentityId((string) $route['identity_id']);
        }

        if (str_starts_with($hint, 'openpgp:')) {
            return $this->fetchProfileByIdentityId($hint);
        }

        return $this->fetchProfileBySlug($hint);
    }

    private function approvedMembersOnlyEnabled(): bool
    {
        return $this->featureFlags()->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);
    }

    private function observeVisitorPageRequest(string $method, string $path): void
    {
        $profile = $this->authenticatedViewerProfile();
        $identityId = $profile === null ? null : (string) ($profile['identity_id'] ?? '');
        $this->visitorStatisticsObserver()->record($method, $path, $identityId);
    }

    private function visitorStatisticsObserver(): VisitorStatisticsObserver
    {
        return $this->visitorStatisticsObserver ??= new VisitorStatisticsObserver($this->projectRoot);
    }

    private function viewerCanInspectVisitorStatistics(): bool
    {
        return $this->routeServices()->profileIsActiveOperator($this->authenticatedViewerProfile());
    }

    /** @return array{status:string,windows:array<int, array{visits:int,clients:int,authenticated_users:int}>} */
    private function visitorStatisticsSummary(): array
    {
        return $this->visitorStatisticsStore()->summary(new \DateTimeImmutable('now'));
    }

    /** @return array<string, mixed> */
    private function visitorStatisticsHourlySummary(int $hours): array
    {
        return $this->visitorStatisticsStore()->summaryForHours(new \DateTimeImmutable('now'), $hours);
    }

    private function visitorStatisticsStore(): VisitorStatisticsStore
    {
        if ($this->visitorStatisticsStore !== null) {
            return $this->visitorStatisticsStore;
        }

        $path = VisitorStatisticsDatabaseConfig::path($this->projectRoot, PrivateConfig::load($this->projectRoot));
        $directory = dirname($path);
        if ($directory !== '' && !is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Visitor statistics database directory is not writable: ' . $directory);
        }

        return $this->visitorStatisticsStore = new VisitorStatisticsStore(new PDO('sqlite:' . $path));
    }

    private function privateMessageStore(): PrivateMessageStore
    {
        if ($this->privateMessageStore !== null) {
            return $this->privateMessageStore;
        }

        $path = PrivateMessageDatabaseConfig::path($this->projectRoot, PrivateConfig::load($this->projectRoot));
        $directory = dirname($path);
        if ($directory !== '' && !is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Private message database directory is not writable: ' . $directory);
        }

        return $this->privateMessageStore = new PrivateMessageStore(new PDO('sqlite:' . $path));
    }

    private function testingSelfApproval(string $method): void
    {
        $headers = $this->routeServices()->noStoreHeaders();
        if ($method !== 'POST') {
            $this->routeServices()->sendJson(['error' => 'Method not allowed.'], 405, $headers);
            return;
        }
        $input = $_POST;
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $expectedOrigin = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://')
            . (string) ($_SERVER['HTTP_HOST'] ?? '');
        $profile = $this->authenticatedViewerProfile();
        $token = (string) ($_COOKIE[\ForumRewrite\Http\RouteServices::testingSelfApprovalCookieName(\ForumRewrite\Session\ViewerSessionCookie::requestIsHttps($_SERVER))] ?? '');
        if (!(new \ForumRewrite\Support\TestingSelfApproval($this->projectRoot))->isEnabledForRequest()
            || $profile === null || $token === ''
            || !hash_equals($token, (string) ($input['token'] ?? ''))
            || $origin !== $expectedOrigin || array_diff(array_keys($input), ['token']) !== []) {
            $this->routeServices()->sendJson(['error' => 'Testing approval is unavailable. Refresh Account and try again.'], 403, $headers);
            return;
        }
        try {
            if ((int) ($profile['is_approved'] ?? 0) !== 1) {
                $this->routeServices()->writer()->seedApprovedIdentity((string) $profile['identity_id'], 'initial approved user');
            }
            $this->routeServices()->sendJson(['status' => 'ok'], 200, $headers);
        } catch (\RuntimeException $error) {
            $this->routeServices()->sendJson(['error' => str_replace('then retry the same seed command.', 'then retry Approve current account.', $error->getMessage())], 400, $headers);
        }
    }

    private function authenticatedViewerProfile(): ?array
    {
        $identityId = $this->viewerSessions()->identityId();
        if ($identityId === '') {
            return null;
        }

        return $this->fetchProfileByIdentityId($identityId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lobbyViewerProfile(): ?array
    {
        $profile = $this->authenticatedViewerProfile();
        if ($profile !== null) {
            $profile['_authenticated_identity'] = true;
            $profile['_members_only_access'] = ((int) ($profile['is_approved'] ?? 0)) === 1;
            return $profile;
        }

        $identityId = $this->viewerSessions()->lobbyIdentityId();
        if ($identityId === '') {
            return null;
        }

        $profile = $this->fetchProfileByIdentityId($identityId);
        if ($profile === null) {
            $this->viewerSessions()->forgetLobbyIdentity();
            return null;
        }

        $profile['_authenticated_identity'] = false;
        $profile['_members_only_access'] = false;
        return $profile;
    }

    private function membersOnlyRequestAllowed(string $method, string $path): bool
    {
        if ($method === 'GET' && ($path === '/docs' || $path === '/docs/' || str_starts_with($path, '/docs/'))) {
            return true;
        }

        // Agent onboarding text: protocol and instance flags only, no content.
        if ($method === 'GET' && ($path === '/llms.txt' || $path === '/robots.txt' || $path === '/skill.md' || $path === '/agent/setup.txt' || $path === '/api/' || $path === '/api')) {
            return true;
        }

        if ($path === '/lobby/' || $path === '/lobby'
            || $path === '/account/' || $path === '/account'
            || $path === '/account/key/' || $path === '/account/key' || $path === '/account/key/share'
            || $path === '/api/auth_challenge' || $path === '/api/authenticate_identity' || $path === '/api/auth_status'
            || $path === '/account/sign-in/' || $path === '/account/sign-in' || $path === '/api/sign_in_readout'
            || $path === '/api/set_identity_hint' || $path === '/api/clear_identity'
            || in_array($path,['/api/prepare_key_retirement','/api/finalize_key_retirement','/api/key_retirement_status'],true)
            || in_array($path,['/api/prepare_private_access_confirmation','/api/confirm_private_access','/api/private_access_status'],true)
            || $path === '/api/link_identity'
            || $path === '/api/prepare_identity' || $path === '/api/create_identity' || $path === '/api/update_key'
            || $path === '/api/prepare_profile_name' || $path === '/api/finalize_profile_name'
            || $path === '/api/inspect_invitation' || $path === '/api/prepare_invitation_redemption'
            || $path === '/api/create_prepared_invitation'
        ) {
            return true;
        }

        $viewerProfile = $this->authenticatedViewerProfile();
        if ($viewerProfile !== null && ((int) ($viewerProfile['is_approved'] ?? 0)) === 1) {
            return true;
        }

        $lobbyViewerProfile = $this->lobbyViewerProfile();
        if ($lobbyViewerProfile === null || $method !== 'GET') {
            return false;
        }

        if (preg_match('#^/profiles/([^/]+)/?$#', $path, $matches) !== 1) {
            return false;
        }

        return hash_equals(
            strtolower((string) ($lobbyViewerProfile['profile_slug'] ?? '')),
            strtolower(rawurldecode($matches[1]))
        );
    }

    private function isApplicationRoute(string $path): bool
    {
        if (str_starts_with($path, '/music/') || str_starts_with($path, '/tracks/slides/') || str_starts_with($path, '/images/') || str_starts_with($path, '/audio/') || str_starts_with($path, '/messages/conversation/') || str_starts_with($path, '/account/confirm/') || str_starts_with($path, '/port/') || $path === '/port') {
            return true;
        }

        if ($this->isForteApplicationRoute($path)) {
            return true;
        }

        if (in_array($path, [
            '', '/',
            '/threads', '/threads/',
            '/about', '/about/', '/start', '/start/',
            '/themes', '/themes/',
            '/agent', '/agent/', '/agent/start', '/agent/start/',
            '/docs', '/docs/',
            '/lobby', '/lobby/',
            '/instance', '/instance/', '/backup', '/backup/', '/tools/backup', '/tools/backup/',
            '/tools/sqlite', '/tools/sqlite/',
            '/offline', '/offline/', '/offline/reader', '/offline/reader/', '/offline/missing', '/offline/missing/',
            '/tools/llm-exchanges', '/tools/llm-exchanges/',
            '/downloads/images.zip', '/downloads/images.tar', '/downloads/repository.tar.gz', '/downloads/repository.zip',
            '/downloads/read_model.sqlite3', '/downloads/sqlite_query_catalog.sql',
            '/offline/snapshot.sqlite3',
            '/activity', '/activity/', '/recent', '/recent/', '/gallery', '/gallery/', '/music', '/music/', '/music/slides', '/tracks', '/tracks/', '/tracks/slides', '/guestbook', '/guestbook/', '/support', '/support/', '/backlog', '/backlog/', '/backlog/start', '/backlog/start/', '/backlog.txt', '/backlog/start.txt', '/backlog/board', '/backlog/board/', '/backlog/plans', '/backlog/plans/', '/backlog/plans.txt',
            '/users', '/users/', '/users/pending', '/users/pending/',
            '/tools/user-access', '/tools/user-access/', '/tools/user-access/pending', '/tools/user-access/pending/',
            '/tags', '/tags/',
            '/calendar', '/calendar/',
            '/toys', '/toys/',
            '/tools', '/tools/', '/tools/status.txt', '/tools/preferences', '/tools/preferences/', '/tools/bookmarklets', '/tools/bookmarklets/', '/tools/outbox', '/tools/outbox/',
            '/tools/codebase', '/tools/codebase/', '/tools/feature-flags', '/tools/feature-flags/', '/tools/operations', '/tools/operations/', '/tools/deploy', '/tools/deploy/', '/tools/import', '/tools/import/',
            '/tools/fastmod', '/tools/fastmod/',
            '/tools/visitor-statistics', '/tools/visitor-statistics/',
            '/tools/usage-log', '/tools/usage-log/', '/tools/usage-log/upload', '/tools/usage-reports', '/tools/usage-reports/', '/tools/push-reports', '/tools/push-reports/',
            '/tools/history', '/tools/history/',
            '/tools/tag-unlocks', '/tools/tag-unlocks/',
            '/compose/thread', '/compose/reply',
            '/unread', '/unread/', '/inbox', '/inbox/', '/api/inbox/unread', '/api/inbox/catch_up', '/staged', '/staged/',
            '/messages', '/messages/', '/messages/inbox', '/messages/sent', '/api/private_messages/conversation', '/api/private_messages/conversations', '/api/private_messages/unread', '/api/private_messages/read',
            '/account', '/account/', '/account/key', '/account/key/', '/account/key/share', '/account/sign-in', '/account/sign-in/', '/invites', '/invites/',
            '/api', '/api/', '/api/version', '/api/host_check', '/api/report_thread', '/api/list_index', '/api/search', '/api/checkin',
            '/api/get_thread', '/api/get_post', '/api/get_like_state', '/api/get_profile', '/api/get_username', '/api/get_username_claim_cta', '/api/pending_keys',
            '/api/read_model_status', '/api/set_identity_hint', '/api/clear_identity',
            '/api/auth_challenge', '/api/authenticate_identity', '/api/auth_status', '/api/sign_in_readout', '/api/create_thread', '/api/create_quote',
            '/api/key_bootstrap_status', '/api/prepare_key_bootstrap', '/api/finalize_key_bootstrap',
            '/api/prepare_thread', '/api/prepare_quote', '/api/prepare_identity', '/api/create_reply',
            '/api/prepare_reply', '/api/create_prepared_post', '/api/create_signed_post', '/api/create_pollyanna_post', '/api/prepare_retraction', '/api/create_prepared_retraction', '/api/prepare_post_format', '/api/create_prepared_post_format', '/api/create_identity', '/api/update_key',
            '/api/analyze_post', '/api/score_post', '/api/generate_agent_reply', '/api/scripture_reply_status', '/api/expand_agent_reply', '/api/agent_expansion_status',
            '/api/apply_thread_tag', '/api/apply_post_tag', '/api/apply_signed_reaction',
            '/api/prepare_profile_name', '/api/finalize_profile_name',
            '/api/prepare_key_retirement', '/api/finalize_key_retirement', '/api/key_retirement_status', '/api/prepare_private_access_confirmation', '/api/confirm_private_access', '/api/private_access_status',
            '/api/inspect_invitation', '/api/prepare_invitation', '/api/create_prepared_invitation', '/api/prepare_invitation_redemption',
            '/api/preview_tagsets', '/api/prepare_tagsets_change', '/api/finalize_tagsets_change',
            '/api/prepare_fastmod_rubrics', '/api/finalize_fastmod_rubrics', '/api/feature_flags/navigation', '/api/read_event_phrase', '/api/set_feature_flag', '/api/prepare_feature_flag_change', '/api/finalize_feature_flag_change', '/api/prepare_attribution_cutoff', '/api/finalize_attribution_cutoff', '/api/prepare_operator_grant', '/api/finalize_operator_grant', '/api/link_identity', '/api/approve_user',
            '/forte', '/forte/', '/llms.txt', '/discover.txt', '/robots.txt', '/skill.md', '/agent/setup.txt',
            '/latest', '/top', '/leetness', '/queue', '/add', '/random', '/search',
        ], true)) {
            return true;
        }

        return preg_match(
            '#^/(?:docs/.+|toys/[a-z][a-z0-9-]*|tools/bookmarklets/[a-z]+(?:-[a-z]+)*\.txt|tools/llm-exchanges/\d+|tools/user-access/(?:accounts|profiles)/[^/]+|approvals/root/[^/]+|tools/feature-flags/changes/[^/]+|source/current/.+|source/blob/[^/]+/.+|source/commits/[^/]+|backlog/PF-\d{8}-[FBO]\d{2,}(?:\.txt)?|threads/[^/]+(?:/forte)?|forte/threads/[^/]+/replies|tags/[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*|calendar/[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*(?:/\d{4}-\d{2}-\d{2})?|calendar(?:/[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*)?\.ics|posts/[^/]+|records/[^/]+|profiles/[^/]+(?:/approve)?|user/[^/]+|latest/\d+|top/\d+|queue/\d+)/?$#',
            $path,
        ) === 1;
    }

    private function isForteApplicationRoute(string $path): bool
    {
        return $path === '/forte'
            || str_starts_with($path, '/forte/')
            || str_starts_with($path, '/api/forte_')
            || str_starts_with($path, '/api/get_forte_');
    }

    /**
     * Only redirects straight to the Lobby when this session has already
     * confirmed the viewer's identity (authenticated_identity_id is set)
     * and confirmed they're not an approved member - a fact we actually
     * know. A session that only carries the weaker lobby_identity_id signal
     * (currently only set by sign-out's downgrade-not-forget
     * behavior) hasn't been freshly verified either way, so it falls
     * through to shouldRenderAuthenticationResume() instead, which gives
     * the browser's saved key a chance to silently re-authenticate before
     * assuming the viewer needs to register. Without this distinction, an
     * approved member whose session was downgraded to lobby-only got
     * bounced to a hard "you need to be registered and approved" redirect
     * even when their browser key could resolve it immediately - which is
     * exactly what already happens silently when they click a nav link
     * instead, since auth_navigation.js's in-page guard performs this same
     * resume attempt before every same-origin navigation. (A fully empty
     * session - no signal at all - already fell through to the resume flow
     * correctly before this change; only the lobby_identity_id-only case
     * was affected.)
     *
     * @param array<string, mixed> $query
     */
    private function membersOnlyLobbyRedirect(string $method, string $path, array $query): bool
    {
        $viewerProfile = $this->authenticatedViewerProfile();

        return $viewerProfile !== null
            && ((int) ($viewerProfile['is_approved'] ?? 0)) !== 1
            && $method === 'GET' && in_array($path, ['/', '/threads', '/threads/'], true)
            && $query === [];
    }

    /** @param array<string, mixed> $query */
    private function shouldRenderAuthenticationResume(string $method, string $path, array $query): bool
    {
        if ($method !== 'GET'
            || $this->authenticatedViewerProfile() !== null
            || str_starts_with($path, '/api')
            || str_starts_with($path, '/downloads/')
            || (\ForumRewrite\Http\AtomFeed::requested($query))
        ) {
            return false;
        }

        return true;
    }

    /**
     * Temporary diagnostic instrumentation for tracking down what session
     * state real visitors actually land in when the Lobby gate doesn't
     * treat them as a confirmed approved member. Appends one JSON line per
     * gate decision to state/logs/lobby_gate.log (gitignored), rotating to
     * lobby_gate.log.1 every LOBBY_GATE_LOG_ROTATE_LINES lines so it can't
     * grow unbounded while still keeping one full prior generation instead
     * of silently discarding old entries. Safe to remove once the open
     * question in docs/plans/ (why a real visitor's session ends up here
     * without an explicit /api/clear_identity call) is resolved.
     */
    private function logLobbyGateDiagnostics(string $decision, string $method, string $path): void
    {
        $logPath = $this->projectRoot . '/state/logs/lobby_gate.log';
        $logDir = dirname($logPath);
        if (!is_dir($logDir) && !@mkdir($logDir, 0777, true) && !is_dir($logDir)) {
            return;
        }

        if (is_file($logPath) && $this->countLines($logPath) >= self::LOBBY_GATE_LOG_ROTATE_LINES) {
            @rename($logPath, $logPath . '.1');
        }

        $authenticatedIdentityId = $this->viewerSessions()->identityId();
        $lobbyIdentityId = $this->viewerSessions()->lobbyIdentityId();
        $identityHint = strtolower(trim((string) ($_COOKIE['identity_hint'] ?? '')));
        $viewerProfile = $authenticatedIdentityId !== '' ? $this->fetchProfileByIdentityId($authenticatedIdentityId) : null;

        $line = [
            'time' => gmdate('Y-m-d\TH:i:s\Z'),
            'decision' => $decision,
            'method' => $method,
            'path' => $path,
            'session_cookie_present' => $this->viewerSessions()->hasCookie(),
            'has_authenticated_identity_id' => $authenticatedIdentityId !== '',
            'authenticated_identity_suffix' => $authenticatedIdentityId === '' ? null : substr($authenticatedIdentityId, -8),
            'authenticated_identity_is_approved' => $viewerProfile === null ? null : ((int) ($viewerProfile['is_approved'] ?? 0)) === 1,
            'has_lobby_identity_id' => $lobbyIdentityId !== '',
            'lobby_identity_suffix' => $lobbyIdentityId === '' ? null : substr($lobbyIdentityId, -8),
            'identity_hint' => $identityHint === '' ? null : $identityHint,
            'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160),
        ];

        @file_put_contents($logPath, json_encode($line, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function countLines(string $path): int
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            return 0;
        }

        $lines = 0;
        while (!feof($handle)) {
            $lines += substr_count((string) fread($handle, 1024 * 1024), "\n");
        }
        fclose($handle);

        return $lines;
    }

    private function renderAuthenticationResumePage(string $returnTo): string
    {
        return $this->renderPageTemplate(
            'authentication_resume.php',
            ['returnTo' => $returnTo],
            'Reconnecting',
            'account',
            $this->identityScripts(['/assets/private_site_auth.js']),
        );
    }

    private function lobbyController(): LobbyController
    {
        return new LobbyController(
            $this->routeServices(),
            $this->lobbyViewerProfile(...),
            $this->authenticatedViewerProfile(...),
        );
    }

    private function composeAndAccountKeyController(): ComposeAndAccountKeyController
    {
        return new ComposeAndAccountKeyController(
            $this->routeServices(),
            $this->fetchPost(...),
            $this->resolveViewerProfileFromIdentityHint(...),
        );
    }

    private function apiTextController(): ApiTextController
    {
        return new ApiTextController(
            $this->routeServices(),
            $this->fetchThread(...),
            $this->fetchThreadPosts(...),
            $this->fetchPost(...),
            $this->fetchProfileBySlug(...),
            $this->displayThreadTitle(...),
            \ForumRewrite\Support\SourceRepository::fromProjectRoot($this->projectRoot),
            $this->authenticatedViewerProfile(...),
            $this->fetchProfileByIdentityId(...),
            function (PDO $pdo): bool {
                $metadata = ReadModelMetadata::readMetadata($pdo);
                return !$this->staleMarker()->exists()
                    && ($metadata['repository_root'] ?? null) === $this->repositoryRoot
                    && ReadModelMetadata::hasExpectedSchemaIdentity($metadata)
                    && ($metadata['repository_head'] ?? null) === ReadModelMetadata::repositoryHead($this->repositoryRoot);
            },
        );
    }

    private function tagApiController(): TagApiController
    {
        return new TagApiController(
            $this->routeServices(),
            $this->resolveViewerProfileFromIdentityHint(...),
        );
    }

    private function identityHintController(): IdentityHintController
    {
        return new IdentityHintController($this->routeServices());
    }

    private function mediaEmbedPreviewController(): MediaEmbedPreviewController
    {
        return new MediaEmbedPreviewController($this->routeServices(), $this->projectRoot, posterStore: $this->mediaEmbedPosterStore());
    }

    /** The poster copies, when Media embed posters (and the flags it needs) are on. */
    private function mediaEmbedPosterStore(): ?\ForumRewrite\View\MediaEmbedPosterStore
    {
        return $this->featureFlags()->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_POSTERS_ENABLED)
            ? \ForumRewrite\View\MediaEmbedPosterStore::openAt($this->projectRoot)
            : null;
    }

    private function recordHistoryActivity(array $viewer): void
    {
        if (($viewer['is_approved']??0)!=1 || !$this->featureFlags()->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED)) return;
        $identity=(string)($viewer['identity_id']??'');
        if (!str_starts_with($identity,'openpgp:')) return;
        // Scheduling hints must not make authentication or unread status depend on sync storage.
        try {
            $pdo=\ForumRewrite\Messaging\PrivateMessageHistorySyncDatabaseConfig::open($this->projectRoot,PrivateConfig::load($this->projectRoot));
            (new \ForumRewrite\Messaging\PrivateMessageHistorySyncStore($pdo))->recordActivity(strtolower($viewer['username_token']),substr($identity,8),time());
        } catch (\Throwable $e) { /* Ordinary auth/reading remains available during sync outages. */ }
    }

    private function signInReadoutController(): \ForumRewrite\Http\SignInReadoutController
    {
        return new \ForumRewrite\Http\SignInReadoutController($this->routeServices(), $this->profileForIdentityHint(...));
    }

    private function authApiController(): AuthApiController
    {
        return new AuthApiController(
            $this->routeServices(),
            $this->authenticatedViewerProfile(...),
            $this->recordHistoryActivity(...),
        );
    }

    private function localDevelopmentImport(): \ForumRewrite\Support\LocalDevelopmentImport
    {
        return new \ForumRewrite\Support\LocalDevelopmentImport($this->repositoryRoot);
    }

    private function privateMessageApiController(): PrivateMessageApiController
    {
        return new PrivateMessageApiController(
            $this->routeServices(),
            $this->authenticatedViewerProfile(...),
            $this->privateMessageStore(...),
            $this->recordHistoryActivity(...),
            fn (): \ForumRewrite\Messaging\PrivateMessageHistorySyncStore => new \ForumRewrite\Messaging\PrivateMessageHistorySyncStore(
                \ForumRewrite\Messaging\PrivateMessageHistorySyncDatabaseConfig::open($this->projectRoot, PrivateConfig::load($this->projectRoot))),
            $this->localConnection(...),
        );
    }

    private function portPageController(): \ForumRewrite\Http\PortPageController
    {
        return new \ForumRewrite\Http\PortPageController(
            $this->routeServices(),
            $this->resolveViewerProfileFromIdentityHint(...),
            fn (string $flag): bool => $this->featureFlags()->isEnabled($flag),
            $this->routeServices()->writer()->heldPorts(),
        );
    }

    private function stagedPageController(): \ForumRewrite\Http\StagedPageController
    {
        return new \ForumRewrite\Http\StagedPageController($this->routeServices(), $this->authenticatedViewerProfile(...));
    }

    private function agentCheckinController(): \ForumRewrite\Http\AgentCheckinController
    {
        return new \ForumRewrite\Http\AgentCheckinController(
            $this->routeServices(),
            $this->displayThreadTitle(...),
            $this->appVersion(),
            $this->featureFlags()->isEnabled(FeatureFlagRegistry::TAG_UNLOCKS_ENABLED),
            $this->authenticatedViewerProfile(...),
            $this->featureFlags()->isEnabled(FeatureFlagRegistry::INBOX_ENABLED) ? $this->inboxPageController(...) : null,
            $this->featureFlags()->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED),
        );
    }

    private function inboxPageController(): \ForumRewrite\Http\InboxPageController
    {
        return new \ForumRewrite\Http\InboxPageController(
            $this->routeServices(),
            $this->authenticatedViewerProfile(...),
            $this->featureFlags()->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED) ? $this->privateMessageStore(...) : null,
            fn (): \ForumRewrite\Inbox\InboxMarkStore => new \ForumRewrite\Inbox\InboxMarkStore(\ForumRewrite\Inbox\InboxDatabaseConfig::open($this->projectRoot)),
        );
    }

    private function privateMessagePageController(): PrivateMessagePageController
    {
        return new PrivateMessagePageController(
            $this->routeServices(),
            $this->authenticatedViewerProfile(...),
            $this->privateMessageStore(...),
            $this->localConnection(...),
            fn (): string => $this->localDevelopmentImport()->token(),
        );
    }

    /** @return array{source:string,identity_id:string,username_token:string,connected_at:string}|null */
    private function localConnection(): ?array
    {
        return \ForumRewrite\Support\LocalConnection::forProject($this->projectRoot, PrivateConfig::load($this->projectRoot))->activeFor($_SERVER);
    }

    private function writePostAndIdentityApiController(): WritePostAndIdentityApiController
    {
        return new WritePostAndIdentityApiController($this->routeServices());
    }

    private function identityApprovalAndInvitationApiController(): IdentityApprovalAndInvitationApiController
    {
        return new IdentityApprovalAndInvitationApiController(
            $this->routeServices(),
            $this->authenticatedViewerProfile(...),
            $this->fetchProfileBySlug(...),
            $this->resolveViewerProfileFromIdentityHint(...),
        );
    }

    private function forteContentAndUserDetailApiController(): ForteContentAndUserDetailApiController
    {
        return new ForteContentAndUserDetailApiController(
            $this->routeServices(),
            $this->fetchPost(...),
        );
    }

    private function forteActivityController(): ForteActivityController
    {
        return new ForteActivityController(
            $this->routeServices(),
            $this->commitsCapabilityAvailable(...),
            $this->enqueueReadModelRecovery(...),
            $this->sendReadModelCapabilityUnavailable(...),
        );
    }

    /**
     * @param array{sort_value: string, id: int}|null $afterCursor
     * @return array{items: array<int, array<string, mixed>>, has_more: bool}
     */
    private function fetchActivity(string $view, string $sortColumn = 'date', string $sortDirection = 'desc', ?array $afterCursor = null): array
    {
        return $this->routeServices()->activityService()->fetchActivity($view, $sortColumn, $sortDirection, $afterCursor);
    }

    private function sourcePathHref(string $sourcePath, string $sourceCommitSha): ?string
    {
        return $this->routeServices()->activityService()->sourcePathHref($sourcePath, $sourceCommitSha);
    }

    private function sourceCommitHref(string $sourceCommitSha): ?string
    {
        return $this->routeServices()->activityService()->sourceCommitHref($sourceCommitSha);
    }

    /**
     * @return array{path:string,href:string}
     */
    private function sourceSignatureLink(string $sourcePath): array
    {
        return $this->routeServices()->activityService()->sourceSignatureLink($sourcePath);
    }

    private function sourceSignatureStatus(
        string $sourcePath,
        string $authorIdentityId,
        string $sourceSignaturePath,
        bool $authorIdentityIdIsCanonical = false
    ): string
    {
        return $this->routeServices()->activityService()->sourceSignatureStatus($sourcePath, $authorIdentityId, $sourceSignaturePath, $authorIdentityIdIsCanonical);
    }

    private function encodeSourcePathForUrl(string $sourcePath): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $sourcePath)));
    }

    /** The request's sign-in state; opened lazily if something asks before handle() set it. */
    private function viewerSessions(): \ForumRewrite\Session\ViewerSessions
    {
        return $this->viewerSessions ??= $this->openViewerSessions();
    }

    private function openViewerSessions(): \ForumRewrite\Session\ViewerSessions
    {
        $projectRoot = $this->projectRoot;
        return new \ForumRewrite\Session\ViewerSessions(
            static fn (): \ForumRewrite\Session\ViewerSessionStore => new \ForumRewrite\Session\ViewerSessionStore(
                \ForumRewrite\Session\ViewerSessionDatabaseConfig::open($projectRoot, PrivateConfig::load($projectRoot))
            ),
            $_COOKIE,
            \ForumRewrite\Session\ViewerSessionCookie::requestIsHttps($_SERVER),
        );
    }

    /**
     * @return list<string>
     */
    private function noStoreHeaders(): array
    {
        return $this->routeServices()->noStoreHeaders();
    }

    /**
     * @param array<string, mixed> $query
     */
    private function handleApproveUserSubmit(string $slug, array $query): void
    {
        $profile = $this->fetchProfileBySlug($slug);
        if ($profile === null) {
            $this->notFound();
            return;
        }

        $this->sendHtml(
            $this->renderProfilePage(
                $profile,
                false,
                null,
                'Approval requires a browser signature. Enable JavaScript and refresh this page before trying again.',
                true
            ),
            400
        );
    }

    private function pdo(): PDO
    {
        return $this->routeServices()->pdo();
    }

    private function commitsCapabilityAvailable(): bool
    {
        if ($this->commitsCapabilityAvailable !== null) {
            return $this->commitsCapabilityAvailable;
        }

        try {
            return $this->commitsCapabilityAvailable = (new ReadModelCapabilityInspector())->commitsAvailable($this->pdo());
        } catch (\Throwable) {
            return $this->commitsCapabilityAvailable = false;
        }
    }

    private function enqueueReadModelRecovery(): void
    {
        try {
            $this->taskQueueStore()->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        } catch (\Throwable) {
            // Visitor recovery remains safe even if the private queue is not
            // writable; status/cron tooling provides the operator diagnosis.
        }
    }

    private function sendReadModelCapabilityUnavailable(): void
    {
        $this->sendJson([
            'status' => 'error',
            'error' => 'read_model_capability_unavailable',
            'message' => 'Commit history is temporarily unavailable while site data updates.',
        ], 503);
    }

    private function taskQueueStore(): SqliteTaskQueueStore
    {
        if ($this->taskQueueStoreInitialized) {
            if ($this->taskQueueStore === null) {
                throw new RuntimeException('Task queue is unavailable.');
            }

            return $this->taskQueueStore;
        }

        $this->taskQueueStoreInitialized = true;
        $path = TaskQueueDatabaseConfig::path($this->projectRoot);
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Task queue directory is not writable.');
        }

        $this->taskQueueStore = new SqliteTaskQueueStore(new PDO('sqlite:' . $path));

        return $this->taskQueueStore;
    }

    private function executionLock(): ExecutionLock
    {
        return new ExecutionLock(dirname($this->databasePath) . '/forum-rewrite.lock');
    }

    private function staleMarker(): ReadModelStaleMarker
    {
        return new ReadModelStaleMarker($this->databasePath);
    }

    /**
     * @return array<string, string>
     */
    private function readMetadata(): array
    {
        return ReadModelMetadata::readMetadata($this->routeServices()->pdoWithoutTagSetup());
    }

    private function notFound(): void
    {
        $this->routeServices()->notFound();
    }

    private function sendQdbExperienceResult(QdbExperienceRouteResult $result): void
    {
        if ($result->isRedirect()) {
            $this->sendRedirect($result->redirectLocation(), $result->redirectMessage(), 302);
            return;
        }

        $this->sendHtml($result->html(), 200);
    }

    private function sendHtml(string $html, int $statusCode, array $headers = []): void
    {
        $this->routeServices()->sendHtml($html, $statusCode, $headers);
    }

    /** A private site's offline snapshot (or compact update), published on first request as on public sites. */
    private function sendMembersOfflineSnapshot(bool $update): void
    {
        $root = $this->docsStaticRoot();
        $locator = new \ForumRewrite\Offline\OfflineSnapshotLocator();
        $path = $update ? $locator->servedUpdatePath($root) : $locator->servedSnapshotPath($root);
        if ($path === null && !$update) {
            $path = (new ExecutionLock($root . '/offline/snapshot-bootstrap.lock'))->withExclusiveLock(
                fn (): ?string => $locator->servedSnapshotPath($root)
                    ?? (new \ForumRewrite\Offline\OfflineSnapshotPublisher($root, new \ForumRewrite\Offline\PublicOfflineSnapshotBuilder($this->projectRoot)))->publish($this->databasePath)['path'],
            );
        }
        $bytes = $path !== null ? @file_get_contents($path) : false;
        $headers = ['Cache-Control: private, no-store', 'Vary: Cookie'];
        if ($bytes === false) {
            $this->sendText('No offline snapshot is published yet.', 404, $headers);
            return;
        }
        $this->routeServices()->sendBinary($bytes, 'application/x-sqlite3', $headers);
    }

    /**
     * One numbered pack of small image copies for the offline web app, from a place to its end.
     * The headers say whether the pack is closed and which pack is the newest, so a device knows
     * what to ask for next. Never shareable: a removal can change a closed pack.
     */
    private function sendOfflineImagePack(string $name, int $from): void
    {
        $headers = ['Cache-Control: private, no-store', 'Vary: Cookie'];
        $answer = $this->featureFlags()->isEnabled(FeatureFlagRegistry::OFFLINE_IMAGES_ENABLED)
            ? (new \ForumRewrite\Offline\OfflineImagePacks(new \ForumRewrite\Images\ImageStore($this->repositoryRoot)))->answer($name, $from)
            : null;
        if ($answer === null) {
            $this->sendText('No such offline image pack.', 404, $headers);
            return;
        }
        $this->routeServices()->sendBinary($answer['bytes'], 'application/octet-stream', [
            ...$headers,
            'X-Offline-Pack: ' . $answer['pack'],
            'X-Offline-Pack-Closed: ' . ($answer['closed'] ? 'yes' : 'no'),
            'X-Offline-Pack-Newest: ' . $answer['newest'],
            'X-Offline-Pack-Size: ' . $answer['size'],
            'X-Offline-Packs-On-Device: ' . $answer['packs_on_device'],
        ]);
    }

    private function sendText(string $text, int $statusCode, array $headers = []): void
    {
        $this->routeServices()->sendText($text, $statusCode, $headers);
    }

    private function currentSourcePathExists(string $relativePath): bool
    {
        return SourcePathValidator::currentPathExists($this->repositoryRoot, $relativePath);
    }

    private function sourceCommitDetails(string $commitSha): ?string
    {
        if (!is_dir($this->repositoryRoot . '/.git')) {
            return null;
        }

        $metadataCommand = sprintf(
            'git -C %s show -s --format=%%H%%n%%aI%%n%%s %s 2>/dev/null',
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($commitSha)
        );
        $metadataOutput = [];
        $metadataExitCode = 0;
        exec($metadataCommand, $metadataOutput, $metadataExitCode);
        if ($metadataExitCode !== 0 || count($metadataOutput) < 3) {
            return null;
        }

        $files = $this->routeServices()->activityService()->sourceCommitFiles($commitSha);
        if ($files === null) {
            return null;
        }

        $lines = [
            'Commit: ' . trim($metadataOutput[0]),
            'Author-Date: ' . trim($metadataOutput[1]),
            'Subject: ' . trim($metadataOutput[2]),
            'Files:',
        ];

        foreach ($files as $file) {
            $line = $file['status'] . ' ';
            if ($file['previous_path'] !== '') {
                $line .= $file['previous_path'] . ' -> ';
            }
            $lines[] = $line . $file['path'];
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendJson(array $payload, int $statusCode, array $headers = []): void
    {
        $this->routeServices()->sendJson($payload, $statusCode, $headers);
    }

    private function sendFeed(string $xml, int $statusCode): void
    {
        $this->routeServices()->sendFeed($xml, $statusCode);
    }

    private function sendRedirect(string $location, string $message, int $statusCode = 303, array $headers = [], string $activeSection = 'compose'): void
    {
        $this->routeServices()->sendRedirect($location, $message, $statusCode, $headers, $activeSection);
    }

    /**
     * @param array<string, mixed> $result
     * @return list<string>
     */
    private function serverTimingHeaders(array $result): array
    {
        return $this->routeServices()->serverTimingHeaders($result);
    }

    private function renderMessagePage(string $title, string $heading, string $message, string $activeSection): string
    {
        return $this->routeServices()->renderMessagePage($title, $heading, $message, $activeSection);
    }

    private function renderLobbyAccessRequiredPage(): string
    {
        return $this->renderPageTemplate(
            'message.php',
            [
                'heading' => 'Approval required',
                'message' => 'Your access is pending approval. Once you are fully authenticated, you can access this page.',
                'viewerProfile' => $this->lobbyViewerProfile(),
            ],
            'Approval required',
            'lobby',
        );
    }

}
