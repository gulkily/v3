<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\ByteSize;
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
            ['name' => $toy['name'], 'document' => $published['document'], 'siteIcon' => $this->siteIcon(), 'thread' => $thread, 'writingFiles' => array_map($this->routeServices->assetPath(...), self::SIGNING_FILES)],
            $toy['name'],
            'toys',
            $thread === null ? ['/assets/toys.js'] : [...self::WRITING_SCRIPTS, '/assets/toys.js'],
        );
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
                'startThread' => ToyThread::startAddress($slug, $toy['name']),
                'canUpdate' => ActiveToyPacks::isInstalled($toy['pack']),
                'newest' => !ToyInstaller::updateWaiting($toy['pack']),
                'size' => ByteSize::format($published['bytes']),
                'licenses' => implode(' · ', array_map(static fn (array $license): string => $license['covers'] . ': ' . $license['licence'], $toy['pack']->licenses())),
            ];
        }

        return $this->routeServices->renderPageTemplate('toys.php', ['toys' => $toys, 'checkedAt' => ToyInstaller::checkedAt(ActiveToyPacks::installFolder())], 'Toys', 'toys', ['/assets/toys.js']);
    }
}
