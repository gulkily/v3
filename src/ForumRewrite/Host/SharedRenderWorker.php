<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\Support\RequestTiming;
use RuntimeException;
use Throwable;

/**
 * Body of the isolated render workers (scripts/high_traffic_render.php,
 * scripts/tour_render.php and scripts/wait_page_render.php). The parent invokes a worker with an argument
 * array; visitor state is never inherited.
 */
final class SharedRenderWorker
{
    public const HIGH_TRAFFIC = 'high_traffic';
    public const TOUR = 'tour';
    public const WAIT_PAGE = 'wait_page';
    private const TIMING_PREFIX = 'High-traffic timing: ';
    private const MAX_TIMING_BYTES = 2048;

    /** Read only a complete final timing line from a successful worker. @return array<string, float> */
    public static function timings(string $diagnostics): array
    {
        $prefix = preg_quote(self::TIMING_PREFIX, '/');
        if (!preg_match('/^' . $prefix . '([^\r\n]{1,' . self::MAX_TIMING_BYTES . '})\n\z/m', $diagnostics, $line)) return [];
        $steps = [];
        foreach (explode(', ', $line[1]) as $metric) {
            if (!preg_match('/^([a-z_][a-z0-9_]{0,47});dur=([0-9]{1,9}\.\d)\z/', $metric, $match)) return [];
            if (isset($steps[$match[1]])) return [];
            $steps[$match[1]] = (float) $match[2];
        }
        return isset($steps['total']) ? $steps : [];
    }

    /** @param list<string> $argv */
    public static function run(array $argv, string $kind): int
    {
        try {
            if (PHP_SAPI !== 'cli' || !in_array(count($argv), [7, 8], true)) throw new RuntimeException('Internal render worker arguments required.');
            [, $project, $repository, $database, $assets, $route, $profile] = $argv;
            if ($kind === self::HIGH_TRAFFIC) RequestTiming::start($project, $_SERVER, false, false);
            // Apache SetEnv values are request-scoped and need not reach CLI children.
            // Require the parent's resolved profile instead of silently using a fallback.
            if (!isset(\ForumRewrite\SiteProfileRegistry::all()[$profile])) throw new RuntimeException('Unknown shared render site profile.');
            if (!putenv('FORUM_SITE_ID=' . $profile)) throw new RuntimeException('Cannot set shared render site profile.');
            $_COOKIE = $_GET = $_POST = $_REQUEST = $_SESSION = [];
            $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $route, 'HTTP_USER_AGENT' => 'v3-cache-bot'];
            $report = static function (string $stage): void { fwrite(STDERR, 'High-traffic stage: ' . $stage . "\n"); };
            $report('validating retraction evidence (no full-record scan)');
            $context = RequestTiming::measure('capture', static fn () => HighTrafficPublication::captureForRender($repository));
            if (isset($argv[7]) && !hash_equals($argv[7], HighTrafficPublication::identity($context))) {
                throw new RuntimeException('High-traffic source changed before rendering; retry generation.');
            }
            $report('preparing isolated render input');
            $database = RequestTiming::measure('prepare', static fn () => HighTrafficRenderInput::prepare($context, $database, dirname($assets) . '/model', $report));
            $report('rendering HTML and copying referenced assets');
            $builder = new StaticArtifactBuilder($project, $repository, $database, $assets, $report);
            $stale = $context['state']['absent'] !== [];
            $html = match ($kind) {
                self::TOUR => $builder->renderTourRoute($route, allowStaleReadModel: $stale),
                self::WAIT_PAGE => $builder->renderWaitPage(allowStaleReadModel: $stale),
                default => $builder->renderHighTrafficRoute($route, allowStaleReadModel: $stale),
            };
            $report('validating rendered candidate');
            RequestTiming::measure('validate', static fn () => HighTrafficPublication::validate($context));
            if ($kind === self::HIGH_TRAFFIC) {
                $value = RequestTiming::headerValue(RequestTiming::steps());
                if ($value !== null && strlen($value) <= self::MAX_TIMING_BYTES) {
                    fwrite(STDERR, self::TIMING_PREFIX . $value . "\n");
                }
            }
            fwrite(STDOUT, $html);
            return 0;
        } catch (Throwable $error) {
            fwrite(STDERR, $error->getMessage() . "\n");
            return http_response_code() === 404 ? 4 : 1;
        }
    }
}
