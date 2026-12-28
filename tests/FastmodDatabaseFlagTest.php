<?php

declare(strict_types=1);
require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ImportTestWorkspace.php';

use ForumRewrite\Application;
use ForumRewrite\Http\RouteServices;
use ForumRewrite\Images\ImageBackup;
use ForumRewrite\Import\ContentImportRunner;
use ForumRewrite\Scoring\{FastmodMetaRead, FastmodScoreTransfer, FastmodTaggingPolicy, FastScoreContextFactory,
    FastScoreDatabaseConfig, FastScoringConfig, FastScoringRubricRevision, SqliteFastScoreStore};
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry as Registry;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

/** With FASTMOD_DATABASE_ENABLED off, nothing opens or creates the Fastmod database (docs/concepts/fastmod_scoring.md). */
final class FastmodDatabaseFlagTest
{
    private const FIXTURE = __DIR__ . '/fixtures/parity_minimal_v1';
    private const POST = ['post_id' => 'root-001', 'thread_id' => 'root-001', 'parent_id' => null, 'subject' => 'Subject', 'body' => 'Body'];

    public function testScoringAndTaggingFollowTheFlagAndItIsOnByDefault(): void
    {
        $this->withScores(function (string $scores, string $directory): void {
            $keys = [Registry::FASTMOD_DATABASE_ENABLED, Registry::FAST_SCORING_ENABLED,
                Registry::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED, Registry::FASTMOD_AUTOMATIC_TAGGING_ENABLED];
            foreach ($keys as $key) assertSame(true, (new FeatureFlagEvaluator())->isEnabled($key), $key);
            $off = new FeatureFlagEvaluator(siteValues: [Registry::FASTMOD_DATABASE_ENABLED => false]);
            foreach ($keys as $key) assertSame(false, $off->isEnabled($key), $key);
            assertSame(true, $off->evaluate(Registry::FAST_SCORING_ENABLED)->isBlockedByDependency());

            // The site's own record decides, without a deploy.
            mkdir($directory . '/site/records/instance', 0700, true);
            file_put_contents($directory . '/site/records/instance/feature-flags.txt', "Schema: site-feature-flags-v1\n\nFASTMOD_DATABASE_ENABLED: false\n");
            assertSame(false, FastScoreDatabaseConfig::enabled(dirname(__DIR__), $directory . '/site'));
            assertSame(false, FastmodTaggingPolicy::enabled(dirname(__DIR__), $directory . '/site'));
        });
    }

    public function testPagesShowNoScoresOrDerivedTagsUntilItIsOnAgain(): void
    {
        $this->withScores(function (string $scores, string $directory): void {
            $hash = (new FastScoreContextFactory(static fn () => null))->contentHashForPost(self::POST);
            $revision = FastScoringRubricRevision::fromConfig(FastScoringConfig::fromPrivateConfig([]), dirname(__DIR__));
            (new SqliteFastScoreStore(new PDO('sqlite:' . $scores)))->save('root-001', $hash, $revision,
                ['status' => 'scored', 'source' => 'llm', 'scores' => ['moderation' => 0.0, 'meta' => 1.0]]);
            $before = hash_file('sha256', $scores);

            putenv('FASTMOD_DATABASE_ENABLED=false');
            assertSame('[]', $this->labels());
            assertSame(null, $this->services($directory)->latestFastScoreForPost(self::POST));
            assertSame(null, $this->services($directory)->latestLocalScoreForPost(self::POST));
            assertSame($before, hash_file('sha256', $scores));

            putenv('FASTMOD_DATABASE_ENABLED=true');
            assertSame('["meta"]', $this->labels());
            assertSame('scored', $this->services($directory)->latestFastScoreForPost(self::POST)['status']);
        });
    }

    public function testPostingTrainingTasksAndTheCommandLeaveTheDatabaseAlone(): void
    {
        $this->withScores(function (string $scores, string $directory): void {
            putenv('FASTMOD_DATABASE_ENABLED=false');
            $queue = $directory . '/queue.sqlite3';
            putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $queue);
            $services = $this->services($directory);
            $services->enqueueFastScoreForPublishedPost('root-001');
            assertSame(false, $services->localMetaView()['canRetrain']);
            try {
                $services->queueLocalMetaTrain();
                throw new LogicException('Expected a refusal');
            } catch (RuntimeException $error) {
                assertSame(FastScoreDatabaseConfig::OFF_MESSAGE, $error->getMessage());
            }
            assertSame(false, is_file($queue));

            // Tasks queued before the switch finish without touching it; training says why.
            $read = $directory . '/read.sqlite3';
            (new PDO('sqlite:' . $read))->exec('CREATE TABLE posts (post_id TEXT)');
            $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queue));
            $store->enqueue(SqliteTaskQueueStore::FAST_SCORE_SWEEP, 'fast-score-sweep');
            $store->enqueue(SqliteTaskQueueStore::LOCAL_SCORE_SWEEP, 'local-score-sweep');
            $store->enqueue(SqliteTaskQueueStore::LOCAL_META_TRAIN, 'local-meta-train');
            [, $output] = $this->run('./v3 task-queue run --limit=3 --queue-database-path=' . escapeshellarg($queue)
                . ' --database-path=' . escapeshellarg($read) . ' --repository-root=' . escapeshellarg(self::FIXTURE));
            assertSame(2, substr_count($output, 'Skipped: the Fastmod database is off.'), $output);
            assertSame('completed', $store->latestByType(SqliteTaskQueueStore::FAST_SCORE_SWEEP)['status']);
            assertSame('completed', $store->latestByType(SqliteTaskQueueStore::LOCAL_SCORE_SWEEP)['status']);
            $training = $store->latestByType(SqliteTaskQueueStore::LOCAL_META_TRAIN);
            assertSame('failed', $training['status']);
            assertSame(FastScoreDatabaseConfig::OFF_MESSAGE, $training['failure_message']);

            [$code, $output] = $this->run('./v3 fast-score status');
            assertSame(true, $code !== 0);
            assertStringContains(FastScoreDatabaseConfig::OFF_MESSAGE, $output);
            assertSame(false, is_file($scores));
        });
    }

    public function testImportSkipsScoresAndBackupCarriesNone(): void
    {
        $this->withScores(function (string $scores): void {
            putenv('FASTMOD_DATABASE_ENABLED=false');
            $w = new ImportTestWorkspace();
            $source = $w->repository('source');
            $target = $w->repository('target');
            $w->git($target);
            $w->put($source . '/records/posts/post-1.txt', $w->post('post-1'));
            $w->put($source . '/fastmod-scores.txt', FastmodScoreTransfer::encode([['post_id' => 'post-1', 'content_hash' => str_repeat('a', 64),
                'rubric_revision' => str_repeat('b', 64), 'scores' => ['meta' => 0.9], 'created_at' => '2026-01-01T00:00:00+00:00', 'updated_at' => '2026-01-01T00:00:00+00:00']]));
            $report = (new ContentImportRunner($target, $w->root . '/index.sqlite3'))->run($source, static function () {});
            assertSame('disabled', $report['scores']['status']);
            assertSame('complete', $report['status']);
            assertSame(true, is_file($target . '/records/posts/post-1.txt'));
            assertSame(false, is_file($scores));

            file_put_contents($scores, 'not a database');
            $backup = new ImageBackup($target, $w->root . '/index.sqlite3', dirname(__DIR__));
            $exported = (new ReflectionMethod($backup, 'scores'))->invoke($backup, 'full');
            assertSame(FastmodScoreTransfer::encode([]), $exported);
        });
    }

    private function labels(): string
    {
        $read = new PDO('sqlite::memory:');
        $read->exec("CREATE TABLE posts (post_id TEXT, thread_id TEXT, subject TEXT, body TEXT, is_hidden INTEGER, retracted_at TEXT);
            CREATE TABLE threads (root_post_id TEXT, thread_labels_json TEXT);
            INSERT INTO posts (post_id, thread_id, subject, body, is_hidden, retracted_at) VALUES ('root-001', 'root-001', 'Subject', 'Body', 0, NULL);
            INSERT INTO threads (root_post_id, thread_labels_json) VALUES ('root-001', '[]')");
        return (string) FastmodMetaRead::forApplication($read, dirname(__DIR__), self::FIXTURE)
            ->query('SELECT thread_labels_json FROM threads')->fetchColumn();
    }

    private function services(string $directory): RouteServices
    {
        $app = new Application(dirname(__DIR__), self::FIXTURE, $directory . '/model.sqlite3');
        return (new ReflectionMethod($app, 'routeServices'))->invoke($app);
    }

    /** @return array{0:int, 1:string} exit code and combined output */
    private function run(string $command): array
    {
        exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && ' . $command . ' 2>&1', $lines, $code);
        return [$code, implode("\n", $lines)];
    }

    private function withScores(callable $check): void
    {
        $directory = sys_get_temp_dir() . '/fastmod-database-flag-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        file_put_contents($directory . '/secrets.php', '<?php return [];');
        $settings = ['FORUM_SECRETS_PATH' => $directory . '/secrets.php', 'FAST_SCORING_DATABASE_PATH' => $directory . '/scores.sqlite3',
            'FAST_SCORING_ENABLED' => 'true', 'FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED' => 'true', 'FASTMOD_AUTOMATIC_TAGGING_ENABLED' => 'true',
            'FASTMOD_DATABASE_ENABLED' => null, 'FORUM_TASK_QUEUE_DATABASE_PATH' => null];
        $old = [];
        try {
            foreach ($settings as $key => $value) {
                $old[$key] = getenv($key);
                putenv($value === null ? $key : "$key=$value");
            }
            $check($directory . '/scores.sqlite3', $directory);
        } finally {
            foreach ($old as $key => $value) putenv($value === false ? $key : "$key=$value");
            exec('rm -rf -- ' . escapeshellarg($directory));
        }
    }
}
