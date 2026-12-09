<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * The layered interface's per-visitor setting: the beginner switch (on by default), as in
 * Pollyanna. Advanced parts no longer have a site-wide switch: each page's main dialog carries
 * its own π (templates/partials/dialog_pi.php), which is never remembered (dialog_pi cycle).
 *
 * Why the setting lives in two places:
 * - The `layer-hint` cookie lets the server answer /layer.css, so a page starts in the right
 *   layer before it paints, and lets the beginner switch work as a plain link without JavaScript.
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
    /** The no-script beginner switch: GET /layer?beginner=0&return=/path */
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
     * The beginner hiding rules for one setting. Advanced parts are not hidden here: each main
     * dialog has its own π (templates/partials/dialog_pi.php) and site.css hides the advanced
     * parts of a dialog while its π is off. The advanced digit of the cookie is ignored.
     *
     * @param array{beginner: bool, advanced: bool, at: int} $setting
     */
    public static function stylesheet(array $setting): string
    {
        $css = "/* Layered interface: beginner " . ($setting['beginner'] ? 'on' : 'off')
            . " (from the layer-hint cookie). Advanced parts follow each dialog's own π. */\n";

        return $setting['beginner'] ? $css : $css . ".layer-beginner, .layer-advanced-beginner { display: none !important; }\n";
    }

    /**
     * Default layers for nav items, by section (inventory: docs/plans/layered_interface/
     * layered_interface_base_inventory.md). Sections not listed are base. Per-site
     * assignments may override these later.
     */
    public const NAV_LAYERS = ['about' => 'beginner'];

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

    /** Whether templates add layer classes and dialog π controls on this request. */
    public static function active(): bool
    {
        return self::$active;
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
     * The no-script switch: turn beginner off/on.
     *
     * @param array{beginner: bool, advanced: bool, at: int} $current
     * @return array{beginner: bool, advanced: bool, at: int}
     */
    public static function applySwitch(array $current, string $toggle, ?string $beginner, int $nowMilliseconds): array
    {
        // The global π is gone (per-dialog π instead): `toggle` is accepted for old links and ignored.
        $next = $current;
        $next['advanced'] = false;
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
