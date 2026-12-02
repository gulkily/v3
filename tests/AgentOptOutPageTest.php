<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

/** Agent opt-out through the application: marking posts #agent, hiding marked posts, the upfront choice. */
final class AgentOptOutPageTest
{
    private const FLAG = 'FORUM_AGENT_OPT_OUT_ENABLED';

    public function testAgentMarkNeedsTheFlag(): void
    {
        [$application] = $this->environment(false);
        $_COOKIE = ['identity_hint' => 'guest'];
        try {
            $response = $this->render($application, 'POST', '/api/apply_post_tag?post_id=reply-001&tag=agent');
            $page = $this->render($application, 'GET', '/threads/root-001');
        } finally {
            $_COOKIE = [];
        }
        assertStringContains('error=tag must be one of', $response);
        assertStringNotContains('data-tag="agent"', $page);
    }

    public function testApprovedMemberMarksAPostAndTheButtonGoesAway(): void
    {
        [$application, $repositoryRoot, $databasePath] = $this->environment(true);
        $_COOKIE = ['identity_hint' => 'guest'];
        try {
            $before = $this->render($application, 'GET', '/threads/root-001');
            $response = $this->render($application, 'POST', '/api/apply_post_tag?post_id=reply-001&tag=agent');
            $after = $this->render($application, 'GET', '/threads/root-001');
        } finally {
            $_COOKIE = [];
            putenv(self::FLAG);
        }
        assertStringContains('>Mark agent</button>', $before);
        assertStringContains('status=ok', $response);
        assertStringContains('wrote_record=yes', $response);
        $records = glob($repositoryRoot . '/records/post-reactions/*.txt') ?: [];
        assertSame(1, count($records));
        assertStringContains("Tags: agent\n", (string) file_get_contents($records[0]));
        $pdo = new PDO('sqlite:' . $databasePath);
        assertSame(1, (int) $pdo->query("SELECT agent_tagged FROM posts WHERE post_id = 'reply-001'")->fetchColumn());
        // The root still offers it; the marked reply no longer does.
        assertSame(1, substr_count($after, '>Mark agent</button>'));
    }

    public function testWritersAndTextRulesCarryTheMarkerOnlyWhileTheFlagIsOn(): void
    {
        $identityId = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $prepare = '/api/prepare_reply?thread_id=root-001&parent_id=root-001&body=Prepared%20reply&agent=yes&author_identity_id=' . rawurlencode($identityId);
        try {
            [$off] = $this->environment(false);
            $offRecord = json_decode($this->render($off, 'POST', $prepare), true, 512, JSON_THROW_ON_ERROR)['canonical_record'];
            $offRules = json_decode($this->render($off, 'GET', '/api/text_rules'), true, 512, JSON_THROW_ON_ERROR);
            [$on] = $this->environment(true);
            $onRecord = json_decode($this->render($on, 'POST', $prepare), true, 512, JSON_THROW_ON_ERROR)['canonical_record'];
            $human = json_decode($this->render($on, 'POST', str_replace('agent=yes', 'agent=no', $prepare)), true, 512, JSON_THROW_ON_ERROR)['canonical_record'];
            $onRules = json_decode($this->render($on, 'GET', '/api/text_rules'), true, 512, JSON_THROW_ON_ERROR);
            $guide = $this->render($on, 'GET', '/llms.txt');
        } finally {
            putenv(self::FLAG);
        }
        assertStringNotContains('Agent:', $offRecord);
        assertSame(false, isset($offRules['agent_marker']));
        assertStringContains("Body-Format: markdown\nAgent: yes\n\nPrepared reply\n", $onRecord);
        assertStringContains("Agent: no\n", $human);
        assertSame(true, $onRules['agent_marker']);
        assertStringContains('Put "Agent: yes" in each post you sign', $guide);
    }

    /** @return array{0: Application, 1: string, 2: string} */
    private function environment(bool $enabled): array
    {
        putenv($enabled ? self::FLAG . '=1' : self::FLAG . '=0');
        $repositoryRoot = sys_get_temp_dir() . '/agent-opt-out-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $source = __DIR__ . '/fixtures/parity_minimal_v1';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $target = $repositoryRoot . '/' . $iterator->getSubPathName();
            $item->isDir() ? mkdir($target, 0777, true) : copy($item->getPathname(), $target);
        }
        foreach (['git init -q', 'git config user.name "Agent opt-out"', 'git config user.email "agent-opt-out@example.invalid"', 'git add .', 'git commit -qm init'] as $command) {
            exec('cd ' . escapeshellarg($repositoryRoot) . ' && ' . $command . ' 2>&1', $output, $status);
            if ($status !== 0) {
                throw new RuntimeException('git failed: ' . implode("\n", $output));
            }
        }
        $databaseDirectory = sys_get_temp_dir() . '/agent-opt-out-db-' . bin2hex(random_bytes(6));
        mkdir($databaseDirectory, 0777, true);
        $artifactRoot = sys_get_temp_dir() . '/agent-opt-out-public-' . bin2hex(random_bytes(6));
        mkdir($artifactRoot, 0777, true);
        $databasePath = $databaseDirectory . '/read_model.sqlite3';

        return [new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot), $repositoryRoot, $databasePath];
    }

    private function render(Application $application, string $method, string $path): string
    {
        ob_start();
        $application->handle($method, $path);

        return (string) ob_get_clean();
    }
}
