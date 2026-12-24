<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\About\AboutFile;
use ForumRewrite\View\ThemeRegistry;
use RuntimeException;

/**
 * One site's identity, read from a folder outside the v3 checkout (a "site
 * pack"), usually its own Git repository. See docs/reference/site_pack.md.
 *
 * The folder holds:
 * - `pack.txt`, schema site-pack-v1: `Key: value` lines and `#` comments.
 * - `about.txt`, schema about-v1 (read with AboutFile), optional.
 * - `themes/<name>.css` for each `Theme:` line. A theme with no file of its
 *   own uses its counterpart's, the way Gloss Dark uses Gloss's.
 * - the icon named by `Favicon:`, optional.
 * - `fonts/<file>.woff2` for each `Font:` line, with the licence file it names.
 *
 * Reading never throws: every mistake becomes a problem naming the file and
 * line, and a pack with problems must not be used. Unknown keys are only
 * warnings, so a pack written for a later format still loads.
 */
final class SitePack
{
    public const SCHEMA = 'site-pack-v1';

    /** Keys that hold one value. */
    private const SINGLE_KEYS = [
        'Site-ID', 'Display-Name', 'App-Name', 'Default-Theme', 'Auto-Light', 'Auto-Dark',
        'Favicon', 'Calendar-Time-Zone', 'Calendar-Week-Start', 'Site-Description', 'Busy-Title', 'Busy-Text', 'Search-Indexing',
    ];

    /** Keys that may repeat, one value per line. */
    private const LIST_KEYS = ['Permitted-Theme', 'Theme', 'Font'];

    private const REQUIRED_KEYS = ['Site-ID', 'Display-Name'];

    private const ICON_EXTENSIONS = ['ico', 'png'];

    /** A pack font file may be at most this many bytes (512 KB). */
    public const FONT_MAX_BYTES = 524288;

    /** The first four bytes of every WOFF2 file. */
    private const WOFF2_SIGNATURE = 'wOF2';

    /**
     * @param list<string> $problems
     * @param list<string> $warnings
     * @param array<string, string> $values
     * @param list<string> $permittedBuiltIns
     * @param list<array{name: string, label: string, mode: string, counterpart: ?string, stylesheet: string}> $themes
     * @param null|array{paragraphs: list<string>, links: list<array{label: string, url: string}>} $about
     * @param list<array{family: string, file: string, weight: string, style: string, licence: string}> $fonts
     */
    private function __construct(
        private readonly string $path,
        private readonly array $problems,
        private readonly array $warnings,
        private readonly array $values,
        private readonly array $permittedBuiltIns,
        private readonly array $themes,
        private readonly ?array $about,
        private readonly array $fonts = [],
    ) {
    }

    public static function fromDirectory(string $path): self
    {
        $path = rtrim($path, '/');
        $problems = [];
        $warnings = [];

        if (!is_dir($path)) {
            return new self($path, ["{$path}: not a folder (expected a site pack with a pack.txt)."], [], [], [], [], null);
        }
        $packFile = $path . '/pack.txt';
        $text = is_file($packFile) ? @file_get_contents($packFile) : false;
        if (!is_string($text)) {
            return new self($path, ['pack.txt: missing or unreadable in ' . $path . '.'], [], [], [], [], null);
        }

        $values = [];
        $permitted = [];
        $themeLines = [];
        $fontLines = [];
        $schemaSeen = false;
        foreach (preg_split('/\r?\n/', $text) ?: [] as $index => $line) {
            $number = $index + 1;
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) continue;
            if (preg_match('/^([A-Za-z][A-Za-z-]*):\s*(.*)$/', $trimmed, $match) !== 1) {
                $problems[] = "pack.txt line {$number}: expected 'Key: value' or a # comment.";
                continue;
            }
            [$key, $value] = [$match[1], trim($match[2])];
            if ($key === 'Schema') {
                if ($value !== self::SCHEMA) {
                    $problems[] = "pack.txt line {$number}: Schema must be " . self::SCHEMA . ", not '{$value}'.";
                }
                $schemaSeen = true;
                continue;
            }
            if (!in_array($key, self::SINGLE_KEYS, true) && !in_array($key, self::LIST_KEYS, true)) {
                $warnings[] = "pack.txt line {$number}: unknown key '{$key}' ignored.";
                continue;
            }
            if ($value === '') {
                $problems[] = "pack.txt line {$number}: {$key} is empty.";
                continue;
            }
            if ($key === 'Permitted-Theme') {
                $permitted[] = [$value, $number];
            } elseif ($key === 'Theme') {
                $themeLines[] = [$value, $number];
            } elseif ($key === 'Font') {
                $fontLines[] = [$value, $number];
            } elseif (isset($values[$key])) {
                $problems[] = "pack.txt line {$number}: {$key} appears twice; keep one.";
            } else {
                $values[$key] = $value;
                $lineOf[$key] = $number;
            }
        }
        $lineOf ??= [];

        if (!$schemaSeen) $problems[] = "pack.txt: missing 'Schema: " . self::SCHEMA . "' line.";
        foreach (self::REQUIRED_KEYS as $key) {
            if (!isset($values[$key])) $problems[] = "pack.txt: missing {$key}.";
        }

        $at = static fn (string $key): string => 'pack.txt line ' . ($lineOf[$key] ?? '?');

        // Site-ID: browser-safe and not a site v3 already ships.
        if (isset($values['Site-ID'])) {
            $siteId = $values['Site-ID'];
            if (preg_match('/^[a-z][a-z0-9-]*$/', $siteId) !== 1) {
                $problems[] = $at('Site-ID') . ": Site-ID '{$siteId}' must be lowercase letters, digits and hyphens, starting with a letter.";
            } elseif (in_array($siteId, self::builtInSiteIds(), true)) {
                $problems[] = $at('Site-ID') . ": Site-ID '{$siteId}' is a built-in v3 site; choose another.";
            }
        }

        // Themes: `<name> | <label> | <mode> | <counterpart>`.
        $themes = [];
        foreach ($themeLines as [$value, $number]) {
            $parts = array_map('trim', explode('|', $value));
            if (count($parts) < 3 || count($parts) > 4) {
                $problems[] = "pack.txt line {$number}: a Theme line is '<name> | <label> | light or dark | <counterpart>' (counterpart optional).";
                continue;
            }
            [$name, $label, $mode] = $parts;
            $counterpart = ($parts[3] ?? '') !== '' ? $parts[3] : null;
            if (preg_match('/^[a-z][a-z0-9]*$/', $name) !== 1) {
                $problems[] = "pack.txt line {$number}: theme name '{$name}' must be lowercase letters and digits, starting with a letter.";
                continue;
            }
            if (ThemeRegistry::isBuiltInName($name)) {
                $problems[] = "pack.txt line {$number}: '{$name}' is a built-in theme; a pack theme needs its own name.";
                continue;
            }
            if (isset($themes[$name])) {
                $problems[] = "pack.txt line {$number}: theme '{$name}' is defined twice.";
                continue;
            }
            if (!in_array($mode, ['light', 'dark'], true)) {
                $problems[] = "pack.txt line {$number}: theme '{$name}' mode must be light or dark, not '{$mode}'.";
                continue;
            }
            if ($label === '') {
                $problems[] = "pack.txt line {$number}: theme '{$name}' needs a label.";
                continue;
            }
            $themes[$name] = ['name' => $name, 'label' => $label, 'mode' => $mode, 'counterpart' => $counterpart, 'stylesheet' => $name, 'line' => $number];
        }
        foreach ($themes as $name => $theme) {
            $counterpart = $theme['counterpart'];
            if ($counterpart !== null) {
                if (!isset($themes[$counterpart])) {
                    $problems[] = "pack.txt line {$theme['line']}: theme '{$name}' names counterpart '{$counterpart}', which no Theme line defines.";
                    continue;
                }
                if ($themes[$counterpart]['mode'] === $theme['mode']) {
                    $problems[] = "pack.txt line {$theme['line']}: theme '{$name}' and its counterpart '{$counterpart}' are both {$theme['mode']}; one should be light and one dark.";
                }
            }
            if (!is_file("{$path}/themes/{$name}.css")) {
                if ($counterpart !== null && is_file("{$path}/themes/{$counterpart}.css")) {
                    $themes[$name]['stylesheet'] = $counterpart;
                } else {
                    $problems[] = "pack.txt line {$theme['line']}: theme '{$name}' has no stylesheet; add themes/{$name}.css"
                        . ($counterpart !== null ? " or themes/{$counterpart}.css." : '.');
                }
            }
        }

        // Built-in themes the pack also offers.
        $permittedBuiltIns = [];
        foreach ($permitted as [$name, $number]) {
            if (isset($themes[$name])) {
                $warnings[] = "pack.txt line {$number}: '{$name}' is a pack theme; pack themes are always offered, so Permitted-Theme is only for built-in ones.";
                continue;
            }
            if (!ThemeRegistry::isBuiltInName($name)) {
                $problems[] = "pack.txt line {$number}: Permitted-Theme '{$name}' is not a built-in theme.";
                continue;
            }
            if (!in_array($name, $permittedBuiltIns, true)) $permittedBuiltIns[] = $name;
        }
        if ($themes === [] && $permittedBuiltIns === []) {
            $problems[] = 'pack.txt: no themes; add a Theme line or a Permitted-Theme line.';
        }

        $offered = array_merge(array_keys($themes), $permittedBuiltIns);
        if (isset($values['Default-Theme'])) {
            $default = $values['Default-Theme'];
            if ($default !== 'auto' && !in_array($default, $offered, true)) {
                $problems[] = $at('Default-Theme') . ": Default-Theme '{$default}' is neither 'auto' nor one of this pack's themes.";
            }
        }
        foreach (['Auto-Light' => 'light', 'Auto-Dark' => 'dark'] as $key => $_) {
            if (isset($values[$key]) && !in_array($values[$key], $offered, true)) {
                $problems[] = $at($key) . ": {$key} '{$values[$key]}' is not one of this pack's themes.";
            }
        }
        if (isset($values['Auto-Light']) !== isset($values['Auto-Dark'])) {
            $problems[] = 'pack.txt: Auto-Light and Auto-Dark go together; set both or neither.';
        }

        if (isset($values['Calendar-Time-Zone']) && !in_array($values['Calendar-Time-Zone'], \DateTimeZone::listIdentifiers(), true)) {
            $problems[] = $at('Calendar-Time-Zone') . ": Calendar-Time-Zone '{$values['Calendar-Time-Zone']}' is not a time zone name like America/New_York.";
        }

        if (isset($values['Calendar-Week-Start']) && !in_array($values['Calendar-Week-Start'], SiteProfileRegistry::CALENDAR_WEEK_STARTS, true)) {
            $problems[] = $at('Calendar-Week-Start') . ": Calendar-Week-Start '{$values['Calendar-Week-Start']}' must be 'sunday' or 'monday'.";
        }

        if (isset($values['Search-Indexing']) && !in_array($values['Search-Indexing'], ['on', 'off'], true)) {
            $problems[] = $at('Search-Indexing') . ": Search-Indexing '{$values['Search-Indexing']}' must be 'on' or 'off'.";
        }

        if (isset($values['Favicon'])) {
            $icon = $values['Favicon'];
            $extension = strtolower(pathinfo($icon, PATHINFO_EXTENSION));
            if (preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]*$#', $icon) !== 1 || !in_array($extension, self::ICON_EXTENSIONS, true)) {
                $problems[] = $at('Favicon') . ": Favicon '{$icon}' must be a .ico or .png file name in the pack's top folder.";
            } elseif (!is_file("{$path}/{$icon}")) {
                $problems[] = $at('Favicon') . ": Favicon file '{$icon}' is not in the pack.";
            }
        }

        $fonts = self::readFonts($path, $fontLines, $problems);

        $about = null;
        if (is_file("{$path}/about.txt")) {
            try {
                $about = AboutFile::fromFile("{$path}/about.txt");
            } catch (RuntimeException $error) {
                $problems[] = $error->getMessage();
            }
        }

        $themes = array_values(array_map(static function (array $theme): array {
            unset($theme['line']);
            return $theme;
        }, $themes));

        return new self($path, $problems, $warnings, $values, $permittedBuiltIns, $themes, $about, $fonts);
    }

    /**
     * `Font: <family> | <file> | <weight> | <style> | <licence>`: the file is a .woff2 in
     * fonts/, the weight one number or a low and high separated by a space, the style
     * normal or italic, and the licence a file in the pack's top folder or fonts/.
     *
     * @param list<array{0: string, 1: int}> $lines
     * @param list<string> $problems
     * @return list<array{family: string, file: string, weight: string, style: string, licence: string}>
     */
    private static function readFonts(string $path, array $lines, array &$problems): array
    {
        $fonts = [];
        $files = [];
        foreach ($lines as [$value, $number]) {
            $at = "pack.txt line {$number}";
            $parts = array_map('trim', explode('|', $value));
            if (count($parts) !== 5) {
                $problems[] = "{$at}: a Font line is '<family> | <file>.woff2 | <weight> | normal or italic | <licence file>'.";
                continue;
            }
            [$family, $file, $weight, $style, $licence] = $parts;
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]*$/', $family) !== 1) {
                $problems[] = "{$at}: font family '{$family}' must be letters, digits, spaces and hyphens.";
                continue;
            }
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.woff2$/', $file) !== 1) {
                $problems[] = "{$at}: font file '{$file}' must be a .woff2 file name in the pack's fonts/ folder.";
                continue;
            }
            $weights = explode(' ', preg_replace('/\s+/', ' ', $weight) ?? '');
            $weightsOk = count($weights) <= 2 && array_filter($weights, static fn (string $w): bool => preg_match('/^\d{1,4}$/', $w) !== 1 || (int) $w < 1 || (int) $w > 1000) === [];
            if (!$weightsOk || (count($weights) === 2 && (int) $weights[0] > (int) $weights[1])) {
                $problems[] = "{$at}: font weight '{$weight}' must be one number from 1 to 1000, or a low and a high one like '200 800'.";
                continue;
            }
            if (!in_array($style, ['normal', 'italic'], true)) {
                $problems[] = "{$at}: font style must be normal or italic, not '{$style}'.";
                continue;
            }
            $fontPath = "{$path}/fonts/{$file}";
            if (!is_file($fontPath)) {
                $problems[] = "{$at}: font file 'fonts/{$file}' is not in the pack.";
                continue;
            }
            $size = (int) filesize($fontPath);
            $head = (string) @file_get_contents($fontPath, false, null, 0, 4);
            if ($head !== self::WOFF2_SIGNATURE) {
                $problems[] = "{$at}: 'fonts/{$file}' is not a WOFF2 font (it doesn't start with 'wOF2'); convert it to .woff2.";
                continue;
            }
            if ($size > self::FONT_MAX_BYTES) {
                $problems[] = "{$at}: 'fonts/{$file}' is " . (int) ceil($size / 1024) . ' KB; a pack font may be at most '
                    . (self::FONT_MAX_BYTES / 1024) . ' KB. Subset it to the characters the site uses.';
                continue;
            }
            if (preg_match('#^(fonts/)?[A-Za-z0-9][A-Za-z0-9._-]*$#', $licence) !== 1) {
                $problems[] = "{$at}: licence '{$licence}' must be a file name in the pack's top folder or fonts/.";
                continue;
            }
            if (!is_file("{$path}/{$licence}")) {
                $problems[] = "{$at}: licence file '{$licence}' is not in the pack; add the font's licence (for example OFL.txt).";
                continue;
            }
            if (isset($files[$file])) {
                $problems[] = "{$at}: font file '{$file}' is listed twice; keep one Font line for it.";
                continue;
            }
            $files[$file] = true;
            $fonts[] = ['family' => $family, 'file' => $file, 'weight' => implode(' ', $weights), 'style' => $style, 'licence' => $licence];
        }

        return $fonts;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isUsable(): bool
    {
        return $this->problems === [];
    }

    /** @return list<string> Mistakes that stop the pack from being used, each naming its file and line. */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @return list<string> Things worth fixing that don't stop the pack loading. */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * The pack as a site profile, in SiteProfileRegistry's shape.
     *
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        $this->assertUsable();
        $siteId = $this->values['Site-ID'];
        $themeNames = array_map(static fn (array $theme): string => $theme['name'], $this->themes);
        $profile = [
            'name' => $siteId,
            'displayName' => $this->values['Display-Name'],
            'defaultTheme' => $this->values['Default-Theme'] ?? 'auto',
            'permittedThemes' => array_values(array_unique(array_merge(['auto'], $themeNames, $this->permittedBuiltIns))),
            'browserNamespace' => $siteId,
            'editorialContentKey' => 'pack',
            'enabledExperienceKeys' => ['forum'],
            'composerPrompt' => 'Start a thread...',
            // The plain site's page layout, with the pack's own About and copy (editorial `pack`)
            // and its icon when it has one (favicon `pack`); see ProfilePresentationContent.
            'presentationSlots' => ['editorial' => 'pack', 'about' => 'short']
                + (isset($this->values['Favicon']) ? ['favicon' => 'pack'] : [])
                + (SiteProfileRegistry::builtIn()['plain']['presentationSlots'] ?? []),
        ];
        if (isset($this->values['App-Name'])) $profile['appName'] = $this->values['App-Name'];
        if (isset($this->values['Calendar-Time-Zone'])) $profile['calendarTimeZone'] = $this->values['Calendar-Time-Zone'];
        if (isset($this->values['Calendar-Week-Start'])) $profile['calendarWeekStart'] = $this->values['Calendar-Week-Start'];
        if (isset($this->values['Auto-Light'], $this->values['Auto-Dark'])) {
            $profile['autoThemes'] = ['light' => $this->values['Auto-Light'], 'dark' => $this->values['Auto-Dark']];
        }

        return $profile;
    }

    /** @return list<array{name: string, label: string, mode: string, counterpart: ?string, stylesheet: string}> */
    public function themes(): array
    {
        return $this->themes;
    }

    /** @return null|array{paragraphs: list<string>, links: list<array{label: string, url: string}>} */
    public function about(): ?array
    {
        return $this->about;
    }

    /**
     * The pack's fonts, one per `Font:` line.
     *
     * @return list<array{family: string, file: string, weight: string, style: string, licence: string}>
     */
    public function fonts(): array
    {
        return $this->fonts;
    }

    /**
     * False unless pack.txt leaves Search-Indexing unset or says `on`. Read even from a pack with problems,
     * so a not-indexed site stays hidden from search engines while its pack is broken.
     */
    public function searchIndexing(): bool
    {
        return ($this->values['Search-Indexing'] ?? 'on') === 'on';
    }

    /** A pack.txt value such as Site-Description or Busy-Title, or null when unset. */
    public function value(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    /**
     * Files the asset build copies into the web root, relative to the pack:
     * one stylesheet per theme file, the favicon and each font file. Licence files stay in the pack.
     *
     * @return list<string>
     */
    public function assets(): array
    {
        $assets = [];
        foreach ($this->themes as $theme) {
            $assets[] = 'themes/' . $theme['stylesheet'] . '.css';
        }
        if (isset($this->values['Favicon'])) $assets[] = $this->values['Favicon'];
        foreach ($this->fonts as $font) {
            $assets[] = 'fonts/' . $font['file'];
        }

        return array_values(array_unique($assets));
    }

    /** Where a pack file is served from under /assets/: `themes/garden.css` is `pack-garden.css`. */
    public static function publishedName(string $asset): string
    {
        return 'pack-' . basename($asset);
    }

    /** The pack's Git commit, or null when the folder isn't the top of a Git checkout. */
    public function commit(): ?string
    {
        if (!file_exists($this->path . '/.git')) {
            return null;
        }
        $output = [];
        exec('git -C ' . escapeshellarg($this->path) . ' rev-parse HEAD 2>/dev/null', $output, $status);
        $hash = trim($output[0] ?? '');

        return $status === 0 && preg_match('/^[0-9a-f]{40}$/', $hash) === 1 ? $hash : null;
    }

    /** @return list<string> */
    private static function builtInSiteIds(): array
    {
        return array_keys(SiteProfileRegistry::builtIn());
    }

    private function assertUsable(): void
    {
        if (!$this->isUsable()) {
            throw new RuntimeException('Site pack ' . $this->path . ' has problems: ' . implode(' ', $this->problems));
        }
    }
}
