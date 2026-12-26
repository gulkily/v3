<?php

declare(strict_types=1);

/** Meditate while loading: the label, its script and the page state, rendered through Application in a child process. */
final class LoadingIndicatorLayoutTest
{
    public function testLayoutDrawsTheLabelOnlyWhenTheFlagIsOn(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';

$databasePath = sys_get_temp_dir() . '/loading-indicator-' . bin2hex(random_bytes(6)) . '.sqlite3';
putenv('FORUM_SECRETS_PATH=' . sys_get_temp_dir() . '/loading-indicator-absent-secrets.php');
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
    $scriptTag = '~<script src="/assets/loading_indicator\.[0-9a-f]{12}\.js" defer></script>~';
    putenv('FORUM_LOADING_INDICATOR_ENABLED=1');
    foreach (['/', '/users/', '/about/'] as $path) {
        $on = page($argv[1], $argv[2], $databasePath, $path);
        expect(str_contains($on, 'data-loading-indicator-state="1"'), "flag on, $path: state missing");
        expect(preg_match($scriptTag, $on) === 1, "flag on, $path: script missing");
        $body = substr($on, (int) strpos($on, '<body '));
        expect(strpos($body, "label.className = 'loading-indicator'") < strpos($body, '<div class="shell"'), "flag on, $path: label not drawn before the page");
        expect(preg_match('~<style data-role="critical-css">.*?\.loading-indicator \{.*?</style>~s', $on) === 1, "flag on, $path: label rule not in the first paint");
    }

    // Off is the default.
    putenv('FORUM_LOADING_INDICATOR_ENABLED');
    $off = page($argv[1], $argv[2], $databasePath, '/');
    expect(!str_contains($off, 'data-loading-indicator-state'), 'flag off: state rendered');
    expect(!str_contains($off, '/assets/loading_indicator.'), 'flag off: script loaded');
    expect(!str_contains($off, "label.className = 'loading-indicator'"), 'flag off: label drawn');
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
