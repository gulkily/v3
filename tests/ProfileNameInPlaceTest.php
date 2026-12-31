<?php

declare(strict_types=1);

require_once __DIR__ . '/SignedPostIdentityTest.php';
require_once __DIR__ . '/Support/ReadModelSnapshot.php';

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\IncrementalReadModelUpdater;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelConnection;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Write\LocalWriteService;
use ForumRewrite\Write\SignedPostTransaction;

/**
 * Saving a name (registration_speed): the read model afterwards must equal a full rebuild,
 * for a first name, a rename by a member with posts and approvees, taking a name another
 * key holds, and freeing a name another key then inherits.
 */
final class ProfileNameInPlaceTest
{
    /** The rebuild's rule, pinned: a shared name routes to the lowest identity ID among its holders. */
    public function testTheRebuildRoutesASharedNameToTheLowestIdentity(): void
    {
        $this->scenario(function (array $s, string $identity, string $name, array $prepared): void {
            $this->commitName($s, $prepared);
            (new ReadModelBuilder($s['root'], $s['db'], new CanonicalRecordRepository($s['root'])))->rebuild();
        }, function (array $s, string $step): void {
            $routes = $this->routes($s['db']);
            if ($step === 'take a held name') {
                assertSame(min($s['ids']['bravo'], $s['ids']['charlie']), $routes['bravo'], $step);
            }
            if ($step === 'free a name') {
                assertSame($s['ids']['charlie'], $routes['bravo'], $step);
                assertSame($s['ids']['bravo'], $routes['bravo-two'], $step);
            }
        });
    }

    /** The in-place update alone, after the name is committed, leaves what a rebuild would. */
    public function testTheInPlaceUpdateEqualsARebuild(): void
    {
        $this->scenario(function (array $s, string $identity, string $name, array $prepared): void {
            $commit = $this->commitName($s, $prepared);
            // Count evidence rewrites: a name changes no evidence, so only the new name row gets any.
            $pdo = (new ReadModelConnection($s['db']))->open();
            $pdo->exec('CREATE TABLE test_evidence_writes (id INTEGER)');
            $pdo->exec('CREATE TRIGGER test_evidence_write AFTER UPDATE OF evidence_json ON activity BEGIN INSERT INTO test_evidence_writes (id) VALUES (NEW.id); END');
            $pdo = null;
            $result = (new IncrementalReadModelUpdater($s['db'], $s['root']))->applyProfileName($identity, $commit);
            $pdo = (new ReadModelConnection($s['db']))->open();
            $rewritten = $pdo->query("SELECT a.record_family FROM test_evidence_writes w JOIN activity a ON a.id = w.id")->fetchAll(PDO::FETCH_COLUMN);
            $pdo->exec('DROP TRIGGER test_evidence_write');
            $pdo->exec('DROP TABLE test_evidence_writes');
            $pdo = null;
            assertSame(['profile_name'], $rewritten, $name . ': only the new name row gets evidence');
            assertSame($name, $result['username']);
            if ($name === 'alpha-renamed') {
                assertSame('alpha', $result['previous_username']);
                assertSame(1, count($result['approvee_slugs']), 'bravo was approved by alpha');
                assertSame(true, count($result['thread_ids']) >= 2, 'its bootstrap and its thread');
            }
        }, function (array $s, string $step): void {});
    }

    /** Through the real save: in place, with timings, and still equal to a rebuild. */
    public function testTheNameSaveUpdatesInPlace(): void
    {
        $this->scenario(function (array $s, string $identity, string $name, array $prepared): void {
            $result = $s['writer']->finalizePreparedProfileName($prepared);
            assertSame($name, $result['username']);
            assertSame('in_place', $result['derived_path'], $name . ': ' . ($result['fallback_reason'] ?? ''));
            assertSame(true, isset($result['timings']['read_model_incremental_update']));
            assertSame(false, isset($result['timings']['read_model_rebuild']));
            // A lost response retried with the same signed request recovers in place too.
            $retried = $s['writer']->finalizePreparedProfileName(['prepare_token' => str_repeat('0', 32)] + $prepared);
            assertSame(true, $retried['recovered']);
            assertSame('in_place', $retried['derived_path']);
        }, function (array $s, string $step): void {});
    }

    /** Only pages that can show the renamed member are cleared; unrelated cached pages stay. */
    public function testARenameClearsOnlyTheMembersPages(): void
    {
        $this->scenario(function (array $s, string $identity, string $name, array $prepared): void {
            if ($name !== 'alpha-renamed') {
                $s['writer']->finalizePreparedProfileName($prepared);
                return;
            }
            $pdo = (new ReadModelConnection($s['db']))->open();
            $own = $pdo->query("SELECT thread_id FROM posts WHERE author_identity_id = '{$identity}' AND post_id LIKE 'thread-%'")->fetchColumn();
            $bravo = 'openpgp-' . substr($s['ids']['bravo'], 8);
            $charlie = 'openpgp-' . substr($s['ids']['charlie'], 8);
            $pages = [
                '/index.html' => false, '/users/index.html' => false, '/recent/index.html' => false,
                '/threads/' . $own . '.html' => false, '/profiles/openpgp-' . substr($identity, 8) . '.html' => false,
                '/profiles/' . $bravo . '.html' => false, '/user/alpha.html' => false, '/user/alpha-renamed.html' => false,
                '/tags/general.html' => false, '/offline/snapshot.sqlite3' => false,
                '/threads/root-001.html' => true, '/posts/reply-001.html' => true,
                '/profiles/' . $charlie . '.html' => true, '/docs/index.html' => true, '/user/charlie.html' => true,
            ];
            foreach (array_keys($pages) as $page) {
                @mkdir(dirname($s['artifacts'] . $page), 0777, true);
                file_put_contents($s['artifacts'] . $page, 'cached');
            }
            assertSame('in_place', $s['writer']->finalizePreparedProfileName($prepared)['derived_path']);
            foreach ($pages as $page => $kept) {
                assertSame($kept, is_file($s['artifacts'] . $page), $page . ($kept ? ' should stay' : ' should be cleared'));
            }
        }, function (array $s, string $step): void {});
    }

    /** A read model behind the repository falls back to a full rebuild and clears every page. */
    public function testABehindReadModelIsLeftToAWorker(): void
    {
        $this->scenario(function (array $s, string $identity, string $name, array $prepared): void {
            if ($name !== 'dora') {
                $s['writer']->finalizePreparedProfileName($prepared);
                return;
            }
            file_put_contents($s['root'] . '/behind.txt', "Committed outside the writer.\n");
            SignedPostIdentityTest::helper('runCommand', $s['root'], 'git add behind.txt');
            SignedPostIdentityTest::helper('runCommand', $s['root'], 'git commit -qm "Unindexed change"');
            file_put_contents($s['artifacts'] . '/posts-unrelated.html', 'cached');
            $result = $s['writer']->finalizePreparedProfileName($prepared);
            assertSame('pending', $result['derived_path']);
            assertSame('pending', $result['read_model_update']);
            assertSame('read model behind the repository', $result['fallback_reason']);
            assertSame(false, is_file($s['artifacts'] . '/posts-unrelated.html'), 'full clearing');
            // The worker's part: a name has no catch-up, so it builds again.
            (new \ForumRewrite\TaskQueue\ReadModelRebuildTaskHandler($s['root'], $s['db']))(0);
        }, function (array $s, string $step): void {});
    }

    /**
     * Runs the four name saves in order, each through $save, then $check. Every step also
     * compares the read model with a fresh full rebuild of the same commit.
     *
     * @param \Closure(array, string, string, array): void $save
     * @param \Closure(array, string): void $check
     */
    private function scenario(\Closure $save, \Closure $check): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $keys = [];
        try {
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root),
                featureFlags: new FeatureFlagEvaluator(new FeatureFlagRegistry(), [FeatureFlagRegistry::USERNAME_CHANGES_ENABLED => true]));
            $ids = [];
            $linked = [];
            foreach (['alpha', 'bravo', 'charlie', 'guest'] as $username) {
                $keys[$username] = SignedPostIdentityTest::helper('createSigningKey', $username);
                $linked[$username] = $writer->linkIdentity(['public_key' => $keys[$username]['public_key']]);
                $ids[$username] = $linked[$username]['identity_id'];
            }
            // alpha is approved and approves bravo; alpha starts a thread and bravo replies.
            $writer->seedApprovedIdentity($ids['alpha'], 'registration_speed test');
            $writer->approveUser(['approver_identity_id' => $ids['alpha'], 'target_identity_id' => $ids['bravo'],
                'target_profile_slug' => $linked['bravo']['profile_slug'], 'thread_id' => $linked['bravo']['bootstrap_thread_id'],
                'parent_id' => $linked['bravo']['bootstrap_post_id']]);
            $thread = $writer->createSignedPost($this->signedPost($keys['alpha']['home'], $ids['alpha'], null));
            $writer->createSignedPost($this->signedPost($keys['bravo']['home'], $ids['bravo'], $thread['post_id']));
            (new ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();

            $s = ['root' => $root, 'db' => $db, 'artifacts' => $artifacts, 'writer' => $writer, 'ids' => $ids, 'keys' => $keys];
            $steps = [
                'first name for a new key' => ['guest', 'dora'],
                'rename a member with posts and approvees' => ['alpha', 'alpha-renamed'],
                'take a held name' => ['charlie', 'bravo'],
                'free a name' => ['bravo', 'bravo-two'],
            ];
            foreach ($steps as $step => [$who, $name]) {
                $prepared = $writer->prepareProfileName(['author_identity_id' => $ids[$who], 'username' => $name]);
                $prepared += ['author_identity_id' => $ids[$who],
                    'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', $keys[$who]['home'], $prepared['canonical_record'])];
                $save($s, $ids[$who], $name, $prepared);
                $saved = ReadModelSnapshot::take($db);
                $fresh = dirname($db) . '/fresh-' . bin2hex(random_bytes(4)) . '.sqlite3';
                (new ReadModelBuilder($root, $fresh, new CanonicalRecordRepository($root)))->rebuild();
                assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($fresh), $saved), $step);
                $check($s, $step);
            }
        } finally {
            foreach ($keys as $key) SignedPostIdentityTest::helper('deleteTree', $key['home']);
        }
    }

    /** Commits a signed name record as finalize does, without touching the read model. */
    private function commitName(array $s, array $prepared): string
    {
        return (new SignedPostTransaction($s['root']))->accept([
            $prepared['record_path'] => $prepared['canonical_record'],
            $prepared['record_path'] . '.asc' => $prepared['detached_signature'],
        ], 'Set profile name for ' . $prepared['author_identity_id']);
    }

    /** @return array<string, string> token => identity */
    private function routes(string $db): array
    {
        return (new ReadModelConnection($db))->open()->query('SELECT username_token, identity_id FROM username_routes')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** @return array{canonical_record:string,detached_signature:string} */
    private function signedPost(string $home, string $identity, ?string $threadId): array
    {
        $time = gmdate('Y-m-d\TH:i:s\Z');
        $id = ($threadId === null ? 'thread-' : 'reply-') . gmdate('YmdHis') . '-' . bin2hex(random_bytes(16));
        $record = "Post-ID: {$id}\nCreated-At: {$time}\nBoard-Tags: general\n"
            . ($threadId === null ? '' : "Thread-ID: {$threadId}\nParent-ID: {$threadId}\n")
            . "Author-Identity-ID: {$identity}\n"
            . ($threadId === null ? "Subject: Name test\n" : '')
            . "\nHello\n";

        return ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', $home, $record)];
    }
}
