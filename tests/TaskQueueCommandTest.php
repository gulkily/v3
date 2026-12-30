<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\TaskQueue\TaskQueueDatabaseConfig;
use ForumRewrite\Scoring\FastScoreContextFactory;
use ForumRewrite\Scoring\SqliteFastScoreStore;

final class TaskQueueCommandTest
{
    public function testDefaultQueuePathIsPrivateProjectState(): void
    {
        assertSame(
            '/tmp/forum/state/private/internal_tasks.sqlite3',
            TaskQueueDatabaseConfig::path('/tmp/forum', '')
        );
    }

    public function testWorkerOnAFreshInstanceRunsCleanlyBeforeTheFirstPageRequest(): void
    {
        // `./v3 start` runs the worker right away; the repository and read model only appear
        // with the first page request. The run must succeed without logging errors or files.
        $root = sys_get_temp_dir() . '/task-queue-fresh-' . bin2hex(random_bytes(6));
        $command = sprintf(
            'FORUM_REPOSITORY_ROOT=%s FORUM_DATABASE_PATH=%s FORUM_STATIC_HTML_ROOT=%s %s %s run --limit=1 --queue-database-path=%s --error-log=%s 2>&1',
            escapeshellarg($root . '/state/local_repository'),
            escapeshellarg($root . '/state/cache/index.sqlite3'),
            escapeshellarg($root . '/state/static_html'),
            escapeshellarg(PHP_BINARY),
            escapeshellarg(dirname(__DIR__) . '/scripts/task_queue.php'),
            escapeshellarg($root . '/state/private/tasks.sqlite3'),
            escapeshellarg($root . '/errors.log'),
        );
        exec($command, $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
        assertStringContains('Task queue run complete', implode("\n", $output));
        assertTrue(!is_file($root . '/errors.log'), (string) @file_get_contents($root . '/errors.log'));
        assertTrue(!file_exists($root . '/state/cache/index.sqlite3'), 'the worker must not create an empty read model');
        assertTrue(!file_exists($root . '/state/local_repository'), 'the worker must not create the repository');
        $pdo = new PDO('sqlite:' . $root . '/state/private/tasks.sqlite3');
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        assertSame('fresh', (new \ForumRewrite\TaskQueue\SqliteTaskQueueStore($pdo))->executorHeartbeatStatus()['status']);
    }

    public function testRootUsageShowsTaskQueueCommands(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runCommand(dirname(__DIR__), './v3');

        assertSame(1, $exitCode);
        assertStringContains('./v3 task-queue enqueue-rebuild', $stdout);
        assertStringContains('./v3 task-queue enqueue-fast-score', $stdout);
        assertStringContains('./v3 task-queue enqueue-offline-snapshot', $stdout);
        assertStringContains('./v3 task-queue reset-recovery', $stdout);
        assertStringContains('./v3 task-queue run', $stdout);
        assertStringContains('./v3 task-queue status', $stdout);
        assertStringContains('./v3 task-queue cron', $stdout);
        assertSame('', $stderr);
    }

    public function testTaskQueueCommandsEnqueueInspectAndDryRun(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-task-queue-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $progressQueuePath = sys_get_temp_dir() . '/forum-task-queue-progress-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            [$firstCode, $firstOutput, $firstError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue enqueue-rebuild --queue-database-path=' . escapeshellarg($queuePath)
            );
            [$secondCode, $secondOutput, $secondError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue enqueue-rebuild --queue-database-path=' . escapeshellarg($queuePath)
            );
            [$statusCode, $statusOutput, $statusError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue status --queue-database-path=' . escapeshellarg($queuePath)
            );
            [$dryRunCode, $dryRunOutput, $dryRunError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue run --dry-run --queue-database-path=' . escapeshellarg($queuePath)
            );
            $progressPdo = new PDO('sqlite:' . $progressQueuePath);
            new \ForumRewrite\TaskQueue\SqliteTaskQueueStore($progressPdo);
            $progressPdo->exec(
                "INSERT INTO internal_tasks (type, deduplication_key, status, attempts, max_attempts, requested_at)
                 VALUES ('unknown', 'progress-task', 'queued', 0, 1, '2026-01-01T00:00:00+00:00')"
            );
            [$runCode, $runOutput, $runError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue run --queue-database-path=' . escapeshellarg($progressQueuePath)
            );
        } finally {
            @unlink($queuePath);
            @unlink($progressQueuePath);
        }

        assertSame(0, $firstCode);
        assertStringContains('Task enqueued: id=', $firstOutput);
        assertSame('', $firstError);
        assertSame(0, $secondCode);
        assertStringContains('Task already outstanding: id=', $secondOutput);
        assertSame('', $secondError);
        assertSame(0, $statusCode);
        assertStringContains('Queued: 1, running: 0, completed: 0, failed: 0', $statusOutput);
        assertStringContains('Executor: not_observed (last completed: none)', $statusOutput);
        assertSame('', $statusError);
        assertSame(0, $dryRunCode);
        assertStringContains('Task queue dry run', $dryRunOutput);
        assertStringContains('Queued tasks: 1', $dryRunOutput);
        assertStringContains('Fastmod provider-call limit: 25', $dryRunOutput);
        assertStringContains('Fastmod examined-work limit: 250', $dryRunOutput);
        assertSame('', $dryRunError);
        assertSame(0, $runCode);
        assertStringContains('Task queue worker starting', $runOutput);
        assertStringContains('Starting task id=', $runOutput);
        assertStringContains('Finished task id=', $runOutput);
        assertStringContains('Queue after:', $runOutput);
        assertStringContains('Elapsed:', $runOutput);
        assertSame('', $runError);
    }

    public function testTaskQueueCronReferenceUsesWorkerCommand(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runCommand(
            dirname(__DIR__),
            './v3 task-queue cron --log=/tmp/forum-task-queue-test.log'
        );

        assertSame(0, $exitCode);
        assertStringContains('Task queue cron reference', $stdout);
        assertStringContains('Site settings: ' . \ForumRewrite\Support\PrivateConfig::path(dirname(__DIR__)), $stdout);
        assertStringContains('php scripts/task_queue.php run --quiet --limit=1', $stdout);
        assertStringNotContains('enqueue-offline-snapshot', $stdout);
        assertStringContains('/tmp/forum-task-queue-test.log', $stdout);
        assertSame('', $stderr);
    }

    public function testBareCronIsTheTaskQueueCronReferenceAndPointsAtHighTraffic(): void
    {
        $root = dirname(__DIR__);
        [$aliasExit, $aliasStdout, $aliasStderr] = $this->runCommand($root, './v3 cron --log=/tmp/forum-task-queue-test.log');
        [, $fullStdout] = $this->runCommand($root, './v3 task-queue cron --log=/tmp/forum-task-queue-test.log');

        assertSame(0, $aliasExit);
        assertSame($fullStdout, $aliasStdout);
        assertStringContains('./v3 high-traffic cron /path/to/access.log', $aliasStderr);

        [$badExit, , $badStderr] = $this->runCommand($root, './v3 cron --bogus');
        assertSame(1, $badExit);
        assertStringContains('Unknown option: --bogus', $badStderr);
        assertStringNotContains('Static Page Serving', $badStderr);
    }

    public function testStaticPageServingAliasPreservesExistingCronContract(): void
    {
        $root = dirname(__DIR__);
        $legacy = $this->runCommand($root, './v3 high-traffic cron /tmp/access.log --json');
        $named = $this->runCommand($root, './v3 static-page-serving cron /tmp/access.log --json');
        assertSame(0, $named[0]);
        assertSame($legacy, $named);
        [$exit, $help] = $this->runCommand($root, './v3 static-page-serving --help');
        assertSame(0, $exit);
        assertStringContains('Static Page Serving', $help);
        assertStringContains('./v3 high-traffic', $help);
    }

    public function testUnknownCommandSuggestsTheGroupsThatHaveItAsASubcommand(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runCommand(dirname(__DIR__), './v3 run');

        assertSame(1, $exitCode);
        assertSame('', $stdout);
        assertStringContains('Unknown command: run', $stderr);
        assertStringContains('Did you mean:', $stderr);
        assertStringContains('./v3 task-queue run', $stderr);
        assertStringContains('./v3 high-traffic cron|run', $stderr);
        assertStringContains('./v3 static-page-serving cron|run', $stderr);
        assertStringNotContains('./v3 task-queue status', $stderr);

        [$noMatchExit, , $noMatchStderr] = $this->runCommand(dirname(__DIR__), './v3 no-such-thing');
        assertSame(1, $noMatchExit);
        assertStringContains('Unknown command: no-such-thing', $noMatchStderr);
        assertStringNotContains('Did you mean:', $noMatchStderr);
    }

    public function testUnknownCommandSuggestsCommandsByOtherWordAndByPartOfTheName(): void
    {
        // The report: ./v3 retract <thread-id> on the server, when delete-thread was wanted.
        [$exitCode, $stdout, $stderr] = $this->runCommand(dirname(__DIR__), './v3 retract thread-20261119204718-feb832b1');

        assertSame(1, $exitCode);
        assertSame('', $stdout);
        assertStringContains('Unknown command: retract', $stderr);
        assertStringContains('Did you mean:', $stderr);
        assertStringContains('./v3 delete-thread <thread-id>', $stderr);
        assertStringContains('./v3 delete-record <record_path_or_id>', $stderr);
        // The other word comes before the name match.
        assertTrue(strpos($stderr, './v3 delete-thread') < strpos($stderr, './v3 retraction-sweep'));

        foreach (['remove', 'rm', 'delete'] as $word) {
            [$wordExit, , $wordStderr] = $this->runCommand(dirname(__DIR__), './v3 ' . $word);
            assertSame(1, $wordExit);
            assertStringContains('./v3 delete-thread <thread-id>', $wordStderr);
            assertSame(1, substr_count($wordStderr, './v3 delete-thread <thread-id>'));
        }

        // Part of a command name; the examples under the command list are not repeated.
        [, , $importStderr] = $this->runCommand(dirname(__DIR__), './v3 import');
        assertStringContains('./v3 import-repository <archive.tar.gz>', $importStderr);
        assertStringContains('./v3 import-instance <name|hostname|url>', $importStderr);
        assertStringNotContains('https://forum.example', $importStderr);

        [, , $serveStderr] = $this->runCommand(dirname(__DIR__), './v3 serve');
        assertStringContains('./v3 start ', $serveStderr);
    }

    public function testTaskQueueCronReferenceDefaultsItsLogToPrivateApplicationState(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runCommand(dirname(__DIR__), './v3 task-queue cron');

        assertSame(0, $exitCode);
        assertStringContains('/state/private/task_queue_cron.log', $stdout);
        assertSame('', $stderr);
    }

    public function testQuietEmptyWorkerRunRecordsExecutorHistory(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-task-queue-history-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            [$exitCode, $stdout, $stderr] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue run --quiet --queue-database-path=' . escapeshellarg($queuePath)
                . ' --repository-root=' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1')
                . ' --database-path=' . escapeshellarg($queuePath . '.empty-read.sqlite3'),
            );
            $runs = (new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new \PDO('sqlite:' . $queuePath)))->recentExecutorRuns(1);
        } finally {
            @unlink($queuePath);
        }

        assertSame(0, $exitCode);
        assertSame('', $stdout);
        assertSame('', $stderr);
        assertSame(1, count($runs));
        assertSame('completed', $runs[0]['status']);
        assertSame(0, $runs[0]['summary']['claimed']);
        assertSame([], $runs[0]['task_outcomes']);
    }

    public function testCheckReadModelQueuesARebuildOnlyForAnOldSchema(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-task-queue-check-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $databasePath = sys_get_temp_dir() . '/forum-task-queue-check-model-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $repository = __DIR__ . '/fixtures/parity_minimal_v1';
        // No real worker: this checks the queueing, not the rebuild.
        $command = 'FORUM_TASK_QUEUE_AUTO_START=false ./v3 task-queue check-read-model --queue-database-path=' . escapeshellarg($queuePath)
            . ' --database-path=' . escapeshellarg($databasePath);
        try {
            (new \ForumRewrite\ReadModel\ReadModelBuilder($repository, $databasePath, new \ForumRewrite\Canonical\CanonicalRecordRepository($repository)))->rebuild();
            [$currentCode, $currentOutput] = $this->runCommand(dirname(__DIR__), $command);
            (new \PDO('sqlite:' . $databasePath))->exec("UPDATE metadata SET value = '1' WHERE key = 'schema_version'");
            [$oldCode, $oldOutput] = $this->runCommand(dirname(__DIR__), $command);
            [, $againOutput] = $this->runCommand(dirname(__DIR__), $command);
            $store = new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new \PDO('sqlite:' . $queuePath));
            $counts = $store->counts();
        } finally {
            @unlink($queuePath);
            @unlink($databasePath);
        }

        assertSame(0, $currentCode);
        assertStringContains('Read model: current', $currentOutput);
        assertSame(0, $oldCode);
        assertStringContains('Read model: queued a rebuild for the new schema', $oldOutput);
        assertStringContains('Read model: queued', $againOutput);
        assertSame(1, $counts['queued']);
    }

    public function testRebuildWorkerRecordsPrivateProgressCheckpoints(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-task-queue-progress-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $databasePath = sys_get_temp_dir() . '/forum-task-queue-read-model-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            [$enqueueCode] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue enqueue-rebuild --queue-database-path=' . escapeshellarg($queuePath),
            );
            [$runCode, $runOutput, $runError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue run --queue-database-path=' . escapeshellarg($queuePath)
                . ' --repository-root=' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1')
                . ' --database-path=' . escapeshellarg($databasePath),
            );
            $store = new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new \PDO('sqlite:' . $queuePath));
            [$statusCode, $statusOutput] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue status --queue-database-path=' . escapeshellarg($queuePath),
            );
        } finally {
            @unlink($queuePath);
            @unlink($databasePath);
        }

        assertSame(0, $enqueueCode);
        assertSame(0, $runCode);
        assertSame('', $runError);
        assertStringContains('Read model: index posts', $runOutput);
        assertTrue(count($store->recentTaskProgress()) > 0);
        assertSame(0, $statusCode);
        assertStringContains('progress=Read model:', $statusOutput);
    }

    public function testTaskQueueRecoveryResetCommandIsOperatorControlled(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-task-queue-reset-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            $store = new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new \PDO('sqlite:' . $queuePath));
            $request = $store->requestAutomaticRebuild(\ForumRewrite\TaskQueue\SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, 1);
            $claimed = $store->claimNext()[0];
            $store->markFailed($claimed['id'], 'test_failure', 'Test failure.', true);

            [$exitCode, $stdout, $stderr] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue reset-recovery --queue-database-path=' . escapeshellarg($queuePath),
            );
        } finally {
            @unlink($queuePath);
        }

        assertSame(true, $request['task'] !== null);
        assertSame(0, $exitCode);
        assertStringContains('Automatic rebuild recovery reset.', $stdout);
        assertSame('', $stderr);
    }

    public function testTaskQueueUnknownOptionsShowUsageWithoutAPhpStackTrace(): void
    {
        foreach (['--test', '--unknown'] as $option) {
            [$exitCode, $stdout, $stderr] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue run ' . $option,
            );

            assertSame(1, $exitCode);
            assertSame('', $stdout);
            assertStringContains('Error: Unknown option: ' . $option, $stderr);
            assertStringContains('php scripts/task_queue.php run', $stderr);
            assertStringNotContains('Stack trace:', $stderr);
        }
    }

    public function testTaskQueueFastScoreEnqueueCoalesces(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-fast-score-queue-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            [$firstCode, $firstOutput, $firstError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue enqueue-fast-score --queue-database-path=' . escapeshellarg($queuePath)
            );
            [$secondCode, $secondOutput, $secondError] = $this->runCommand(
                dirname(__DIR__),
                './v3 task-queue enqueue-fast-score --queue-database-path=' . escapeshellarg($queuePath)
            );
        } finally {
            @unlink($queuePath);
        }

        assertSame(0, $firstCode);
        assertStringContains('Task enqueued: id=', $firstOutput);
        assertSame('', $firstError);
        assertSame(0, $secondCode);
        assertStringContains('Task already outstanding: id=', $secondOutput);
        assertSame('', $secondError);
    }

    public function testTaskQueuePublishesEnqueuedOfflineSnapshot(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $base = sys_get_temp_dir() . '/forum-task-queue-offline-snapshot-' . $suffix;
        $repositoryRoot = $base . '/repository';
        $databasePath = $base . '/read-model.sqlite3';
        $staticHtmlRoot = $base . '/static_html';
        $queuePath = $base . '/internal_tasks.sqlite3';
        mkdir($repositoryRoot . '/records', 0700, true);
        $this->createOfflineSnapshotSource($databasePath);
        try {
            $arguments = ' --repository-root=' . escapeshellarg($repositoryRoot)
                . ' --database-path=' . escapeshellarg($databasePath)
                . ' --static-html-root=' . escapeshellarg($staticHtmlRoot)
                . ' --queue-database-path=' . escapeshellarg($queuePath);
            [$enqueueCode, $enqueueOutput, $enqueueError] = $this->runCommand(
                dirname(__DIR__),
                'FORUM_APPROVED_MEMBERS_ONLY=false ./v3 task-queue enqueue-offline-snapshot' . $arguments,
            );
            [$runCode, $runOutput, $runError] = $this->runCommand(
                dirname(__DIR__),
                'FORUM_APPROVED_MEMBERS_ONLY=false ./v3 task-queue run' . $arguments,
            );
            $published = is_file($staticHtmlRoot . '/offline/snapshot.sqlite3');
        } finally {
            $this->removeTree($base);
        }

        assertSame(0, $enqueueCode);
        assertStringContains('Task enqueued: id=', $enqueueOutput);
        assertSame('', $enqueueError);
        assertSame(0, $runCode);
        assertStringContains('Finished task id=', $runOutput);
        assertSame('', $runError);
        assertTrue($published);
    }

    public function testFastScoreWorkerCapturesRepositoryForFeatureFlagEvaluation(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-fast-score-worker-queue-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $readPath = sys_get_temp_dir() . '/forum-fast-score-worker-read-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $scorePath = sys_get_temp_dir() . '/forum-fast-score-worker-score-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $secretsPath = tempnam(sys_get_temp_dir(), 'forum-fast-score-secrets-');
        $previousSecrets = getenv('FORUM_SECRETS_PATH');
        file_put_contents($secretsPath, "<?php return ['FAST_SCORING_ENABLED' => false, 'FAST_SCORING_DATABASE_PATH' => " . var_export($scorePath, true) . ", 'LLM_CONVERSATION_RECORDING_ENABLED' => false];\n");
        putenv('FORUM_SECRETS_PATH=' . $secretsPath);
        try {
            $read = new PDO('sqlite:' . $readPath);
            $read->exec('CREATE TABLE posts (post_id TEXT PRIMARY KEY, thread_id TEXT NOT NULL, parent_id TEXT NULL, subject TEXT NULL, body TEXT NOT NULL, sequence_number INTEGER NOT NULL)');
            $read->exec("INSERT INTO posts (post_id, thread_id, parent_id, subject, body, sequence_number) VALUES ('post-1', 'post-1', NULL, 'Subject', 'Body', 1)");
            $fetchPost = static function (string $postId) use ($read): ?array {
                $stmt = $read->prepare('SELECT post_id, thread_id, parent_id, subject, body FROM posts WHERE post_id = :post_id');
                $stmt->execute(['post_id' => $postId]);
                $post = $stmt->fetch(PDO::FETCH_ASSOC);
                return $post === false ? null : $post;
            };
            $context = (new FastScoreContextFactory($fetchPost))->forPost($fetchPost('post-1'));
            (new SqliteFastScoreStore(new PDO('sqlite:' . $scorePath)))->enqueueWork('post-1', (string) $context['content_hash'], \ForumRewrite\Scoring\FastScoringRubricRevision::fromConfig(\ForumRewrite\Scoring\FastScoringConfig::fromPrivateConfig([]), dirname(__DIR__)));
            (new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath)))->enqueue(\ForumRewrite\TaskQueue\SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score-sweep');
            [$code, $stdout, $stderr] = $this->runCommand(dirname(__DIR__), './v3 task-queue run --verbose --score-limit=3 --work-limit=7 --queue-database-path=' . escapeshellarg($queuePath) . ' --database-path=' . escapeshellarg($readPath) . ' --repository-root=' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'));
        } finally {
            $previousSecrets === false ? putenv('FORUM_SECRETS_PATH') : putenv('FORUM_SECRETS_PATH=' . $previousSecrets);
            @unlink($queuePath);
            @unlink($readPath);
            @unlink($scorePath);
            @unlink($secretsPath);
        }

        assertSame(0, $code);
        assertStringContains('Fastmod provider-call limit: 3', $stdout);
        assertStringContains('Fastmod examined-work limit: 7', $stdout);
        assertStringContains('Fastmod progress: examined=1/7 post=post-1 status=disabled', $stdout);
        assertStringContains('Fastmod sweep: examined=1 processed=1 provider_calls=0', $stdout);
        assertSame('', $stderr);
    }

    /**
     * @return array{0:int, 1:string, 2:string}
     */
    private function runCommand(string $cwd, string $command): array
    {
        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptor, $pipes, $cwd);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to run command.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $stdout, (string) $stderr];
    }

    private function createOfflineSnapshotSource(string $path): void
    {
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('CREATE TABLE threads (root_post_id TEXT PRIMARY KEY, root_post_created_at TEXT, last_activity_at TEXT, subject TEXT, body_preview TEXT, board_tags_json TEXT, thread_labels_json TEXT, score_total INTEGER)');
        $pdo->exec('CREATE TABLE posts (post_id TEXT PRIMARY KEY, created_at TEXT, thread_id TEXT, parent_id TEXT, subject TEXT, body TEXT, board_tags_json TEXT, thread_type TEXT, author_identity_id TEXT, author_label TEXT, author_profile_slug TEXT, sequence_number INTEGER, is_hidden INTEGER)');
        $pdo->exec('CREATE TABLE profiles (identity_id TEXT PRIMARY KEY, signer_fingerprint TEXT, public_key TEXT, is_approved INTEGER)');
        $pdo->exec("INSERT INTO threads (root_post_id, root_post_created_at, last_activity_at, subject, body_preview, board_tags_json, thread_labels_json, score_total) VALUES ('root', '2026-01-01T00:00:00Z', '2026-01-01T00:00:00Z', 'Subject', 'Preview', '[]', '[]', 0)");
        $pdo->exec("INSERT INTO posts (post_id, created_at, thread_id, parent_id, subject, body, board_tags_json, thread_type, author_identity_id, author_label, author_profile_slug, sequence_number, is_hidden) VALUES ('root', '2026-01-01T00:00:00Z', 'root', NULL, 'Subject', 'Body', '[]', NULL, NULL, 'Author', NULL, 1, 0)");
        // The read model has post_score_total; public listings hide negative scores (ScoreVisibility).
        $pdo->exec('ALTER TABLE posts ADD COLUMN post_score_total INTEGER NOT NULL DEFAULT 0');
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $entryPath = $path . '/' . $entry;
            is_dir($entryPath) ? $this->removeTree($entryPath) : @unlink($entryPath);
        }
        @rmdir($path);
    }
}
