<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\ByteSize;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\ToyData;
use ForumRewrite\Support\ToyThread;
use ForumRewrite\ToyInstaller;
use ForumRewrite\View\FaviconRegistry;

/** The Toys page and each toy's own page. Shown only while the Toys flag is on; the router checks it. */
final class ToysPageController
{
    /** For writing in a toy's thread. Signing itself loads when someone opens the panel. */
    private const WRITING_SCRIPTS = [
        '/assets/lazy_compose_signing.js',
        '/assets/outbox_store.js',
        '/assets/outbox_storage.js',
        '/assets/outbox_compose.js',
        '/assets/outbox_sender.js',
    ];
    private const SIGNING_FILES = ['/assets/openpgp_loader.js', '/assets/openpgp.min.js', '/assets/reply_continuation.js', '/assets/browser_signing.js'];

    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $publicRoot,
    ) {
    }

    /** The page at a /toys address, or null when there is none. */
    public function page(string $path): ?string
    {
        if ($path === '/toys' || $path === '/toys/') {
            return ActiveToyPacks::packs() === [] ? null : $this->index();
        }

        $slug = preg_match('#^/toys/([^/]+)/?$#D', $path, $match) === 1 ? $match[1] : '';
        $toy = ActiveToyPacks::toys()[$slug] ?? null;
        if ($toy === null) {
            return null;
        }
        $published = ActiveToyPacks::publish($slug, $this->publicRoot);

        $thread = $this->thread($slug);

        return $this->routeServices->renderPageTemplate(
            'toy.php',
            ['name' => $toy['name'], 'document' => $published['document'], 'toyData' => $this->readsThread($slug) ? self::dataAddress($slug) : null, 'siteIcon' => $this->siteIcon(), 'thread' => $thread, 'writingFiles' => array_map($this->routeServices->assetPath(...), self::SIGNING_FILES)],
            $toy['name'],
            'toys',
            $thread === null ? ['/assets/toys.js'] : [...self::WRITING_SCRIPTS, '/assets/toys.js'],
        );
    }

    /** Where a toy's list is answered, or null for a toy that is given none (toy_data). */
    public static function dataAddress(string $slug): string
    {
        return '/toys/' . $slug . '/data.txt';
    }

    /** Whether this toy is given a list at all: the flag is on and its pack has a `Data:` line. */
    public function readsThread(string $slug): bool
    {
        $toy = ActiveToyPacks::toys()[$slug] ?? null;

        return $toy !== null && $toy['pack']->data($slug) === 'thread' && $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::TOY_DATA_ENABLED);
    }

    /**
     * The list at /toys/<name>/data.txt ({@see ToyData}), or null when there is no such address.
     * The same for every visitor. On a members-only site it is empty: a toy is a page anyone can
     * be handed, so it is given only what anyone may read.
     *
     * @param callable(string): list<array<string, mixed>> $fetchThreadPosts
     */
    public function data(string $path, callable $fetchThreadPosts): ?string
    {
        $slug = preg_match('#^/toys/([a-z][a-z0-9-]*)/data\.txt$#D', $path, $match) === 1 ? $match[1] : '';
        if ($slug === '' || !$this->readsThread($slug)) {
            return null;
        }
        if ($this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY)) {
            return ToyData::render([]);
        }
        $id = ToyThread::resolveData($this->routeServices->repositoryRoot(), $this->routeServices->databasePath(), $slug);
        $thread = $id === null ? null : ThreadRepository::byId($this->routeServices->pdo(), $id);
        if ($thread === null || ($thread['retracted_at'] ?? null) !== null) {
            return ToyData::render([]);
        }

        return ToyData::render(ToyData::items($id, $fetchThreadPosts($id)));
    }

    /** The site's home-screen icon, or its favicon, as a data: address. */
    private function siteIcon(): string
    {
        $profile = SiteProfileRegistry::active();
        $path = FaviconRegistry::touchIcon($profile) ?? FaviconRegistry::resolve($profile);
        $type = str_ends_with($path, '.png') ? 'image/png' : 'image/x-icon';

        return 'data:' . $type . ';base64,' . base64_encode((string) @file_get_contents($this->publicRoot . $path));
    }

    /** @return array{id: string, replies: int}|null the toy's thread, when an operator has chosen one */
    private function thread(string $slug): ?array
    {
        $id = ToyThread::resolve($this->routeServices->repositoryRoot(), $this->routeServices->databasePath(), $slug);
        $thread = $id === null ? null : ThreadRepository::byId($this->routeServices->pdo(), $id);

        return $thread === null || ($thread['retracted_at'] ?? null) !== null ? null : ['id' => $id, 'replies' => (int) $thread['reply_count']];
    }

    private function index(): string
    {
        $toys = [];
        foreach (ActiveToyPacks::toys() as $slug => $toy) {
            $published = ActiveToyPacks::publish($slug, $this->publicRoot);
            $toys[] = [
                'slug' => $slug,
                'name' => $toy['name'],
                'description' => $toy['description'],
                'document' => $published['document'],
                'icon' => $published['icon'],
                'thread' => $this->thread($slug),
                'dataAddress' => $this->readsThread($slug) ? self::dataAddress($slug) : null,
                'startThread' => ToyThread::startAddress($slug, $toy['name']),
                // For a toy that reads a thread and has none yet: where an operator starts it.
                'startDataThread' => $this->readsThread($slug) && ToyThread::resolveData($this->routeServices->repositoryRoot(), $this->routeServices->databasePath(), $slug) === null
                    ? ToyThread::startDataAddress($slug, $toy['name']) : null,
                'canUpdate' => ActiveToyPacks::isInstalled($toy['pack']),
                'newest' => !ToyInstaller::updateWaiting($toy['pack']),
                'size' => ByteSize::format($published['bytes']),
            ];
        }

        return $this->routeServices->renderPageTemplate('toys.php', ['toys' => $toys, 'checkedAt' => ToyInstaller::checkedAt(ActiveToyPacks::installFolder())], 'Toys', 'toys', ['/assets/toys.js']);
    }
}
