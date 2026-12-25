<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\Support\ByteSize;

/** The Toys page and each toy's own page. Shown only while the Toys flag is on; the router checks it. */
final class ToysPageController
{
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

        return $this->routeServices->renderPageTemplate('toy.php', ['name' => $toy['name'], 'document' => $published['document']], $toy['name'], 'toys', ['/assets/toys.js']);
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
                'about' => implode(' · ', [
                    ByteSize::format($published['bytes']),
                    ...array_map(static fn (array $license): string => $license['covers'] . ': ' . $license['licence'], $toy['pack']->licenses()),
                ]),
            ];
        }

        return $this->routeServices->renderPageTemplate('toys.php', ['toys' => $toys], 'Toys', 'toys', ['/assets/toys.js']);
    }
}
