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
    private static bool $loaded = false;
    private static ?SitePack $pack = null;
    private static ?string $path = null;
    private static ?string $error = null;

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

    /** @internal Tests and long-running processes: read FORUM_SITE_PACK again on next use. */
    public static function reset(): void
    {
        self::$loaded = false;
        self::$pack = null;
        self::$path = null;
        self::$error = null;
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
        if (!$pack->isUsable()) {
            self::$error = 'Site pack ' . self::$path . ' has ' . count($pack->problems()) . ' problem(s): '
                . implode(' ', $pack->problems()) . ' Run ./v3 pack check ' . self::$path . ' to see them.';
            return;
        }
        self::$pack = $pack;
    }
}
