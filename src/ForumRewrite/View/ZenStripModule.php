<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use PDO;

/**
 * The Zen memes with their images, ready for partials/zen_strip.php (the home page) or the
 * featured card alone (the saved wait page). Null when the site has no Zen tags, the strip is off
 * or nothing qualifies.
 */
final class ZenStripModule
{
    /** @return array{threads:list<array<string,mixed>>, allHref:string}|null */
    public static function load(PDO $pdo, string $repositoryRoot, FeatureFlagEvaluator $flags, int $limit = \ForumRewrite\ReadModel\ZenStrip::LIMIT): ?array
    {
        $tags = \ForumRewrite\SiteProfileRegistry::zenStripTags();
        if ($tags === [] || !$flags->isEnabled(FeatureFlagRegistry::ZEN_STRIP_ENABLED)) {
            return null;
        }
        $threads = \ForumRewrite\ReadModel\ZenStrip::load($pdo, $tags, $limit);
        if ($threads === []) {
            return null;
        }
        $imagesEnabled = $flags->isEnabled(FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED);

        $threads = \ForumRewrite\Images\ListThumbnails::attach($pdo, $repositoryRoot, $imagesEnabled, $threads, 'root_post_id', true);
        // The featured meme's box shows a tiny blurred stand-in from the first paint, until the image arrives.
        if (isset($threads[0]['thumbnail']['reference'])) {
            try {
                $store = new \ForumRewrite\Images\ThumbnailStore(new \ForumRewrite\Images\ImageStore($repositoryRoot));
                $threads[0]['thumbnail']['placeholder'] = $store->inline($threads[0]['thumbnail']['reference']);
            } catch (\RuntimeException) {
                // No stand-in; the box keeps its plain background.
            }
        }

        $allHref = $flags->isEnabled(FeatureFlagRegistry::IMAGE_GALLERY_ENABLED)
            ? '/gallery/?view=zen'
            : '/tags/' . implode('+', $tags);
        return ['threads' => $threads, 'allHref' => $allHref];
    }
}
