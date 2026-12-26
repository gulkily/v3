<?php

declare(strict_types=1);

use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\View\ThemeRegistry;
use ForumRewrite\View\TemplateRenderer;

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ProfileRegressionContract.php';
require_once __DIR__ . '/Support/ProfileRegressionFixture.php';

final class ProfileThemePresentationTest
{
    public function testThemeMenuAndEarlyThemeContractAreProfileBound(): void
    {
        $previousCookie = $_COOKIE;
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');

        try {
            foreach (ProfileRegressionContract::all() as $profileId => $contract) {
                putenv('FORUM_SITE_ID=' . $profileId);
                // Flag-gated themes (Zalgo, Vaporgeist) are left out of the menu while their flag is off.
                $themes = array_column(ThemeRegistry::permitted($contract['profile']['permittedThemes'], new \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator()), 'name');
                $_COOKIE = [];
                $html = $renderer->renderLayout('Theme', '<main></main>', 'board');

                // In columns the menu's order follows the grid; data-theme-order keeps the list order.
                preg_match_all('/<button\\b[^>]*\\bdata-theme-option="([^"]+)"[^>]*\\bdata-theme-order="(\\d+)"/', $html, $matches);
                $menuOrder = array_combine($matches[2], $matches[1]);
                ksort($menuOrder);
                // A profile with `themeMenu: false` (JetLAG follows the device) shows no menu at all.
                $menuShown = ($contract['profile']['themeMenu'] ?? true) !== false;
                assertSame($menuShown ? $themes : [], array_values($menuOrder), $profileId);
                assertSame(array_values(array_filter($themes, static fn (string $theme): bool => $theme !== 'auto')), $this->allowedThemes($html));
                if (isset($contract['profile']['cycleThemes'])) {
                    preg_match_all('/data-theme-option="([^"]+)"\s(?:(?!data-theme-cycle)[^>])*>/', $html, $cycled);
                    assertSame($contract['profile']['cycleThemes'], $cycled[1], $profileId);
                }
                $brandedTheme = $contract['presentation']['brandedTheme'];
                assertSame($menuShown && $brandedTheme !== null, str_contains($html, 'data-theme-option="' . ($brandedTheme ?? 'no-branded-theme') . '"'), $profileId);
            }
        } finally {
            $_COOKIE = $previousCookie;
            putenv('FORUM_SITE_ID');
        }
    }

    public function testUnavailableSavedThemeUsesTheProfileDefaultWithoutChangingStorageKeys(): void
    {
        $previousCookie = $_COOKIE;
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $publicRoot = dirname(__DIR__) . '/public';
        $themeNames = array_column(ThemeRegistry::all(), 'name');

        try {
            foreach (ProfileRegressionContract::all() as $profileId => $contract) {
                $profile = $contract['profile'];
                $unavailableTheme = current(array_values(array_diff($themeNames, $profile['permittedThemes'])));
                assertSame(true, is_string($unavailableTheme));
                putenv('FORUM_SITE_ID=' . $profileId);
                $_COOKIE = [ThemeRegistry::THEME_HINT_COOKIE => $unavailableTheme];
                $html = $renderer->renderLayout('Theme', '<main></main>', 'board');
                $initialTheme = $profile['defaultTheme'] === 'auto' ? SiteProfileRegistry::autoThemes($profile)['light'] : $profile['defaultTheme'];
                $autoThemes = SiteProfileRegistry::autoThemes($profile);

                assertSame(true, str_contains($html, 'data-default-theme="' . $profile['defaultTheme'] . '"'));
                assertSame(true, str_contains($html, 'href="' . \ForumRewrite\Host\AssetFingerprint::fingerprintedPath($publicRoot, ThemeRegistry::stylesheetPaths()[$initialTheme]) . '"'));
                assertSame(true, str_contains($html, 'data-auto-light-theme="' . $autoThemes['light'] . '" data-auto-dark-theme="' . $autoThemes['dark'] . '"'));
                assertSame(false, str_contains($html, 'theme-' . $unavailableTheme));
                assertSame(true, str_contains($html, '"themeStorageKey":"' . $contract['runtime']['themeStorageKey'] . '"'));
            }

            $script = file_get_contents($publicRoot . '/assets/theme_toggle.js');
            assertSame(true, $script !== false);
            assertSame(true, str_contains((string) $script, 'var storageKey = runtime && runtime.themeStorageKey;'));
            assertSame(true, str_contains((string) $script, 'return themes.indexOf(storedTheme) === -1 ? defaultTheme() : storedTheme;'));
        } finally {
            $_COOKIE = $previousCookie;
            putenv('FORUM_SITE_ID');
        }
    }

    public function testFourthProfileFixtureUsesTheSameThemeMatrix(): void
    {
        ProfileRegressionFixture::withFourthProfile(function (): void {
            $this->testThemeMenuAndEarlyThemeContractAreProfileBound();
            $this->testUnavailableSavedThemeUsesTheProfileDefaultWithoutChangingStorageKeys();
        });
    }

    public function testLargeFragmentsSkipCosmeticIndentation(): void
    {
        $templateRoot = sys_get_temp_dir() . '/forum-rewrite-template-renderer-' . bin2hex(random_bytes(6));
        mkdir($templateRoot, 0777, true);
        $templatePath = $templateRoot . '/fragment.php';
        file_put_contents($templatePath, '<?= $indent($html, 2) ?>');
        $html = str_repeat("large fragment line\n", 60000);

        try {
            $rendered = (new TemplateRenderer($templateRoot))->renderFragment('fragment.php', ['html' => $html]);

            assertSame($html, $rendered);
        } finally {
            @unlink($templatePath);
            @rmdir($templateRoot);
        }
    }

    /** @return list<string> */
    private function allowedThemes(string $html): array
    {
        preg_match('/var allowed = (\[[^;]+\]);/', $html, $matches);

        return json_decode($matches[1] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
    }
}
