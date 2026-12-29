<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\BrowserRuntimeProfile;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\SiteConfig;
use ForumRewrite\SiteProfileRegistry;

/**
 * Browser check (/diagnostics/): what the server saw of this request and, when scripts run, what
 * the browser reports, as a table to skim (values that say something is off in bold) above one
 * copyable "key: value" block for a tester to paste into a thread (PF-20261214-F01).
 * Basic-first: answered by the front controller from the request alone (no session, read model,
 * cache, theme or site scripts) so it loads when the rest of the site won't. Unformatted HTML with
 * no stylesheet, like Pollyanna's jstest1; the browser's lines come from
 * public/assets/diagnostics.js, inlined, with diagnostics_basic.js before it for browsers too old
 * to run that one (Netscape 3 and 4). Public facts only: never cookie values, keys or anything stored.
 */
final class DiagnosticsPage
{
    public const PATH = '/diagnostics/';

    public static function matches(string $method, string $path): bool
    {
        return in_array($method, ['GET', 'HEAD'], true) && ($path === self::PATH || $path === '/diagnostics');
    }

    /**
     * What the server saw, in report order.
     *
     * @param array<string, mixed> $server $_SERVER
     * @param array<string, mixed> $cookies $_COOKIE
     * @return array<string, string>
     */
    public static function serverLines(array $server, array $cookies, string $version, int $now): array
    {
        $https = (($server['HTTPS'] ?? '') !== '' && ($server['HTTPS'] ?? '') !== 'off')
            || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

        return array_filter([
            'site' => self::clean((string) ($server['HTTP_HOST'] ?? '')),
            'version' => $version,
            'server time' => gmdate('Y-m-d\TH:i:s\Z', $now),
            'connection' => $https ? 'https' : 'http',
            'browser' => self::clean((string) ($server['HTTP_USER_AGENT'] ?? '')) ?: 'none sent',
            'accept language' => self::clean((string) ($server['HTTP_ACCEPT_LANGUAGE'] ?? '')),
            'cookies sent' => $cookies === [] ? 'no' : 'yes',
            // The inline scripts replace this with "on".
            'javascript' => 'off or incompatible',
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $cookies
     */
    public static function render(string $projectRoot, array $server, array $cookies, ?int $now = null): string
    {
        $checks = self::serverLines($server, $cookies, ReadModelMetadata::repositoryHead($projectRoot), $now ?? time());
        $lines = [];
        foreach ($checks as $key => $value) {
            $lines[] = $key . ': ' . $value;
        }

        return self::template($projectRoot . '/templates/diagnostics.php', [
            'siteName' => SiteConfig::displayName(),
            'checks' => $checks,
            'flagged' => self::flagged(...),
            'report' => implode("\n", $lines),
            'rows' => count($lines) + 1,
            'themeStorageKey' => BrowserRuntimeProfile::fromProfile(SiteProfileRegistry::active())['themeStorageKey'],
            'basicScript' => self::script($projectRoot, 'diagnostics_basic.js'),
            'script' => self::script($projectRoot, 'diagnostics.js'),
        ]);
    }

    /**
     * A value that says something is off, missing or failed, shown in bold so it stands out when
     * skimming the table. Twin of flagged() in public/assets/diagnostics.js; change both together.
     */
    public static function flagged(string $key, string $value): bool
    {
        if ($key === 'missing features') {
            return $value !== 'none';
        }

        return preg_match('/^(?:(?:off|no|missing|blocked|not supported|not available)\b|error:)/', $value) === 1;
    }

    /** A script to inline; "</" cannot end it early. */
    private static function script(string $projectRoot, string $name): string
    {
        return str_replace('</', '<\/', (string) file_get_contents($projectRoot . '/public/assets/' . $name));
    }

    /** Request headers are one line already; this keeps a stray control character out of the report. */
    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', substr($value, 0, 1000)));
    }

    /** @param array<string, mixed> $data */
    private static function template(string $path, array $data): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        extract($data);
        ob_start();
        require $path;

        return (string) ob_get_clean();
    }
}
