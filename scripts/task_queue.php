<?php

declare(strict_types=1);

// Run with ./v3 task-queue; all scripts: scripts/README.md.

require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\Llm\LlmExchangeDatabaseConfig;
use ForumRewrite\Llm\LlmExchangeRecorder;
use ForumRewrite\Agent\SqliteAgentReplyGenerationStore;
use ForumRewrite\Application;
use ForumRewrite\Offline\OfflineSnapshotPublisher;
use ForumRewrite\Scoring\FastScoreContextFactory;
use ForumRewrite\Scoring\FastScoreDatabaseConfig;
use ForumRewrite\Scoring\FastScoreSweepService;
use ForumRewrite\Scoring\FastScoreWorkflowFactory;
use ForumRewrite\Scoring\FastScoringConfig;
use ForumRewrite\Scoring\FastScoringRubricRevision;
use ForumRewrite\Scoring\SqliteFastScoreStore;
use ForumRewrite\Support\PrivateConfig;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\PresentationPathResolver;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\TaskQueue\ReadModelRebuildTaskHandler;
use ForumRewrite\TaskQueue\AgentReplyTask;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\TaskQueue\TaskQueueDatabaseConfig;
use ForumRewrite\TaskQueue\TaskQueueErrorLog;
use ForumRewrite\TaskQueue\TaskQueueWorker;

$projectRoot = dirname(__DIR__);
$command = $argv[1] ?? '';

if (in_array($command, ['-h', '--help'], true)) {
    printTaskQueueUsage(STDOUT);
    exit(0);
}

try {
    $options = parseTaskQueueOptions(array_slice($argv, 2));
    if (($options['help'] ?? false) === true) {
        printTaskQueueUsage(STDOUT);
        exit(0);
    }

    if (!in_array($command, ['enqueue-retraction-sweep', 'retry-agent-reply', 'enqueue-rebuild', 'check-read-model', 'enqueue-fast-score', 'enqueue-offline-snapshot', 'reset-recovery', 'run', 'status', 'cron', 'prebuild-candidate', 'prebuild-promote', 'prebuild-catchup'], true)) {
        throw new InvalidArgumentException('Unknown task-queue command: ' . ($command === '' ? '(none)' : $command));
    }

    $repositoryRoot = (string) ($options['repository-root'] ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: ($projectRoot . '/state/local_repository')));
    $databasePath = (string) ($options['database-path'] ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_DATABASE_PATH') ?: ($projectRoot . '/state/cache/post_index.sqlite3')));
    $usesInstancePaths = !isset($options['repository-root']) && !isset($options['database-path']);
    $profile = SiteProfileRegistry::active();
    $staticHtmlRoot = (string) ($options['static-html-root'] ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_STATIC_HTML_ROOT') ?: PresentationPathResolver::staticHtmlRoot($projectRoot, $profile)));
    if ($command === 'prebuild-candidate') {
        // Run by the code still serving, with the incoming commit's code (an exported copy): builds
        // that code's read model beside the live one and never promotes it. The copy has no
        // settings of its own, so both paths are required. Exit 3: content moved during the build.
        if (!isset($options['repository-root'], $options['database-path'])) {
            throw new InvalidArgumentException('prebuild-candidate needs --repository-root and --database-path.');
        }
        // A build overtaken by posts catches up (several passes) instead of building again; when
        // posts keep coming it names the kept file, for the switch to catch up under the lock.
        try {
            $candidate = (new \ForumRewrite\ReadModel\ReadModelCandidateBuilder($repositoryRoot, $databasePath, 'prebuild',
                static function (string $message): void { fwrite(STDOUT, $message . "\n"); }, true, true, true))->build();
        } catch (\ForumRewrite\ReadModel\ReadModelCandidateBehindHead $behind) {
            fwrite(STDOUT, 'Behind: ' . ($behind->candidatePath ?? 'new commits landed during the build') . "\n");
            exit(3);
        }
        fwrite(STDOUT, 'Candidate: ' . $candidate . "\n");
        exit(0);
    }

    if ($command === 'prebuild-catchup') {
        // Run by the serving code, with the incoming commit's code (an exported copy), usually
        // under the write lock just before the switch: brings the candidate to HEAD from the
        // files the new commits touched. Exit 4 with the reason when it can't; then build again.
        $candidate = (string) ($options['candidate'] ?? '');
        if ($candidate === '' || !isset($options['repository-root'], $options['database-path'])) {
            throw new InvalidArgumentException('prebuild-catchup needs --candidate, --repository-root and --database-path.');
        }
        $result = (new \ForumRewrite\ReadModel\ReadModelCatchUp($repositoryRoot,
            static function (string $message): void { fwrite(STDOUT, $message . "\n"); }))->catchUp($candidate);
        if (!$result->caughtUp) {
            fwrite(STDOUT, 'Fallback: ' . $result->reason . "\n");
            exit(4);
        }
        fwrite(STDOUT, 'Caught-Up: ' . $result->commits . ' commit' . ($result->commits === 1 ? '' : 's') . "\n");
        exit(0);
    }

    $queuePath = TaskQueueDatabaseConfig::path($projectRoot, isset($options['queue-database-path']) ? (string) $options['queue-database-path'] : null);
    $queueDirectory = dirname($queuePath);
    if (!is_dir($queueDirectory) && !mkdir($queueDirectory, 0777, true) && !is_dir($queueDirectory)) {
        throw new RuntimeException('Task queue directory is not writable.');
    }

    $pdo = new PDO('sqlite:' . $queuePath);
    $store = new SqliteTaskQueueStore($pdo);

    if ($command === 'prebuild-promote') {
        // Run by the incoming code once it is in place: swaps in the candidate its prebuild built,
        // then does what a finished rebuild does. --caller-holds-lock: the deploy holds the write
        // lock for the whole switch. Exit 3: content moved since the build.
        $candidate = (string) ($options['candidate'] ?? '');
        if ($candidate === '' || !isset($options['repository-root'], $options['database-path'])) {
            throw new InvalidArgumentException('prebuild-promote needs --candidate, --repository-root and --database-path.');
        }
        $promoter = new \ForumRewrite\ReadModel\ReadModelCandidatePromoter($repositoryRoot, $databasePath,
            static function (string $message): void { fwrite(STDOUT, $message . "\n"); });
        try {
            ($options['caller-holds-lock'] ?? false) === true ? $promoter->promoteWhileLocked($candidate) : $promoter->promote($candidate);
        } catch (\ForumRewrite\ReadModel\ReadModelCandidateBehindHead $behind) {
            fwrite(STDOUT, 'Behind: new commits landed since the build' . "\n");
            exit(3);
        }
        \ForumRewrite\ReadModel\ReadModelCandidateBuilder::remove($candidate);
        $instance = $repositoryRoot === (\ForumRewrite\Support\DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: ($projectRoot . '/state/local_repository'))
            && $databasePath === (\ForumRewrite\Support\DeploymentSettings::value('FORUM_DATABASE_PATH') ?: ($projectRoot . '/state/cache/post_index.sqlite3'));
        afterReadModelRebuild($store, $projectRoot, $instance, $repositoryRoot, $databasePath);
        fwrite(STDOUT, 'Promoted: ' . $candidate . "\n");
        exit(0);
    }

    if ($command === 'retry-agent-reply') {
        $postId = trim((string) ($options['post-id'] ?? ''));
        $contentHash = trim((string) ($options['content-hash'] ?? ''));
        if ($postId === '' || $contentHash === '') {
            throw new InvalidArgumentException('--post-id and --content-hash are required.');
        }
        $task = (new ExecutionLock($queueDirectory . '/forum-rewrite-task-queue.lock', 0))->withExclusiveLock(
            static function () use ($projectRoot, $repositoryRoot, $databasePath, $staticHtmlRoot, $store, $postId, $contentHash): array {
                $application = new Application($projectRoot, $repositoryRoot, $databasePath,
                    \ForumRewrite\Support\DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT') ?: ($projectRoot . '/public'), $staticHtmlRoot);
                $application->retryAgentReplyRequest($postId, $contentHash);
                return $store->enqueue(SqliteTaskQueueStore::AGENT_REPLY, AgentReplyTask::deduplicationKey($postId, $contentHash));
            }
        );
        fwrite(STDOUT, 'Agent reply requeued: task_id=' . $task['id'] . "\nRun only this task: ./v3 task-queue run --task-id=" . $task['id'] . "\n");
        exit(0);
    }

    if ($command === 'enqueue-retraction-sweep') {
        $task = $store->enqueue(SqliteTaskQueueStore::RETRACTION_SWEEP, 'retraction-sweep');
        fwrite(STDOUT, 'Cleanup queued: task_id=' . $task['id'] . "\n");
        exit(0);
    }

    if ($command === 'enqueue-rebuild') {
        $task = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
        fwrite(STDOUT, sprintf(
            "Task %s: id=%d status=%s\n",
            $task['enqueued'] ? 'enqueued' : 'already outstanding',
            $task['id'],
            $task['status'],
        ));
        exit(0);
    }

    if ($command === 'check-read-model') {
        // Run by a deploy with the new code: queue a rebuild when the read model's schema is
        // not the one this code expects. Reads metadata only, so it finishes quickly.
        $metadata = null;
        if (is_file($databasePath)) {
            try {
                $metadata = (new \ForumRewrite\ReadModel\ReadModelConnection($databasePath, 2000))->open()
                    ->query('SELECT key, value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Throwable) {
                $metadata = null;
            }
        }
        if (is_array($metadata) && \ForumRewrite\ReadModel\ReadModelMetadata::hasExpectedSchemaIdentity($metadata)) {
            // Tour snapshots need a current read model; after a rebuild, its completion starts them instead.
            // Printed before the read-model line: the deploy reads that line last. Only for the
            // instance's own paths, which are the ones ./v3 tour refresh renders from.
            if ($usesInstancePaths) try {
                fwrite(STDOUT, 'Tour: ' . (new \ForumRewrite\Tour\TourRefreshLauncher($projectRoot))->startIfDue(\ForumRewrite\Tour\TourSnapshots::forProject($projectRoot)) . "\n");
            } catch (Throwable $error) {
                fwrite(STDOUT, 'Tour: not checked (' . $error->getMessage() . ")\n");
            }
            fwrite(STDOUT, "Read model: current; no rebuild needed\n");
            exit(0);
        }
        $state = (new \ForumRewrite\TaskQueue\AutomaticReadModelRebuild($projectRoot, $queuePath))
            ->request(\ForumRewrite\TaskQueue\AutomaticReadModelRebuild::SCHEMA_REASON);
        fwrite(STDOUT, 'Read model: queued a rebuild for the new schema (' . $state . ")\n");
        exit(0);
    }

    if ($command === 'enqueue-fast-score') {
        $task = $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score-sweep');
        fwrite(STDOUT, sprintf(
            "Task %s: id=%d status=%s\n",
            $task['enqueued'] ? 'enqueued' : 'already outstanding',
            $task['id'],
            $task['status'],
        ));
        exit(0);
    }

    if ($command === 'enqueue-offline-snapshot') {
        $task = $store->enqueue(SqliteTaskQueueStore::PUBLISH_OFFLINE_SNAPSHOT, 'offline-snapshot');
        fwrite(STDOUT, sprintf(
            "Task %s: id=%d status=%s\n",
            $task['enqueued'] ? 'enqueued' : 'already outstanding',
            $task['id'],
            $task['status'],
        ));
        exit(0);
    }

    if ($command === 'reset-recovery') {
        $reset = $store->resetAutomaticRecovery(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON);
        fwrite(STDOUT, $reset ? "Automatic rebuild recovery reset.\n" : "Automatic rebuild recovery was not blocked.\n");
        exit(0);
    }

    if ($command === 'status') {
        $counts = $store->counts();
        $heartbeat = $store->executorHeartbeatStatus();
        fwrite(STDOUT, "Task queue status\n");
        fwrite(STDOUT, "Queue database: {$queuePath}\n");
        fwrite(STDOUT, sprintf(
            "Queued: %d, running: %d, completed: %d, failed: %d\n",
            $counts['queued'],
            $counts['running'],
            $counts['completed'],
            $counts['failed'],
        ));
        fwrite(STDOUT, 'Executor: ' . $heartbeat['status'] . ' (last completed: ' . ($heartbeat['last_completed_at'] ?? 'none') . ")\n");
        $recovery = $store->automaticRecoveryStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON);
        $launch = $recovery['task_id'] === null
            ? 'none'
            : ($store->automaticRecoveryLaunchStatus(SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON, $recovery['task_id']) ?? 'none');
        fwrite(STDOUT, 'Automatic schema recovery: ' . $recovery['status'] . ' (detached launch: ' . $launch . ")\n");
        foreach ($store->recent((int) ($options['limit'] ?? 25)) as $task) {
            fwrite(STDOUT, sprintf(
                "Task id=%d type=%s status=%s attempts=%d/%d failure=%s\n",
                $task['id'],
                $task['type'],
                $task['status'],
                $task['attempts'],
                $task['max_attempts'],
                $task['failure_code'] ?? 'none',
            ));
            fwrite(STDOUT, sprintf(
                "  requested=%s claimed=%s completed=%s\n",
                $task['requested_at'],
                $task['claimed_at'] ?? 'none',
                $task['completed_at'] ?? 'none',
            ));
            $progress = $store->latestTaskProgress((int) $task['id']);
            if ($progress !== null) {
                fwrite(STDOUT, sprintf("  progress=%s at=%s\n", $progress['message'], $progress['created_at']));
            }
        }
        exit(0);
    }

    if ($command === 'run') {
        $taskId = isset($options['task-id']) ? (int) $options['task-id'] : null;
        if ($taskId !== null && $store->findById($taskId) === null) {
            throw new InvalidArgumentException('Task ID does not exist.');
        }
        $limit = $taskId === null ? max(1, (int) ($options['limit'] ?? 1)) : 1;
        $providerCallLimit = max(1, (int) ($options['score-limit'] ?? 25));
        $workLimit = max(1, (int) ($options['work-limit'] ?? 250));
        $quiet = ($options['quiet'] ?? false) === true;
        $verbose = ($options['verbose'] ?? false) === true;
        $errorLog = new TaskQueueErrorLog((string) ($options['error-log'] ?? (getenv('FORUM_TASK_QUEUE_ERROR_LOG') ?: ($projectRoot . '/state/private/task_queue_errors.log'))));
        if (($options['dry-run'] ?? false) === true) {
            $counts = $store->counts();
            emitTaskQueue($quiet, "Task queue dry run\n");
            emitTaskQueue($quiet, "Queue database: {$queuePath}\n");
            emitTaskQueue($quiet, "Queued tasks: {$counts['queued']}\n");
            emitTaskQueue($quiet, "Limit: {$limit}\n");
            emitTaskQueue($quiet, "Fastmod provider-call limit: {$providerCallLimit}\n");
            emitTaskQueue($quiet, "Fastmod examined-work limit: {$workLimit}\n");
            exit(0);
        }

        $run = static function () use ($store, $projectRoot, $repositoryRoot, $databasePath, $staticHtmlRoot, $queuePath, $limit, $providerCallLimit, $workLimit, $quiet, $verbose, $taskId, $errorLog, $usesInstancePaths): void {
            $startedAt = microtime(true);
            $retractionSweep = \ForumRewrite\Retraction\RetractionSweepFactory::create($projectRoot, $repositoryRoot, $staticHtmlRoot);
            // A fresh instance has no repository or read model until its first page request
            // creates them; there is nothing to discover yet, so skip instead of logging errors.
            if ($taskId === null && is_dir($repositoryRoot . '/.git')) {
                try { \ForumRewrite\Retraction\RetractionSweepFactory::reconcile($retractionSweep, $store); }
                catch (Throwable) { $errorLog->write('retraction_discovery_failed', 'Cannot discover retraction cleanup. Run retraction-sweep status.'); }
            }
            if ($taskId === null) {
                try { \ForumRewrite\Support\ThreeTapsRoomSeeder::reconcile($projectRoot, $repositoryRoot, $databasePath, $staticHtmlRoot); }
                catch (Throwable) { $errorLog->write('three_taps_rooms_failed', 'Cannot create the Three Taps rooms. Run ./v3 three-taps seed.'); }
            }
            $reconciledAgentReplyTasks = $taskId === null && is_file($databasePath) ? reconcileAgentReplyTasks($store, $databasePath) : 0;
            $executorRun = $store->startExecutorRun();
            $taskOutcomes = [];
            $before = $store->counts();
            emitTaskQueue($quiet, "Task queue worker starting\n");
            emitTaskQueue($quiet, "Queue database: {$queuePath}\n");
            emitTaskQueue($quiet, "Repository: {$repositoryRoot}\n");
            emitTaskQueue($quiet, "Read model: {$databasePath}\n");
            emitTaskQueue($quiet, "Offline snapshot root: {$staticHtmlRoot}\n");
            emitTaskQueue($quiet, "Limit: {$limit}\n");
            emitTaskQueue($quiet, "Fastmod provider-call limit: {$providerCallLimit}\n");
            emitTaskQueue($quiet, "Fastmod examined-work limit: {$workLimit}\n");
            if ($reconciledAgentReplyTasks > 0) {
                emitTaskQueue($quiet, "Reconciled agent-reply tasks: {$reconciledAgentReplyTasks}\n");
            }
            emitTaskQueue($quiet, sprintf(
                "Queue before: queued=%d running=%d completed=%d failed=%d\n",
                $before['queued'],
                $before['running'],
                $before['completed'],
                $before['failed'],
            ));
            $worker = new TaskQueueWorker(
                $store,
                rebuildOrPrebuild(
                    new ReadModelRebuildTaskHandler(
                        $repositoryRoot,
                        $databasePath,
                        static function () use ($store, $projectRoot, $usesInstancePaths, $repositoryRoot, $databasePath): void {
                            afterReadModelRebuild($store, $projectRoot, $usesInstancePaths, $repositoryRoot, $databasePath);
                        },
                        static function (int $taskId, string $message) use ($store, $quiet): void {
                            $store->recordTaskProgress($taskId, $message);
                            emitTaskQueue($quiet, "  {$message}\n");
                        },
                    ),
                    $usesInstancePaths ? new \ForumRewrite\Deploy\Prebuild($projectRoot) : null,
                    static function (int $taskId, string $message) use ($store, $quiet): void {
                        $store->recordTaskProgress($taskId, $message);
                        emitTaskQueue($quiet, "  {$message}\n");
                    },
                ),
                static function () use ($projectRoot, $repositoryRoot, $databasePath, $providerCallLimit, $workLimit, $quiet, $verbose, $staticHtmlRoot): array {
                    if (!is_file($databasePath)) {
                        throw new RuntimeException('Read model database not found: ' . $databasePath);
                    }

                    // Work already stored waits there until the database is on again.
                    if (!FastScoreDatabaseConfig::enabled($projectRoot, $repositoryRoot)) {
                        return ['disabled' => true];
                    }

                    $privateConfig = PrivateConfig::load($projectRoot);
                    $readPdo = new PDO('sqlite:' . $databasePath);
                    $readPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                    $fetchPost = static function (string $postId) use ($readPdo): ?array {
                        $statement = $readPdo->prepare('SELECT post_id, thread_id, parent_id, subject, body FROM posts WHERE post_id = :post_id');
                        $statement->execute(['post_id' => $postId]);
                        $post = $statement->fetch();
                        return $post === false ? null : $post;
                    };
                    $config = FastScoringConfig::fromPrivateConfig($privateConfig);
                    $scorePath = FastScoreDatabaseConfig::path($projectRoot, $privateConfig);
                    $scoreDirectory = dirname($scorePath);
                    if (!is_dir($scoreDirectory) && !mkdir($scoreDirectory, 0777, true) && !is_dir($scoreDirectory)) {
                        throw new RuntimeException('Fastmod database directory is not writable.');
                    }

                    $workflow = FastScoreWorkflowFactory::fromPrivateConfig(
                        $privateConfig,
                        $projectRoot,
                        $fetchPost,
                        taskQueueLlmExchangeRecorder($projectRoot, $repositoryRoot, $privateConfig),
                    );
                    $contextFactory = new FastScoreContextFactory($fetchPost);
                    $scoreStore = new SqliteFastScoreStore(new PDO('sqlite:' . $scorePath));

                    return (new FastScoreSweepService(
                        $readPdo,
                        $contextFactory,
                        $workflow,
                        $scoreStore,
                        FastScoringRubricRevision::fromConfig($config, $projectRoot),
                    ))->run(
                        $providerCallLimit,
                        $workLimit,
                        $verbose && !$quiet
                            ? static function (string $event, array $progress): void {
                                emitFastmodProgress(false, $event, $progress);
                            }
                            : null,
                    );
                },
                static function () use ($projectRoot, $repositoryRoot, $databasePath, $staticHtmlRoot): void {
                    if (FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY)) {
                        throw new RuntimeException('Offline snapshot publication is unavailable while approved-members-only is enabled.');
                    }

                    $publisher = new OfflineSnapshotPublisher($staticHtmlRoot);
                    $publisher->publishUpdate($databasePath);
                    $publisher->publish($databasePath);
                },
                static function (array $task) use ($projectRoot, $repositoryRoot, $databasePath, $staticHtmlRoot): array {
                    $target = AgentReplyTask::targetFromDeduplicationKey((string) ($task['deduplication_key'] ?? ''));
                    $replyStore = new SqliteAgentReplyGenerationStore(new PDO('sqlite:' . $databasePath));
                    $request = $replyStore->claimOrResumeRequestedForTarget($target['post_id'], $target['content_hash']);
                    if ($request === null) {
                        $existing = $replyStore->findByTarget($target['post_id'], $target['content_hash']);
                        if (($existing['agent_post_id'] ?? null) !== null) {
                            return ['generation_status' => 'already_posted'];
                        }
                        if (($existing['status'] ?? '') === 'failed') {
                            return ['generation_status' => 'failed', 'failure_code' => $existing['failure_code']];
                        }
                        if (($existing['status'] ?? '') === 'skipped') {
                            return ['generation_status' => 'not_recommended', 'reason' => $existing['failure_code']];
                        }
                        return ['generation_status' => 'unavailable'];
                    }

                    return (new Application(
                        $projectRoot,
                        $repositoryRoot,
                        $databasePath,
                        \ForumRewrite\Support\DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT') ?: ($projectRoot . '/public'),
                        $staticHtmlRoot,
                    ))
                        ->fulfillAgentReplyRequest($request);
                },
                static function (int $failedTaskId, Throwable $throwable) use ($errorLog): void {
                    $errorLog->writeThrowable('task_exception', $throwable, ['task_id' => $failedTaskId]);
                },
                runRetractionSweep: static function () use ($retractionSweep, $workLimit, $projectRoot, $usesInstancePaths): array {
                    $result = $retractionSweep->run($workLimit);
                    // Retired tour snapshots come back from the current read model, which no longer has the retracted content.
                    if ($usesInstancePaths) try {
                        (new \ForumRewrite\Tour\TourRefreshLauncher($projectRoot))->startIfDue(\ForumRewrite\Tour\TourSnapshots::forProject($projectRoot));
                    } catch (Throwable) {
                    }
                    return $result;
                },
                runAppUpdate: static fn (): array => \ForumRewrite\Deploy\AppUpdate::forProject($projectRoot)->runQueued(),
                runLocalScoreSweep: static function () use ($projectRoot, $repositoryRoot, $databasePath): ?array {
                    if (!is_file($databasePath)) {
                        throw new RuntimeException('Read model database not found: ' . $databasePath);
                    }
                    if (!FastScoreDatabaseConfig::enabled($projectRoot, $repositoryRoot)) {
                        return ['disabled' => true];
                    }
                    $sweep = \ForumRewrite\Scoring\LocalMetaSweep::forProject($projectRoot, new PDO('sqlite:' . $databasePath),
                        FastScoreDatabaseConfig::path($projectRoot, PrivateConfig::load($projectRoot)));
                    return $sweep?->run();
                },
                runLocalMetaTrain: static function () use ($projectRoot, $repositoryRoot, $databasePath, $store): array {
                    if (!is_file($databasePath)) {
                        throw new RuntimeException('Read model database not found: ' . $databasePath);
                    }
                    if (!FastScoreDatabaseConfig::enabled($projectRoot, $repositoryRoot)) {
                        return ['disabled' => true];
                    }
                    $scorePath = FastScoreDatabaseConfig::path($projectRoot, PrivateConfig::load($projectRoot));
                    $report = (new \ForumRewrite\Scoring\LocalMetaTraining(new PDO('sqlite:' . $databasePath), is_file($scorePath) ? new PDO('sqlite:' . $scorePath) : null))
                        ->runAndSave(new \ForumRewrite\Scoring\LocalMetaFiles($projectRoot), false);
                    $store->enqueue(SqliteTaskQueueStore::LOCAL_SCORE_SWEEP, \ForumRewrite\Scoring\LocalMetaSweep::DEDUPLICATION_KEY);
                    return $report;
                },
                runPushNotify: static function () use ($projectRoot, $repositoryRoot, $databasePath): array {
                    // With the flag off, notices already waiting stay unsent and expire after a day.
                    if (!\ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PUSH_ENABLED)) {
                        return ['disabled' => true];
                    }
                    $readPdo = new PDO('sqlite:' . $databasePath);
                    $counts = \ForumRewrite\Push\PushNotifierFactory::forProject($projectRoot, $readPdo)->sendDue(time(), 'queue');

                    return $counts + ['remaining' => \ForumRewrite\Push\PushNotifierFactory::hasPending($projectRoot)];
                },
                runInstanceImport: static fn (array $task): array => \ForumRewrite\Import\InstanceImportTask::forQueue($queuePath)->run(
                    $task,
                    $projectRoot,
                    ['repository_root' => $repositoryRoot, 'database_path' => $databasePath, 'static_html_root' => $staticHtmlRoot],
                    static function (string $line) use ($store, $task, $quiet): void {
                        $store->recordTaskProgress((int) $task['id'], $line);
                        emitTaskQueue($quiet, '  ' . $line . "\n");
                    },
                ),
            );
            $taskStartedAt = [];
            try {
                $summary = $worker->run($limit, static function (string $event, array $task) use ($quiet, $errorLog, &$taskStartedAt, &$taskOutcomes): void {
                if ($event === 'recovered') {
                    emitTaskQueue($quiet, 'Recovered abandoned tasks: ' . $task['count'] . "\n");
                    return;
                }

                $taskId = (int) ($task['id'] ?? 0);
                if ($event === 'started') {
                    $taskStartedAt[$taskId] = microtime(true);
                    emitTaskQueue($quiet, sprintf(
                        "Starting task id=%d type=%s attempt=%d/%d\n",
                        $taskId,
                        $task['type'],
                        $task['attempts'],
                        $task['max_attempts'],
                    ));
                    return;
                }

                if (($task['failure_code'] ?? null) !== null && ($task['continued'] ?? false) !== true) {
                    $errorLog->write('task_failed', (string) ($task['failure_message'] ?? ''), [
                        'task_id' => $taskId,
                        'type' => $task['type'] ?? null,
                        'status' => $task['status'] ?? null,
                        'failure_code' => $task['failure_code'],
                        'attempts' => ($task['attempts'] ?? '?') . '/' . ($task['max_attempts'] ?? '?'),
                    ]);
                }
                $elapsed = isset($taskStartedAt[$taskId]) ? microtime(true) - $taskStartedAt[$taskId] : 0.0;
                $taskOutcomes[] = [
                    'id' => $taskId,
                    'status' => (string) $task['status'],
                    'failure_code' => isset($task['failure_code']) ? (string) $task['failure_code'] : null,
                    'generation_status' => $task['generation_status'] ?? null,
                    'reason' => $task['reason'] ?? null,
                ];
                emitTaskQueue($quiet, sprintf(
                    "Finished task id=%d status=%s elapsed=%.3fs failure=%s\n",
                    $taskId,
                    $task['status'],
                    $elapsed,
                    $task['failure_code'] ?? 'none',
                ));
                if (($task['sweep']['disabled'] ?? false) === true) {
                    emitTaskQueue($quiet, "  Skipped: the Fastmod database is off.\n");
                } elseif (($task['type'] ?? null) === SqliteTaskQueueStore::LOCAL_SCORE_SWEEP && is_array($task['sweep'] ?? null)) {
                    emitTaskQueue($quiet, sprintf("  Local score sweep: scored=%d already_current=%d model=%s remaining=%s\n",
                        $task['sweep']['scored'], $task['sweep']['skipped'], $task['sweep']['model_build'], $task['sweep']['remaining'] ? 'yes' : 'no'));
                } elseif (isset($task['sweep']) && is_array($task['sweep'])) {
                    emitTaskQueue($quiet, sprintf(
                        "  Fastmod sweep: examined=%d processed=%d provider_calls=%d scored=%d excluded=%d failed=%d remaining=%s\n",
                        (int) ($task['sweep']['examined'] ?? 0),
                        (int) ($task['sweep']['processed'] ?? 0),
                        (int) ($task['sweep']['provider_calls'] ?? 0),
                        (int) ($task['sweep']['scored'] ?? 0),
                        (int) ($task['sweep']['excluded'] ?? 0),
                        (int) ($task['sweep']['failed'] ?? 0),
                        ($task['sweep']['remaining'] ?? false) === true ? 'yes' : 'no',
                    ));
                    if ((int) ($task['sweep']['backfill_processed'] ?? 0) > 0) {
                        $backfill = $task['sweep']['backfill'] ?? [];
                        emitTaskQueue($quiet, sprintf(
                            "  Fastmod backfill batch id=%d: processed=%d progress=%d/%d remaining=%d status=%s\n",
                            (int) ($backfill['id'] ?? 0),
                            (int) $task['sweep']['backfill_processed'],
                            (int) ($backfill['processed_count'] ?? 0),
                            (int) ($backfill['queued_count'] ?? 0),
                            (int) ($backfill['remaining_count'] ?? 0),
                            (string) ($backfill['status'] ?? 'unknown'),
                        ));
                        emitTaskQueue($quiet, sprintf(
                            "  Reserved estimate: usd=%.6f of cap=%.6f\n",
                            (float) ($backfill['reserved_cost_usd'] ?? 0),
                            (float) ($backfill['max_cost_usd'] ?? 0),
                        ));
                        if ((int) ($task['sweep']['backfill_excluded'] ?? 0) > 0) {
                            emitTaskQueue($quiet, sprintf(
                                "  Deterministic exclusions: %d; no provider call was made for those posts.\n",
                                (int) $task['sweep']['backfill_excluded'],
                            ));
                        }
                    }
                    if (($task['continued'] ?? false) === true) {
                        emitTaskQueue($quiet, "  Continuation queued for remaining Fastmod work; this is not a failure or retry.\n");
                    }
                }
                }, $taskId);
                $store->completeExecutorRun((int) $executorRun['id'], $summary, $taskOutcomes);
            } catch (Throwable $throwable) {
                $store->failExecutorRun((int) $executorRun['id'], 'worker_exception');
                $errorLog->writeThrowable('worker_exception', $throwable);
                throw $throwable;
            } finally {
                $store->pruneHistory();
            }
            $after = $store->counts();
            emitTaskQueue($quiet, sprintf(
                "Task queue run complete: recovered=%d claimed=%d completed=%d continued=%d retried=%d failed=%d\n",
                $summary['recovered'],
                $summary['claimed'],
                $summary['completed'],
                $summary['continued'],
                $summary['retried'],
                $summary['failed'],
            ));
            emitTaskQueue($quiet, sprintf(
                "Queue after: queued=%d running=%d completed=%d failed=%d\n",
                $after['queued'],
                $after['running'],
                $after['completed'],
                $after['failed'],
            ));
            emitTaskQueue($quiet, sprintf("Elapsed: %.3fs\n", microtime(true) - $startedAt));
        };

        try {
            (new ExecutionLock($queueDirectory . '/forum-rewrite-task-queue.lock', (int) ($options['lock-wait-seconds'] ?? 0)))->withExclusiveLock($run);
        } catch (RuntimeException $exception) {
            if (str_contains($exception->getMessage(), 'Timed out waiting for execution lock')) {
                emitTaskQueue($quiet, "Another task queue worker is already running.\n");
                exit(0);
            }

            throw $exception;
        }
        exit(0);
    }

    if ($command === 'cron') {
        $workerCronLine = \ForumRewrite\TaskQueue\TaskQueueCron::workerLine($projectRoot, isset($options['log']) ? (string) $options['log'] : null);
        fwrite(STDOUT, "Task queue cron reference\n\nInstall:\n  crontab -e\n  {$workerCronLine}\n\nSite settings: "
            . \ForumRewrite\Support\PrivateConfig::path($projectRoot) . "\n");
        exit(0);
    }

    printTaskQueueUsage(STDERR);
    exit(1);
} catch (Throwable $exception) {
    if ($command === 'run') {
        (new TaskQueueErrorLog((string) (($options ?? [])['error-log'] ?? (getenv('FORUM_TASK_QUEUE_ERROR_LOG') ?: ($projectRoot . '/state/private/task_queue_errors.log')))))->writeThrowable('run_error', $exception);
    }
    fwrite(STDERR, 'Error: ' . $exception->getMessage() . "\n\n");
    printTaskQueueUsage(STDERR);
    exit(1);
}

/**
 * @param list<string> $arguments
 * @return array<string, string|bool|int>
 */
function parseTaskQueueOptions(array $arguments): array
{
    $options = [];
    foreach ($arguments as $argument) {
        if ($argument === '-h' || $argument === '--help') {
            $options['help'] = true;
            continue;
        }
        if (in_array($argument, ['--dry-run', '--quiet', '--verbose', '--caller-holds-lock'], true)) {
            $options[substr($argument, 2)] = true;
            continue;
        }
        foreach (['task-id', 'post-id', 'content-hash', 'limit', 'score-limit', 'work-limit', 'repository-root', 'database-path', 'static-html-root', 'queue-database-path', 'log', 'error-log', 'lock-wait-seconds', 'candidate'] as $key) {
            $prefix = '--' . $key . '=';
            if (str_starts_with($argument, $prefix)) {
                $value = substr($argument, strlen($prefix));
                if ($key === 'lock-wait-seconds' && (!ctype_digit($value) || (int) $value > 60)) {
                    throw new InvalidArgumentException('--lock-wait-seconds must be an integer from 0 to 60.');
                }
                if ($key === 'task-id' && (!ctype_digit($value) || (int) $value < 1)) {
                    throw new InvalidArgumentException('--task-id must be a positive integer.');
                }
                $options[$key] = in_array($key, ['limit', 'score-limit', 'work-limit'], true) ? max(1, (int) $value) : $value;
                continue 2;
            }
        }
        throw new InvalidArgumentException('Unknown option: ' . $argument);
    }

    return $options;
}

/**
 * The read-model task: a deploy's prebuild when one is under way (the shared `read-model` task
 * is how it gets cycle 1's worker starts and retries), otherwise the ordinary rebuild. A prebuild
 * started while an ordinary rebuild ran follows it in the same task.
 *
 * @param \Closure(int, string): void $report
 */
function rebuildOrPrebuild(ReadModelRebuildTaskHandler $rebuild, ?\ForumRewrite\Deploy\Prebuild $prebuild, \Closure $report): \Closure
{
    return static function (int $taskId) use ($rebuild, $prebuild, $report): void {
        $runPrebuild = static function () use ($prebuild, $report, $taskId): void {
            $projectRoot = dirname(__DIR__);
            (new \ForumRewrite\Deploy\PrebuildTaskHandler($prebuild, static fn (string $m) => $report($taskId, $m), null,
                new \ForumRewrite\Deploy\PrebuildSwitch($prebuild, new \ForumRewrite\Deploy\AppUpdate($projectRoot))))->run();
        };
        if ($prebuild !== null && $prebuild->record() !== null) {
            $runPrebuild();
            return;
        }
        $rebuild($taskId);
        if ($prebuild !== null && $prebuild->record() !== null) {
            $runPrebuild();
        }
    };
}

/**
 * What every finished rebuild does next: publish the offline snapshot, save the wait page for the
 * next rebuild and refresh the tour when due. Neither of the last two ever fails the rebuild.
 */
function afterReadModelRebuild(SqliteTaskQueueStore $store, string $projectRoot, bool $usesInstancePaths, string $repositoryRoot, string $databasePath): void
{
    $store->enqueue(SqliteTaskQueueStore::PUBLISH_OFFLINE_SNAPSHOT, 'offline-snapshot');
    // The wait page in the site's layout, for the next rebuild; never fails this one.
    \ForumRewrite\Host\SavedWaitPage::startRefresh($projectRoot, $repositoryRoot, $databasePath,
        \ForumRewrite\Support\DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT') ?: ($projectRoot . '/public'));
    if ($usesInstancePaths) try {
        (new \ForumRewrite\Tour\TourRefreshLauncher($projectRoot))->startIfDue(\ForumRewrite\Tour\TourSnapshots::forProject($projectRoot));
    } catch (Throwable) {
        // The tour is optional; a rebuild never fails because of it.
    }
}

function emitTaskQueue(bool $quiet, string $message): void
{
    if (!$quiet) {
        fwrite(STDOUT, $message);
    }
}

function reconcileAgentReplyTasks(SqliteTaskQueueStore $taskStore, string $databasePath): int
{
    $replyStore = new SqliteAgentReplyGenerationStore(new PDO('sqlite:' . $databasePath));
    $enqueued = 0;
    foreach ($replyStore->requestedTargets() as $target) {
        $task = $taskStore->enqueue(
            SqliteTaskQueueStore::AGENT_REPLY,
            AgentReplyTask::deduplicationKey($target['target_post_id'], $target['target_content_hash']),
        );
        if (($task['enqueued'] ?? false) === true) {
            $enqueued++;
        }
    }

    return $enqueued;
}

/** @param array<string,mixed> $progress */
function emitFastmodProgress(bool $quiet, string $event, array $progress): void
{
    $postId = (string) ($progress['post_id'] ?? 'unknown');
    $examined = (int) ($progress['examined'] ?? 0);
    $workLimit = (int) ($progress['work_limit'] ?? 0);
    $providerCalls = (int) ($progress['provider_calls'] ?? 0);
    $providerCallLimit = (int) ($progress['provider_call_limit'] ?? 0);
    $batch = isset($progress['backfill_batch_id']) ? ' backfill_batch=' . (int) $progress['backfill_batch_id'] : '';

    if ($event === 'provider_started') {
        emitTaskQueue($quiet, sprintf(
            "  Fastmod progress: examined=%d/%d provider_call=%d/%d post=%s%s\n",
            $examined,
            $workLimit,
            $providerCalls,
            $providerCallLimit,
            $postId,
            $batch,
        ));
        return;
    }

    if ($event === 'deferred') {
        emitTaskQueue($quiet, sprintf(
            "  Fastmod progress: examined=%d/%d post=%s deferred=%s%s\n",
            $examined,
            $workLimit,
            $postId,
            (string) ($progress['reason'] ?? 'unknown'),
            $batch,
        ));
        return;
    }

    $probability = $progress['probability'] === null ? 'none' : sprintf('%.6f', (float) $progress['probability']);
    emitTaskQueue($quiet, '  Fastmod scores=' . json_encode($progress['scores'] ?? [], JSON_THROW_ON_ERROR)
        . ' signals=' . json_encode($progress['signals'] ?? [], JSON_THROW_ON_ERROR) . "\n");
    $failure = isset($progress['failure_code']) ? ' failure=' . (string) $progress['failure_code'] : '';
    emitTaskQueue($quiet, sprintf(
        "  Fastmod progress: examined=%d/%d post=%s status=%s probability=%s source=%s provider_calls=%d/%d%s%s\n",
        $examined,
        $workLimit,
        $postId,
        (string) ($progress['status'] ?? 'unknown'),
        $probability,
        (string) ($progress['source'] ?? 'none'),
        $providerCalls,
        $providerCallLimit,
        $failure,
        $batch,
    ));
}

function printTaskQueueUsage($stream): void
{
    fwrite($stream, <<<'TEXT'
Usage:
  php scripts/task_queue.php enqueue-rebuild [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php check-read-model [--database-path=/path/read-model.sqlite3] [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php prebuild-candidate --repository-root=/path/repository --database-path=/path/read-model.sqlite3
  php scripts/task_queue.php prebuild-catchup --candidate=/path/candidate.sqlite3 --repository-root=/path/repository --database-path=/path/read-model.sqlite3
  php scripts/task_queue.php prebuild-promote --candidate=/path/candidate.sqlite3 --repository-root=/path/repository --database-path=/path/read-model.sqlite3 [--caller-holds-lock]
  php scripts/task_queue.php enqueue-fast-score [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php enqueue-offline-snapshot [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php reset-recovery [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php retry-agent-reply --post-id=... --content-hash=...
  php scripts/task_queue.php run [--task-id=N] [--limit=1] [--score-limit=25] [--work-limit=250] [--dry-run] [--quiet] [--verbose] [--error-log=/path/task_queue_errors.log] [--repository-root=/path/repository] [--database-path=/path/read-model.sqlite3] [--static-html-root=/path/static_html] [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php status [--limit=25] [--queue-database-path=/private/path/tasks.sqlite3]
  php scripts/task_queue.php cron [--log=/var/log/forum-task-queue.log]

TEXT);
}

/**
 * @param array<string, mixed> $privateConfig
 */
function taskQueueLlmExchangeRecorder(string $projectRoot, string $repositoryRoot, array $privateConfig): ?LlmExchangeRecorder
{
    if (!FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled(FeatureFlagRegistry::LLM_CONVERSATION_RECORDING_ENABLED)) {
        return null;
    }

    $path = LlmExchangeDatabaseConfig::path($projectRoot, $privateConfig);
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('LLM exchange database directory is not writable.');
    }

    return new LlmExchangeRecorder(new PDO('sqlite:' . $path), true, $repositoryRoot);
}
