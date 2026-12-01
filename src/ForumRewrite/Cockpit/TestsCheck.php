<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

use PDO;

/**
 * Warning while any test's latest recorded result here is a failure. Reads the
 * history tests/run.php keeps (state/test_run_history.sqlite); where tests never
 * ran, as on a production host, there is no source.
 */
final class TestsCheck implements StatusCheck
{
    /** History older than this is stale: it stays unlit and shows its age. */
    public const STALE_DAYS = 3;

    public function __construct(private readonly string $databasePath, private readonly ?int $now = null)
    {
    }

    public static function defaultPath(string $projectRoot): string
    {
        $path = getenv('FORUM_TEST_HISTORY_DB_PATH');

        return is_string($path) && trim($path) !== '' ? $path : rtrim($projectRoot, '/') . '/state/test_run_history.sqlite';
    }

    public function module(): string { return 'tests'; }

    public function area(): string { return 'site'; }

    public function source(): string { return "SELECT last_status, COUNT(*) FROM test_run_results GROUP BY last_status;"; }

    public function run(): StatusResult
    {
        $base = new StatusResult($this->module(), $this->area(), StatusResult::NONE, '', '', $this->source());
        if (!is_file($this->databasePath)) {
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', '');
        }

        $pdo = new PDO('sqlite:' . $this->databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $row = $pdo->query("SELECT SUM(last_status = 'fail') AS failing, COUNT(*) AS total, MAX(last_run_at) AS last_run FROM test_run_results")->fetch(PDO::FETCH_ASSOC);
        $failing = (int) ($row['failing'] ?? 0);
        $total = (int) ($row['total'] ?? 0);
        $lastRunAt = strtotime((string) ($row['last_run'] ?? '')) ?: null;
        $lastRun = str_replace('T', ' ', substr((string) ($row['last_run'] ?? ''), 0, 16));
        $days = $lastRunAt === null ? 0 : intdiv(($this->now ?? time()) - $lastRunAt, 86400);
        if ($total === 0) {
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', '');
        }
        if ($days >= self::STALE_DAYS) {
            return $base->withLevel(StatusResult::NONE, ($failing > 0 ? $failing . ' failing' : $total . ' passing') . ', ' . $days . ' days ago', 'Last run ' . $lastRun . '.');
        }
        if ($failing > 0) {
            $name = (string) $pdo->query("SELECT test_name FROM test_run_results WHERE last_status = 'fail' ORDER BY last_run_at DESC, test_name LIMIT 1")->fetchColumn();

            return $base->withLevel(StatusResult::WARNING, $failing . ' failing', $name . ($failing > 1 ? ' and ' . ($failing - 1) . ' more' : '') . '.');
        }

        return $base->withLevel(StatusResult::NONE, $total . ' passing', 'Last run ' . $lastRun . '.');
    }
}
