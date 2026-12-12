<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

final class ThemeRegistry
{
    public const THEME_HINT_COOKIE = 'theme-hint';

    public const CONSOLE_PALETTES = ['green' => 'Green', 'amber' => 'Amber', 'cyan' => 'Cyan', 'white' => 'White'];
    public const LCD_PALETTES = ['green' => 'Green', 'amber' => 'Amber', 'purple' => 'Purple', 'gray' => 'Gray'];
    public const GLOSS_PALETTES = ['violet' => 'Violet', 'blue' => 'Blue', 'teal' => 'Teal', 'rose' => 'Rose'];

    /** Retired theme names mapped to their replacements, for saved preferences. */
    public const LEGACY_ALIASES = ['windark' => 'midnight'];

    /**
     * Each theme's version in the other mode (light to dark, dark to light),
     * for showing a theme's look on a device or for a reader in the other
     * mode. The mapping is one-way and need not be one to one: Word 97 and
     * Chicago both go to Midnight, which comes back to Word 97. A theme with
     * no entry has no counterpart and shows as it is. Nothing reads this yet;
     * a caller must still check that the counterpart is permitted on the site.
     */
    public const COUNTERPARTS = [
        'light' => 'dark',
        'dark' => 'light',
        'gloss' => 'glossdark',
        'glossdark' => 'gloss',
        'engagify' => 'glossdark',
        'whitehot' => 'thermal',
        'thermal' => 'whitehot',
        'word97' => 'midnight',
        'chicago' => 'midnight',
        'midnight' => 'word97',
        'lcd' => 'console',
        'console' => 'lcd',
        'sticker' => 'arena',
        'arena' => 'sticker',
        'ochre' => 'dark',
        'underground' => 'undergrounddark',
        'undergrounddark' => 'underground',
        'mitrapclub' => 'underground',
        'jetlag' => 'jetlagnight',
        'jetlagnight' => 'jetlag',
    ];

    /**
     * A theme may set 'script' => true to ship /assets/theme-<name>.js, which
     * runs only while that theme is active, 'stylesheet' => '<other>' to
     * load /assets/theme-<other>.css instead of its own, and 'cycle' => false
     * to stay out of the cycle button while remaining in the menu, and
     * 'palettes' => [key => label] for a colour picker beside the theme menu;
     * the first key is the default, and 'flag' => <feature flag key> to offer
     * the theme only while that flag is on (see the theme development guide).
     *
     * @return list<array{name: string, label: string, mode: string, script?: bool, stylesheet?: string, cycle?: bool, palettes?: array<string, string>, flag?: string}>
     */
    public static function all(): array
    {
        $pack = \ForumRewrite\ActiveSitePack::pack();
        if ($pack === null) {
            return self::builtIn();
        }
        $themes = self::builtIn();
        foreach ($pack->themes() as $theme) {
            $themes[] = ['name' => $theme['name'], 'label' => $theme['label'], 'mode' => $theme['mode'], 'stylesheet' => $theme['stylesheet'], 'pack' => true];
        }

        return $themes;
    }

    /** True for a theme v3 ships; a site pack's themes can't reuse these names. */
    public static function isBuiltInName(string $name): bool
    {
        foreach (self::builtIn() as $theme) {
            if ($theme['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * The themes v3 ships, without the active site pack's.
     *
     * @return list<array{name: string, label: string, mode: string, script?: bool, stylesheet?: string, cycle?: bool, palettes?: array<string, string>, flag?: string}>
     */
    public static function builtIn(): array
    {
        return [
            ['name' => 'auto', 'label' => 'Auto/System', 'mode' => 'auto'],
            ['name' => 'light', 'label' => 'Light', 'mode' => 'light'],
            ['name' => 'dark', 'label' => 'Dark', 'mode' => 'dark'],
            ['name' => 'console', 'label' => 'Console', 'mode' => 'dark', 'palettes' => self::CONSOLE_PALETTES],
            ['name' => 'lcd', 'label' => 'LCD', 'mode' => 'light', 'palettes' => self::LCD_PALETTES],
            ['name' => 'chicago', 'label' => 'Chicago', 'mode' => 'light'],
            ['name' => 'vapor', 'label' => 'Vapor', 'mode' => 'dark'],
            ['name' => 'forge', 'label' => 'Forge', 'mode' => 'dark'],
            ['name' => 'sticker', 'label' => 'Sticker', 'mode' => 'light'],
            ['name' => 'bubblegum', 'label' => 'Bubblegum', 'mode' => 'light', 'script' => true],
            ['name' => 'spearmint', 'label' => 'Spearmint', 'mode' => 'light'],
            ['name' => 'arena', 'label' => 'Arena', 'mode' => 'dark'],
            ['name' => 'thermal', 'label' => 'Thermal', 'mode' => 'dark'],
            ['name' => 'whitehot', 'label' => 'Whitehot', 'mode' => 'light'],
            ['name' => 'word97', 'label' => 'Word 97', 'mode' => 'light'],
            ['name' => 'midnight', 'label' => 'Midnight', 'mode' => 'dark'],
            ['name' => 'zalgo', 'label' => 'Zalgo', 'mode' => 'dark', 'flag' => FeatureFlagRegistry::ZALGO_THEME_ENABLED],
            ['name' => 'vaporgeist', 'label' => 'Vaporgeist', 'mode' => 'dark', 'flag' => FeatureFlagRegistry::VAPORGEIST_THEME_ENABLED],
            ['name' => 'gloss', 'label' => 'Gloss', 'mode' => 'light', 'palettes' => self::GLOSS_PALETTES],
            ['name' => 'glossdark', 'label' => 'Gloss Dark', 'mode' => 'dark', 'stylesheet' => 'gloss', 'palettes' => self::GLOSS_PALETTES],
            ['name' => 'engagify', 'label' => 'Engagify', 'mode' => 'light', 'script' => true, 'stylesheet' => 'gloss', 'cycle' => false],
            ['name' => 'chouse', 'label' => 'Chouse', 'mode' => 'dark'],
            ['name' => 'qdb', 'label' => 'QDB', 'mode' => 'light'],
            ['name' => 'mitrapclub', 'label' => 'MIT Rap Club', 'mode' => 'dark'],
            ['name' => 'underground', 'label' => 'Underground', 'mode' => 'light'],
            ['name' => 'undergrounddark', 'label' => 'Underground Dark', 'mode' => 'dark', 'stylesheet' => 'underground'],
            ['name' => 'ochre', 'label' => 'Ochre', 'mode' => 'light', 'script' => true],
            ['name' => 'jetlag', 'label' => 'JetLAG', 'mode' => 'light'],
            ['name' => 'jetlagnight', 'label' => 'JetLAG Night', 'mode' => 'dark', 'stylesheet' => 'jetlag'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function explicitNames(): array
    {
        $names = [];
        foreach (self::all() as $theme) {
            if ($theme['name'] === 'auto') {
                continue;
            }
            $names[] = $theme['name'];
        }

        return $names;
    }

    /** The theme's counterpart in the other mode, or null when it has none. */
    public static function counterpart(string $name): ?string
    {
        if (isset(self::COUNTERPARTS[$name])) {
            return self::COUNTERPARTS[$name];
        }
        foreach (\ForumRewrite\ActiveSitePack::pack()?->themes() ?? [] as $theme) {
            if ($theme['name'] === $name) {
                return $theme['counterpart'];
            }
        }

        return null;
    }

    /**
     * Lays the theme menu out in Light and Dark columns. Each row pairs a
     * theme with its counterpart in the other mode when the mapping is mutual
     * and both are in $themes. Other themes follow under a divider, packed by
     * mode. Auto spans both columns. A list whose themes are all one mode
     * keeps the single list ('columns' => false). Every theme carries 'order',
     * its position in $themes, so the cycle button keeps the list order.
     *
     * @param list<array{name: string, label: string, mode: string}> $themes
     * @return array{columns: bool, auto: ?array, rows: list<array{light: ?array, dark: ?array}>, unpaired: list<array{light: ?array, dark: ?array}>}
     */
    public static function menuLayout(array $themes): array
    {
        $byName = [];
        $auto = null;
        foreach (array_values($themes) as $order => $theme) {
            $theme['order'] = $order;
            if ($theme['name'] === 'auto') {
                $auto = $theme;
                continue;
            }
            $byName[$theme['name']] = $theme;
        }

        $modes = array_unique(array_map(static fn (array $theme): string => $theme['mode'], $byName));
        if (!in_array('light', $modes, true) || !in_array('dark', $modes, true)) {
            return ['columns' => false, 'auto' => $auto, 'rows' => [], 'unpaired' => []];
        }

        $rows = [];
        $placed = [];
        foreach ($byName as $name => $theme) {
            if (isset($placed[$name])) {
                continue;
            }
            $other = self::counterpart($name);
            if ($other === null || !isset($byName[$other]) || isset($placed[$other])
                || self::counterpart($other) !== $name || $byName[$other]['mode'] === $theme['mode']) {
                continue;
            }
            $row = ['light' => null, 'dark' => null];
            $row[$theme['mode']] = $theme;
            $row[$byName[$other]['mode']] = $byName[$other];
            $rows[] = $row;
            $placed[$name] = true;
            $placed[$other] = true;
        }

        $loose = ['light' => [], 'dark' => []];
        foreach ($byName as $name => $theme) {
            if (!isset($placed[$name])) {
                $loose[$theme['mode'] === 'dark' ? 'dark' : 'light'][] = $theme;
            }
        }
        $unpaired = [];
        $count = max(count($loose['light']), count($loose['dark']));
        for ($i = 0; $i < $count; $i++) {
            $unpaired[] = ['light' => $loose['light'][$i] ?? null, 'dark' => $loose['dark'][$i] ?? null];
        }

        return ['columns' => true, 'auto' => $auto, 'rows' => $rows, 'unpaired' => $unpaired];
    }

    public static function isKnownName(string $name): bool
    {
        foreach (self::all() as $theme) {
            if ($theme['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * The themes from $names this site offers, in registry order. A theme with
     * a 'flag' is left out while that feature flag is off.
     *
     * @param list<string> $names
     * @return list<array{name: string, label: string, mode: string}>
     */
    public static function permitted(array $names, FeatureFlagEvaluator $flags): array
    {
        $allowed = array_fill_keys($names, true);

        return array_values(array_filter(
            self::all(),
            static fn (array $theme): bool => isset($allowed[$theme['name']])
                && (!isset($theme['flag']) || $flags->isEnabled($theme['flag'])),
        ));
    }

    public static function isExplicitName(string $name): bool
    {
        return in_array($name, self::explicitNames(), true);
    }

    /**
     * @return array<string, string>
     */
    public static function stylesheetPaths(): array
    {
        $paths = [];
        foreach (self::all() as $theme) {
            if ($theme['name'] === 'auto') {
                continue;
            }
            // A site pack's stylesheets are copied into public/assets as pack-<file> (ActiveSitePack).
            $paths[$theme['name']] = !empty($theme['pack'])
                ? '/assets/' . \ForumRewrite\SitePack::publishedName('themes/' . $theme['stylesheet'] . '.css')
                : '/assets/theme-' . ($theme['stylesheet'] ?? $theme['name']) . '.css';
        }

        return $paths;
    }

    /**
     * Colour palettes, keyed by theme name, for themes that declare them.
     *
     * @return array<string, array{label: string, palettes: array<string, string>}>
     */
    public static function palettes(): array
    {
        $palettes = [];
        foreach (self::all() as $theme) {
            if (isset($theme['palettes'])) {
                $palettes[$theme['name']] = ['label' => $theme['label'], 'palettes' => $theme['palettes']];
            }
        }

        return $palettes;
    }

    /**
     * Theme scripts, keyed by theme name, for themes that declare one.
     *
     * @return array<string, string>
     */
    public static function scriptPaths(): array
    {
        $paths = [];
        foreach (self::all() as $theme) {
            if (($theme['script'] ?? false) === true && $theme['name'] !== 'auto') {
                $paths[$theme['name']] = '/assets/theme-' . $theme['name'] . '.js';
            }
        }

        return $paths;
    }
}
