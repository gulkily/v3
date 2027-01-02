<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Offline\OfflineSnapshotLocator;

final class OfflineReaderController
{
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $staticHtmlRoot = '',
    ) {
    }

    public function reader(): string
    {
        return $this->routeServices->renderPageTemplate(
            'offline_reader.php',
            [
                'runtimeUrl' => $this->routeServices->assetPath('/assets/sql-wasm.wasm'),
                'readerRevision' => $this->routeServices->assetPath('/assets/offline_reader.js'),
                'snapshotRevision' => (new OfflineSnapshotLocator())->manifestRevision($this->staticHtmlRoot),
                // The offline board follows the site's board settings, like the online one.
                'boardControls' => \ForumRewrite\SiteProfileRegistry::boardControls(),
                'composerPosition' => \ForumRewrite\SiteProfileRegistry::composerPosition(),
                'boardFullText' => \ForumRewrite\SiteProfileRegistry::boardFullText(),
                // Recent from the saved archive (offline_public_navigation); the worker reads this flag from the kept shell.
                'offlineRecent' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::OFFLINE_RECENT_ENABLED),
                // Saved image copies (offline_images); the worker reads this flag from the kept shell.
                'offlineImages' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::OFFLINE_IMAGES_ENABLED),
                'pendingChipApproval' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED),
            ],
            'Offline Reader',
            'board',
            [
                '/assets/sql-wasm.js',
                '/assets/openpgp_loader.js',
                '/assets/browser_signing.js',
                '/assets/outbox_store.js',
                '/assets/outbox_storage.js',
                '/assets/outbox_intent.js',
                '/assets/outbox_sender.js',
                '/assets/inline_reply_form.js',
                '/assets/outbox_compose.js',
                '/assets/render/helpers.js',
                '/assets/render/definitions.js',
                '/assets/offline_reader.js',
            ],
        );
    }

    /** The not-on-device page the installed app shows offline for an address it holds no copy of. */
    public function missing(): string
    {
        return $this->routeServices->renderPageTemplate(
            'offline_missing.php',
            [],
            'Not on this device',
            '',
            ['/assets/offline_missing.js'],
        );
    }

    public function health(): string
    {
        return $this->routeServices->renderPageTemplate(
            'offline_health.php',
            [
                'runtimeUrl' => $this->routeServices->assetPath('/assets/sql-wasm.wasm'),
                // Launch log (owa_never_blank): shown only to a browser holding an operator key, as in
                // User Access. Fingerprints are public; the cached page keeps the list for offline use.
                'operatorFingerprints' => \ForumRewrite\Security\ApprovalPolicy::activeOperatorFingerprints($this->routeServices->repositoryRoot()),
            ],
            'Offline Reading Status',
            'tools',
            ['/assets/sql-wasm.js', '/assets/offline_health.js'],
        );
    }
}
