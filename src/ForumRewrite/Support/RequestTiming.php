<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * Where a page request's time went (FORUM_PAGE_TIMING_ENABLED): a Server-Timing header on
 * every PHP-served HTML response, and one block in state/logs/slow_pages.txt for each response
 * that took SLOW_PAGE_MILLISECONDS or more. PHP serves one request per process, so the state
 * is static; tests call reset().
 *
 * The header goes out from a header_register_callback(), so every HTML path (the application,
 * the high-traffic cache, baked static pages, wait pages) gets it without each one adding it.
 * A response that already carries Server-Timing (the write endpoints) keeps its own.
 *
 * `php_startup` is the time from PHP receiving the request (REQUEST_TIME_FLOAT) to the front
 * controller starting; time the host spent before PHP is not visible here. The browser can see
 * it: its time to first byte minus `total`.
 */
final class RequestTiming
{
    public const SLOW_PAGE_MILLISECONDS = 1000.0;
    public const SLOW_PAGE_LOG = '/state/logs/slow_pages.txt';

    private static ?int $startedAt = null;
    /** @var array<string, float> */
    private static array $steps = [];
    private static bool $enabled = false;
    private static ?string $slowLogPath = null;
    /** @var array<string, float>|null timings in the header that went out, total included */
    private static ?array $reported = null;
    private static string $method = 'GET';
    private static string $path = '/';
    private static string $servedBy = 'application';
    private static bool $cookies = false;

    /** @param array<string, mixed> $server $_SERVER */
    public static function start(string $projectRoot, array $server, bool $hasCookies, bool $registerCallbacks = true): void
    {
        self::reset();
        self::$startedAt = hrtime(true);
        $requestTime = $server['REQUEST_TIME_FLOAT'] ?? null;
        if (is_float($requestTime) || is_int($requestTime)) {
            self::$steps['php_startup'] = max(0.0, (microtime(true) - (float) $requestTime) * 1000);
        }
        self::$slowLogPath = $projectRoot . self::SLOW_PAGE_LOG;
        self::$method = (string) ($server['REQUEST_METHOD'] ?? 'GET');
        self::$path = (string) (parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        self::$cookies = $hasCookies;
        if ($registerCallbacks) {
            header_register_callback([self::class, 'beforeHeaders']);
            register_shutdown_function([self::class, 'afterResponse']);
        }
    }

    public static function enable(bool $enabled): void
    {
        self::$enabled = $enabled && self::$startedAt !== null;
    }

    public static function enabled(): bool
    {
        return self::$enabled;
    }

    /** Which path answered: application, high traffic, static page. */
    public static function servedBy(string $how): void
    {
        self::$servedBy = $how;
    }

    /**
     * Runs $work and adds its duration to step $name (repeated steps add up), even when it throws.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function measure(string $name, callable $work): mixed
    {
        if (self::$startedAt === null) {
            return $work();
        }
        $startedAt = hrtime(true);
        try {
            return $work();
        } finally {
            self::add($name, (hrtime(true) - $startedAt) / 1e6);
        }
    }

    public static function add(string $name, float $milliseconds): void
    {
        if (self::$startedAt === null) {
            return;
        }
        self::$steps[$name] = (self::$steps[$name] ?? 0.0) + $milliseconds;
    }

    /** @return array<string, float> steps so far, with `total` (PHP startup included) last */
    public static function steps(): array
    {
        if (self::$startedAt === null) {
            return [];
        }
        $steps = self::$steps;
        unset($steps['total']);
        $steps['total'] = (hrtime(true) - self::$startedAt) / 1e6 + ($steps['php_startup'] ?? 0.0);

        return $steps;
    }

    /**
     * The one Server-Timing formatter: snake_case names, one decimal, unknown names and
     * non-numbers dropped. Null when nothing is left.
     *
     * @param array<mixed> $timings
     */
    public static function headerValue(array $timings): ?string
    {
        $metrics = [];
        foreach ($timings as $name => $duration) {
            if (!is_string($name) || !preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
                continue;
            }
            if (!is_int($duration) && !is_float($duration)) {
                continue;
            }
            $metrics[] = sprintf('%s;dur=%.1f', $name, (float) $duration);
        }

        return $metrics === [] ? null : implode(', ', $metrics);
    }

    /**
     * Header callback: adds Server-Timing to an HTML response that has none.
     *
     * @param list<string>|null $headers for tests; headers_list() otherwise
     * @return string|null the header line added, for tests
     */
    public static function beforeHeaders(?array $headers = null): ?string
    {
        if (!self::$enabled) {
            return null;
        }
        $headers ??= headers_list();
        $html = false;
        foreach ($headers as $line) {
            $lower = strtolower($line);
            if (str_starts_with($lower, 'server-timing:')) {
                return null;
            }
            if (str_starts_with($lower, 'content-type:') && str_contains($lower, 'text/html')) {
                $html = true;
            }
        }
        if (!$html) {
            return null;
        }
        $steps = self::steps();
        $value = self::headerValue($steps);
        if ($value === null) {
            return null;
        }
        self::$reported = $steps;
        $line = 'Server-Timing: ' . $value;
        if (!headers_sent()) {
            header($line);
        }

        return $line;
    }

    /** Shutdown: one block in the slow-page log when the reported total was slow. */
    public static function afterResponse(?int $status = null): void
    {
        if (!self::$enabled || self::$reported === null || self::$slowLogPath === null) {
            return;
        }
        $total = self::$reported['total'] ?? 0.0;
        if ($total < self::SLOW_PAGE_MILLISECONDS) {
            return;
        }
        $steps = [];
        foreach (self::$reported as $name => $duration) {
            if ($name !== 'total') {
                $steps[] = $name . ' ' . round($duration);
            }
        }
        $code = $status ?? http_response_code();
        BlockLog::append(self::$slowLogPath, [
            'At' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'Path' => self::$path,
            'Method' => self::$method,
            'Status' => is_int($code) ? (string) $code : '-',
            'Served-By' => self::$servedBy,
            'Cookies' => self::$cookies ? 'yes' : 'no',
            'Total-Ms' => (string) round($total),
            'Steps' => implode(', ', $steps),
        ]);
    }

    /** @return list<array<string, string>> newest first */
    public static function slowPages(string $projectRoot, int $limit = 20): array
    {
        return BlockLog::newest($projectRoot . self::SLOW_PAGE_LOG, $limit);
    }

    public static function reset(): void
    {
        self::$startedAt = null;
        self::$steps = [];
        self::$enabled = false;
        self::$slowLogPath = null;
        self::$reported = null;
        self::$method = 'GET';
        self::$path = '/';
        self::$servedBy = 'application';
        self::$cookies = false;
    }
}
