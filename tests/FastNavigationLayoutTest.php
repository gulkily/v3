<?php

declare(strict_types=1);

/** Fast navigation, navbar copies and installed-app instant launch: the layout's attributes and page scripts, rendered through Application in a child process. */
final class FastNavigationLayoutTest
{
    public function testLayoutLoadsTheScriptAndAsksForPreloadOnlyWhenTheFlagIsOn(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';

$databasePath = sys_get_temp_dir() . '/fast-navigation-' . bin2hex(random_bytes(6)) . '.sqlite3';
putenv('FORUM_SECRETS_PATH=' . sys_get_temp_dir() . '/fast-navigation-absent-secrets.php');
// ZenMemes: the launch images belong to its home-screen icon art.
putenv('FORUM_SITE_ID=zenmemes');
$_COOKIE = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
function page(string $root, string $repository, string $databasePath, string $path): string
{
    ob_start();
    (new ForumRewrite\Application($root, $repository, $databasePath))->handle('GET', $path);
    return (string) ob_get_clean();
}
function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
try {
    putenv('FORUM_FAST_NAVIGATION_ENABLED=1');
    foreach (['/', '/users/', '/about/'] as $path) {
        $on = page($argv[1], $argv[2], $databasePath, $path);
        expect(str_contains($on, 'data-fast-navigation="1"'), "flag on, $path: preload not requested");
        expect(preg_match('~<script src="/assets/fast_navigation\.[0-9a-f]{12}\.js" defer></script>~', $on) === 1, "flag on, $path: script missing");
    }

    putenv('FORUM_FAST_NAVIGATION_ENABLED=0');
    $off = page($argv[1], $argv[2], $databasePath, '/');
    expect(str_contains($off, 'data-fast-navigation="0"'), 'flag off: preload not turned off');
    expect(!str_contains($off, '/assets/fast_navigation.'), 'flag off: script loaded');

    putenv('FORUM_NAV_CACHED_COPY_ENABLED=1');
    $copyOn = page($argv[1], $argv[2], $databasePath, '/');
    expect(str_contains($copyOn, 'data-nav-cached-copy="1"'), 'copy flag on: attribute missing');
    expect(preg_match('~<script src="/assets/nav_cached_copy\.[0-9a-f]{12}\.js" defer></script>~', $copyOn) === 1, 'copy flag on: script missing');
    putenv('FORUM_NAV_CACHED_COPY_ENABLED=0');
    putenv('FORUM_OWA_INSTANT_LAUNCH_ENABLED=0');
    $copyOff = page($argv[1], $argv[2], $databasePath, '/');
    expect(str_contains($copyOff, 'data-nav-cached-copy="0"'), 'copy flag off: copies not dropped');
    expect(!str_contains($copyOff, 'data-owa-instant-launch'), 'both flags off: instant launch marked');
    expect(!str_contains($copyOff, '/assets/nav_cached_copy.'), 'copy flag off: script loaded');
    expect(!str_contains($copyOff, 'name="page-version"'), 'both flags off: page version rendered');

    // Installed app opens instantly reuses the copy script; the installed app turns copies on before paint.
    putenv('FORUM_OWA_INSTANT_LAUNCH_ENABLED=1');
    $instant = page($argv[1], $argv[2], $databasePath, '/');
    expect(str_contains($instant, 'data-nav-cached-copy="0" data-owa-instant-launch="1"'), 'instant flag on: attributes wrong');
    expect(preg_match('~<script src="/assets/nav_cached_copy\.[0-9a-f]{12}\.js" defer></script>~', $instant) === 1, 'instant flag on: script missing');
    expect(str_contains($instant, "setAttribute('data-nav-cached-copy', '1')"), 'instant flag on: before-paint switch missing');
    expect(str_contains($instant, 'rel="apple-touch-startup-image"') && str_contains($instant, '/assets/launch-750x1334.png'), 'launch images missing');
    // owa_install_fix: production serves only files directly in assets/ (public/.htaccess,
    // FrontController::resolveRawPublicAssetPath), so a launch image in a subfolder answered 404
    // and failed the service worker's install. Every linked launch image must sit there and exist.
    preg_match_all('~rel="apple-touch-startup-image"[^>]*href="([^"]+)"~', $instant, $launch);
    expect(count($launch[1]) === 11, 'expected 11 launch images, found ' . count($launch[1]));
    foreach ($launch[1] as $href) {
        expect(preg_match('~^/assets/[^/]+\.png$~', $href) === 1, "launch image not directly in assets/: $href");
        expect(is_file($argv[1] . '/public' . $href), "launch image missing on disk: $href");
    }
} finally {
    @unlink($databasePath);
}
PHP;
        exec(sprintf(
            'php -r %s %s %s 2>&1',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'),
        ), $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }
}
