<?php

declare(strict_types=1);

namespace ForumRewrite\Tools;

/**
 * Bookmarklets (docs/concepts/bookmarklets.md). Each one's source is a readable, runnable file in
 * public/bookmarklets/ whose first lines are settings (`var ORIGIN = "...";`, `var MODE = "...";`, and
 * for clip.js and hn-port.js `var KIND = "...";`). Packaging fills in the settings, drops comment-only lines and joins
 * the rest onto one line, which is the bookmarklet.
 */
final class Bookmarklets
{
    /** The origin the source files carry, so a file copied as-is works for this site. */
    public const DEFAULT_ORIGIN = 'https://zenmemes.com';
    public const MODES = ['same-window', 'new-window'];

    /** Bookmarklet kind => [source file, KIND setting or null] */
    private const SOURCES = [
        'url' => ['clip', 'url'],
        'clip' => ['clip', 'clip'],
        'selection' => ['clip', 'selection'],
        'tweet' => ['tweet', null],
        'instagram' => ['instagram', null],
        'hn-port' => ['hn-port', 'all'],
        'hn-port-top' => ['hn-port', 'top'],
        'lobsters-port' => ['lobsters-port', null],
    ];

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_keys(self::SOURCES);
    }

    /** Path of a kind's source file, relative to the project root. */
    public static function sourceFile(string $kind): string
    {
        return 'public/bookmarklets/' . self::source($kind)[0] . '.js';
    }

    /** The bookmarklet as one line of JavaScript, without the `javascript:` prefix. */
    public static function script(string $kind, string $mode, string $origin = self::DEFAULT_ORIGIN): string
    {
        [$file, $kindSetting] = self::source($kind);
        if (!in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException('Unknown bookmarklet mode: ' . $mode);
        }
        $path = dirname(__DIR__, 3) . '/' . self::sourceFile($kind);
        $source = @file_get_contents($path);
        if (!is_string($source)) {
            throw new \RuntimeException('Bookmarklet source not readable: ' . self::sourceFile($kind));
        }
        $settings = ['ORIGIN' => $origin, 'MODE' => $mode] + ($kindSetting !== null ? ['KIND' => $kindSetting] : []);
        foreach ($settings as $name => $value) {
            $source = preg_replace_callback(
                '/^  var ' . $name . ' = "[^"\\\\\n]*";$/m',
                static fn (): string => '  var ' . $name . ' = ' . json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ';',
                $source,
                -1,
                $count,
            );
            if ($count !== 1) {
                throw new \RuntimeException(self::sourceFile($kind) . ' needs exactly one `  var ' . $name . ' = "...";` settings line; found ' . $count . '.');
            }
        }
        return self::oneLine((string) $source, self::sourceFile($kind));
    }

    /** The bookmarklet as pasted into a bookmark: `javascript:`, the host as a comment, then the script. */
    public static function line(string $kind, string $mode, string $origin = self::DEFAULT_ORIGIN): string
    {
        return 'javascript:' . self::hostPrefix($origin) . self::script($kind, $mode, $origin);
    }

    /**
     * The host leads the address as a comment (javascript:/*example.com*\/...) so a bookmark editor that
     * shows only the first few characters shows where the bookmarklet posts. Same rule as hostPrefix() in
     * public/assets/tools_bookmarklets.js.
     */
    public static function hostPrefix(string $origin): string
    {
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $host = is_string($host) ? $host . (is_int($port) ? ':' . $port : '') : (string) preg_replace('#^[a-z]+://#i', '', $origin);
        $host = (string) preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $host);
        return $host !== '' ? '/*' . $host . '*/' : '';
    }

    /**
     * Comment-only lines go (a line starting with `/*` through the line ending with `*\/`); the rest are
     * trimmed and joined with spaces. Sources use only block comments, so nothing is left to comment out the
     * rest of the line, and strings use \n escapes rather than literal line breaks.
     */
    private static function oneLine(string $source, string $file): string
    {
        $kept = [];
        $inComment = false;
        foreach (preg_split('/\r\n|\r|\n/', $source) ?: [] as $number => $line) {
            $trimmed = trim($line);
            if (!$inComment && str_starts_with($trimmed, '/*')) {
                $inComment = true;
            }
            if ($inComment) {
                if (str_ends_with($trimmed, '*/')) {
                    $inComment = false;
                }
                continue;
            }
            if (str_starts_with($trimmed, '//')) {
                throw new \RuntimeException($file . ' line ' . ($number + 1) . ': use /* */ comments; a // comment would swallow the rest of the one-line bookmarklet.');
            }
            if ($trimmed !== '') {
                $kept[] = $trimmed;
            }
        }
        if ($inComment) {
            throw new \RuntimeException($file . ': a comment is never closed.');
        }
        return implode(' ', $kept);
    }

    /** @return array{0:string, 1:?string} */
    private static function source(string $kind): array
    {
        return self::SOURCES[$kind] ?? throw new \InvalidArgumentException('Unknown bookmarklet: ' . $kind);
    }
}
