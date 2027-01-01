<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ProfileRegressionContract.php';
require_once __DIR__ . '/Support/ProfileRegressionFixture.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Security\GpgHomeCleaner;
use ForumRewrite\Agent\SqliteAgentReplyGenerationStore;
use ForumRewrite\Analysis\SqlitePostAnalysisStore;
use ForumRewrite\Activity\ActivityService;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Host\AssetFingerprint;
use ForumRewrite\Host\FrontController;
use ForumRewrite\Host\StaticArtifactBuilder;
use ForumRewrite\Host\StaticArtifactReleasePublisher;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\Http\RouteServices;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\Support\LocalRepositoryBootstrap;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\View\TemplateRenderer;
use ForumRewrite\Write\LocalWriteService;
use ForumRewrite\Write\StaticArtifactInvalidator;

final class LocalAppSmokeTest
{
    /** These tests check ZenMemes behavior and branding. */
    public const SITE_ID = 'zenmemes';

    private string $databasePath;
    private string $repositoryRoot;

    public function __construct()
    {
        $this->repositoryRoot = __DIR__ . '/fixtures/parity_minimal_v1';
        $this->databasePath = sys_get_temp_dir() . '/forum-rewrite-smoke-' . bin2hex(random_bytes(6)) . '.sqlite3';
    }

    public function testRebuildCommandCreatesDatabase(): void
    {
        @unlink($this->databasePath);
        $command = sprintf(
            'php %s %s %s',
            escapeshellarg(__DIR__ . '/../scripts/rebuild_read_model.php'),
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($this->databasePath),
        );
        exec($command, $output, $exitCode);
        $text = implode("\n", $output);

        assertSame(0, $exitCode);
        assertTrue(is_file($this->databasePath));
        assertStringContains('Starting read-model rebuild.', $text);
        assertStringContains('[1/3] Scanning source record counts...', $text);
        assertStringContains('[2/3] Building and validating a read-model candidate...', $text);
        assertStringContains('[2/3] Read model: resolve legacy post creation times...', $text);
        assertStringContains('[2/3] Read model: resolve post source commits...', $text);
        assertStringContains('[2/3] Read model: parsing post records (0/', $text);
        assertStringContains('[3/3] Waiting for the exclusive read-model lock...', $text);
        assertStringContains('[3/3] Read model promoted.', $text);
    }

    public function testHistoryMembershipRevisionChangesOnRepeatedInPlaceRebuild(): void
    {
        $database=sys_get_temp_dir().'/sync-repeat-schema-'.bin2hex(random_bytes(6)).'.sqlite3';
        try {
            $builder=new ReadModelBuilder($this->repositoryRoot,$database,new CanonicalRecordRepository($this->repositoryRoot));
            $builder->rebuild();$pdo=new PDO('sqlite:'.$database);
            $before=$pdo->query("SELECT token FROM history_keys_revision WHERE account='*'")->fetchColumn();
            $builder->rebuild();$pdo=new PDO('sqlite:'.$database);
            assertTrue($before!==$pdo->query("SELECT token FROM history_keys_revision WHERE account='*'")->fetchColumn());
        } finally {@unlink($database);}
    }
    public function testVersion40StartupBuildsHistoryMembershipRevisions(): void
    {
        $database=sys_get_temp_dir().'/sync-revision-schema-'.bin2hex(random_bytes(6)).'.sqlite3';
        try {
            exec(escapeshellarg(dirname(__DIR__).'/v3').' rebuild '.escapeshellarg($this->repositoryRoot).' '.escapeshellarg($database),$output,$exit);
            assertSame(0,$exit,implode("\n",$output));
            $pdo=new PDO('sqlite:'.$database);
            foreach(['insert','update','delete'] as $event)$pdo->exec('DROP TRIGGER history_keys_'.$event);
            $pdo->exec('DROP TABLE history_keys_revision');
            $pdo->exec('DROP INDEX profiles_sync_keys');
            $pdo->exec("UPDATE metadata SET value='40' WHERE key='schema_version'");
            $app=new Application(dirname(__DIR__),$this->repositoryRoot,$database);
            assertStringContains('Hello world',$this->render($app,'/threads/root-001'));
            $pdo=new PDO('sqlite:'.$database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION,$pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame(3,(int)$pdo->query("SELECT count(*) FROM sqlite_master WHERE type='trigger' AND name LIKE 'history_keys_%'")->fetchColumn());
            assertSame('profiles_sync_keys',$pdo->query("SELECT name FROM sqlite_master WHERE type='index' AND name='profiles_sync_keys'")->fetchColumn());
        } finally { @unlink($database); }
    }
    public function testVersion41StartupBuildsRetirementStateBeforeProfileLookup(): void
    {
        $database = sys_get_temp_dir() . '/retirement-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            exec(escapeshellarg(dirname(__DIR__) . '/v3') . ' rebuild ' . escapeshellarg($this->repositoryRoot) . ' ' . escapeshellarg($database), $output, $exit);
            assertSame(0, $exit);
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec("UPDATE metadata SET value='41' WHERE key='schema_version'");
            $pdo->exec('ALTER TABLE profiles DROP COLUMN bootstrap_username_token');
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            $this->render($app, '/users/');
            // The startup rebuild swapped in a new file; reopen to read it.
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM profiles WHERE bootstrap_username_token='' OR retired_at IS NOT NULL")->fetchColumn());
        } finally { foreach (glob($database . '*') ?: [] as $file) @unlink($file); }
    }

    public function testVersion38StartupBuildsBoundedSyncKeyIndex(): void
    {
        $database=sys_get_temp_dir().'/sync-key-schema-'.bin2hex(random_bytes(6)).'.sqlite3';
        try {
            exec(escapeshellarg(dirname(__DIR__).'/v3').' rebuild '.escapeshellarg($this->repositoryRoot).' '.escapeshellarg($database),$output,$exit);
            assertSame(0,$exit,implode("\n",$output));
            $pdo=new PDO('sqlite:'.$database);
            $pdo->exec('DROP INDEX profiles_sync_keys');
            $pdo->exec("UPDATE metadata SET value='38' WHERE key='schema_version'");
            $app=new Application(dirname(__DIR__),$this->repositoryRoot,$database);
            assertStringContains('Hello world',$this->render($app,'/threads/root-001'));
            $pdo=new PDO('sqlite:'.$database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION,$pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame('profiles_sync_keys',$pdo->query("SELECT name FROM sqlite_master WHERE type='index' AND name='profiles_sync_keys'")->fetchColumn());
        } finally { @unlink($database); }
    }
    public function testVersion21StartupRebuildsAgentProvenanceBeforeServingPage(): void
    {
        $database = sys_get_temp_dir() . '/agent-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec('ALTER TABLE posts DROP COLUMN agent_response_json');
            $pdo->exec("UPDATE metadata SET value = '21' WHERE key = 'schema_version'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/threads/root-001'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key = 'schema_version'")->fetchColumn());
            assertSame(null, $pdo->query("SELECT agent_response_json FROM posts WHERE post_id = 'root-001'")->fetchColumn());
        } finally { @unlink($database); }
    }

    public function testVersion30StartupRebuildsBeforeServingVerifiedTotals(): void
    {
        $database = sys_get_temp_dir() . '/verified-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec("UPDATE metadata SET value='30' WHERE key='schema_version'");
            $pdo->exec('ALTER TABLE threads DROP COLUMN verified_score_total');
            $pdo->exec("DELETE FROM metadata WHERE key='verified_attribution_enabled'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/threads/root-001'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame('0', $pdo->query("SELECT value FROM metadata WHERE key='verified_attribution_enabled'")->fetchColumn());
            assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM threads WHERE score_total != claimed_score_total OR verified_score_total != claimed_score_total')->fetchColumn());
        } finally { @unlink($database); }
    }

    public function testVersion25StartupBuildsActivityAuthorIndexBeforeServingPage(): void
    {
        $database = sys_get_temp_dir() . '/registration-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec('DROP INDEX activity_author_identity_idx');
            $pdo->exec('DROP INDEX IF EXISTS posts_author_identity_idx');
            $pdo->exec("UPDATE metadata SET value='25' WHERE key='schema_version'");
            $pdo->exec("UPDATE metadata SET value='1137ca6c37e45632a60a8e915488dce0719f19da3cec1526f1d388b01566a7ce' WHERE key='schema_fingerprint'");
            $pdo = null;
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/activity/'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            $plan = $pdo->query("EXPLAIN QUERY PLAN UPDATE activity SET author_label='test', author_is_approved=0 WHERE author_identity_id='openpgp:test'")->fetchAll(PDO::FETCH_ASSOC);
            assertStringContains('USING INDEX activity_author_identity_idx', implode(' ', array_column($plan, 'detail')));
            assertStringNotContains('SCAN activity', implode(' ', array_column($plan, 'detail')));
        } finally { @unlink($database); }
    }

    public function testVersion26StartupBuildsPostAuthorIndexAndPreservesOrSemantics(): void
    {
        $database = sys_get_temp_dir() . '/post-author-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec('DROP INDEX posts_author_identity_idx');
            $previous = array_values(array_filter(\ForumRewrite\ReadModel\ReadModelSchema::statements(), static fn (string $sql): bool => !str_contains($sql, 'posts_author_identity_idx')));
            $pdo->exec("UPDATE metadata SET value='26' WHERE key='schema_version'");
            $pdo->prepare("UPDATE metadata SET value=? WHERE key='schema_fingerprint'")->execute([hash('sha256', implode("\n", $previous))]);
            $pdo = null;
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/activity/'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            $ids = $pdo->query('SELECT post_id FROM posts ORDER BY post_id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare("UPDATE posts SET author_identity_id='openpgp:test', post_score_total=0 WHERE post_id IN (?,?)")->execute($ids);
            $sql = "UPDATE posts SET post_score_total=post_score_total+1 WHERE post_id=? OR author_identity_id='openpgp:test'";
            $plan = $pdo->prepare('EXPLAIN QUERY PLAN ' . $sql);
            $plan->execute([$ids[0]]);
            $details = implode(' ', array_column($plan->fetchAll(PDO::FETCH_ASSOC), 'detail'));
            assertStringContains('MULTI-INDEX OR', $details);
            assertStringContains('posts_author_identity_idx', $details);
            assertStringNotContains('SCAN posts', $details);
            $update = $pdo->prepare($sql);
            $update->execute([$ids[0]]);
            assertSame(2, $update->rowCount());
            assertSame([1, 1], array_map('intval', $pdo->query("SELECT post_score_total FROM posts WHERE author_identity_id='openpgp:test' ORDER BY post_id")->fetchAll(PDO::FETCH_COLUMN)));
        } finally { @unlink($database); }
    }

    public function testVersion27StartupRebuildsBeforeChangedProfileUpdates(): void
    {
        $database = sys_get_temp_dir() . '/profile-query-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $expected = $pdo->query('SELECT identity_id, post_count, thread_count FROM profiles ORDER BY identity_id')->fetchAll(PDO::FETCH_ASSOC);
            $pdo->exec("UPDATE metadata SET value='27' WHERE key='schema_version'");
            $pdo->exec('UPDATE profiles SET post_count=999, thread_count=999');
            $pdo = null;
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/activity/'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame($expected, $pdo->query('SELECT identity_id, post_count, thread_count FROM profiles ORDER BY identity_id')->fetchAll(PDO::FETCH_ASSOC));
        } finally { @unlink($database); }
    }

    public function testVersion28StartupRebuildsBeforeTargetedActivityUpdates(): void
    {
        $database = sys_get_temp_dir() . '/activity-query-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $expected = $pdo->query('SELECT post_id, author_identity_id, author_label, author_is_approved FROM activity ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $pdo->exec("UPDATE metadata SET value='28' WHERE key='schema_version'");
            $pdo->exec("UPDATE activity SET author_label='stale attribution'");
            $pdo = null;
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/activity/'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame($expected, $pdo->query('SELECT post_id, author_identity_id, author_label, author_is_approved FROM activity ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        } finally { @unlink($database); }
    }

    public function testVersion24StartupRebuildsBeforeServingStandardActivityPages(): void
    {
        $database = sys_get_temp_dir() . '/activity-schema-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec("UPDATE metadata SET value='24' WHERE key='schema_version'");
            $pdo->exec("UPDATE activity SET label='stale activity'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            $html = $this->render($app, '/activity/');
            // The startup rebuild swapped in a new file; reopen to read it.
            $pdo = new PDO('sqlite:' . $database);
            assertStringContains('Hello world', $html);
            assertStringNotContains('stale activity', $html);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
        } finally { @unlink($database); }
    }

    public function testVersion22StartupRebuildsBeforeServingLabelRemovalQueries(): void
    {
        $database = sys_get_temp_dir() . '/label-startup-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec("UPDATE metadata SET value='22' WHERE key='schema_version'");
            $pdo->exec("UPDATE threads SET thread_labels_json='[\"pinned\"]' WHERE root_post_id='root-001'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/threads/root-001'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame('["bug","needs-review"]', $pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id='root-001'")->fetchColumn());
        } finally { @unlink($database); }
    }

    public function testVersion18StartupRebuildsRetractionAttributionBeforeServingPage(): void
    {
        $directory = sys_get_temp_dir() . '/forum-retraction-schema-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        $database = $directory . '/index.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec('ALTER TABLE posts DROP COLUMN retraction_attribution');
            $pdo->exec('ALTER TABLE threads DROP COLUMN retraction_attribution');
            $pdo->exec("UPDATE metadata SET value = '18' WHERE key = 'schema_version'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/threads/root-001'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key = 'schema_version'")->fetchColumn());
            assertSame(null, $pdo->query("SELECT retraction_attribution FROM posts WHERE post_id = 'root-001'")->fetchColumn());
            assertSame(null, $pdo->query("SELECT retraction_attribution FROM threads WHERE root_post_id = 'root-001'")->fetchColumn());
        } finally { $this->deleteTree($directory); }
    }

    public function testVersion17StartupRebuildsRetractionClassificationBeforeServingPage(): void
    {
        $directory = sys_get_temp_dir() . '/forum-retraction-schema-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        $database = $directory . '/index.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec('ALTER TABLE posts DROP COLUMN retraction_class');
            $pdo->exec('ALTER TABLE threads DROP COLUMN retraction_class');
            $pdo->exec("UPDATE metadata SET value = '17' WHERE key = 'schema_version'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/threads/root-001'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key = 'schema_version'")->fetchColumn());
            assertSame(null, $pdo->query("SELECT retraction_class FROM posts WHERE post_id = 'root-001'")->fetchColumn());
            assertSame(null, $pdo->query("SELECT retraction_class FROM threads WHERE root_post_id = 'root-001'")->fetchColumn());
        } finally { $this->deleteTree($directory); }
    }

    public function testVersion16StartupRebuildsReactionEvidenceBeforeServingPage(): void
    {
        $directory = sys_get_temp_dir() . '/forum-reaction-schema-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        $database = $directory . '/index.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $database, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $pdo->exec('DROP TABLE reaction_signatures');
            $pdo->exec("UPDATE metadata SET value = '16' WHERE key = 'schema_version'");
            $app = new Application(dirname(__DIR__), $this->repositoryRoot, $database);
            assertStringContains('Hello world', $this->render($app, '/threads/root-001'));
            $pdo = new PDO('sqlite:' . $database);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key = 'schema_version'")->fetchColumn());
            assertSame('unsigned', $pdo->query("SELECT signature_status FROM reaction_signatures WHERE source_path = 'records/thread-labels/thread-label-20260415153000-ab12cd34.txt'")->fetchColumn());
        } finally {
            $this->deleteTree($directory);
        }
    }

    public function testRequestRebuildsReadModelMissingSchemaFingerprint(): void
    {
        $directory = sys_get_temp_dir() . '/forum-rewrite-schema-fingerprint-' . bin2hex(random_bytes(6));
        $databasePath = $directory . '/read-model.sqlite3';
        mkdir($directory, 0700, true);

        try {
            (new ReadModelBuilder($this->repositoryRoot, $databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $databasePath);
            $storedVersion = $pdo->query("SELECT value FROM metadata WHERE key = 'schema_version'")->fetchColumn();
            $pdo->exec("DELETE FROM metadata WHERE key = 'schema_fingerprint'");

            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);
            $response = $this->render($application, '/threads/root-001');
            $metadata = ReadModelMetadata::readMetadata(new PDO('sqlite:' . $databasePath));

            assertStringContains('Hello world', $response);
            assertSame($storedVersion, $metadata['schema_version']);
            assertSame(true, ReadModelMetadata::hasExpectedSchemaIdentity($metadata));
            assertSame('schema_identity_mismatch', $metadata['rebuild_reason']);
        } finally {
            @unlink($databasePath);
            @unlink($databasePath . '-journal');
            @unlink($directory . '/read_model_stale.json');
            @rmdir($directory);
        }
    }

    public function testRebuildCommandExplainsSqliteSidecarPromotionFailure(): void
    {
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-rebuild-sidecar-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            (new ReadModelBuilder($this->repositoryRoot, $databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            file_put_contents($databasePath . '-journal', 'test journal');

            $command = sprintf(
                'php %s %s %s 2>&1',
                escapeshellarg(__DIR__ . '/../scripts/rebuild_read_model.php'),
                escapeshellarg($this->repositoryRoot),
                escapeshellarg($databasePath),
            );
            exec($command, $output, $exitCode);
            $text = implode("\n", $output);

            assertSame(1, $exitCode);
            assertStringContains('Read-model rebuild failed while promoting the read-model candidate', $text);
            assertStringContains('A SQLite sidecar prevents safe read-model promotion', $text);
            assertStringContains('Do not delete the sidecar manually', $text);
            assertStringNotContains('PHP Fatal error', $text);
        } finally {
            @unlink($databasePath);
            @unlink($databasePath . '-journal');
        }
    }

    public function testRebuildDiagnosisAndRecoveryArchiveSQLiteSidecarsBeforeRebuilding(): void
    {
        // Own directory: the rebuild lock sits beside the database, and this test asserts it is free.
        $databaseDirectory = sys_get_temp_dir() . '/forum-rewrite-rebuild-recovery-' . bin2hex(random_bytes(6));
        mkdir($databaseDirectory);
        $databasePath = $databaseDirectory . '/read-model.sqlite3';
        $recoveryDirectory = null;
        try {
            (new ReadModelBuilder($this->repositoryRoot, $databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            file_put_contents($databasePath . '-journal', 'test journal');

            $diagnoseCommand = sprintf(
                '%s rebuild diagnose %s %s 2>&1',
                escapeshellarg(__DIR__ . '/../v3'),
                escapeshellarg($this->repositoryRoot),
                escapeshellarg($databasePath),
            );
            exec($diagnoseCommand, $diagnoseOutput, $diagnoseExitCode);
            $diagnoseText = implode("\n", $diagnoseOutput);

            assertSame(0, $diagnoseExitCode);
            assertStringContains('Read-model SQLite diagnosis', $diagnoseText);
            assertStringContains('SQLite sidecars:', $diagnoseText);
            assertStringContains('Next action: ./v3 rebuild recover --confirm', $diagnoseText);

            $recoverCommand = sprintf(
                '%s rebuild recover --confirm %s %s 2>&1',
                escapeshellarg(__DIR__ . '/../v3'),
                escapeshellarg($this->repositoryRoot),
                escapeshellarg($databasePath),
            );
            exec($recoverCommand, $recoverOutput, $recoverExitCode);
            $recoverText = implode("\n", $recoverOutput);
            foreach (explode("\n", $recoverText) as $line) {
                $prefix = 'Archived the live read-model database and sidecars: ';
                if (str_starts_with($line, $prefix)) {
                    $recoveryDirectory = substr($line, strlen($prefix));
                    break;
                }
            }

            assertSame(0, $recoverExitCode, $recoverText);
            assertTrue($recoveryDirectory !== null && is_dir($recoveryDirectory));
            assertTrue(is_file($recoveryDirectory . '/snapshot/' . basename($databasePath)));
            assertTrue(is_file($recoveryDirectory . '/retired/' . basename($databasePath . '-journal')));
            assertTrue(is_file($databasePath));
            assertTrue(!is_file($databasePath . '-journal'));
        } finally {
            if ($recoveryDirectory !== null) {
                $this->deleteTree($recoveryDirectory);
            }
            $this->deleteTree($databaseDirectory);
        }
    }

    public function testBuildStaticCommandReportsProgressAndArtifactSummary(): void
    {
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-build-static-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-build-static-artifacts-' . bin2hex(random_bytes(6));
        $command = sprintf(
            'php %s %s %s %s 2>&1',
            escapeshellarg(__DIR__ . '/../scripts/build_static_artifacts.php'),
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($databasePath),
            escapeshellarg($artifactRoot),
        );

        try {
            exec($command, $output, $exitCode);
            $text = implode("\n", $output);

            assertSame(0, $exitCode, $text);
            assertStringContains('Starting static HTML release build', $text);
            assertStringContains("Repository: {$this->repositoryRoot}", $text);
            assertStringContains("Database: {$databasePath}", $text);
            assertStringContains("Static artifact root: {$artifactRoot}", $text);
            assertStringContains('[1/4] Building and validating a read-model candidate...', $text);
            assertStringContains('[1/4] Read model: index posts...', $text);
            assertStringContains('[1/4] Read model: parsing post records (0/', $text);
            assertStringContains('[1/4] Read-model candidate is ready.', $text);
            assertStringContains('[2/4] Rendering static HTML and fingerprinted assets...', $text);
            assertStringContains('[2/4] Fingerprinting and copying assets referenced by rendered pages...', $text);
            assertStringContains('[2/4] Rendering shared pages (1/11): /.', $text);
            assertStringNotContains('Rendering documentation', $text);
            assertStringNotContains('Reusing documentation', $text);
            assertStringContains('./v3 docs publish', $text);
            assertStringContains('Skipping individual thread and post pages', $text);
            assertStringContains('Skipping profile pages', $text);
            assertSame([], glob($artifactRoot . '/current/profiles/*.html') ?: []);
            assertStringNotContains('Rendering thread pages', $text);
            assertStringNotContains('Rendering post pages', $text);
            assertFalse(is_file($artifactRoot . '/current/threads/root-001.html'));
            assertFalse(is_file($artifactRoot . '/current/posts/root-001.html'));
            assertTrue(is_file($artifactRoot . '/current/offline/snapshot.sqlite3'));
            assertStringContains('[2/4] Static release is ready:', $text);
            assertStringContains('Static artifacts:', $text);
            assertStringContains('[3/4] Promoting the read model...', $text);
            assertStringContains('[3/4] Read model promoted.', $text);
            assertStringContains('[4/4] Activating the static release...', $text);
            assertStringContains('[4/4] Static release activated.', $text);
            assertStringContains('Built and activated static HTML release', $text);
            assertStringContains('Elapsed:', $text);
            assertOrdered($text, '[1/4] Building', '[2/4] Rendering');
            assertOrdered($text, '[2/4] Rendering', '[3/4] Promoting');
            assertOrdered($text, '[3/4] Promoting', '[4/4] Activating');
        } finally {
            @unlink($databasePath);
            $this->deleteTree($artifactRoot);
        }
    }

    public function testBuildStaticHelpDoesNotTreatOptionsAsRepositoryPaths(): void
    {
        $command = escapeshellarg(__DIR__ . '/../v3') . ' build-static --help 2>&1';
        exec($command, $output, $exitCode);
        $text = implode("\n", $output);

        assertSame(0, $exitCode, $text);
        assertStringContains('Usage:', $text);
        assertStringContains('./v3 build-static --shared-only', $text);
        assertStringNotContains('Starting static HTML release build', $text);
        assertStringNotContains('Repository: --help', $text);
    }

    public function testSharedStaticRefreshCommandKeepsDetailArtifactsWithoutRebuildingTheReadModel(): void
    {
        $previousStaticDetails = getenv('FORUM_STATIC_DETAIL_PAGES_ENABLED');
        putenv('FORUM_STATIC_DETAIL_PAGES_ENABLED=true');
        try {
            $databasePath = sys_get_temp_dir() . '/forum-rewrite-static-shared-' . bin2hex(random_bytes(6)) . '.sqlite3';
            $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-static-shared-artifacts-' . bin2hex(random_bytes(6));

            try {
                (new ReadModelBuilder(
                    $this->repositoryRoot,
                    $databasePath,
                    new CanonicalRecordRepository($this->repositoryRoot),
                ))->rebuild();
                $publisher = new StaticArtifactReleasePublisher(dirname(__DIR__), $this->repositoryRoot, $artifactRoot);
                $initialRelease = $publisher->build($databasePath);
                $publisher->activate($initialRelease);
                $detailArtifact = $artifactRoot . '/current/threads/root-001.html';
                $detailContents = (string) file_get_contents($detailArtifact);

                $command = sprintf(
                    'php %s %s %s %s 2>&1',
                    escapeshellarg(__DIR__ . '/../scripts/refresh_static_shared_artifacts.php'),
                    escapeshellarg($this->repositoryRoot),
                    escapeshellarg($databasePath),
                    escapeshellarg($artifactRoot),
                );
                exec($command, $output, $exitCode);
                $text = implode("\n", $output);

                assertSame(0, $exitCode, $text);
                assertStringContains('Starting shared static release refresh', $text);
                assertStringContains('does not rebuild the read model', $text);
                assertStringContains('[1/2] Rendering shared pages (11/11): /recent/.', $text);
                assertStringNotContains('Reusing documentation', $text);
                assertStringNotContains('Rendering documentation', $text);
                assertStringContains('[2/2] Shared static release activated.', $text);
                assertStringNotContains('Rendering thread pages', $text);
                assertStringNotContains('Rendering post pages', $text);
                assertStringNotContains('Read model: index posts', $text);
                assertTrue(is_link($artifactRoot . '/current'));
                assertSame($detailContents, (string) file_get_contents($artifactRoot . '/current/threads/root-001.html'));
                assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/current/index.html'));
                assertStringContains('self.__forumBrowserRuntime = {"namespace":"zenmemes"', (string) file_get_contents($artifactRoot . '/current/service_worker.js'));
            } finally {
                @unlink($databasePath);
                $this->deleteTree($artifactRoot);
            }
        } finally {
            putenv($previousStaticDetails === false
                ? 'FORUM_STATIC_DETAIL_PAGES_ENABLED'
                : 'FORUM_STATIC_DETAIL_PAGES_ENABLED=' . $previousStaticDetails);
        }
    }

    public function testApprovedPrivateSessionCanViewOwnProfileAndBoard(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');

        try {
            TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

            $databasePath = sys_get_temp_dir() . '/forum-rewrite-private-session-' . bin2hex(random_bytes(6)) . '.sqlite3';
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);
            $profile = $this->render($application, '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
            $board = $this->render($application, '/');
            $authStatus = $this->render($application, '/api/auth_status');

            assertStringContains('<h2>Threads</h2>', $profile);
            assertStringContains('Approval details', $profile);
            assertStringContains('Board', $board);
            assertStringContains('<h1>#bug</h1>', $this->render($application, '/tags/BuG/'));
            assertStringContains('/assets/auth_navigation.', $board);
            assertSame(1, preg_match('/^status=authenticated\noperator=[01]\n$/', $authStatus));
        } finally {
            TestViewerSession::reset();
            @unlink($databasePath ?? '');
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testApprovedPublicSessionIsResumedForBoardAndInvite(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;

$databasePath = sys_get_temp_dir() . '/forum-rewrite-public-session-' . bin2hex(random_bytes(6)) . '.sqlite3';

try {
    TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

    $application = new Application($argv[1], $argv[2], $databasePath);
    ob_start();
    $application->handle('GET', '/');
    $board = (string) ob_get_clean();
    ob_start();
    $application->handle('GET', '/invites/');
    $invites = (string) ob_get_clean();
    $qrScript = \ForumRewrite\Host\AssetFingerprint::fingerprintedPath($argv[1] . '/public', '/assets/qrcode-generator.js');
    $issueScript = \ForumRewrite\Host\AssetFingerprint::fingerprintedPath($argv[1] . '/public', '/assets/invite_issuance.js');
    if (!str_contains($invites, 'src="' . $qrScript . '"')
        || strpos($invites, $qrScript) > strpos($invites, $issueScript)
        || !str_contains($invites, 'data-role="invitation-qr" hidden')
        || str_contains($board, $qrScript)) {
        throw new RuntimeException('Invite QR assets/result were not wired exclusively to the invite page.');
    }
    ob_start();
    $application->handle('GET', '/api/auth_status');
    $authStatus = (string) ob_get_clean();
    ob_start();
    $application->handle('POST', '/api/prepare_invitation');
    $invitationPreparation = (string) ob_get_clean();

    if (!str_contains($board, 'href="/invites/" data-member-only data-invite-navigation>Invite</a>')
        || !str_contains($invites, '<h1>Generate invite</h1>')
        || preg_match('/^status=authenticated\noperator=[01]\n$/', $authStatus) !== 1
        || str_contains($invitationPreparation, 'Only authenticated approved users can issue invitations.')) {
        throw new RuntimeException('Public session was not resumed for Board and Invite.');
    }
} finally {
    TestViewerSession::reset();
    @unlink($databasePath);
}
PHP;
        $command = sprintf(
            'php -r %s %s %s',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg($this->repositoryRoot),
        );
        exec($command . ' 2>&1', $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testChangingTheActiveProfilePreservesThePublicSession(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;

$databasePath = sys_get_temp_dir() . '/forum-rewrite-profile-switch-' . bin2hex(random_bytes(6)) . '.sqlite3';
$profileIds = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);

try {
    TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

    foreach ($profileIds as $profileId) {
        putenv('FORUM_SITE_ID=' . $profileId);
        TestViewerSession::nextRequest();
        $application = new Application($argv[1], $argv[2], $databasePath);
        ob_start();
        $application->handle('GET', '/api/auth_status');
        $authStatus = (string) ob_get_clean();
        if (preg_match('/^status=authenticated\noperator=[01]\n$/', $authStatus) !== 1) {
            throw new RuntimeException('Profile switch lost the public session for ' . $profileId . '.');
        }
    }
} finally {
    putenv('FORUM_SITE_ID');
    TestViewerSession::reset();
    @unlink($databasePath);
}
PHP;
        $command = sprintf(
            'php -r %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg($this->repositoryRoot),
            escapeshellarg(json_encode(array_keys(ProfileRegressionContract::all()), JSON_THROW_ON_ERROR)),
        );
        exec($command . ' 2>&1', $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testAnonymousPublicBoardDoesNotStartViewerSession(): void
    {
        $previousCookie = $_COOKIE;
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-public-anonymous-' . bin2hex(random_bytes(6)) . '.sqlite3';

        try {
            $_COOKIE = [];
            TestViewerSession::reset();
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);

            $sessionsBefore = $this->viewerSessionRowCount();
            $board = $this->render($application, '/');

            // A keyless reader gets no session: no cookie to send and nothing stored.
            assertSame(['', ''], [TestViewerSession::identityId(), TestViewerSession::cookie()[1]]);
            assertSame($sessionsBefore, $this->viewerSessionRowCount());
            // Invite is in every viewer's HTML and hidden until the client remembers an approved identity.
            assertStringContains('href="/invites/" data-member-only data-invite-navigation>Invite</a>', $board);
            assertStringContains('data-public-auth-resume="true"', $board);
            assertFingerprintedAsset($board, 'private_site_auth.js');
            $themeToggleScript = strrpos($board, '/assets/theme_toggle.');
            $openPgpLoaderScript = strrpos($board, '/assets/openpgp_loader.');
            assertTrue(
                $themeToggleScript !== false
                    && $openPgpLoaderScript !== false
                    && $themeToggleScript < $openPgpLoaderScript,
                'Theme controls must initialize before the OpenPGP loader.'
            );
        } finally {
            TestViewerSession::reset();
            $_COOKIE = $previousCookie;
            @unlink($databasePath);
        }
    }

    public function testPublicNotFoundPageDoesNotAttemptIdentityResume(): void
    {
        $previousCookie = $_COOKIE;
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-public-not-found-' . bin2hex(random_bytes(6)) . '.sqlite3';

        try {
            $_COOKIE = [];
            TestViewerSession::reset();
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);

            $notFound = $this->render($application, '/missing-route');

            assertStringContains('<h1>Not Found</h1>', $notFound);
            assertStringNotContains('data-public-auth-resume="true"', $notFound);
            assertStringNotContains('private_site_auth.', $notFound);
        } finally {
            TestViewerSession::reset();
            $_COOKIE = $previousCookie;
            @unlink($databasePath);
        }
    }

    public function testPrivateViewerSessionCookiePersistsAcrossBrowserRestart(): void
    {
        // The session and its cookie both last 400 days unless the member signs out.
        assertSame(34560000, \ForumRewrite\Session\ViewerSessionStore::LIFETIME_SECONDS);
        $before = time();
        TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
        try {
            [, $token] = TestViewerSession::cookie();
            $store = new \ForumRewrite\Session\ViewerSessionStore(\ForumRewrite\Session\ViewerSessionDatabaseConfig::open('', ['VIEWER_SESSION_DATABASE_PATH' => (string) getenv('VIEWER_SESSION_DATABASE_PATH')]));
            $expiresAt = $store->resolve($token)?->expiresAt ?? 0;
            assertTrue($expiresAt >= $before + 34560000, 'Session must last the full cookie lifetime.');
            assertSame($expiresAt, \ForumRewrite\Session\ViewerSessionCookie::attributes(false, $expiresAt)['expires']);
        } finally {
            TestViewerSession::reset();
        }
    }

    public function testAppSessionsSurviveIdleSignOutAndSchemeBoundaries(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        $previousServer = $_SERVER;
        $previousCookie = $_COOKIE;
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        $member = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-app-sessions-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $status = function () use ($databasePath): string {
            return $this->render(new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath), '/api/auth_status');
        };

        try {
            $_COOKIE = [];
            unset($_SERVER['HTTPS']);

            // Idle three hours, far past PHP's old 24-minute default: still signed in.
            $path = (string) getenv('VIEWER_SESSION_DATABASE_PATH');
            $past = new \ForumRewrite\Session\ViewerSessionStore(
                \ForumRewrite\Session\ViewerSessionDatabaseConfig::open('', ['VIEWER_SESSION_DATABASE_PATH' => $path]),
                static fn (): int => time() - 3 * 3600,
            );
            $_COOKIE = ['v3_session' => $past->signIn($member)->token];
            assertSame(1, preg_match('/^status=authenticated\noperator=[01]\n$/', $status()));

            // A stale PHP session cookie neither helps nor hurts.
            $_COOKIE['PHPSESSID'] = 'leftover-from-php-sessions';
            assertSame(1, preg_match('/^status=authenticated\noperator=[01]\n$/', $status()));

            // The http cookie never signs in an https request.
            $_SERVER['HTTPS'] = 'on';
            assertSame("status=unauthenticated\n", $status());
            unset($_SERVER['HTTPS']);

            // Sign-out ends the session on the server, so a copy of the cookie stops working.
            $copy = $_COOKIE['v3_session'];
            $this->renderMethod(new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath), 'POST', '/api/clear_identity');
            $_COOKIE = ['v3_session' => $copy];
            assertSame("status=unauthenticated\n", $status());
        } finally {
            TestViewerSession::reset();
            $_COOKIE = $previousCookie;
            $_SERVER = $previousServer;
            @unlink($databasePath);
            putenv($previousFlag === false ? 'FORUM_APPROVED_MEMBERS_ONLY' : 'FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
        }
    }

    public function testAuthenticationChallengeNeedsNoSessionAndSurvivesAFailedAttempt(): void
    {
        $previousPost = $_POST;
        $previousCookie = $_COOKIE;
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-app-challenge-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            $_COOKIE = [];
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);
            $response = $this->render($application, '/api/auth_challenge');
            assertSame(1, preg_match('/^challenge=([a-f0-9]{64})$/m', $response, $match));
            // No cookie was needed to get a challenge, and none is needed to answer it.
            assertSame([], $_COOKIE);
            $_POST = ['identity_id' => 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', 'challenge' => $match[1], 'detached_signature' => 'invalid'];
            assertStringContains('error=Identity signature verification failed.', $this->renderMethod($application, 'POST', '/api/authenticate_identity'));
            // A failed signature does not use the challenge up.
            assertStringContains('error=Identity signature verification failed.', $this->renderMethod($application, 'POST', '/api/authenticate_identity'));
            $_POST['challenge'] = str_repeat('0', 64);
            assertStringContains('error=Authentication challenge is missing or expired.', $this->renderMethod($application, 'POST', '/api/authenticate_identity'));
        } finally {
            $_POST = $previousPost;
            $_COOKIE = $previousCookie;
            @unlink($databasePath);
        }
    }

    public function testInviteNavigationHighlightsOnlyInvite(): void
    {
        $renderer = new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates');
        $html = $renderer->renderLayout(
            'Invite',
            '<main></main>',
            'invite',
            viewerProfile: ['is_approved' => 1, '_authenticated_identity' => true],
        );

        assertStringContains('class="nav-link" href="/account/key/">Account</a>', $html);
        assertStringContains('class="nav-link is-active" href="/invites/" data-member-only data-invite-navigation>Invite</a>', $html);
    }

    public function testClearingIdentityRevokesApprovedPrivateSession(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        $previousCookie = $_COOKIE;
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');

        try {
            TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

            $databasePath = sys_get_temp_dir() . '/forum-rewrite-private-clear-identity-' . bin2hex(random_bytes(6)) . '.sqlite3';
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);

            assertStringContains('class="nav-link is-active" href="/threads/">Board</a>', $this->render($application, '/'));

            $response = $this->renderMethod($application, 'POST', '/api/clear_identity');
            $boardAfterClear = $this->render($application, '/');
            $authStatusAfterClear = $this->render($application, '/api/auth_status');
            $aboutAfterClear = $this->render($application, '/about/');
            $ownProfileAfterClear = $this->render(
                $application,
                '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
            );
            $lobbyAfterClear = $this->render($application, '/lobby/');

            assertStringContains("status=ok\n", $response);
            assertSame("status=unauthenticated\n", $authStatusAfterClear);
            assertSame('guest', $_COOKIE['identity_hint'] ?? null);
            // A cleared-but-not-reauthenticated session hasn't been confirmed
            // either way (no authenticated_identity_id this session), so
            // protected GET pages give the browser key a chance to silently
            // resume before assuming the viewer needs to register - the same
            // treatment any other stale/unconfirmed session gets.
            assertStringContains('<h1 class="requires-script">Reconnecting</h1>', $boardAfterClear);
            assertStringContains('data-auth-return-to="/"', $boardAfterClear);
            assertStringContains('<h1 class="requires-script">Reconnecting</h1>', $aboutAfterClear);
            assertStringContains('data-auth-return-to="/about/"', $aboutAfterClear);
            assertStringContains('<h2>Threads</h2>', $ownProfileAfterClear);
            assertStringContains('Sign in again</a> to enter the site.', $lobbyAfterClear);
            assertStringContains(
                'class="nav-link" href="/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954">Profile</a>',
                $lobbyAfterClear,
            );
            assertStringNotContains('href="/threads/">Board</a>', $lobbyAfterClear);
        } finally {
            $_COOKIE = $previousCookie;
            TestViewerSession::reset();
            @unlink($databasePath ?? '');
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testPrivateAuthenticationEndpointReachesSignatureVerifier(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        $previousPost = $_POST;
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');

        try {
            $challenge = TestViewerSession::challenge();

            $_POST = [
                'identity_id' => 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
                'challenge' => $challenge,
                'detached_signature' => 'invalid detached signature',
            ];
            $databasePath = sys_get_temp_dir() . '/forum-rewrite-private-auth-' . bin2hex(random_bytes(6)) . '.sqlite3';
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);

            $response = $this->renderMethod($application, 'POST', '/api/authenticate_identity');

            assertStringContains('error=Identity signature verification failed.', $response);
        } finally {
            $_POST = $previousPost;
            TestViewerSession::reset();
            @unlink($databasePath ?? '');
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testPrivateLobbyOnlyExposesLobbyAccountAndAuthenticationSurfaces(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-private-lobby-' . bin2hex(random_bytes(6)) . '.sqlite3';

        try {
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);
            $lobby = $this->render($application, '/lobby/');
            $account = $this->render($application, '/account/key/');
            assertStringContains('<h1>Lobby</h1>', $lobby);
            assertStringContains('class="nav-link is-active" href="/lobby/"', $lobby);
            assertStringContains('class="nav-link" href="/account/key/"', $lobby);
            assertStringNotContains('href="/threads/">Board</a>', $lobby);
            assertStringNotContains('href="/about/">About</a>', $lobby);
            assertStringNotContains('href="/users/">Users</a>', $lobby);
            assertStringNotContains('href="/tools/">Tools</a>', $lobby);
            assertStringContains('<h1>Account</h1>', $account);
            assertStringContains('data-profile-link-authorized="0"', $account);
            assertStringContains('data-role="profile-link-wrap" hidden', $account);
            assertStringContains('class="nav-link" href="/lobby/"', $account);
            assertStringContains('class="nav-link is-active" href="/account/key/"', $account);
            assertStringNotContains('href="/threads/">Board</a>', $account);
            $threadResume = $this->render($application, '/threads/root-001');
            assertStringContains('<h1 class="requires-script">Reconnecting</h1>', $threadResume);
            assertStringContains('data-auth-return-to="/threads/root-001"', $threadResume);
            $boardResume = $this->render($application, '/?view=recent');
            assertStringContains('data-auth-return-to="/?view=recent"', $boardResume);
            foreach (['/user/guest', '/forte/user/guest', '/source/current/records/approval-acceptances/example.json', '/source/current/records/approval-acceptances/example.txt'] as $route) {
                $restricted = $this->render($application, $route);
                assertStringNotContains('Account key history', $restricted);
                assertStringNotContains('actor_identity_id', $restricted);
                assertTrue(str_contains($restricted, 'Reconnecting') || str_contains($restricted, 'pending approval'));
            }
            $profileResume = $this->render($application, '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954?tab=activity');
            assertStringContains('data-auth-return-to="/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954?tab=activity"', $profileResume);
            // API routes answer members-only denials with JSON access_denied (single-request posting API, 2026-10-30).
            $profileApi = $this->render($application, '/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
            assertSame('access_denied', json_decode($profileApi, true)['code'] ?? null, $profileApi);
            assertStringNotContains('Username:', $profileApi);
            $username = $this->render($application, '/api/get_username?username=guest');
            assertSame('access_denied', json_decode($username, true)['code'] ?? null, $username);
            assertStringNotContains('Approved-Keys', $username);
            assertStringContains('<h1 class="requires-script">Reconnecting</h1>', $this->render($application, '/backup/'));
            assertStringContains('Your access is pending approval. Once you are fully authenticated, you can access this page.', $this->render($application, '/?format=rss'));
            assertStringContains('Identity not found.', $this->renderMethod($application, 'POST', '/api/prepare_invitation_redemption'));
            assertStringContains('There is no page at this address.', $this->render($application, '/asdf'));
        } finally {
            TestViewerSession::reset();
            @unlink($databasePath);
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testPrivateForteRoutesRecoverExpiredSessionsInsteadOfReturningFalseNotFound(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-private-forte-resume-' . bin2hex(random_bytes(6)) . '.sqlite3';

        try {
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $databasePath);
            foreach ([
                '/tags/BuG',
                '/tags/BUG/',
                '/forte?selected=root-001',
                '/forte/users/?page=2',
                '/forte/activity/?view=content',
                '/forte/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
                '/forte/user/forum-user',
            ] as $path) {
                $resume = $this->render($application, $path);
                assertStringContains('<h1 class="requires-script">Reconnecting</h1>', $resume);
                assertStringContains('data-auth-return-to="' . $path . '"', $resume);
                assertStringNotContains('There is no page at this address.', $resume);
            }

            foreach ([
                '/api/forte_activity_page?view=all',
                '/api/forte_commit_detail?sha=abc123',
                '/api/forte_thread_detail?thread_id=root-001',
                '/api/get_forte_content_summary?post_id=root-001',
            ] as $path) {
                $response = $this->render($application, $path);
                // Members-only API denials are JSON access_denied (single-request posting API, 2026-10-30).
                assertSame('access_denied', json_decode($response, true)['code'] ?? null, $path . ': ' . $response);
                assertStringNotContains('There is no page at this address.', $response);
            }

            TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

            assertStringContains('Forte', $this->render($application, '/forte/users/'));
            assertStringContains('There is no page at this address.', $this->render($application, '/forte/not-a-route'));
        } finally {
            TestViewerSession::reset();
            @unlink($databasePath);
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testPendingPrivateSessionNavigationOnlyShowsLobbyOwnProfileAndAccount(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-private-pending-nav-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory($this->repositoryRoot, $repositoryRoot);
        $this->deleteDirectoryContents($repositoryRoot . '/records/approval-seeds');
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-private-pending-nav-' . bin2hex(random_bytes(6)) . '.sqlite3';

        try {
            TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $lobby = $this->render($application, '/lobby/');
            $root = $this->render($application, '/');

            assertStringContains('class="nav-link is-active" href="/lobby/"', $lobby);
            assertStringContains(
                'class="nav-link" href="/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954">Profile</a>',
                $lobby,
            );
            assertStringContains('class="nav-link" href="/account/key/"', $lobby);
            assertStringNotContains('href="/threads/">Board</a>', $lobby);
            assertStringNotContains('href="/about/">About</a>', $lobby);
            assertStringNotContains('href="/users/">Users</a>', $lobby);
            assertStringNotContains('href="/tools/">Tools</a>', $lobby);
            assertStringContains('Entering lobby.', $root);
        } finally {
            TestViewerSession::reset();
            $this->deleteTree($repositoryRoot);
            @unlink($databasePath);
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testAssetFingerprintPathsUseContentHashFilenames(): void
    {
        $publicRoot = dirname(__DIR__) . '/public';

        $siteCssPath = AssetFingerprint::fingerprintedPath($publicRoot, '/assets/site.css');
        assertStringMatches('#^/assets/site\.[a-f0-9]{12}\.css$#', $siteCssPath);
        assertSame($publicRoot . '/assets/site.css', AssetFingerprint::sourcePathForFingerprint($publicRoot, $siteCssPath));
        assertSame(null, AssetFingerprint::sourcePathForFingerprint($publicRoot, '/assets/site.000000000000.css'));
    }

    public function testPageThemeIsMarkedOnItsOwnPageOnly(): void
    {
        $previousCookie = $_COOKIE;
        $publicRoot = dirname(__DIR__) . '/public';
        $path = '/threads/thread-20261102152258-25e82c97/';
        $renderer = new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates', requestPath: static function () use (&$path): string {
            return $path;
        });

        try {
            $_COOKIE = ['theme-hint' => 'word97'];
            $html = $renderer->renderLayout('Cookies', '<main></main>', 'board');
            assertStringContains('data-page-theme="engagify" data-page-path="/threads/thread-20261102152258-25e82c97"', $html);
            // The page theme's stylesheet loads first, ahead of the viewer's hint.
            // Engagify shares Gloss's stylesheet.
            assertStringContains('href="' . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/theme-gloss.css') . '" fetchpriority="high"', $html);
            assertStringContains("'-page-exit:'", $html);
            assertStringContains('"engagify":"' . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/theme-engagify.js') . '"', $html);

            $path = '/threads/';
            $other = $renderer->renderLayout('Board', '<main></main>', 'board');
            assertStringNotContains('data-page-theme=', $other);
            assertStringContains('href="' . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/theme-word97.css') . '" fetchpriority="high"', $other);
        } finally {
            $_COOKIE = $previousCookie;
        }
    }

    public function testLayoutUsesOnlyAValidatedThemeHintForTheInitialStylesheet(): void
    {
        $previousCookie = $_COOKIE;
        $renderer = new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates');
        $publicRoot = dirname(__DIR__) . '/public';

        try {
            $_COOKIE = ['theme-hint' => 'word97'];
            $hintedHtml = $renderer->renderLayout('Theme', '<main></main>', 'board');

            assertStringContains(
                'id="theme-stylesheet" rel="stylesheet" href="'
                . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/theme-word97.css')
                . '" fetchpriority="high"',
                $hintedHtml
            );
            assertStringContains('var themeStylesheetPaths = ', $hintedHtml);
            assertStringContains('window.forumThemeScriptPaths = ', $hintedHtml);
            assertStringContains("document.getElementById('theme-stylesheet')", $hintedHtml);
            assertStringContains('data-theme-hint-cookie="theme-hint"', $hintedHtml);
            assertStringContains('window.forumUpdateThemeHint = updateThemeHint;', $hintedHtml);
            assertStringContains(
                '"openpgpV6":"' . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/openpgp.min.js') . '"',
                $hintedHtml,
            );
            assertStringContains(
                '"openpgpV5":"' . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/openpgp.v5.11.3.min.js') . '"',
                $hintedHtml,
            );

            $_COOKIE = ['theme-hint' => 'windark'];
            $legacyHintHtml = $renderer->renderLayout('Theme', '<main></main>', 'board');

            assertStringContains(
                'id="theme-stylesheet" rel="stylesheet" href="'
                . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/theme-midnight.css')
                . '" fetchpriority="high"',
                $legacyHintHtml
            );

            $_COOKIE = ['theme-hint' => 'auto'];
            $invalidHintHtml = $renderer->renderLayout('Theme', '<main></main>', 'board');

            // Without a usable hint, ZenMemes starts on its Auto light theme, Gloss.
            assertStringContains(
                'id="theme-stylesheet" rel="stylesheet" href="'
                . AssetFingerprint::fingerprintedPath($publicRoot, '/assets/theme-gloss.css')
                . '" fetchpriority="high"',
                $invalidHintHtml
            );
        } finally {
            $_COOKIE = $previousCookie;
        }
    }

    public function testThemeToggleWarmsAlternateThemeStylesheetsAtLowPriority(): void
    {
        $script = file_get_contents(dirname(__DIR__) . '/public/assets/theme_toggle.js');

        assertSame(true, $script !== false);
        assertStringContains('function warmAlternateThemes()', (string) $script);
        assertStringContains('window.requestIdleCallback(warmAlternateThemes, { timeout: 1000 });', (string) $script);
        assertStringContains('link.setAttribute("fetchpriority", highPriority ? "high" : "low");', (string) $script);
        assertStringContains('data-theme-loading', (string) $script);
    }

    public function testAssetFingerprintDistinguishesCurrentAndStaleAssetPaths(): void
    {
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-fingerprint-' . bin2hex(random_bytes(6));
        mkdir($publicRoot . '/assets', 0777, true);
        file_put_contents($publicRoot . '/assets/example.css', 'body { color: red; }');

        try {
            $currentPath = AssetFingerprint::fingerprintedPath($publicRoot, '/assets/example.css');
            $recursivePath = substr($currentPath, 0, -4) . '.000000000000.css';
            assertSame($publicRoot . '/assets/example.css', AssetFingerprint::sourcePathForFingerprint($publicRoot, $currentPath));
            assertSame(null, AssetFingerprint::sourcePathForFingerprint($publicRoot, '/assets/example.000000000000.css'));
            assertSame(null, AssetFingerprint::sourcePathForFingerprint($publicRoot, $recursivePath));
            assertSame($currentPath, AssetFingerprint::replacementPathForFingerprint($publicRoot, '/assets/example.000000000000.css'));
            assertSame($currentPath, AssetFingerprint::replacementPathForFingerprint($publicRoot, $recursivePath));
            assertSame(null, AssetFingerprint::replacementPathForFingerprint($publicRoot, $currentPath));
            assertSame(null, AssetFingerprint::replacementPathForFingerprint($publicRoot, '/assets/missing.000000000000.css'));
            assertSame(null, AssetFingerprint::sourcePathForFingerprint($publicRoot, '/assets/missing.000000000000.css'));
        } finally {
            @unlink($publicRoot . '/assets/example.css');
            @rmdir($publicRoot . '/assets');
            @rmdir($publicRoot);
        }
    }

    public function testCompactModeMenuStylesUseScopedDensitySelectors(): void
    {
        $css = file_get_contents(dirname(__DIR__) . '/public/assets/thread-list.css');
        $word97Css = file_get_contents(dirname(__DIR__) . '/public/assets/theme-word97.css');
        if ($css === false) {
            throw new RuntimeException('Unable to read site stylesheet.');
        }
        if ($word97Css === false) {
            throw new RuntimeException('Unable to read Word 97 stylesheet.');
        }

        assertStringContains(':root[data-thread-density="compact"] .thread-card__preview', $css);
        assertStringContains(':root[data-thread-density="compact"] .thread-list .thread-card', $css);
        assertStringContains(':root[data-thread-density="compact"] .thread-list > * + *', $css);
        assertStringContains(':root[data-thread-density="compact"] article.card:has(> .board-controls-nav)', $css);
        assertStringContains(':root[data-thread-density="compact"] .compact-thread-compose', $css);
        assertStringContains(':root[data-thread-density="compact"] .compact-thread-compose', $css);
        assertStringContains('.inline-reply-summary {', $css);
        assertStringContains(':root[data-thread-density="compact"] .thread-list > .compact-thread-compose', $css);
        assertStringContains('margin-top: 0', $css);
        assertStringContains(':root[data-thread-density="compact"] .thread-list > .card', $css);
        assertStringContains('border-left: 0', $css);
        assertStringContains('border-right: 0', $css);
        assertStringContains(':root[data-theme="word97"][data-thread-density="compact"]', $word97Css);
        assertStringContains(':root[data-theme="word97"] button[disabled]:not(.theme-swatch):not(.theme-menu__trigger):not(.theme-menu__option)', $word97Css);
    }

    public function testAssetFingerprintCopySkipsAlreadyFingerprintedSourceFiles(): void
    {
        $sourceRoot = sys_get_temp_dir() . '/forum-rewrite-source-assets-' . bin2hex(random_bytes(6));
        $targetRoot = sys_get_temp_dir() . '/forum-rewrite-target-assets-' . bin2hex(random_bytes(6));
        mkdir($sourceRoot . '/assets', 0777, true);
        file_put_contents($sourceRoot . '/assets/site.css', 'body { color: #111; }');
        file_put_contents($sourceRoot . '/assets/site.123456789abc.css', 'body { color: #222; }');

        try {
            AssetFingerprint::copyFingerprintedAssets($sourceRoot, $targetRoot);

            $copied = array_values(array_filter(
                scandir($targetRoot . '/assets') ?: [],
                static fn (string $entry): bool => $entry !== '.' && $entry !== '..'
            ));

            assertSame(1, count($copied));
            assertStringMatches('#^site\.[a-f0-9]{12}\.css$#', $copied[0]);
            assertStringNotContains('123456789abc', $copied[0]);
        } finally {
            $this->deleteTree($sourceRoot);
            $this->deleteTree($targetRoot);
        }
    }

    public function testUnicodeRiskBackfillScansExistingPostsDeterministically(): void
    {
        @unlink($this->databasePath);
        $rebuildCommand = sprintf(
            'php %s %s %s',
            escapeshellarg(__DIR__ . '/../scripts/rebuild_read_model.php'),
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($this->databasePath),
        );
        exec($rebuildCommand, $rebuildOutput, $rebuildExitCode);

        $command = sprintf(
            'php %s %s %s',
            escapeshellarg(__DIR__ . '/../scripts/backfill_unicode_risk.php'),
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($this->databasePath),
        );
        exec($command, $output, $exitCode);

        $pdo = new PDO('sqlite:' . $this->databasePath);
        $postCount = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
        $riskCount = (int) $pdo->query('SELECT COUNT(*) FROM post_unicode_risks')->fetchColumn();
        $combinedOutput = implode("\n", $output);

        assertSame(0, $rebuildExitCode);
        assertSame(0, $exitCode);
        assertSame($postCount, $riskCount);
        assertStringContains('Mode: deterministic-only', $combinedOutput);
        assertStringContains('Scanned: ' . $postCount, $combinedOutput);
    }

    public function testPrivateConfigViewRedactsSecretAndShowsUpdateReminder(): void
    {
        $secretsPath = sys_get_temp_dir() . '/forum-rewrite-private-config-' . bin2hex(random_bytes(6)) . '/secrets.php';
        mkdir(dirname($secretsPath), 0700, true);
        file_put_contents($secretsPath, "<?php\n\nreturn [\n"
            . "    'DEDALUS_API_KEY' => 'prod-secret-value',\n"
            . "    'DEDALUS_MODEL' => 'openai/gpt-5-nano',\n"
            . "    'DEDALUS_AGENT_REPLIES_ENABLED' => true,\n"
            . "    'DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED' => false,\n"
            . "    'EXTRA_SERVICE_TOKEN' => 'do-not-print',\n"
            . "];\n");

        try {
            $output = $this->runCommand(
                dirname(__DIR__),
                'FORUM_SECRETS_PATH=' . escapeshellarg($secretsPath) . ' DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED=true ./v3 private-config view'
            );

            assertStringContains('Private config path: ' . $secretsPath, $output);
            assertStringContains('Status: present', $output);
            assertStringContains('DEDALUS_API_KEY = <set> (file)', $output);
            assertStringContains("DEDALUS_AGENT_REPLIES_ENABLED = true (file)", $output);
            assertStringContains("DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED = 'true' (environment override)", $output);
            assertStringContains('Update commands:', $output);
            assertStringContains('./v3 private-config --force', $output);
            assertStringContains('./v3 private-config --api-key-stdin', $output);
            assertStringContains('Edit ' . $secretsPath . ' directly for booleans', $output);
            assertStringNotContains('prod-secret-value', $output);
            assertStringNotContains('do-not-print', $output);
        } finally {
            @unlink($secretsPath);
            @rmdir(dirname($secretsPath));
        }
    }

    public function testAgentReplyStatusCommandShowsSkippedReasonAndAnalysisFailure(): void
    {
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-agent-status-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $pdo = new PDO('sqlite:' . $databasePath);
        $postId = 'root-agent-status';
        $contentHash = 'hash-agent-status';

        try {
            (new SqlitePostAnalysisStore($pdo))->saveFailed($postId, $contentHash, 'provider_error', 'Dedalus request failed.', [
                'request' => [
                    'url' => 'https://api.dedaluslabs.ai/v1/chat/completions',
                    'body' => '{"model":"openai/gpt-5-nano"}',
                ],
                'response' => [
                    'status_code' => 400,
                    'body' => '{"error":{"message":"bad request"}}',
                ],
            ]);
            (new SqliteAgentReplyGenerationStore($pdo))->markSkipped($postId, $contentHash, 'analysis_not_complete', [
                'reason' => 'analysis_not_complete',
                'analysis_status' => 'failed',
                'failure_code' => 'provider_error',
                'failure_message' => 'Dedalus request failed.',
            ]);

            $output = $this->runCommand(
                dirname(__DIR__),
                './v3 agent-reply status ' . escapeshellarg($postId) . ' --database-path=' . escapeshellarg($databasePath)
            );

            assertStringContains('Agent reply status', $output);
            assertStringContains('target_post_id: ' . $postId, $output);
            assertStringContains('reply_status: skipped', $output);
            assertStringContains('reply_failure: analysis_not_complete', $output);
            assertStringContains('skip_details:', $output);
            assertStringContains('failure_code: provider_error', $output);
            assertStringContains('failure_message: Dedalus request failed.', $output);
            assertStringContains('analysis:', $output);
            assertStringContains('status: failed', $output);
            assertStringContains('provider_diagnostics:', $output);
            assertStringContains('request.url: https://api.dedaluslabs.ai/v1/chat/completions', $output);
            assertStringContains('request.body: {"model":"openai/gpt-5-nano"}', $output);
            assertStringContains('response.status_code: 400', $output);
            assertStringContains('response.body: {"error":{"message":"bad request"}}', $output);
        } finally {
            @unlink($databasePath);
        }
    }

    public function testInjectApprovalScriptUsesInstanceOverridesAcrossSiteProfiles(): void
    {
        [$projectRoot, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $this->deleteDirectoryContents($repositoryRoot . '/records/approval-seeds');
        $this->runCommand($repositoryRoot, 'git add records && git commit -m ' . escapeshellarg('Prepare unapproved fixture'));
        (new \ForumRewrite\ReadModel\ReadModelBuilder($repositoryRoot, $databasePath, new \ForumRewrite\Canonical\CanonicalRecordRepository($repositoryRoot)))->rebuild();

        $command = sprintf(
            'FORUM_SITE_ID=chouse FORUM_PUBLIC_ARTIFACT_ROOT=%s FORUM_STATIC_HTML_ROOT=%s FORUM_REPOSITORY_ROOT=%s FORUM_DATABASE_PATH=%s %s approval seed %s %s',
            escapeshellarg($artifactRoot),
            escapeshellarg($projectRoot . '/static'),
            escapeshellarg($repositoryRoot),
            escapeshellarg($databasePath),
            escapeshellarg(__DIR__ . '/../v3'),
            escapeshellarg('openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'),
            escapeshellarg('script seeded approval'),
        );
        exec($command, $output, $exitCode);

        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $profile = $this->render($application, '/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');

        assertSame(0, $exitCode);
        assertStringContains('Seeded approval for openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', implode("\n", $output));
        assertTrue(is_file($repositoryRoot . '/records/approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt'));
        assertStringContains('Approved: yes', $profile);
        assertStringContains('Bootstrap-Post-ID: root-001', $profile);

        // An identity ID names the same profile as its slug (PF-20261111-F50).
        $byIdentity = $this->render($application, '/api/get_profile?identity_id=openpgp%3A0168FF20EB09C3EA6193BD3C92A73AA7D20A0954');
        assertSame(200, http_response_code());
        assertSame($profile, $byIdentity);
        assertStringContains('Profile-Slug: openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $byIdentity);
        $unknown = $this->render($application, '/api/get_profile?identity_id=openpgp%3A' . str_repeat('ab', 20));
        assertSame(404, http_response_code());
        assertSame("profile not found\n", $unknown);
        $unnamed = $this->render($application, '/api/get_profile');
        assertSame(400, http_response_code());
        assertStringContains('profile_slug=openpgp-<fingerprint> or identity_id=openpgp:<fingerprint>', $unnamed);
    }

    public function testApproveShortcutSeedsIdentity(): void
    {
        [$projectRoot, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $this->deleteDirectoryContents($repositoryRoot . '/records/approval-seeds');
        $this->runCommand($repositoryRoot, 'git add records && git commit -m ' . escapeshellarg('Prepare unapproved fixture'));
        (new \ForumRewrite\ReadModel\ReadModelBuilder($repositoryRoot, $databasePath, new \ForumRewrite\Canonical\CanonicalRecordRepository($repositoryRoot)))->rebuild();

        $command = sprintf(
            'FORUM_PUBLIC_ARTIFACT_ROOT=%s FORUM_STATIC_HTML_ROOT=%s %s %s %s %s %s %s',
            escapeshellarg($artifactRoot),
            escapeshellarg($projectRoot . '/static'),
            escapeshellarg(__DIR__ . '/../v3'),
            'approve',
            escapeshellarg('openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'),
            escapeshellarg('shortcut seeded approval'),
            escapeshellarg($repositoryRoot),
            escapeshellarg($databasePath),
        );
        exec($command, $output, $exitCode);

        assertSame(0, $exitCode);
        assertStringContains('Seeded approval for openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', implode("\n", $output));
        assertTrue(is_file($repositoryRoot . '/records/approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt'));
    }

    public function testStartAcceptsPortShorthand(): void
    {
        $port = random_int(18000, 18999);
        $command = sprintf(
            'timeout 3s %s start %s 2>&1',
            escapeshellarg(__DIR__ . '/../v3'),
            escapeshellarg((string) $port),
        );
        exec($command, $output, $exitCode);

        assertSame(124, $exitCode);
        assertStringContains('127.0.0.1:' . $port, implode("\n", $output));
    }

    public function testStartAcceptsColonPortShorthand(): void
    {
        $port = random_int(19000, 19999);
        $command = sprintf(
            'timeout 3s %s start %s 2>&1',
            escapeshellarg(__DIR__ . '/../v3'),
            escapeshellarg(':' . $port),
        );
        exec($command, $output, $exitCode);

        assertSame(124, $exitCode);
        assertStringContains('127.0.0.1:' . $port, implode("\n", $output));
    }

    public function testStartRejectsOutOfRangePortShorthand(): void
    {
        $command = sprintf(
            '%s start 65536 2>&1',
            escapeshellarg(__DIR__ . '/../v3'),
        );
        exec($command, $output, $exitCode);

        assertSame(1, $exitCode);
        assertStringContains('Invalid port: 65536', implode("\n", $output));
    }

    public function testInjectApprovalScriptApprovesExistingUser(): void
    {
        [$projectRoot, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);

        $_POST = [
            'public_key' => $this->generatePublicKey('alice'),
        ];
        $response = $this->renderMethod($application, 'POST', '/api/link_identity');
        $_POST = [];
        $targetIdentityId = $this->extractResponseValue($response, 'identity_id');
        $targetProfileSlug = $this->extractResponseValue($response, 'profile_slug');
        $unapprovedProfile = $this->render($application, '/tools/user-access/profiles/' . $targetProfileSlug);

        assertStringContains('Approved:</strong> no', $unapprovedProfile);
        assertStringContains('Public key', $unapprovedProfile);
        assertStringContains('BEGIN PGP PUBLIC KEY BLOCK', $unapprovedProfile);

        $command = sprintf(
            '%s approval approve %s %s %s %s %s',
            escapeshellarg(__DIR__ . '/../v3'),
            escapeshellarg('openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'),
            escapeshellarg(str_replace('openpgp:', 'openpgp-', $targetIdentityId)),
            escapeshellarg($repositoryRoot),
            escapeshellarg($databasePath),
            escapeshellarg($artifactRoot),
        );
        exec($command, $output, $exitCode);

        $profile = $this->render($application, '/api/get_profile?profile_slug=' . rawurlencode($targetProfileSlug));
        $approvedProfile = $this->render($application, '/tools/user-access/profiles/' . $targetProfileSlug);

        assertSame(0, $exitCode);
        assertStringContains('Approved ' . $targetIdentityId, implode("\n", $output));
        assertStringContains('Approved: yes', $profile);
        assertStringContains('Approved:</strong> yes', $approvedProfile);
        assertStringContains('Public key', $approvedProfile);
        assertStringContains('BEGIN PGP PUBLIC KEY BLOCK', $approvedProfile);
    }

    public function testInjectApprovalScriptRejectsMissingApproveArguments(): void
    {
        $command = sprintf(
            '%s approval approve 2>&1',
            escapeshellarg(__DIR__ . '/../v3'),
        );
        exec($command, $output, $exitCode);

        $combinedOutput = implode("\n", $output);

        assertSame(1, $exitCode);
        assertStringContains('Missing required argument: approver_identity_id.', $combinedOutput);
        assertStringContains('Usage:', $combinedOutput);
        assertStringNotContains('PHP Fatal error', $combinedOutput);
    }

    public function testDeleteSourceCleansOwnedLabelsPreservesRepliesAndRetries(): void
    {
        [, $root, $database, $artifacts] = $this->createGitBackedEnvironmentWithArtifacts();
        $bytes = file_get_contents($root . '/records/posts/root-001.txt');
        $label = "Record-ID: label-owned\nCreated-At: 2026-04-10T12:00:00Z\nThread-ID: root-001\nOperation: add\nLabels: pinned\nSource-Post-ID: root-001\nSource-Post-SHA256: " . hash('sha256', $bytes) . "\n\n";
        // Source author binding is required even when the label itself is unsigned.
        $post = (new \ForumRewrite\Canonical\PostRecordParser())->parse($bytes);
        if ($post->authorIdentityId !== null) $label = str_replace("Source-Post-ID:", "Author-Identity-ID: {$post->authorIdentityId}\nSource-Post-ID:", $label);
        file_put_contents($root . '/records/thread-labels/label-owned.txt', $label);
        \ForumRewrite\Canonical\LabelRemoval::git($root, ['add', 'records']);
        \ForumRewrite\Canonical\LabelRemoval::git($root, ['commit', '-qm', 'Owned label fixture']);
        $command = implode(' ', array_map('escapeshellarg', [dirname(__DIR__) . '/v3', 'delete-record', 'root-001', $root, $database, $artifacts, '--json']));
        exec($command, $output, $status);
        assertSame(0, $status);
        assertSame(false, is_file($root . '/records/posts/root-001.txt'));
        assertSame(false, is_file($root . '/records/thread-labels/label-owned.txt'));
        $app = new Application(dirname(__DIR__), $root, $database, $artifacts);
        $html = $this->render($app, '/threads/root-001');
        assertStringContains('Deleted post', $html);
        assertStringContains('Reply body', $html);
        assertStringContains('Operation: delete', $this->render($app, '/source/current/records/post-removals/root-001.txt'));
        $receiptPath = \ForumRewrite\Canonical\LabelRemoval::path('root-001');
        $receiptBytes = file_get_contents($root . '/' . $receiptPath);
        $receiptCommit = trim(\ForumRewrite\Canonical\LabelRemoval::git($root, ['rev-parse','HEAD']));
        assertSame($receiptBytes, $this->render($app, '/source/current/' . $receiptPath));
        assertSame($receiptBytes, $this->render($app, '/source/blob/' . $receiptCommit . '/' . $receiptPath));
        $forte = json_decode($this->render($app, '/api/forte_thread_detail?thread_id=root-001'), true);
        assertSame('ok', $forte['status']);
        assertStringContains('Reply body', $forte['html']);
        assertStringNotContains('Hello world', $forte['html']);
        $head = \ForumRewrite\Canonical\LabelRemoval::git($root, ['rev-parse', 'HEAD']);
        exec($command, $repeatOutput, $repeatStatus);
        assertSame(0, $repeatStatus);
        assertSame($head, \ForumRewrite\Canonical\LabelRemoval::git($root, ['rev-parse', 'HEAD']));
        $pdo = new PDO('sqlite:' . $database);
        assertSame(false, str_contains($pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id='root-001'")->fetchColumn(), 'pinned'));
    }

    public function testNewRemovalResolutionKeepsLiveSourceAndRejectsOldJournal(): void
    {
        [, $root, $database, $artifacts] = $this->createGitBackedEnvironmentWithArtifacts();
        $before = file_get_contents($root . '/records/posts/root-001.txt');
        \ForumRewrite\Write\SourceLabelRemoval::run($root, $database, 'root-001', true,
            ['thread-label-20260415153000-ab12cd34'], $artifacts);
        assertSame($before, file_get_contents($root . '/records/posts/root-001.txt'));
        $record = \ForumRewrite\Canonical\LabelRemoval::read($root, 'root-001');
        assertSame('resolve', $record['operation']);
        assertStringContains('Format: removal-acceptance-v1', file_get_contents($root . '/' . \ForumRewrite\Canonical\LabelRemoval::path('root-001')));
        assertSame(false, isset(\ForumRewrite\Canonical\RetractedPosts::effectivePostIds($root)['root-001']));
        file_put_contents($root . '/.git/source-label-removal-root-001.json', json_encode($record));
        $failed = false;
        try { \ForumRewrite\Write\SourceLabelRemoval::run($root, $database, 'root-001', false, [], $artifacts); }
        catch (RuntimeException $e) { $failed = str_contains($e->getMessage(), 'Unsupported pending'); }
        assertSame(true, $failed);
        assertSame($before, file_get_contents($root . '/records/posts/root-001.txt'));
        unlink($root . '/.git/source-label-removal-root-001.json');
        file_put_contents($root . '/records/posts/root-001.txt', $before . "changed\n");
        $failed = false;
        try { \ForumRewrite\Write\SourceLabelRemoval::run($root, $database, 'root-001', false, [], $artifacts); }
        catch (RuntimeException $e) { $failed = str_contains($e->getMessage(), 'Accepted source changed'); }
        assertSame(true, $failed);
        assertSame($record, \ForumRewrite\Canonical\LabelRemoval::read($root, 'root-001'));
        file_put_contents($root . '/records/posts/root-001.txt', $before);
        \ForumRewrite\Write\SourceLabelRemoval::run($root, $database, 'root-001', false, [], $artifacts);
        $deleted = \ForumRewrite\Canonical\LabelRemoval::read($root, 'root-001');
        assertSame('delete', $deleted['operation']);
        assertSame($record['labels'], $deleted['labels']);
        assertSame(false, is_file($root . '/records/posts/root-001.txt'));
        assertSame(true, is_file($root . '/records/posts/reply-001.txt'));
    }

    public function testLegacyOrphanLabelRepairNeedsExplicitResolution(): void
    {
        [, $root, $database, $artifacts] = $this->createGitBackedEnvironmentWithArtifacts();
        $git = static fn (array $args): string => \ForumRewrite\Canonical\LabelRemoval::git($root, $args);
        // Model the old operator path: source was deleted, legacy labels survived.
        $git(['rm', 'records/posts/root-001.txt']); $git(['commit', '-qm', 'Delete old source only']);
        $args = [dirname(__DIR__) . '/v3', 'delete-record', 'root-001', $root, $database, $artifacts];
        $inspect = implode(' ', array_map('escapeshellarg', [...$args, '--inspect', '--json']));
        $head = $git(['rev-parse', 'HEAD']);
        exec($inspect, $output, $status); assertSame(0, $status);
        assertSame($head, $git(['rev-parse', 'HEAD']));
        assertTrue(count(json_decode(implode("\n", $output), true)['unresolved']) > 0);
        $label = 'thread-label-20260415153000-ab12cd34';
        $repair = implode(' ', array_map('escapeshellarg', [...$args, '--repair-labels', '--resolve-label=' . $label, '--json']));
        exec($repair, $repaired, $repairStatus); assertSame(0, $repairStatus);
        $pdo = new PDO('sqlite:' . $database);
        assertSame('[]', $pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id='root-001'")->fetchColumn());
        assertTrue(is_file($root . '/records/posts/reply-001.txt'));
    }

    public function testSourceRemovalCommitFailureResumesWithoutPublicationGate(): void
    {
        [, $root, $database, $artifacts] = $this->createGitBackedEnvironmentWithArtifacts();
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
        file_put_contents($root . '/unrelated.txt', 'keep staged');
        \ForumRewrite\Canonical\LabelRemoval::git($root, ['add', 'unrelated.txt']);
        file_put_contents($root . '/.git/hooks/pre-commit', "#!/bin/sh\nexit 1\n");
        chmod($root . '/.git/hooks/pre-commit', 0755);
        $command = implode(' ', array_map('escapeshellarg', [dirname(__DIR__) . '/v3', 'delete-record', 'root-001', $root, $database, $artifacts, '--json']));
        exec($command . ' 2>&1', $output, $status);
        assertSame(1, $status);
        assertTrue(is_file($root . '/.git/source-label-removal-root-001.json'));
        unlink($root . '/.git/hooks/pre-commit');
        exec($command . ' 2>&1', $retryOutput, $retryStatus);
        if ($retryStatus !== 0) throw new RuntimeException(implode("\n", $retryOutput));
        assertSame(false, is_file($root . '/.git/source-label-removal-root-001.json'));
        $staged = trim(\ForumRewrite\Canonical\LabelRemoval::git($root, ['diff','--cached','--name-only']));
        if ($staged !== 'unrelated.txt') throw new RuntimeException('Unexpected staged paths: ' . $staged);
        $builder = new \ForumRewrite\Host\StaticArtifactBuilder(dirname(__DIR__), $root, $database, $artifacts);
        assertStringContains('</head>', $builder->renderHighTrafficRoute('/'));

    }

    public function testZenMemesDeletedPinRepliesRepairWithoutRemovingConversation(): void
    {
        [, $root, $database, $artifacts] = $this->createGitBackedEnvironmentWithArtifacts();
        $this->copyDirectory(__DIR__ . '/fixtures/retraction_pin_legacy/records', $root . '/records');
        $git = static fn (array $args): string => \ForumRewrite\Canonical\LabelRemoval::git($root, $args);
        $git(['add', 'records']); $git(['commit', '-qm', 'Bulk import reported ZenMemes fixture']);
        $sources = ['reply-20260526032118-654b2b08' => 'thread-label-20260526032118-3bdb37fe',
            'reply-20260526032816-a1447d49' => 'thread-label-20260526032816-141bcd4a'];
        foreach ($sources as $source => $label) $git(['rm', 'records/posts/' . $source . '.txt']);
        $git(['commit', '-qm', 'Legacy source-only deletion']);
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
        $pdo = new PDO('sqlite:' . $database);
        assertSame('["pin","pinned"]', $pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id='thread-20260526032027-014695b3'")->fetchColumn());
        foreach ($sources as $source => $label) {
            $command = implode(' ', array_map('escapeshellarg', [dirname(__DIR__) . '/v3', 'delete-record', $source, $root, $database, $artifacts, '--repair-labels', '--resolve-label=' . $label, '--json']));
            exec($command . ' 2>&1', $output, $status); assertSame(0, $status);
        }
        $pdo = new PDO('sqlite:' . $database);
        assertSame('[]', $pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id='thread-20260526032027-014695b3'")->fetchColumn());
        $app = new Application(dirname(__DIR__), $root, $database, $artifacts);
        $html = $this->render($app, '/threads/thread-20260526032027-014695b3');
        assertStringContains('Independent reply survives pin-source removal.', $html);
        $board = $this->render($app, '/threads/?view=all');
        preg_match_all('#<article\b[^>]*>.*?</article>#s', $board, $cards);
        $targetCard = '';
        foreach ($cards[0] as $card) if (str_contains($card, '/threads/thread-20260526032027-014695b3')) $targetCard = $card;
        assertStringContains('The Rules of ZenMemes.com', $targetCard);
        assertStringNotContains('pinned-thread-marker', $targetCard);
    }

    public function testDeleteRecordCommandRemovesRecordCommitsAndRefreshesDerivedState(): void
    {
        $previousStaticDetails = getenv('FORUM_STATIC_DETAIL_PAGES_ENABLED');
        putenv('FORUM_STATIC_DETAIL_PAGES_ENABLED=true');
        try {
            [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
            $recordId = 'thread-label-20260530000001-zenrules';
            $relativePath = 'records/thread-labels/' . $recordId . '.txt';
            $recordPath = $repositoryRoot . '/' . $relativePath;

            $command = sprintf(
                '%s delete-record %s %s %s %s',
                escapeshellarg(__DIR__ . '/../v3'),
                escapeshellarg($relativePath),
                escapeshellarg($repositoryRoot),
                escapeshellarg($databasePath),
                escapeshellarg($artifactRoot),
            );
            exec($command, $output, $exitCode);

            $pdo = new PDO('sqlite:' . $databasePath);
            $labels = $pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id = 'thread-zenmemes-rules'")->fetchColumn();
            exec(
                sprintf('git -C %s log -1 --pretty=%%s', escapeshellarg($repositoryRoot)),
                $gitLogOutput,
                $gitLogExitCode,
            );
            $combinedOutput = implode("\n", $output);

            assertSame(0, $exitCode);
            assertFalse(is_file($recordPath));
            assertSame('[]', $labels);
            assertSame(0, $gitLogExitCode);
            assertSame('Delete canonical record ' . $relativePath, $gitLogOutput[0] ?? '');
            assertTrue(is_file($artifactRoot . '/threads/thread-zenmemes-rules.html'));
            assertStringContains('Deleted canonical record.', $combinedOutput);
            assertStringContains('Rebuilt static artifacts:', $combinedOutput);
        } finally {
            putenv($previousStaticDetails === false
                ? 'FORUM_STATIC_DETAIL_PAGES_ENABLED'
                : 'FORUM_STATIC_DETAIL_PAGES_ENABLED=' . $previousStaticDetails);
        }
    }

    public function testThreadAttributesCommandResolvesDeletedLabelRecordToThread(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $recordId = 'thread-label-20260530000001-zenrules';

        $deleteCommand = sprintf(
            '%s delete-record %s %s %s %s',
            escapeshellarg(__DIR__ . '/../v3'),
            escapeshellarg($recordId),
            escapeshellarg($repositoryRoot),
            escapeshellarg($databasePath),
            escapeshellarg($artifactRoot),
        );
        exec($deleteCommand, $deleteOutput, $deleteExitCode);

        $attributesCommand = sprintf(
            '%s thread-attributes %s %s %s',
            escapeshellarg(__DIR__ . '/../v3'),
            escapeshellarg($recordId),
            escapeshellarg($repositoryRoot),
            escapeshellarg($databasePath),
        );
        exec($attributesCommand, $attributesOutput, $attributesExitCode);
        $combinedOutput = implode("\n", $attributesOutput);

        assertSame(0, $deleteExitCode);
        assertSame(0, $attributesExitCode);
        assertStringContains('target_type: deleted-thread-label', $combinedOutput);
        assertStringContains('record_id: ' . $recordId, $combinedOutput);
        assertStringContains('thread_id: thread-zenmemes-rules', $combinedOutput);
        assertStringContains('subject: The Rules of ZenMemes.com', $combinedOutput);
        assertStringContains('labels: (none)', $combinedOutput);
    }

    public function testForteReplyLikesRenderAndRestoreViewerState(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-forte-reply-likes-' . bin2hex(random_bytes(6));
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-forte-reply-likes-' . bin2hex(random_bytes(6)) . '.sqlite3';
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        mkdir($repositoryRoot . '/records/post-reactions');
        file_put_contents(
            $repositoryRoot . '/records/posts/reply-002.txt',
            "Post-ID: reply-002\nCreated-At: 2026-04-10T12:06:00Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: reply-001\n\nNested reply body.\n"
        );

        try {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

            $_COOKIE = [];
            $anonymousForte = $this->render($application, '/forte?selected=root-001');
            assertStringContains('data-action="apply-post-tag" data-tag="like" data-post-id="reply-001" data-applied-label="Liked" data-applied-message="Like added" aria-pressed="false">Like</button>', $anonymousForte);
            assertStringContains('data-action="apply-post-tag" data-tag="like" data-post-id="reply-002" data-applied-label="Liked" data-applied-message="Like added" aria-pressed="false">Like</button>', $anonymousForte);
            assertStringContains('data-action="apply-post-tag" data-tag="flag" data-post-id="reply-001"', $anonymousForte);

            file_put_contents(
                $repositoryRoot . '/records/post-reactions/post-reaction-20261002120000-replylike.txt',
                "Record-ID: post-reaction-20261002120000-replylike\nCreated-At: 2026-10-02T12:00:00Z\nPost-ID: reply-002\nOperation: add\nTags: like\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"
            );
            // The read model is the source of truth for viewer-tag state; rebuild
            // it so the out-of-band reaction is projected (real writes go through
            // the write API, which refreshes the read model for us).
            (new ReadModelBuilder($repositoryRoot, $databasePath, new CanonicalRecordRepository($repositoryRoot)))->rebuild();
            $_COOKIE = ['identity_hint' => 'guest'];
            $likedForte = $this->render($application, '/forte?selected=root-001');

            assertStringContains('data-action="apply-post-tag" data-tag="like" data-post-id="reply-002" data-applied-label="Liked" data-applied-message="Like added" aria-pressed="true" disabled>Liked</button>', $likedForte);
        } finally {
            $_COOKIE = [];
            $this->deleteTree($repositoryRoot);
            @unlink($databasePath);
        }
    }

    public function testForteThreadDetailApiRendersOneRequestedThread(): void
    {
        @unlink($this->databasePath);
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);

        $payload = json_decode($this->render($application, '/api/forte_thread_detail?thread_id=root-001&created_post_id=reply-001'), true);
        assertSame('ok', $payload['status']);
        assertStringContains('data-paned-board-content-post-id="root-001"', $payload['html']);
        assertStringContains('data-paned-reply-post-id="reply-001"', $payload['html']);
        assertStringContains('paned-highlight-new', $payload['html']);

        $missing = json_decode($this->render($application, '/api/forte_thread_detail?thread_id=missing'), true);
        assertSame('error', $missing['status']);
        assertSame('thread not found', $missing['error']);

        $invalid = json_decode($this->render($application, '/api/forte_thread_detail?thread_id=not%2Fallowed'), true);
        assertSame('error', $invalid['status']);
        assertSame('invalid thread id', $invalid['error']);
    }

    public function testForteInitialPageOmitsUnselectedThreadContent(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-forte-initial-pane-' . bin2hex(random_bytes(6));
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-forte-initial-pane-' . bin2hex(random_bytes(6)) . '.sqlite3';
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents(
            $repositoryRoot . '/records/posts/root-002.txt',
            "Post-ID: root-002\nCreated-At: 2026-10-06T14:00:00Z\nBoard-Tags: general\nSubject: Unselected thread\n\nUnselected thread body sentinel.\n"
        );

        try {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $selected = $this->render($application, '/forte?selected=root-001');
            assertStringContains('data-paned-board-content-post-id="root-001"', $selected);
            assertStringContains('First line preview.', $selected);
            assertStringNotContains('Unselected thread body sentinel.', $selected);

            $unselected = $this->render($application, '/forte');
            assertStringContains('No thread selected', $unselected);
            assertStringNotContains('First line preview.', $unselected);
            assertStringNotContains('Unselected thread body sentinel.', $unselected);
        } finally {
            $this->deleteTree($repositoryRoot);
            @unlink($databasePath);
        }
    }

    public function testForteSelectedPageStaysWithinProductionMemoryLimitWhenAnotherThreadIsLarge(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-forte-memory-limit-' . bin2hex(random_bytes(6));
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-forte-memory-limit-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $previousMemoryLimit = ini_set('memory_limit', '128M');
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);

        try {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $this->render($application, '/forte');
            $sentinel = 'unselected-memory-body-sentinel';
            $largeBody = $sentinel . str_repeat('x', (16 * 1024 * 1024) - strlen($sentinel));
            $pdo = new PDO('sqlite:' . $databasePath);
            $pdo->prepare(
                'INSERT INTO posts (post_id, created_at, thread_id, parent_id, subject, body, board_tags_json, thread_type, author_identity_id, author_profile_slug, author_label, post_tags_json, post_score_total, approved_flag_count, is_hidden, hidden_reason, sequence_number)
                 VALUES (:post_id, :created_at, :thread_id, NULL, :subject, :body, :board_tags_json, NULL, NULL, NULL, :author_label, :post_tags_json, 0, 0, 0, NULL, 1)'
            )->execute([
                'post_id' => 'root-memory-heavy',
                'created_at' => '2026-10-06T14:00:00Z',
                'thread_id' => 'root-memory-heavy',
                'subject' => 'Large unselected thread',
                'body' => $largeBody,
                'board_tags_json' => '["general"]',
                'author_label' => 'guest',
                'post_tags_json' => '[]',
            ]);
            $pdo->prepare(
                'INSERT INTO threads (root_post_id, root_post_created_at, last_activity_at, subject, body_preview, reply_count, last_post_id, board_tags_json, thread_labels_json, score_total, vote_count)
                 VALUES (:root_post_id, :created_at, :created_at, :subject, :body_preview, 0, :root_post_id, :board_tags_json, :thread_labels_json, 0, 0)'
            )->execute([
                'root_post_id' => 'root-memory-heavy',
                'created_at' => '2026-10-06T14:00:00Z',
                'subject' => 'Large unselected thread',
                'body_preview' => $sentinel,
                'board_tags_json' => '["general"]',
                'thread_labels_json' => '[]',
            ]);
            unset($largeBody);
            $page = $this->render($application, '/forte?selected=root-001');

            assertStringContains('data-paned-board-content-post-id="root-001"', $page);
            assertStringNotContains($sentinel, $page);
        } finally {
            $this->deleteTree($repositoryRoot);
            @unlink($databasePath);
            ini_set('memory_limit', $previousMemoryLimit === false ? '-1' : $previousMemoryLimit);
        }
    }

    public function testBackupPagesDescribePortabilityScope(): void
    {
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);

        foreach (['/instance/', '/backup/', '/tools/backup/'] as $path) {
            $backupPage = $this->render($application, $path);
            assertStringContains('Public content only; not a full site backup.', $backupPage);
            assertStringContains('Index generated:', $backupPage);
            assertStringNotContains('(may be out of date)', $backupPage);
            assertStringNotContains('complete snapshots of the forum data', $backupPage);
            assertStringNotContains('save everything', $backupPage);
            assertStringNotContains("board's full state", $backupPage);
        }
    }

    public function testTagBrowsingCombinesCaseVariantsWithoutDuplicateThreads(): void
    {
        $root = sys_get_temp_dir() . '/forum-case-tags-' . bin2hex(random_bytes(6));
        mkdir($root, 0700, true);
        $this->copyDirectory($this->repositoryRoot, $root);
        $database = $root . '/index.sqlite3';
        try {
            foreach (['PHP php', 'Php', 'php', 'PHP', 'Php', 'php'] as $i => $tags) {
                file_put_contents($root . '/records/posts/case-' . $i . '.txt',
                    "Post-ID: case-{$i}\nCreated-At: 2026-06-0" . ($i + 1) . "T12:00:00Z\nBoard-Tags: {$tags}\nSubject: Case thread {$i}\n\nCase body {$i}.\n");
            }
            file_put_contents($root . '/records/thread-labels/case-label.txt',
                "Record-ID: case-label\nCreated-At: 2026-06-07T00:00:00Z\nThread-ID: case-0\nOperation: add\nLabels: Php PHP\nReason: Case fixture\n\n");
            file_put_contents($root . '/records/posts/case-hidden.txt',
                "Post-ID: case-hidden\nCreated-At: 2026-06-08T12:00:00Z\nBoard-Tags: identity PHP\nSubject: Hidden case thread\n\nHidden.\n");
            $original = file_get_contents($root . '/records/posts/case-0.txt');
            $application = new Application(dirname(__DIR__), $root, $database);
            $index = $this->render($application, '/tags/');
            assertSame(1, substr_count($index, 'href="/tags/php"'));
            assertSame(5, substr_count($index, 'data-tag-preview-item="php"'));
            assertStringContains('showing 5 newest of 6', $index);
            foreach (['php', 'PHP', 'Php'] as $tag) {
                foreach (['', '/'] as $slash) {
                    $page = $this->render($application, '/tags/' . $tag . $slash);
                    assertSame(200, http_response_code());
                    assertStringContains('<h1>#php</h1>', $page);
                    for ($i = 0; $i < 6; $i++) {
                        assertSame(1, substr_count($page, 'href="/threads/case-' . $i . '"'));
                    }
                    assertStringNotContains('Hidden case thread', $page);
                    assertStringContains('Back to Tags', $page);
                }
            }
            $forte = $this->render($application, '/forte?tag=PhP&selected=case-0');
            assertStringContains('data-paned-thread-tags="php"', $forte);
            assertSame(6, substr_count($forte, 'data-paned-thread-tags="php"'));
            assertStringContains('data-paned-folder="php"', $forte);
            assertStringContains('paned-list-row paned-list-row--selected', $forte);
            assertStringContains('data-paned-board-content-post-id="case-0"', $forte);
            assertSame(0, preg_match('/data-paned-thread-id="case-[0-5]"[^>]*\bhidden\b/s', $forte));
            $this->render($application, '/tags/UnKnOwN');
            assertSame(404, http_response_code());
            $staticRoot = $root . '/static';
            $publisher = new StaticArtifactReleasePublisher(dirname(__DIR__), $root, $staticRoot);
            $release = $publisher->build($database);
            $publisher->activate($release);
            assertTrue(is_file($release . '/tags/php.html'));
            assertSame(false, is_file($release . '/tags/PHP.html'));
            assertSame(false, is_file($release . '/tags/Php.html'));
            $controller = new FrontController(dirname(__DIR__), $root, $database, $staticRoot);
            foreach (['php', 'PHP', 'Php/'] as $tag) {
                $page = $this->renderFrontController($controller, 'GET', '/tags/' . $tag, []);
                assertSame(200, http_response_code());
                assertStringContains('route-source: static-html', $page);
                assertStringContains('<h1>#php</h1>', $page);
                for ($i = 0; $i < 6; $i++) {
                    assertSame(1, substr_count($page, 'href="/threads/case-' . $i . '"'));
                }
            }
            $privateFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
            try {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
                $private = $this->renderFrontController($controller, 'GET', '/tags/PHP', []);
                assertStringNotContains('route-source: static-html', $private);
                assertStringNotContains('Case thread 0', $private);
            } finally {
                $privateFlag === false ? putenv('FORUM_APPROVED_MEMBERS_ONLY') : putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $privateFlag);
            }
            unlink($release . '/tags/php.html');
            $fallback = $this->renderFrontController($controller, 'GET', '/tags/PHP/', []);
            assertSame(200, http_response_code());
            assertStringContains('<h1>#php</h1>', $fallback);
            assertStringNotContains('route-source: static-html', $fallback);
            $this->renderFrontController($controller, 'GET', '/tags/UnKnOwN', []);
            assertSame(404, http_response_code());
            assertSame($original, file_get_contents($root . '/records/posts/case-0.txt'));
        } finally {
            $this->deleteTree($root);
        }
    }

    public function testSystemStatusAdminsAreTheRootApprovedUsersItsQueryShows(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );
        $this->render($application, '/');
        // An approved user whom root did not approve, busy enough to lead the /users/ directory.
        $pdo = new PDO('sqlite:' . $this->databasePath);
        $pdo->prepare(
            'INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint,
                bootstrap_post_id, bootstrap_thread_id, public_key, is_approved, approved_by_label, thread_count, post_count)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 9, 9)'
        )->execute(['openpgp:helper', 'openpgp-helper', 'helper', 'helper', 'helper', str_repeat('B', 40), 'identity-openpgp-helper', 'thread-openpgp-helper', 'PUBLIC KEY helper', 'guest']);
        $pdo = null;

        $codebase = $this->render($application, '/tools/codebase/');
        $instance = $this->render($application, '/instance/');
        preg_match('#<strong>Admin:</strong>(.*?)</p>#s', $codebase, $codebaseAdmins);
        preg_match('#<strong>Admins:</strong>(.*?)</p>#s', $instance, $instanceAdmins);

        assertStringContains('<a href="/user/guest">guest</a>', $codebaseAdmins[1] ?? '');
        assertStringNotContains('helper', $codebaseAdmins[1] ?? '');
        assertSame($this->adminTokens($instanceAdmins[1] ?? ''), $this->adminTokens($codebaseAdmins[1] ?? ''));
    }

    /** @return list<string> */
    private function adminTokens(string $html): array
    {
        preg_match_all('#href="/user/([^"]+)"#', $html, $matches);
        return $matches[1];
    }

    // A short date has its year unless it is this year's (TemplateRenderer::renderShortDateHtml), and the fixture is from 2026.
    private static function shortApril10(): string
    {
        return gmdate('Y') === '2026' ? 'Apr 10' : 'Apr 10, 2026';
    }

    public function testApplicationRendersCoreRoutes(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $board = $this->render($application, '/');
        $threadsIndex = $this->render($application, '/threads/');
        $threadsIndexNoSlash = $this->render($application, '/threads');
        $boardAllThreads = $this->render($application, '/threads/?view=all&sort=newest');
        $about = $this->render($application, '/about/');
        $thread = $this->render($application, '/threads/root-001');
        $post = $this->render($application, '/posts/root-001');
        $instance = $this->render($application, '/instance/');
        $backup = $this->render($application, '/backup/');
        $toolsBackup = $this->render($application, '/tools/backup/');
        $tools = $this->render($application, '/tools/');
        $codebase = $this->render($application, '/tools/codebase/');
        $featureFlags = $this->render($application, '/tools/feature-flags/');
        $operations = $this->render($application, '/tools/operations/');
        $visitorStatistics = $this->render($application, '/tools/visitor-statistics/');
        $profile = $this->render($application, '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
        $username = $this->render($application, '/user/guest');
        $usernameIdentities = $this->render($application, '/user/guest?tab=identities');
        $_COOKIE = ['identity_hint' => 'guest'];
        $users = $this->render($application, '/users/');
        $tags = $this->render($application, '/tags/');
        $tagPage = $this->render($application, '/tags/bug');
        $pendingUsers = $this->render($application, '/users/pending/');
        $_COOKIE = [];
        $composeThread = $this->render($application, '/compose/thread');
        $prefilledSubjectCompose = $this->render($application, '/compose/thread?subject=Saved%20Title');
        $prefilledTagsCompose = $this->render($application, '/compose/thread?board_tags=general%20cats');
        $bookmarklets = $this->render($application, '/tools/bookmarklets/');
        $composeReply = $this->render($application, '/compose/reply?thread_id=root-001&parent_id=root-001');
        $account = $this->render($application, '/account/key/');
        $activity = $this->render($application, '/activity/?view=content');
        $forteActivity = $this->render($application, '/forte/activity/?view=content');
        $forte = $this->render($application, '/forte?selected=root-001');
        $llms = $this->render($application, '/llms.txt');

        assertStringContains('Board', $board);
        assertStringContains('Board', $threadsIndex);
        assertStringContains('Board', $threadsIndexNoSlash);
        assertSame($board, $threadsIndex);
        assertSame($board, $threadsIndexNoSlash);
        assertStringContains('href="/threads/">Board</a>', $board);
        assertStringContains('href="/about/">About</a>', $board);
        assertStringNotContains('New Post', $board);
        assertStringContains('New post', $board);
        assertStringContains('href="/compose/thread"', $board);
        assertStringNotContains('href="/compose/thread">Compose</a>', $board);
        assertStringContains('>Tags</summary>', $board);
        assertStringContains('href="/tags/">Browse all tags</a>', $board);
        assertStringContains('href="/tags/"', $board);
        assertStringContains('data-compose-root', $board);
        assertStringContains('data-inline-thread-compose', $board);
        assertStringNotContains('data-inline-reply-trigger', $board);
        assertStringNotContains('<summary class="inline-reply-summary">', $board);
        assertStringContains('method="post" action="/compose/thread" class="stack compact-thread-compose-form" data-compose-form data-compose-kind="thread"', $board);
        assertStringContains('data-compose-kind="thread"', $board);
        assertStringContains('data-unicode-authored-text="0"', $board);
        assertStringContains('data-emoji-authored-text="0"', $board);
        assertStringContains('name="subject"', $board);
        assertStringContains('name="body"', $board);
        assertStringContains('name="board_tags" value="general"', $board);
        assertFingerprintedAsset($board, 'inline_reply_form.js');
        assertFingerprintedAsset($board, 'lazy_compose_signing.js');
        // The board's composer can save to the Outbox when the connection drops.
        assertFingerprintedAsset($board, 'outbox_compose.js');
        // Posts waiting in the Outbox go out from the board once the connection is back.
        assertFingerprintedAsset($board, 'outbox_sender.js');
        assertStringNotContains('/assets/openpgp_loader.js', $board);
        assertStringNotContains('/assets/browser_signing.js', $board);
        assertStringNotContains('View: All', $board);
        assertStringNotContains('Sort: Newest', $board);
        assertStringContains('/threads/?view=all&amp;sort=newest', $board);
        assertStringContains('/threads/?view=liked&amp;sort=newest', $board);
        // Nothing is liked in this fixture, so the default board shows All and its sort links keep All.
        assertStringContains('/threads/?view=all&amp;sort=oldest', $board);
        assertStringContains('/threads/?view=all&amp;sort=top', $board);
        assertStringNotContains('href="/tags/board/', $board);
        assertStringNotContains('href="/tags/label/', $board);
        assertStringNotContains('Score: 0', $board);
        assertStringContains('<th scope="row">Score</th><td>0</td>', $post);
        assertStringNotContains('Labels: bug, needs-review', $board);
        assertStringContains('Hello world', $thread);
        assertStringContains('Labels: <a href="/tags/bug">bug</a>, <a href="/tags/needs-review">needs-review</a>', $thread);
        assertFingerprintedAsset($forte, 'lazy_compose_signing.js');
        assertFingerprintedAsset($forte, 'thread_reactions.js');
        assertStringContains(
            '"openpgpLoader":"' . AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', '/assets/openpgp_loader.js') . '"',
            $forte,
        );
        assertStringContains(
            '"browserSigning":"' . AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', '/assets/browser_signing.js') . '"',
            $forte,
        );
        assertFingerprintedAsset($thread, 'openpgp_loader.js');
        assertFingerprintedAsset($thread, 'browser_signing.js');
        assertFingerprintedAsset($thread, 'url_hints.js');
        assertFingerprintedAsset($thread, 'inline_reply_form.js');
        assertFingerprintedAsset($thread, 'outbox_compose.js');
        assertFingerprintedAsset($thread, 'thread_reactions.js');
        assertFingerprintedAsset($thread, 'post_analysis.js');
        assertStringContains('data-thread-reactions-root', $thread);
        assertStringContains('data-action="apply-thread-tag"', $thread);
        // Same-author collapsing is off by default, so the root card keeps its own metadata.
        assertStringContains('class="card post-card thread-root-card"', $thread);
        assertStringContains('data-thread-id="root-001" data-post-id="root-001"', $thread);
        assertSame(1, substr_count($thread, 'guest · <time datetime="2026-04-10T12:05:00Z" title="Apr 10, 2026 at 12:05 UTC">' . self::shortApril10() . '</time>'));
        assertOrdered($thread, '<h1>Hello world</h1>', 'First line preview.');
        assertOrdered($thread, 'First line preview.', 'id="post-reply-001"');
        assertStringContains('inline-reply-composer', $thread);
        assertStringContains('data-unicode-authored-text="0"', $thread);
        assertStringContains('data-emoji-authored-text="0"', $thread);
        assertStringContains('data-inline-reply-compose', $thread);
        assertStringNotContains('data-inline-reply-trigger', $thread);
        assertStringContains('placeholder="Write a reply..."', $thread);
        $inlineReplyScript = (string) file_get_contents(__DIR__ . '/../public/assets/inline_reply_form.js');
        assertStringNotContains('scrollIntoView', $inlineReplyScript);
        assertStringContains('inline-reply-identity-status', $thread);
        assertStringContains('method="post" action="/compose/reply" class="stack" data-compose-form data-compose-kind="reply"', $thread);
        assertStringContains('method="post" action="/compose/reply" class="stack" data-compose-form data-compose-kind="reply"', $composeReply);
        assertStringContains('<h1 class="compose-page-title">Reply to guest</h1>', $composeReply);
        assertStringContains('<blockquote class="reply-context">', $composeReply);
        assertStringContains('<article class="card reply-context-card">', $composeReply);
        assertStringContains(' · in <a href="/threads/root-001">Hello world</a>', $composeReply);
        assertStringNotContains('Post root-001</a>', $composeReply);
        assertStringContains('First line preview.<br />', $composeReply);
        assertStringContains('Second line body.', $composeReply);
        assertStringNotContains('<h1>Compose Reply</h1>', $composeReply);
        assertStringNotContains('Thread ID:', $composeReply);
        assertStringNotContains('Parent ID:', $composeReply);
        assertStringNotContains('<label>Body<textarea name="body"', $composeReply);
        assertStringContains('aria-label="Body"', $composeReply);
        assertStringContains('name="thread_id" value="root-001"', $composeReply);
        assertStringContains('name="parent_id" value="root-001"', $composeReply);
        assertStringContains('name="thread_id" value="root-001"', $thread);
        assertStringContains('name="parent_id" value="root-001"', $thread);
        assertStringContains('type="hidden" name="board_tags" value="general"', $thread);
        assertStringContains('aria-label="Body"', $thread);
        assertStringContains('Post reply', $thread);
        assertStringNotContains('<h2>Reply to thread</h2>', $thread);
        assertStringNotContains('Open full reply page', $thread);
        assertStringNotContains('<label>Body<textarea name="body"', $thread);
        assertStringNotContains('Score: 0', $thread);
        assertStringNotContains('Set up or choose an identity in <a href="/account/key/">Account</a> to use Like.', $thread);
        assertStringNotContains('disabled="disabled"', $thread);
        // With collapsing off, root-001 shows its own byline, linked to /user/guest.
        assertStringContains('/user/guest', $thread);
        assertStringContains('guest · <time datetime="2026-04-10T12:05:00Z" title="Apr 10, 2026 at 12:05 UTC">' . self::shortApril10() . '</time>', $thread);
        assertStringNotContains('Last activity <time datetime=', $thread);
        assertStringContains('id="post-root-001"', $thread);
        assertStringContains('id="post-reply-001"', $thread);
        assertOrdered($thread, 'href="/posts/root-001" title="Post root-001" aria-label="Post root-001">#</a>', 'href="/posts/reply-001" title="Post reply-001" aria-label="Post reply-001">#</a>');
        assertStringNotContains('Post <a href="/posts/root-001">root-001</a>', $thread);
        assertStringContains('/compose/reply?thread_id=root-001&amp;parent_id=root-001', $thread);
        assertStringContains('/compose/reply?thread_id=root-001&amp;parent_id=reply-001', $thread);
        assertStringContains('First line preview.', $post);
        assertStringNotContains('/source/current/records/public-keys/', $thread);
        assertStringContains('Public key', $post);
        assertStringContains('/source/current/records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc', $post);
        assertStringNotContains('BEGIN PGP PUBLIC KEY BLOCK', $post);
        assertStringContains('<a href="/user/guest">guest</a> · <time datetime="2026-04-10T12:00:00Z" title="Apr 10, 2026 at 12:00 UTC">' . self::shortApril10() . '</time>', $post);
        assertStringContains('/compose/reply?thread_id=root-001&amp;parent_id=root-001', $post);
        assertStringContains('<th scope="row">Source</th>', $post);
        assertStringContains('href="/source/current/records/posts/root-001.txt"', $post);
        assertStringContains('<th scope="row">Commit</th>', $post);
        assertStringContains('commit unavailable', $post);
        assertStringContains('<th scope="row">Signature</th>', $post);
        assertStringContains('anonymous unsigned', $post);
        foreach ([$instance, $backup, $toolsBackup] as $page) {
            assertStringContains('Backup', $page);
            assertStringContains('Public content only; not a full site backup.', $page);
            assertStringContains('Index generated:', $page);
            assertStringNotContains('Snapshot freshness', $page);
            assertStringContains('Recent included items', $page);
            assertStringContains('<strong>Instance:</strong>', $page);
            assertStringContains('<strong>Admins:</strong>', $page);
            assertStringContains('<strong>Snapshot:</strong>', $page);
            assertStringNotContains('About these downloads', $page);
            foreach (['/downloads/repository.tar.gz', '/downloads/repository.zip', '/downloads/read_model.sqlite3'] as $href) {
                assertSame(1, substr_count($page, 'href="' . $href));
            }
        }
        assertStringContains('class="nav-link is-active" href="/tools/backup/"', $toolsBackup);
        // The Tools bar sits below the tool, not above it.
        assertOrdered($toolsBackup, '<h1>Backup</h1>', 'class="nav tools-nav"');
        // A plain card heading, like every other card's <h2>.
        assertSame(1, substr_count($toolsBackup, '<h2>Tools</h2>'));
        assertOrdered($toolsBackup, '<h2>Tools</h2>', 'class="nav tools-nav"');
        assertStringNotContains('class="nav-link" href="/tools/">Tools</a>', $toolsBackup);
        assertStringNotContains('Contact:', $instance);
        assertStringNotContains('Retention:', $instance);
        assertStringNotContains('Installed:', $instance);
        assertStringContains('/activity/', $tools);
        assertStringContains('class="nav-link is-active" href="/tools/"', $tools);
        assertStringContains('class="nav"', $tools);
        // Once in the bar; the app shell's More panel lists it again for phones.
        preg_match('/<nav class="nav">.*?<\/nav>/s', $tools, $toolsBar);
        assertSame(1, substr_count($toolsBar[0] ?? $tools, 'href="/tools/">Tools</a>'));
        assertStringContains('/tools/bookmarklets/', $tools);
        assertStringContains('/tools/backup/', $tools);
        assertStringContains('/tools/codebase/', $tools);
        assertStringContains('/tools/feature-flags/', $tools);
        assertStringContains('tool-launcher-button" href="/tools/operations/"', $tools);
        assertStringContains('/tools/visitor-statistics/', $tools);
        assertStringContains('/forte', $tools);
        // Account is in the main navigation, not Tools.
        assertStringNotContains('tool-launcher-button" href="/account/key/"', $tools);
        assertStringNotContains('tools-nav .nav-link[href="/account/key/"]', $tools);
        // One grouped launcher: no Tools bar on /tools/, each tool once, group headings with theme hooks.
        assertStringNotContains('class="nav tools-nav"', $tools);
        assertStringNotContains('tool-launcher-description', $tools);
        foreach (\ForumRewrite\Tools\ToolsPageSupport::registry() as $tool) {
            // The usage tools, History, Import and Backlog appear only while their flags are on (off by default);
            // Local development only on the loopback dev server.
            if (in_array($tool['key'], ['usage-log', 'usage-reports', 'history', 'import', 'backlog', 'local'], true)) {
                assertSame(0, substr_count($tools, 'href="' . $tool['href'] . '"'), $tool['href']);
                continue;
            }
            assertSame(1, substr_count($tools, 'class="tool-launcher-button" href="' . $tool['href'] . '"'), $tool['href']);
            assertStringContains('data-tone="' . $tool['tone'] . '"', $tools);
        }
        foreach (\ForumRewrite\Tools\ToolsPageSupport::groups() as $key => $label) {
            assertStringContains('data-shape="' . $key . '">' . $label . '</h2>', $tools);
        }
        assertOrdered($tools, '>Your device</h2>', '>Operator</h2>');
        // Developer sits between Community and Operator and holds Platform Docs (Backlog joins it while its flag is on).
        assertOrdered($tools, '>Community</h2>', '>Developer</h2>');
        assertOrdered($tools, '>Developer</h2>', 'class="tool-launcher-button" href="/docs/"');
        assertOrdered($tools, 'class="tool-launcher-button" href="/docs/"', '>Operator</h2>');
        assertOrdered($tools, 'class="tool-launcher-button" href="/forte"', '>Community</h2>');
        assertStringContains('System status', $codebase);
        assertStringContains('<strong>Name:</strong> zenmemes', $codebase);
        assertStringContains('<strong>Admin:</strong>', $codebase);
        assertStringContains('<article class="card" data-role="codebase-sizes">', $codebase);
        assertStringContains('<h2>Sizes</h2>', $codebase);
        assertTrue((bool) preg_match('#stat -c %s state/cache/archive-exports/[0-9a-f]{64}/archive\.tar\.gz#', $codebase), 'unbuilt archives still name their size command');
        assertStringContains('Read-model database', $codebase);
        assertStringContains('git -C state/local_repository count-objects -v', $codebase);
        assertStringContains('Download: Content repository (.tar.gz)', $codebase);
        assertStringContains('grep &#039;^Instance-Name:&#039; state/local_repository/records/instance/public.txt', $codebase);
        assertStringContains("SELECT username_token, MIN(username) AS username FROM profiles WHERE approved_by_label = &#039;root&#039; GROUP BY username_token ORDER BY username_token ASC;", $codebase);
        assertStringContains('class="nav"', $codebase);
        assertStringContains('class="nav-link is-active" href="/tools/codebase/"', $codebase);
        assertStringNotContains('class="nav-link" href="/tools/">Tools</a>', $codebase);
        assertStringContains('<h2>Codebase</h2>', $codebase);
        assertStringContains('Working tree', $codebase);
        assertStringContains('Branch', $codebase);
        assertStringContains(\ForumRewrite\ReadModel\ReadModelMetadata::repositoryHead(dirname(__DIR__)), $codebase);
        assertStringContains('Repository head', $codebase);
        assertStringContains('Read model', $codebase);
        assertStringContains('Schema version', $codebase);
        assertStringContains('Schema fingerprint', $codebase);
        assertStringContains('Lock status', $codebase);
        assertStringContains('Read-model rows', $codebase);
        assertStringContains('git -C state/local_repository rev-parse HEAD', $codebase);
        assertStringContains("SELECT value FROM metadata WHERE key = &#039;schema_version&#039;;", $codebase);
        assertStringContains("SELECT value FROM metadata WHERE key = &#039;schema_fingerprint&#039;;", $codebase);
        assertStringContains('flock -n state/cache/forum-rewrite.lock -c true', $codebase);
        assertStringContains('SELECT COUNT(*) FROM posts;', $codebase);
        assertStringContains('/downloads/repository.tar.gz', $codebase);
        assertFingerprintedAsset($codebase, 'tool-details.css');
        assertStringContains('Feature Flags', $featureFlags);
        assertStringContains('class="nav"', $featureFlags);
        assertStringContains('class="nav-link is-active" href="/tools/feature-flags/"', $featureFlags);
        assertStringNotContains('Static Page Serving', $featureFlags);
        assertStringNotContains('High-traffic mode', $featureFlags);
        assertStringContains('<h1>Operations</h1>', $operations);
        assertStringContains('class="nav-link is-active" href="/tools/operations/"', $operations);
        assertStringContains('Static Page Serving', $operations);
        assertStringContains('aria-label="Static Page Serving"', $operations);
        assertStringNotContains('High-traffic mode', $operations);
        assertStringContains('aria-label="Read-only, requires a root-approved identity to change."', $operations);
        assertStringNotContains('data-high-traffic-control', $operations);
        assertStringNotContains('data-high-traffic-status', $operations);
        assertStringNotContains('high_traffic_control', $operations);
        assertFingerprintedAsset($operations, 'tool-details.css');
        assertStringNotContains('class="nav-link" href="/tools/">Tools</a>', $featureFlags);
        // The Tools bar follows the launcher's groups, with a divider between each.
        $toolsBar = substr($featureFlags, (int) strpos($featureFlags, '<div class="nav tools-nav"'));
        $toolsBar = substr($toolsBar, 0, (int) strpos($toolsBar, '</div>'));
        assertSame(count(\ForumRewrite\Tools\ToolsPageSupport::groups()) - 1, substr_count($toolsBar, 'tools-nav-divider'));
        $order = ['href="/tools/outbox/"', 'href="/activity/"', 'href="/users/pending"', 'href="/account/sign-in/"', 'href="/offline/"', 'href="/docs/"', 'href="/tools/feature-flags/"', 'href="/tools/operations/"'];
        for ($i = 1; $i < count($order); $i++) {
            assertOrdered($toolsBar, $order[$i - 1], $order[$i]);
        }
        assertStringNotContains('href="/account/key/"', $toolsBar);
        assertStringContains('class="nav-link nav-link-standalone" href="/activity/"', $featureFlags);
        assertStringContains('class="nav-link nav-link-standalone" href="/forte"', $featureFlags);
        assertFingerprintedAsset($featureFlags, 'feature_flags.js');
        assertFingerprintedAsset($featureFlags, 'tool-details.css');
        assertStringContains('FORUM_UNICODE_AUTHORED_TEXT', $featureFlags);
        assertStringContains('FORUM_EMOJI_AUTHORED_TEXT', $featureFlags);
        assertStringContains('FORUM_APP_VERSION_NOTIFICATION', $featureFlags);
        assertStringContains('FORUM_THREAD_DENSITY_TOGGLE_ENABLED', $featureFlags);
        assertStringContains('DEDALUS_AGENT_REPLIES_ENABLED', $featureFlags);
        assertStringContains('DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED', $featureFlags);
        assertStringContains('data-role="feature-flag-source">default</span>', $featureFlags);
        assertStringContains('feature-flag-row', $featureFlags);
        assertStringContains('Visitor Statistics', $visitorStatistics);
        assertStringContains('server-authenticated root-approved identity', $visitorStatistics);
        assertStringContains('role="switch"', $featureFlags);
        assertStringContains('About zenmemes', $about);
        assertStringContains('extraordinary people', $about);
        assertStringNotContains('Harvard St Commons', $about);
        assertStringContains('continuous social graph', $about);
        assertStringContains('/tools/backup/', $about);
        assertStringNotContains('Identity ID', $profile);
        assertStringContains('<summary>Public key</summary>', $profile);
        assertStringContains('BEGIN PGP PUBLIC KEY BLOCK', $profile);
        assertStringContains('Approved by:</strong>', $profile);
        assertStringContains('root', $profile);
        assertStringContains('<h1 class="account-name">guest</h1>', $username);
        assertStringNotContains('Approved Profiles', $username);
        assertStringContains('<span class="chip chip--approved">Approved</span>', $username);
        assertStringContains('href="/user/guest?tab=identities" data-person-tab="identities">Identities</a>', $username);
        assertStringContains('<div data-person-panel="identities" hidden>', $username);
        assertStringContains('<div data-person-panel="threads">', $username);
        assertStringContains('href="/user/guest?tab=identities" data-person-tab="identities" aria-current="page">Identities</a>', $usernameIdentities);
        assertStringContains('<div data-person-panel="identities">', $usernameIdentities);
        assertStringContains('<div data-person-panel="threads" hidden>', $usernameIdentities);
        assertStringContains('href="/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954"', $usernameIdentities);
        assertStringContains('<span class="meta person-identity__status">Active <time datetime=', $usernameIdentities);
        assertStringContains('<div class="starfield banner" data-seed="guest" aria-hidden="true"></div>', $username);
        assertStringNotContains('Combined threads:', $username);
        assertStringContains('Users', $users);
        assertStringContains('/user/guest', $users);
        assertStringNotContains('Username route:', $users);
        assertStringNotContains('Profile:', $users);
        assertStringNotContains('/users/pending/', $users);
        assertStringContains('href="/tags/"', $tags);
        assertStringContains('class="nav-link board-tags-link is-active" href="/tags/" aria-current="page"', $tags);
        assertStringNotContains('aria-current="page">All</a>', $tags);
        assertStringNotContains('New Post</a>', $tags);
        assertStringNotContains('class="nav-link is-active" href="/threads/?view=all&amp;sort=newest"', $tags);
        assertStringNotContains('class="nav-link is-active" href="/threads/?view=all&amp;sort=oldest"', $tags);
        assertStringContains('/threads/?view=all&amp;sort=newest', $tags);
        assertStringContains('/threads/?view=liked&amp;sort=newest', $tags);
        assertStringContains('/threads/?view=all&amp;sort=oldest', $tags);
        assertStringContains('/threads/?view=all&amp;sort=top', $tags);
        assertStringContains('href="/compose/thread"', $tags);
        assertStringContains('/tags/general', $tags);
        assertStringContains('/tags/bug', $tags);
        assertStringNotContains('<p class="eyebrow">Tag</p>', $tagPage);
        assertStringNotContains('>1 thread</p>', $tagPage);
        assertStringContains('<h1>#bug</h1>', $tagPage);
        assertStringContains('href="/tags/">Back to Tags</a>', $tagPage);
        // Back to Tags sits in the title card above the threads (loose_elements).
        assertTrue(strpos($tagPage, 'Back to Tags') < strpos($tagPage, '/threads/root-001'));
        assertStringNotContains('Score: 0', $tagPage);
        assertStringContains('/threads/root-001', $tagPage);
        assertStringContains('Waiting (', $pendingUsers);
        assertFingerprintedAsset($pendingUsers, 'pending_approvals.js');
        assertStringContains('meta name="app-version" content="' . ReadModelMetadata::repositoryHead(dirname(__DIR__)) . '"', $board);
        assertStringContains('var allowed = ["light","dark","console","lcd","chicago","vapor","forge","sticker","bubblegum","spearmint","arena","thermal","whitehot","word97","midnight","gloss","glossdark","engagify","underground","undergrounddark","ochre"];', $board);
        assertStringContains('data-role="theme-menu"', $board);
        assertStringContains('aria-haspopup="menu"', $board);
        assertStringContains('data-theme-option="auto"', $board);
        assertStringContains('data-theme-option="thermal"', $board);
        assertStringContains('data-theme-option="whitehot"', $board);
        assertStringContains('data-theme-option="gloss"', $board);
        // Engagify stays in the menu but out of the cycle button.
        assertSame(1, preg_match('/data-theme-option="engagify"[^>]*data-theme-cycle="skip"/', $board));
        assertSame(1, substr_count($board, 'data-theme-cycle="skip"'));
        assertStringContains('data-theme-option="word97"', $board);
        assertStringContains('data-theme-option="midnight"', $board);
        assertStringContains('data-theme-option="engagify"', $board);
        assertStringContains('data-theme-option="ochre"', $board);
        assertStringNotContains('data-theme-option="qdb"', $board);
        assertStringContains('class="site-status-bar"', $board);
        assertStringContains('data-heat="', $thread);
        assertStringContains('data-heat="', $tagPage);
        assertStringContains('data-action="theme-cycle"', $board);
        assertStringContains('<style data-role="critical-css">', $board);
        assertFingerprintedAsset($board, 'theme-light.css');
        assertStringNotContains('/assets/about.', $board);
        assertFingerprintedAsset($about, 'about.css');
        assertStringContains('class="card"', $board);
        assertStringContains('<link rel="preload" href="/assets/site.', $board);
        assertStringContains('as="style" fetchpriority="high">', $board);
        assertStringContains('media="print" onload="this.media=\'all\'"', $board);
        assertFingerprintedAsset($board, 'site.css');
        assertFingerprintedAsset($board, 'theme_toggle.js');
        assertFingerprintedAsset($board, 'compose_draft_clear.js');
        assertFingerprintedAsset($board, 'compose_disclosure.js');
        assertFingerprintedAsset($board, 'version_check.js');
        assertStringNotContains('/assets/thread_density_toggle.', $board);
        assertStringNotContains('data-role="thread-density-toggle"', $board);
        assertStringNotContains('data-role="thread-density-toggle"', $tagPage);
        assertStringNotContains('data-role="thread-density-toggle"', $thread);
        assertStringNotContains('data-role="thread-density-toggle"', $about);
        assertStringNotContains('data-role="thread-density-toggle"', $tags);
        assertStringNotContains('data-role="thread-density-toggle"', $tools);
        assertFingerprintedAsset($tools, 'tools.css');
        assertFingerprintedAsset($bookmarklets, 'tools.css');
        assertFingerprintedAsset($tags, 'tags.css');
        assertStringNotContains('/assets/tags.', $board);
        assertStringNotContains('/assets/tools.', $board);
        assertFingerprintedAsset($activity, 'activity.css');
        assertFingerprintedAsset($forteActivity, 'activity.css');
        assertFingerprintedAsset($account, 'identity.css');
        assertFingerprintedAsset($account, 'account.css');
        assertFingerprintedAsset($profile, 'identity.css');
        assertStringNotContains('/assets/account.', $profile);
        assertStringNotContains('/assets/pending_approvals.', $profile);
        assertFingerprintedAsset($thread, 'identity.css');
        assertFingerprintedAsset($post, 'identity.css');
        assertFingerprintedAsset($thread, 'content-interactions.css');
        assertFingerprintedAsset($post, 'content-interactions.css');
        assertStringNotContains('/assets/identity.', $board);
        assertStringNotContains('/assets/content-interactions.', $board);
        assertStringNotContains('/assets/activity.', $board);
        assertStringNotContains('data-role="thread-density-menu"', $board);
        assertStringNotContains('data-thread-density-option="comfortable"', $board);
        assertStringNotContains('data-thread-density-option="compact"', $board);
        assertStringNotContains('thread-density-menu-popover', $board);
        assertStringContains('class="thread-row"', $boardAllThreads);
        assertStringContains('class="card thread-card"', $tagPage);
        assertStringContains('data-role="app-version-banner"', $board);
        assertStringContains('New Post', $composeThread);
        assertStringContains('placeholder="Title — or we’ll use your first line"', $composeThread);
        assertStringContains('data-compose-disclosure="tags">', $composeThread);
        // Full composer order: body, Post row, Title, then tags (phones keep body and Post above the keyboard).
        $composeOrder = [strpos($composeThread, '<textarea name="body"'), strpos($composeThread, 'class="compose-form-actions"'), strpos($composeThread, 'class="compose-title"'), strpos($composeThread, 'class="compose-tools"')];
        assertSame($composeOrder, array_filter($composeOrder, 'is_int'));
        assertSame($composeOrder, (static function (array $positions): array { sort($positions); return $positions; })($composeOrder));
        $forteDialogForm = substr($forte, strpos($forte, 'data-paned-new-thread-dialog'));
        assertSame(true, strpos($forteDialogForm, '<textarea name="body"') < strpos($forteDialogForm, 'class="compose-form-actions"'));
        assertSame(true, strpos($forteDialogForm, 'class="compose-form-actions"') < strpos($forteDialogForm, 'class="compose-title"'));
        assertStringNotContains('class="compose-title"', $board);
        assertStringNotContains('class="compose-tools"', $board);
        assertStringNotContains('data-compose-disclosure="tags" open', $composeThread);
        assertStringNotContains('data-compose-disclosure="tags" open', $prefilledSubjectCompose);
        assertStringContains('aria-label="Title" placeholder="Title — or we’ll use your first line" value="Saved Title"', $prefilledSubjectCompose);
        assertStringContains('data-compose-disclosure="tags" open>', $prefilledTagsCompose);
        assertFingerprintedAsset($composeThread, 'browser_signing.js');
        assertStringContains('data-role="compose-identity-status" hidden', $composeThread);
        assertStringContains('data-action="submit-anonymous-compose"', $composeThread);
        assertStringContains('<details class="compose-action-menu" data-role="compose-action-menu">', $composeThread);
        // Guests see who they post as and where to choose a name; the head script hides it for a named browser.
        assertStringContains('<p class="meta compose-guest-note">Posting as guest · <a href="/account/key/#choose-name" data-action="compose-choose-name">Choose a name</a></p>', $composeThread);
        assertStringContains('data-compose-choose-name-state="1"', $composeThread);
        assertStringContains("document.documentElement.setAttribute('data-viewer-named', '')", $composeThread);
        assertStringContains('Bookmarklets', $bookmarklets);
        assertStringContains('class="nav"', $bookmarklets);
        assertStringContains('class="nav-link is-active" href="/tools/bookmarklets/"', $bookmarklets);
        assertStringNotContains('class="nav-link" href="/tools/">Tools</a>', $bookmarklets);
        assertFingerprintedAsset($bookmarklets, 'tools_bookmarklets.js');
        assertStringContains('data-bookmarklet-kind="clip"', $bookmarklets);
        assertStringContains('data-bookmarklet-kind="tweet"', $bookmarklets);
        assertStringNotContains('Thread ID:', $composeReply);
        assertStringNotContains('Parent ID:', $composeReply);
        assertFingerprintedAsset($composeReply, 'browser_signing.js');
        assertStringNotContains('/assets/inline_reply_form.js', $composeReply);
        assertStringContains('data-role="compose-identity-status" hidden', $composeReply);
        assertStringContains('data-action="submit-anonymous-compose"', $composeReply);
        assertStringContains('class="meta compose-guest-note"', $composeReply);
        assertStringContains('Storage and privacy', $account);
        assertStringContains('You’re posting as <span data-role="guest-name">guest</span>', $account);
        assertStringContains('data-action="clear-browser-identity"', $account);
        assertStringContains('Remove this key', $account);
        assertStringNotContains('View user page', $account);
        assertStringContains('Link identity', $account);
        assertStringContains('Saved browser identity:', $account);
        assertFingerprintedAsset($account, 'openpgp_loader.js');
        assertFingerprintedAsset($account, 'browser_signing.js');
        assertStringNotContains('Bootstrap post ID', $account);
        assertStringContains('class="nav-link is-active" href="/activity/?view=content"', $activity);
        assertStringContains('by guest on <time datetime="2026-04-10T12:05:00Z">Apr 10, 2026 at 12:05 UTC</time>', $activity);
        assertStringNotContains('Author: guest', $activity);
        assertStringContains('thread_label_add', $activity);
        assertStringContains('Labels added: bug, needs-review', $activity);
        assertStringContains('/threads/root-001', $activity);
        assertStringContains('Relevant files (', $activity);
        assertStringContains('records/posts/root-001.txt', $activity);
        assertStringContains('records/thread-labels/thread-label-20260415153000-ab12cd34.txt', $activity);
        assertStringContains('href="/source/current/records/posts/root-001.txt"', $activity);
        assertStringContains('href="/source/current/records/thread-labels/thread-label-20260415153000-ab12cd34.txt"', $activity);
        assertStringContains('Commit:', $activity);
        assertStringContains('commit unavailable', $activity);
        assertStringContains('Record signature:', $activity);
        assertStringContains('anonymous unsigned', $activity);
        assertStringNotContains('@ commit unavailable', $activity);
        assertStringContains('## This instance', $llms);
        assertStringContains('POST /api/create_prepared_post', $llms);
        assertStringContains('GET /api/list_index', $llms);
        assertStringContains('(/api/version)', $llms);
    }

    public function testBootstrapPostShowsUnavailablePublicKeyWhenProfileKeyIsEmpty(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $this->render($application, '/');

        $pdo = new PDO('sqlite:' . $this->databasePath);
        $pdo->exec("UPDATE profiles SET public_key = '' WHERE profile_slug = 'openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'");
        $pdo->exec("UPDATE posts SET board_tags_json = '[\"identity\",\"internal\"]' WHERE post_id = 'root-001'");

        $post = $this->render($application, '/posts/root-001');

        assertStringContains('Public key unavailable.', $post);
        assertStringNotContains('BEGIN PGP PUBLIC KEY BLOCK', $post);
    }

    public function testPostPagesExposeAvailableAuthorPublicKeyLink(): void
    {
        [$projectRoot, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);

        $this->render($application, '/posts/root-001');
        $pdo = new PDO('sqlite:' . $databasePath);
        $pdo->exec("UPDATE posts SET author_identity_id = NULL, author_profile_slug = NULL WHERE post_id = 'root-001'");
        $keylessPost = $this->render($application, '/posts/root-001');
        assertStringNotContains('/source/current/records/public-keys/', $keylessPost);

        $statement = $pdo->prepare(
            'UPDATE posts
             SET author_identity_id = :identity_id, author_profile_slug = :profile_slug
             WHERE post_id = :post_id'
        );
        $statement->execute([
            'identity_id' => 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
            'profile_slug' => 'openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
            'post_id' => 'root-001',
        ]);

        $thread = $this->render($application, '/threads/root-001');
        $post = $this->render($application, '/posts/root-001');
        $href = 'href="/source/current/records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc"';

        assertStringNotContains($href, $thread);
        assertStringContains($href, $post);
        assertSame(1, substr_count($post, $href));
        assertOrdered($post, '<th scope="row">Signature</th>', '<th scope="row">Public key</th>');
        // The file links open in small windows (file_windows.js); the links stay plain links.
        assertStringContains('<table class="codebase-facts post-facts" data-file-windows>', $post);
        assertFingerprintedAsset($post, 'file_windows.js');
    }

    public function testThreadRootCardOmitsDuplicateTitleLine(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-title-dedupe-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);

        file_put_contents(
            $repositoryRoot . '/records/posts/title-match-001.txt',
            "Post-ID: title-match-001\n"
            . "Created-At: 2026-04-10T13:00:00Z\n"
            . "Board-Tags: general\n"
            . "Subject: Echoes at Dawn\n"
            . "\n"
            . "Echoes at Dawn\n"
            . "Second poem line.\n"
            . "Third poem line.\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/title-empty-001.txt',
            "Post-ID: title-empty-001\n"
            . "Created-At: 2026-04-10T13:05:00Z\n"
            . "Board-Tags: general\n"
            . "Subject: Just the title\n"
            . "\n"
            . "Just the title\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/no-subject-long-001.txt',
            "Post-ID: no-subject-long-001\n"
            . "Created-At: 2026-04-10T13:10:00Z\n"
            . "Board-Tags: general\n"
            . "\n"
            . "This is a fairly long single-line post body that exceeds the eighty character excerpt limit used for titles when no subject is provided at all.\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/title-match-blank-line-001.txt',
            "Post-ID: title-match-blank-line-001\n"
            . "Created-At: 2026-04-10T13:15:00Z\n"
            . "Board-Tags: general\n"
            . "Subject: On Accessibility\n"
            . "\n"
            . "On Accessibility\n"
            . "\n"
            . "First real line.\n"
            . "Second real line.\n"
        );

        $databasePath = sys_get_temp_dir() . '/forum-rewrite-title-dedupe-db-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $titleMatch = $this->render($application, '/threads/title-match-001');
        $titleEmpty = $this->render($application, '/threads/title-empty-001');
        $noSubjectLong = $this->render($application, '/threads/no-subject-long-001');
        $titleMatchBlankLine = $this->render($application, '/threads/title-match-blank-line-001');

        assertStringContains('<h1>Echoes at Dawn</h1>', $titleMatch);
        assertStringContains('<div class="body">Second poem line.', $titleMatch);
        assertStringNotContains('<div class="body">Echoes at Dawn', $titleMatch);
        assertStringContains('Third poem line.', $titleMatch);

        assertStringContains('<h1>Just the title</h1>', $titleEmpty);
        assertStringContains('<div class="body"></div>', $titleEmpty);

        // The excerpt title would repeat the body's opening, so it stays only for the outline.
        assertStringMatches('/<h1 class="visually-hidden">[^<]*\.\.\.<\/h1>/', $noSubjectLong);
        assertStringContains('This is a fairly long single-line post body that exceeds the eighty character excerpt limit used for titles when no subject is provided at all.', $noSubjectLong);

        assertStringContains('<h1>On Accessibility</h1>', $titleMatchBlankLine);
        assertStringContains('<div class="body">First real line.', $titleMatchBlankLine);
        assertStringNotContains('<div class="body"><br', $titleMatchBlankLine);
    }

    public function testThreadMergesSameAuthorQuickRepliesIntoContinuations(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-continuation-merge-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);

        file_put_contents(
            $repositoryRoot . '/records/posts/cont-merge-root.txt',
            "Post-ID: cont-merge-root\n"
            . "Created-At: 2026-05-01T10:00:00Z\n"
            . "Board-Tags: general\n"
            . "Subject: Continuation merge test\n"
            . "\n"
            . "Root body.\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/cont-merge-r1.txt',
            "Post-ID: cont-merge-r1\n"
            . "Created-At: 2026-05-01T10:05:00Z\n"
            . "Board-Tags: general\n"
            . "Thread-ID: cont-merge-root\n"
            . "Parent-ID: cont-merge-root\n"
            . "\n"
            . "First quick reply.\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/cont-merge-r2.txt',
            "Post-ID: cont-merge-r2\n"
            . "Created-At: 2026-05-01T10:12:00Z\n"
            . "Board-Tags: general\n"
            . "Thread-ID: cont-merge-root\n"
            . "Parent-ID: cont-merge-root\n"
            . "\n"
            . "Second quick reply.\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/cont-merge-r3.txt',
            "Post-ID: cont-merge-r3\n"
            . "Created-At: 2026-05-01T10:35:00Z\n"
            . "Board-Tags: general\n"
            . "Thread-ID: cont-merge-root\n"
            . "Parent-ID: cont-merge-root\n"
            . "\n"
            . "Late reply after a gap.\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/cont-merge-r4.txt',
            "Post-ID: cont-merge-r4\n"
            . "Created-At: 2026-05-01T10:52:00Z\n"
            . "Board-Tags: general\n"
            . "Thread-ID: cont-merge-root\n"
            . "Parent-ID: cont-merge-root\n"
            . "\n"
            . "Another late reply after a second gap.\n"
        );

        $databasePath = sys_get_temp_dir() . '/forum-rewrite-continuation-merge-db-' . bin2hex(random_bytes(6)) . '.sqlite3';
        // Collapsing is off by default; the operator turns it on from the site.
        $flagPath = $repositoryRoot . '/records/instance/feature-flags.txt';
        if (!is_dir(dirname($flagPath))) { mkdir(dirname($flagPath), 0777, true); }
        file_put_contents($flagPath, "Schema: site-feature-flags-v1\n\nFORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED: true\n");
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $thread = $this->render($application, '/threads/cont-merge-root');

        $tags = [];
        foreach (['root', 'r1', 'r2', 'r3', 'r4'] as $suffix) {
            $postId = $suffix === 'root' ? 'cont-merge-root' : 'cont-merge-' . $suffix;
            assertTrue(
                preg_match('/<article id="post-' . preg_quote($postId, '/') . '"[^>]*>/', $thread, $match) === 1,
                'Expected to find article tag for ' . $postId . '.'
            );
            $tags[$suffix] = $match[0];
        }

        assertStringNotContains('continuation', $tags['root']);
        assertStringContains('continuation', $tags['r1']);
        assertStringContains('continuation', $tags['r2']);
        assertStringNotContains('continuation', $tags['r3']);
        assertStringNotContains('continuation', $tags['r4']);
        assertStringContains('data-author="guest"', $tags['root']);
        assertStringContains('data-author="guest"', $tags['r1']);

        // The byline moves to the run's LAST post (r2): root and r1 (the run's head and middle
        // piece) hide their meta and instead carry a hover-revealed time; r2 shows the meta inline.
        assertStringContains('meta-deferred', $tags['root']);
        assertStringContains('data-time="10:00"', $tags['root']);
        assertStringContains('meta-deferred', $tags['r1']);
        assertStringContains('data-time="10:05"', $tags['r1']);
        assertStringNotContains('meta-deferred', $tags['r2']);
        assertStringNotContains('data-time=', $tags['r2']);

        assertStringContains('<a class="post-card-permalink" href="/posts/cont-merge-r1"', $thread);
        assertStringContains('<a class="post-card-permalink" href="/posts/cont-merge-r2"', $thread);
        assertStringNotContains('post-card-actions-toggle', $thread);
        assertStringNotContains('>Actions</button>', $thread);

        assertTrue(
            preg_match('/<article id="post-cont-merge-root"[^>]*>.*?<\/article>/s', $thread, $rootBlockMatch) === 1,
            'Expected to find the root card block.'
        );
        // No byline here. Match the byline's own attribute: a guest post's Retract control
        // (shown to operators) also has meta paragraphs for its feedback.
        assertStringNotContains('data-post-byline', $rootBlockMatch[0]);

        assertTrue(
            preg_match('/<article id="post-cont-merge-r2"[^>]*>.*?<p class="meta"[^>]*>(.*?)<\/p>/s', $thread, $metaMatch) === 1,
            'Expected to find the run tail (r2) meta line.'
        );
        // The replies are right below, so the byline carries no reply count.
        assertStringNotContains('replies', $metaMatch[1]);

        file_put_contents($flagPath, "Schema: site-feature-flags-v1\n\nFORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED: false\n");
        $separate = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/threads/cont-merge-root');
        assertStringNotContains(' continuation', $separate);
        assertStringNotContains('meta-deferred', $separate);
        assertStringNotContains('4 replies', $separate);
        foreach (['root', 'r1', 'r2', 'r3', 'r4'] as $suffix) {
            assertSame(1, preg_match('/<article id="post-cont-merge-' . $suffix . '"[^>]*>(.*?)<\/article>/s', $separate, $card));
            assertStringContains('<p class="meta"', $card[1]);
            assertStringContains('post-card-actions', $card[1]);
        }
        // Without a site setting the default (off) applies again.
        unlink($flagPath);
        $restored = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/threads/cont-merge-root');
        assertStringNotContains(' continuation', $restored);
        assertStringNotContains('4 replies', $restored);
        assertSame(1, preg_match('/<article id="post-cont-merge-root"[^>]*>.*?data-post-byline/s', $restored));

        exec('rm -rf ' . escapeshellarg($repositoryRoot));
        @unlink($databasePath);
    }

    public function testThreadCardOmitsDuplicatePreviewLine(): void
    {
        $renderer = new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates');

        $matchingThread = [
            'root_post_id' => 'card-preview-match-001',
            'subject' => 'Just a Title',
            'body_preview' => 'Just a Title',
            'thread_labels' => [],
            'reply_count' => 0,
            'last_activity_at' => null,
            'root_post_created_at' => null,
        ];
        $differingThread = [
            'root_post_id' => 'card-preview-differ-001',
            'subject' => 'Different Title',
            'body_preview' => 'Actual preview text',
            'thread_labels' => [],
            'reply_count' => 0,
            'last_activity_at' => null,
            'root_post_created_at' => null,
        ];
        $longNoSubjectBody = 'This is another fairly long single-line post body that exceeds the eighty character excerpt limit for titles when no subject is provided.';
        $noSubjectLongThread = [
            'root_post_id' => 'card-preview-no-subject-long-001',
            'subject' => '',
            'body_preview' => $longNoSubjectBody,
            'thread_labels' => [],
            'reply_count' => 0,
            'last_activity_at' => null,
            'root_post_created_at' => null,
        ];

        $matchingCard = $renderer->renderFragment('partials/thread_card.php', ['thread' => $matchingThread]);
        $differingCard = $renderer->renderFragment('partials/thread_card.php', ['thread' => $differingThread]);
        $noSubjectLongCard = $renderer->renderFragment('partials/thread_card.php', ['thread' => $noSubjectLongThread]);

        assertStringContains('<h2><a href="/threads/card-preview-match-001">Just a Title</a></h2>', $matchingCard);
        assertStringNotContains('thread-card__preview', $matchingCard);

        assertStringContains('<h2><a href="/threads/card-preview-differ-001">Different Title</a></h2>', $differingCard);
        assertStringContains('<p class="thread-card__preview">Actual preview text</p>', $differingCard);

        assertStringMatches('/<h2><a[^>]*>[^<]*\.\.\.<\/a><\/h2>/', $noSubjectLongCard);
        assertStringContains('<p class="thread-card__preview">' . $longNoSubjectBody . '</p>', $noSubjectLongCard);
    }

    public function testThreadCardWrapsMediaEmbedPreviewInDiv(): void
    {
        // A <details> embed inside <p> makes the parser close the <p> early and turn the
        // stray </p> into an empty unclassed <p>, which Word 97 and Midnight draw as a box.
        // Media embeds are off by default, so turn them on for this render only.
        $previous = getenv('FORUM_MEDIA_EMBEDS_ENABLED');
        putenv('FORUM_MEDIA_EMBEDS_ENABLED=true');
        try {
            $renderer = new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates');
            $card = $renderer->renderFragment('partials/thread_card.php', ['thread' => [
                'root_post_id' => 'card-preview-embed-001',
                'subject' => 'Artist - Title',
                'body_preview' => "https://open.spotify.com/album/3LVR5at2HIWpbqFfV7Zzdj  #rapclub",
                'thread_labels' => ['rapclub'],
                'reply_count' => 0,
                'last_activity_at' => null,
                'root_post_created_at' => null,
            ]]);
        } finally {
            putenv($previous === false ? 'FORUM_MEDIA_EMBEDS_ENABLED' : 'FORUM_MEDIA_EMBEDS_ENABLED=' . $previous);
        }

        assertStringContains('media-embed-card', $card);
        assertStringContains('<div class="thread-card__preview">', $card);
        assertStringNotContains('<p class="thread-card__preview">', $card);
    }

    public function testPostAndActivityLinkAdjacentSignatureFiles(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-signature-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents($repositoryRoot . '/records/posts/root-001.txt.asc', "detached signature\n");
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-signature-db-' . bin2hex(random_bytes(6)) . '.sqlite3';

        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $post = $this->render($application, '/posts/root-001');
        $activity = $this->render($application, '/activity/?view=content');
        $signature = $this->render($application, '/source/current/records/posts/root-001.txt.asc');

        assertStringContains('<th scope="row">Signature</th>', $post);
        assertStringContains('href="/source/current/records/posts/root-001.txt.asc"', $post);
        assertStringContains('detached signature', $activity);
        assertStringContains('href="/source/current/records/posts/root-001.txt.asc"', $activity);
        assertSame("detached signature\n", $signature);
    }

    public function testAppVersionNotificationCanBeDisabled(): void
    {
        $previousFlag = getenv('FORUM_APP_VERSION_NOTIFICATION');
        putenv('FORUM_APP_VERSION_NOTIFICATION=false');

        try {
            @unlink($this->databasePath);
            $application = new Application(
                dirname(__DIR__),
                $this->repositoryRoot,
                $this->databasePath,
            );

            $board = $this->render($application, '/');

            assertStringNotContains('meta name="app-version"', $board);
            assertStringNotContains('meta name="app-version-endpoint"', $board);
            assertStringNotContains('/assets/version_check.', $board);
            assertStringNotContains('data-role="app-version-banner"', $board);
            assertStringNotContains('A new version is available.', $board);
            assertFingerprintedAsset($board, 'site.css');
            assertFingerprintedAsset($board, 'compose_draft_clear.js');
            assertFingerprintedAsset($board, 'theme_toggle.js');
        } finally {
            if ($previousFlag === false) {
                putenv('FORUM_APP_VERSION_NOTIFICATION');
            } else {
                putenv('FORUM_APP_VERSION_NOTIFICATION=' . $previousFlag);
            }
        }
    }

    public function testReadingMarginsAreHiddenByDefaultAndShownOnLayoutPagesWhenFlagEnabled(): void
    {
        $previousFlag = getenv('FORUM_READING_MARGINS_ENABLED');
        putenv('FORUM_READING_MARGINS_ENABLED');

        try {
            @unlink($this->databasePath);
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
            $thread = $this->render($application, '/threads/root-001');
            assertStringNotContains('data-role="reading-margins"', $thread);
            assertStringNotContains('readingMarginsStorageKey)', $thread);
            assertStringNotContains('reading_margins', $thread);

            putenv('FORUM_READING_MARGINS_ENABLED=true');
            @unlink($this->databasePath);
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
            $thread = $this->render($application, '/threads/root-001');

            assertFingerprintedAsset($thread, 'reading_margins.js');
            assertFingerprintedAsset($thread, 'reading-margins.css');
            assertStringContains('data-role="reading-margins"', $thread);
            assertStringContains('localStorage.getItem(browserRuntime.readingMarginsStorageKey)', $thread);
            assertStringContains('"readingMarginsStorageKey":"forum-zenmemes-reading-margins"', $thread);
            // Stops -8 to 13 in fifths of the normal column; 0 and 5 are its
            // edges, checked in the server's HTML. Stops outside it start hidden.
            foreach (range(-8, 13) as $index => $position) {
                $home = $position === 0 || $position === 5;
                $outside = $position < 0 || $position > 5;
                assertStringContains('name="reading-margin-' . $index . '" value="' . $position . '"', $thread);
                assertStringContains('style="--at: ' . $position . '"' . ($home ? ' checked' : '') . ($outside ? ' hidden' : '') . '>', $thread);
            }
            assertStringNotContains('data-reading-margin-edge', $thread);
            // The ruler sits between the header and the column it moves.
            assertTrue(strpos($thread, 'data-role="reading-margins"') < strpos($thread, '<main class="main">'));
            // Every page in the main layout gets the ruler, the gallery included.
            foreach (['/', '/threads/?view=all', '/tags/bug/', '/recent/', '/search?q=hello', '/users/', '/unread',
                '/messages/', '/about/', '/tools/', '/docs/', '/tools/bookmarklets'] as $rulerPath) {
                $page = $this->render($application, $rulerPath);
                assertStringContains('data-role="reading-margins"', $page);
                assertFingerprintedAsset($page, 'reading_margins.js');
            }
            // The gallery needs image content on as well.
            putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
            putenv('FORUM_IMAGE_GALLERY_ENABLED=true');
            try {
                $gallery = $this->render(new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath), '/gallery/');
            } finally {
                putenv('FORUM_IMAGE_CONTENT_ENABLED');
                putenv('FORUM_IMAGE_GALLERY_ENABLED');
            }
            assertStringContains('<main class="main">', $gallery);
            assertStringContains('data-role="reading-margins"', $gallery);
            assertFingerprintedAsset($gallery, 'reading_margins.js');

            $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/reading-margins.css');
            assertStringContains(':root[data-reading-margins] .main', $css);
            // The header follows a chosen column.
            assertStringContains(':root[data-reading-margins] .shell > .site-header', $css);
        } finally {
            if ($previousFlag === false) {
                putenv('FORUM_READING_MARGINS_ENABLED');
            } else {
                putenv('FORUM_READING_MARGINS_ENABLED=' . $previousFlag);
            }
        }
    }

    public function testThreadDensityToggleIsHiddenByDefaultAndShownWhenFlagEnabled(): void
    {
        $previousFlag = getenv('FORUM_THREAD_DENSITY_TOGGLE_ENABLED');
        putenv('FORUM_THREAD_DENSITY_TOGGLE_ENABLED=true');

        try {
            @unlink($this->databasePath);
            $application = new Application(
                dirname(__DIR__),
                $this->repositoryRoot,
                $this->databasePath,
            );

            $board = $this->render($application, '/');
            $tagPage = $this->render($application, '/tags/bug');
            $thread = $this->render($application, '/threads/root-001');

            assertFingerprintedAsset($tagPage, 'thread_density_toggle.js');
            assertStringContains('data-role="thread-density-toggle"', $tagPage);
            // ZenMemes' list board is already the dense view, so it has no density toggle.
            assertStringNotContains('data-role="thread-density-toggle"', $board);
            assertStringNotContains('data-role="thread-density-toggle"', $thread);
            assertStringContains('var densityStorageKey = browserRuntime.threadDensityStorageKey;', $tagPage);
            assertStringNotContains('var densityStorageKey = browserRuntime.threadDensityStorageKey;', $thread);
            assertStringContains('"threadDensityStorageKey":"forum-zenmemes-thread-density"', $tagPage);
            assertStringContains('data-role="thread-density-menu"', $tagPage);
            assertStringContains('data-thread-density-option="comfortable"', $tagPage);
            assertStringContains('data-thread-density-option="compact"', $tagPage);
            assertStringContains('thread-density-menu-popover', $tagPage);
        } finally {
            if ($previousFlag === false) {
                putenv('FORUM_THREAD_DENSITY_TOGGLE_ENABLED');
            } else {
                putenv('FORUM_THREAD_DENSITY_TOGGLE_ENABLED=' . $previousFlag);
            }
        }
    }

    public function testFeatureFlagsPageShowsSiteBackedValuesAndLayoutUsesThem(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-flags-render-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents(
            $repositoryRoot . '/records/instance/feature-flags.txt',
            "Schema: site-feature-flags-v1\n\nFORUM_APP_VERSION_NOTIFICATION: false\n"
        );
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-flags-render-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $board = $this->render($application, '/');
        $featureFlags = $this->render($application, '/tools/feature-flags/');

        assertStringNotContains('meta name="app-version"', $board);
        assertStringNotContains('/assets/version_check.', $board);
        assertStringContains('FORUM_APP_VERSION_NOTIFICATION', $featureFlags);
        assertStringContains('data-role="feature-flag-source">site</span>', $featureFlags);
        assertStringContains('badge-overridden', $featureFlags);
    }

    public function testFeatureFlagsPageOrganizesEveryRegisteredFlagOnce(): void
    {
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
        $featureFlags = $this->render($application, '/tools/feature-flags/');

        foreach ([
            'Access and identity',
            'Authored content',
            'Forum experience',
            'Site rendering',
            'Agent replies',
            'LLM exchanges',
            'Fastmod',
        ] as $groupLabel) {
            assertSame(1, substr_count($featureFlags, 'class="feature-flag-group-heading">' . $groupLabel . '</h2>'));
        }

        foreach ((new FeatureFlagRegistry())->all() as $definition) {
            assertSame(1, substr_count($featureFlags, 'data-flag-key="' . $definition->key . '"'));
        }

        assertStringContains('role="switch"', $featureFlags);
        assertStringContains('badge-locked', $featureFlags);
        assertStringContains('requires Unicode authored text', $featureFlags);
    }

    public function testAutomaticGuestKeypairFlagRendersBrowserRuntimeOption(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-guest-keypair-flag-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents(
            $repositoryRoot . '/records/instance/feature-flags.txt',
            "Schema: site-feature-flags-v1\n\nFORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: true\n"
        );
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-guest-keypair-flag-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $board = $this->render($application, '/');
        $accountKey = $this->render($application, '/account/key/');
        $featureFlags = $this->render($application, '/tools/feature-flags/');

        assertStringContains('automaticGuestKeypairEnabled: true', $board);
        assertFingerprintedAsset($board, 'openpgp_loader.js');
        assertFingerprintedAsset($board, 'browser_signing.js');
        assertStringNotContains('data-role="automatic-guest-publication"', $accountKey);
        assertStringContains('FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED', $featureFlags);
        assertStringContains('Automatic guest keypair', $featureFlags);
    }

    public function testAutomaticGuestKeypairFlagIsIncludedInStaticBoardArtifact(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-guest-keypair-static-repository-' . bin2hex(random_bytes(6));
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-guest-keypair-static-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-guest-keypair-static-artifacts-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        mkdir($artifactRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents(
            $repositoryRoot . '/records/instance/feature-flags.txt',
            "Schema: site-feature-flags-v1\n\nFORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: true\n"
        );

        try {
            (new StaticArtifactBuilder(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot))->build();
            $index = (string) file_get_contents($artifactRoot . '/index.html');

            assertStringContains('automaticGuestKeypairEnabled: true', $index);
            assertFingerprintedAsset($index, 'openpgp_loader.js');
            assertFingerprintedAsset($index, 'browser_signing.js');
        } finally {
            $this->deleteTree($repositoryRoot);
            $this->deleteTree($artifactRoot);
            @unlink($databasePath);
        }
    }

    public function testBakedThreadArtifactCarriesItsPageTheme(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-page-theme-repository-' . bin2hex(random_bytes(6));
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-page-theme-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-page-theme-artifacts-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        mkdir($artifactRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        $profiles = \ForumRewrite\SiteProfileRegistry::all();
        $profiles['zenmemes']['pageThemes'] = ['/threads/root-001' => 'engagify'];
        \ForumRewrite\SiteProfileRegistry::setProfilesForTesting($profiles);

        try {
            $builder = new StaticArtifactBuilder(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
            $builder->build();
            assertTrue($builder->buildSingleRoute('/threads/root-001'));
            $thread = (string) file_get_contents($artifactRoot . '/threads/root-001.html');
            $board = (string) file_get_contents($artifactRoot . '/index.html');

            assertStringContains('data-page-theme="engagify" data-page-path="/threads/root-001"', $thread);
            assertStringNotContains('data-page-theme=', $board);
            // The baked release must also carry the theme's assets.
            assertTrue(is_file($artifactRoot . fingerprintedAssetPath($thread, 'theme-engagify.js')));
            assertTrue(is_file($artifactRoot . fingerprintedAssetPath($thread, 'theme-gloss.css')));
        } finally {
            \ForumRewrite\SiteProfileRegistry::setProfilesForTesting(null);
            $this->deleteTree($repositoryRoot);
            $this->deleteTree($artifactRoot);
            @unlink($databasePath);
        }
    }

    public function testFeatureFlagsPageReportsInvalidSiteRecordWithoutBreakingSite(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-flags-invalid-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents(
            $repositoryRoot . '/records/instance/feature-flags.txt',
            "Schema: site-feature-flags-v1\n\nFORUM_APP_VERSION_NOTIFICATION: nope\n"
        );
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-flags-invalid-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $board = $this->render($application, '/');
        $featureFlags = $this->render($application, '/tools/feature-flags/');

        assertStringContains('meta name="app-version"', $board);
        assertStringContains('FORUM_APP_VERSION_NOTIFICATION', $featureFlags);
        assertStringContains('data-role="feature-flag-source">invalid-site-value</span>', $featureFlags);
        assertStringContains('feedback feedback-error', $featureFlags);
    }

    public function testFeatureFlagsPageShowsLockedBadgeWithReasonForNonMutableFlags(): void
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-flags-locked-' . bin2hex(random_bytes(6));
        mkdir($root, 0700, true);
        $previousEnvironment = ['FORUM_SECRETS_PATH' => getenv('FORUM_SECRETS_PATH')];
        foreach ((new FeatureFlagRegistry())->all() as $definition) {
            $previousEnvironment[$definition->environmentVariable] = getenv($definition->environmentVariable);
            putenv($definition->environmentVariable);
        }
        // Exercise registry defaults regardless of the developer's private settings.
        putenv('FORUM_SECRETS_PATH=' . $root . '/unused-secrets.php');

        try {
            $repositoryRoot = $root . '/repository';
            mkdir($repositoryRoot, 0700);
            $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $root . '/index.sqlite3');
            $featureFlags = $this->render($application, '/tools/feature-flags/');

            assertStringContains('badge-locked', $featureFlags);
            assertStringContains('title="Not configurable from the site."', $featureFlags);
            assertStringContains('locked</span>', $featureFlags);
            assertStringContains('feature-flag-info-icon', $featureFlags);
            assertStringContains('title="Not configurable from the site." aria-label="Not configurable from the site."', $featureFlags);
        } finally {
            foreach ($previousEnvironment as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
            $this->deleteTree($root);
        }
    }

    public function testFeatureFlagsPageDimsAndWarnsOnDependencyBlockedFlag(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-flags-dependency-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents(
            $repositoryRoot . '/records/instance/feature-flags.txt',
            "Schema: site-feature-flags-v1\n\nFORUM_EMOJI_AUTHORED_TEXT: true\nFORUM_UNICODE_AUTHORED_TEXT: false\n"
        );
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-flags-dependency-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $featureFlags = $this->render($application, '/tools/feature-flags/');

        assertStringContains('feature-flag-row is-blocked', $featureFlags);
        assertStringContains('inactive', $featureFlags);
        assertStringContains('requires Unicode authored text', $featureFlags);
    }

    public function testNegativeRootScoreIsHiddenFromPublicListingsButStillReachable(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-negative-liked-fixture-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        mkdir($repositoryRoot . '/records/post-reactions');
        file_put_contents(
            $repositoryRoot . '/records/post-reactions/post-reaction-20260415153100-ab12cd35.txt',
            "Record-ID: post-reaction-20260415153100-ab12cd35\nCreated-At: 2026-04-15T15:31:00Z\nPost-ID: root-001\nOperation: add\nTags: flag\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"
        );
        file_put_contents(
            $repositoryRoot . '/records/thread-labels/thread-label-20260415153200-ab12cd36.txt',
            "Record-ID: thread-label-20260415153200-ab12cd36\nCreated-At: 2026-04-15T15:32:00Z\nThread-ID: root-001\nOperation: add\nLabels: like\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"
        );

        $databasePath = sys_get_temp_dir() . '/forum-rewrite-negative-liked-' . bin2hex(random_bytes(6)) . '.sqlite3';
        @unlink($databasePath);
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        $rootDefault = $this->render($application, '/');
        $likedNewest = $this->render($application, '/threads/?view=liked&sort=newest');
        $likedOldest = $this->render($application, '/threads/?view=liked&sort=oldest');
        $likedTop = $this->render($application, '/threads/?view=liked&sort=top');
        $allThreads = $this->render($application, '/threads/?view=all');
        $thread = $this->render($application, '/threads/root-001');
        $post = $this->render($application, '/posts/root-001');

        assertStringNotContains('href="/threads/root-001"', $rootDefault);
        assertStringNotContains('href="/threads/root-001"', $likedNewest);
        assertStringNotContains('href="/threads/root-001"', $likedOldest);
        assertStringNotContains('href="/threads/root-001"', $likedTop);
        assertStringNotContains('href="/threads/root-001"', $allThreads);
        assertStringContains('id="post-root-001"', $thread);
        assertStringContains('id="post-reply-001"', $thread);
        assertStringContains('<th scope="row">Score</th><td>-100</td>', $post);

        $this->deleteTree($repositoryRoot);
        @unlink($databasePath);
    }

    public function testApplicationRendersTextApisAndFeeds(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $apiIndex = $this->render($application, '/api/');
        $listIndex = $this->render($application, '/api/list_index');
        $thread = $this->render($application, '/api/get_thread?thread_id=root-001');
        $post = $this->render($application, '/api/get_post?post_id=root-001');
        $profile = $this->render($application, '/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
        $version = $this->render($application, '/api/version');
        $readModelStatus = $this->render($application, '/api/read_model_status');
        $oldServer = array_intersect_key($_SERVER, ['HTTP_HOST' => true, 'HTTPS' => true]);
        unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS']);
        $boardRss = $this->render($application, '/?format=rss');
        $threadRss = $this->render($application, '/threads/root-001?format=rss');
        $activityRss = $this->render($application, '/activity/?view=all&format=rss');
        try {
            // Feed readers follow these links, so they carry the site's own address.
            $_SERVER['HTTP_HOST'] = 'forum.example';
            $_SERVER['HTTPS'] = 'on';
            $siteBoardRss = $this->render($application, '/?format=rss');
            $siteThreadRss = $this->render($application, '/threads/root-001?format=rss');
            $siteActivityRss = $this->render($application, '/activity/?view=all&format=rss');
        } finally {
            unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS']);
            $_SERVER = $oldServer + $_SERVER;
        }

        assertStringContains('GET /api/version', $apiIndex);
        assertStringContains('GET /api/get_thread?thread_id=<id>', $apiIndex);
        assertStringContains('POST /api/analyze_post', $apiIndex);
        assertStringContains("root-001\tHello world\t1", $listIndex);
        assertStringContains('Created-At: 2026-04-10T12:00:00Z', $thread);
        assertStringContains('Last-Activity-At: 2026-04-10T12:05:00Z', $thread);
        assertStringContains('Score-Total: 0', $thread);
        assertStringContains('Labels: bug needs-review', $thread);
        assertStringContains('Thread-ID: root-001', $thread);
        assertStringContains('Post-ID: root-001', $post);
        assertStringContains('Created-At: 2026-04-10T12:00:00Z', $post);
        assertStringContains('Profile-Slug: openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $profile);
        assertStringContains('Approved: yes', $profile);
        assertSame(ReadModelMetadata::repositoryHead(dirname(__DIR__)) . "\n", $version);
        assertStringContains('status=ready', $readModelStatus);
        assertStringContains('lock_status=unlocked', $readModelStatus);
        assertStringContains('stale_marker=absent', $readModelStatus);
        assertStringContains('schema_version=' . ReadModelMetadata::SCHEMA_VERSION, $readModelStatus);
        assertStringContains('schema_fingerprint=' . ReadModelMetadata::expectedSchemaIdentity()['schema_fingerprint'], $readModelStatus);
        // Every feed is Atom; the old ?format=rss address serves the same feed as ?format=atom.
        assertStringContains('<feed xmlns="http://www.w3.org/2005/Atom">', $boardRss);
        assertSame($threadRss, $this->render($application, '/threads/root-001?format=atom'));
        assertStringContains('<title>Hello world</title>', $threadRss);
        assertStringContains('<updated>2026-04-10T12:05:00+00:00</updated>', $threadRss);
        assertStringContains('<title>Activity all</title>', $activityRss);
        assertStringContains('<link rel="alternate" type="text/html" href="http://localhost/threads/root-001"/>', $threadRss);
        // A thread's first post is titled by the thread; a reply by its author and first words, linked to its place in the thread.
        assertStringContains('<title type="text">Hello world</title>', $siteThreadRss);
        assertStringContains('<title type="text">guest: Reply body. Second line for context.</title>', $siteThreadRss);
        assertStringContains('<link rel="alternate" type="text/html" href="https://forum.example/threads/root-001#post-reply-001"/>', $siteThreadRss);
        assertStringContains('<id>tag:forum.example,2026-12-12:post/reply-001</id>', $siteThreadRss);
        assertStringContains('<author><name>guest</name></author>', $siteThreadRss);
        assertStringContains('<link rel="self" type="application/atom+xml" href="https://forum.example/threads/root-001?format=atom"/>', $siteThreadRss);
        assertStringContains('<link rel="alternate" type="text/html" href="https://forum.example/threads/root-001"/>', $siteBoardRss);
        assertStringContains('<link rel="self" type="application/atom+xml" href="https://forum.example/activity/?view=all&amp;format=atom"/>', $siteActivityRss);
        assertStringNotContains('localhost', $siteBoardRss . $siteThreadRss . $siteActivityRss);
    }

    public function testFeedsAreValidAtomAndPagesAnnounceThem(): void
    {
        @unlink($this->databasePath);
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);

        foreach (['/?format=atom', '/threads/?format=rss', '/threads/root-001?format=atom', '/activity/?view=all&format=atom', '/user/guest?format=atom'] as $path) {
            $xml = simplexml_load_string($this->render($application, $path));
            assertSame(true, $xml !== false, $path . ' parses as XML');
            assertSame('feed', $xml->getName(), $path);
            assertSame(['http://www.w3.org/2005/Atom'], array_values($xml->getNamespaces()), $path);
            foreach (['title', 'id', 'updated'] as $field) {
                assertSame(true, trim((string) $xml->{$field}) !== '', $path . ' feed ' . $field);
            }
            $ids = [];
            foreach ($xml->entry as $entry) {
                foreach (['title', 'id', 'updated'] as $field) {
                    assertSame(true, trim((string) $entry->{$field}) !== '', $path . ' entry ' . $field);
                }
                assertSame(true, (string) $entry->link['href'] !== '', $path . ' entry link');
                assertSame(true, strtotime((string) $entry->updated) !== false, $path . ' entry updated');
                $ids[] = (string) $entry->id;
            }
            assertSame(true, $ids !== [], $path . ' has entries');
            assertSame(count($ids), count(array_unique($ids)), $path . ' entry IDs are unique');
        }

        // Pages with a feed name it for feed readers in the head only (no visible link); pages without one don't.
        $thread = $this->render($application, '/threads/root-001');
        assertStringContains('<link rel="alternate" type="application/atom+xml" href="/threads/root-001?format=atom"', $thread);
        assertStringNotContains('>RSS</a>', $thread);
        $board = $this->render($application, '/threads/?view=all');
        assertStringContains('<link rel="alternate" type="application/atom+xml" href="/?format=atom"', $board);
        assertStringNotContains('>RSS</a>', $board);
        $activity = $this->render($application, '/activity/?view=all');
        assertStringContains('<link rel="alternate" type="application/atom+xml" href="/activity/?view=all&amp;format=atom"', $activity);
        assertStringNotContains('>RSS</a>', $activity);
        assertStringNotContains('application/atom+xml', $this->render($application, '/tags/'));
        // A person page's feed lists the posts the page lists, newest first.
        $person = simplexml_load_string($this->render($application, '/user/guest?format=atom'));
        assertSame('guest', (string) $person->title);
        assertSame('Hello world', (string) $person->entry[0]->title);
        assertSame('http://localhost/threads/root-001', (string) $person->entry[0]->link['href']);
        assertSame('<link rel="self" type="application/atom+xml" href="http://localhost/user/guest?format=atom"/>', $person->link[0]->asXML());
        $personPage = $this->render($application, '/user/guest');
        assertStringContains('<link rel="alternate" type="application/atom+xml" href="/user/guest?format=atom"', $personPage);
        assertStringNotContains('>RSS</a>', $personPage);
        assertStringContains('There is no page at this address', $this->render($application, '/user/nobody-here?format=atom'));
    }

    public function testActivityShowsGitSourceCommitForCanonicalRecords(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);

        $activity = $this->render($application, '/activity/?view=content');
        $postCommitSha = trim($this->runCommand($repositoryRoot, 'git log -1 --format=%H -- records/posts/root-001.txt'));

        assertStringContains('records/posts/root-001.txt', $activity);
        assertStringContains('href="/source/blob/' . $postCommitSha . '/records/posts/root-001.txt"', $activity);
        assertStringContains('href="/source/commits/' . $postCommitSha . '"', $activity);
        assertStringContains('title="' . $postCommitSha . '"', $activity);
        assertStringContains('Commit:', $activity);
        assertStringContains('>' . substr($postCommitSha, 0, 12) . '</a>', $activity);
        assertStringNotContains('@ ' . substr($postCommitSha, 0, 12), $activity);
    }

    public function testActivityCommitManifestLabelsCanonicalRecordsAndSafeLinks(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $this->render($application, '/activity/?view=content');
        $method = new ReflectionMethod($application, 'fetchActivity');
        $items = $method->invoke($application, 'content')['items'];
        $postCommitSha = trim($this->runCommand($repositoryRoot, 'git log -1 --format=%H -- records/posts/root-001.txt'));

        $item = array_values(array_filter(
            $items,
            static fn (array $item): bool => $item['post_id'] === 'root-001'
        ))[0];
        $entry = array_values(array_filter(
            $item['source_commit_files'],
            static fn (array $entry): bool => $entry['path'] === 'records/posts/root-001.txt'
        ))[0];

        assertSame('post record', $entry['role']);
        assertSame('/source/blob/' . $postCommitSha . '/records/posts/root-001.txt', $entry['href']);
    }

    public function testActivityCommitManifestLinksSignatureSignerKeyOutsideCommit(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $signaturePath = 'records/thread-labels/thread-label-20260415153000-ab12cd34.txt.asc';
        file_put_contents($repositoryRoot . '/' . $signaturePath, "detached signature\n");
        $this->runCommand($repositoryRoot, 'git add ' . escapeshellarg($signaturePath));
        $this->runCommand($repositoryRoot, 'git commit -m "Add detached label signature"');

        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $routeServices = new ReflectionMethod($application, 'routeServices');
        $routeServices->setAccessible(true);
        $commitSha = trim($this->runCommand($repositoryRoot, 'git rev-parse HEAD'));
        $manifest = $routeServices->invoke($application)->activityService()->activityCommitManifest($commitSha);
        $entry = array_values(array_filter(
            $manifest,
            static fn (array $entry): bool => $entry['path'] === $signaturePath
        ))[0];
        $fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
        $publicKeyPath = 'records/public-keys/openpgp-' . $fingerprint . '.asc';

        assertSame('openpgp:' . strtolower($fingerprint), $entry['signature_signer_identity']);
        assertSame($publicKeyPath, $entry['signature_public_key_path']);
        assertSame('/source/current/' . $publicKeyPath, $entry['signature_public_key_href']);
        assertSame('ok', $entry['signature_key_status']);
    }

    public function testClassicAndForteActivityRenderTheSameCommitManifest(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);

        $classic = $this->render($application, '/activity/?view=content');
        $pdo = new PDO('sqlite:' . $databasePath);
        $activityId = (int) $pdo->query("SELECT id FROM activity WHERE source_path = 'records/posts/root-001.txt'")->fetchColumn();
        $fortePayload = json_decode($this->render($application, '/api/forte_activity_detail?id=' . $activityId), true);
        $forte = (string) $fortePayload['html'];

        assertStringContains('Relevant files (', $classic);
        assertStringContains('Relevant files (', $forte);
        assertStringContains('records/posts/root-001.txt', $classic);
        assertStringContains('records/posts/root-001.txt', $forte);
        assertStringContains('post record', $classic);
        assertStringContains('post record', $forte);
        assertStringContains('class="activity-commit-manifest__path"', $classic);
        assertStringContains('class="activity-commit-manifest__path"', $forte);
        assertStringContains('Commit:', $classic);
        assertStringContains('Commit:', $forte);
        assertStringNotContains('<p class="meta">Source:', $classic);
        assertStringNotContains('<p class="meta">Source:', $forte);
        assertStringContains('by ', $forte);
        assertStringContains(' on <time', $forte);
    }

    public function testForteActivityOffersDefaultCategoriesAndEligibleRss(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $labels = ['all' => 'All Activity', 'content' => 'Visible Content', 'identity' => 'Identity', 'bootstrap' => 'Bootstraps', 'approval' => 'Approvals'];
        foreach ($labels as $view => $label) {
            $classic = $this->render($application, '/activity/?view=' . $view);
            $forte = $this->render($application, '/forte/activity/?view=' . $view);
            assertStringContains('>' . $label . '</a>', $classic);
            assertStringContains('<span>' . $label . '</span>', $forte);
            // The feed is announced in the head only; no visible link.
            assertStringContains('<link rel="alternate" type="application/atom+xml" href="/activity/?view=' . $view . '&amp;format=atom"', $forte);
            assertStringNotContains('>RSS</a>', $forte);
            assertStringNotContains('class="paned-activity-context"', $forte);
            assertStringContains('data-paned-activity-view="commits"', $forte);
            assertStringNotContains('Current cross-account policy:', $forte);
        }
        $commits = $this->render($application, '/forte/activity/?view=commits');
        assertStringNotContains('application/atom+xml', $commits);
    }

    public function testClassicAndForteActivityRenderSignatureKeyOutsideCommit(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $labelPath = 'records/thread-labels/thread-label-20260415153000-ab12cd34.txt';
        $signaturePath = $labelPath . '.asc';
        $fingerprint = '066236E516A3B74EC51B3B423A26034600DE67FD';
        $publicKeyPath = 'records/public-keys/openpgp-' . $fingerprint . '.asc';
        copy(__DIR__ . '/fixtures/openpgp_signature/reaction-public-key.asc', $repositoryRoot . '/' . $publicKeyPath);
        $this->runCommand($repositoryRoot, 'git add ' . escapeshellarg($publicKeyPath));
        $this->runCommand($repositoryRoot, 'git commit -m "Add reaction signer key before its signature"');
        copy(__DIR__ . '/fixtures/openpgp_signature/signed-label.txt', $repositoryRoot . '/' . $labelPath);
        copy(__DIR__ . '/fixtures/openpgp_signature/signed-label.txt.asc', $repositoryRoot . '/' . $signaturePath);
        $this->runCommand($repositoryRoot, 'git add ' . escapeshellarg($labelPath) . ' ' . escapeshellarg($signaturePath));
        $this->runCommand($repositoryRoot, 'git commit -m "Sign label record"');

        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $classic = $this->render($application, '/activity/?view=all');
        $pdo = new PDO('sqlite:' . $databasePath);
        $activityId = (int) $pdo->query('SELECT id FROM activity WHERE source_path = ' . $pdo->quote($labelPath))->fetchColumn();
        $fortePayload = json_decode($this->render($application, '/api/forte_activity_detail?id=' . $activityId), true);
        $forte = (string) $fortePayload['html'];

        assertTrue(preg_match('/Signer:\s+openpgp:066236e516a3b74ec51b3b423a26034600de67fd/', $classic) === 1);
        assertTrue(preg_match('/Signer:\s+openpgp:066236e516a3b74ec51b3b423a26034600de67fd/', $forte) === 1);
        assertStringContains('verified', $classic);
        assertStringContains('verified', $forte);
        assertStringContains('class="activity-commit-manifest__signature-divider"', $classic);
        assertStringContains('class="activity-commit-manifest__signature-divider"', $forte);
        assertTrue(preg_match('#Public key:\s+<a href="/source/current/' . preg_quote($publicKeyPath, '#') . '"#', $classic) === 1);
        assertTrue(preg_match('#Public key:\s+<a href="/source/current/' . preg_quote($publicKeyPath, '#') . '"#', $forte) === 1);
    }

    public function testEveryActivityItemWithSourceCommitCarriesManifestData(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $this->render($application, '/activity/?view=all');
        $method = new ReflectionMethod($application, 'fetchActivity');
        $items = $method->invoke($application, 'all')['items'];

        foreach ($items as $item) {
            assertTrue(array_key_exists('source_commit_files', $item));
            if (preg_match('/^[a-f0-9]{40}$/i', (string) $item['source_commit_sha']) === 1) {
                assertTrue($item['source_commit_files'] !== []);
            }
        }
    }

    public function testActivityRowsStayLightweightUntilDetailRequested(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $this->render($application, '/activity/?view=all');
        $service = new ActivityService(
            static fn (): PDO => new PDO('sqlite:' . $databasePath),
            $repositoryRoot,
            $databasePath,
        );

        $rows = $service->fetchActivityRows('all', 'date', 'desc')['items'];
        $items = $service->fetchActivity('all', 'date', 'desc')['items'];

        assertSame(
            array_column($items, 'id'),
            array_map(static fn (array $row): int => (int) $row['id'], $rows),
        );
        assertFalse(array_key_exists('source_commit_files', $rows[0]));

        $detail = $service->fetchActivityDetail((int) $rows[0]['id']);
        assertSame((int) $rows[0]['id'], $detail['id']);
        assertTrue(array_key_exists('source_commit_files', $detail));
    }

    public function testActivityFetchLimitsAfterApplyingViewFilter(): void
    {
        @unlink($this->databasePath);
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
        $this->render($application, '/api/read_model_status');

        $pdo = new PDO('sqlite:' . $this->databasePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $insert = $pdo->prepare(
            'INSERT INTO activity (
                created_at, kind, post_id, thread_id, label, board_tags_json,
                author_identity_id, author_profile_slug, author_username_token, author_label, author_is_approved,
                source_path, source_commit_sha
             ) VALUES (
                :created_at, :kind, NULL, NULL, :label, :board_tags_json,
                NULL, NULL, NULL, :author_label, 1,
                NULL, NULL
             )'
        );

        for ($i = 0; $i < 120; $i++) {
            $insert->execute([
                'created_at' => sprintf('2026-06-01T12:%02d:00Z', $i % 60),
                'kind' => 'identity_test',
                'label' => 'new identity row ' . $i,
                'board_tags_json' => '["identity","internal"]',
                'author_label' => 'identity test',
            ]);
        }

        for ($i = 0; $i < 3; $i++) {
            $insert->execute([
                'created_at' => sprintf('2026-05-01T12:%02d:00Z', $i),
                'kind' => 'content_test',
                'label' => 'older content row ' . $i,
                'board_tags_json' => '["general"]',
                'author_label' => 'content test',
            ]);
        }

        $method = new ReflectionMethod($application, 'fetchActivity');
        $method->setAccessible(true);
        $contentItems = $method->invoke($application, 'content')['items'];
        $identityItems = $method->invoke($application, 'identity')['items'];

        $contentLabels = array_map(static fn (array $item): string => (string) $item['label'], $contentItems);
        $identityLabels = array_map(static fn (array $item): string => (string) $item['label'], $identityItems);

        assertSame(true, count($identityItems) <= 100);
        assertStringContains('older content row 0', implode("\n", $contentLabels));
        assertStringContains('older content row 1', implode("\n", $contentLabels));
        assertStringContains('older content row 2', implode("\n", $contentLabels));
        assertStringNotContains('new identity row', implode("\n", $contentLabels));
        assertStringContains('new identity row', implode("\n", $identityLabels));
    }

    public function testCurrentSourceRouteServesOnlyCanonicalRecordFiles(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $postSource = $this->render($application, '/source/current/records/posts/root-001.txt');
        $labelSource = $this->render($application, '/source/current/records/thread-labels/thread-label-20260415153000-ab12cd34.txt');
        $traversal = $this->render($application, '/source/current/records/posts/..%2F..%2FREADME.md');
        $absolute = $this->render($application, '/source/current/%2Frecords%2Fposts%2Froot-001.txt');
        $missing = $this->render($application, '/source/current/records/posts/missing.txt');

        assertStringContains('Post-ID: root-001', $postSource);
        assertStringContains('Subject: Hello world', $postSource);
        assertStringContains('Record-ID: thread-label-20260415153000-ab12cd34', $labelSource);
        assertSame("Invalid source path\n", $traversal);
        assertSame("Invalid source path\n", $absolute);
        assertSame("Source not found\n", $missing);
    }

    public function testBlobSourceRouteServesCanonicalRecordAtCommit(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $commitSha = trim($this->runCommand($repositoryRoot, 'git log -1 --format=%H -- records/posts/root-001.txt'));

        $postSource = $this->render($application, '/source/blob/' . $commitSha . '/records/posts/root-001.txt');
        $invalidSha = $this->render($application, '/source/blob/not-a-sha/records/posts/root-001.txt');
        $missing = $this->render($application, '/source/blob/' . $commitSha . '/records/posts/missing.txt');
        $traversal = $this->render($application, '/source/blob/' . $commitSha . '/records/posts/..%2F..%2FREADME.md');

        assertStringContains('Post-ID: root-001', $postSource);
        assertStringContains('Subject: Hello world', $postSource);
        assertSame("Invalid source commit\n", $invalidSha);
        assertSame("Source not found\n", $missing);
        assertSame("Invalid source path\n", $traversal);
    }

    public function testSourceCommitRouteShowsCommitDetails(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $commitSha = trim($this->runCommand($repositoryRoot, 'git rev-parse HEAD'));

        $commitDetails = $this->render($application, '/source/commits/' . $commitSha);
        $invalidSha = $this->render($application, '/source/commits/not-a-sha');
        $missingCommit = $this->render($application, '/source/commits/0000000000000000000000000000000000000000');

        assertStringContains('Commit: ' . $commitSha, $commitDetails);
        assertStringContains('Author-Date:', $commitDetails);
        assertStringContains('Subject: Initialize local repository', $commitDetails);
        assertStringContains('records/posts/root-001.txt', $commitDetails);
        assertSame("Invalid source commit\n", $invalidSha);
        assertSame("Commit not found\n", $missingCommit);
    }

    public function testSourceCommitRouteListsChangedFileStatuses(): void
    {
        [, $repositoryRoot, $databasePath, $artifactRoot] = $this->createGitBackedEnvironmentWithArtifacts();
        mkdir($repositoryRoot . '/scratch');
        file_put_contents($repositoryRoot . '/scratch/modified.txt', "before\n");
        file_put_contents($repositoryRoot . '/scratch/renamed.txt', "rename me\n");
        file_put_contents($repositoryRoot . '/scratch/deleted.txt', "delete me\n");
        $this->runCommand($repositoryRoot, 'git add scratch');
        $this->runCommand($repositoryRoot, 'git commit -m "Add source manifest fixtures"');

        file_put_contents($repositoryRoot . '/scratch/modified.txt', "after\n");
        rename($repositoryRoot . '/scratch/renamed.txt', $repositoryRoot . '/scratch/renamed-next.txt');
        unlink($repositoryRoot . '/scratch/deleted.txt');
        file_put_contents($repositoryRoot . '/scratch/added.txt', "add me\n");
        $this->runCommand($repositoryRoot, 'git add -A scratch');
        $this->runCommand($repositoryRoot, 'git commit -m "Change source manifest fixtures"');

        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $commitSha = trim($this->runCommand($repositoryRoot, 'git rev-parse HEAD'));
        $details = $this->render($application, '/source/commits/' . $commitSha);

        assertStringContains('added scratch/added.txt', $details);
        assertStringContains('modified scratch/modified.txt', $details);
        assertStringContains('deleted scratch/deleted.txt', $details);
        assertStringContains('renamed scratch/renamed.txt -> scratch/renamed-next.txt', $details);
    }

    public function testToolsPageRendersBookmarkletsAndComposeThreadAcceptsPrefills(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $tools = $this->render($application, '/tools/');
        $prefilledCompose = $this->render(
            $application,
            '/compose/thread?board_tags=general&subject=Saved%20Title&body=Saved%20Body'
        );
        $punycodeCompose = $this->render(
            $application,
            '/compose/thread?board_tags=general&subject=Clip&body=' . rawurlencode("Цитатник Рунета\nhttps://xn--80abh7bk0c.xn--p1ai/")
        );
        assertStringContains('https://башорг.рф/', $punycodeCompose);
        assertStringNotContains('xn--80abh7bk0c', $punycodeCompose);

        $bookmarklets = $this->render($application, '/tools/bookmarklets/');
        $bookmarkletAsset = (string) file_get_contents(__DIR__ . '/../public/assets/tools_bookmarklets.js');

        assertStringContains('Tools', $tools);
        assertStringContains('class="nav-link is-active" href="/tools/"', $tools);
        assertStringContains('Activity', $tools);
        assertStringContains('Bookmarklets', $tools);
        assertStringContains('Backup', $tools);
        assertStringContains('/activity/', $tools);
        assertStringContains('/tools/bookmarklets/', $tools);
        assertStringContains('/tools/backup/', $tools);
        assertStringContains('/tools/feature-flags/', $tools);
        assertFingerprintedAsset($bookmarklets, 'tools_bookmarklets.js');
        assertStringContains('class="nav"', $bookmarklets);
        assertStringContains('class="nav-link is-active" href="/tools/bookmarklets/"', $bookmarklets);
        assertStringNotContains('class="nav-link" href="/tools/">Tools</a>', $bookmarklets);
        assertStringContains('data-bookmarklet-kind="clip"', $bookmarklets);
        assertStringContains('data-bookmarklet-kind="tweet"', $bookmarklets);
        // Each bookmarklet's script, packed from public/bookmarklets/, rides on its link; the asset swaps in the origin.
        assertStringContains('data-bookmarklet-script="(function () { var ORIGIN = &quot;https://zenmemes.com&quot;;', $bookmarklets);
        assertStringContains('window.getSelection().toString().trim()', $bookmarklets);
        assertStringContains('tweetComposeUrl', $bookmarklets);
        assertStringContains('withOrigin', $bookmarkletAsset);
        assertSame(7, substr_count($bookmarklets, 'data-bookmarklet-copy'));
        assertStringContains('aria-label="Copy Tweet bookmarklet (new-window)"', $bookmarklets);
        assertStringContains('title="Copy one-line bookmarklet"', $bookmarklets);
        assertStringContains('role="status"', $bookmarklets);
        $navIconsCss = (string) file_get_contents(__DIR__ . '/../public/assets/theme-nav-icons.css');
        foreach (['/tools/fastmod/', '/users/pending'] as $toolHref) {
            assertStringContains('.tool-launcher-button[href="' . $toolHref . '"]::before', $navIconsCss);
            assertStringContains('.tools-nav .nav-link[href="' . $toolHref . '"]::before', $navIconsCss);
        }
        assertStringContains(':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"]) .tool-launcher-button[data-bookmarklet-kind="tweet"]::before', $navIconsCss);
        assertStringContains(':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"]) .tool-launcher-button[href="/forte"]::before', $navIconsCss);
        assertStringContains(':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"]) .tool-launcher-button[href="/account/key/"]::before', $navIconsCss);
        assertStringContains(':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"]) .tool-launcher-button[href="/tools/sqlite/"]::before', $navIconsCss);
        assertStringContains(':root:is([data-theme="word97"], [data-theme="chicago"], [data-theme="midnight"]) .tool-launcher-button[href="/tools/llm-exchanges/"]::before', $navIconsCss);
        assertStringContains('value="Saved Title"', $prefilledCompose);
        assertStringContains('>Saved Body</textarea>', $prefilledCompose);
    }

    public function testComposePagesRenderNormalizationStatusAndRemoveAction(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $thread = $this->render($application, '/compose/thread');
        $reply = $this->render($application, '/compose/reply?thread_id=root-001&parent_id=root-001');

        assertStringContains('compose-normalization-inline', $thread);
        assertStringContains('data-unicode-authored-text="0"', $thread);
        assertStringContains('data-emoji-authored-text="0"', $thread);
        assertStringContains('data-role="compose-normalization-status"', $thread);
        assertStringContains('data-role="compose-normalization-message"', $thread);
        assertStringContains('data-role="compose-field-normalization-status"', $thread);
        assertStringContains('data-compose-field-status-for="board_tags"', $thread);
        assertStringContains('data-compose-field-status-for="subject"', $thread);
        assertStringContains('data-compose-field-status-for="body"', $thread);
        assertStringContains('data-compose-field-label="Subject"', $thread);
        assertStringContains('data-compose-field-label="Body"', $thread);
        assertStringContains('data-action="remove-unsupported-compose-characters"', $thread);
        assertStringContains('data-compose-field-remove-for="board_tags"', $thread);
        assertStringContains('data-compose-field-remove-for="subject"', $thread);
        assertStringContains('data-compose-field-remove-for="body"', $thread);
        assertStringContains('hidden', $thread);
        assertStringContains('data-unicode-authored-text="0"', $reply);
        assertStringContains('data-emoji-authored-text="0"', $reply);
        assertStringContains('compose-normalization-inline', $reply);
        assertStringContains('data-role="compose-normalization-status"', $reply);
        assertStringContains('data-role="compose-normalization-message"', $reply);
        assertStringContains('data-compose-field-status-for="body"', $reply);
        assertStringContains('data-compose-field-label="Body"', $reply);
        assertStringContains('data-action="remove-unsupported-compose-characters"', $reply);
        assertStringContains('data-compose-field-remove-for="body"', $reply);
        assertStringContains('type="hidden" name="board_tags" value="general"', $reply);
        assertStringNotContains('<label>Board tags', $reply);
        assertStringNotContains('data-compose-field-status-for="board_tags"', $reply);
        assertStringNotContains('data-compose-field-remove-for="board_tags"', $reply);
        assertStringContains('hidden', $reply);
    }

    public function testEventSupportUiIsHiddenByDefaultAndShownWhenEnabled(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-event-support-' . bin2hex(random_bytes(6));
        $disabledDatabasePath = sys_get_temp_dir() . '/forum-rewrite-event-support-disabled-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $enabledDatabasePath = sys_get_temp_dir() . '/forum-rewrite-event-support-enabled-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $previousFlag = getenv(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        file_put_contents($repositoryRoot . '/records/posts/event-001.txt', "Post-ID: event-001\nCreated-At: 2026-10-09T12:00:00Z\nBoard-Tags: general\nSubject: Event thread\nEvent-Date: 2026-11-01\nEvent-Location: Cambridge\nEvent-Link: https://example.test/rsvp\n\nEvent body.\n");

        try {
            putenv(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);
            $disabled = new Application(dirname(__DIR__), $repositoryRoot, $disabledDatabasePath);

            $disabledCompose = $this->render($disabled, '/compose/thread');
            $disabledBoard = $this->render($disabled, '/?view=all');
            $disabledThread = $this->render($disabled, '/threads/event-001');
            $disabledForte = $this->render($disabled, '/forte');

            assertStringNotContains('name="event_date"', $disabledCompose);
            assertStringNotContains('data-event-block', $disabledBoard);
            assertStringNotContains('data-event-block', $disabledThread);
            assertStringNotContains('name="event_date"', $disabledForte);

            putenv(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED . '=true');
            $enabled = new Application(dirname(__DIR__), $repositoryRoot, $enabledDatabasePath);

            $enabledCompose = $this->render($enabled, '/compose/thread');
            $enabledBoard = $this->render($enabled, '/?view=all');
            $enabledThread = $this->render($enabled, '/threads/event-001');
            $enabledForte = $this->render($enabled, '/forte');

            assertStringContains('name="event_date"', $enabledCompose);
            assertStringContains('data-compose-disclosure="event">', $enabledCompose);
            $enabledPrefilledCompose = $this->render($enabled, '/compose/thread?event_date=2026-11-01');
            assertStringContains('data-compose-disclosure="event" open>', $enabledPrefilledCompose);
            assertStringContains('data-event-block', $enabledBoard);
            assertStringContains('data-event-block', $enabledThread);
            assertStringContains('name="event_date"', $enabledForte);
        } finally {
            if ($previousFlag === false) {
                putenv(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);
            } else {
                putenv(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED . '=' . $previousFlag);
            }
            @unlink($disabledDatabasePath);
            @unlink($disabledDatabasePath . '-journal');
            @unlink($enabledDatabasePath);
            @unlink($enabledDatabasePath . '-journal');
            $this->deleteTree($repositoryRoot);
        }
    }

    public function testEventSupportTogglePreservesExistingEventData(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-event-toggle-' . bin2hex(random_bytes(6));
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-event-toggle-' . bin2hex(random_bytes(6)) . '.sqlite3';
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        $eventPath = $repositoryRoot . '/records/posts/event-001.txt';
        $eventContents = "Post-ID: event-001\nCreated-At: 2026-10-09T12:00:00Z\nBoard-Tags: general\nSubject: Event thread\nEvent-Date: 2026-11-01\nEvent-Location: Cambridge\nEvent-Link: https://example.test/rsvp\n\nEvent body.\n";
        file_put_contents($eventPath, $eventContents);

        try {
            $disabled = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            assertStringNotContains('data-event-block', $this->render($disabled, '/?view=all'));

            file_put_contents(
                $repositoryRoot . '/records/instance/feature-flags.txt',
                "Schema: site-feature-flags-v1\n\nFORUM_EVENT_SUPPORT_ENABLED: true\n"
            );
            $enabled = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            assertStringContains('data-event-block', $this->render($enabled, '/?view=all'));

            file_put_contents(
                $repositoryRoot . '/records/instance/feature-flags.txt',
                "Schema: site-feature-flags-v1\n\nFORUM_EVENT_SUPPORT_ENABLED: false\n"
            );
            $disabledAgain = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            assertStringNotContains('data-event-block', $this->render($disabledAgain, '/?view=all'));

            file_put_contents(
                $repositoryRoot . '/records/instance/feature-flags.txt',
                "Schema: site-feature-flags-v1\n\nFORUM_EVENT_SUPPORT_ENABLED: true\n"
            );
            $reenabled = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            assertStringContains('data-event-block', $this->render($reenabled, '/?view=all'));
            assertSame($eventContents, (string) file_get_contents($eventPath));

            $eventRow = (new PDO('sqlite:' . $databasePath))
                ->query("SELECT event_date, event_location, event_link FROM threads WHERE root_post_id = 'event-001'")
                ->fetch();
            assertSame('2026-11-01', $eventRow['event_date']);
            assertSame('Cambridge', $eventRow['event_location']);
            assertSame('https://example.test/rsvp', $eventRow['event_link']);
        } finally {
            @unlink($databasePath);
            @unlink($databasePath . '-journal');
            $this->deleteTree($repositoryRoot);
        }
    }

    public function testComposeThreadSubmitErrorPreservesEnteredValues(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $response = $this->renderMethod(
            $application,
            'POST',
            '/compose/thread?board_tags=ios&subject=Bad%E2%80%99Title&body=Saved%20Body'
        );
        $decoded = html_entity_decode($response, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        assertStringContains('value="ios"', $response);
        assertStringContains('value="Bad’Title"', $decoded);
        assertStringContains('>Saved Body</textarea>', $decoded);
    }

    public function testComposeReplySubmitErrorPreservesEnteredValues(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $response = $this->renderMethod(
            $application,
            'POST',
            '/compose/reply?thread_id=root-001&parent_id=root-001&board_tags=custom&body=Emoji%20%F0%9F%99%82'
        );
        $decoded = html_entity_decode($response, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        assertStringContains('value="custom"', $response);
        assertStringContains('>Emoji 🙂</textarea>', $decoded);
    }

    public function testInstanceDownloadRoutesReturnRepositoryArchivesAndSqliteDatabase(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $repoArchive = $this->renderMethod($application, 'GET', '/downloads/repository.tar.gz');
        $repoZipArchive = $this->renderMethod($application, 'GET', '/downloads/repository.zip');
        $sqliteDatabase = $this->renderMethod($application, 'GET', '/downloads/read_model.sqlite3');
        $queryPack = $this->renderMethod($application, 'GET', '/downloads/sqlite_query_catalog.sql');

        assertSame("\x1f\x8b", substr($repoArchive, 0, 2));
        assertSame("PK", substr($repoZipArchive, 0, 2));
        assertStringContains('SQLite format 3', substr($sqliteDatabase, 0, 32));
        assertStringContains('-- SQLite Viewer Query Catalog', $queryPack);
        assertStringContains('-- Board: Liked + Newest', $queryPack);
    }

    public function testSqliteViewerRouteUsesToolsShellAndPublishedSource(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $viewer = $this->render($application, '/tools/sqlite/');

        assertStringContains('<h1>SQLite Viewer</h1>', $viewer);
        assertStringMatches('#<section class="stack" data-sqlite-viewer\\b#', $viewer);
        assertStringContains('href="/downloads/read_model.sqlite3"', $viewer);
        assertStringContains('href="/downloads/sqlite_query_catalog.sql"', $viewer);
        assertStringContains('Queries run locally in your browser.', $viewer);
        assertStringContains('class="nav-link is-active" href="/tools/sqlite/"', $viewer);
        assertStringContains('href="/tools/sqlite/"', $this->render($application, '/tools/'));
    }

    public function testOfflineHealthRouteReportsDeviceReadiness(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $health = $this->render($application, '/offline/');
        $tools = $this->render($application, '/tools/');
        $healthScript = (string) file_get_contents(dirname(__DIR__) . '/public/assets/offline_health.js');

        assertStringContains('data-offline-health', $health);
        assertStringContains('data-reader-url="/offline/reader/"', $health);
        assertStringContains('data-snapshot-url="/offline/snapshot.sqlite3"', $health);
        assertStringContains('data-role="offline-health-summary"', $health);
        assertStringContains('data-role="offline-health-checks"', $health);
        assertStringContains('data-role="offline-worker-checks"', $health);
        assertStringContains('data-role="offline-archive-checks"', $health);
        assertStringContains('data-role="offline-publication-checks"', $health);
        assertStringContains('<h2>Device</h2>', $health);
        assertStringContains('<h2>Saved archive</h2>', $health);
        assertStringContains('<h2>Actions</h2>', $health);
        assertStringContains('class="codebase-facts"', $health);
        assertStringContains('data-role="offline-health-status"', $health);
        assertStringContains('data-role="open-saved-archive"', $health);
        assertStringContains('data-action="refresh-offline-reader"', $health);
        assertStringContains('<h2>Report</h2>', $health);
        assertStringContains('data-role="offline-health-report"', $health);
        assertStringContains('data-action="copy-offline-health-report"', $health);
        assertStringContains('/assets/tool-details.', $health);
        assertStringContains('/assets/offline_health.', $health);
        assertStringMatches('#data-runtime-url="/assets/sql-wasm\.[a-f0-9]{12}\.wasm"#', $health);
        assertStringNotContains('data-offline-reader', $health);
        assertStringContains('href="/offline/"', $tools);
        assertStringContains('Offline Reading', $tools);
        assertStringContains('href="/account/key/"', $tools);
        assertStringContains('method: "HEAD"', $healthScript);
        assertStringContains('Not checked while offline', $healthScript);
        assertStringContains('window.caches.keys()', $healthScript);
        assertStringContains('Secure context', $healthScript);
        assertStringContains('Worker registrations', $healthScript);
        assertStringContains('Last registration error', $healthScript);
        assertStringContains('navigator.serviceWorker.getRegistrations()', $healthScript);
        assertStringContains('Offline reading requires HTTPS.', $healthScript);
        assertStringContains('Open over HTTPS', $healthScript);
        assertStringContains('Offline reader cache', $healthScript);
        assertStringContains('window.caches.open(matching[0])', $healthScript);
        assertStringContains('new SQL.Database(bytes)', $healthScript);
        assertStringContains('Saved archive size', $healthScript);
        assertStringContains('Archive generated', $healthScript);
        assertStringContains('Archive contents', $healthScript);
        assertStringContains('Archive capacity', $healthScript);
        assertStringContains('Saved reader revision', $healthScript);
        assertStringContains('Current reader revision', $healthScript);
        assertStringContains('Saved reader freshness', $healthScript);
        assertStringContains('Not checked while offline', $healthScript);
        assertStringContains('Different from current reader — refresh and recheck', $healthScript);
        assertStringContains('offline-reader-refreshed', $healthScript);
        assertStringNotContains('Saved reader refreshed and rechecked.', $healthScript);
        assertStringContains('setHealthStatus("ready", "READY")', $healthScript);
        assertStringContains('navigator.serviceWorker.getRegistrations()', $healthScript);
        assertStringContains('cache.match(absoluteUrl(url), { ignoreVary: true })', $healthScript);
        // Same asset rule as the service worker, or PARTIAL never clears (/llms.txt, manifest?v=).
        assertStringContains('url.pathname.indexOf("/assets/") === 0', $healthScript);
        assertStringContains('Not ready because: ', $healthScript);
        assertStringContains('Offline reading check, ', $healthScript);
    }

    public function testOutboxRouteIsAvailableFromToolsWithLocalStorageAssets(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $outbox = $this->render($application, '/tools/outbox/');
        $tools = $this->render($application, '/tools/');

        assertStringContains('<h1>Outbox</h1>', $outbox);
        assertStringContains('data-outbox', $outbox);
        assertStringContains('data-role="outbox-status"', $outbox);
        assertStringContains('data-role="outbox-items"', $outbox);
        // Clear all is in the static HTML, hidden until outbox.js finds items it may discard.
        assertStringContains('<p data-role="outbox-clear-row" hidden><button type="button" data-role="outbox-clear">Clear all</button></p>', $outbox);
        assertStringContains('class="nav-link is-active" href="/tools/outbox/"', $outbox);
        assertFingerprintedAsset($outbox, 'outbox_store.js');
        assertFingerprintedAsset($outbox, 'outbox_storage.js');
        assertFingerprintedAsset($outbox, 'outbox_sender.js');
        assertFingerprintedAsset($outbox, 'failure_details.js');
        assertFingerprintedAsset($outbox, 'outbox.js');
        assertStringContains('href="/tools/outbox/"', $tools);
        assertStringContains('Outbox', $tools);
    }

    public function testOfflineReaderEmbedsManifestRevisionFromServedSnapshot(): void
    {
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-reader-revision-' . bin2hex(random_bytes(6));
        $sha256 = str_repeat('c', 64);
        mkdir($staticHtmlRoot . '/offline', 0777, true);
        file_put_contents($staticHtmlRoot . '/offline/snapshot.sqlite3', "SQLite format 3\000reader fixture");
        file_put_contents($staticHtmlRoot . '/offline/manifest.json', json_encode(['sha256' => $sha256], JSON_THROW_ON_ERROR));

        try {
            $application = new Application(
                dirname(__DIR__),
                $this->repositoryRoot,
                $this->databasePath,
                null,
                $staticHtmlRoot,
            );

            assertStringContains('data-snapshot-revision="' . $sha256 . '"', $this->render($application, '/offline/reader/'));
        } finally {
            $this->deleteTree($staticHtmlRoot);
        }
    }

    public function testOfflineReaderFallbackRouteUsesLocalSnapshotShell(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $reader = $this->render($application, '/offline/reader/');

        assertStringContains('data-offline-reader', $reader);
        assertStringContains('class="stack thread-list" data-offline-reader', $reader);
        assertStringContains('data-snapshot-url="/offline/snapshot.sqlite3"', $reader);
        assertStringContains('data-snapshot-revision=""', $reader);
        // Hashtag links follow the site's flag, which is on by default.
        assertStringContains('data-tag-links="1"', $reader);
        $previousTagLinks = getenv('FORUM_TAG_LINKS_ENABLED');
        putenv('FORUM_TAG_LINKS_ENABLED=false');
        try {
            $withoutTagLinks = $this->render(new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath), '/offline/reader/');
        } finally {
            putenv($previousTagLinks === false ? 'FORUM_TAG_LINKS_ENABLED' : 'FORUM_TAG_LINKS_ENABLED=' . $previousTagLinks);
        }
        assertStringContains('data-tag-links="0"', $withoutTagLinks);
        assertStringMatches('#data-reader-revision="/assets/offline_reader\.[a-f0-9]{12}\.js"#', $reader);
        assertStringContains('data-role="offline-reader-status"', $reader);
        assertStringContains('data-role="offline-mode-bar"', $reader);
        assertStringContains('data-role="offline-mode-indicators"', $reader);
        assertStringContains('data-role="offline-archive-indicator"', $reader);
        assertStringContains('data-role="offline-reader-indicator"', $reader);
        assertStringNotContains('data-role="offline-reader-details"', $reader);
        assertStringContains('offline mode', $reader);
        assertStringContains('class="offline-mode-bar__offline" href="/offline/">Offline</a>', $reader);
        assertStringContains('class="offline-mode-bar__outbox" href="/tools/outbox/">Outbox</a>', $reader);
        assertStringContains('/assets/sql-wasm.', $reader);
        assertStringMatches('#data-runtime-url="/assets/sql-wasm\.[a-f0-9]{12}\.wasm"#', $reader);
        assertFingerprintedAsset($reader, 'outbox_store.js');
        assertFingerprintedAsset($reader, 'outbox_storage.js');
        assertFingerprintedAsset($reader, 'outbox_intent.js');
        assertFingerprintedAsset($reader, 'outbox_sender.js');
        assertStringContains('/assets/offline_reader.', $reader);
        assertStringContains('/assets/thread-list.', $reader);
        assertStringContains('/assets/tags.', $reader);
        assertFingerprintedAsset($reader, 'content-interactions.css');
        assertStringContains('class="nav-link is-active" href="/threads/"', $reader);
        assertStringNotContains('class="nav-link is-active" href="/offline/"', $reader);
        assertStringContains('rel="manifest" href="/manifest.webmanifest?v=', $reader);
        assertStringContains('/assets/pwa_registration.', $reader);
    }

    public function testPublicLayoutRegistersTheNormalNavigationOfflineWorker(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $board = $this->render($application, '/');
        $serviceWorker = (string) file_get_contents(dirname(__DIR__) . '/public/service_worker.js');
        $registration = (string) file_get_contents(dirname(__DIR__) . '/public/assets/pwa_registration.js');

        assertStringContains('rel="manifest" href="/manifest.webmanifest?v=', $board);
        assertStringContains('/assets/pwa_registration.', $board);
        // A home-screen install gets a real icon on iPhone.
        assertStringContains('<link rel="apple-touch-icon" href="/assets/app-icon-180.png">', $board);
        // Named in the page for browsers that skip the manifest; the link carries the manifest's hash.
        assertStringContains('<meta name="apple-mobile-web-app-title" content="', $board);
        // Firefox on iPhone names a home-screen app from the title, so the board is titled with the app name.
        $appName = \ForumRewrite\BrowserRuntimeProfile::fromProfile(\ForumRewrite\SiteProfileRegistry::active())['manifestName'];
        assertStringContains('<title>' . htmlspecialchars($appName, ENT_QUOTES) . '</title>', $board);
        $manifest = \ForumRewrite\Host\BrowserRuntimeAssetRenderer::manifest(\ForumRewrite\SiteProfileRegistry::active());
        assertStringContains('<link rel="manifest" href="/manifest.webmanifest?v=' . substr(hash('sha256', $manifest), 0, 12) . '">', $board);
        assertStringNotContains('href="/offline/"', $board);
        assertStringContains('refresh-offline-reader', $serviceWorker);
        // A first visit's worker becomes active only after register() returns, so wait for it.
        assertStringContains('return navigator.serviceWorker.ready;', $registration);
        assertStringContains('status: "unchanged"', $serviceWorker);
        assertStringContains('event.data.force', $serviceWorker);
        assertStringContains('await refreshSnapshot();', $serviceWorker);
        assertStringContains('force: true', (string) file_get_contents(dirname(__DIR__) . '/public/assets/offline_health.js'));
        assertStringContains('networkFirstNavigation', $serviceWorker);
        assertStringContains('offlineCachePrefix', $serviceWorker);
        assertStringContains('zenmemes-offline-reader-v16', $serviceWorker);
        assertStringContains('[offline reading] fetch failed', $serviceWorker);
        assertStringContains('offline reader shell', $serviceWorker);
        assertStringContains('__offline_bootstrap', $serviceWorker);
        assertStringContains('cache.match(cacheKey(url), { ignoreVary: true })', $serviceWorker);
        assertStringContains('cache.put(cacheKey(url), response.clone())', $serviceWorker);
        assertStringNotContains('[offline reading] worker install started', $serviceWorker);
        assertStringNotContains('[offline reading] cache refresh stored', $serviceWorker);
        assertStringContains('const OFFLINE_HEALTH_URL = "/offline/"', $serviceWorker);
        assertStringContains('const OFFLINE_READER_URL = "/offline/reader/"', $serviceWorker);
        assertStringContains('data-runtime-url', $serviceWorker);
        assertStringNotContains('"/assets/sql-wasm.wasm"', $serviceWorker);
        assertStringContains('url.pathname.startsWith("/assets/")', $serviceWorker);
        assertStringNotContains('/api/', $serviceWorker);
        assertStringContains('navigator.serviceWorker.register("/service_worker.js", { scope: "/" })', $registration);
        assertStringContains('registration.update()', $registration);
        assertStringContains('!registration.installing && !registration.waiting', $registration);
        assertStringNotContains('logOfflineState', $registration);
        assertStringNotContains('offlineCaches', $registration);
        assertStringContains('registration.unregister()', $registration);
        assertStringNotContains('querySelectorAll(\'link[href], script[src]\')', $registration);
        assertStringNotContains('urls: cacheUrls()', $registration);
        assertStringNotContains('/offline/reader/', $registration);
        assertStringNotContains('/offline/snapshot.sqlite3', $registration);
        assertStringNotContains('/assets/sql-wasm.wasm', $registration);
    }

    public function testOfflineReaderUsesBoardControlsAndPinnedSnapshotPresentation(): void
    {
        $readerScript = (string) file_get_contents(dirname(__DIR__) . '/public/assets/offline_reader.js');

        assertStringContains('appendBoardControls', $readerScript);
        assertStringContains('thread_labels_json', $readerScript);
        assertStringContains('pinned-thread-marker', $readerScript);
        assertStringContains('group: "view"', $readerScript);
        assertStringContains('group: "sort"', $readerScript);
        assertStringContains('window.history.pushState', $readerScript);
        assertStringContains('card thread-card', $readerScript);
        assertStringContains('card post-card thread-root-card', $readerScript);
        assertStringContains('bodyExcerpt', $readerScript);
        assertStringContains('heatLevel', $readerScript);
        assertStringContains('dataset.heat', $readerScript);
        assertStringContains('fileName === "sql-wasm.wasm" ? runtimeUrl', $readerScript);
    }

    public function testPrivateLayoutIsAnInstallableAppWithoutOfflineLinks(): void
    {
        $names = ['FORUM_APPROVED_MEMBERS_ONLY', 'FORUM_OWA_RESUME_ENABLED', 'FORUM_OWA_INSTANT_LAUNCH_ENABLED'];
        $previous = array_combine($names, array_map('getenv', $names));
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        putenv('FORUM_OWA_RESUME_ENABLED=true');
        putenv('FORUM_OWA_INSTANT_LAUNCH_ENABLED=true');

        try {
            $application = new Application(
                dirname(__DIR__),
                $this->repositoryRoot,
                $this->databasePath,
            );

            $lobby = $this->render($application, '/lobby/');

            // The manifest makes the installed app cover the whole site; without it an iPhone
            // opens links outside the folder it was added from in an in-app browser.
            assertStringContains('rel="manifest"', $lobby);
            assertStringContains('rel="apple-touch-startup-image"', $lobby);
            // Notifications and members' offline reading need the worker on private sites too.
            assertStringContains('/assets/pwa_registration.', $lobby);
            assertStringContains('owa_resume', $lobby);
            assertStringContains('data-owa-instant-launch="1"', $lobby);
            assertStringNotContains('href="/offline/"', $lobby);

            // iPhone fetches the manifest while adding the app, before anyone signs in.
            ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
            try {
                $manifest = $this->renderFrontController($controller, 'GET', '/manifest.webmanifest', []);
                assertStringContains('"scope": "/"', $manifest);
            } finally {
                $this->deleteTree($staticHtmlRoot);
                $this->deleteTree($publicRoot);
            }
        } finally {
            foreach ($previous as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }

    public function testSqliteViewerLoadsLocalRuntimeAssets(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $viewer = $this->render($application, '/tools/sqlite/');
        $script = (string) file_get_contents(dirname(__DIR__) . '/public/assets/sqlite_viewer.js');

        assertStringMatches('#/assets/sql-wasm\.[a-f0-9]{12}\.js#', $viewer);
        assertStringMatches('#/assets/sqlite_viewer\.[a-f0-9]{12}\.js#', $viewer);
        assertTrue(is_file(dirname(__DIR__) . '/public/assets/sql-wasm.js'));
        assertTrue(is_file(dirname(__DIR__) . '/public/assets/sql-wasm.wasm'));
        assertStringMatches('#data-runtime-url="/assets/sql-wasm\.[a-f0-9]{12}\.wasm"#', $viewer);
        assertStringContains('/downloads/read_model.sqlite3', $script);
        assertStringContains('initSqlJs', $script);
        assertStringContains('locateFile', $script);
        assertStringContains('fileName === "sql-wasm.wasm" ? runtimeUrl', $script);
    }

    public function testSqliteViewerIncludesSchemaExplorerContract(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $viewer = $this->render($application, '/tools/sqlite/');
        $script = (string) file_get_contents(dirname(__DIR__) . '/public/assets/sqlite_viewer.js');
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/sqlite.css');

        assertStringMatches('#/assets/sqlite\\.[a-f0-9]{12}\\.css#', $viewer);
        assertStringContains('data-role="sqlite-explorer"', $viewer);
        assertStringContains('data-role="sqlite-table-select"', $viewer);
        assertStringContains('data-role="sqlite-table-details"', $viewer);
        assertStringContains('data-role="sqlite-table-preview"', $viewer);
        assertStringContains('role="tablist"', $viewer);
        assertStringContains('data-sqlite-tab="data"', $viewer);
        assertStringContains('data-sqlite-tab="columns"', $viewer);
        assertStringContains('id="sqlite-data-panel"', $viewer);
        assertStringContains('id="sqlite-columns-panel"', $viewer);
        assertStringContains('sqlite_master', $script);
        assertStringContains('LIMIT 20', $script);
        assertStringContains('PRAGMA table_info', $script);
        assertStringContains('explorer.removeAttribute("hidden")', $script);
        assertStringContains('activateTableTab("data")', $script);
        assertStringContains('tablePreview.hidden = tabName !== "data"', $script);
        assertStringContains('sqlite-sort-button', $script);
        assertStringContains('aria-sort', $script);
        assertStringContains('sortDirections', $script);
        assertStringContains('var tablePage = 0', $script);
        assertStringContains('var tableSortColumn = null', $script);
        assertStringContains('ORDER BY " + quoteIdentifier', $script);
        assertStringContains('onSort: function (columnIndex, direction)', $script);
        assertStringContains('renderTable(tableName, 0)', $script);
        assertStringContains('LIMIT " + (maxPreviewRows + 1) + " OFFSET " + (tablePage * maxPreviewRows)', $script);
        assertStringContains('renderTable(tableName, tablePage + 1)', $script);
        assertStringContains('renderTable(tableSelect.value, 0)', $script);
        assertStringContains('aria-sort="ascending"', $css);
        assertStringContains('aria-sort="descending"', $css);
        assertStringContains('content: " ▲"', $css);
        assertStringContains('content: " ▼"', $css);
    }

    public function testSqliteViewerIncludesPresetReadOnlyQueryContract(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $viewer = $this->render($application, '/tools/sqlite/');
        $script = (string) file_get_contents(dirname(__DIR__) . '/public/assets/sqlite_viewer.js');

        assertStringContains('data-role="sqlite-query-panel"', $viewer);
        assertStringContains('data-role="sqlite-query-select"', $viewer);
        assertStringContains('data-role="sqlite-query-input"', $viewer);
        assertStringContains('data-role="sqlite-query-input" cols="80" rows="24"', $viewer);
        assertStringContains('data-action="run-sqlite-query"', $viewer);
        assertStringContains('data-role="sqlite-effective-query" hidden', $viewer);
        assertStringContains('data-role="sqlite-effective-count"', $viewer);
        assertStringContains('data-role="sqlite-effective-data"', $viewer);
        assertStringContains('class="sqlite-query-bottom"', $viewer);
        assertStringContains('data-role="sqlite-query-pagination"', $viewer);
        assertStringNotContains('<h2>Run query</h2>', $viewer);
        assertStringContains('Recent posts', $script);
        assertStringContains('Board: Liked + Newest', $script);
        assertStringContains('json_each(threads.board_tags_json)', $script);
        assertStringContains('posts.post_score_total >= 0', $script);
        assertStringContains('author_username_token', $script);
        assertStringContains('isSingleSelectQuery', $script);
        assertStringContains('Only one read-only SELECT statement is allowed.', $script);
        assertStringContains('database.exec(dataSql)', $script);
        assertStringContains('queryPanel.removeAttribute("hidden")', $script);
        assertStringContains('querySelect.value = queryInput && queryInput.value ? "" : "0"', $script);
        assertStringContains('queryInput.value = presetQueries[0].sql', $script);
        assertStringContains('queryButton.addEventListener("click", function ()', $script);
        assertStringContains('queryPage = typeof page === "number"', $script);
        assertStringContains('var querySortColumn = null', $script);
        assertStringContains('var querySortDirection = null', $script);
        assertStringContains('function runQuery(page, sortColumn, sortDirection)', $script);
        assertStringContains('if (arguments.length < 2)', $script);
        assertStringContains('var resultSql = "SELECT * FROM (" + normalized + ")"', $script);
        assertStringContains('var resultShape = database.exec(resultSql + " LIMIT 1")[0]', $script);
        assertStringContains('var orderBy = hasSort ? " ORDER BY " + (querySortColumn + 1) + " " + querySortDirection : ""', $script);
        assertStringContains('renderRows(queryResults, result, "The query returned no rows.", maxQueryRows, true', $script);
        assertStringContains('sortColumn: querySortColumn', $script);
        assertStringContains('sortDirection: querySortDirection === "DESC" ? "descending" : "ascending"', $script);
        assertStringContains('runQuery(queryPage + 1, querySortColumn, querySortDirection)', $script);
        assertStringContains('onSort: function (columnIndex, direction)', $script);
        assertStringContains('runQuery(0, columnIndex, direction === "descending" ? "DESC" : "ASC")', $script);
        assertStringContains('Query failed: ', $script);
        assertStringContains('function renderEffectiveQuery(countSql, dataSql)', $script);
        assertStringContains('effectiveCount.textContent = countSql', $script);
        assertStringContains('effectiveData.textContent = dataSql', $script);
        assertStringContains('var queryPagination = root.querySelector', $script);
        assertStringContains('container: queryPagination', $script);
        assertStringContains('var target = pagination.container || node', $script);
        assertStringContains('function clearEffectiveQuery()', $script);
        assertStringContains('Only one read-only SELECT statement is allowed.', $script);
        assertStringContains('effectiveQuery.setAttribute("hidden", "hidden")', $script);
        assertStringContains('var countSql = "SELECT COUNT(*) AS total_rows FROM (" + normalized + ")"', $script);
        assertStringContains('var dataSql = resultSql + orderBy + " LIMIT " + (maxQueryRows + 1)', $script);
        assertStringContains('database.exec(countSql)', $script);
        assertStringContains('database.exec(dataSql)', $script);
        assertStringContains('var queryPage = 0', $script);
        assertStringContains('LIMIT " + (maxQueryRows + 1) + " OFFSET " + (queryPage * maxQueryRows)', $script);
        assertStringContains('runQuery(queryPage + 1, querySortColumn, querySortDirection)', $script);
        assertStringContains("queryInput.value = preset.sql;\n          runQuery();", $script);
        assertStringContains('function renderPagination(node, pagination)', $script);
        assertStringContains('className = "sqlite-pagination"', $script);
        assertStringContains('Page " + (pagination.page + 1)', $script);
        assertStringContains('pagination.pageSize', $script);
        assertStringContains('recordRange', $script);
        assertStringContains('"-" + Math.min', $script);
        assertStringContains('pagination.totalPages', $script);
        assertStringContains('pagination.totalRows', $script);
        assertStringContains('function preserveScroll(callback)', $script);
        assertStringContains('window.scrollTo(scrollX, scrollY)', $script);
        assertStringContains('SELECT COUNT(*) AS total_rows FROM (" + normalized + ")', $script);
        assertStringContains('previous.disabled = !pagination.hasPrevious', $script);
        assertStringContains('next.disabled = !pagination.hasNext', $script);
        assertStringContains('threads.root_post_id,\\n', $script);
        assertStringContains('\\n       threads.root_post_created_at,\\n', $script);
        assertStringContains('\\nFROM threads\\n', $script);
    }

    public function testSqliteViewerPlacesQueryRunnerBeforeTableExplorer(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $viewer = $this->render($application, '/tools/sqlite/');

        assertTrue(strpos($viewer, 'data-role="sqlite-query-panel"') < strpos($viewer, 'data-role="sqlite-explorer"'));
    }

    public function testSqliteViewerCapsAndScrollsResultSurfaces(): void
    {
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $viewer = $this->render($application, '/tools/sqlite/');
        $script = (string) file_get_contents(dirname(__DIR__) . '/public/assets/sqlite_viewer.js');
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/sqlite.css');

        assertStringContains('sqlite-result-scroll', $viewer);
        assertStringContains('maxPreviewRows = 25', $script);
        assertStringContains('maxQueryRows = 25', $script);
        assertStringContains('LIMIT " + (maxQueryRows + 1)', $script);
        assertStringContains('.sqlite-result-scroll', $css);
        assertStringContains('[data-role="sqlite-explorer"]', $css);
        assertStringContains('[data-role="sqlite-query-panel"]', $css);
        assertStringContains('width: calc(100vw - 2rem)', $css);
        assertStringContains('margin-left: calc(50% - 50vw + 1rem)', $css);
        assertStringContains('[data-role="sqlite-table-details"] table', $css);
        assertStringContains('min-width: 0', $css);
        assertStringContains('width: max-content', $css);
        assertStringContains('overflow-x: auto', $css);
        assertStringContains('.sqlite-pagination', $css);
        assertStringContains('flex: 0 0 100%', $css);
        assertStringContains('[data-role="sqlite-effective-query"] summary', $css);
        assertStringContains('text-align: right', $css);
        assertStringContains('.sqlite-pagination button', $css);
        assertStringContains('width: auto', $css);
        assertStringContains('.sqlite-cell-toggle', $css);
        assertStringContains('aria-expanded', $script);
        assertStringContains('Click to expand this value', $script);
        assertStringContains('aria-live', $script);
    }

    public function testUsernameApiCountsApprovedKeysForAName(): void
    {
        @unlink($this->databasePath);
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);

        $profile = $this->render($application, '/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
        preg_match('/^Username: (.+)$/m', $profile, $username);
        $approvedHere = str_contains($profile, "Approved: yes") ? 1 : 0;
        $known = $this->render($application, '/api/get_username?username=' . rawurlencode(strtoupper($username[1])));
        assertStringContains('Username-Token: ' . strtolower($username[1]) . "\n", $known);
        preg_match('/^Approved-Keys: (\d+)$/m', $known, $count);
        assertTrue((int) $count[1] >= $approvedHere);
        assertStringContains("Approved-Keys: 0\n", $this->render($application, '/api/get_username?username=nobody-uses-this-name'));
        assertStringContains('invalid username', $this->render($application, '/api/get_username?username=' . rawurlencode("bad\nname")));
    }

    public function testIdentityHintRouteSetsCookieValue(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $previousCookie = $_COOKIE;
        $_COOKIE = [];
        try {
            $response = $this->renderMethod($application, 'POST', '/api/set_identity_hint?identity_hint=OpenPGP-Example');
            $account = $this->render($application, '/account/key/');

            assertStringContains('identity_hint=openpgp-example', $response);
            assertSame('openpgp-example', $_COOKIE['identity_hint'] ?? null);
            assertStringContains('openpgp-example', $account);
        } finally {
            $_COOKIE = $previousCookie;
        }
    }

    public function testRequestDataParsesRawFormEncodedBodyWhenPostIsEmpty(): void
    {
        // mergeRequestBodyData() lives on RouteServices now (Phase 2 write-flow
        // slice) - see docs/plans/codebase_cleanup_audit_findings_v1.md.
        $routeServices = new RouteServices(
            $this->databasePath,
            new TemplateRenderer(dirname(__DIR__) . '/templates'),
            'php-fallback',
            false,
            static fn (): ?array => null,
            $this->repositoryRoot,
            dirname(__DIR__),
            null,
            null,
            FeatureFlagEvaluator::forApplication($this->repositoryRoot, dirname(__DIR__)),
            static fn (): ?array => null,
        );
        $method = new ReflectionMethod(RouteServices::class, 'mergeRequestBodyData');
        $method->setAccessible(true);

        $result = $method->invoke(
            $routeServices,
            ['thread_id' => 'query-thread'],
            'application/x-www-form-urlencoded; charset=UTF-8',
            'thread_id=body-thread&public_key=' . rawurlencode("-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----")
        );

        assertSame('body-thread', $result['thread_id']);
        assertSame(
            "-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----",
            $result['public_key']
        );
    }

    public function testWriteApisAreDisabledAgainstCommittedFixtures(): void
    {
        @unlink($this->databasePath);
        $application = new Application(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
        );

        $response = $this->renderMethod(
            $application,
            'POST',
            '/api/create_thread?subject=Blocked&body=Blocked'
        );

        assertStringContains('Write APIs are disabled against the committed fixture repository', $response);
    }

    public function testImageFlagMismatchBypassesStaleStaticArtifact(): void
    {
        $previous = getenv('FORUM_IMAGE_CONTENT_ENABLED');
        ['controller' => $controller, 'staticHtmlRoot' => $static, 'publicRoot' => $public] = $this->buildFrontController();
        mkdir($static . '/current', 0777, true);
        file_put_contents($static . '/current/index.html', '<body data-image-content-state="1">STALE IMAGE PAGE</body>');
        try {
            putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
            assertStringContains('STALE IMAGE PAGE', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_IMAGE_CONTENT_ENABLED=false');
            assertStringNotContains('STALE IMAGE PAGE', $this->renderFrontController($controller, 'GET', '/', []));
        } finally {
            putenv($previous === false ? 'FORUM_IMAGE_CONTENT_ENABLED' : 'FORUM_IMAGE_CONTENT_ENABLED=' . $previous);
            $this->deleteTree($static); $this->deleteTree($public);
        }
    }

    public function testComposeChooseNameFlagMismatchBypassesStaleStaticArtifact(): void
    {
        $previous = getenv('FORUM_COMPOSE_CHOOSE_NAME_ENABLED');
        ['controller' => $controller, 'staticHtmlRoot' => $static, 'publicRoot' => $public] = $this->buildFrontController();
        mkdir($static . '/current', 0777, true);
        try {
            // A page from before the flag has no state and shows the link: fine while on, stale once off.
            file_put_contents($static . '/current/index.html', '<body>PAGE BEFORE THE FLAG</body>');
            putenv('FORUM_COMPOSE_CHOOSE_NAME_ENABLED=true');
            assertStringContains('PAGE BEFORE THE FLAG', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_COMPOSE_CHOOSE_NAME_ENABLED=false');
            assertStringNotContains('PAGE BEFORE THE FLAG', $this->renderFrontController($controller, 'GET', '/', []));
            file_put_contents($static . '/current/index.html', '<body data-compose-choose-name-state="0">PAGE WITH FLAG OFF</body>');
            assertStringContains('PAGE WITH FLAG OFF', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_COMPOSE_CHOOSE_NAME_ENABLED=true');
            assertStringNotContains('PAGE WITH FLAG OFF', $this->renderFrontController($controller, 'GET', '/', []));
        } finally {
            putenv($previous === false ? 'FORUM_COMPOSE_CHOOSE_NAME_ENABLED' : 'FORUM_COMPOSE_CHOOSE_NAME_ENABLED=' . $previous);
            $this->deleteTree($static); $this->deleteTree($public);
        }
    }

    public function testLoadingIndicatorFlagMismatchBypassesStaleStaticArtifact(): void
    {
        $previous = getenv('FORUM_LOADING_INDICATOR_ENABLED');
        ['controller' => $controller, 'staticHtmlRoot' => $static, 'publicRoot' => $public] = $this->buildFrontController();
        mkdir($static . '/current', 0777, true);
        try {
            // A page from before the flag has no state and no label: fine while off, stale once on.
            file_put_contents($static . '/current/index.html', '<body>PAGE WITHOUT LABEL</body>');
            putenv('FORUM_LOADING_INDICATOR_ENABLED=false');
            assertStringContains('PAGE WITHOUT LABEL', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_LOADING_INDICATOR_ENABLED=true');
            assertStringNotContains('PAGE WITHOUT LABEL', $this->renderFrontController($controller, 'GET', '/', []));
            file_put_contents($static . '/current/index.html', '<body data-loading-indicator-state="1">PAGE WITH LABEL</body>');
            assertStringContains('PAGE WITH LABEL', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_LOADING_INDICATOR_ENABLED=false');
            assertStringNotContains('PAGE WITH LABEL', $this->renderFrontController($controller, 'GET', '/', []));
        } finally {
            putenv($previous === false ? 'FORUM_LOADING_INDICATOR_ENABLED' : 'FORUM_LOADING_INDICATOR_ENABLED=' . $previous);
            $this->deleteTree($static); $this->deleteTree($public);
        }
    }

    public function testThemeMenuFlagMismatchBypassesStaleStaticArtifact(): void
    {
        $previous = getenv('FORUM_THEME_MENU_ENABLED');
        ['controller' => $controller, 'staticHtmlRoot' => $static, 'publicRoot' => $public] = $this->buildFrontController();
        mkdir($static . '/current', 0777, true);
        try {
            file_put_contents($static . '/current/index.html', '<body>PAGE WITH MENU<div data-role="theme-menu"></div></body>');
            putenv('FORUM_THEME_MENU_ENABLED=true');
            assertStringContains('PAGE WITH MENU', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_THEME_MENU_ENABLED=false');
            assertStringNotContains('PAGE WITH MENU', $this->renderFrontController($controller, 'GET', '/', []));
            file_put_contents($static . '/current/index.html', '<html data-theme-menu-state="0"><body>PAGE WITHOUT MENU</body></html>');
            assertStringContains('PAGE WITHOUT MENU', $this->renderFrontController($controller, 'GET', '/', []));
            putenv('FORUM_THEME_MENU_ENABLED=true');
            assertStringNotContains('PAGE WITHOUT MENU', $this->renderFrontController($controller, 'GET', '/', []));
        } finally {
            putenv($previous === false ? 'FORUM_THEME_MENU_ENABLED' : 'FORUM_THEME_MENU_ENABLED=' . $previous);
            $this->deleteTree($static); $this->deleteTree($public);
        }
    }

    public function testComposerGuestLineDropsTheLinkWhenTheFlagIsOff(): void
    {
        $previous = getenv('FORUM_COMPOSE_CHOOSE_NAME_ENABLED');
        putenv('FORUM_COMPOSE_CHOOSE_NAME_ENABLED=false');
        try {
            @unlink($this->databasePath);
            $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
            $compose = $this->render($application, '/compose/thread');
            assertStringContains('<p class="meta compose-guest-note">Posting as guest</p>', $compose);
            assertStringNotContains('data-action="compose-choose-name"', $compose);
            assertStringContains('data-compose-choose-name-state="0"', $compose);
        } finally {
            putenv($previous === false ? 'FORUM_COMPOSE_CHOOSE_NAME_ENABLED' : 'FORUM_COMPOSE_CHOOSE_NAME_ENABLED=' . $previous);
        }
    }

    public function testFrontControllerServesStaticArtifactForAnonymousEligibleRoute(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/index.html', '<!doctype html><html><body><!-- route-source: static-html --><h1>Static Board</h1></body></html>');

        try {
            $response = $this->renderFrontController($controller, 'GET', '/', []);

            assertStringContains('Static Board', $response);
            assertStringContains('route-source: static-html', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testRecentStaticArtifactBypassesPageRequests(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/recent.html', '<!doctype html><html><body><!-- route-source: static-html --><h1>Static Recent</h1></body></html>');

        try {
            $response = $this->renderFrontController($controller, 'GET', '/recent/', []);

            assertStringContains('Static Recent', $response);
            assertStringContains('route-source: static-html', $response);
            $later = $this->renderFrontController($controller, 'GET', '/recent/?page=9', []);
            assertFalse(str_contains($later, 'Static Recent'));
            assertStringContains('First page', $later);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerServesPublicOfflineSnapshotFromActiveRelease(): void
    {
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current/offline', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/offline/snapshot.sqlite3', "SQLite format 3\000offline fixture");

        try {
            $response = $this->renderFrontController($controller, 'GET', '/offline/snapshot.sqlite3', []);
            $bootstrapResponse = $this->renderFrontController($controller, 'GET', '/offline/snapshot.sqlite3?__offline_bootstrap=zenmemes-offline-reader-v10', []);

            assertStringContains('SQLite format 3', $response);
            assertStringContains('offline fixture', $response);
            assertSame($response, $bootstrapResponse);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerBootstrapsMissingPublicOfflineSnapshotForHeadAndGet(): void
    {
        @unlink($this->databasePath);
        (new ReadModelBuilder($this->repositoryRoot, $this->databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            http_response_code(200);
            $headResponse = $this->renderFrontController($controller, 'HEAD', '/offline/snapshot.sqlite3', []);

            assertSame('', $headResponse);
            assertSame(200, http_response_code());
            assertSame("SQLite format 3\000", file_get_contents($staticHtmlRoot . '/offline/snapshot.sqlite3', false, null, 0, 16));

            @unlink($staticHtmlRoot . '/offline/snapshot.sqlite3');
            $getResponse = $this->renderFrontController($controller, 'GET', '/offline/snapshot.sqlite3', []);

            assertStringContains('SQLite format 3', $getResponse);
            assertSame("SQLite format 3\000", file_get_contents($staticHtmlRoot . '/offline/snapshot.sqlite3', false, null, 0, 16));
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerDerivesManifestAndWorkerFromTheActiveProfile(): void
    {
        $previousProfile = getenv('FORUM_SITE_ID');
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            foreach (ProfileRegressionContract::all() as $profileId => $contract) {
                $runtime = $contract['runtime'];
                putenv('FORUM_SITE_ID=' . $profileId);
                $manifest = $this->renderFrontController($controller, 'GET', '/manifest.webmanifest', []);
                $worker = $this->renderFrontController($controller, 'GET', '/service_worker.js', []);

                assertStringContains('"id": "/offline/?site=' . $runtime['namespace'] . '"', $manifest);
                assertStringContains('"name": "' . $runtime['manifestName'] . '"', $manifest);
                // Home-screen icons follow the favicon slot: ZenMemes', JetLAG's and MIT Rap Club's art have their own PNGs;
                // slots without art, the plain default included, keep the favicon only.
                $icons = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR)['icons'];
                $sizes = array_column($icons, 'sizes');
                $hasAppIcons = in_array(\ForumRewrite\PresentationSlotRegistry::resolve($contract['profile'], 'favicon'), ['zenmemes', 'jetlag', 'mitrapclub'], true);
                assertTrue($profileId !== 'zenmemes' || $hasAppIcons, 'ZenMemes uses the zenmemes favicon slot');
                assertTrue($profileId !== 'jetlag' || $hasAppIcons, 'JetLAG HQ uses the jetlag favicon slot');
                assertTrue($profileId !== 'mitrapclub' || $hasAppIcons, 'MIT Rap Club uses the mitrapclub favicon slot');
                if ($hasAppIcons) {
                    assertTrue($sizes === ['32x32', '192x192', '512x512', '512x512'], $profileId . ' manifest icon sizes: ' . implode(' ', $sizes));
                    assertTrue(($icons[3]['purpose'] ?? '') === 'maskable', 'largest icon also maskable');
                    foreach (array_slice($icons, 1) as $icon) {
                        $size = getimagesize(dirname(__DIR__) . '/public' . $icon['src']);
                        assertTrue($icon['sizes'] === $size[0] . 'x' . $size[1], $icon['src'] . ' is ' . $size[0] . 'x' . $size[1]);
                    }
                    // The touch icon and the launch images are this slot's own art, and every file exists at its size.
                    $touch = \ForumRewrite\View\FaviconRegistry::touchIcon($contract['profile']);
                    assertTrue($touch !== null && getimagesize(dirname(__DIR__) . '/public' . $touch)[0] === 180, $profileId . ' touch icon is 180 px');
                    $launchImages = \ForumRewrite\View\FaviconRegistry::launchImages($contract['profile']);
                    assertTrue(count($launchImages) === 11, $profileId . ' launch images');
                    foreach ($launchImages as $launchImage) {
                        preg_match('/-(\d+)x(\d+)\.png$/', $launchImage['href'], $match);
                        $size = getimagesize(dirname(__DIR__) . '/public' . $launchImage['href']);
                        assertTrue($size[0] === (int) $match[1] && $size[1] === (int) $match[2], $launchImage['href'] . ' size');
                    }
                    assertTrue($profileId !== 'jetlag' || str_contains($touch . $launchImages[0]['href'], 'jetlag'), 'JetLAG HQ does not borrow ZenMemes art');
                    assertTrue($profileId !== 'mitrapclub' || str_contains($touch . $launchImages[0]['href'], 'mitrapclub'), 'MIT Rap Club does not borrow ZenMemes art');
                } else {
                    assertTrue($sizes === ['32x32'], $profileId . ' manifest keeps the favicon only');
                }
                assertStringContains('self.__forumBrowserRuntime = {"namespace":"' . $runtime['namespace'] . '"', $worker);
                assertStringContains('"offlineCacheName":"' . $runtime['offlineCacheName'] . '"', $worker);
            }
        } finally {
            if ($previousProfile === false) {
                putenv('FORUM_SITE_ID');
            } else {
                putenv('FORUM_SITE_ID=' . $previousProfile);
            }
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerPrefersIndependentlyPublishedOfflineSnapshot(): void
    {
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current/offline', 0777, true);
        mkdir($staticHtmlRoot . '/offline', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/offline/snapshot.sqlite3', "SQLite format 3\000release fixture");
        file_put_contents($staticHtmlRoot . '/offline/snapshot.sqlite3', "SQLite format 3\000fast fixture");

        try {
            $response = $this->renderFrontController($controller, 'GET', '/offline/snapshot.sqlite3', []);

            assertStringContains('fast fixture', $response);
            assertStringNotContains('release fixture', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerFallsBackWhenIndependentOfflineSnapshotIsInvalid(): void
    {
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current/offline', 0777, true);
        mkdir($staticHtmlRoot . '/offline', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/offline/snapshot.sqlite3', "SQLite format 3\000release fixture");
        file_put_contents($staticHtmlRoot . '/offline/snapshot.sqlite3', 'invalid snapshot');

        try {
            $response = $this->renderFrontController($controller, 'GET', '/offline/snapshot.sqlite3', []);

            assertStringContains('release fixture', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerDoesNotServeOfflineSnapshotWhenMembersOnlyIsEnabled(): void
    {
        $previousFlag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current/offline', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/offline/snapshot.sqlite3', "SQLite format 3\000offline fixture");

        try {
            $response = $this->renderFrontController($controller, 'GET', '/offline/snapshot.sqlite3', []);

            assertStringNotContains('SQLite format 3', $response);
            assertStringContains('Reconnecting', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
            if ($previousFlag === false) {
                putenv('FORUM_APPROVED_MEMBERS_ONLY');
            } else {
                putenv('FORUM_APPROVED_MEMBERS_ONLY=' . $previousFlag);
            }
        }
    }

    public function testFrontControllerRevalidatesStaticArtifactByEtag(): void
    {
        $html = '<!doctype html><html><body><h1>Static Board</h1></body></html>';
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/index.html', $html);

        $previousEtag = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;

        try {
            $_SERVER['HTTP_IF_NONE_MATCH'] = '"' . hash('sha256', $html) . '"';
            http_response_code(200);
            $response = $this->renderFrontController($controller, 'GET', '/', []);

            assertSame('', $response);
            assertSame(304, http_response_code());
        } finally {
            if ($previousEtag === null) {
                unset($_SERVER['HTTP_IF_NONE_MATCH']);
            } else {
                $_SERVER['HTTP_IF_NONE_MATCH'] = $previousEtag;
            }
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerRecoversStaleFingerprintedAssetRequests(): void
    {
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($publicRoot . '/assets', 0777, true);
        file_put_contents($publicRoot . '/assets/example.css', 'body { color: red; }');

        try {
            http_response_code(200);
            $response = $this->renderFrontController($controller, 'GET', '/assets/example.000000000000.css', []);

            assertSame('', $response);
            assertSame(302, http_response_code());
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerServesRawPublicAssetFallback(): void
    {
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($publicRoot . '/assets', 0777, true);
        file_put_contents($publicRoot . '/assets/openpgp.v5.11.3.min.js', 'window.openpgp = {};');
        file_put_contents($publicRoot . '/assets/openpgp.min.js', 'window.openpgpV6 = {};');
        file_put_contents($publicRoot . '/private.txt', 'must not be served');

        try {
            foreach ([
                '/assets/openpgp.v5.11.3.min.js' => 'window.openpgp = {};',
                '/assets/openpgp.min.js' => 'window.openpgpV6 = {};',
            ] as $requestUri => $expectedBody) {
                http_response_code(200);
                $response = $this->renderFrontController($controller, 'GET', $requestUri, []);

                assertSame($expectedBody, $response);
                assertSame(200, http_response_code());
            }

            $traversalResponse = $this->renderFrontController($controller, 'GET', '/assets/../private.txt', []);
            assertStringNotContains('must not be served', $traversalResponse);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerServesTourSnapshotsFromTheirFolder(): void
    {
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($publicRoot . '/assets/tour', 0777, true);
        file_put_contents($publicRoot . '/assets/tour/index.html', '<!doctype html><title>Tour page</title>');
        file_put_contents($publicRoot . '/assets/tour/board.html', '<!doctype html><title>Board snapshot</title>');
        file_put_contents($publicRoot . '/assets/secret.html', 'must not be served as a snapshot');

        try {
            foreach (['/assets/tour/' => 'Tour page', '/assets/tour/board.html' => 'Board snapshot'] as $requestUri => $expected) {
                http_response_code(200);
                $response = $this->renderFrontController($controller, 'GET', $requestUri, []);
                assertStringContains($expected, $response);
                assertSame(200, http_response_code());
            }
            foreach (['/assets/tour/missing.html', '/assets/tour/../secret.html', '/assets/tour/Board.html'] as $requestUri) {
                $response = $this->renderFrontController($controller, 'GET', $requestUri, []);
                assertStringNotContains('snapshot', $response);
            }
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerServesStaticArtifactForBackupAlias(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($staticHtmlRoot . '/current/instance', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/instance/index.html', '<!doctype html><html><body><!-- route-source: static-html --><h1>Static Backup</h1></body></html>');

        try {
            $response = $this->renderFrontController($controller, 'GET', '/backup/', []);

            assertStringContains('Static Backup', $response);
            assertStringContains('route-source: static-html', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerBypassesStaticArtifactWhenCookieIsPresent(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController(withPublicRoot: false);
        mkdir($staticHtmlRoot . '/current', 0777, true);
        file_put_contents($staticHtmlRoot . '/current/index.html', '<!doctype html><html><body><!-- route-source: static-html --><h1>Static Board</h1></body></html>');

        try {
            $response = $this->renderFrontController($controller, 'GET', '/', ['identity_hint' => 'guest']);

            assertStringContains('Board', $response);
            assertStringContains('route-source: php-fallback', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerShowsConfigurationErrorForMissingRepository(): void
    {
        @unlink($this->databasePath);
        $controller = new FrontController(
            dirname(__DIR__),
            sys_get_temp_dir() . '/forum-rewrite-missing-' . bin2hex(random_bytes(6)),
            $this->databasePath,
            sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6)),
        );

        $response = $this->renderFrontController($controller, 'GET', '/', []);

        assertStringContains('Configuration Error', $response);
        assertStringContains('Repository root does not exist', $response);
    }

    public function testFrontControllerQueuesMissingVoteCountRecoveryWithoutLeakingSql(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-rewrite-recovery-queue-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $previousQueuePath = getenv('FORUM_TASK_QUEUE_DATABASE_PATH');
        putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $queuePath);
        @unlink($this->databasePath);
        (new ReadModelBuilder($this->repositoryRoot, $this->databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
        (new PDO('sqlite:' . $this->databasePath))->exec('ALTER TABLE threads DROP COLUMN vote_count');
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
            $run = $store->startExecutorRun();
            $store->completeExecutorRun($run['id'], [
                'recovered' => 0,
                'claimed' => 0,
                'completed' => 0,
                'continued' => 0,
                'retried' => 0,
                'failed' => 0,
            ], []);

            http_response_code(200);
            $first = $this->renderFrontController($controller, 'GET', '/', []);
            $second = $this->renderFrontController($controller, 'GET', '/', []);

            assertSame(503, http_response_code());
            assertStringContains('Updating the site', $first);
            assertStringContains('The site got an update and is re-reading its history. This page reloads on its own when it’s done.', $first);
            assertStringNotContains('SQLSTATE', $first);
            assertStringNotContains('threads.vote_count', $first);
            assertStringNotContains('Configuration Error', $first);
            assertSame($first, $second);
            assertSame(1, $store->counts()['queued']);
        } finally {
            $previousQueuePath === false ? putenv('FORUM_TASK_QUEUE_DATABASE_PATH') : putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $previousQueuePath);
            @unlink($queuePath);
            @unlink($this->databasePath);
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerMakesOnlyOneDisabledFallbackLaunchAttempt(): void
    {
        $queuePath = sys_get_temp_dir() . '/forum-rewrite-recovery-queue-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $previousQueuePath = getenv('FORUM_TASK_QUEUE_DATABASE_PATH');
        $previousEmergencyLaunch = getenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $queuePath);
        putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED');
        // A schema rebuild starts a worker without the emergency flag; this host has them off.
        putenv('FORUM_TASK_QUEUE_AUTO_START=false');
        @unlink($this->databasePath);
        (new ReadModelBuilder($this->repositoryRoot, $this->databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
        (new PDO('sqlite:' . $this->databasePath))->exec('ALTER TABLE threads DROP COLUMN vote_count');
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
            $first = $this->renderFrontController($controller, 'GET', '/', []);
            $second = $this->renderFrontController($controller, 'GET', '/', []);

            // No worker may start, so the first request rebuilt a slice itself; this small
            // repository fits in one, and the second request gets the site.
            assertStringContains('Updating the site', $first);
            assertStringNotContains('Updating the site', $second);
            assertStringNotContains('This update didn’t finish', $second);
            $task = $store->latestByType(SqliteTaskQueueStore::REBUILD_READ_MODEL);
            assertSame('completed', $task['status']);
            assertSame('disabled', $store->automaticRecoveryLaunchStatus(
                SqliteTaskQueueStore::READ_MODEL_SCHEMA_RECOVERY_REASON,
                (int) $task['id'],
            ));
        } finally {
            $previousQueuePath === false ? putenv('FORUM_TASK_QUEUE_DATABASE_PATH') : putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $previousQueuePath);
            $previousEmergencyLaunch === false ? putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED') : putenv('FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED=' . $previousEmergencyLaunch);
            putenv('FORUM_TASK_QUEUE_AUTO_START');
            @unlink($queuePath);
            @unlink($this->databasePath);
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerSanitizesUnexpectedApplicationFailure(): void
    {
        @unlink($this->databasePath);
        (new ReadModelBuilder($this->repositoryRoot, $this->databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
        (new PDO('sqlite:' . $this->databasePath))->exec('DROP TABLE threads');
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            $response = $this->renderFrontController($controller, 'GET', '/', []);

            assertStringContains('Temporarily Unavailable', $response);
            assertStringNotContains('SQLSTATE', $response);
            assertStringContains('meta name="format-detection" content="telephone=no, date=no, address=no, email=no"', $response);
            assertStringNotContains('no such table', $response);
            assertStringNotContains('Configuration Error', $response);
        } finally {
            @unlink($this->databasePath);
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerPreviewsWaitPagesWithoutTouchingTheReadModel(): void
    {
        [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
        @unlink($databasePath);
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        mkdir($staticHtmlRoot, 0777, true);
        mkdir($publicRoot, 0777, true);
        $controller = new FrontController(dirname(__DIR__), $repositoryRoot, $databasePath, $staticHtmlRoot, $publicRoot);

        try {
            http_response_code(200);
            $update = $this->renderFrontController($controller, 'GET', '/preview/site-update', []);
            $maintenance = $this->renderFrontController($controller, 'GET', '/preview/maintenance', []);
            $busy = $this->renderFrontController($controller, 'GET', '/preview/busy', []);
            $failed = $this->renderFrontController($controller, 'GET', '/preview/rebuild-failed', []);

            assertSame(200, http_response_code());
            assertStringContains('This update didn’t finish', $failed);
            assertStringContains('<details class="wait-page__details"><summary>Details</summary>', $failed);
            assertStringContains('step: read-model rebuild', $failed);
            assertStringContains('>Copy</button>', $failed);
            assertStringContains('Math.min(10*Math.pow(2,n),120)', $failed);
            assertStringContains('Updating the site', $update);
            assertStringContains('Down for maintenance', $maintenance);
            assertStringContains('wait-page__progress', $busy);
            assertStringContains('Math.min(10*Math.pow(2,n),120)', $update);
            assertTrue(!is_file($databasePath), 'Previews must not create or open the read model.');
        } finally {
            @rmdir($publicRoot);
            $this->deleteTree($staticHtmlRoot);
        }
    }

    public function testFrontControllerShowsBusyErrorForExecutionLockContention(): void
    {
        [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
        @unlink($databasePath);
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        mkdir($staticHtmlRoot, 0777, true);
        mkdir($publicRoot, 0777, true);
        $controller = new FrontController(
            dirname(__DIR__),
            $repositoryRoot,
            $databasePath,
            $staticHtmlRoot,
            $publicRoot,
        );

        putenv('FORUM_EXECUTION_LOCK_TIMEOUT_SECONDS=0');
        try {
            $lock = new ExecutionLock(dirname($databasePath) . '/forum-rewrite.lock', 0);
            $response = $lock->withExclusiveLock(fn () => $this->renderFrontController($controller, 'GET', '/', []));
        } finally {
            putenv('FORUM_EXECUTION_LOCK_TIMEOUT_SECONDS');
            @rmdir($publicRoot);
        }

        assertStringContains('Meme Oven Is Busy', $response);
        assertStringContains('<noscript><meta http-equiv="refresh" content="30"></noscript>', $response);
        assertStringContains('Math.min(10*Math.pow(2,n),120)', $response);
        assertStringNotContains('<meta http-equiv="refresh" content="10">', $response);
        assertStringContains('The next batch of zenmemes is still baking. This page will reload on its own.', $response);
        assertStringNotContains('Service Busy', $response);
        assertStringNotContains('Timed out waiting for execution lock', $response);
        assertStringNotContains('forum-rewrite.lock', $response);
        assertStringNotContains('/home/', $response);
        assertStringNotContains('read-model', $response);
        assertStringNotContains('rebuild', $response);
        assertStringNotContains('Configuration Error', $response);
    }

    public function testStaticArtifactBuilderWritesApacheFriendlyArtifactLayout(): void
    {
        $previousStaticProfiles = getenv('FORUM_STATIC_PROFILE_PAGES_ENABLED');
        putenv('FORUM_STATIC_PROFILE_PAGES_ENABLED=true');
        $previousStaticDetails = getenv('FORUM_STATIC_DETAIL_PAGES_ENABLED');
        putenv('FORUM_STATIC_DETAIL_PAGES_ENABLED=true');
        try {
            @unlink($this->databasePath);
            $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-public-' . bin2hex(random_bytes(6));
            mkdir($artifactRoot, 0777, true);

            $builder = new StaticArtifactBuilder(
                dirname(__DIR__),
                $this->repositoryRoot,
                $this->databasePath,
                $artifactRoot,
            );
            $builder->build();

            assertTrue(is_file($artifactRoot . '/index.html'));
            assertTrue(is_file($artifactRoot . '/threads.html'));
            assertTrue(is_file($artifactRoot . '/threads/index.html'));
            assertTrue(is_file($artifactRoot . '/about.html'));
            assertTrue(is_file($artifactRoot . '/about/index.html'));
            assertTrue(is_file($artifactRoot . '/instance.html'));
            assertTrue(is_file($artifactRoot . '/activity.html'));
            assertTrue(is_file($artifactRoot . '/recent.html'));
            assertTrue($builder->buildSingleRoute('/recent/'));
            assertStringContains('Recent', (string) file_get_contents($artifactRoot . '/recent.html'));
            assertTrue(is_file($artifactRoot . '/users.html'));
            assertTrue(is_file($artifactRoot . '/tools.html'));
            assertTrue(is_file($artifactRoot . '/tools/index.html'));
            assertTrue(is_file($artifactRoot . '/tools/bookmarklets.html'));
            assertTrue(is_file($artifactRoot . '/tools/feature-flags.html'));
            assertTrue(is_file($artifactRoot . '/tags.html'));
            assertTrue(is_file($artifactRoot . '/tags/index.html'));
            assertTrue(is_file($artifactRoot . '/tags/general.html'));
            assertTrue(is_file($artifactRoot . '/tags/bug.html'));
            assertTrue(is_file($artifactRoot . '/threads/root-001.html'));
            assertTrue(is_file($artifactRoot . '/threads/thread-zenmemes-rules.html'));
            assertTrue(is_file($artifactRoot . '/posts/root-001.html'));
            assertTrue(is_file($artifactRoot . '/posts/thread-zenmemes-rules.html'));
            assertTrue(is_file($artifactRoot . '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.html'));
            $indexArtifact = (string) file_get_contents($artifactRoot . '/index.html');
            assertTrue(preg_match_all('#/assets/[A-Za-z0-9_./-]+\.[a-f0-9]{12}\.[A-Za-z0-9]+#', $indexArtifact, $assetMatches) !== false);
            foreach (array_unique($assetMatches[0]) as $assetPath) {
                assertTrue(is_file($artifactRoot . $assetPath));
            }
            assertTrue(is_file($artifactRoot . AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', '/assets/openpgp.min.js')));
            assertTrue(is_file($artifactRoot . AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', '/assets/openpgp.v5.11.3.min.js')));
            assertStringContains(
                '"openpgpV6":"' . AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', '/assets/openpgp.min.js') . '"',
                $indexArtifact,
            );
            assertStringContains(
                '"openpgpV5":"' . AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', '/assets/openpgp.v5.11.3.min.js') . '"',
                $indexArtifact,
            );
            assertTrue(is_file($artifactRoot . '/offline/snapshot.sqlite3'));
            assertStringContains('SQLite format 3', (string) file_get_contents($artifactRoot . '/offline/snapshot.sqlite3'));
            assertStringContains('self.__forumBrowserRuntime = {"namespace":"zenmemes"', (string) file_get_contents($artifactRoot . '/service_worker.js'));
            assertStringContains('"id": "/offline/?site=zenmemes"', (string) file_get_contents($artifactRoot . '/manifest.webmanifest'));
            foreach (\ForumRewrite\View\ThemeRegistry::permitted(\ForumRewrite\SiteProfileRegistry::all()['zenmemes']['permittedThemes'], new \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator()) as $theme) {
                if ($theme['name'] === 'auto') {
                    continue;
                }
                $path = \ForumRewrite\View\ThemeRegistry::stylesheetPaths()[$theme['name']];
                $fingerprintedPath = AssetFingerprint::fingerprintedPath(dirname(__DIR__) . '/public', $path);
                assertStringContains($fingerprintedPath, $indexArtifact);
                assertTrue(is_file($artifactRoot . $fingerprintedPath));
            }
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/index.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/threads.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/threads/index.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/about.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/about/index.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tools.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tools/index.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tools/bookmarklets.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tags.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tags/index.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tags/general.html'));
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/tags/bug.html'));
            $rootThreadArtifact = (string) file_get_contents($artifactRoot . '/threads/root-001.html');
            assertStringContains('route-source: static-html', $rootThreadArtifact);
            $inlineReplyAssetPath = fingerprintedAssetPath($rootThreadArtifact, 'inline_reply_form.js');
            assertTrue(is_file($artifactRoot . $inlineReplyAssetPath));
            assertStringContains('inline-reply-composer', $rootThreadArtifact);
            assertStringContains('route-source: static-html', (string) file_get_contents($artifactRoot . '/threads/thread-zenmemes-rules.html'));

            $threadsArtifact = (string) file_get_contents($artifactRoot . '/threads.html');
            assertSame((string) file_get_contents($artifactRoot . '/index.html'), $threadsArtifact);

            $pdo = new PDO('sqlite:' . $this->databasePath);
            assertSame(
                '["pinned"]',
                $pdo->query("SELECT thread_labels_json FROM threads WHERE root_post_id = 'thread-zenmemes-rules'")->fetchColumn()
            );
        } finally {
            putenv($previousStaticProfiles === false ? 'FORUM_STATIC_PROFILE_PAGES_ENABLED' : 'FORUM_STATIC_PROFILE_PAGES_ENABLED=' . $previousStaticProfiles);
            putenv($previousStaticDetails === false
                ? 'FORUM_STATIC_DETAIL_PAGES_ENABLED'
                : 'FORUM_STATIC_DETAIL_PAGES_ENABLED=' . $previousStaticDetails);
        }
    }

    public function testStaticArtifactReleasePublisherActivatesCompleteReleaseForFrontController(): void
    {
        @unlink($this->databasePath);
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-release-' . bin2hex(random_bytes(6));
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        mkdir($staticHtmlRoot, 0777, true);
        mkdir($publicRoot, 0777, true);
        file_put_contents($publicRoot . '/index.html', '<!doctype html><p>old public artifact</p>');

        try {
            (new ReadModelBuilder(
                $this->repositoryRoot,
                $this->databasePath,
                new CanonicalRecordRepository($this->repositoryRoot),
            ))->rebuild();
            $publisher = new StaticArtifactReleasePublisher(dirname(__DIR__), $this->repositoryRoot, $staticHtmlRoot);
            $releasePath = $publisher->build($this->databasePath);
            assertFalse(is_file($releasePath . '.fastmod-generation'));
            file_put_contents($releasePath . '.fastmod-generation', 'obsolete-generation');
            file_put_contents($releasePath . '/index.html.fastmod-generation', 'obsolete-generation');
            $publisher->activate($releasePath);

            $controller = new FrontController(
                dirname(__DIR__),
                $this->repositoryRoot,
                $this->databasePath,
                $staticHtmlRoot,
                $publicRoot,
            );
            $response = $this->renderFrontController($controller, 'GET', '/', []);

            assertTrue(is_link($staticHtmlRoot . '/current'));
            assertTrue(is_file($staticHtmlRoot . '/current/index.html'));
            assertStringContains('route-source: static-html', $response);
            assertStringNotContains('old public artifact', $response);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFullReleaseSwitchesStaticDetailsToRuntimeAndPreservesFailedBuildRecovery(): void
    {
        $staticRoot = sys_get_temp_dir() . '/forum-runtime-transition-' . bin2hex(random_bytes(6));
        $publicRoot = sys_get_temp_dir() . '/forum-runtime-public-' . bin2hex(random_bytes(6));
        mkdir($publicRoot, 0777, true);
        $previous = getenv('FORUM_STATIC_DETAIL_PAGES_ENABLED');
        try {
            (new ReadModelBuilder($this->repositoryRoot, $this->databasePath,
                new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $publisher = new StaticArtifactReleasePublisher(dirname(__DIR__), $this->repositoryRoot, $staticRoot);
            putenv('FORUM_STATIC_DETAIL_PAGES_ENABLED=true');
            $staticRelease = $publisher->build($this->databasePath);
            $publisher->activate($staticRelease);
            assertTrue(is_file($staticRoot . '/current/threads/root-001.html'));
            assertTrue(is_file($staticRoot . '/current/posts/reply-001.html'));

            putenv('FORUM_STATIC_DETAIL_PAGES_ENABLED');
            $runtimeRelease = $publisher->build($this->databasePath);
            $publisher->activate($runtimeRelease);
            assertSame($runtimeRelease, realpath($staticRoot . '/current'));
            assertFalse(is_file($staticRoot . '/current/threads/root-001.html'));
            assertFalse(is_file($staticRoot . '/current/posts/reply-001.html'));
            assertTrue(is_file($staticRoot . '/current/offline/snapshot.sqlite3'));
            $controller = new FrontController(dirname(__DIR__), $this->repositoryRoot,
                $this->databasePath, $staticRoot, $publicRoot);
            foreach (['/threads/root-001' => 'First line preview.', '/posts/root-001' => 'First line preview.', '/posts/reply-001' => 'Reply body.'] as $path => $body) {
                $response = $this->renderFrontController($controller, 'GET', $path, []);
                assertSame(200, http_response_code());
                assertStringContains($body, $response);
                assertStringNotContains('route-source: static-html', $response);
            }
            assertStringContains('route-source: static-html',
                $this->renderFrontController($controller, 'GET', '/', []));

            $failed = false;
            try {
                $publisher->build($this->databasePath, static function (string $message): void {
                    throw new RuntimeException('Simulated rendering failure.');
                });
            } catch (RuntimeException $exception) {
                assertSame('Simulated rendering failure.', $exception->getMessage());
                $failed = true;
            }
            assertTrue($failed);
            assertSame($runtimeRelease, realpath($staticRoot . '/current'));
            assertSame([], glob($staticRoot . '/.candidate-*'));
            assertStringContains('route-source: static-html',
                $this->renderFrontController($controller, 'GET', '/recent/', []));
            $this->renderFrontController($controller, 'GET', '/threads/root-001', []);
            assertSame(200, http_response_code());
            $pdo = new PDO('sqlite:' . $this->databasePath);
            $pdo->exec("UPDATE posts SET is_hidden = 1 WHERE post_id = 'reply-001'");
            $hidden = $this->renderFrontController($controller, 'GET', '/posts/reply-001', []);
            assertStringContains('Post Hidden', $hidden);
            assertStringNotContains('Reply body.', $hidden);
        } finally {
            if (isset($pdo)) {
                $pdo->exec("UPDATE posts SET is_hidden = 0 WHERE post_id = 'reply-001'");
            }
            putenv($previous === false ? 'FORUM_STATIC_DETAIL_PAGES_ENABLED'
                : 'FORUM_STATIC_DETAIL_PAGES_ENABLED=' . $previous);
            $this->deleteTree($staticRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testProfileDeliveryTransitionsIgnoreStaleArtifactsAndRecover(): void
    {
        $root = sys_get_temp_dir() . '/profile-transition-' . bin2hex(random_bytes(6));
        $previous = getenv('FORUM_STATIC_PROFILE_PAGES_ENABLED');
        mkdir($root . '/public/profiles', 0777, true);
        try {
            (new ReadModelBuilder($this->repositoryRoot, $this->databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $this->databasePath);
            $slug = $pdo->query('SELECT profile_slug FROM profiles LIMIT 1')->fetchColumn();
            $route = '/profiles/' . $slug;
            $publisher = new StaticArtifactReleasePublisher(dirname(__DIR__), $this->repositoryRoot, $root . '/static');
            $render = function () use ($root, $route): string {
                return $this->renderFrontController(new FrontController(dirname(__DIR__), $this->repositoryRoot, $this->databasePath, $root . '/static', $root . '/public'), 'GET', $route, []);
            };
            putenv('FORUM_STATIC_PROFILE_PAGES_ENABLED=true');
            $publisher->activate($publisher->build($this->databasePath));
            assertStringContains('route-source: static-html', $render());
            file_put_contents($root . '/public' . $route . '.html', 'stale-public-profile');
            putenv('FORUM_STATIC_PROFILE_PAGES_ENABLED=false');
            foreach ([1, 2] as $_) {
                $html = $render();
                assertSame(200, http_response_code());
                assertStringNotContains('stale-public-profile', $html);
                assertStringNotContains('route-source: static-html', $html);
            }
            $publisher->activate($publisher->buildSharedRefresh($this->databasePath));
            assertFalse(is_dir($root . '/static/current/profiles'));
            assertFalse((new StaticArtifactBuilder(dirname(__DIR__), $this->repositoryRoot, $this->databasePath, $root . '/static/current'))->buildSingleRoute($route));
            $publisher->activate($publisher->build($this->databasePath));
            $active = realpath($root . '/static/current');
            try {
                $publisher->build($this->databasePath, static function (): void { throw new RuntimeException('profile candidate failure'); });
                throw new RuntimeException('Failure injection did not run');
            } catch (RuntimeException $error) {
                assertSame('profile candidate failure', $error->getMessage());
            }
            assertSame($active, realpath($root . '/static/current'));
            assertSame([], glob($root . '/static/.candidate-*'));
            $pdo->exec("UPDATE profiles SET username = 'Updated profile' WHERE profile_slug = " . $pdo->quote($slug));
            assertStringContains('Updated profile', $render());
            unlink($root . '/public' . $route . '.html');
            putenv('FORUM_STATIC_PROFILE_PAGES_ENABLED=true');
            // Shared refresh does not invent missing detail artifacts; runtime remains available until full build.
            $publisher->activate($publisher->buildSharedRefresh($this->databasePath));
            assertSame(200, http_response_code());
            assertStringContains('Updated profile', $render());
            $publisher->activate($publisher->build($this->databasePath));
            assertStringContains('route-source: static-html', $render());
        } finally {
            putenv($previous === false ? 'FORUM_STATIC_PROFILE_PAGES_ENABLED' : 'FORUM_STATIC_PROFILE_PAGES_ENABLED=' . $previous);
            $this->deleteTree($root);
        }
    }

    public function testStaticProfileControlIsIndependentAndPreservesReadModel(): void
    {
        $root = sys_get_temp_dir() . '/profile-control-' . bin2hex(random_bytes(6));
        $oldProfile = getenv('FORUM_STATIC_PROFILE_PAGES_ENABLED');
        $oldDetail = getenv('FORUM_STATIC_DETAIL_PAGES_ENABLED');
        try {
            (new ReadModelBuilder($this->repositoryRoot, $this->databasePath, new CanonicalRecordRepository($this->repositoryRoot)))->rebuild();
            $pdo = new PDO('sqlite:' . $this->databasePath);
            $before = $pdo->query('SELECT * FROM profiles')->fetchAll(PDO::FETCH_ASSOC);
            foreach (['default' => null, 'on' => 'true', 'off' => 'false'] as $mode => $value) {
                putenv('FORUM_STATIC_PROFILE_PAGES_ENABLED' . ($value === null ? '' : '=' . $value));
                putenv('FORUM_STATIC_DETAIL_PAGES_ENABLED=' . ($mode === 'off' ? 'true' : 'false'));
                $target = $root . '/' . $mode;
                (new StaticArtifactBuilder(dirname(__DIR__), $this->repositoryRoot, $this->databasePath, $target))->buildFromReadModel();
                assertSame($mode === 'on' ? count($before) : 0, count(glob($target . '/profiles/*.html') ?: []));
                assertSame($mode === 'off', is_file($target . '/threads/root-001.html'));
                assertSame($before, $pdo->query('SELECT * FROM profiles')->fetchAll(PDO::FETCH_ASSOC));
                assertTrue(is_file($target . '/offline/snapshot.sqlite3'));
            }
            $slug = $before[0]['profile_slug'];
            assertTrue(is_file($root . '/on/profiles/' . $slug . '.html'));
            assertFalse(is_dir($root . '/default/profiles'));
            assertFalse(is_dir($root . '/off/profiles'));
        } finally {
            putenv($oldProfile === false ? 'FORUM_STATIC_PROFILE_PAGES_ENABLED' : 'FORUM_STATIC_PROFILE_PAGES_ENABLED=' . $oldProfile);
            putenv($oldDetail === false ? 'FORUM_STATIC_DETAIL_PAGES_ENABLED' : 'FORUM_STATIC_DETAIL_PAGES_ENABLED=' . $oldDetail);
            $this->deleteTree($root);
        }
    }

    public function testStaticArtifactHealthCheckDetectsMissingFingerprint(): void
    {
        $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-assets-' . bin2hex(random_bytes(6));
        mkdir($artifactRoot . '/assets', 0777, true);
        file_put_contents($artifactRoot . '/assets/example.000000000000.css', 'body { color: red; }');
        file_put_contents($artifactRoot . '/index.html', '<link rel="stylesheet" href="/assets/example.000000000000.css">');

        $command = sprintf(
            'php %s %s',
            escapeshellarg(__DIR__ . '/../scripts/check_static_artifacts.php'),
            escapeshellarg($artifactRoot),
        );

        try {
            exec($command, $output, $exitCode);
            assertSame(0, $exitCode);
            unlink($artifactRoot . '/assets/example.000000000000.css');
            exec($command, $outputAfterRemoval, $exitCodeAfterRemoval);
            assertSame(1, $exitCodeAfterRemoval);
        } finally {
            $this->deleteTree($artifactRoot);
        }
    }

    public function testStaticArtifactBuilderDerivesRuntimeAssetsForEveryProfile(): void
    {
        @unlink($this->databasePath);
        (new ReadModelBuilder(
            $this->repositoryRoot,
            $this->databasePath,
            new CanonicalRecordRepository($this->repositoryRoot),
        ))->rebuild();
        $previousProfile = getenv('FORUM_SITE_ID');

        try {
            foreach (ProfileRegressionContract::all() as $profileId => $contract) {
                $runtime = $contract['runtime'];
                $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-runtime-matrix-' . $profileId . '-' . bin2hex(random_bytes(6));
                putenv('FORUM_SITE_ID=' . $profileId);
                try {
                    (new StaticArtifactBuilder(
                        dirname(__DIR__),
                        $this->repositoryRoot,
                        $this->databasePath,
                        $artifactRoot,
                    ))->buildFromReadModel();

                    assertStringContains('"id": "/offline/?site=' . $runtime['namespace'] . '"', (string) file_get_contents($artifactRoot . '/manifest.webmanifest'));
                    assertStringContains('self.__forumBrowserRuntime = {"namespace":"' . $runtime['namespace'] . '"', (string) file_get_contents($artifactRoot . '/service_worker.js'));
                    assertStringContains('"offlineCacheName":"' . $runtime['offlineCacheName'] . '"', (string) file_get_contents($artifactRoot . '/service_worker.js'));
                } finally {
                    $this->deleteTree($artifactRoot);
                }
            }
        } finally {
            if ($previousProfile === false) {
                putenv('FORUM_SITE_ID');
            } else {
                putenv('FORUM_SITE_ID=' . $previousProfile);
            }
            @unlink($this->databasePath);
        }
    }

    public function testFourthProfileFixtureUsesTheSameRuntimeAndSharedStateMatrix(): void
    {
        ProfileRegressionFixture::withFourthProfile(function (): void {
            $this->testFrontControllerDerivesManifestAndWorkerFromTheActiveProfile();
            $this->testStaticArtifactBuilderDerivesRuntimeAssetsForEveryProfile();
            $this->testChangingTheActiveProfilePreservesThePublicSession();
        });
    }

    public function testFrontControllerFallsBackDynamicallyUntilAReleaseIsActivated(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();
        mkdir($publicRoot . '/threads', 0777, true);
        file_put_contents($publicRoot . '/threads/root-001.html', '<!doctype html><p>old public artifact</p>');

        try {
            $firstResponse = $this->renderFrontController($controller, 'GET', '/threads/root-001', []);
            assertStringContains('Hello world', $firstResponse);
            assertStringContains('route-source: php-fallback', $firstResponse);
            assertStringNotContains('old public artifact', $firstResponse);

            $secondResponse = $this->renderFrontController($controller, 'GET', '/threads/root-001', []);
            assertStringContains('Hello world', $secondResponse);
            assertStringContains('route-source: php-fallback', $secondResponse);
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerDoesNotBuildArtifactForCookieBearingFallback(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            $response = $this->renderFrontController($controller, 'GET', '/threads/root-001', ['identity_hint' => 'guest']);
            assertStringContains('Hello world', $response);
            assertStringContains('route-source: php-fallback', $response);
            assertFalse(is_file($publicRoot . '/threads/root-001.html'));
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFrontControllerDoesNotBuildArtifactForQueryFallback(): void
    {
        @unlink($this->databasePath);
        ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot] = $this->buildFrontController();

        try {
            $response = $this->renderFrontController($controller, 'GET', '/activity/?view=all', []);
            assertStringContains('Activity', $response);
            assertStringContains('route-source: php-fallback', $response);
            assertFalse(is_file($publicRoot . '/activity.html'));
        } finally {
            $this->deleteTree($staticHtmlRoot);
            $this->deleteTree($publicRoot);
        }
    }

    public function testFeatureFlagWriteInvalidatesAlternateStaticActivityArtifact(): void
    {
        [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
        $projectRoot = dirname(__DIR__);
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        mkdir($staticHtmlRoot . '/releases/test-release/activity', 0777, true);
        mkdir($publicRoot, 0777, true);
        file_put_contents($staticHtmlRoot . '/releases/test-release/activity/index.html', '<!doctype html><title>stale activity</title><p>stale activity</p>');
        symlink('releases/test-release', $staticHtmlRoot . '/current');

        $controller = new FrontController(
            $projectRoot,
            $repositoryRoot,
            $databasePath,
            $staticHtmlRoot,
            $publicRoot,
        );

        $writeResult = (new LocalWriteService(
            $repositoryRoot,
            $databasePath,
            $publicRoot,
            new CanonicalRecordRepository($repositoryRoot),
            additionalArtifactRoots: [$staticHtmlRoot],
        ))->setFeatureFlag(['key' => 'FORUM_APP_VERSION_NOTIFICATION', 'value' => 'false']);
        $activityResponse = $this->renderFrontController($controller, 'GET', '/activity/', []);

        assertSame('ok', $writeResult['status']);
        assertFalse(is_link($staticHtmlRoot . '/current'));
        assertStringContains('site_feature_flag', $activityResponse);
        assertStringContains('Set feature flag FORUM_APP_VERSION_NOTIFICATION=false', $activityResponse);
        assertStringNotContains('stale activity', $activityResponse);
    }

    public function testUsersStaticArtifactsAreInvalidatedByDirectoryAffectingWrites(): void
    {
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        mkdir($publicRoot . '/users', 0777, true);
        mkdir($staticHtmlRoot . '/users', 0777, true);

        $invalidations = [
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateBoardThread('thread-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateReply('thread-001', 'reply-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateIdentityLink('openpgp-example', 'thread-001', 'post-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateApproval('openpgp-example', 'thread-001', 'post-001', 'approval-001');
            },
        ];

        try {
            foreach ($invalidations as $invalidate) {
                file_put_contents($publicRoot . '/users.html', 'stale public users');
                file_put_contents($publicRoot . '/users/index.html', 'stale public users index');
                file_put_contents($staticHtmlRoot . '/users.html', 'stale alternate users');
                file_put_contents($staticHtmlRoot . '/users/index.html', 'stale alternate users index');

                $invalidate(new StaticArtifactInvalidator($publicRoot, $staticHtmlRoot));

                assertFalse(is_file($publicRoot . '/users.html'));
                assertFalse(is_file($publicRoot . '/users/index.html'));
                assertFalse(is_file($staticHtmlRoot . '/users.html'));
                assertFalse(is_file($staticHtmlRoot . '/users/index.html'));
            }
        } finally {
            $this->deleteTree($publicRoot);
            $this->deleteTree($staticHtmlRoot);
        }
    }

    public function testRecentStaticArtifactsAreInvalidatedByContentAndIdentityWrites(): void
    {
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        mkdir($publicRoot . '/recent', 0777, true);
        mkdir($staticHtmlRoot . '/recent', 0777, true);

        $invalidations = [
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateBoardThread('thread-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateReply('thread-001', 'reply-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateIdentityLink('openpgp-example', 'thread-001', 'post-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateApproval('openpgp-example', 'thread-001', 'post-001', 'approval-001');
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateAllGeneratedPresentation();
            },
            static function (StaticArtifactInvalidator $invalidator): void {
                $invalidator->invalidateAccountHistory('alice', ['openpgp-example']);
            },
        ];

        try {
            foreach ($invalidations as $invalidate) {
                file_put_contents($publicRoot . '/recent.html', 'stale public users');
                file_put_contents($publicRoot . '/recent/index.html', 'stale public users index');
                file_put_contents($staticHtmlRoot . '/recent.html', 'stale alternate users');
                file_put_contents($staticHtmlRoot . '/recent/index.html', 'stale alternate users index');

                $invalidate(new StaticArtifactInvalidator($publicRoot, $staticHtmlRoot));

                assertFalse(is_file($publicRoot . '/recent.html'));
                assertFalse(is_file($publicRoot . '/recent/index.html'));
                assertFalse(is_file($staticHtmlRoot . '/recent.html'));
                assertFalse(is_file($staticHtmlRoot . '/recent/index.html'));
            }
        } finally {
            $this->deleteTree($publicRoot);
            $this->deleteTree($staticHtmlRoot);
        }
    }

    public function testBackupStaticArtifactsAreInvalidatedByContentWrites(): void
    {
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        mkdir($staticHtmlRoot . '/instance', 0777, true);

        try {
            foreach ([
                static function (StaticArtifactInvalidator $invalidator): void {
                    $invalidator->invalidateBoardThread('thread-001');
                },
                static function (StaticArtifactInvalidator $invalidator): void {
                    $invalidator->invalidateReply('thread-001', 'reply-001');
                },
                static function (StaticArtifactInvalidator $invalidator): void {
                    $invalidator->invalidateIdentityLink('openpgp-example', 'thread-001', 'post-001');
                },
                static function (StaticArtifactInvalidator $invalidator): void {
                    $invalidator->invalidateApproval('openpgp-example', 'thread-001', 'post-001', 'approval-001');
                },
            ] as $invalidate) {
                mkdir($publicRoot, 0777, true);
                file_put_contents($publicRoot . '/instance.html', 'stale public backup');
                file_put_contents($publicRoot . '/activity.html', 'stale public activity');
                file_put_contents($staticHtmlRoot . '/instance/index.html', 'stale alternate backup');
                file_put_contents($staticHtmlRoot . '/activity.html', 'stale alternate activity');

                $invalidate(new StaticArtifactInvalidator($publicRoot, $staticHtmlRoot));

                assertFalse(is_file($publicRoot . '/instance.html'));
                assertFalse(is_file($publicRoot . '/activity.html'));
                assertFalse(is_file($staticHtmlRoot . '/instance/index.html'));
                assertFalse(is_file($staticHtmlRoot . '/activity.html'));
                rmdir($publicRoot);
            }
        } finally {
            $this->deleteTree($publicRoot);
            $this->deleteTree($staticHtmlRoot);
        }
    }

    public function testDefaultRepositoryBootstrapCreatesWritableLocalRepository(): void
    {
        $projectRoot = sys_get_temp_dir() . '/forum-rewrite-project-' . bin2hex(random_bytes(6));
        mkdir($projectRoot . '/resources/local_seed', 0777, true);
        $this->copyDirectory(dirname(__DIR__) . '/resources/local_seed', $projectRoot . '/resources/local_seed');

        $repositoryRoot = LocalRepositoryBootstrap::defaultRepositoryRoot($projectRoot);

        assertSame($projectRoot . '/state/local_repository', $repositoryRoot);
        assertTrue(is_dir($repositoryRoot . '/records'));
        assertTrue(is_dir($repositoryRoot . '/.git'));
        assertTrue(is_file($repositoryRoot . '/records/posts/root-001.txt'));
        // A new install carries no site's content.
        $seeded = (string) shell_exec('cat ' . escapeshellarg($repositoryRoot) . '/records/*/*');
        assertFalse((bool) preg_match('/zen ?memes/i', $seeded));
    }

    public function testDefaultRepositoryBootstrapRepairsExistingLocalRepositoryWithoutGit(): void
    {
        $projectRoot = sys_get_temp_dir() . '/forum-rewrite-project-' . bin2hex(random_bytes(6));
        mkdir($projectRoot . '/resources/local_seed', 0777, true);
        $this->copyDirectory(dirname(__DIR__) . '/resources/local_seed', $projectRoot . '/resources/local_seed');
        mkdir($projectRoot . '/state/local_repository', 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $projectRoot . '/state/local_repository');

        $repositoryRoot = LocalRepositoryBootstrap::defaultRepositoryRoot($projectRoot);

        assertSame($projectRoot . '/state/local_repository', $repositoryRoot);
        assertTrue(is_dir($repositoryRoot . '/records'));
        assertTrue(is_dir($repositoryRoot . '/.git'));
        assertTrue(is_file($repositoryRoot . '/records/posts/root-001.txt'));
    }

    public function testDefaultInstanceStateIsIndependentOfSiteProfile(): void
    {
        $projectRoot = sys_get_temp_dir() . '/forum-rewrite-project-' . bin2hex(random_bytes(6));
        mkdir($projectRoot . '/resources/local_seed', 0777, true);
        $this->copyDirectory(dirname(__DIR__) . '/resources/local_seed', $projectRoot . '/resources/local_seed');

        $repositoryRoot = LocalRepositoryBootstrap::defaultRepositoryRoot($projectRoot);

        assertSame($projectRoot . '/state/local_repository', $repositoryRoot);
        assertSame($projectRoot . '/state/cache/post_index.sqlite3', LocalRepositoryBootstrap::defaultDatabasePath($projectRoot));
        assertTrue(is_dir($repositoryRoot . '/records'));
        assertTrue(is_dir($repositoryRoot . '/.git'));
        assertTrue(is_file($repositoryRoot . '/records/posts/root-001.txt'));
        assertFalse(is_dir($projectRoot . '/state/local_repository_chouse'));
        assertFalse(is_file($projectRoot . '/state/cache/post_index_chouse.sqlite3'));
    }

    public function testBoardPageRendersActiveSiteProfilePerFormSiteId(): void
    {
        [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

        putenv('FORUM_SITE_ID');
        $plainBoard = $this->render($application, '/');

        putenv('FORUM_SITE_ID=zenmemes');
        $zenmemesBoard = $this->render($application, '/');

        putenv('FORUM_SITE_ID=chouse');
        try {
            $chouseBoard = $this->render($application, '/');
            $chouseAbout = $this->render($application, '/about/');
        } finally {
            putenv('FORUM_SITE_ID');
        }

        // With no site ID the board is plain; plain and ZenMemes both use the app shell, whose wordmark links home.
        assertStringContains('<span class="site-brand__mark" aria-hidden="true"></span>plain</a></p>', $plainBoard);
        assertStringContains('<span class="site-brand__mark" aria-hidden="true"></span>zenmemes</a></p>', $zenmemesBoard);
        assertStringContains('<p class="eyebrow">chouse</p>', $chouseBoard);
        assertStringContains('data-default-theme="auto"', $zenmemesBoard);
        assertStringContains('data-default-theme="chouse"', $chouseBoard);
        assertStringContains("if (allowed.indexOf(theme) === -1) {\n        theme = document.documentElement.getAttribute('data-default-theme');", $chouseBoard);
        assertStringContains('Hackable by design', $chouseAbout);
        assertStringContains('easy to build tools, experiments, and new ways of participating', $chouseAbout);
    }

    public function testApplicationRebuildsWhenRepositoryHeadMetadataIsStale(): void
    {
        // A fresh worker or a queued rebuild left by another test would turn the in-request
        // rebuild these assertions expect into "rebuild queued"; use an empty queue.
        $previousQueuePath = getenv('FORUM_TASK_QUEUE_DATABASE_PATH');
        putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . sys_get_temp_dir() . '/forum-rewrite-empty-queue-' . bin2hex(random_bytes(6)) . '/tasks.sqlite3');
        try {
            [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
            $application = new Application(
                dirname(__DIR__),
                $repositoryRoot,
                $databasePath,
            );

            $this->render($application, '/');

            $pdo = new PDO('sqlite:' . $databasePath);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $stmt = $pdo->prepare('UPDATE metadata SET value = :value WHERE key = :key');
            $stmt->execute([
                'key' => 'repository_head',
                'value' => 'stale-head',
            ]);

            $status = $this->render($application, '/api/read_model_status');

            assertStringContains('status=ready', $status);
            assertStringContains('rebuild_reason=repository_head_mismatch', $status);
            assertStringNotContains('repository_head=stale-head', $status);
        } finally {
            $previousQueuePath === false ? putenv('FORUM_TASK_QUEUE_DATABASE_PATH') : putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $previousQueuePath);
        }
    }

    public function testReadModelStatusReportsLockedWhenExecutionLockIsHeld(): void
    {
        [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
        $application = new Application(
            dirname(__DIR__),
            $repositoryRoot,
            $databasePath,
        );

        $this->render($application, '/');
        $lock = new ExecutionLock(dirname($databasePath) . '/forum-rewrite.lock', 0);
        $status = $lock->withExclusiveLock(fn () => $this->render($application, '/api/read_model_status'));
        $codebase = $lock->withExclusiveLock(fn () => $this->render($application, '/tools/codebase/'));

        assertStringContains('status=ready', $status);
        assertStringContains('lock_status=locked', $status);
        assertStringContains('System status', $codebase);
        assertStringContains('locked', $codebase);
        assertStringContains('Lock status', $codebase);
    }

    public function testApplicationClearsStaleMarkerOnNextSuccessfulRead(): void
    {
        // A fresh worker or a queued rebuild left by another test would turn the in-request
        // rebuild these assertions expect into "rebuild queued"; use an empty queue.
        $previousQueuePath = getenv('FORUM_TASK_QUEUE_DATABASE_PATH');
        putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . sys_get_temp_dir() . '/forum-rewrite-empty-queue-' . bin2hex(random_bytes(6)) . '/tasks.sqlite3');
        try {
            [$repositoryRoot, $databasePath] = $this->createGitBackedEnvironment();
            $application = new Application(
                dirname(__DIR__),
                $repositoryRoot,
                $databasePath,
            );

            $this->render($application, '/');
            file_put_contents(
                dirname($databasePath) . '/read_model_stale.json',
                json_encode(['reason' => 'write_refresh_failed', 'commit_sha' => 'abc123'], JSON_THROW_ON_ERROR)
            );

            $status = $this->render($application, '/api/read_model_status');
            $codebase = $this->render($application, '/tools/codebase/');

            assertStringContains('status=ready', $status);
            assertStringContains('stale_marker=absent', $status);
            assertStringContains('rebuild_reason=stale_marker', $status);
            assertStringContains('System status', $codebase);
            assertStringContains('Stale marker', $codebase);
            assertStringContains('absent', $codebase);
        } finally {
            $previousQueuePath === false ? putenv('FORUM_TASK_QUEUE_DATABASE_PATH') : putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $previousQueuePath);
        }
    }

    public function testExecutionLockTimesOutWhenAlreadyHeld(): void
    {
        $lockPath = sys_get_temp_dir() . '/forum-rewrite-lock-' . bin2hex(random_bytes(6)) . '.lock';
        $primaryLock = new ExecutionLock($lockPath, 0);
        $contendedLock = new ExecutionLock($lockPath, 0);

        $primaryLock->withExclusiveLock(function () use ($contendedLock): void {
            try {
                $contendedLock->withExclusiveLock(static fn () => null);
                throw new RuntimeException('Expected lock contention.');
            } catch (RuntimeException $exception) {
                assertStringContains('Timed out waiting for execution lock', $exception->getMessage());
            }
        });
    }

    public function testExecutionLockTimedResultIncludesLockWait(): void
    {
        $lockPath = sys_get_temp_dir() . '/forum-rewrite-lock-' . bin2hex(random_bytes(6)) . '.lock';
        $lock = new ExecutionLock($lockPath, 0);

        $result = $lock->withExclusiveLockTimed(static fn (): string => 'locked');

        assertSame('locked', $result['result']);
        assertTrue(isset($result['timings']['lock_wait']));
        assertTrue(is_float($result['timings']['lock_wait']));
        assertTrue($result['timings']['lock_wait'] >= 0.0);
        assertTrue(is_float($result['timings']['lock_hold']));
        assertTrue($result['timings']['lock_hold'] >= 0.0);
        assertSame(false, $lock->isLocked());
        try {
            $lock->withExclusiveLockTimed(static function (): void { throw new RuntimeException('callback failed'); });
            throw new RuntimeException('Expected callback failure.');
        } catch (RuntimeException $error) {
            assertSame('callback failed', $error->getMessage());
        }
        assertSame(false, $lock->isLocked());
    }

    private function viewerSessionRowCount(): int
    {
        $path = (string) getenv('VIEWER_SESSION_DATABASE_PATH');
        if (!is_file($path)) {
            return 0;
        }
        $pdo = new PDO('sqlite:' . $path);
        $table = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'viewer_sessions'")->fetchColumn();
        return (int) $table === 1 ? (int) $pdo->query('SELECT COUNT(*) FROM viewer_sessions')->fetchColumn() : 0;
    }

    private function render(Application $application, string $path): string
    {
        return $this->renderMethod($application, 'GET', $path);
    }

    private function renderMethod(Application $application, string $method, string $path): string
    {
        ob_start();
        $application->handle($method, $path);
        return (string) ob_get_clean();
    }

    /**
     * @param array<string, string> $cookies
     */
    private function renderFrontController(FrontController $controller, string $method, string $path, array $cookies): string
    {
        ob_start();
        $controller->handle($method, $path, $cookies);
        return (string) ob_get_clean();
    }

    /**
     * Creates a bare staticHtmlRoot/publicRoot temp-directory pair and a
     * FrontController wired to them - the setup shared by every
     * testFrontController* test, which then adds its own fixture files
     * (an index.html, an asset, a stale public artifact) into the
     * returned paths before exercising the controller. Callers are
     * responsible for cleaning up both paths (e.g. via deleteTree() in a
     * finally block) once done.
     *
     * @return array{controller: FrontController, staticHtmlRoot: string, publicRoot: string}
     */
    private function buildFrontController(bool $withPublicRoot = true): array
    {
        $staticHtmlRoot = sys_get_temp_dir() . '/forum-rewrite-static-' . bin2hex(random_bytes(6));
        $publicRoot = sys_get_temp_dir() . '/forum-rewrite-public-root-' . bin2hex(random_bytes(6));
        mkdir($staticHtmlRoot, 0777, true);
        mkdir($publicRoot, 0777, true);

        $controller = new FrontController(
            dirname(__DIR__),
            $this->repositoryRoot,
            $this->databasePath,
            $staticHtmlRoot,
            $withPublicRoot ? $publicRoot : null,
        );

        return ['controller' => $controller, 'staticHtmlRoot' => $staticHtmlRoot, 'publicRoot' => $publicRoot];
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $targetPath = $destination . '/' . $iterator->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0777, true);
                }

                continue;
            }

            copy($item->getPathname(), $targetPath);
        }
    }

    /**
     * @return array{string,string}
     */
    private function createGitBackedEnvironment(): array
    {
        $projectRoot = sys_get_temp_dir() . '/forum-rewrite-project-' . bin2hex(random_bytes(6));
        $repositoryRoot = $projectRoot . '/state/local_repository';
        mkdir($projectRoot . '/tests/fixtures/parity_minimal_v1', 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $projectRoot . '/tests/fixtures/parity_minimal_v1');
        LocalRepositoryBootstrap::initializeLocalRepository($projectRoot, $repositoryRoot, $projectRoot . '/tests/fixtures/parity_minimal_v1');

        return [
            $repositoryRoot,
            $projectRoot . '/state/cache/post_index.sqlite3',
        ];
    }

    /**
     * @return array{string,string,string,string}
     */
    private function createGitBackedEnvironmentWithArtifacts(): array
    {
        $projectRoot = sys_get_temp_dir() . '/forum-rewrite-project-' . bin2hex(random_bytes(6));
        $repositoryRoot = $projectRoot . '/state/local_repository';
        $artifactRoot = $projectRoot . '/public';
        mkdir($projectRoot . '/tests/fixtures/parity_minimal_v1', 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $projectRoot . '/tests/fixtures/parity_minimal_v1');
        LocalRepositoryBootstrap::initializeLocalRepository($projectRoot, $repositoryRoot, $projectRoot . '/tests/fixtures/parity_minimal_v1');
        mkdir($artifactRoot, 0777, true);

        return [
            $projectRoot,
            $repositoryRoot,
            $projectRoot . '/state/cache/post_index.sqlite3',
            $artifactRoot,
        ];
    }

    private function deleteDirectoryContents(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $path) {
            @unlink($path);
        }
    }

    private function generatePublicKey(string $username): string
    {
        $home = sys_get_temp_dir() . '/forum-rewrite-gpg-home-' . bin2hex(random_bytes(6));
        mkdir($home, 0700, true);
        $homedir = escapeshellarg($home);
        $this->runCommand(
            $home,
            'gpg --batch --no-tty --pinentry-mode loopback --passphrase "" --homedir '
            . $homedir . ' --quick-generate-key ' . escapeshellarg($username) . ' ed25519 sign 0'
        );

        $publicKey = $this->runCommand(
            $home,
            'gpg --batch --no-tty --homedir ' . $homedir . ' --armor --export'
        );

        GpgHomeCleaner::dispose($home);

        return trim($publicKey) . "\n";
    }

    private function extractResponseValue(string $response, string $key): string
    {
        foreach (explode("\n", trim($response)) as $line) {
            if (str_starts_with($line, $key . '=')) {
                return substr($line, strlen($key) + 1);
            }
        }

        throw new RuntimeException('Missing response key: ' . $key);
    }

    private function runCommand(string $workdir, string $command): string
    {
        $output = [];
        $exitCode = 0;
        exec('cd ' . escapeshellarg($workdir) . ' && ' . $command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Command failed: ' . $command . "\n" . implode("\n", $output));
        }

        return implode("\n", $output);
    }

    private function deleteTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
                continue;
            }

            @unlink($item->getPathname());
        }

        @rmdir($path);
    }
}

if (!function_exists('assertStringContains')) {
    function assertStringContains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output contains: ' . $needle);
        }
    }
}

if (!function_exists('assertOrdered')) {
    function assertOrdered(string $haystack, string $first, string $second): void
    {
        $firstPos = strpos($haystack, $first);
        $secondPos = strpos($haystack, $second);
        if ($firstPos === false || $secondPos === false || $firstPos >= $secondPos) {
            throw new RuntimeException('Failed asserting that output ordering is correct.');
        }
    }
}

if (!function_exists('assertStringNotContains')) {
    function assertStringNotContains(string $needle, string $haystack): void
    {
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output does not contain: ' . $needle);
        }
    }
}

if (!function_exists('assertStringMatches')) {
    function assertStringMatches(string $pattern, string $value): void
    {
        if (preg_match($pattern, $value) !== 1) {
            throw new RuntimeException('Failed asserting that output matches: ' . $pattern);
        }
    }
}

if (!function_exists('assertFingerprintedAsset')) {
    function assertFingerprintedAsset(string $haystack, string $assetName): void
    {
        fingerprintedAssetPath($haystack, $assetName);
    }
}

if (!function_exists('fingerprintedAssetPath')) {
    function fingerprintedAssetPath(string $haystack, string $assetName): string
    {
        $extensionOffset = strrpos($assetName, '.');
        if ($extensionOffset === false) {
            throw new RuntimeException('Asset name must include an extension: ' . $assetName);
        }

        $base = preg_quote(substr($assetName, 0, $extensionOffset), '#');
        $extension = preg_quote(substr($assetName, $extensionOffset), '#');
        $pattern = '#/assets/' . $base . '\.[a-f0-9]{12}' . $extension . '#';
        if (preg_match($pattern, $haystack, $matches) !== 1) {
            throw new RuntimeException('Failed asserting that output contains fingerprinted asset: ' . $assetName);
        }

        return $matches[0];
    }
}
