<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\SiteProfileRegistry;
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
            . ', advanced ' . ($setting['advanced'] ? 'on' : 'off') . " (from the layer-hint cookie). */\n";

        return $hidden === [] ? $css : $css . implode(', ', $hidden) . " { display: none !important; }\n";
    }

    /** Whether this site shows the layered interface: its profile offers it and the flag is on. */
    public static function enabled(FeatureFlagEvaluator $featureFlags): bool
    {
        return SiteProfileRegistry::layeredInterface()
            && $featureFlags->isEnabled(FeatureFlagRegistry::LAYERED_INTERFACE_ENABLED);
    }
}
