<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\Application;
use ForumRewrite\BrowserRuntimeProfile;
use ForumRewrite\Docs\PlatformDocsCatalog;
use ForumRewrite\Offline\OfflineSnapshotBootstrap;
use ForumRewrite\Offline\OfflineSnapshotLocator;
use ForumRewrite\ReadModel\ReadModelConnection;
use ForumRewrite\SiteConfig;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Statistics\VisitorStatisticsObserver;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\TaskQueue\AutomaticReadModelRebuild;
use RuntimeException;
use Throwable;

final class FrontController
{
    private readonly string $publicRoot;

    /** Request-scoped memo for activeStaticReleaseRoot(); the controller lives one request. */
    private ?string $activeStaticReleaseRootMemo = null;
    private bool $activeStaticReleaseRootResolved = false;

    /** This request's cookies and members-only setting, for the wait page's saved-copy choice. */
    private array $requestCookies = [];
    /** The path asked for; the saved wait page's links lead back to it. */
    private string $requestPath = '/';
    private ?bool $approvedMembersOnly = null;

    public function __construct(
        private readonly string $projectRoot,
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly string $staticHtmlRoot,
        ?string $publicRoot = null,
    ) {
        $this->publicRoot = $publicRoot ?? ($projectRoot . '/public');
        \ForumRewrite\Qdb\QdbModeration::useRepository($repositoryRoot);
    }

    /**
     * @param array<string, string> $cookies
     */
    public function handle(string $method, string $requestUri, array $cookies = []): void
    {
        try { $this->handleRequest($method,$requestUri,$cookies); }
        catch (Throwable $error) {
            if (!\ForumRewrite\Http\ApiErrors::isApi($requestUri)) throw $error;
            error_log('API host failure: ' . $error->getMessage());
            $this->requestReadModelSchemaRecovery($error);
            $busy = str_contains($error->getMessage(),'Timed out waiting for execution lock:') || $error instanceof \ForumRewrite\Deploy\PrebuildSwitching;
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            http_response_code(503);
            $payload=['status'=>$busy ? 'busy' : 'error','code'=>$busy ? 'busy' : 'temporarily_unavailable','error'=>'The instance is temporarily unavailable. Keep your draft or saved operation; check its status before retrying.'];
            if($busy) { header('Retry-After: 10'); $payload['retry_after']=10; }
            echo json_encode($payload, JSON_THROW_ON_ERROR);
        }
        try {
            \ForumRewrite\Deploy\Prebuild::pokeIfDue($this->projectRoot);
        } catch (Throwable $error) {
            error_log('Prebuild poke failed: ' . $error->getMessage());
        }
        if (HostCheck::pending()) {
            try {
                $this->hostCheck()->afterResponse();
            } catch (Throwable $error) {
                error_log('Host check after the response failed: ' . $error->getMessage());
            }
        }
        if (\ForumRewrite\Push\PushAfterResponse::requested()) {
            try {
                \ForumRewrite\Push\PushAfterResponse::run($this->projectRoot, $this->databasePath);
            } catch (Throwable $error) {
                error_log('Push notices after the response failed: ' . $error->getMessage());
            }
        }
    }

    private function hostCheck(): HostCheck
    {
        $queuePath = \ForumRewrite\TaskQueue\TaskQueueDatabaseConfig::path($this->projectRoot);

        return new HostCheck($this->projectRoot, worker: static function () use ($queuePath): array {
            if (!is_file($queuePath)) {
                return ['status' => 'not_observed', 'last_completed_at' => null];
            }
            try {
                return (new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new \PDO('sqlite:' . $queuePath), false))->executorHeartbeatStatus();
            } catch (Throwable) {
                return ['status' => 'unavailable', 'last_completed_at' => null];
            }
        });
    }

    /** /api/host_check: `?run=1` starts a check, `?token=&elapsed=` reports it, no arguments shows the saved result. */
    private function serveHostCheck(string $requestUri): void
    {
        parse_str((string) parse_url($requestUri, PHP_URL_QUERY), $query);
        $check = $this->hostCheck();
        if (isset($query['run'])) {
            $text = $check->start();
        } elseif (is_string($query['token'] ?? null) && is_string($query['elapsed'] ?? null) && ctype_digit($query['elapsed'])) {
            $text = $check->report($query['token'], (int) $query['elapsed']);
        } else {
            $text = $check->savedText();
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        // A length and a closed connection let a client treat the answer as complete before the request ends.
        header('Content-Length: ' . strlen($text));
        header('Connection: close');
        echo $text;
    }

    private function handleRequest(string $method, string $requestUri, array $cookies = []): void
    {
        $this->requestCookies = $cookies;
        $this->requestPath = (string) (parse_url($requestUri, PHP_URL_PATH) ?: '/');
        // A site pack with `Search-Indexing: off`: every PHP-served response, baked pages included, asks search engines not to index it.
        if (!\ForumRewrite\ActiveSitePack::searchIndexingAllowed()) header('X-Robots-Tag: noindex, nofollow');
        if (\ForumRewrite\Http\ClientDownload::serve($method, $requestUri, $this->publicRoot)) return;
        if ((new \ForumRewrite\Docs\DocsResponder($this->projectRoot, $this->staticHtmlRoot))->serve($method, $requestUri)) {
            return;
        }
        // Operators preview the wait pages on a live site without breaking anything; nothing here touches the read model.
        $waitPreview = $method === 'GET' ? (self::WAIT_PREVIEWS[parse_url($requestUri, PHP_URL_PATH) ?: ''] ?? null) : null;
        if ($waitPreview !== null) {
            // No saved page yet (say, right after the deploy that brought this): start one, never render it here.
            (new SavedWaitPage($this->projectRoot, $this->repositoryRoot))->startRefreshIfMissing($this->repositoryRoot, $this->databasePath, $this->publicRoot);
            header('Cache-Control: no-store');
            header('X-Robots-Tag: noindex');
            $this->sendHtml(match ($waitPreview) {
                'busy' => $this->renderBusyError(),
                'failed' => $this->renderReadModelRecovery('failed', [
                    'reason' => 'attempts_used_up (preview)',
                    'next_try' => gmdate('Y-m-d\\TH:i:s\\Z', time() + 900),
                    'attempts' => '3 of 3',
                    'error' => 'worker_interrupted: No progress since 2026-12-06T21:00:00+00:00; the worker stopped.',
                ], preview: true),
                'updating' => $this->renderReadModelRecovery('updating', [], new WaitProgress('index posts', 12400, 30000, 250, 170), true),
                default => $this->renderReadModelRecovery($waitPreview, preview: true),
            }, 200);
            return;
        }
        // The host check answers without the read model, so it works while the site is rebuilding.
        if ($method === 'GET' && $this->requestPath === '/api/host_check') {
            $this->serveHostCheck($requestUri);
            return;
        }
        // Keep discovery independent of sessions, read-model initialization and public caches.
        if ($method === 'GET' && parse_url($requestUri, PHP_URL_PATH) === \ForumRewrite\Support\FrontendInstance::PATH) {
            header('Cache-Control: no-store, private');
            header('Content-Length: 0');
            header('X-V3-Instance: ' . \ForumRewrite\Support\FrontendInstance::identity($this->projectRoot, $this->repositoryRoot, $this->databasePath));
            http_response_code(204);
            return;
        }
        // The browser check needs only the request, so it answers when sessions, the read model or caches can't.
        if (DiagnosticsPage::matches($method, parse_url($requestUri, PHP_URL_PATH) ?: '')) {
            header('X-Robots-Tag: noindex');
            $html = DiagnosticsPage::render($this->projectRoot, $_SERVER, $cookies);
            $this->sendHtml($method === 'HEAD' ? '' : $html, 200);
            return;
        }

        // The welcome page needs even less, so it tells a visitor they reached the site whatever its state.
        if (WelcomePage::matches($method, parse_url($requestUri, PHP_URL_PATH) ?: '')) {
            $this->sendHtml($method === 'HEAD' ? '' : WelcomePage::render($this->projectRoot), 200);
            return;
        }

        $configurationError = $this->configurationError();
        if ($configurationError !== null) {
            $this->sendHtml($this->renderConfigurationError($configurationError), 503);
            return;
        }

        // Development pages always bypass public/static caches and deployment automation.
        $localDevelopmentRequest = \ForumRewrite\Support\LocalDevelopmentImport::isEntry($requestUri)
            && \ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER);

        $featureFlags = \ForumRewrite\Support\RequestTiming::measure('flags', fn () => FeatureFlagEvaluator::forApplication($this->repositoryRoot, $this->projectRoot));
        \ForumRewrite\Support\RequestTiming::enable($featureFlags->isEnabled(FeatureFlagRegistry::PAGE_TIMING_ENABLED));
        // One address per board: sessions and browser keys do not carry between www and the bare domain.
        if ($featureFlags->isEnabled(FeatureFlagRegistry::WWW_REDIRECT_ENABLED)
            && ($bareAddress = WwwRedirect::target($method, $requestUri, $_SERVER)) !== null) {
            header('Location: ' . $bareAddress, true, 301);
            // Revalidate, so turning the flag off takes effect at once.
            header('Cache-Control: no-cache');
            return;
        }
        $approvedMembersOnly = $featureFlags->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);
        $this->approvedMembersOnly = $approvedMembersOnly;

        $highTraffic = new HighTrafficCache($this->projectRoot, $this->repositoryRoot, $this->databasePath, $this->publicRoot);
        if (!$localDevelopmentRequest && !$approvedMembersOnly && $requestUri !== '/internal/high-traffic/refresh' && HighTrafficAutomation::turnOnEnabled($highTraffic)) {
            $rate = HighTrafficRate::forCache($highTraffic);
            // Only the request that opens a new second checks the rate. Pages are still
            // rendered by the isolated worker, never from this request.
            if ($rate->record()) {
                try { HighTrafficAutomation::checkTurnOn(new HighTrafficMode($highTraffic), $rate); }
                catch (Throwable $error) { $highTraffic->report($error); }
            }
        }
        if ($requestUri === '/internal/high-traffic/refresh') {
            header('Cache-Control: no-store');
            if ($approvedMembersOnly || $method !== 'POST' || (int)($_SERVER['CONTENT_LENGTH'] ?? 0)>2048
                || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')
                || (isset($_SERVER['HTTP_ORIGIN']) && ($_SERVER['HTTP_ORIGIN'] !== ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? ''))))) {
                http_response_code(403);return;
            }
            try { (new HighTrafficRefresh($highTraffic))->hint(is_string($_POST['route'] ?? null) ? $_POST['route'] : ''); }
            catch (Throwable $error) { $highTraffic->report($error);http_response_code(503);return; }
            http_response_code(204);return;
        }
        if (!$localDevelopmentRequest && !$approvedMembersOnly && in_array($method,['GET','HEAD'],true) && empty($_SERVER['HTTP_AUTHORIZATION'])
            && ($canonicalRoute = HighTrafficRoute::alias($requestUri)) !== null && $highTraffic->enabled()) {
            header('Location: ' . $canonicalRoute,true,301);
            header('Cache-Control: no-cache');
            return;
        }
        if (!$localDevelopmentRequest && !$approvedMembersOnly && in_array($method, ['GET', 'HEAD'], true)
            && empty($_SERVER['HTTP_AUTHORIZATION']) && HighTrafficRoute::canonical($requestUri) !== null && $highTraffic->enabled()) {
            try {
                \ForumRewrite\Support\RequestTiming::servedBy('high traffic');
                $html = $highTraffic->generate($requestUri);
                if ($html !== null) {
                    header('Content-Type: text/html; charset=utf-8');
                    header('Cache-Control: public, no-cache, must-revalidate');
                    http_response_code(200);
                    if ($method !== 'HEAD') echo $html;
                    return;
                }
            } catch (HighTrafficNotFound) {
                header('Content-Type: text/html; charset=utf-8');
                header('Cache-Control: no-store');
                http_response_code(404);
                if ($method !== 'HEAD') echo '<!doctype html><title>Not found</title><h1>Not found</h1>';
                return;
            } catch (Throwable $error) { $highTraffic->report($error); }
            $this->sendRetryablePage($this->renderBusyError());
            return;
        }

        $browserRuntimeAsset = $this->browserRuntimeAsset($method, $requestUri);
        if ($browserRuntimeAsset !== null) {
            $this->sendBrowserRuntimeAsset($browserRuntimeAsset['contents'], $browserRuntimeAsset['contentType'], $method);
            return;
        }

        $assetPath = $this->resolveFingerprintedAssetPath($method, $requestUri);
        if ($assetPath !== null) {
            $this->sendAsset($assetPath, $method);
            return;
        }

        $assetReplacement = $this->resolveStaleFingerprintedAssetPath($method, $requestUri);
        if ($assetReplacement !== null) {
            $this->sendAssetRedirect($assetReplacement);
            return;
        }

        // Shared hosts can route a missing physical asset through index.php.
        // Keep the web-server fast path for files it can serve directly, but
        // make public source assets available when that mapping is absent.
        $rawAssetPath = $this->resolveRawPublicAssetPath($method, $requestUri);
        if ($rawAssetPath !== null) {
            $this->sendAsset($rawAssetPath, $method, false);
            return;
        }

        // Tour snapshots live one folder down, which the raw asset path above
        // does not serve. A file read, never a render; not on private instances.
        $tourPath = $approvedMembersOnly ? null : $this->resolveTourSnapshotPath($method, $requestUri);
        if ($tourPath !== null) {
            $this->sendAsset($tourPath, $method, false);
            return;
        }

        // Toys (ActiveToyPacks) are published one folder down too, by content, so they never change.
        $toyPath = $featureFlags->isEnabled(FeatureFlagRegistry::TOYS_ENABLED) ? $this->resolveToyFilePath($method, $requestUri) : null;
        if ($toyPath !== null) {
            header('X-Content-Type-Options: nosniff');
            $this->sendAsset($toyPath, $method);
            return;
        }

        $requestPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        // "Read the saved copy" and "Back to the live site": a cookie naming the running rebuild, or none.
        if ($method === 'POST' && in_array($requestPath, [SavedCopy::START_PATH, SavedCopy::STOP_PATH], true)) {
            $taskId = $requestPath === SavedCopy::START_PATH && !$approvedMembersOnly && $this->activeStaticReleaseRoot() !== null
                ? SavedCopy::openTaskId($this->projectRoot) : null;
            header(SavedCopy::cookieHeader($taskId, !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
            header('Cache-Control: no-store');
            header('Location: ' . SavedCopy::returnPath($_SERVER['HTTP_REFERER'] ?? null, $_SERVER['HTTP_HOST'] ?? null), true, 303);
            return;
        }
        $readingSavedCopy = false;
        if (SavedCopy::chosen($cookies)) {
            $readingSavedCopy = !$localDevelopmentRequest && !$approvedMembersOnly && $method === 'GET' && SavedCopy::honored($cookies, $this->projectRoot);
            if (!$readingSavedCopy && $method === 'GET' && SavedCopy::openTaskId($this->projectRoot) === null) {
                // The rebuild is over: forget the choice.
                header(SavedCopy::cookieHeader(null, !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
            }
        }

        if (!$approvedMembersOnly && $cookies === [] && $this->sendStaticDocsResource($method, $requestUri)) {
            return;
        }

        $offlineSnapshot = $approvedMembersOnly ? null : $this->resolveOfflineSnapshotPath($method, $requestUri, $cookies);
        if ($offlineSnapshot !== null) {
            $this->sendOfflineSnapshot($offlineSnapshot, $method);
            return;
        }

        $offlineUpdate = $approvedMembersOnly ? null : $this->resolveOfflineUpdatePath($method, $requestUri, $cookies);
        if ($offlineUpdate !== null) {
            $this->sendOfflineSnapshot($offlineUpdate, $method);
            return;
        }

        $runtimeProfile = preg_match('#^/profiles/[^/]+/?$#', parse_url($requestUri, PHP_URL_PATH) ?: '/') === 1
            && !$featureFlags->isEnabled(FeatureFlagRegistry::STATIC_PROFILE_PAGES_ENABLED);
        $staticArtifact = ($localDevelopmentRequest || $approvedMembersOnly || $runtimeProfile) ? null : $this->resolveStaticArtifactPath($method, $requestUri, $readingSavedCopy ? [] : $cookies);
        if ($staticArtifact !== null && is_file($staticArtifact)) {
            \ForumRewrite\Support\RequestTiming::servedBy('static page');
            (new VisitorStatisticsObserver($this->projectRoot))->record($method, parse_url($requestUri, PHP_URL_PATH) ?: '/');
            $contents = \ForumRewrite\Support\RequestTiming::measure('static_read', fn () => file_get_contents($staticArtifact));
            if ($contents === false) {
                throw new RuntimeException('Unable to read static HTML artifact: ' . $staticArtifact);
            }

            $imagesEnabled = $featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED);
            $audioEnabled = $featureFlags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED);
            if (str_contains($contents, 'data-image-content-state="1"') === $imagesEnabled
                // Pages rendered before audio was switched on or off carry the old composer; re-render them.
                && str_contains($contents, 'data-audio-content-state="1"') === $audioEnabled
                // Pages rendered before "Choose a name in the composer" was switched carry the old guest line.
                // A page older than the flag has no state and shows the link, which is right while it is on.
                && str_contains($contents, 'data-compose-choose-name-state="0"') !== $featureFlags->isEnabled(FeatureFlagRegistry::COMPOSE_CHOOSE_NAME_ENABLED)
                // Pages rendered before the loading label was switched. A page older than the flag has no state and no label.
                && str_contains($contents, 'data-loading-indicator-state="1"') === $featureFlags->isEnabled(FeatureFlagRegistry::LOADING_INDICATOR_ENABLED)
                // Pages rendered before the header theme menu was switched on or off.
                && !str_contains($contents, \ForumRewrite\SiteProfileRegistry::themeMenu($featureFlags) ? 'data-theme-menu-state="0"' : 'data-role="theme-menu"')
                && \ForumRewrite\Support\FeatureFlags\BackupAvailability::matchesHtml($contents, $featureFlags)
                // The home page's RAP expansions change once a day; one saved on an earlier day is re-rendered.
                && \ForumRewrite\View\SiteWordmark::isCurrent($contents)
                // Pages rendered before the on-site Railspike workflow was removed still load its script; re-render them.
                && !str_contains($contents, '/assets/railspike_workflow.js')) {
                $readingSavedCopy ? $this->sendHtml(SavedCopy::withBanner($contents), 200) : $this->sendHtml($contents, 200, true);
                return;
            }
        }

        \ForumRewrite\Support\RequestTiming::servedBy('application');
        try {
            $application = new Application(
                $this->projectRoot,
                $this->repositoryRoot,
                $this->databasePath,
                $this->publicRoot,
                $this->staticHtmlRoot,
                readerWaitMilliseconds: ReadModelConnection::PAGE_REQUEST_WAIT_MILLISECONDS,
            );
            $application->handle($method, $requestUri);
        } catch (Throwable $throwable) {
            if (\ForumRewrite\Http\ApiErrors::isApi($requestUri)) throw $throwable;
            // The Deploy page script reads only JSON; an HTML page here shows as "Unexpected response (503)".
            $deployScript = \ForumRewrite\Http\DeployController::isScriptRequest($method, $requestUri);
            if (str_starts_with($throwable->getMessage(), 'Timed out waiting for execution lock: ')
                || $throwable instanceof \ForumRewrite\Deploy\PrebuildSwitching
                || ReadModelConnection::isLocked($throwable)) {
                $deployScript
                    ? $this->sendRetryableJson(['status' => 'busy', 'code' => 'busy', 'error' => 'The site is busy.'])
                    : $this->sendRetryablePage($this->renderBusyError());
                return;
            }

            $recovery = $this->requestReadModelSchemaRecovery($throwable);
            if ($recovery !== null) {
                [$state, $details] = $recovery;
                $deployScript
                    ? $this->sendRetryableJson(['status' => 'busy', 'code' => 'read_model_' . $state, 'error' => $state === 'failed' ? 'The site data update did not finish.' : 'Site data is updating.'] + ($details === [] ? [] : ['details' => $details]))
                    : $this->sendRetryablePage($this->renderReadModelRecovery($state, $details));
                return;
            }

            error_log('Page request failed (' . $method . ' ' . (parse_url($requestUri, PHP_URL_PATH) ?: '/') . '): '
                . get_class($throwable) . ': ' . $throwable->getMessage() . ' at ' . $throwable->getFile() . ':' . $throwable->getLine());
            if ($deployScript) {
                $this->sendJson(['status' => 'error', 'code' => 'temporarily_unavailable', 'error' => 'The server hit an error; see the PHP error log.'], 503);
                return;
            }
            $this->sendHtml($this->renderUnexpectedError(), 503);
        }
    }

    /** Serve the active documentation snapshot without consulting newer source files. */
    private function sendStaticDocsResource(string $method, string $requestUri): bool
    {
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $release = $this->activeStaticReleaseRoot();
        if (!in_array($method, ['GET', 'HEAD'], true) || !str_starts_with($path, '/docs/')
            || $release === null || !is_file($release . '/docs/_search.json')) {
            return false;
        }
        if ($path === '/docs/_search.json') {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-cache, must-revalidate');
            if ($method !== 'HEAD') { readfile($release . '/docs/_search.json'); }
            return true;
        }
        if (str_starts_with($path, '/docs/_download/')) {
            $source = PlatformDocsCatalog::normalizePath(substr($path, strlen('/docs/_download/')));
            $file = $source === null ? null : $release . '/docs/_download/' . $source . '.bin';
            if ($file !== null && is_file($file)) {
                http_response_code(200);
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($source)) . '"');
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: no-cache, must-revalidate');
                header('Content-Length: ' . filesize($file));
                if ($method !== 'HEAD') { readfile($file); }
                return true;
            }
        } elseif ($path === '/docs/') {
            return false;
        } else {
            $source = PlatformDocsCatalog::sourceForRoute(substr($path, strlen('/docs/')));
            if ($source !== null && is_file($release . PlatformDocsCatalog::routeForPath($source) . '.html')) {
                return false;
            }
        }
        $missing = $release . '/docs/_missing.html';
        if (!is_file($missing)) { return false; }
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache, must-revalidate');
        if ($method !== 'HEAD') { readfile($missing); }
        return true;
    }

    /** @return array{0: string, 1: array<string, string>}|null the state and, when it failed, why */
    private function requestReadModelSchemaRecovery(Throwable $throwable): ?array
    {
        if ($throwable instanceof \ForumRewrite\ReadModel\ReadModelUnavailable) {
            return [$throwable->state, $throwable->details];
        }
        if (!str_contains($throwable->getMessage(), 'no such column: threads.vote_count')) {
            return null;
        }

        $automatic = new AutomaticReadModelRebuild(
            $this->projectRoot,
            advanceRebuild: fn (\Closure $report): string => (new \ForumRewrite\TaskQueue\ReadModelRebuildSlice($this->repositoryRoot, $this->databasePath))->advance($report),
            afterSliceRebuild: fn (): bool => SavedWaitPage::startRefresh($this->projectRoot, $this->repositoryRoot, $this->databasePath, $this->publicRoot),
        );
        $state = $automatic->request(AutomaticReadModelRebuild::SCHEMA_REASON);

        return [$state, $automatic->failure() ?? []];
    }

    private function resolveFingerprintedAssetPath(string $method, string $requestUri): ?string
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

        if (preg_match('~^/assets/[A-Za-z0-9_./-]+\.[a-f0-9]{12}\.[A-Za-z0-9]+$~D', $path) && !str_contains($path, '..')) {
            $cache = new HighTrafficCache($this->projectRoot,$this->repositoryRoot,$this->databasePath,$this->publicRoot);
            $retained = $cache->root . '/assets' . $path;
            if (is_file($retained)) return $retained;
        }
        return AssetFingerprint::sourcePathForFingerprint($this->publicRoot, $path);
    }

    private function resolveStaleFingerprintedAssetPath(string $method, string $requestUri): ?string
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        return AssetFingerprint::replacementPathForFingerprint($this->publicRoot, $path);
    }

    private function resolveTourSnapshotPath(string $method, string $requestUri): ?string
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        if (preg_match('#^/assets/tour/(?:([a-z0-9][a-z0-9-]{0,63})\.html)?$#D', $path, $matches) !== 1 || !SiteProfileRegistry::tour()) {
            return null;
        }

        $file = $this->publicRoot . '/assets/tour/' . (($matches[1] ?? '') === '' ? 'index' : $matches[1]) . '.html';
        return is_file($file) && !is_link($file) ? $file : null;
    }

    /** A toy's document (plain text: it runs only inside the toy page's sandboxed frame) or icon. */
    private function resolveToyFilePath(string $method, string $requestUri): ?string
    {
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        if (($method !== 'GET' && $method !== 'HEAD')
            || preg_match('#^/assets/toys/[a-z][a-z0-9-]*-[0-9a-f]{12}/(?:toy\.txt|icon\.(?:png|ico))$#D', $path) !== 1) {
            return null;
        }
        // Written beside the application's own assets, like a site pack's files.
        $file = $this->projectRoot . '/public' . $path;

        return is_file($file) && !is_link($file) ? $file : null;
    }

    private function resolveRawPublicAssetPath(string $method, string $requestUri): ?string
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9._-]*)$#', $path, $matches) !== 1) {
            return null;
        }

        if ($matches[1] === 'tour.html' && !SiteProfileRegistry::tour()) {
            // The tour's entry redirect; a site without a tour has none.
            return null;
        }

        $assetRoot = realpath($this->publicRoot . '/assets');
        $assetPath = realpath($this->publicRoot . '/assets/' . $matches[1]);
        if ($assetRoot === false || $assetPath === false || dirname($assetPath) !== $assetRoot || !is_file($assetPath)) {
            return null;
        }

        return $assetPath;
    }

    /** @return array{contents:string, contentType:string}|null */
    private function browserRuntimeAsset(string $method, string $requestUri): ?array
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $profile = SiteProfileRegistry::active();
        if ($path === '/manifest.webmanifest') {
            return [
                'contents' => BrowserRuntimeAssetRenderer::manifest($profile),
                'contentType' => 'application/manifest+json; charset=utf-8',
            ];
        }
        if ($path !== '/service_worker.js') {
            return null;
        }

        $source = file_get_contents($this->projectRoot . '/public/service_worker.js');
        if ($source === false) {
            throw new RuntimeException('Unable to read offline worker source.');
        }

        return [
            'contents' => BrowserRuntimeAssetRenderer::serviceWorker($source, $profile),
            'contentType' => 'application/javascript; charset=utf-8',
        ];
    }

    private function configurationError(): ?string
    {
        if (!is_dir($this->repositoryRoot)) {
            return 'Repository root does not exist: ' . $this->repositoryRoot;
        }

        if (!is_dir($this->repositoryRoot . '/records')) {
            return 'Repository root is missing records/: ' . $this->repositoryRoot;
        }

        $databaseDirectory = dirname($this->databasePath);
        if ($databaseDirectory !== '' && !is_dir($databaseDirectory) && !@mkdir($databaseDirectory, 0777, true) && !is_dir($databaseDirectory)) {
            return 'Database directory is not writable: ' . $databaseDirectory;
        }

        if (!is_dir($this->staticHtmlRoot) && !@mkdir($this->staticHtmlRoot, 0777, true) && !is_dir($this->staticHtmlRoot)) {
            return 'Static HTML directory is not writable: ' . $this->staticHtmlRoot;
        }

        return null;
    }

    /**
     * @param array<string, string> $cookies
     */
    private function resolveStaticArtifactPath(string $method, string $requestUri, array $cookies): ?string
    {
        if ($method !== 'GET' || $cookies !== []) {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $query = (string) (parse_url($requestUri, PHP_URL_QUERY) ?? '');
        if ($query !== '' && !($path === '/docs' || str_starts_with($path, '/docs/'))) {
            return null;
        }

        // Access reviews and the restricted queue always use live authorization/data.
        if ($path === '/tools/user-access' || str_starts_with($path, '/tools/user-access/')) {
            return null;
        }

        if ($path === '/' || $path === '') {
            return $this->firstExistingPath([
                $this->publicRoot . '/index.html',
                $this->staticHtmlRoot . '/index.html',
            ]);
        }

        if ($path === '/threads/' || $path === '/threads') {
            return $this->firstExistingPath([
                $this->publicRoot . '/threads.html',
                $this->publicRoot . '/threads/index.html',
                $this->staticHtmlRoot . '/threads/index.html',
            ]);
        }

        if ($path === '/about/' || $path === '/about') {
            return $this->firstExistingPath([
                $this->publicRoot . '/about.html',
                $this->publicRoot . '/about/index.html',
                $this->staticHtmlRoot . '/about/index.html',
            ]);
        }

        if ($path === '/docs/' || $path === '/docs') {
            parse_str($query, $docsQuery);
            if (array_intersect_key($docsQuery, array_flip(['q', 'folder', 'category', 'group', 'page'])) !== []) {
                $browsePath = PlatformDocsCatalog::browsePath($docsQuery);
                return ($browsePath === null ? null : $this->firstExistingPath([$this->staticHtmlRoot . $browsePath]))
                    ?? $this->firstExistingPath([$this->staticHtmlRoot . '/docs/_search.html']);
            }
            return $this->firstExistingPath([
                $this->publicRoot . '/docs.html',
                $this->publicRoot . '/docs/index.html',
                $this->staticHtmlRoot . '/docs/index.html',
            ]);
        }

        if (str_starts_with($path, '/docs/')) {
            $sourcePath = PlatformDocsCatalog::sourceForRoute(substr($path, strlen('/docs/')));
            if ($sourcePath === null) {
                return null;
            }

            return $this->firstExistingPath([
                $this->publicRoot . PlatformDocsCatalog::routeForPath($sourcePath) . '.html',
                $this->staticHtmlRoot . PlatformDocsCatalog::routeForPath($sourcePath) . '.html',
            ]);
        }

        if ($path === '/instance/' || $path === '/instance' || $path === '/backup/' || $path === '/backup' || $path === '/tools/backup/' || $path === '/tools/backup') {
            return $this->firstExistingPath([
                $this->publicRoot . '/instance.html',
                $this->staticHtmlRoot . '/instance/index.html',
            ]);
        }

        if ($path === '/tools/' || $path === '/tools') {
            return $this->firstExistingPath([
                $this->publicRoot . '/tools.html',
                $this->publicRoot . '/tools/index.html',
                $this->staticHtmlRoot . '/tools/index.html',
            ]);
        }

        if ($path === '/tools/bookmarklets/' || $path === '/tools/bookmarklets') {
            return $this->firstExistingPath([
                $this->publicRoot . '/tools/bookmarklets.html',
                $this->staticHtmlRoot . '/tools/bookmarklets/index.html',
            ]);
        }

        if ($path === '/recent/' || $path === '/recent') {
            return $this->firstExistingPath([
                $this->publicRoot . '/recent.html',
                $this->staticHtmlRoot . '/recent/index.html',
            ]);
        }

        if ($path === '/activity/' || $path === '/activity') {
            return $this->firstExistingPath([
                $this->publicRoot . '/activity.html',
                $this->staticHtmlRoot . '/activity/index.html',
            ]);
        }

        if ($path === '/users/pending/' || $path === '/users/pending') {
            return null;
        }

        if ($path === '/users/' || $path === '/users') {
            return $this->firstExistingPath([
                $this->publicRoot . '/users.html',
                $this->staticHtmlRoot . '/users/index.html',
            ]);
        }

        if ($path === '/tags/' || $path === '/tags') {
            return $this->firstExistingPath([
                $this->publicRoot . '/tags.html',
                $this->publicRoot . '/tags/index.html',
                $this->staticHtmlRoot . '/tags/index.html',
            ]);
        }

        if (preg_match('#^/(threads|posts|profiles)/([^/]+)/?$#', $path, $matches) === 1) {
            return $this->firstExistingPath([
                $this->publicRoot . '/' . $matches[1] . '/' . $matches[2] . '.html',
                $this->staticHtmlRoot . '/' . $matches[1] . '/' . $matches[2] . '/index.html',
            ]);
        }

        if (preg_match('#^/tags/([a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*)/?$#', $path, $matches) === 1) {
            $tag = strtolower($matches[1]);
            return $this->firstExistingPath([
                $this->publicRoot . '/tags/' . $tag . '.html',
                $this->staticHtmlRoot . '/tags/' . $tag . '/index.html',
            ]);
        }

        return null;
    }

    /**
     * @param array<string, string> $cookies
     */
    private function resolveOfflineSnapshotPath(string $method, string $requestUri, array $cookies): ?string
    {
        if (($method !== 'GET' && $method !== 'HEAD') || $cookies !== []) {
            return null;
        }

        if ((parse_url($requestUri, PHP_URL_PATH) ?: '/') !== '/offline/snapshot.sqlite3'
            || !$this->isOfflineSnapshotQuery((string) (parse_url($requestUri, PHP_URL_QUERY) ?? ''))) {
            return null;
        }

        $locator = new OfflineSnapshotLocator();
        $snapshotPath = $locator->servedSnapshotPath($this->staticHtmlRoot);
        if ($snapshotPath !== null) {
            return $snapshotPath;
        }

        return (new ExecutionLock($this->staticHtmlRoot . '/offline/snapshot-bootstrap.lock'))->withExclusiveLock(
            function () use ($locator): ?string {
                $currentSnapshot = $locator->servedSnapshotPath($this->staticHtmlRoot);
                if ($currentSnapshot !== null) {
                    return $currentSnapshot;
                }

                (new \ForumRewrite\Offline\OfflineSnapshotPublisher($this->staticHtmlRoot,new \ForumRewrite\Offline\PublicOfflineSnapshotBuilder($this->projectRoot)))->publish($this->databasePath);

                return $locator->servedSnapshotPath($this->staticHtmlRoot);
            },
        );
    }

    private function isOfflineSnapshotQuery(string $query): bool
    {
        $runtime = BrowserRuntimeProfile::fromProfile(SiteProfileRegistry::active());

        return $query === ''
            || preg_match('/^__offline_bootstrap=' . preg_quote($runtime['offlineCachePrefix'], '/') . 'v[0-9]+$/', $query) === 1;
    }

    /** @param array<string, string> $cookies */
    private function resolveOfflineUpdatePath(string $method, string $requestUri, array $cookies): ?string
    {
        if (($method !== 'GET' && $method !== 'HEAD') || $cookies !== []
            || (parse_url($requestUri, PHP_URL_PATH) ?: '/') !== '/offline/update.sqlite3'
            || !$this->isOfflineSnapshotQuery((string) (parse_url($requestUri, PHP_URL_QUERY) ?? ''))) {
            return null;
        }

        $path=(new OfflineSnapshotLocator())->servedUpdatePath($this->staticHtmlRoot);
        return $path;
    }

    /**
     * @param list<string> $paths
     */
    private function firstExistingPath(array $paths): ?string
    {
        $activeReleaseRoot = $this->activeStaticReleaseRoot();
        if ($activeReleaseRoot === null) {
            return null;
        }

        foreach ($paths as $path) {
            foreach ([$this->publicRoot, $this->staticHtmlRoot] as $knownRoot) {
                if (!str_starts_with($path, $knownRoot . '/')) {
                    continue;
                }

                $candidate = $activeReleaseRoot . substr($path, strlen($knownRoot));
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function activeStaticReleaseRoot(): ?string
    {
        if ($this->activeStaticReleaseRootResolved) {
            return $this->activeStaticReleaseRootMemo;
        }

        $currentPath = $this->staticHtmlRoot . '/current';
        clearstatcache(true, $currentPath);
        $releaseRoot = realpath($currentPath);

        $this->activeStaticReleaseRootMemo = $releaseRoot !== false && is_dir($releaseRoot) ? $releaseRoot : null;
        $this->activeStaticReleaseRootResolved = true;

        return $this->activeStaticReleaseRootMemo;
    }

    private function renderConfigurationError(string $details): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">'
            . '<title>Configuration Error</title><link rel="stylesheet" href="/assets/site.css"></head><body>'
            . '<div class="shell"><header class="site-header"><p class="eyebrow">'
            . htmlspecialchars(SiteConfig::displayName(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p></header>'
            . '<main class="main"><section class="stack"><h1>Configuration Error</h1>'
            . '<article class="card"><p>The PHP host configuration is incomplete or invalid.</p><p>'
            . htmlspecialchars($details, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p></article></section></main></div></body></html>';
    }

    /** @param array<string, string> $details why a rebuild failed, shown under a closed Details */
    private function renderReadModelRecovery(string $state, array $details = [], ?WaitProgress $progress = null, bool $preview = false): string
    {
        $content = WaitPageContent::forState($state, $details,
            $progress ?? (in_array($state, ['updating', 'rebuilding'], true) ? $this->currentWaitProgress() : null));

        return $this->renderWaitPage($content->withSavedCopy(in_array($content->state, ['updating', 'failed'], true) ? $this->savedCopyMode($preview) : null));
    }

    /** 'offer', 'reading' or null: whether the wait page offers the saved copy. Previews always show the offer when there is a copy. */
    private function savedCopyMode(bool $preview): ?string
    {
        try {
            $this->approvedMembersOnly ??= FeatureFlagEvaluator::forApplication($this->repositoryRoot, $this->projectRoot)
                ->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);
            if ($this->approvedMembersOnly || $this->activeStaticReleaseRoot() === null) {
                return null;
            }
            if ($preview) {
                return 'offer';
            }
            if (SavedCopy::openTaskId($this->projectRoot) === null) {
                return null;
            }
            return SavedCopy::honored($this->requestCookies, $this->projectRoot) ? 'reading' : 'offer';
        } catch (Throwable) {
            return null;
        }
    }

    /** The running rebuild's progress from the task queue, or null; never creates the queue file. */
    private function currentWaitProgress(): ?WaitProgress
    {
        try {
            $path = \ForumRewrite\TaskQueue\TaskQueueDatabaseConfig::path($this->projectRoot);
            if (!is_file($path)) {
                return null;
            }
            return WaitProgress::forCurrentRebuild(new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new \PDO('sqlite:' . $path)));
        } catch (Throwable) {
            return null;
        }
    }

    private function renderUnexpectedError(): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">'
            . '<title>Temporarily Unavailable</title><link rel="stylesheet" href="/assets/site.css"></head><body>'
            . '<div class="shell"><header class="site-header"><p class="eyebrow">'
            . htmlspecialchars(SiteConfig::displayName(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p></header>'
            . '<main class="main"><section class="stack"><h1>Temporarily Unavailable</h1>'
            . '<article class="card"><p>The site is temporarily unavailable. Please try again later.</p>'
            . '</article></section></main></div></body></html>';
    }

    private function renderBusyError(): string
    {
        return $this->renderWaitPage(WaitPageContent::forState('busy'));
    }

    /** Shared 503 page that reloads itself: busy read model and site data updates. */
    private function renderWaitPage(WaitPageContent $content): string
    {
        // The site's own layout and theme, saved at the end of the last rebuild; else the plain page below.
        try {
            $saved = (new SavedWaitPage($this->projectRoot, $this->repositoryRoot))->load();
            if ($saved !== null) {
                return SavedWaitPage::fill($saved, $content, self::retryRefreshTag(), $this->requestPath);
            }
        } catch (Throwable) {
        }
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">'
            . self::retryRefreshTag()
            . '<title>' . $e($content->title) . '</title><link rel="stylesheet" href="/assets/site.css"></head><body class="wait-page">'
            . '<div class="shell"><header class="site-header"><p class="eyebrow">' . $e(SiteConfig::displayName()) . '</p></header>'
            . '<main class="main"><section class="stack" role="status"><h1>' . $e($content->heading) . '</h1>'
            . '<p>' . $e($content->message) . '</p>'
            . $content->progressHtml() . $content->detailsHtml() . $content->linksHtml()
            . '</section></main></div></body></html>';
    }

    /** Marks a wait page answer, so the service worker can tell it from other errors. */
    public const WAIT_HEADER = 'X-V3-Wait';

    /** Seconds the deploy script waits before polling again. */
    private const RETRY_SECONDS = 10;

    /** Wait pages back off from the first delay, doubling up to the cap, so open tabs do not hammer a busy server. */
    private const PAGE_RETRY_FIRST_SECONDS = 10;
    private const PAGE_RETRY_MAX_SECONDS = 120;
    /** Fixed reload for visitors without JavaScript; also the page's Retry-After. */
    private const PAGE_RETRY_NOSCRIPT_SECONDS = 30;

    /** @var array<string, string> */
    private const WAIT_PREVIEWS = [
        '/preview/site-update' => 'updating',
        '/preview/maintenance' => 'unknown',
        '/preview/rebuild-failed' => 'failed',
        '/preview/busy' => 'busy',
    ];

    /**
     * Reload with exponential backoff and ±20% jitter (10, 20, 40, 80, then 120 s), counted per tab and reset after
     * ten quiet minutes. A hidden tab waits until it is shown again. location.replace re-requests with GET.
     */
    private static function retryRefreshTag(): string
    {
        return '<noscript><meta http-equiv="refresh" content="' . self::PAGE_RETRY_NOSCRIPT_SECONDS . '"></noscript>'
            . '<script>(function(){var k="v3-wait-retry",now=Date.now(),n=0,v;'
            . 'try{v=(sessionStorage.getItem(k)||"").split(":");if(v.length===2&&now-Number(v[1])<600000)n=Number(v[0])+1||0;sessionStorage.setItem(k,n+":"+now);}catch(e){}'
            . 'var s=Math.min(' . self::PAGE_RETRY_FIRST_SECONDS . '*Math.pow(2,n),' . self::PAGE_RETRY_MAX_SECONDS . ')*(0.8+Math.random()*0.4);'
            . 'function go(){location.replace(location.href);}'
            . 'setTimeout(function(){if(!document.hidden){go();return;}'
            . 'document.addEventListener("visibilitychange",function(){if(!document.hidden)go();});},s*1000);})();</script>';
    }

    /** Busy and update pages: 503 with Retry-After, so the page and well-behaved clients retry. */
    private function sendRetryablePage(string $html): void
    {
        header('Retry-After: ' . self::PAGE_RETRY_NOSCRIPT_SECONDS);
        // The installed app's service worker shows its kept copy instead of this page.
        header(self::WAIT_HEADER . ': 1');
        $this->sendHtml($html, 503);
    }

    /** @param array<string, mixed> $payload */
    private function sendRetryableJson(array $payload): void
    {
        header('Retry-After: ' . self::RETRY_SECONDS);
        $this->sendJson($payload + ['retry_after' => self::RETRY_SECONDS], 503);
    }

    /** @param array<string, mixed> $payload */
    private function sendJson(array $payload, int $statusCode): void
    {
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
        echo json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function sendHtml(string $html, int $statusCode, bool $publicArtifact = false): void
    {
        if ($publicArtifact) {
            $etag = HtmlResponseCache::etag($html);
            header('Cache-Control: public, no-cache, must-revalidate, max-age=0');
            header('Vary: Cookie');
            header('ETag: ' . $etag);
            if ($statusCode === 200 && HtmlResponseCache::requestMatches($etag)) {
                http_response_code(304);
                return;
            }
        } else {
            header('Cache-Control: no-store');
        }

        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    }

    private function sendAsset(string $path, string $method, bool $immutable = true): void
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            http_response_code(404);
            return;
        }

        http_response_code(200);
        header('Content-Type: ' . $this->contentTypeForAsset($path));
        header($immutable
            ? 'Cache-Control: public, max-age=31536000, immutable'
            : 'Cache-Control: public, max-age=300, must-revalidate');
        header('Content-Length: ' . strlen($contents));

        if ($method !== 'HEAD') {
            echo $contents;
        }
    }

    private function sendBrowserRuntimeAsset(string $contents, string $contentType, string $method): void
    {
        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('Cache-Control: no-store');
        header('Content-Length: ' . strlen($contents));

        if ($method !== 'HEAD') {
            echo $contents;
        }
    }

    private function sendOfflineSnapshot(string $path, string $method): void
    {
        $size = filesize($path);
        if ($size === false) {
            http_response_code(404);
            return;
        }

        http_response_code(200);
        header('Content-Type: application/x-sqlite3');
        header('Cache-Control: public, no-cache, must-revalidate, max-age=0');
        header('Content-Length: ' . (string) $size);

        if ($method !== 'HEAD') {
            readfile($path);
        }
    }

    private function sendAssetRedirect(string $path): void
    {
        http_response_code(302);
        header('Location: ' . $path);
        header('Cache-Control: no-store');
        header('Content-Length: 0');
    }

    private function contentTypeForAsset(string $path): string
    {
        return match (strtolower((string) pathinfo($path, PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=utf-8',
            'html' => 'text/html; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'json', 'map' => 'application/json; charset=utf-8',
            'ico' => 'image/x-icon',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            'txt' => 'text/plain; charset=utf-8',
            'webp' => 'image/webp',
            'woff2' => 'font/woff2',
            default => 'application/octet-stream',
        };
    }
}
