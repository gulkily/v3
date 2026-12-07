<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use Throwable;

/**
 * "Read the saved copy": during a read-model rebuild a signed-in reader can choose to browse the
 * static release's public pages, read-only. The choice is a short-lived cookie naming the rebuild
 * task; it is honored only while that task is the latest rebuild and unfinished, so the reader is
 * back on the live site as soon as the rebuild ends. Never on members-only boards.
 */
final class SavedCopy
{
    public const COOKIE = 'v3_saved_copy';
    public const START_PATH = '/wait-page/saved-copy';
    public const STOP_PATH = '/wait-page/live';
    public const MAX_AGE_SECONDS = 3600;

    /** The latest rebuild task while it is unfinished (queued, running, failed or blocked), or null. */
    public static function openTaskId(string $projectRoot): ?int
    {
        try {
            $path = \ForumRewrite\TaskQueue\TaskQueueDatabaseConfig::path($projectRoot);
            if (!is_file($path)) {
                return null;
            }
            $task = (new SqliteTaskQueueStore(new \PDO('sqlite:' . $path)))->latestByType(SqliteTaskQueueStore::REBUILD_READ_MODEL);
        } catch (Throwable) {
            return null;
        }

        return $task === null || $task['status'] === 'completed' ? null : (int) $task['id'];
    }

    /** @param array<string, string> $cookies */
    public static function chosen(array $cookies): bool
    {
        return isset($cookies[self::COOKIE]);
    }

    /** @param array<string, string> $cookies */
    public static function honored(array $cookies, string $projectRoot): bool
    {
        $chosen = $cookies[self::COOKIE] ?? '';

        return ctype_digit($chosen) && (int) $chosen === self::openTaskId($projectRoot);
    }

    /** Set-Cookie value that chooses the saved copy for this rebuild, or clears the choice. */
    public static function cookieHeader(?int $taskId, bool $secure): string
    {
        return 'Set-Cookie: ' . self::COOKIE . '=' . ($taskId === null ? 'deleted; Max-Age=0' : $taskId . '; Max-Age=' . self::MAX_AGE_SECONDS)
            . '; Path=/; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : '');
    }

    /** Where to go after choosing: the page the reader was on (same site only), else home. */
    public static function returnPath(?string $referer, ?string $host): string
    {
        if ($referer === null || $host === null) {
            return '/';
        }
        $parts = parse_url($referer);
        if (!is_array($parts) || ($parts['host'] ?? null) !== explode(':', $host)[0]) {
            return '/';
        }
        $path = $parts['path'] ?? '/';

        return str_starts_with($path, '/') && !str_starts_with($path, '//') && !str_starts_with($path, '/wait-page/') ? $path : '/';
    }

    /** A saved page with a banner saying so, and a way back to the live site. */
    public static function withBanner(string $html): string
    {
        $banner = '<div class="saved-copy-banner" role="status"><p>You’re reading a saved copy while the site updates. Posting and signing in wait until it’s done.</p>'
            . '<form method="post" action="' . self::STOP_PATH . '"><button type="submit">Back to the live site</button></form></div>';
        if (preg_match('/<body[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return $banner . $html;
        }
        $end = $match[0][1] + strlen($match[0][0]);

        return substr($html, 0, $end) . $banner . substr($html, $end);
    }
}
