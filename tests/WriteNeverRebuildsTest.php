<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/SignedPostIdentityTest.php';
require_once __DIR__ . '/Support/ReadModelSnapshot.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\PendingWriteUpdate;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelStaleMarker;
use ForumRewrite\ReadModel\RebuildLog;
use ForumRewrite\TaskQueue\ReadModelRebuildTaskHandler;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\Write\LocalWriteService;

/**
 * write_path Stage 3: a write never rebuilds a read model that pages are served from. It marks
 * the read model as waiting, asks for a worker and returns; the worker catches up from the
 * commits' files and builds again only when it cannot map them.
 */
final class WriteNeverRebuildsTest
{
    public function testWritesThatCannotUpdateReturnPendingAndTheWorkerCatchesUpWithoutABuild(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            $key = SignedPostIdentityTest::helper('createSigningKey', 'pending-liker');
            $identity = (new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root)))->linkIdentity(['public_key' => $key['public_key']])['identity_id'];
            SignedPostIdentityTest::helper('deleteTree', $key['home']);
            $asked = 0;
            $writer = $this->writerThatCannotUpdate($root, $db, $artifacts, function () use (&$asked): void { $asked++; });
            $builds = $this->events($db, 'started');

            $thread = $writer->createThread(['board_tags' => 'general', 'subject' => 'Waiting thread', 'body' => 'Body']);
            $reply = $writer->createReply(['thread_id' => $thread['thread_id'], 'parent_id' => $thread['thread_id'], 'board_tags' => 'general', 'body' => "Waiting reply\n#answered\n"]);
            $like = $writer->applyThreadTag(['thread_id' => $thread['thread_id'], 'tag' => 'like', 'author_identity_id' => $identity]);
            $flag = $writer->applyPostTag(['post_id' => $reply['post_id'], 'tag' => 'like', 'author_identity_id' => $identity]);
            $setting = $writer->setFeatureFlag(['key' => 'FORUM_APP_VERSION_NOTIFICATION', 'value' => 'false']);

            foreach (['thread' => $thread, 'reply' => $reply, 'thread tag' => $like, 'post tag' => $flag, 'setting' => $setting] as $name => $result) {
                assertSame('pending', $result['read_model_update'] ?? null, $name);
                assertSame([], array_values(array_filter(array_keys($result['timings'] ?? []), static fn (string $key): bool => str_starts_with($key, 'read_model_rebuild'))), $name);
            }
            assertSame(true, $asked >= 5, 'each write asked for a worker');
            assertSame($builds, $this->events($db, 'started'), 'no write built the read model');

            // Each write first caught up the one before it, so the marker names the last one.
            $marker = (new ReadModelStaleMarker($db))->read();
            assertSame([PendingWriteUpdate::REASON, 'feature flag update', 'not_current', 'yes', $setting['commit_sha']],
                [$marker['reason'], $marker['update'], $marker['cause'], $marker['catch_up'], $marker['commit_sha']]);
            assertSame(4, $this->events($db, 'caught_up'));

            // A page saved while the read model was behind is cleared once it has caught up.
            @mkdir($artifacts . '/threads', 0777, true);
            file_put_contents($artifacts . '/threads/saved.html', 'saved before the catch-up');
            $messages = [];
            (new ReadModelRebuildTaskHandler($root, $db, null, static function (int $taskId, string $message) use (&$messages): void { $messages[] = $message; }))(1);

            assertSame(true, in_array('Read model: caught up; no rebuild needed', $messages, true), implode("\n", $messages));
            assertSame($builds, $this->events($db, 'started'), 'the worker did not build either');
            assertSame(5, $this->events($db, 'caught_up'));
            assertSame(false, (new ReadModelStaleMarker($db))->exists());
            assertSame(false, is_file($artifacts . '/threads/saved.html'));
            $this->assertEqualsAFreshBuild($root, $db);
        });
    }

    public function testTheNextWriteCatchesUpFirstAndUpdatesInPlace(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            $thread = $this->writerThatCannotUpdate($root, $db, $artifacts)->createThread(['board_tags' => 'general', 'subject' => 'Left behind', 'body' => 'Body']);
            $builds = $this->events($db, 'started');
            @mkdir($artifacts . '/threads', 0777, true);
            file_put_contents($artifacts . '/threads/saved.html', 'saved before the catch-up');

            $result = (new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root)))
                ->createReply(['thread_id' => $thread['thread_id'], 'parent_id' => $thread['thread_id'], 'board_tags' => 'general', 'body' => 'Second write']);

            assertSame(false, isset($result['read_model_update']));
            assertSame(true, isset($result['timings']['read_model_incremental_update']));
            assertSame(false, (new ReadModelStaleMarker($db))->exists());
            assertSame(false, is_file($artifacts . '/threads/saved.html'), 'pages saved while it was behind are cleared');
            assertSame(1, $this->events($db, 'caught_up'));
            assertSame($builds, $this->events($db, 'started'));
            $this->assertEqualsAFreshBuild($root, $db);
        });
    }

    public function testAChangeWithNoCatchUpIsTriedOnceThenBuiltByTheWorker(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            $writer = $this->writerThatCannotUpdate($root, $db, $artifacts);
            $writer->createThread(['board_tags' => 'general', 'subject' => 'Left behind', 'body' => 'Body']);
            // A commit no catch-up can map lands too, as after an operator's own git commit.
            file_put_contents($root . '/records/unknown-kind.txt', "x\n");
            exec('cd ' . escapeshellarg($root) . ' && git add records/unknown-kind.txt && git commit -qm "Unmapped change" 2>&1');
            $builds = $this->events($db, 'started');

            $normal = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            $first = $normal->createReply(['thread_id' => 'root-001', 'parent_id' => 'root-001', 'board_tags' => 'general', 'body' => 'After the unmapped change']);
            $second = $normal->createReply(['thread_id' => 'root-001', 'parent_id' => 'root-001', 'board_tags' => 'general', 'body' => 'And one more']);

            assertSame(['pending', 'pending'], [$first['read_model_update'], $second['read_model_update']]);
            assertSame('no', (new ReadModelStaleMarker($db))->read()['catch_up']);
            assertSame(1, $this->events($db, 'catch_up_failed'), 'the catch-up is not tried again by every write');
            assertSame($builds, $this->events($db, 'started'), 'no write built the read model');

            (new ReadModelRebuildTaskHandler($root, $db))(1);

            assertSame($builds + 1, $this->events($db, 'started'), 'the worker built it once');
            assertSame(false, (new ReadModelStaleMarker($db))->exists());
            $this->assertEqualsAFreshBuild($root, $db);
        });
    }

    public function testTheMarkerKeepsTheFirstCauseAndCollectsLaterWrites(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            $pending = new PendingWriteUpdate($root, $db);
            $pending->mark('post update', 'update_failed', 'first reason', str_repeat('a', 40), [$artifacts], 'thread-one');
            $pending->mark('post reaction update', 'not_current', 'stale marker present', str_repeat('b', 40), [$artifacts], 'thread-two');
            $pending->mark('post update', 'not_current', 'stale marker present', str_repeat('c', 40), [$artifacts], 'thread-one');

            $marker = (new ReadModelStaleMarker($db))->read();
            assertSame(['post update', 'update_failed', 'first reason', str_repeat('c', 40), '3', 'yes', 'thread-one thread-two', $artifacts],
                [$marker['update'], $marker['cause'], $marker['message'], $marker['commit_sha'], $marker['writes'], $marker['catch_up'], $marker['threads'], $marker['artifact_roots']]);

            // One write that cannot be caught up decides for all of them.
            $pending->mark('attribution cutoff update', 'no_targeted_path', 'cutoff', str_repeat('d', 40), [$artifacts], null, false);
            $pending->mark('post update', 'not_current', 'stale marker present', str_repeat('e', 40), [$artifacts]);
            assertSame('no', (new ReadModelStaleMarker($db))->read()['catch_up']);
            assertSame(false, $pending->catchUp());
        });
    }

    public function testAMarkerFromAnotherCauseIsLeftForAFullBuild(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            (new ReadModelStaleMarker($db))->mark(['reason' => 'write_refresh_failed', 'message' => 'from an older failure']);
            $builds = $this->events($db, 'started');

            $result = (new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root)))
                ->createThread(['board_tags' => 'general', 'subject' => 'While stale', 'body' => 'Body']);

            assertSame('pending', $result['read_model_update']);
            assertSame('write_refresh_failed', (new ReadModelStaleMarker($db))->read()['reason'], 'the older marker is kept');
            assertSame(false, (new PendingWriteUpdate($root, $db))->catchUp(), 'no catch-up for another marker');
            assertSame($builds, $this->events($db, 'started'));
        });
    }

    public function testWithNoReadModelAtAllTheWriteStillBuildsIt(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            unlink($db);
            @unlink(dirname($db) . '/' . RebuildLog::FILE);

            $result = (new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root)))
                ->createThread(['board_tags' => 'general', 'subject' => 'First write', 'body' => 'Body']);

            assertSame(false, isset($result['read_model_update']));
            assertSame(true, isset($result['timings']['read_model_rebuild']));
            assertSame(false, (new ReadModelStaleMarker($db))->exists());
            $fallback = array_values(array_filter((new RebuildLog($db))->entries(20), static fn (array $entry): bool => ($entry['Event'] ?? '') === 'fallback'))[0];
            assertSame(['post update', 'not_current', 'no read model', 'rebuilt_in_write'], [$fallback['Update'], $fallback['Cause'], $fallback['Reason'], $fallback['Then']]);
            $this->assertEqualsAFreshBuild($root, $db);
        });
    }

    public function testAnApiWriteOnAStaleReadModelQueuesOneRebuildAndSaysPending(): void
    {
        $this->withSite(function (string $root, string $db, string $artifacts): void {
            $queuePath = dirname($db) . '/queue.sqlite3';
            $previousQueuePath = getenv('FORUM_TASK_QUEUE_DATABASE_PATH');
            $previousLaunch = getenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
            putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $queuePath);
            putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
            $previousPost = $_POST;
            try {
                // A worker is running (cron), so requests queue instead of rebuilding.
                $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
                $run = $store->startExecutorRun();
                $store->completeExecutorRun($run['id'], ['recovered' => 0, 'claimed' => 0, 'completed' => 0, 'continued' => 0, 'retried' => 0, 'failed' => 0], []);
                (new PendingWriteUpdate($root, $db))->mark('post update', 'not_current', 'test', trim((string) shell_exec('cd ' . escapeshellarg($root) . ' && git rev-parse HEAD')), [$artifacts], null, false);
                clearstatcache(true, $db);
                $inode = fileinode($db);

                $_POST = ['board_tags' => 'general', 'subject' => 'Through the API', 'body' => 'Body'];
                ob_start();
                try {
                    (new Application(dirname(__DIR__), $root, $db, $artifacts))->handle('POST', '/api/create_thread');
                } finally {
                    $answer = (string) ob_get_clean();
                }

                assertStringContains("status=ok\n", $answer);
                assertStringContains("read_model_update=pending\n", $answer);
                clearstatcache(true, $db);
                assertSame($inode, fileinode($db), 'nothing rebuilt the read model');
                $queue = new PDO('sqlite:' . $queuePath);
                assertSame(1, (int) $queue->query("SELECT COUNT(*) FROM internal_tasks WHERE type = 'rebuild_read_model' AND status = 'queued'")->fetchColumn());
            } finally {
                $_POST = $previousPost;
                $previousQueuePath === false ? putenv('FORUM_TASK_QUEUE_DATABASE_PATH') : putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $previousQueuePath);
                $previousLaunch === false ? putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED') : putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=' . $previousLaunch);
            }
        });
    }

    /** A writer whose targeted updates are unavailable, and which must never build. */
    private function writerThatCannotUpdate(string $root, string $db, string $artifacts, ?callable $requestWorker = null): LocalWriteService
    {
        return new class($root, $db, $artifacts, new CanonicalRecordRepository($root), requestReadModelUpdate: $requestWorker) extends LocalWriteService {
            protected function canIncrementallyUpdateReadModel(): bool { return false; }
            protected function rebuildReadModel(): array { throw new LogicException('A write must not rebuild a readable read model.'); }
        };
    }

    private function events(string $db, string $event): int
    {
        return count(array_filter((new RebuildLog($db))->entries(200), static fn (array $entry): bool => ($entry['Event'] ?? '') === $event));
    }

    private function assertEqualsAFreshBuild(string $root, string $db): void
    {
        $fresh = dirname($db) . '/fresh-' . bin2hex(random_bytes(4)) . '.sqlite3';
        (new ReadModelBuilder($root, $fresh, new CanonicalRecordRepository($root)))->rebuild();
        assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($fresh), ReadModelSnapshot::take($db)));
        unlink($fresh);
    }

    /** @param callable(string, string, string): void $test repository, read model and saved pages of a built site */
    private function withSite(callable $test): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $log = tempnam(sys_get_temp_dir(), 'write-never-rebuilds-log-');
        $previousLog = ini_set('error_log', $log);
        try {
            (new ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();
            $test($root, $db, $artifacts);
        } finally {
            ini_set('error_log', $previousLog === false ? '' : $previousLog);
            @unlink($log);
            SignedPostIdentityTest::helper('deleteTree', $root);
        }
    }
}
