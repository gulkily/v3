<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\SiteProfileRegistry;

/**
 * Welcome page (/welcome/): tells a visitor in any browser that the site was reached, checks that
 * the browser can run the full site, and leads on to it. IE6 and other old browsers are told that
 * a version for them is under construction.
 * Basic-first, like DiagnosticsPage: answered by the front controller with no session, read model,
 * cache, theme or site scripts, as plain HTML that reads well with no styles or scripts. The page
 * is the same for every visitor; public/assets/welcome.js, inlined, adds what it found out.
 */
final class WelcomePage
{
    public const PATH = '/welcome/';

    public static function matches(string $method, string $path): bool
    {
        return in_array($method, ['GET', 'HEAD'], true) && ($path === self::PATH || $path === '/welcome');
    }

    public static function render(string $projectRoot): string
    {
        $script = file_get_contents($projectRoot . '/public/assets/welcome.js');
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $profile = SiteProfileRegistry::active();
        $siteName = (string) ($profile['appName'] ?? $profile['displayName']);
        // Inline; "</" cannot end the script early.
        $script = str_replace('</', '<\/', $script === false ? '' : $script);
        ob_start();
        require $projectRoot . '/templates/welcome.php';

        return (string) ob_get_clean();
    }
}
