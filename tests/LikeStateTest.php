<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ViewerTagLookup;

require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

final class LikeStateTest
{
    private const IDENTITY = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testBoundedLookupDoesNotReuseBulkCache(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE metadata (key TEXT PRIMARY KEY, value TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE viewer_tags (record_family TEXT, target_id TEXT, author_identity_id TEXT, tag TEXT, eligible INTEGER, PRIMARY KEY(record_family,target_id,author_identity_id,tag))');
        assertSame(['recorded' => false, 'counted' => false], ViewerTagLookup::likeState($pdo, 'thread', 'root', self::IDENTITY));
        $stmt = $pdo->prepare("INSERT INTO viewer_tags (record_family,target_id,author_identity_id,tag,eligible) VALUES ('thread-labels','root',?,'like',0)");
        $stmt->execute([self::IDENTITY]);
        assertSame(['recorded' => true, 'counted' => false], ViewerTagLookup::likeState($pdo, 'thread', 'root', self::IDENTITY));
        $pdo->exec('UPDATE viewer_tags SET eligible = 1');
        assertSame(['recorded' => true, 'counted' => true], ViewerTagLookup::likeState($pdo, 'thread', 'root', self::IDENTITY));
        $plan = $pdo->query("EXPLAIN QUERY PLAN SELECT eligible FROM viewer_tags WHERE record_family='thread-labels' AND target_id='root' AND author_identity_id='id' AND tag='like'")->fetchAll(PDO::FETCH_ASSOC);
        assertStringContains('SEARCH', implode(' ', array_column($plan, 'detail')));
        assertStringContains('INDEX', implode(' ', array_column($plan, 'detail')));
        $pdo->exec('DELETE FROM viewer_tags');
        assertSame(['recorded' => false, 'counted' => false], ViewerTagLookup::likeState($pdo, 'thread', 'root', self::IDENTITY));
    }

    public function testThreadReadValidationAndDiscovery(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $database = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($fixture->repository, $database, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            [$status, $body] = $this->read($fixture, $database);
            assertSame(200, $status);
            assertStringContains("Recorded: no\nCounted: no\n", $body);
            $pdo = new PDO('sqlite:' . $database);
            $stmt = $pdo->prepare("INSERT INTO viewer_tags(record_family,target_id,author_identity_id,tag,eligible) VALUES ('thread-labels','root-001',?,'like',1)");
            $stmt->execute([self::IDENTITY]);
            [$status, $body] = $this->read($fixture, $database);
            assertSame(200, $status);
            assertStringContains("Recorded: yes\nCounted: yes\n", $body);
            foreach ([['identity_id' => strtoupper(self::IDENTITY)], ['identity_id' => ['bad']], ['target_kind' => ['thread']], ['target_kind' => 'bad'], ['target_id' => ['bad']], ['target_id' => ''], ['target_id' => "x\ny"], ['target_id' => str_repeat('a', 257)]] as $bad) {
                assertSame(400, $this->read($fixture, $database, $bad)[0]);
            }
            assertSame(404, $this->read($fixture, $database, ['target_id' => 'missing'])[0]);
            assertSame(405, $this->read($fixture, $database, [], 'POST')[0]);
            ob_start();
            (new Application(dirname(__DIR__), $fixture->repository, $database))->handle('GET', '/api/');
            assertStringContains('/api/get_like_state', (string) ob_get_clean());
        } finally {
            $fixture->remove();
        }
    }

    public function testKnownBehindHeadIsUnavailableWithoutChangingGlobalReads(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $database = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($fixture->repository, $database, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            $fixture->git('commit', '--allow-empty', '-qm', 'advance canonical state');
            [$status, $body] = $this->read($fixture, $database, [], 'GET', false);
            assertSame(503, $status);
            assertStringNotContains('Recorded:', $body);
            ob_start();
            (new Application(dirname(__DIR__), $fixture->repository, $database, requireCurrentReadModel: false))->handle('GET', '/api/get_thread?thread_id=root-001');
            assertStringContains('Thread-ID: root-001', (string) ob_get_clean());
        } finally {
            $fixture->remove();
        }
    }

    public function testPostAndThreadScopesRemainSeparateAndUnavailableTargetsDoNotLeak(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $database = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($fixture->repository, $database, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            $pdo = new PDO('sqlite:' . $database);
            $stmt = $pdo->prepare("INSERT INTO viewer_tags(record_family,target_id,author_identity_id,tag,eligible) VALUES (?,?,?,?,?)");
            $stmt->execute(['thread-labels', 'root-001', self::IDENTITY, 'like', 1]);
            $stmt->execute(['post-reactions', 'reply-001', self::IDENTITY, 'like', 0]);
            assertStringContains("Recorded: yes\nCounted: yes", $this->read($fixture, $database)[1]);
            assertStringContains("Recorded: no\nCounted: no", $this->read($fixture, $database, ['target_kind' => 'post'])[1]);
            assertStringContains("Recorded: yes\nCounted: no", $this->read($fixture, $database, ['target_kind' => 'post', 'target_id' => 'reply-001'])[1]);
            assertSame(404, $this->read($fixture, $database, ['target_id' => 'reply-001'])[0]);
            assertStringContains("Recorded: no\nCounted: no", $this->read($fixture, $database, ['identity_id' => 'openpgp:' . str_repeat('c', 40)])[1]);
            foreach (['post', 'thread'] as $kind) {
                [$status, $body] = $this->read($fixture, $database, ['target_kind' => $kind, 'target_id' => 'missing']);
                assertSame(404, $status);
                assertStringNotContains('Recorded:', $body);
            }
            $pdo->exec("UPDATE posts SET is_hidden=1 WHERE post_id='root-001'");
            foreach (['post', 'thread'] as $kind) {
                assertSame(404, $this->read($fixture, $database, ['target_kind' => $kind])[0]);
            }
            $pdo->exec("UPDATE posts SET is_hidden=0, retracted_at='2026-12-26T00:00:00Z' WHERE post_id='root-001'");
            foreach (['post', 'thread'] as $kind) {
                [$status, $body] = $this->read($fixture, $database, ['target_kind' => $kind]);
                assertSame(404, $status);
                assertStringNotContains('Counted:', $body);
            }
        } finally {
            $fixture->remove();
        }
    }

    /** @return array{int,string} */
    private function read(RebuildHistoryFixture $fixture, string $database, array $replace = [], string $method = 'GET', bool $current = true): array
    {
        $query = array_replace(['identity_id' => self::IDENTITY, 'target_kind' => 'thread', 'target_id' => 'root-001'], $replace);
        ob_start();
        try {
            (new Application(dirname(__DIR__), $fixture->repository, $database, requireCurrentReadModel: $current))->handle($method, '/api/get_like_state?' . http_build_query($query));
            return [http_response_code(), (string) ob_get_contents()];
        } finally {
            ob_end_clean();
        }
    }
}
