<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * Runs the annunciator's checks in their fixed order. A check that throws or
 * runs past its time limit comes back as "check failed" with details; the
 * other checks still run. PHP cannot interrupt a call, so a slow check is
 * measured and marked, not stopped.
 */
final class StatusBoard
{
    public const AREAS = ['site' => 'Site', 'community' => 'Community'];

    /**
     * @param list<StatusCheck> $checks
     * @param array<string,int> $moduleLimitsMs a longer limit for a module whose first run can be slow
     */
    public function __construct(private readonly array $checks, private readonly int $limitMs = 250, private readonly array $moduleLimitsMs = [])
    {
    }

    /** @return list<StatusResult> */
    public function run(): array
    {
        $results = [];
        foreach ($this->checks as $check) {
            $started = hrtime(true);
            try {
                $result = $check->run();
            } catch (\Throwable $error) {
                $results[] = new StatusResult($check->module(), $check->area(), StatusResult::FAILED, 'check failed', 'The ' . $check->module() . ' check stopped with an error.', $check->source(), $check->module() . ' check: ' . get_class($error) . ': ' . $error->getMessage());
                continue;
            }
            $elapsedMs = (int) ((hrtime(true) - $started) / 1_000_000);
            $limitMs = $this->moduleLimitsMs[$check->module()] ?? $this->limitMs;
            if ($elapsedMs > $limitMs) {
                $result = $result->withLevel(StatusResult::FAILED, 'check failed', 'The ' . $check->module() . ' check took too long.', $check->module() . ' check: ' . $elapsedMs . ' ms, limit ' . $limitMs . ' ms. Last value: ' . $result->value);
            }
            $results[] = $result;
        }

        return $results;
    }

    /**
     * The most serious lit level and how many modules share it, or null.
     *
     * @param list<StatusResult> $results
     * @return array{level:string,count:int}|null
     */
    public static function top(array $results): ?array
    {
        foreach (StatusResult::LIT as $level) {
            $count = count(array_filter($results, static fn (StatusResult $result): bool => $result->level === $level));
            if ($count > 0) {
                return ['level' => $level, 'count' => $count];
            }
        }

        return null;
    }

    /** @param list<StatusResult> $results */
    public static function toText(array $results): string
    {
        $top = self::top($results);
        $text = 'top=' . ($top['level'] ?? 'none') . "\n" . 'top_count=' . ($top['count'] ?? 0) . "\n";
        foreach ($results as $result) {
            $text .= "\n"
                . 'module=' . $result->module . "\n"
                . 'area=' . $result->area . "\n"
                . 'level=' . $result->level . "\n"
                . 'value=' . self::oneLine($result->value) . "\n"
                . 'reason=' . self::oneLine($result->reason) . "\n"
                . 'source=' . self::oneLine($result->source) . "\n"
                . (StatusModules::link($result) !== null ? 'link=' . StatusModules::link($result) . "\n" : '')
                . ($result->detail !== '' ? 'detail=' . self::oneLine($result->detail) . "\n" : '');
        }

        return $text;
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
