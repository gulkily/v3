<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Cockpit\OperatorSnapshot;
use ForumRewrite\Cockpit\RebuildCheck;
use ForumRewrite\Cockpit\StatusBoard;
use ForumRewrite\Cockpit\StatusCheck;
use ForumRewrite\Cockpit\StatusResult;
use ForumRewrite\Cockpit\WorkerCheck;
use ForumRewrite\Cockpit\DeployCheck;
use ForumRewrite\Cockpit\TestsCheck;
use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\Support\LocalRepositoryBootstrap;

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestRunHistoryStore.php';

/** The operator cockpit's status checks, board and /tools/status.txt. */
final class OperatorCockpitTest
{
    public function testRebuildIsUnlitWhenReadyCautionWhenStaleAndWarningWhenItsTaskFailed(): void
    {
        assertSame(StatusResult::NONE, $this->rebuild(['status' => 'ready'], 'absent')->level);

        $stale = $this->rebuild(['status' => 'stale', 'stale_marker' => 'present', 'stale_reason' => 'retraction'], 'queued');
        assertSame(StatusResult::CAUTION, $stale->level);
        assertSame('stale: retraction', $stale->value);
        assertStringContains('rebuild queued', $stale->reason);

        assertSame(StatusResult::WARNING, $this->rebuild(['status' => 'stale'], 'failed')->level);
    }

    public function testWorkerWarnsWhenTasksWaitUnseenAndCautionsOnFailedTasks(): void
    {
        assertSame(StatusResult::NONE, $this->worker(['queued' => 2, 'executor_status' => 'fresh'])->level);
        $waiting = $this->worker(['queued' => 3, 'executor_status' => 'stale']);
        assertSame(StatusResult::WARNING, $waiting->level);
        assertSame('3 queued · 0 running', $waiting->value);
        assertSame(StatusResult::CAUTION, $this->worker(['failed' => 4, 'executor_status' => 'fresh'])->level);
        assertSame(StatusResult::NONE, $this->worker(['status' => 'not_initialized'])->level);
        assertSame(StatusResult::FAILED, $this->worker(['status' => 'unavailable'])->level);
    }

    public function testABrokenOrSlowCheckFailsAloneAndTheOthersStillRun(): void
    {
        $board = new StatusBoard([
            $this->fixed('throws', static fn () => throw new RuntimeException('boom')),
            $this->fixed('slow', static function (): StatusResult { usleep(30_000); return new StatusResult('slow', 'site', StatusResult::TODO, 'late', '', 'none'); }),
            $this->fixed('fine', static fn () => new StatusResult('fine', 'community', StatusResult::CAUTION, '1', '', 'none')),
        ], 10);
        $results = $board->run();

        assertSame(['throws', 'slow', 'fine'], array_map(static fn (StatusResult $r): string => $r->module, $results));
        assertSame(StatusResult::FAILED, $results[0]->level);
        assertStringContains('RuntimeException: boom', $results[0]->detail);
        assertSame(StatusResult::FAILED, $results[1]->level);
        assertStringContains('limit 10 ms', $results[1]->detail);
        assertSame(StatusResult::CAUTION, $results[2]->level);
        assertSame(['level' => StatusResult::CAUTION, 'count' => 1], StatusBoard::top($results));
    }

    public function testStatusTextIsOneKeyValueBlockPerModuleAfterTheTopLine(): void
    {
        $text = StatusBoard::toText([
            new StatusResult('tests', 'site', StatusResult::WARNING, '3 failing', "line one\nline two", './v3 test --smoke'),
            new StatusResult('keys', 'community', StatusResult::TODO, '2 waiting', '', 'none'),
        ]);

        assertTrue(str_starts_with($text, "top=warning\ntop_count=1\n\nmodule=tests\narea=site\nlevel=warning\n"), $text);
        assertStringContains("reason=line one line two\n", $text);
        assertStringContains("module=keys\narea=community\nlevel=todo\n", $text);
    }

    public function testStatusTextRouteFollowsTheFlag(): void
    {
        $application = $this->freshInstall();
        putenv('FORUM_OPERATOR_COCKPIT_ENABLED=0');
        try {
            assertStringNotContains('top=', $this->render($application, '/tools/status.txt'));
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED=1');
            $text = $this->render($application, '/tools/status.txt');
        } finally {
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED');
        }

        assertTrue(str_starts_with($text, 'top='), $text);
        foreach (['deploy', 'rebuild', 'tests', 'worker', 'backup', 'keys', 'reports', 'staged', 'fastmod', 'traffic'] as $module) {
            assertStringContains('module=' . $module . "\n", $text);
        }
        assertStringNotContains(dirname(__DIR__), $text);
    }

    public function testToolsShowsTheAnnunciatorAboveTheLauncherOnlyWithTheFlag(): void
    {
        $application = $this->freshInstall();
        putenv('FORUM_OPERATOR_COCKPIT_ENABLED');
        assertStringNotContains('class="card annunciator"', $this->render($application, '/tools/'));
        putenv('FORUM_OPERATOR_COCKPIT_ENABLED=1');
        try {
            $html = $this->render($application, '/tools/');
        } finally {
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED');
        }

        assertTrue(strpos($html, 'class="card annunciator"') < strpos($html, 'tool-launcher tools-launcher-page'), 'annunciator comes first');
        preg_match_all('/data-module="([a-z]+)"/', $html, $modules);
        assertSame(['deploy', 'rebuild', 'tests', 'worker', 'backup', 'keys', 'reports', 'staged', 'fastmod', 'traffic'], $modules[1]);
        assertStringContains('>Site</h3>', $html);
        assertStringContains('>Community</h3>', $html);
        assertStringContains('no source yet', $html);
        assertStringNotContains(dirname(__DIR__), $html);
    }

    public function testDeployIsToDoWhenTheLastFetchFoundTheCheckoutBehindAndNeverFetches(): void
    {
        $root = sys_get_temp_dir() . '/cockpit-deploy-' . bin2hex(random_bytes(6));
        $git = static function (string $dir, string ...$args): void {
            exec('git -C ' . escapeshellarg($dir) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
            assertSame(0, $code, implode("\n", $out));
        };
        mkdir($root . '/origin', 0777, true);
        $git($root . '/origin', 'init', '-q', '-b', 'main');
        $git($root . '/origin', '-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '--allow-empty', '-m', 'first');
        exec('git clone -q ' . escapeshellarg($root . '/origin') . ' ' . escapeshellarg($root . '/app'));

        assertSame('current', (new DeployCheck(new AppUpdate($root . '/app')))->run()->value);

        $git($root . '/origin', '-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '--allow-empty', '-m', 'second');
        assertSame('current', (new DeployCheck(new AppUpdate($root . '/app')))->run()->value, 'the check must not fetch');

        $git($root . '/app', 'fetch', '-q', 'origin');
        $behind = (new DeployCheck(new AppUpdate($root . '/app')))->run();
        assertSame(StatusResult::TODO, $behind->level);
        assertSame('1 commit ready', $behind->value);
        assertStringContains('Newest: second.', $behind->reason);

        assertSame(StatusResult::NO_SOURCE, (new DeployCheck(new AppUpdate($root . '/origin-missing')))->run()->level);
    }

    public function testTestsWarnWhileATestsLatestResultIsAFailure(): void
    {
        $path = sys_get_temp_dir() . '/cockpit-tests-' . bin2hex(random_bytes(6)) . '.sqlite';
        assertSame(StatusResult::NO_SOURCE, (new TestsCheck($path))->run()->level);

        $store = new TestRunHistoryStore($path, 5);
        $store->ensureSchema();
        $store->recordResults(['ATest::testOne' => true, 'BTest::testTwo' => true], '2026-12-01T00:00:00+00:00');
        $passing = (new TestsCheck($path))->run();
        assertSame(StatusResult::NONE, $passing->level);
        assertSame('2 passing', $passing->value);

        $store->recordResults(['BTest::testTwo' => false], '2026-12-01T01:00:00+00:00');
        $failing = (new TestsCheck($path))->run();
        assertSame(StatusResult::WARNING, $failing->level);
        assertSame('1 failing', $failing->value);
        assertStringContains('BTest::testTwo', $failing->reason);
    }

    /** @param array<string, string> $readModel */
    private function rebuild(array $readModel, string $taskStatus): StatusResult
    {
        $snapshot = new OperatorSnapshot(static fn (): array => [
            'read_model' => $readModel + ['status' => 'ready', 'rebuilt_at' => '2026-12-01T00:00:00Z', 'stale_marker' => 'absent', 'stale_reason' => 'none'],
            'task_queue' => ['rebuild_task_status' => $taskStatus],
        ]);

        return (new RebuildCheck($snapshot))->run();
    }

    /** @param array<string, mixed> $queue */
    private function worker(array $queue): StatusResult
    {
        $snapshot = new OperatorSnapshot(static fn (): array => [
            'task_queue' => $queue + ['status' => 'available', 'queued' => 0, 'running' => 0, 'failed' => 0, 'executor_status' => 'fresh', 'executor_last_completed_at' => 'none'],
        ]);

        return (new WorkerCheck($snapshot))->run();
    }

    private function fixed(string $module, \Closure $run): StatusCheck
    {
        return new class ($module, $run) implements StatusCheck {
            public function __construct(private readonly string $name, private readonly \Closure $runner) {}
            public function module(): string { return $this->name; }
            public function area(): string { return 'site'; }
            public function source(): string { return 'none'; }
            public function run(): StatusResult { return ($this->runner)(); }
        };
    }

    private function freshInstall(): Application
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-cockpit-' . bin2hex(random_bytes(6));
        LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__), $root . '/repository');
        (new ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new CanonicalRecordRepository($root . '/repository')))->rebuild();

        return new Application(dirname(__DIR__), $root . '/repository', $root . '/read.sqlite3');
    }

    private function render(Application $application, string $requestUri): string
    {
        $_SERVER['HTTP_HOST'] = 'localhost';
        ob_start();
        $application->handle('GET', $requestUri);

        return (string) ob_get_clean();
    }
}
