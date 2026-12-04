<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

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

    /** Every route that lists or shows posts leaves out marked posts for a reader who hides them. */
    public function testHidingReaderSeesNoMarkedPostOnAnyRoute(): void
    {
        [$application, $repositoryRoot] = $this->environment(true);
        $this->commitPosts($repositoryRoot, [
            'reply-agentx1' => "Post-ID: reply-agentx1\nCreated-At: 2026-06-01T00:00:01Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\nAgent: yes\n\nAgentreplyzz text.\n",
            'reply-humanx2' => "Post-ID: reply-humanx2\nCreated-At: 2026-06-01T00:00:02Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: reply-agentx1\n\nHumananswerzz text.\n",
            'thread-agentx3' => "Post-ID: thread-agentx3\nCreated-At: 2026-06-01T00:00:03Z\nBoard-Tags: general\nSubject: Agentthreadzz subject\nAgent: yes\n\nAgentthreadzz body.\n",
        ]);
        $routes = ['/', '/threads/', '/threads/root-001', '/recent/', '/tags/general', '/search?q=Agentthreadzz', '/search?q=Agentreplyzz', '/gallery/'];
        try {
            $shown = [];
            foreach ($routes as $route) {
                $shown[$route] = $this->render($application, 'GET', $route);
            }
            $_COOKIE = ['agent_view' => 'hide'];
            $hidden = [];
            foreach ($routes as $route) {
                $hidden[$route] = $this->render($application, 'GET', $route);
            }
            $agentThread = $this->render($application, 'GET', '/threads/thread-agentx3');
            $agentPost = $this->render($application, 'GET', '/posts/reply-agentx1');
        } finally {
            $_COOKIE = [];
            putenv(self::FLAG);
            \ForumRewrite\Support\AgentView::reset();
        }
        assertStringContains('Agentthreadzz subject', $shown['/']);
        assertStringContains('Agentthreadzz subject', $shown['/search?q=Agentthreadzz']);
        assertStringContains('Agentreplyzz text', $shown['/threads/root-001']);
        foreach ($hidden as $route => $html) {
            // Search pages echo the query, so look for the posts' own text.
            assertStringNotContains('Agentthreadzz subject', $html, $route);
            assertStringNotContains('Agentthreadzz body', $html, $route);
            assertStringNotContains('Agentreplyzz text', $html, $route);
            assertStringContains('data-role="agent-view-note"', $html, $route);
        }
        // The person's answer stays, moved up under the root, and the thread says what it left out.
        assertStringContains('Humananswerzz', $hidden['/threads/root-001']);
        assertStringContains('1 reply by agents hidden.', $hidden['/threads/root-001']);
        foreach ([$agentThread, $agentPost] as $page) {
            assertStringContains('Agent post hidden', $page);
            assertStringContains('/agent-view?set=show', $page);
            assertStringNotContains('Agentthreadzz body', $page);
            assertStringNotContains('Agentreplyzz', $page);
        }
    }

    public function testSwitchStoresTheChoiceAndReturnsOnlyToThisSite(): void
    {
        [$application] = $this->environment(true);
        try {
            $this->render($application, 'GET', '/agent-view?set=hide&return=' . rawurlencode('/threads/root-001'));
            $hiding = \ForumRewrite\Support\AgentView::hiding();
            $hidden = (string) ($_COOKIE['agent_view'] ?? '');
        } finally {
            $_COOKIE = [];
            putenv(self::FLAG);
            \ForumRewrite\Support\AgentView::reset();
        }
        assertSame('hide', $hidden);
        assertSame('/', \ForumRewrite\Support\AgentView::safeReturnPath('//evil.example/x'));
        assertSame('/', \ForumRewrite\Support\AgentView::safeReturnPath('https://evil.example/'));
        assertSame('/threads/root-001', \ForumRewrite\Support\AgentView::safeReturnPath('/threads/root-001'));
        // The rest of the same request already follows the new choice.
        assertSame(true, $hiding);
    }

    public function testTextApiAndOfflineSnapshotCarryTheMarks(): void
    {
        [$application, $repositoryRoot, $databasePath] = $this->environment(true);
        $this->commitPosts($repositoryRoot, [
            'reply-agentx1' => "Post-ID: reply-agentx1\nCreated-At: 2026-06-01T00:00:01Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\nAgent: yes\n\nAgentreplyzz text.\n",
            'thread-agentx3' => "Post-ID: thread-agentx3\nCreated-At: 2026-06-01T00:00:03Z\nBoard-Tags: general\nSubject: Agentthreadzz subject\nAgent: yes\n\nAgentthreadzz body.\n",
        ]);
        $snapshotPath = dirname($databasePath) . '/snapshot.sqlite3';
        try {
            $shownThread = $this->render($application, 'GET', '/api/get_thread?thread_id=root-001');
            $shownPost = $this->render($application, 'GET', '/api/get_post?post_id=reply-agentx1');
            (new \ForumRewrite\Offline\PublicOfflineSnapshotBuilder())->build($databasePath, $snapshotPath);
            $_COOKIE = ['agent_view' => 'hide'];
            $hiddenThread = $this->render($application, 'GET', '/api/get_thread?thread_id=root-001');
            $hiddenPost = $this->render($application, 'GET', '/api/get_post?post_id=reply-agentx1');
        } finally {
            $_COOKIE = [];
            putenv(self::FLAG);
            \ForumRewrite\Support\AgentView::reset();
        }
        assertStringContains('[reply-agentx1] (agent) Agentreplyzz text.', $shownThread);
        assertStringContains("Agent: marked\n", $shownPost);
        assertStringNotContains('Agentreplyzz', $hiddenThread);
        assertStringContains('Agent-Replies-Hidden: 1', $hiddenThread);
        assertStringContains('post hidden: marked as agent', $hiddenPost);
        $snapshot = new PDO('sqlite:' . $snapshotPath);
        $marked = $snapshot->query('SELECT post_id FROM agent_marked_posts ORDER BY post_id')->fetchAll(PDO::FETCH_COLUMN);
        assertSame(['reply-agentx1', 'thread-agentx3'], $marked);
        // The shared copy is never filtered: both posts are in it.
        assertSame('2', (string) $snapshot->query("SELECT COUNT(*) FROM posts WHERE post_id IN ('reply-agentx1', 'thread-agentx3')")->fetchColumn());
    }

    public function testQuestionUntilChosenAndTheDefaultAndInvitePresetApply(): void
    {
        [$application, $repositoryRoot] = $this->environment(true);
        $this->commitPosts($repositoryRoot, [
            'thread-agentx3' => "Post-ID: thread-agentx3\nCreated-At: 2026-06-01T00:00:03Z\nBoard-Tags: general\nSubject: Agentthreadzz subject\nAgent: yes\n\nAgentthreadzz body.\n",
        ]);
        try {
            $fresh = $this->render($application, 'GET', '/');
            $_COOKIE = ['agent_view' => 'show'];
            $chosen = $this->render($application, 'GET', '/');
            $_COOKIE = [];
            putenv('FORUM_AGENT_POSTS_HIDDEN_BY_DEFAULT=1');
            $defaultHidden = $this->render($application, 'GET', '/');
            $_COOKIE = ['agent_view' => 'show'];
            $overridden = $this->render($application, 'GET', '/');
            $_COOKIE = [];
            putenv('FORUM_AGENT_POSTS_HIDDEN_BY_DEFAULT');
            $this->render($application, 'GET', '/lobby/?agent_view=hide');
            $preset = (string) ($_COOKIE['agent_view'] ?? '');
            $_COOKIE = ['identity_hint' => 'guest'];
            \TestViewerSession::signIn('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954');
            $invites = $this->render($application, 'GET', '/invites/');
            \TestViewerSession::signedOut();
        } finally {
            $_COOKIE = [];
            putenv(self::FLAG);
            putenv('FORUM_AGENT_POSTS_HIDDEN_BY_DEFAULT');
            \ForumRewrite\Support\AgentView::reset();
        }
        assertStringContains('data-role="agent-view-question"', $fresh);
        assertStringContains('Agentthreadzz subject', $fresh);
        assertStringNotContains('data-role="agent-view-question"', $chosen);
        assertStringContains('data-role="agent-view-question"', $defaultHidden);
        assertStringNotContains('Agentthreadzz subject', $defaultHidden);
        assertStringContains('Agentthreadzz subject', $overridden);
        assertSame('hide', $preset);
        assertStringContains('data-invitation-issue-form', $invites);
        assertStringContains('data-role="invitation-agent-view"', $invites);
    }

    public function testNoRepliesDirectiveRefusesAgentRepliesOnly(): void
    {
        [$application, $repositoryRoot] = $this->environment(true);
        $this->commitPosts($repositoryRoot, [
            'thread-quietx4' => "Post-ID: thread-quietx4\nCreated-At: 2026-06-01T00:00:04Z\nBoard-Tags: general\nSubject: People only please\n\nAsking people.\n\nagents: no-replies\n",
        ]);
        $identityId = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $base = '/api/prepare_reply?thread_id=thread-quietx4&parent_id=thread-quietx4&body=Hi&author_identity_id=' . rawurlencode($identityId);
        try {
            $agent = json_decode($this->render($application, 'POST', $base . '&agent=yes'), true, 512, JSON_THROW_ON_ERROR);
            $human = json_decode($this->render($application, 'POST', $base . '&agent=no'), true, 512, JSON_THROW_ON_ERROR);
            $guestAgent = $this->render($application, 'POST', '/api/create_reply?thread_id=thread-quietx4&parent_id=thread-quietx4&body=Hi&agent=yes');
            $guestPerson = $this->render($application, 'POST', '/api/create_reply?thread_id=thread-quietx4&parent_id=thread-quietx4&body=Hello');
            $elsewhere = json_decode($this->render($application, 'POST', str_replace('thread-quietx4', 'root-001', $base) . '&agent=yes'), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            putenv(self::FLAG);
        }
        assertSame('error', $agent['status']);
        assertStringContains('no agent replies', $agent['error']);
        assertSame('ok', $human['status']);
        assertStringContains('no agent replies', $guestAgent);
        assertStringContains('status=ok', $guestPerson);
        assertSame('ok', $elsewhere['status']);
    }

    /** @param array<string, string> $posts */
    private function commitPosts(string $repositoryRoot, array $posts): void
    {
        foreach ($posts as $id => $text) {
            file_put_contents($repositoryRoot . '/records/posts/' . $id . '.txt', $text);
        }
        exec('cd ' . escapeshellarg($repositoryRoot) . ' && git add . && git commit -qm posts 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('git failed: ' . implode("\n", $output));
        }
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
