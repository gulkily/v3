<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\Support\DeploymentSettings;

/**
 * The site pack named by FORUM_SITE_PACK, read once per process. A pack that
 * fails to load is never used: the site shows `plain`, and error() says why,
 * for `./v3 status` and Tools. See docs/reference/site_pack.md.
 */
final class ActiveSitePack
{
    /** The @font-face stylesheet written into public/assets for a pack with Font lines. */
    public const FONT_STYLESHEET = 'pack-fonts.css';

    private static bool $loaded = false;
    private static ?SitePack $pack = null;
    private static ?string $path = null;
    private static ?string $error = null;
    private static ?string $assetError = null;
    private static bool $searchIndexing = true;
    /** @var list<string> */
    private static array $problems = [];

    /** The usable pack, or null when none is configured or it failed to load. */
    public static function pack(): ?SitePack
    {
        self::load();

        return self::$pack;
    }

    /** The configured pack folder (resolved), or null when FORUM_SITE_PACK is unset. */
    public static function path(): ?string
    {
        self::load();

        return self::$path;
    }

    /** Why the configured pack isn't in use, or null when it is (or none is configured). */
    public static function error(): ?string
    {
        self::load();

        return self::$error;
    }

    /** @return list<string> The configured pack's problems, each naming its file and line (empty when it loads). */
    public static function problems(): array
    {
        self::load();

        return self::$problems;
    }

    /**
     * Whether search engines may index this site: false when the configured pack says
     * `Search-Indexing: off`, even if the pack has other problems and the site shows plain.
     */
    public static function searchIndexingAllowed(): bool
    {
        self::load();

        return self::$searchIndexing;
    }

    /** Where pages link the pack's @font-face stylesheet, or null when the active pack has no fonts. */
    public static function fontStylesheet(): ?string
    {
        self::load();

        return self::$pack !== null && self::$pack->fonts() !== [] ? '/assets/' . self::FONT_STYLESHEET : null;
    }

    /** @return list<string> The pack's published font files, for preload links (empty without fonts). */
    public static function fontFiles(): array
    {
        self::load();

        return self::$pack === null ? [] : array_map(
            static fn (array $font): string => '/assets/' . SitePack::publishedName('fonts/' . $font['file']),
            self::$pack->fonts(),
        );
    }

    /** Why the pack's stylesheets or icon couldn't be copied into public/assets, or null. */
    public static function assetError(): ?string
    {
        self::load();

        return self::$assetError;
    }

    /**
     * Copies the pack's listed stylesheets, icon and fonts into $publicRoot/assets as pack-<file>,
     * where the site serves and fingerprints them, then writes the fonts' @font-face stylesheet.
     * Rewrites only a file whose content changed.
     * Returns null on success, else what failed. Called on every load, so a pulled pack shows on the next request.
     */
    public static function publishAssets(SitePack $pack, string $publicRoot): ?string
    {
        foreach ($pack->assets() as $asset) {
            $source = $pack->path() . '/' . $asset;
            $target = $publicRoot . '/assets/' . SitePack::publishedName($asset);
            if (is_file($target) && !is_link($target) && hash_file('sha256', $source) === hash_file('sha256', $target)) {
                continue;
            }
            $temporary = @tempnam($publicRoot . '/assets', '.pack-');
            if ($temporary === false || !@copy($source, $temporary) || !@chmod($temporary, 0644) || !@rename($temporary, $target)) {
                if (is_string($temporary) && is_file($temporary)) @unlink($temporary);
                return 'Could not copy ' . $source . ' to ' . $target . '; check that public/assets is writable.';
            }
        }
        if ($pack->fonts() === []) {
            return null;
        }
        $target = $publicRoot . '/assets/' . self::FONT_STYLESHEET;
        $css = self::fontFaceStylesheet($pack, $publicRoot);
        if (is_file($target) && !is_link($target) && @file_get_contents($target) === $css) {
            return null;
        }
        $temporary = @tempnam($publicRoot . '/assets', '.pack-');
        if ($temporary === false || @file_put_contents($temporary, $css) === false || !@chmod($temporary, 0644) || !@rename($temporary, $target)) {
            if (is_string($temporary) && is_file($temporary)) @unlink($temporary);
            return 'Could not write ' . $target . '; check that public/assets is writable.';
        }

        return null;
    }

    /**
     * One @font-face rule per Font line. `font-display: optional` keeps text in one typeface
     * from first paint: a font that isn't ready in time is used from the next page on.
     * SitePack limits family names to letters, digits, spaces and hyphens, so they need no escaping.
     */
    public static function fontFaceStylesheet(SitePack $pack, string $publicRoot): string
    {
        $rules = ["/* Written by v3 from the site pack's Font lines (pack.txt); do not edit. */"];
        foreach ($pack->fonts() as $font) {
            $url = \ForumRewrite\Host\AssetFingerprint::fingerprintedPath(
                $publicRoot,
                '/assets/' . SitePack::publishedName('fonts/' . $font['file']),
            );
            $rules[] = "@font-face {\n"
                . "  font-family: \"{$font['family']}\";\n"
                . "  src: url(\"{$url}\") format(\"woff2\");\n"
                . "  font-weight: {$font['weight']};\n"
                . "  font-style: {$font['style']};\n"
                . "  font-display: optional;\n"
                . '}';
        }

        return implode("\n", $rules) . "\n";
    }

    /** @internal Tests and long-running processes: read FORUM_SITE_PACK again on next use. */
    public static function reset(): void
    {
        self::$loaded = false;
        self::$pack = null;
        self::$path = null;
        self::$error = null;
        self::$assetError = null;
        self::$problems = [];
        self::$searchIndexing = true;
    }

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        try {
            $configured = DeploymentSettings::value('FORUM_SITE_PACK');
        } catch (\RuntimeException $error) {
            self::$error = 'FORUM_SITE_PACK could not be read: ' . $error->getMessage();
            return;
        }
        if ($configured === null || trim($configured) === '') {
            return;
        }
        // A relative path (handy for `FORUM_SITE_PACK=… ./v3 start`) is relative to the checkout.
        self::$path = str_starts_with($configured, '/') ? $configured : dirname(__DIR__, 2) . '/' . $configured;
        $pack = SitePack::fromDirectory(self::$path);
        self::$searchIndexing = $pack->searchIndexing();
        if (!$pack->isUsable()) {
            self::$problems = $pack->problems();
            self::$error = 'Site pack ' . self::$path . ' has ' . count($pack->problems()) . ' problem(s): '
                . implode(' ', $pack->problems()) . ' Run ./v3 pack check ' . self::$path . ' to see them.';
            return;
        }
        self::$pack = $pack;
        self::$assetError = self::publishAssets($pack, dirname(__DIR__, 2) . '/public');
    }
}
