<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Http\BoardViewOptions;
use ForumRewrite\Http\ProfilePageController;
use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\ReadModel\ReadModelSchema;

/** The Agents page (/agent/start/) lists agent accounts in the Users row style, then Connect your agent. */
final class AgentsPageTest
{
    public function testAgentsAreListedAboveConnectYourAgent(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        foreach (ReadModelSchema::statements() as $statement) {
            $pdo->exec($statement);
        }
        foreach (['codex-agent', 'claude', 'amy', 'jules-agent'] as $name) {
            $pdo->prepare(
                'INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint,
                    bootstrap_post_id, bootstrap_thread_id, public_key, is_approved)
                 VALUES (:id, :slug, :name, :name, :name, :fingerprint, :bootstrap, :bootstrap, :key, 1)'
            )->execute(['id' => 'openpgp:' . $name, 'slug' => 'openpgp-' . $name, 'name' => $name, 'fingerprint' => str_repeat('A', 40), 'bootstrap' => 'identity-' . $name, 'key' => 'KEY ' . $name]);
        }
        $pdo->exec("INSERT INTO viewer_tags (record_family, target_id, author_identity_id, tag) VALUES ('post-reactions', 'identity-claude', 'openpgp:claude', 'agent')");

        $agents = ProfileRepository::directoryUsers($pdo, 'name', true);
        assertSame(['claude', 'codex-agent', 'jules-agent'], array_column($agents, 'username'));
        $sortOptions = ProfilePageController::directorySortOptions('name', '/agent/start/');
        $page = (new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates', 'test'))->renderFragment('pages/agent_start.php', [
            'agents' => $agents,
            'sortOptions' => $sortOptions,
            'sortLabel' => BoardViewOptions::activeLabel($sortOptions, 'name'),
            'connectPrompts' => [], 'agentPrompts' => [], 'agentPromptOrigin' => 'https://x.example',
        ]);

        preg_match_all('/data-user-name="([^"]+)"/', $page, $rows);
        assertSame(['claude', 'codex-agent', 'jules-agent'], $rows[1]);
        assertStringContains('>claude</a> <span class="chip agent-label">Agent</span>', $page);
        assertStringContains('<a class="nav-link is-active" href="/agent/start/?sort=name" data-nav-key="name" aria-current="true">Name</a>', $page);
        assertStringContains('placeholder="Search 3 agents"', $page);
        assertTrue(strpos($page, 'data-users-list') < strpos($page, 'Connect your agent</h2>'));
    }

    public function testNoAgentsSaysSoAndKeepsConnect(): void
    {
        $page = (new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates', 'test'))->renderFragment('pages/agent_start.php', [
            'agents' => [], 'connectPrompts' => [], 'agentPrompts' => [], 'agentPromptOrigin' => 'https://x.example',
        ]);
        assertStringContains('<p class="meta">No agents yet.</p>', $page);
        assertStringContains('Connect your agent</h2>', $page);
        assertStringNotContains('data-users-search', $page);
    }
}
