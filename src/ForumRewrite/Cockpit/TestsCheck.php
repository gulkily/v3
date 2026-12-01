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
    public function __construct(private readonly string $databasePath)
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
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', 'Tests have not run on this host.');
        }

        $pdo = new PDO('sqlite:' . $this->databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $row = $pdo->query("SELECT SUM(last_status = 'fail') AS failing, COUNT(*) AS total, MAX(last_run_at) AS last_run FROM test_run_results")->fetch(PDO::FETCH_ASSOC);
        $failing = (int) ($row['failing'] ?? 0);
        $total = (int) ($row['total'] ?? 0);
        $lastRun = str_replace('T', ' ', substr((string) ($row['last_run'] ?? ''), 0, 16));
        if ($total === 0) {
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', 'The test history is empty.');
        }
        if ($failing > 0) {
            $names = $pdo->query("SELECT test_name FROM test_run_results WHERE last_status = 'fail' ORDER BY last_run_at DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);

            return $base->withLevel(StatusResult::WARNING, $failing . ' failing', 'Latest failing: ' . implode(', ', $names) . '. Last run ' . $lastRun . '.');
        }

        return $base->withLevel(StatusResult::NONE, $total . ' passing', 'Last run ' . $lastRun . '.');
    }
}
