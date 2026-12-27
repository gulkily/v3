<?php

declare(strict_types=1);

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;

require_once __DIR__ . '/Support/FrontendTestServer.php';
require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

final class LikeStateHttpTest
{
    public function testPublicReadThroughHostWithoutIdentityHintOrSession(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        $server = null;
        try {
            $database = $fixture->root . '/model.sqlite';
            foreach (['public', 'templates', 'docs', 'prompts'] as $name) {
                symlink(dirname(__DIR__) . '/' . $name, $fixture->root . '/' . $name);
            }
            file_put_contents($fixture->root . '/unused.php', '<?php return [];');
            (new ReadModelBuilder($fixture->repository, $database, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            $identity = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
            $pdo = new PDO('sqlite:' . $database);
            $stmt = $pdo->prepare("INSERT INTO viewer_tags(record_family,target_id,author_identity_id,tag,eligible) VALUES ('thread-labels','root-001',?,'like',1)");
            $stmt->execute([$identity]);
            $router = '<?php ini_set("display_errors","0"); require ' . var_export(dirname(__DIR__) . '/autoload.php', true)
                . '; (new ForumRewrite\\Host\\FrontController(' . var_export($fixture->root, true) . ',' . var_export($fixture->repository, true) . ',' . var_export($database, true) . ',' . var_export($fixture->root . '/static', true) . '))->handle($_SERVER["REQUEST_METHOD"],$_SERVER["REQUEST_URI"],$_COOKIE);';
            $server = new FrontendTestServer($router, environment: [
                'FORUM_SECRETS_PATH' => $fixture->root . '/unused.php',
                'FORUM_STATIC_HTML_ROOT' => $fixture->root . '/static',
                'FORUM_PUBLIC_ARTIFACT_ROOT' => $fixture->root . '/artifacts',
                'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
                'FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED' => 'false',
            ]);
            $query = ['identity_id' => $identity, 'target_kind' => 'thread', 'target_id' => 'root-001'];
            [$headers, $body] = $this->request($server, $query);
            assertStringContains('200', $headers[0]);
            assertStringContains("Recorded: yes\nCounted: yes", $body);
            assertStringContains('cache-control: no-store', strtolower(implode("\n", $headers)));
            assertStringContains('content-type: text/plain', strtolower(implode("\n", $headers)));
            assertStringNotContains('set-cookie:', strtolower(implode("\n", $headers)));
            foreach (['root-001', 'reply-001'] as $post) {
                [$headers, $body] = $this->request($server, array_replace($query, ['target_kind' => 'post', 'target_id' => $post]));
                assertStringContains('200', $headers[0]);
                assertStringContains("Target-Kind: post\nTarget-ID: $post", $body);
                assertStringContains("Recorded: no\nCounted: no", $body);
            }
            [$headers, $body] = $this->request($server, array_replace($query, ['identity_id' => 'openpgp:' . str_repeat('c', 40)]));
            assertStringContains('200', $headers[0]);
            assertStringContains("Recorded: no\nCounted: no", $body);
            [$headers, $body] = $this->request($server, $query, 'POST');
            assertStringContains('405', $headers[0]);
            assertSame(true, in_array('Allow: GET', $headers, true), implode(' | ', $headers));
            assertStringNotContains('Recorded:', $body);
        } finally {
            $server?->close();
            foreach (['public', 'templates', 'docs', 'prompts'] as $name) {
                if (is_link($fixture->root . '/' . $name)) { unlink($fixture->root . '/' . $name); }
            }
            $fixture->remove();
        }
    }

    /** @return array{array,string} */
    private function request(FrontendTestServer $server, array $query, string $method = 'GET'): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 30]]);
        $body = file_get_contents($server->url . '/api/get_like_state?' . http_build_query($query), false, $context);
        return [$http_response_header, (string) $body];
    }
}
