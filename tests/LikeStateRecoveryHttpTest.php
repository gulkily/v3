<?php

declare(strict_types=1);

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\ReactionRecordParser;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\Write\LocalWriteService;

require_once __DIR__ . '/SingleRequestHttpTest.php';

final class LikeStateRecoveryHttpTest
{
    private array $evidence = [];
    private string $repository;
    private string $database;

    public function testSignedLikeLostResponseExactRetryRetractionAndReadRecovery(): void
    {
        [$server, $repo, $db, $host] = SingleRequestHttpTest::server();
        $this->repository = $repo;
        $this->database = $db;
        $keys = [];
        try {
            foreach ([['thread', 'root-001', 'thread-labels'], ['post', 'reply-001', 'post-reactions']] as [$kind, $target, $family]) {
                $key = SignedPostIdentityTest::helper('createSigningKey', 'http-like-' . $kind);
                $writer = new LocalWriteService($repo, $db, $host . '/artifacts', new CanonicalRecordRepository($repo));
                $identity = $writer->linkIdentity(['public_key' => $key['public_key']])['identity_id'];
                $keys[] = $key;
                $query = http_build_query(['identity_id' => $identity, 'target_kind' => $kind, 'target_id' => $target]);
                $path = '/api/get_like_state?' . $query;
                $this->read($server, $path, false, false);
                $id = ($kind === 'thread' ? 'thread-label' : 'post-reaction') . '-http-recovery';
                $record = ReactionRecordParser::build($kind, $id, gmdate('Y-m-d\TH:i:s\Z'), $target, ['like'], $identity);
                $input = [($kind === 'thread' ? 'thread_id' : 'post_id') => $target, 'tag' => 'like', 'author_identity_id' => $identity,
                    'canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', $key['home'], $record)];
                $this->evidence[] = ['saved_write_sha256' => hash('sha256', http_build_query($input)), 'record_id' => $id];
                // Deliberately discard the application response: recovery must depend on a new GET.
                $this->request($server, '/api/apply_' . $kind . '_tag', 'POST', $input, $identity, discard: true);
                $this->read($server, $path, true, false);
                $head = trim(SignedPostIdentityTest::helper('runCommand', $repo, 'git rev-parse HEAD'));
                $score = $this->score($db, $kind, $target);
                $records = count(glob($repo . '/records/' . $family . '/*.txt'));
                [$headers, $body] = $this->request($server, '/api/apply_' . $kind . '_tag', 'POST', $input, $identity);
                if (!str_contains($headers[0], '200')) { throw new RuntimeException('Exact retry: ' . $headers[0] . ': ' . $body); }
                assertStringContains("wrote_record=no\n", $body);
                assertSame($head, trim(SignedPostIdentityTest::helper('runCommand', $repo, 'git rev-parse HEAD')));
                assertSame($score, $this->score($db, $kind, $target));
                assertSame($records, count(glob($repo . '/records/' . $family . '/*.txt')));
                assertSame(1, count(glob($repo . '/records/' . $family . '/' . $id . '.txt')));
                // Existing approval policy changes contribution, not recorded attribution.
                SignedPostIdentityTest::helper('seedApprovedIdentity', $repo, $identity);
                $this->read($server, $path, true, true);
                assertSame(1, $this->score($db, $kind, $target));
                (new ReadModelBuilder($repo, $db, new CanonicalRecordRepository($repo)))->rebuild();
                $this->read($server, $path, true, true);
                [$headers, $body] = $this->request($server, '/api/prepare_retraction', 'POST', ['actor_identity_id' => $identity, 'target_id' => $id], $identity);
                if (!str_contains($headers[0], '200')) { throw new RuntimeException('Retraction ' . $kind . ': ' . $headers[0] . ': ' . (json_decode($body, true)['error'] ?? 'unexpected response')); }
                $prepared = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                [$headers, $body] = $this->request($server, '/api/create_prepared_retraction', 'POST', [
                    'prepare_token' => $prepared['prepare_token'], 'target_id' => $prepared['target_id'], 'record_path' => $prepared['record_path'],
                    'actor_identity_id' => $identity, 'canonical_record' => $prepared['canonical_record'],
                    'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', $key['home'], $prepared['canonical_record']),
                ], $identity);
                if (!str_contains($headers[0], '200')) { throw new RuntimeException('Retraction ' . $kind . ': ' . $headers[0] . ': ' . (json_decode($body, true)['error'] ?? 'unexpected response')); }
                assertSame('complete', json_decode($body, true, 512, JSON_THROW_ON_ERROR)['retraction_status']);
                $this->read($server, $path, false, false);
                assertSame(0, $this->score($db, $kind, $target));
                (new ReadModelBuilder($repo, $db, new CanonicalRecordRepository($repo)))->rebuild();
                $this->read($server, $path, false, false);
                // A locked/unreadable projection must be unavailable, never a negative like answer.
                $lock = new PDO('sqlite:' . $db);
                $lock->exec('BEGIN EXCLUSIVE');
                try {
                    [$headers, $body] = $this->request($server, $path);
                    assertStringContains('503', $headers[0]);
                    assertStringNotContains('Recorded:', $body);
                    assertStringNotContains('Counted:', $body);
                    assertStringContains('cache-control: no-store', strtolower(implode("\n", $headers)));
                } finally { $lock->exec('ROLLBACK'); }
                $this->read($server, $path, false, false);
            }
            $evidencePath = getenv('V3_LIKE_STATE_HTTP_EVIDENCE');
            if (is_string($evidencePath) && $evidencePath !== '') {
                file_put_contents($evidencePath, json_encode($this->evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
            }
        } finally {
            $server->close();
            foreach ($keys as $key) { \ForumRewrite\Security\GpgHomeCleaner::dispose($key['home']); }
            foreach (['public', 'templates', 'docs', 'prompts'] as $name) { if (is_link($host . '/' . $name)) unlink($host . '/' . $name); }
            SignedPostIdentityTest::helper('deleteTree', $host);
            SignedPostIdentityTest::helper('deleteTree', $repo);
        }
    }

    private function score(string $db, string $kind, string $target): int
    {
        $pdo = new PDO('sqlite:' . $db);
        $stmt = $pdo->prepare($kind === 'thread' ? 'SELECT score_total FROM threads WHERE root_post_id=?' : 'SELECT post_score_total FROM posts WHERE post_id=?');
        $stmt->execute([$target]);
        return (int) $stmt->fetchColumn();
    }

    private function read(FrontendTestServer $server, string $path, bool $recorded, bool $counted): void
    {
        [$headers, $body] = $this->request($server, $path);
        if (str_contains($headers[0], '503') && str_contains($body, 'like state unavailable')) {
            assertStringNotContains('Recorded:', $body);
            assertStringNotContains('Counted:', $body);
            assertStringContains('cache-control: no-store', strtolower(implode("\n", $headers)));
            // Simulate the queued worker completing. Do not retry or regenerate the write.
            (new ReadModelBuilder($this->repository, $this->database, new CanonicalRecordRepository($this->repository)))->rebuild();
            $this->evidence[] = ['recovery' => 'Queued rebuild completed by test worker; retrying GET only.'];
            [$headers, $body] = $this->request($server, $path);
        }
        if (!str_contains($headers[0], '200')) { throw new RuntimeException($headers[0] . ' on ' . $path . ': ' . $body); }
        assertStringContains('Recorded: ' . ($recorded ? 'yes' : 'no') . "\nCounted: " . ($counted ? 'yes' : 'no'), $body);
        assertStringContains('cache-control: no-store', strtolower(implode("\n", $headers)));
    }

    /** @return array{array,string} */
    private function request(FrontendTestServer $server, string $path, string $method = 'GET', array $input = [], ?string $hint = null, bool $discard = false): array
    {
        $headers = "Content-Type: application/x-www-form-urlencoded\r\n" . ($hint === null ? '' : "Cookie: identity_hint=$hint\r\n");
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'header' => $headers, 'content' => $input === [] ? '' : http_build_query($input), 'timeout' => 40]]);
        $body = (string) file_get_contents($server->url . $path, false, $context);
        $safeBody = preg_replace('/("prepare_token"\s*:\s*")[^"]*(")/', '$1[redacted]$2', $body);
        $this->evidence[] = ['method' => $method, 'path' => $path, 'status' => $http_response_header[0], 'body' => $discard ? '(discarded without inspecting application response)' : $safeBody];
        return [$http_response_header, $discard ? '' : $body];
    }
}
