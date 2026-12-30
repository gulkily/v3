<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Cockpit\OperatorSnapshot;
use ForumRewrite\Cockpit\RebuildCheck;
use ForumRewrite\Cockpit\StatusBoard;
use ForumRewrite\Cockpit\StatusBoardFactory;
use ForumRewrite\Cockpit\StatusModules;
use ForumRewrite\Cockpit\StatusCheck;
use ForumRewrite\Cockpit\StatusResult;
use ForumRewrite\Cockpit\WorkerCheck;
use ForumRewrite\Cockpit\StatusHistory;
use ForumRewrite\Cockpit\CommunityRules;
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
        assertSame('Rebuild queued.', $stale->reason);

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

    public function testAModuleWithItsOwnLimitIsNotFailedByTheDefaultLimit(): void
    {
        $slow = static function (): StatusResult { usleep(30_000); return new StatusResult('deploy', 'site', StatusResult::NONE, 'current', '', 'none'); };
        assertSame(StatusResult::FAILED, (new StatusBoard([$this->fixed('deploy', $slow)], 10))->run()[0]->level);
        assertSame(StatusResult::NONE, (new StatusBoard([$this->fixed('deploy', $slow)], 10, ['deploy' => 1000]))->run()[0]->level);
        assertSame(1000, StatusBoardFactory::MODULE_LIMITS_MS['deploy']);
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
        assertStringContains("source=none\nlink=/users/pending\n", $text);
        assertStringNotContains('link=', explode('module=keys', $text)[0]);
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
        assertStringNotContains('level=failed', $text);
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
        assertStringContains('<a class="annunciator-name" href="/users/pending">Keys</a>', $html);
        assertStringContains('<span class="annunciator-name">Tests</span>', $html);
        assertStringContains('<p class="annunciator-question">Is the live site up to date?</p>', $html);
        assertTrue(strpos($html, 'Do the tests pass?') < strpos($html, 'data-module="worker"'), 'each question sits in its own module');
        assertStringNotContains('annunciator-watches', $html);
        assertStringNotContains(dirname(__DIR__), $html);
    }

    public function testAnnunciatorSourcesSitBehindItsPiOnlyWithTheLayeredInterface(): void
    {
        $oldLayer = getenv('FORUM_LAYERED_INTERFACE_ENABLED');
        putenv('FORUM_OPERATOR_COCKPIT_ENABLED=1');
        try {
            putenv('FORUM_LAYERED_INTERFACE_ENABLED=true');
            $layered = $this->render($this->freshInstall(), '/tools/');
            putenv('FORUM_LAYERED_INTERFACE_ENABLED=false');
            $plain = $this->render($this->freshInstall(), '/tools/');
        } finally {
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED');
            putenv($oldLayer === false ? 'FORUM_LAYERED_INTERFACE_ENABLED' : 'FORUM_LAYERED_INTERFACE_ENABLED=' . $oldLayer);
        }

        assertStringContains('class="card annunciator" aria-labelledby="annunciator-heading" data-pi-scope>', $layered);
        assertStringContains('id="dialog-pi-annunciator"', $layered);
        assertTrue(strpos($layered, 'id="dialog-pi-annunciator"') < strpos($layered, 'annunciator-row'), 'the π comes before the rows it controls');
        assertStringContains('<code class="annunciator-source layer-advanced">', $layered);
        assertStringNotContains('id="dialog-pi-annunciator"', $plain);
        assertStringContains('class="card annunciator" aria-labelledby="annunciator-heading">', $plain);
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

        assertSame('up to date', (new DeployCheck(new AppUpdate($root . '/app')))->run()->value);

        $git($root . '/origin', '-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '--allow-empty', '-m', 'second');
        assertSame('up to date', (new DeployCheck(new AppUpdate($root . '/app')))->run()->value, 'the check must not fetch');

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
        $passing = (new TestsCheck($path, strtotime('2026-12-01T02:00:00+00:00')))->run();
        assertSame(StatusResult::NONE, $passing->level);
        assertSame('2 passing', $passing->value);

        $store->recordResults(['ATest::testOne' => false, 'BTest::testTwo' => false], '2026-12-01T01:00:00+00:00');
        $now = strtotime('2026-12-02T01:00:00+00:00');
        $failing = (new TestsCheck($path, $now))->run();
        assertSame(StatusResult::WARNING, $failing->level);
        assertSame('2 failing', $failing->value);
        assertTrue(preg_match('/^[AB]Test::test(One|Two) and 1 more\.$/', $failing->reason) === 1, $failing->reason);

        // Three days later the history is stale: unlit, with its count and age.
        $stale = (new TestsCheck($path, $now + 2 * 86400))->run();
        assertSame(StatusResult::NONE, $stale->level);
        assertSame('2 failing, 3 days ago', $stale->value);
    }

    public function testHeaderStatusCarriesTheOperatorListOnlyWithTheFlag(): void
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-cockpit-' . bin2hex(random_bytes(6));
        LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__), $root . '/repository');
        (new ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new CanonicalRecordRepository($root . '/repository')))->rebuild();
        $application = new Application(dirname(__DIR__), $root . '/repository', $root . '/read.sqlite3');
        $operators = \ForumRewrite\Security\ApprovalPolicy::activeOperatorFingerprints($root . '/repository');
        assertTrue($operators !== [], 'a fresh install has an operator');

        putenv('FORUM_SITE_ID=zenmemes');
        try {
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED');
            assertStringNotContains('data-operator-status', $this->render($application, '/'));
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED=1');
            $html = $this->render($application, '/');
        } finally {
            putenv('FORUM_OPERATOR_COCKPIT_ENABLED');
            putenv('FORUM_SITE_ID');
        }

        assertStringContains('data-operators="' . implode(' ', $operators) . '" hidden>', $html);
        assertStringContains("todo: 'Advisory'", $html);
        assertStringNotContains("'To do'", $html);
    }

    public function testCommunityRulesLightOnlyWhenSomethingWaits(): void
    {
        $base = static fn (string $module): StatusResult => new StatusResult($module, 'community', StatusResult::NONE, '', '', 'none');
        $now = 1_800_000_000;

        assertSame(['none', 'none waiting'], $this->levelAndValue(CommunityRules::keys($base('keys'), 0)));
        assertSame(['todo', '2 waiting'], $this->levelAndValue(CommunityRules::keys($base('keys'), 2)));

        assertSame(['off', 'off'], $this->levelAndValue(CommunityRules::reports($base('reports'), false, [$now], $now)));
        assertSame(['none', 'none yet'], $this->levelAndValue(CommunityRules::reports($base('reports'), true, null, $now)));
        assertSame(['todo', '1 today'], $this->levelAndValue(CommunityRules::reports($base('reports'), true, [$now - 90000, $now - 60], $now)));
        assertSame(['none', '1 kept'], $this->levelAndValue(CommunityRules::reports($base('reports'), true, [$now - 90000], $now)));

        assertSame(['todo', '1 staged'], $this->levelAndValue(CommunityRules::staged($base('staged'), 1)));

        assertSame(['off', 'off'], $this->levelAndValue(CommunityRules::fastmod($base('fastmod'), false, null)));
        assertSame(['none', '200 pending · 0 failed'], $this->levelAndValue(CommunityRules::fastmod($base('fastmod'), true, ['pending' => 200, 'running' => 0, 'failed' => 0])));
        assertSame(['caution', '201 pending · 3 failed'], $this->levelAndValue(CommunityRules::fastmod($base('fastmod'), true, ['pending' => 201, 'running' => 1, 'failed' => 3])));

        assertSame(['nosource', 'no source yet'], $this->levelAndValue(CommunityRules::traffic($base('traffic'), null, 'normal')));
        assertSame(['none', '42 visits'], $this->levelAndValue(CommunityRules::traffic($base('traffic'), 42, 'normal')));
        $highTraffic = CommunityRules::traffic($base('traffic'), 42, 'high-traffic');
        assertSame(['todo', 'static serving on'], $this->levelAndValue($highTraffic));
        assertSame('42 visits.', $highTraffic->reason);

        // A lit module links to where to act instead of saying where in its reason.
        assertSame('', CommunityRules::keys($base('keys'), 2)->reason);
        assertSame('', CommunityRules::staged($base('staged'), 1)->reason);
        assertSame('/users/pending', StatusModules::link(CommunityRules::keys($base('keys'), 2)));
        assertSame('/tools/operations/', StatusModules::link($highTraffic));
        assertSame('/tools/visitor-statistics/', StatusModules::link(CommunityRules::traffic($base('traffic'), 42, 'normal')));
        assertSame(null, StatusModules::link(new StatusResult('tests', 'site', StatusResult::NONE, '', '', 'none')));
    }

    public function testHistoryKeepsOneBlockPerLevelChange(): void
    {
        $state = sys_get_temp_dir() . '/cockpit-history-' . bin2hex(random_bytes(6));
        $history = new StatusHistory($state);
        $result = static fn (string $module, string $level, string $value = 'v'): StatusResult => new StatusResult($module, 'site', $level, $value, '', 'none');

        assertSame(2, $history->record([$result('tests', 'none'), $result('keys', 'none')], '2026-12-01T00:00:00Z'));
        assertSame(0, $history->record([$result('tests', 'none'), $result('keys', 'none')], '2026-12-01T00:01:00Z'));
        assertSame(1, $history->record([$result('tests', 'warning', '3 failing'), $result('keys', 'none')], '2026-12-01T00:02:00Z'));
        assertSame(2, $history->record([$result('tests', 'none'), $result('keys', 'todo')], '2026-12-01T00:03:00Z'));

        $newest = $history->entries(1)[0];
        assertSame(['Changed-At' => '2026-12-01T00:03:00Z', 'Module' => 'keys', 'Old-Level' => 'none', 'New-Level' => 'todo', 'Value' => 'v'], $newest);
        assertSame(5, count($history->entries()));
        assertStringContains("Module: tests\nOld-Level: none\nNew-Level: warning\nValue: 3 failing\n", (string) file_get_contents($state . '/logs/status_history.txt'));

        // The comparison file is derived: without it, the last levels come back from the history.
        unlink($state . '/logs/status_history.last');
        assertSame(0, $history->record([$result('tests', 'none'), $result('keys', 'todo')], '2026-12-01T00:04:00Z'));
    }

    public function testAConcurrentRunSkipsInsteadOfAppendingTheSameChangeTwice(): void
    {
        $state = sys_get_temp_dir() . '/cockpit-history-' . bin2hex(random_bytes(6));
        $history = new StatusHistory($state);
        $history->record([new StatusResult('tests', 'site', 'none', 'v', '', 'none')], '2026-12-01T00:00:00Z');

        $held = fopen($state . '/logs/status_history.last', 'c+');
        flock($held, LOCK_EX);
        try {
            assertSame(0, $history->record([new StatusResult('tests', 'site', 'warning', 'v', '', 'none')], '2026-12-01T00:01:00Z'));
        } finally {
            flock($held, LOCK_UN);
            fclose($held);
        }
        assertSame(1, $history->record([new StatusResult('tests', 'site', 'warning', 'v', '', 'none')], '2026-12-01T00:02:00Z'));
        assertSame(2, count($history->entries()));
    }

    /** @return array{0:string,1:string} */
    private function levelAndValue(StatusResult $result): array
    {
        return [$result->level, $result->value];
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
