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
            $result = (new IncrementalReadModelUpdater($s['db'], $s['root']))->applyProfileName($identity, $commit);
            assertSame($name, $result['username']);
            if ($name === 'alpha-renamed') {
                assertSame('alpha', $result['previous_username']);
                assertSame(1, count($result['approvee_slugs']), 'bravo was approved by alpha');
                assertSame(true, count($result['thread_ids']) >= 2, 'its bootstrap and its thread');
            }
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
