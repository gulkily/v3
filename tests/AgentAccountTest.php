<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\ReadModel\AgentAccount;
use ForumRewrite\ReadModel\ReadModelSchema;

/**
 * An account is an agent by name ("agent" as a hyphen-separated word) or by an
 * `#agent` tag on its bootstrap post, written by the key itself or an approved,
 * unretired member (docs/concepts/agent_account.md).
 */
final class AgentAccountTest
{
    public function testUsernameRuleNeedsAgentAsAWholeWord(): void
    {
        foreach (['codex-agent', 'claude-ilya-agent', 'agent', 'agent-smith', 'Grok-Agent'] as $name) {
            assertTrue(AgentAccount::usernameMatches($name), $name);
        }
        foreach (['agentsmith', 'reagent', 'claude', 'agent_x', 'agents'] as $name) {
            assertSame(false, AgentAccount::usernameMatches($name), $name);
        }
    }

    public function testSqlMatchesNamesAndCountedBootstrapTags(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        foreach (ReadModelSchema::statements() as $statement) {
            $pdo->exec($statement);
        }
        $this->addProfile($pdo, 'openpgp:member', 'member', 1);
        $this->addProfile($pdo, 'openpgp:retired', 'retired', 1, '2026-12-01T00:00:00+00:00');
        $this->addProfile($pdo, 'openpgp:newcomer', 'newcomer', 0);
        foreach (['codex-agent', 'agentsmith', 'claude', 'chatgpt', 'grok', 'manus', 'plain'] as $name) {
            $this->addProfile($pdo, 'openpgp:' . $name, $name, 1);
        }
        // claude tags itself; chatgpt is tagged by an approved member.
        $this->tag($pdo, 'claude', 'openpgp:claude');
        $this->tag($pdo, 'chatgpt', 'openpgp:member');
        // Neither a retired member's nor a newcomer's tag counts, nor another tag.
        $this->tag($pdo, 'grok', 'openpgp:retired');
        $this->tag($pdo, 'manus', 'openpgp:newcomer');
        $this->tag($pdo, 'plain', 'openpgp:member', 'like');

        $agents = $pdo->query('SELECT username_token FROM profiles WHERE ' . AgentAccount::sql('profiles.username_token') . ' ORDER BY username_token')
            ->fetchAll(\PDO::FETCH_COLUMN);
        assertSame(['chatgpt', 'claude', 'codex-agent'], $agents);

        // Retracting the tag drops its record, and the mark goes with it.
        $pdo->exec("DELETE FROM viewer_tags WHERE target_id = 'identity-claude'");
        $agents = $pdo->query('SELECT username_token FROM profiles WHERE ' . AgentAccount::sql('profiles.username_token') . ' ORDER BY username_token')
            ->fetchAll(\PDO::FETCH_COLUMN);
        assertSame(['chatgpt', 'codex-agent'], $agents);
    }

    public function testAgentTagIsAcceptedOnlyOnABootstrapPostAndMarksTheAccount(): void
    {
        $identity = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $base = sys_get_temp_dir() . '/forum-rewrite-agent-account-' . bin2hex(random_bytes(6));
        $root = $base . '/repo';
        $database = $base . '/db/read.sqlite3';
        mkdir($base . '/db', 0777, true);
        mkdir($base . '/public', 0777, true);
        try {
            exec('cp -R ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root));
            exec('cd ' . escapeshellarg($root) . ' && git init -q && git config user.name t && git config user.email t@example.invalid && git add . && git commit -qm init 2>&1');
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $database, new \ForumRewrite\Canonical\CanonicalRecordRepository($root)))->rebuild();
            $writer = new \ForumRewrite\Write\LocalWriteService($root, $database, $base . '/public', new \ForumRewrite\Canonical\CanonicalRecordRepository($root));
            $pdo = new \PDO('sqlite:' . $database);
            $isAgent = static fn (): array => $pdo->query('SELECT username_token FROM profiles WHERE ' . AgentAccount::sql('profiles.username_token'))->fetchAll(\PDO::FETCH_COLUMN);
            assertSame([], $isAgent());

            // root-001 is the fixture key's account bootstrap post; reply-001 is an ordinary reply.
            $refused = null;
            try {
                $writer->applyPostTag(['post_id' => 'reply-001', 'tag' => 'agent', 'author_identity_id' => $identity]);
            } catch (\RuntimeException $error) {
                $refused = $error->getMessage();
            }
            assertTrue($refused !== null && str_contains($refused, 'tag must be one of'));

            assertSame('yes', $writer->applyPostTag(['post_id' => 'root-001', 'tag' => '#Agent', 'author_identity_id' => $identity])['wrote_record']);
            assertSame(1, count($isAgent()));
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $database, new \ForumRewrite\Canonical\CanonicalRecordRepository($root)))->rebuild();
            $pdo = new \PDO('sqlite:' . $database);
            assertSame(1, count($pdo->query('SELECT username_token FROM profiles WHERE ' . AgentAccount::sql('profiles.username_token'))->fetchAll(\PDO::FETCH_COLUMN)));
        } finally {
            exec('rm -rf ' . escapeshellarg($base));
        }
    }

    private function tag(\PDO $pdo, string $username, string $authorIdentityId, string $tag = 'agent'): void
    {
        $pdo->prepare("INSERT INTO viewer_tags (record_family, target_id, author_identity_id, tag) VALUES ('post-reactions', :target, :author, :tag)")
            ->execute(['target' => 'identity-' . $username, 'author' => $authorIdentityId, 'tag' => $tag]);
    }

    private function addProfile(\PDO $pdo, string $identityId, string $username, int $approved, ?string $retiredAt = null): void
    {
        $pdo->prepare(
            'INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint,
                bootstrap_post_id, bootstrap_thread_id, public_key, is_approved, retired_at)
             VALUES (:identity_id, :slug, :username, :username, :username, :fingerprint, :bootstrap, :thread, :key, :approved, :retired_at)'
        )->execute([
            'identity_id' => $identityId,
            'slug' => 'openpgp-' . $username,
            'username' => $username,
            'fingerprint' => str_repeat('A', 40),
            'bootstrap' => 'identity-' . $username,
            'thread' => 'thread-' . $username,
            'key' => 'PUBLIC KEY ' . $username,
            'approved' => $approved,
            'retired_at' => $retiredAt,
        ]);
    }
}
