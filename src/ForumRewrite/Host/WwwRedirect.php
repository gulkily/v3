<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\Session\ViewerSessionCookie;

/**
 * www redirect (FORUM_WWW_REDIRECT_ENABLED): a page asked for on the `www.`
 * host is sent to the same address on the bare domain. Sessions and browser
 * keys belong to one host, so without this `www.example.com` and `example.com`
 * are two separate sign-ins to the same board.
 *
 * Only requests that reach PHP are redirected. Files the web server answers
 * itself (plain assets, high-traffic pages, directly served images) are not.
 */
final class WwwRedirect
{
    /**
     * The address to send this request to, or null to answer it here.
     *
     * @param array<string, mixed> $server
     */
    public static function target(string $method, string $requestUri, array $server): ?string
    {
        // A redirected POST loses its body; let it through.
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return null;
        }
        $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
        // Hostname, optional port. Anything else is not ours to rewrite.
        if (preg_match('/^www\.((?:[a-z0-9-]+\.)+[a-z0-9-]+(?::[0-9]{1,5})?)$/D', $host, $match) !== 1) {
            return null;
        }
        // Origin-form targets only: "//host/path" and "http://host/path" must not pick the destination.
        if (!str_starts_with($requestUri, '/') || str_starts_with($requestUri, '//') || preg_match('/[\x00-\x20\x7f\\\\]/', $requestUri) === 1) {
            return null;
        }

        return (ViewerSessionCookie::requestIsHttps($server) ? 'https://' : 'http://') . $match[1] . $requestUri;
    }
}
