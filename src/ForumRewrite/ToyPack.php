<?php

declare(strict_types=1);

namespace ForumRewrite;

/**
 * One or more toys (small self-contained pages), read from a folder outside the
 * v3 checkout, usually its own Git repository. See docs/reference/toy_pack.md.
 *
 * The folder holds `pack.txt`, schema toy-pack-v1 (`Key: value` lines and `#`
 * comments, read like a site pack's), and the files its lines name.
 *
 * Reading never throws and doesn't care how the folder got there: every mistake
 * becomes a problem naming the file and line, and a pack with problems must not
 * be used. A toy runs from one document (document()), because its sandboxed
 * frame can't fetch files offline; so its files are the ones its HTML and CSS name.
 */
final class ToyPack
{
    public const SCHEMA = 'toy-pack-v1';

    /** One toy's document, with every file it names, may be at most this many bytes (16 MB). */
    public const TOY_MAX_BYTES = 16777216;

    private const SLUG_MAX = 40;

    /** What a toy may read of the site (a `Data:` line): the replies of one thread the operator chooses. */
    private const DATA_KINDS = ['thread'];

    private const ICON_EXTENSIONS = ['png', 'ico'];

    /** Attributes that make a page load a file. A link's href counts only on <link>. */
    private const FILE_ATTRIBUTES = 'src|poster|href';

    private const TYPES = [
        'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf',
        'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];

    /**
     * @param list<string> $problems
     * @param list<array{slug: string, name: string, entry: string, icon: string, description: string}> $toys
     * @param list<array{covers: string, licence: string, file: string}> $licenses
     * @param array<string, list<string>> $external
     * @param array<string, string> $data
     */
    private function __construct(
        private readonly string $path,
        private readonly array $problems,
        private readonly array $toys = [],
        private readonly array $licenses = [],
        private readonly array $external = [],
        private readonly array $data = [],
    ) {
    }

    public static function fromFolder(string $path): self
    {
        $path = rtrim($path, '/');
        if (!is_dir($path)) {
            return new self($path, ["{$path}: not a folder (expected a toy pack with a pack.txt)."]);
        }
        $packFile = $path . '/pack.txt';
        $text = is_file($packFile) ? @file_get_contents($packFile) : false;
        if (!is_string($text)) {
            return new self($path, ['pack.txt: missing or unreadable in ' . $path . '.']);
        }

        $problems = [];
        $toys = [];
        $licenses = [];
        $external = [];
        $data = [];
        $dataLines = [];
        $schemaSeen = false;
        $toyLines = 0;
        foreach (preg_split('/\r?\n/', $text) ?: [] as $index => $line) {
            $at = 'pack.txt line ' . ($index + 1);
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) continue;
            if (preg_match('/^([A-Za-z][A-Za-z-]*):\s*(.*)$/', $trimmed, $match) !== 1) {
                $problems[] = "{$at}: expected 'Key: value' or a # comment.";
                continue;
            }
            [$key, $value] = [$match[1], trim($match[2])];
            if ($key === 'Schema') {
                if ($value !== self::SCHEMA) $problems[] = "{$at}: Schema must be " . self::SCHEMA . ", not '{$value}'.";
                $schemaSeen = true;
            } elseif ($key === 'Toy') {
                $toyLines++;
                $toy = self::readToy($path, $value, $at, $problems);
                if ($toy === null) continue;
                if (isset($toys[$toy['slug']])) {
                    $problems[] = "{$at}: toy '{$toy['slug']}' is listed twice.";
                    continue;
                }
                $toys[$toy['slug']] = $toy;
                $scan = self::scanEntry($path, $toy['entry']);
                array_push($problems, ...$scan['problems']);
                $external[$toy['slug']] = $scan['external'];
                if ($scan['bytes'] > self::TOY_MAX_BYTES) {
                    $problems[] = "{$at}: toy '{$toy['slug']}' is " . (int) ceil($scan['bytes'] / 1048576) . ' MB; a toy may be at most '
                        . (self::TOY_MAX_BYTES / 1048576) . ' MB.';
                }
            } elseif ($key === 'License') {
                $parts = array_map('trim', explode('|', $value));
                if (count($parts) !== 3 || in_array('', $parts, true)) {
                    $problems[] = "{$at}: a License line is '<what it covers> | <licence> | <licence file>'.";
                } elseif (self::packFile($path, $parts[2]) === null) {
                    $problems[] = "{$at}: licence file '{$parts[2]}' is not in the pack.";
                } else {
                    $licenses[] = ['covers' => $parts[0], 'licence' => $parts[1], 'file' => $parts[2]];
                }
            } elseif ($key === 'Data') {
                $parts = array_map('trim', explode('|', $value));
                if (count($parts) !== 2 || in_array('', $parts, true)) {
                    $problems[] = "{$at}: a Data line is '<toy slug> | thread'.";
                } elseif (!in_array($parts[1], self::DATA_KINDS, true)) {
                    $problems[] = "{$at}: toy '{$parts[0]}' can read '" . implode("' or '", self::DATA_KINDS) . "', not '{$parts[1]}'.";
                } elseif (isset($dataLines[$parts[0]])) {
                    $problems[] = "{$at}: toy '{$parts[0]}' has two Data lines; a toy reads one thing.";
                } else {
                    $data[$parts[0]] = $parts[1];
                    $dataLines[$parts[0]] = $at;
                }
            } else {
                $problems[] = "{$at}: unknown key '{$key}'; use Schema, Toy, License or Data.";
            }
        }
        // A Data line may come before its Toy line, so this waits for the whole file.
        foreach ($dataLines as $slug => $at) {
            if (!isset($toys[$slug])) $problems[] = "{$at}: Data names toy '{$slug}', which this pack does not have.";
        }
        if (!$schemaSeen) $problems[] = "pack.txt: missing 'Schema: " . self::SCHEMA . "' line.";
        if ($toyLines === 0) $problems[] = 'pack.txt: no toys; add a Toy line.';

        return new self($path, array_values(array_unique($problems)), array_values($toys), $licenses, $external, $data);
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isUsable(): bool
    {
        return $this->problems === [];
    }

    /** @return list<string> Mistakes that keep the pack from being used, each naming its file and line. */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @return list<array{slug: string, name: string, entry: string, icon: string, description: string}> */
    public function toys(): array
    {
        return $this->toys;
    }

    /** @return list<array{covers: string, licence: string, file: string}> */
    public function licenses(): array
    {
        return $this->licenses;
    }

    /** What the toy reads of the site ('thread'), or null: most toys read nothing. See {@see Support\ToyThread}. */
    public function data(string $slug): ?string
    {
        return $this->data[$slug] ?? null;
    }

    /** @return list<string> Other sites a toy's HTML or CSS loads files from. They won't load offline. */
    public function externalHosts(string $slug): array
    {
        return $this->external[$slug] ?? [];
    }

    /** The toy as one HTML document, with every file it names written in as a data: address. */
    public function document(string $slug): string
    {
        foreach ($this->toys as $toy) {
            if ($toy['slug'] !== $slug || !$this->isUsable()) continue;
            return self::rewriteHtml((string) file_get_contents($this->path . '/' . $toy['entry']), fn (string $reference): ?string => $this->dataAddress($toy['entry'], $reference));
        }
        throw new \RuntimeException('No usable toy "' . $slug . '" in ' . $this->path . '.');
    }

    /** The pack's Git commit, or null when the folder isn't the top of a Git checkout. */
    public function commit(): ?string
    {
        if (!file_exists($this->path . '/.git')) return null;
        $output = [];
        exec('git -C ' . escapeshellarg($this->path) . ' rev-parse HEAD 2>/dev/null', $output, $status);
        $hash = trim($output[0] ?? '');

        return $status === 0 && preg_match('/^[0-9a-f]{40}$/', $hash) === 1 ? $hash : null;
    }

    /**
     * @param list<string> $problems
     * @return null|array{slug: string, name: string, entry: string, icon: string, description: string}
     */
    private static function readToy(string $path, string $value, string $at, array &$problems): ?array
    {
        $parts = array_map('trim', explode('|', $value));
        if (count($parts) !== 5 || in_array('', $parts, true)) {
            $problems[] = "{$at}: a Toy line is '<slug> | <name> | <entry>.html | <icon>.png | <one-line description>'.";
            return null;
        }
        [$slug, $name, $entry, $icon, $description] = $parts;
        if (preg_match('/^[a-z](?:[a-z0-9-]*[a-z0-9])?$/', $slug) !== 1 || strlen($slug) > self::SLUG_MAX) {
            $problems[] = "{$at}: toy slug '{$slug}' must be lowercase letters, digits and hyphens, starting with a letter, at most " . self::SLUG_MAX . ' characters.';
            return null;
        }
        $found = count($problems);
        if (preg_match('/\.html?$/i', $entry) !== 1) {
            $problems[] = "{$at}: toy '{$slug}' entry file '{$entry}' must be an .html file.";
        } elseif (self::packFile($path, $entry) === null) {
            $problems[] = "{$at}: toy '{$slug}' entry file '{$entry}' is not in the pack.";
        }
        if (!in_array(strtolower(pathinfo($icon, PATHINFO_EXTENSION)), self::ICON_EXTENSIONS, true)) {
            $problems[] = "{$at}: toy '{$slug}' icon '{$icon}' must be a .png or .ico file.";
        } elseif (self::packFile($path, $icon) === null) {
            $problems[] = "{$at}: toy '{$slug}' icon '{$icon}' is not in the pack.";
        }

        return count($problems) > $found ? null : ['slug' => $slug, 'name' => $name, 'entry' => $entry, 'icon' => $icon, 'description' => $description];
    }

    /** The file's real path when it is a readable file inside the pack (never through .git or out of the folder), else null. */
    private static function packFile(string $path, string $file): ?string
    {
        if ($file === '' || str_starts_with($file, '/') || str_contains($file, "\0")) return null;
        $root = realpath($path);
        $real = realpath($path . '/' . $file);
        if ($root === false || $real === false || !is_file($real) || !is_readable($real)) return null;
        if (!str_starts_with($real, $root . '/') || str_starts_with($real, $root . '/.git/')) return null;

        return $real;
    }

    /**
     * Follows what the entry file names, without building the document.
     *
     * @return array{problems: list<string>, external: list<string>, bytes: int}
     */
    private static function scanEntry(string $path, string $entry): array
    {
        $problems = [];
        $external = [];
        $html = (string) file_get_contents($path . '/' . $entry);
        $bytes = strlen($html);
        $visit = function (string $from, string $text, string $reference, int $offset) use (&$visit, &$problems, &$external, &$bytes, $path): ?string {
            $at = $from . ' line ' . (substr_count($text, "\n", 0, $offset) + 1);
            if (preg_match('#^(?:https?:)?//([^/?\#:]+)#i', $reference, $host) === 1) {
                $external[] = strtolower($host[1]);
                return null;
            }
            if (!self::isFileReference($reference)) return null;
            $file = self::resolve($from, $reference);
            $real = $file === null ? null : self::packFile($path, $file);
            if ($real === null) {
                $problems[] = "{$at}: '{$reference}' is not in the pack.";
                return null;
            }
            // Base64 writes 3 bytes as 4.
            $bytes += intdiv((int) filesize($real) + 2, 3) * 4;
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'css') {
                $css = (string) file_get_contents($real);
                self::rewriteCss($css, static fn (string $inner, int $innerOffset): ?string => self::isStylesheet($inner) ? null : $visit($file, $css, $inner, $innerOffset));
            }
            return null;
        };
        if (self::rewriteHtml($html, static fn (string $reference, int $offset): ?string => $visit($entry, $html, $reference, $offset)) === '' && $html !== '') {
            $problems[] = "{$entry}: could not be read as HTML.";
        }

        return ['problems' => $problems, 'external' => array_values(array_unique($external)), 'bytes' => $bytes];
    }

    /** A file named in $from as a data: address, or null to leave the reference as written. */
    private function dataAddress(string $from, string $reference): ?string
    {
        if (!self::isFileReference($reference)) return null;
        $file = self::resolve($from, $reference);
        $real = $file === null ? null : self::packFile($this->path, $file);
        if ($real === null) return null;
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $contents = (string) file_get_contents($real);
        if ($extension === 'css') {
            $contents = self::rewriteCss($contents, fn (string $inner): ?string => self::isStylesheet($inner) ? null : $this->dataAddress($file, $inner));
        }
        $fragment = strstr($reference, '#');

        return 'data:' . (self::TYPES[$extension] ?? 'application/octet-stream') . ';base64,' . base64_encode($contents) . ($fragment === false ? '' : $fragment);
    }

    /** A stylesheet named from another isn't followed: two could name each other. */
    private static function isStylesheet(string $reference): bool
    {
        return strtolower(pathinfo((string) preg_replace('/[?#].*$/s', '', $reference), PATHINFO_EXTENSION)) === 'css';
    }

    /** True for a relative or root address; false for a fragment, another scheme or another site. */
    private static function isFileReference(string $reference): bool
    {
        return $reference !== '' && $reference[0] !== '#' && !str_starts_with($reference, '//')
            && preg_match('/^[a-z][a-z0-9+.-]*:/i', $reference) !== 1;
    }

    /** The pack file a relative address in $from means, or null for one that starts at the site's root. */
    private static function resolve(string $from, string $reference): ?string
    {
        if (str_starts_with($reference, '/')) return null;
        $file = rawurldecode((string) preg_replace('/[?#].*$/s', '', $reference));
        $folder = dirname($from);

        return $folder === '.' ? $file : $folder . '/' . $file;
    }

    /**
     * Passes every file address in the HTML to $replace(address, offset) and writes back what it
     * returns (null leaves it). Script text and comments are not touched. '' when it can't be parsed.
     *
     * @param callable(string, int): ?string $replace
     */
    private static function rewriteHtml(string $html, callable $replace): string
    {
        $tag = static function (string $text, int $offset) use ($replace): string {
            $isLink = preg_match('/^<link\b/i', $text) === 1;
            // Preconnect and similar hints name a site, not a file.
            if (preg_match('/^<a(?:rea)?\b/i', $text) === 1
                || ($isLink && preg_match('/\srel\s*=\s*["\']?(?:stylesheet|(?:shortcut )?icon)\b/i', $text) !== 1)) return $text;
            return (string) preg_replace_callback(
                '/(\s(?:' . self::FILE_ATTRIBUTES . ')\s*=\s*)("([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i',
                static function (array $match) use ($replace, $offset): string {
                    $value = trim(html_entity_decode(($match[3][0] ?? '') . ($match[4][0] ?? '') . ($match[5][0] ?? ''), ENT_QUOTES | ENT_HTML5));
                    $new = $replace($value, $offset + $match[2][1]);
                    return $new === null ? $match[0][0] : $match[1][0] . '"' . htmlspecialchars($new, ENT_QUOTES) . '"';
                },
                $text,
                flags: PREG_OFFSET_CAPTURE,
            );
        };

        return (string) preg_replace_callback(
            // Possessive, so a script of several megabytes doesn't run into PCRE's backtracking limit.
            '#<!--(?:[^-]++|-(?!->))*+-->|(<script\b[^>]*+>)((?:[^<]++|<(?!/script))*+</script[^>]*+>)|(<style\b[^>]*+>)((?:[^<]++|<(?!/style))*+)(</style[^>]*+>)|<[a-z][^>]*+>#i',
            static function (array $match) use ($tag, $replace): string {
                [$whole, $offset] = $match[0];
                if (str_starts_with($whole, '<!--')) return $whole;
                if (($match[1][1] ?? -1) >= 0) return $tag($match[1][0], $match[1][1]) . $match[2][0];
                if (($match[3][1] ?? -1) >= 0) {
                    return $match[3][0] . self::rewriteCss($match[4][0], static fn (string $address, int $at): ?string => $replace($address, $match[4][1] + $at)) . $match[5][0];
                }
                return $tag($whole, $offset);
            },
            $html,
            flags: PREG_OFFSET_CAPTURE,
        );
    }

    /** The same for url(…) in CSS. @param callable(string, int): ?string $replace */
    private static function rewriteCss(string $css, callable $replace): string
    {
        return (string) preg_replace_callback(
            '#/\*(?:[^*]++|\*(?!/))*+\*/|url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\'\s]*))\s*\)#is',
            static function (array $match) use ($replace): string {
                if (str_starts_with($match[0][0], '/*')) return $match[0][0];
                $new = $replace(($match[1][0] ?? '') . ($match[2][0] ?? '') . ($match[3][0] ?? ''), $match[0][1]);
                return $new === null ? $match[0][0] : 'url("' . $new . '")';
            },
            $css,
            flags: PREG_OFFSET_CAPTURE,
        );
    }
}
