<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\Support\DeploymentSettings;

/**
 * The toy packs this server uses, read once per process. A pack with a mistake is
 * left out whole; problems() says why, for `./v3 status` and Tools. Whether the
 * site shows toys at all is the FORUM_TOYS_ENABLED flag's choice, not this class's.
 * See docs/reference/toy_pack.md.
 */
final class ActiveToyPacks
{
    /** Published toys live here, each in a folder named by its content: <slug>-<hash12>/. */
    public const FOLDER = '/assets/toys';

    /**
     * The one document a toy's frame runs. A .txt, because an .html file opened at its own
     * address would run on the site's origin, outside the sandbox, and could read members' keys.
     */
    public const DOCUMENT = 'toy.txt';

    /** A published version that nothing names any more stays this long, for devices still saving it. */
    private const OLD_VERSION_SECONDS = 30 * 86400;

    private static bool $loaded = false;
    /** @var list<ToyPack> */
    private static array $packs = [];
    /** @var list<string> */
    private static array $problems = [];

    /** @return list<ToyPack> The packs in use, in the order they are listed. */
    public static function packs(): array
    {
        self::load();

        return self::$packs;
    }

    /** @return list<string> Why each left-out pack isn't in use: `<folder>: <file> line <n>: …`. */
    public static function problems(): array
    {
        self::load();

        return self::$problems;
    }

    /** Where `./v3 toys add` keeps packs. The environment variable is for tests. */
    public static function installFolder(): string
    {
        return getenv('FORUM_TOY_INSTALL_ROOT') ?: dirname(__DIR__, 2) . '/state/toys';
    }

    /** Whether `./v3 toys add` manages this pack, so it can be updated from the site. */
    public static function isInstalled(ToyPack $pack): bool
    {
        return dirname($pack->path()) === self::installFolder();
    }

    /** @return list<string> Pack folders to read: the ones FORUM_TOY_PACKS lists, then the installed ones. */
    public static function sources(): array
    {
        $configured = DeploymentSettings::value('FORUM_TOY_PACKS') ?? '';
        $paths = [];
        foreach (explode(',', $configured) as $path) {
            $path = rtrim(trim($path), '/');
            if ($path === '') continue;
            // A relative path (handy for `FORUM_TOY_PACKS=… ./v3 start`) is relative to the checkout.
            $paths[] = str_starts_with($path, '/') ? $path : dirname(__DIR__, 2) . '/' . $path;
        }

        return array_values(array_unique([...$paths, ...ToyInstaller::installed(self::installFolder())]));
    }

    /**
     * Every toy in use, by slug.
     *
     * @return array<string, array{slug: string, name: string, entry: string, icon: string, description: string, pack: ToyPack}>
     */
    public static function toys(): array
    {
        $toys = [];
        foreach (self::packs() as $pack) {
            foreach ($pack->toys() as $toy) $toys[$toy['slug']] = $toy + ['pack' => $pack];
        }

        return $toys;
    }

    /**
     * Writes the toy's document and icon into $publicRoot/assets/toys/<slug>-<hash12>/, unless
     * that content is already there, and says where they are served.
     *
     * @return array{document: string, icon: string, bytes: int, error: ?string}
     */
    public static function publish(string $slug, string $publicRoot): array
    {
        $toy = self::toys()[$slug] ?? throw new \RuntimeException('No toy "' . $slug . '" in the packs in use.');
        $icon = 'icon.' . strtolower(pathinfo($toy['icon'], PATHINFO_EXTENSION));
        $files = [
            self::DOCUMENT => $toy['pack']->document($slug),
            $icon => (string) file_get_contents($toy['pack']->path() . '/' . $toy['icon']),
        ];
        $name = $slug . '-' . substr(hash('sha256', implode("\0", $files)), 0, 12);

        return [
            'document' => self::FOLDER . '/' . $name . '/' . self::DOCUMENT,
            'icon' => self::FOLDER . '/' . $name . '/' . $icon,
            'bytes' => array_sum(array_map('strlen', $files)),
            'error' => self::write($publicRoot . self::FOLDER, $slug, $name, $files),
        ];
    }

    /** Publishes every toy; null on success, else the first failure. For status pages. */
    public static function publishError(string $publicRoot): ?string
    {
        foreach (array_keys(self::toys()) as $slug) {
            $error = self::publish($slug, $publicRoot)['error'];
            if ($error !== null) return $error;
        }

        return null;
    }

    /** @internal Tests and long-running processes: look for packs again on next use. */
    public static function reset(): void
    {
        self::$loaded = false;
        self::$packs = [];
        self::$problems = [];
    }

    private static function load(): void
    {
        if (self::$loaded) return;
        self::$loaded = true;
        try {
            $sources = self::sources();
        } catch (\RuntimeException $error) {
            self::$problems[] = 'FORUM_TOY_PACKS could not be read: ' . $error->getMessage();
            return;
        }
        $slugs = [];
        foreach ($sources as $path) {
            $pack = ToyPack::fromFolder($path);
            $problems = $pack->problems();
            foreach ($pack->toys() as $toy) {
                if (isset($slugs[$toy['slug']])) {
                    $problems[] = "pack.txt: toy '{$toy['slug']}' is already in {$slugs[$toy['slug']]}; give one of them another slug.";
                }
            }
            if ($problems !== []) {
                foreach ($problems as $problem) {
                    self::$problems[] = str_starts_with($problem, $path . ':') ? $problem : $path . ': ' . $problem;
                }
                continue;
            }
            foreach ($pack->toys() as $toy) $slugs[$toy['slug']] = $path;
            self::$packs[] = $pack;
        }
    }

    /** @param array<string, string> $files */
    private static function write(string $root, string $slug, string $name, array $files): ?string
    {
        $target = $root . '/' . $name;
        // The folder is named by its content, so the right sizes mean the right files.
        $complete = static function () use ($target, $files): bool {
            clearstatcache();
            foreach ($files as $file => $contents) {
                if (@filesize($target . '/' . $file) !== strlen($contents)) return false;
            }
            return true;
        };
        if ($complete()) return null;

        $failed = 'Could not write ' . $target . '; check that public/assets is writable.';
        if (!is_dir($target) && !@mkdir($target, 0755, true) && !is_dir($target)) return $failed;
        foreach ($files as $file => $contents) {
            // tempnam falls back to the system folder when it can't write here, and resolves symlinks.
            $temporary = @tempnam($target, '.toy-');
            if ($temporary === false || realpath(dirname($temporary)) !== realpath($target) || @file_put_contents($temporary, $contents) !== strlen($contents)
                || !@chmod($temporary, 0644) || !@rename($temporary, $target . '/' . $file)) {
                if (is_string($temporary) && is_file($temporary)) @unlink($temporary);
                return $failed;
            }
        }
        self::removeOldVersions($root, $slug, $name);

        return null;
    }

    private static function removeOldVersions(string $root, string $slug, string $current): void
    {
        foreach (@scandir($root) ?: [] as $entry) {
            if ($entry === $current || preg_match('/^' . preg_quote($slug, '/') . '-[0-9a-f]{12}$/', $entry) !== 1) continue;
            $folder = $root . '/' . $entry;
            if (is_link($folder) || (int) @filemtime($folder) > time() - self::OLD_VERSION_SECONDS) continue;
            foreach (@scandir($folder) ?: [] as $file) {
                if (is_file($folder . '/' . $file)) @unlink($folder . '/' . $file);
            }
            @rmdir($folder);
        }
    }
}
