<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Cockpit\OperatorSnapshot;
use ForumRewrite\Cockpit\RebuildCheck;
use ForumRewrite\Cockpit\StatusResult;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelStaleMarker;
use ForumRewrite\ReadModel\RebuildLog;
use ForumRewrite\Support\BlockLog;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\LocalRepositoryBootstrap;
use ForumRewrite\Support\RequestTiming;

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($message !== '' ? $message . ': ' : '') . 'Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

if (!function_exists('assertTrue')) {
    function assertTrue(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new RuntimeException($message !== '' ? $message : 'Failed asserting that condition is true.');
        }
    }
}

/** Page timing cycle (docs/plans/page_timing/page_timing_one_shot.md). */
final class PageTimingTest
{
    public function testHtmlResponseGetsServerTimingWithStepsAndTotal(): void
    {
        $root = self::temporaryRoot();
        RequestTiming::start($root, ['REQUEST_TIME_FLOAT' => microtime(true) - 0.005, 'REQUEST_URI' => '/threads/?x=1'], false, false);
        RequestTiming::enable(true);
        RequestTiming::measure('sessions', static fn () => usleep(1000));
        RequestTiming::add('read_model_check', 2.0);

        $line = RequestTiming::beforeHeaders(['Content-Type: text/html; charset=utf-8']);

        assertTrue($line !== null && str_starts_with($line, 'Server-Timing: php_startup;dur='), (string) $line);
        assertTrue(str_contains((string) $line, ', sessions;dur='), (string) $line);
        assertTrue(str_contains((string) $line, ', read_model_check;dur=2.0, total;dur='), (string) $line);
        RequestTiming::reset();
    }

    public function testLiveRecentPageKeepsItsHtmlWithTimingEnabled(): void
    {
        $root = self::temporaryRoot();
        LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__), $root . '/repository');
        (new ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new CanonicalRecordRepository($root . '/repository')))->rebuild();
        try {
            foreach ([false, true] as $enabled) {
                RequestTiming::start($root, ['REQUEST_URI' => '/recent/'], false, false);
                RequestTiming::enable($enabled);
                $app = new Application(dirname(__DIR__), $root . '/repository', $root . '/read.sqlite3');
                ob_start();
                try {
                    $app->handle('GET', '/recent/');
                    $html[(int) $enabled] = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                $line = RequestTiming::beforeHeaders(['Content-Type: text/html']);
                if (!$enabled) assertSame(null, $line);
            }
            assertTrue($html[0] === $html[1] && str_contains($html[1], '</head>'));
            assertTrue(!str_contains((string) $line, 'fastmod_tags'), (string) $line);
            foreach (['tpl_page', 'tpl_layout', 'template', 'db_open'] as $name) {
                assertTrue(str_contains((string) $line, $name . ';dur='), (string) $line);
            }
        } finally {
            RequestTiming::reset();
        }
    }

    public function testOnlyHtmlWithoutItsOwnTimingAndOnlyWhenEnabled(): void
    {
        $root = self::temporaryRoot();
        RequestTiming::start($root, [], false, false);
        assertSame(null, RequestTiming::beforeHeaders(['Content-Type: text/html']), 'off until the flag turns it on');
        RequestTiming::enable(true);
        assertSame(null, RequestTiming::beforeHeaders(['Content-Type: application/json']));
        assertSame(null, RequestTiming::beforeHeaders(['Content-Type: text/html', 'Server-Timing: commit;dur=3.0']), 'a write endpoint keeps its own');
        RequestTiming::reset();
        RequestTiming::enable(true);
        assertSame(null, RequestTiming::beforeHeaders(['Content-Type: text/html']), 'never started: nothing to report');
    }

    public function testFormatterIsSharedWithTheWriteEndpoints(): void
    {
        assertSame('a_b;dur=1.2, total;dur=3.0', RequestTiming::headerValue(['a_b' => 1.24, 'Bad-Name' => 4, 'c' => 'x', 'total' => 3]));
        assertSame(null, RequestTiming::headerValue(['Bad' => 1]));
    }

    public function testSlowResponsesAreLoggedAndFastOnesAreNot(): void
    {
        $root = self::temporaryRoot();
        RequestTiming::start($root, ['REQUEST_URI' => '/recent/?page=2', 'REQUEST_METHOD' => 'GET'], true, false);
        RequestTiming::enable(true);
        RequestTiming::beforeHeaders(['Content-Type: text/html']);
        RequestTiming::afterResponse(200);
        assertSame([], RequestTiming::slowPages($root));

        // Total is wall time, not the sum of steps: a request PHP received 1.5 s ago is slow.
        RequestTiming::start($root, ['REQUEST_URI' => '/recent/?page=2', 'REQUEST_METHOD' => 'GET', 'REQUEST_TIME_FLOAT' => microtime(true) - 1.5], true, false);
        RequestTiming::enable(true);
        RequestTiming::servedBy('high traffic');
        RequestTiming::add('hr_html', 15.0);
        RequestTiming::add('ht_render', 20.0);
        RequestTiming::beforeHeaders(['Content-Type: text/html']);
        RequestTiming::afterResponse(200);
        $pages = RequestTiming::slowPages($root);
        RequestTiming::reset();

        assertSame(1, count($pages));
        assertSame('/recent/', $pages[0]['Path'], 'no query string');
        assertSame('high traffic', $pages[0]['Served-By']);
        assertSame('yes', $pages[0]['Cookies']);
        assertSame('200', $pages[0]['Status']);
        assertTrue(str_starts_with($pages[0]['Steps'], 'php_startup 15') && str_contains($pages[0]['Steps'], ', hr_html 15, ht_render 20'), $pages[0]['Steps']);
        assertTrue((int) $pages[0]['Total-Ms'] >= 1500);
    }

    public function testBlockLogKeepsTheNewerHalfWhenFull(): void
    {
        $path = self::temporaryRoot() . '/log.txt';
        for ($i = 0; $i < 40; $i++) {
            assertTrue(BlockLog::append($path, ['N' => (string) $i, 'Pad' => str_repeat('x', 50)], 1000));
        }
        $newest = BlockLog::newest($path, 100);
        assertSame('39', $newest[0]['N']);
        assertTrue(count($newest) < 40, 'older entries were dropped');
        assertTrue(filesize($path) < 2000);
    }

    public function testRepeatedRequestsAreLoggedOncePerTenMinutes(): void
    {
        $log = new RebuildLog(self::temporaryRoot() . '/post_index.sqlite3');
        $marker = ['reason' => 'tagsets_refresh_failed', 'commit_sha' => 'abc123', 'message' => 'disk full'];
        assertTrue($log->requested('stale_marker', $marker, '/threads/', true, 'queued_showing_existing', 1000));
        assertTrue(!$log->requested('stale_marker', $marker, '/recent/', true, 'queued_showing_existing', 1300));
        assertTrue($log->requested('stale_marker', $marker, '/recent/', true, 'queued_showing_existing', 1000 + RebuildLog::REPEAT_SECONDS));

        $entries = $log->entries();
        assertSame(2, count($entries));
        assertSame('tagsets_refresh_failed', $entries[0]['Stale-Reason']);
        assertSame('disk full', $entries[0]['Stale-Message']);
        assertSame('/recent/', $entries[0]['Path']);
    }

    public function testUnplannedRebuildsLightTheCockpitForADay(): void
    {
        $log = new RebuildLog(self::temporaryRoot() . '/post_index.sqlite3');
        $now = 1_800_000_000;
        assertSame(StatusResult::NONE, self::rebuildCheck($log, $now)->level);

        $log->requested('schema_identity_mismatch', null, '/', true, 'queued_showing_update_page', $now - 60);
        $log->started('task_queue', '/x/post_index.sqlite3.candidate', true);
        assertSame(StatusResult::NONE, self::rebuildCheck($log, $now)->level, 'a deploy\'s schema rebuild is planned');

        $log->requested('repository_head_mismatch', null, '/threads/', false, 'in_request', $now - 30);
        $lit = self::rebuildCheck($log, $now);
        assertSame(StatusResult::CAUTION, $lit->level);
        assertSame('unplanned rebuild', $lit->value);
        assertTrue(str_contains($lit->reason, 'repository_head_mismatch'), $lit->reason);

        assertSame(StatusResult::NONE, self::rebuildCheck($log, $now + RebuildCheck::UNPLANNED_HOURS * 3600)->level, 'unlit after a day');
        assertTrue(RebuildLog::unplanned(['Event' => 'started', 'Reason' => 'write_refresh']));
        assertTrue(!RebuildLog::unplanned(['Event' => 'finished', 'Reason' => 'write_refresh']));
    }

    public function testAWriteFallbackIsLoggedAndCountedByReason(): void
    {
        $log = new RebuildLog(self::temporaryRoot() . '/post_index.sqlite3');
        assertSame(['builds' => [], 'fallbacks' => []], $log->countsByReason(0));

        $log->fallback('post update', 'not_current', 'stale marker present');
        $log->started('write_refresh', '/x/post_index.sqlite3', false);
        $log->finished('write_refresh', '/x/post_index.sqlite3', 1200.0);
        $log->fallback('post update', 'not_current', 'stale marker present');
        $log->started('write_refresh', '/x/post_index.sqlite3', false);
        $log->fallback('post reaction update', 'update_failed', "a long\nmessage");
        $log->started('task_queue', '/x/post_index.sqlite3.candidate', true);

        $entry = $log->entries(1)[0];
        assertSame(['started', 'task_queue'], [$entry['Event'], $entry['Reason']]);
        $fallback = $log->entries(2)[1];
        assertSame(['fallback', 'post reaction update', 'update_failed', 'a long message'], [$fallback['Event'], $fallback['Update'], $fallback['Cause'], $fallback['Reason']]);
        assertTrue(RebuildLog::unplanned($fallback));

        assertSame([
            'builds' => ['write_refresh' => 2, 'task_queue' => 1],
            'fallbacks' => ['post update · not current' => 2, 'post reaction update · update failed' => 1],
        ], $log->countsByReason(time() - 60));
        assertSame(['builds' => [], 'fallbacks' => []], $log->countsByReason(time() + 60), 'nothing newer than the cut');
    }

    public function testBuilderLogsStartAndFinish(): void
    {
        $root = self::temporaryRoot();
        LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__), $root . '/repository');
        (new ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new CanonicalRecordRepository($root . '/repository'), 'write_refresh'))->rebuild();

        $entries = (new RebuildLog($root . '/read.sqlite3'))->entries();
        assertSame(['finished', 'started'], [$entries[0]['Event'], $entries[1]['Event']]);
        assertSame('write_refresh', $entries[0]['Reason']);
        assertSame('read.sqlite3', $entries[0]['Target']);
        assertSame('command line or worker', $entries[0]['Ran-In']);
        assertTrue(ctype_digit($entries[0]['Duration-Ms']));
    }

    public function testStalePageRequestLogsWhyBeforeTheMarkerIsCleared(): void
    {
        $root = self::temporaryRoot();
        LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__), $root . '/repository');
        (new ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new CanonicalRecordRepository($root . '/repository')))->rebuild();
        (new ReadModelStaleMarker($root . '/read.sqlite3'))->mark(['reason' => 'tagsets_refresh_failed', 'commit_sha' => 'feed123', 'message' => 'locked']);

        // No worker: other tests can leave the emergency launch switch on in this process.
        $emergency = getenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        try {
            $application = new Application(dirname(__DIR__), $root . '/repository', $root . '/read.sqlite3');
            $ensure = new ReflectionMethod($application, 'ensureReadModel');
            $ensure->setAccessible(true);
            $ensure->invoke($application);
        } finally {
            if ($emergency !== false) {
                putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=' . $emergency);
            }
        }

        $entries = (new RebuildLog($root . '/read.sqlite3'))->entries();
        $requested = array_values(array_filter($entries, static fn (array $entry): bool => $entry['Event'] === 'requested'));
        assertSame(1, count($requested));
        assertSame('stale_marker', $requested[0]['Reason']);
        assertSame('tagsets_refresh_failed', $requested[0]['Stale-Reason']);
        assertSame('feed123', $requested[0]['Stale-Commit']);
        assertSame('locked', $requested[0]['Stale-Message']);
        // The project's own task queue is shared with other tests, which can leave a fresh worker
        // heartbeat: then the rebuild is queued instead of run here.
        if ($requested[0]['Chosen'] === 'in_request') {
            assertTrue(!(new ReadModelStaleMarker($root . '/read.sqlite3'))->exists(), 'the in-request rebuild cleared the marker');
            assertSame('finished', $entries[0]['Event']);
        } else {
            assertSame('queued_showing_existing', $requested[0]['Chosen']);
            assertSame('available', $requested[0]['Worker']);
        }
    }

    public function testFlagIsOnByDefaultAndOperatorsCanTurnItOff(): void
    {
        $definition = (new FeatureFlagRegistry())->get(FeatureFlagRegistry::PAGE_TIMING_ENABLED);
        assertTrue($definition !== null);
        assertTrue($definition->defaultValue, 'default on');
        assertTrue($definition->siteMutable, 'operators can turn it off');
        assertSame('EXPERIENCE', $definition->groupKey());
    }

    private static function rebuildCheck(RebuildLog $log, int $now): StatusResult
    {
        $snapshot = new OperatorSnapshot(static fn (): array => [
            'read_model' => ['status' => 'ready', 'rebuilt_at' => '2026-12-01T00:00:00Z', 'stale_marker' => 'absent', 'stale_reason' => 'none'],
            'task_queue' => ['rebuild_task_status' => 'absent'],
        ]);

        return (new RebuildCheck($snapshot, $log, $now))->run();
    }

    private static function temporaryRoot(): string
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-page-timing-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);

        return $root;
    }
}
