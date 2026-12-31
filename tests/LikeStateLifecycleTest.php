<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\ReactionRecordParser;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ViewerTagLookup;
use ForumRewrite\Write\LocalWriteService;

require_once __DIR__ . '/SignedPostIdentityTest.php';

final class LikeStateLifecycleTest
{
    public function testCanonicalPolicyDuplicatesIncrementalRebuildAndRetraction(): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $keys = [];
        $oldFlag = getenv('FORUM_VERIFIED_ATTRIBUTION');
        putenv('FORUM_VERIFIED_ATTRIBUTION');
        $post = $_POST;
        $cookies = $_COOKIE;
        try {
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            foreach (['policy-claimed', 'policy-signed', 'policy-unapproved'] as $name) {
                $key = SignedPostIdentityTest::helper('createSigningKey', $name);
                $key['identity_id'] = $writer->linkIdentity(['public_key' => $key['public_key']])['identity_id'];
                if (count($keys) < 2) { SignedPostIdentityTest::helper('seedApprovedIdentity', $root, $key['identity_id']); }
                $keys[] = $key;
            }
            // Warm after approval; all subsequent writes use the existing updater/fallback paths.
            $app = new Application(dirname(__DIR__), $root, $db, $artifacts);
            SignedPostIdentityTest::helper('renderMethod', $app, 'GET', '/api/get_thread?thread_id=root-001');
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            $signedChange = function (string $prepare, string $finalize, array $input) use (&$writer, $keys, $root, $db): array {
                $identity = $keys[0]['identity_id'];
                $prepared = $writer->{$prepare}($input, $identity);
                $result = $writer->{$finalize}([
                    'prepare_token' => $prepared['prepare_token'], 'record_id' => $prepared['record_id'],
                    'record_path' => $prepared['record_path'], 'canonical_record' => $prepared['canonical_record'],
                    'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', $keys[0]['home'], $prepared['canonical_record']),
                ], $identity);
                // A moved cutoff is left to the worker's rebuild (write_path Stage 3): run it here.
                if ((new \ForumRewrite\ReadModel\ReadModelStaleMarker($db))->exists()) {
                    (new \ForumRewrite\TaskQueue\ReadModelRebuildTaskHandler($root, $db))(0);
                }

                return $result;
            };
            $signedChange('prepareAttributionCutoff', 'finalizePreparedAttributionCutoff', ['cutoff_at' => '2026-01-01T00:00']);
            $signedChange('prepareFeatureFlagChange', 'finalizePreparedFeatureFlagChange', ['key' => 'FORUM_VERIFIED_ATTRIBUTION', 'value' => 'true']);
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            $scopes = [['thread', 'root-001', 'thread-labels'], ['post', 'reply-001', 'post-reactions']];
            foreach ($scopes as [$kind, $target, $family]) {
                $method = $kind === 'thread' ? 'applyThreadTag' : 'applyPostTag';
                $field = $kind === 'thread' ? 'thread_id' : 'post_id';
                $writer->{$method}([$field => $target, 'tag' => 'like', 'author_identity_id' => $keys[0]['identity_id']]);
                $this->state($root, $db, $artifacts, $kind, $target, $keys[0]['identity_id'], true, false);
                // Signed approved contribution is counted under both policies.
                $id = ($kind === 'thread' ? 'thread-label' : 'post-reaction') . '-policy-signed';
                $record = ReactionRecordParser::build($kind, $id, gmdate('Y-m-d\TH:i:s\Z'), $target, ['like'], $keys[1]['identity_id']);
                $writer->{$method}([$field => $target, 'tag' => 'like', 'author_identity_id' => $keys[1]['identity_id'], 'canonical_record' => $record,
                    'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', $keys[1]['home'], $record)]);
                $this->state($root, $db, $artifacts, $kind, $target, $keys[1]['identity_id'], true, true);
                $unknown = $keys[2]['identity_id'];
                $writer->{$method}([$field => $target, 'tag' => 'like', 'author_identity_id' => $unknown]);
                $this->state($root, $db, $artifacts, $kind, $target, $unknown, true, false);
            }
            $this->assertScores($db, 1);
            $this->parity($root, $db, $artifacts, $scopes, $keys);
            $signedChange('prepareFeatureFlagChange', 'finalizePreparedFeatureFlagChange', ['key' => 'FORUM_VERIFIED_ATTRIBUTION', 'value' => 'false']);
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            foreach ($scopes as [$kind, $target]) {
                $this->state($root, $db, $artifacts, $kind, $target, $keys[0]['identity_id'], true, true);
            }
            $this->assertScores($db, 2);
            // Legacy duplicates collapse with unified records for the same identity/tag/target.
            foreach ($scopes as [$kind, $target, $family]) {
                $prefix = $kind === 'thread' ? 'thread-label' : 'post-reaction';
                $header = $kind === 'thread' ? 'Thread-ID' : 'Post-ID';
                $tags = $kind === 'thread' ? 'Labels' : 'Tags';
                file_put_contents($root . '/records/' . $family . '/' . $prefix . '-policy-duplicate.txt',
                    "Record-ID: $prefix-policy-duplicate\nCreated-At: 2026-12-01T00:00:00Z\n$header: $target\nOperation: add\n$tags: like\nAuthor-Identity-ID: " . $keys[0]['identity_id'] . "\n\n");
            }
            SignedPostIdentityTest::helper('runCommand', $root, 'git add records && git commit -qm "legacy duplicate fixtures"');
            $head = trim(SignedPostIdentityTest::helper('runCommand', $root, 'git rev-parse HEAD'));
            $updater = new \ForumRewrite\ReadModel\IncrementalReadModelUpdater($db, $root);
            $updater->applyThreadLabelWrite('root-001', $head);
            $updater->applyPostReactionWrite('reply-001', $head);
            $this->assertScores($db, 2);
            $this->parity($root, $db, $artifacts, $scopes, $keys);
            // Retracting one duplicate retains the other; retracting the signed actor leaves that like only.
            foreach ($scopes as [$kind, $target]) {
                $app = new Application(dirname(__DIR__), $root, $db, $artifacts);
                $id = ($kind === 'thread' ? 'thread-label' : 'post-reaction') . '-policy-duplicate';
                $prepared = SignedPostIdentityTest::helper('prepareTargetRetraction', $app, $keys[0]['identity_id'], $id);
                $result = SignedPostIdentityTest::helper('finalizeRetraction', $app, $prepared, $keys[0]['identity_id'], $keys[0]['home']);
                assertSame('complete', $result['retraction_status']);
                $this->state($root, $db, $artifacts, $kind, $target, $keys[0]['identity_id'], true, true);
                $id = ($kind === 'thread' ? 'thread-label' : 'post-reaction') . '-policy-signed';
                $prepared = SignedPostIdentityTest::helper('prepareTargetRetraction', $app, $keys[1]['identity_id'], $id);
                $result = SignedPostIdentityTest::helper('finalizeRetraction', $app, $prepared, $keys[1]['identity_id'], $keys[1]['home']);
                assertSame('complete', $result['retraction_status']);
                $this->state($root, $db, $artifacts, $kind, $target, $keys[1]['identity_id'], false, false);
            }
            $this->assertScores($db, 1);
            $this->parity($root, $db, $artifacts, $scopes, $keys);
            $signedChange('prepareFeatureFlagChange', 'finalizePreparedFeatureFlagChange', ['key' => 'FORUM_VERIFIED_ATTRIBUTION', 'value' => 'true']);
            foreach ($scopes as [$kind, $target]) {
                $this->state($root, $db, $artifacts, $kind, $target, $keys[0]['identity_id'], true, false);
                $this->state($root, $db, $artifacts, $kind, $target, $keys[1]['identity_id'], false, false);
            }
            $this->assertScores($db, 0);
            $this->parity($root, $db, $artifacts, $scopes, $keys);
        } finally {
            $_POST = $post;
            $_COOKIE = $cookies;
            $oldFlag === false ? putenv('FORUM_VERIFIED_ATTRIBUTION') : putenv('FORUM_VERIFIED_ATTRIBUTION=' . $oldFlag);
            foreach ($keys as $key) { \ForumRewrite\Security\GpgHomeCleaner::dispose($key['home']); }
            SignedPostIdentityTest::helper('deleteTree', $root);
        }
    }

    private function assertScores(string $db, int $score): void
    {
        $pdo = new PDO('sqlite:' . $db);
        assertSame($score, (int) $pdo->query("SELECT score_total FROM threads WHERE root_post_id='root-001'")->fetchColumn());
        assertSame($score, (int) $pdo->query("SELECT post_score_total FROM posts WHERE post_id='reply-001'")->fetchColumn());
    }

    private function state(string $root, string $db, string $artifacts, string $kind, string $target, string $identity, bool $recorded, bool $counted): string
    {
        $body = SignedPostIdentityTest::helper('renderMethod', new Application(dirname(__DIR__), $root, $db, $artifacts), 'GET',
            '/api/get_like_state?' . http_build_query(['identity_id' => $identity, 'target_kind' => $kind, 'target_id' => $target]));
        assertSame(200, http_response_code());
        assertStringContains('Recorded: ' . ($recorded ? 'yes' : 'no') . "\nCounted: " . ($counted ? 'yes' : 'no'), $body);
        return $body;
    }

    private function parity(string $root, string $db, string $artifacts, array $scopes, array $keys): void
    {
        $rebuilt = dirname($db) . '/like-state-parity.sqlite';
        (new ReadModelBuilder($root, $rebuilt, new CanonicalRecordRepository($root)))->rebuild();
        $a = new PDO('sqlite:' . $db);
        $b = new PDO('sqlite:' . $rebuilt);
        foreach ($scopes as [$kind, $target]) {
            foreach ($keys as $key) {
                $state = ViewerTagLookup::likeState($a, $kind, $target, $key['identity_id']);
                assertSame($state, ViewerTagLookup::likeState($b, $kind, $target, $key['identity_id']));
                assertSame($this->state($root, $db, $artifacts, $kind, $target, $key['identity_id'], $state['recorded'], $state['counted']),
                    $this->state($root, $rebuilt, $artifacts, $kind, $target, $key['identity_id'], $state['recorded'], $state['counted']));
                $bulk = $kind === 'thread' ? ViewerTagLookup::threadTags($b, [$target], 'like', $key['identity_id']) : ViewerTagLookup::postTags($b, [$target], 'like', $key['identity_id']);
                assertSame($state['recorded'], isset($bulk[$target]));
            }
        }
    }
}
