<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * The layered interface's per-visitor setting: two independent switches, beginner (on by
 * default) and advanced (off by default), as in Pollyanna.
 *
 * Why the setting lives in two places:
 * - The `layer-hint` cookie lets the server answer /layer.css, so a page starts in the right
 *   layer before it paints, and lets the π work as a plain link without JavaScript.
 * - localStorage (BrowserRuntimeProfile layerStorageKey) lasts longer in some browsers and lets
 *   every other open tab switch within about a second through the `storage` event.
 * Both copies carry the time they were set; on load the newer one wins and the other is
 * rewritten. iPhone Safari clears localStorage after about seven days without a visit while
 * the cookie remains, so either copy can be the survivor.
 *
 * Pages themselves never vary by visitor (static and high-traffic caches keep working);
 * only /layer.css does.
 */
final class LayerSetting
{
    public const COOKIE = 'layer-hint';
    public const STYLESHEET_PATH = '/layer.css';
    /** The π link and the no-script switch: GET /layer?toggle=advanced&return=/path */
    public const SWITCH_PATH = '/layer';
    private const COOKIE_MAX_AGE = 63072000; // two years

    /** @return array{beginner: bool, advanced: bool, at: int} */
    public static function defaults(): array
    {
        return ['beginner' => true, 'advanced' => false, 'at' => 0];
    }

    /**
     * Cookie format: `<beginner>.<advanced>.<set-at milliseconds>`, for example `1.0.1764860000000`.
     * Anything else reads as the defaults.
     *
     * @return array{beginner: bool, advanced: bool, at: int}
     */
    public static function fromCookie(?string $value): array
    {
        if ($value === null || preg_match('/^([01])\.([01])\.(\d{1,15})$/', $value, $match) !== 1) {
            return self::defaults();
        }

        return ['beginner' => $match[1] === '1', 'advanced' => $match[2] === '1', 'at' => (int) $match[3]];
    }

    /** @param array{beginner: bool, advanced: bool, at: int} $setting */
    public static function toCookie(array $setting): string
    {
        return ($setting['beginner'] ? '1' : '0') . '.' . ($setting['advanced'] ? '1' : '0') . '.' . max(0, $setting['at']);
    }

    /**
     * The hiding rules for one setting. Content groups: base (no class, always shown),
     * `layer-beginner`, `layer-advanced`, and `layer-advanced-beginner` (beginner tips for
     * advanced parts, shown only when both switches are on).
     *
     * @param array{beginner: bool, advanced: bool, at: int} $setting
     */
    public static function stylesheet(array $setting): string
    {
        $hidden = [];
        if (!$setting['beginner']) {
            $hidden[] = '.layer-beginner';
        }
        if (!$setting['advanced']) {
            $hidden[] = '.layer-advanced';
        }
        if (!$setting['beginner'] || !$setting['advanced']) {
            $hidden[] = '.layer-advanced-beginner';
        }
        $css = "/* Layered interface: beginner " . ($setting['beginner'] ? 'on' : 'off')
            . ', advanced ' . ($setting['advanced'] ? 'on' : 'off') . " (from the layer-hint cookie). */\n"
            . self::piStyles($setting['advanced']);

        if ($setting['advanced']) {
            $css .= ".calendar[data-layer-calendar]:not(.calendar--titles) .calendar-day__entries { display: block !important; overflow-wrap: anywhere; }\n"
                . ".calendar[data-layer-calendar]:not(.calendar--titles) .calendar-day__count { display: none !important; }\n"
                . ".music-page[data-layer-information] .thread-row__meta { display: block !important; }\n"
                . ":root[data-gallery-compact] .gallery-page[data-layer-information] .gallery-tile__caption { position: static !important; width: auto !important; height: auto !important; padding: 0.3em 0.5em 0.4em !important; overflow: visible !important; clip-path: none !important; white-space: normal !important; }\n";
        }

        return $hidden === [] ? $css : $css . implode(', ', $hidden) . " { display: none !important; }\n";
    }

    /**
     * Default layers for nav items, by section (inventory: docs/plans/layered_interface/
     * layered_interface_base_inventory.md). Sections not listed are base. Per-site
     * assignments may override these later.
     */
    public const NAV_LAYERS = ['recent' => 'advanced', 'about' => 'beginner'];

    private static bool $active = false;

    /** Set by TemplateRenderer for the current request: whether templates add layer classes. */
    public static function activate(bool $active): void
    {
        self::$active = $active;
    }

    /**
     * A leading-space class for a layer (`advanced`, `beginner` or `advanced-beginner`), for
     * appending to an existing class list; '' while the layered interface is off, so sites
     * without it render exactly as before.
     */
    public static function cls(string $layer): string
    {
        return self::$active && in_array($layer, ['advanced', 'beginner', 'advanced-beginner'], true) ? ' layer-' . $layer : '';
    }

    /** Opt in only public informational disclosures, never action menus or secret reveals. */
    public static function expandAttribute(): string
    {
        return self::$active ? ' data-layer-expand' : '';
    }

    /** The layer class for a nav item, by section; '' for base or while off. */
    public static function navLayerClass(string $section): string
    {
        $layer = self::NAV_LAYERS[$section] ?? null;

        return $layer === null ? '' : self::cls($layer);
    }

    /**
     * The π: an outlined 44px circle in the bottom-right corner, clear of the iPhone safe areas
     * (a bare faint glyph vanished into textured themes). Filled like the active nav tab while
     * advanced is on. Styled here so pages stay the same for every visitor.
     */
    private static function piStyles(bool $advanced): string
    {
        $css = ".layer-pi { position: fixed; right: calc(env(safe-area-inset-right, 0px) + 6px); bottom: calc(env(safe-area-inset-bottom, 0px) + 6px); z-index: 50;"
            . " display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; width: 44px; height: 44px;"
            . " border: 2px solid var(--link, currentColor); border-radius: 50%; background: var(--panel, Canvas);"
            . " color: var(--link, currentColor); opacity: 0.85; font-size: 1.5rem; line-height: 1; text-decoration: none; }\n"
            . ".layer-pi:hover, .layer-pi:focus-visible { opacity: 1; }\n"
            . ".layer-pi:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }\n";
        if ($advanced) {
            // Lit: filled like the active nav tab. The extra weight outranks themes' link colours (Underground: `:root:is([data-theme=…]) a`) so the glyph keeps readable ink.
            $css .= ":root a.layer-pi[data-layer-switch], :root a.layer-pi[data-layer-switch]:hover, :root a.layer-pi[data-layer-switch]:focus-visible { opacity: 1; border-color: var(--active-bg, var(--link, currentColor)); background: var(--active-bg, var(--link, currentColor)); color: var(--active-ink, Canvas); font-weight: 700; }\n";
        }

        return $css;
    }

    /** A same-site path to return to, or '/' when the value is missing or points elsewhere. */
    public static function safeReturnPath(?string $value): string
    {
        $value = (string) $value;
        if ($value === '' || $value[0] !== '/' || str_starts_with($value, '//') || str_contains($value, '\\') || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            return '/';
        }

        return $value;
    }

    /**
     * The no-script switch: flip advanced (π) or turn beginner off/on, keeping the other switch.
     *
     * @param array{beginner: bool, advanced: bool, at: int} $current
     * @return array{beginner: bool, advanced: bool, at: int}
     */
    public static function applySwitch(array $current, string $toggle, ?string $beginner, int $nowMilliseconds): array
    {
        $next = $current;
        if ($toggle === 'advanced') {
            $next['advanced'] = !$current['advanced'];
        }
        if ($beginner === '0' || $beginner === '1') {
            $next['beginner'] = $beginner === '1';
        }
        $next['at'] = $nowMilliseconds;

        return $next;
    }

    /** The Set-Cookie header value for a setting. Readable by scripts (Stage 4 keeps localStorage in step). */
    public static function setCookieHeader(array $setting, bool $secure): string
    {
        return 'Set-Cookie: ' . self::COOKIE . '=' . self::toCookie($setting) . '; Path=/; Max-Age=' . self::COOKIE_MAX_AGE
            . '; SameSite=Lax' . ($secure ? '; Secure' : '');
    }

    /** Public-page additions are Rap Club's content, within the existing shared mode. */
    public static function publicInformationEnabled(FeatureFlagEvaluator $featureFlags): bool
    {
        return self::enabled($featureFlags) && \ForumRewrite\SiteProfileRegistry::active()['name'] === 'mitrapclub';
    }

    /** Whether this site shows the layered interface: any site can turn it on with its flag (off by default). */
    public static function enabled(FeatureFlagEvaluator $featureFlags): bool
    {
        return $featureFlags->isEnabled(FeatureFlagRegistry::LAYERED_INTERFACE_ENABLED);
    }
}
