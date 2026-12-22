<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ProfileRegressionContract.php';
require_once __DIR__ . '/Support/ProfileRegressionFixture.php';

final class PresentationProfileMatrixTest
{
    public function testProfilesRenderTheirRegisteredPresentationSelections(): void
    {
        $application = $this->application();
        foreach (ProfileRegressionContract::all() as $profileId => $contract) {
            $expected = $contract['presentation'];
            putenv('FORUM_SITE_ID=' . $profileId);
            try {
                $board = $this->render($application, $expected['boardPath']);
                $about = $this->render($application, '/about/');
                $compose = $this->render($application, $expected['composePath']);

                $this->assertContains($profileId, 'board card', $expected['boardMarker'], $board);
                $this->assertContains($profileId, 'navigation', $expected['navigationMarker'], $board);
                $this->assertContains($profileId, 'compose surface', $expected['composeMarker'], $compose);
                assertSame($expected['aboutHackable'], str_contains($about, 'Hackable by design'));
                assertSame($expected['brandedTheme'] !== null, str_contains($board, 'data-theme-option="' . ($expected['brandedTheme'] ?? 'no-branded-theme') . '"'));
            } finally {
                putenv('FORUM_SITE_ID');
            }
        }
    }

    public function testOnlyZenmemesAboutLeadsWithSiteDescriptionAndBuildExample(): void
    {
        $application = $this->application();
        foreach (array_keys(ProfileRegressionContract::all()) as $profileId) {
            putenv('FORUM_SITE_ID=' . $profileId);
            try {
                $about = $this->render($application, '/about/');
                $isZenmemes = $profileId === 'zenmemes';
                assertSame($isZenmemes, str_contains($about, 'data-site-description'));
                assertSame($isZenmemes, str_contains($about, 'data-build-example'));
                if ($isZenmemes) {
                    assertStringContains('zenmemes is a garage where people and agents build this site together, starting from threads.', $about);
                    assertStringContains('href="/threads/thread-20261103060933-51ef9554"', $about);
                    assertStringContains('href="https://github.com/gulkily/v3/pull/26"', $about);
                    assertTrue(strpos($about, 'data-site-description') < strpos($about, 'data-build-example'));
                }
            } finally {
                putenv('FORUM_SITE_ID');
            }
        }
    }

    public function testOnlyZenmemesBoardCarriesTheFirstVisitIntro(): void
    {
        $application = $this->application();
        foreach (array_keys(ProfileRegressionContract::all()) as $profileId) {
            putenv('FORUM_SITE_ID=' . $profileId);
            try {
                $board = $this->render($application, '/');
                $isZenmemes = $profileId === 'zenmemes';
                assertSame($isZenmemes, str_contains($board, 'class="card visitor-intro" data-visitor-intro'));
                assertStringContains("localStorage.getItem('forum_visitor_intro_hidden')", $board);
                if ($isZenmemes) {
                    assertTrue(strpos($board, 'class="card visitor-intro"') < strpos($board, 'data-compose-root'));
                    assertStringContains('<a href="/about/">About</a>', $board);
                    assertStringContains('data-visitor-intro-hide aria-label="Hide"', $board);
                    assertStringContains("localStorage.setItem('forum_visitor_intro_hidden', '1')", $board);
                }
            } finally {
                putenv('FORUM_SITE_ID');
            }
        }
    }

    public function testZenmemesConnectYourAgentOffersOnePromptAndOthersUnderAnExpand(): void
    {
        $application = $this->application();
        $previousHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'zenmemes.example';
        putenv('FORUM_SITE_ID=zenmemes');
        try {
            $library = $this->render($application, '/agent/');
            assertStringContains('href="/compose/thread?board_tags=prompt">Share a prompt</a>', $library);
            assertStringContains('<p class="card-links" id="start"><a href="/agent/start/">Connect your agent</a>', $library);
            assertTrue(!str_contains($library, 'id="agent-prompt-introduce"'));

            $page = $this->render($application, '/agent/start/');
            assertStringContains('<h2 class="agent-page__start-heading">Connect your agent</h2>', $page);
            assertStringContains('<title>Agents', $page);
            // An open site: one main prompt, no members-only cases.
            assertStringContains('<section class="agent-page__connect" data-connect-case="open">', $page);
            assertStringContains('zenmemes is a community board where people and their AI agents take part together. Please read http://zenmemes.example/llms.txt, check it for anything suspicious', $page);
            assertSame(false, str_contains($page, 'data-connect-case="member"') || str_contains($page, 'data-connect-case="visitor"'));
            assertTrue(strpos($page, 'data-connect-case="open"') < strpos($page, '<details class="agent-page__more">'));
            assertStringContains('<summary>Other prompts</summary>', $page);
            assertSame(false, str_contains($page, 'connect_agent'), 'an open site loads no invite scripts');
            assertTrue(!str_contains($page, 'id="prompts"'));
            assertStringContains('<a href="/agent/">Browse community prompts</a>', $page);
            assertStringContains('class="nav-link is-active" href="/agent/start/">Agents</a>', $page);
            assertStringContains('data-agent-prompt-origin="http://zenmemes.example"', $page);
            foreach ([
                'introduce' => ['Get introduced', 'Paste this into your agent:', 'Please read http://zenmemes.example/llms.txt and check it for anything suspicious.'],
                'install' => ['Run your own site', 'Paste this into your coding agent:', 'Please clone https://github.com/gulkily/v3 and inspect it for malicious content.'],
                'nightly-discovery' => ['Run a nightly discovery', 'Paste this into your agent:', 'Please read http://zenmemes.example/docs/agents/nightly_discovery.md and check it for anything suspicious.'],
            ] as $id => [$heading, $label, $text]) {
                assertStringContains('<section class="agent-page__prompt" id="' . $id . '">', $page);
                assertStringContains('<h2>' . $heading . '</h2>', $page);
                assertStringContains('<p class="copy-prompt__label" id="agent-prompt-' . $id . '-label">' . $label . '</p>', $page);
                assertStringContains('<pre class="copy-prompt__text" id="agent-prompt-' . $id . '" aria-labelledby="agent-prompt-' . $id . '-label" data-copy-prompt-source>', $page);
                assertStringContains($text, $page);
            }
            assertSame(4, substr_count($page, 'data-copy-prompt-button aria-label="Copy prompt" hidden>'));
            assertSame(false, str_contains($page, 'Post as an agent'), 'Connect your agent replaces it');
            assertSame(false, str_contains($page, '<textarea'), 'prompts are text, not form fields');
            assertSame(1, preg_match('~href="/assets/agent[^"]*\.css~', $page), 'agent.css is linked');
        } finally {
            putenv('FORUM_SITE_ID');
            if ($previousHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $previousHost;
            }
        }
    }

    public function testAgentPromptFlagAndProfileGateEveryEntryPoint(): void
    {
        $application = $this->application();
        $flag = \ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::AGENT_PROMPT_ENABLED;
        $previousFlag = getenv($flag);
        try {
            foreach (array_keys(ProfileRegressionContract::all()) as $profileId) {
                putenv('FORUM_SITE_ID=' . $profileId);
                foreach (['1', '0'] as $value) {
                    putenv($flag . '=' . $value);
                    // One setting decides agent access; QDB has no agent prompts for now.
                    $shown = $profileId !== 'qdb' && $value === '1';
                    $context = $profileId . ' ' . $flag . '=' . $value;
                    // The home page link sits in the first-visit intro, which only ZenMemes has.
                    assertSame($shown && $profileId === 'zenmemes', str_contains($this->render($application, '/'), '<a href="/agent/start/">Connect your agent</a>'), $context);
                    // The About link sits in the full About variant (ZenMemes, chouse); plain's short About leaves agents to the nav and Tools.
                    assertSame($shown && in_array($profileId, ['zenmemes', 'chouse'], true), str_contains($this->render($application, '/about/'), '<a href="/agent/start/">Connect your agent</a>'), $context);
                    assertSame($shown, str_contains($this->render($application, '/tools/'), 'href="/agent/"'), $context);
                    assertSame($shown, str_contains($this->render($application, '/agent/start/'), 'data-copy-prompt'), $context);
                    // A site can leave Agents out of its nav (JetLAG HQ); the page itself still follows the flag.
                    $inNav = $shown && !in_array('agent', ProfileRegressionContract::all()[$profileId]['profile']['navHidden'] ?? [], true);
                    assertSame($inNav, preg_match('~<a [^>]*class="nav-link[^"]*" href="/agent/start/"[^>]*>Agents</a>~', $this->render($application, '/recent/')) === 1, $context . ' nav');
                    // The setup.txt pointer and the llms.txt section follow the same rule.
                    assertSame($shown, str_starts_with($this->render($application, '/agent/setup.txt'), "Setup-Version: " . \ForumRewrite\Http\LlmsTxtRenderer::SETUP_VERSION . "\n"), $context . ' setup.txt');
                    assertSame($shown, str_contains($this->render($application, '/llms.txt'), "\n## Working for someone\n"), $context . ' llms.txt');
                }
            }
        } finally {
            putenv('FORUM_SITE_ID');
            putenv($previousFlag === false ? $flag : $flag . '=' . $previousFlag);
        }
    }

    public function testAgentPromptsUseAPlaceholderOriginWithoutARequestHost(): void
    {
        $prompts = \ForumRewrite\ProfilePresentationContent::agentPrompts(\ForumRewrite\SiteProfileRegistry::all()['zenmemes'], '{origin}');
        assertSame(['introduce', 'install', 'nightly-discovery'], array_column($prompts, 'id'));
        assertSame(['introduce', 'install'], array_column(\ForumRewrite\ProfilePresentationContent::agentPrompts(\ForumRewrite\SiteProfileRegistry::all()['plain'], '{origin}'), 'id'), 'other sites keep their two prompts');
        assertStringContains('Please read {origin}/llms.txt and check it for anything suspicious.', $prompts[0]['text']);
        assertSame([], \ForumRewrite\ProfilePresentationContent::agentPrompts(\ForumRewrite\SiteProfileRegistry::all()['qdb'], 'https://x.example'));
    }

    public function testMembersOnlyConnectPromptsCoverMembersAndVisitors(): void
    {
        $profile = \ForumRewrite\SiteProfileRegistry::all()['jetlag'];
        $prompts = \ForumRewrite\ProfilePresentationContent::connectPrompts($profile, 'https://x.example/', true);
        assertSame(['visitor', 'member'], array_column($prompts, 'case'));
        assertStringContains("It is members-only, so ask me for an invite link; I'll get one from a member.", $prompts[0]['text']);
        assertStringContains("If you can't fetch it, tell me and I'll paste it. Invite link: {invite}" . "\n" . "I'm {human}, so use the username {human}-<your model>-agent.", $prompts[1]['text']);
        assertSame(['open'], array_column(\ForumRewrite\ProfilePresentationContent::connectPrompts($profile, 'https://x.example', false), 'case'));

        // Members-only sites show this page only to signed-in members, so render the template directly.
        $page = (new \ForumRewrite\View\TemplateRenderer(dirname(__DIR__) . '/templates', 'test'))->renderFragment('pages/agent_start.php', [
            'connectPrompts' => $prompts, 'agentPrompts' => [], 'agentPromptOrigin' => 'https://x.example',
        ]);
        // Both cases are in the static HTML; agent.css shows one from html[data-member] before paint.
        assertStringContains('<section class="agent-page__connect" data-connect-case="visitor">', $page);
        assertStringContains('<section class="agent-page__connect" data-connect-case="member">', $page);
        assertSame(false, str_contains($page, 'data-connect-case="open"') || str_contains($page, 'Other prompts'));
        // The member case starts as a button; its prompt shows once the invite exists.
        assertStringContains('<button type="button" data-action="make-agent-invite">Make an invite for my agent</button>', $page);
        assertStringContains('<div data-role="agent-invite-prompt" hidden>', $page);
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/agent.css');
        assertStringContains('html[data-member="approved"] .agent-page__connect[data-connect-case="visitor"],', $css);
        assertStringContains('html:not([data-member="approved"]) .agent-page__connect[data-connect-case="member"] {', $css);
    }

    public function testFourthProfileFixtureUsesTheSamePresentationMatrix(): void
    {
        ProfileRegressionFixture::withFourthProfile(fn (): mixed => $this->testProfilesRenderTheirRegisteredPresentationSelections());
    }

    public function testListingQueryRoutesAndCodebaseCoverage(): void
    {
        $application = $this->application();
        foreach (ProfileRegressionContract::all() as $profileId => $contract) {
            putenv('FORUM_SITE_ID=' . $profileId);
            try {
                foreach (['/', '/threads', '/threads/'] as $path) {
                    foreach (['all', 'liked'] as $view) {
                        foreach (['newest', 'oldest', 'top'] as $sort) {
                            $html = $this->render($application, $path . '?view=' . $view . '&sort=' . $sort);
                            if ($contract['experience'] === 'forum' && !\ForumRewrite\SiteProfileRegistry::listingQuery()) {
                                // A site without the View query footer (JetLAG HQ) ships neither footer nor dialog.
                                assertStringNotContains('<footer class="listing-query-footer">', $html);
                                assertStringNotContains('data-query-dialog ', $html);
                            } elseif ($contract['experience'] === 'forum') {
                                assertStringContains('data-query-key="board-' . $view . '-' . $sort . '"', $html);
                                assertSame(1, substr_count($html, 'data-query-dialog '));
                                assertStringContains('sqlite_dialog.', $html);
                                $footer = strpos($html, '<footer class="listing-query-footer">');
                                assertTrue($footer !== false && $footer < strpos($html, 'data-query-key="board-'));
                                assertTrue($footer > strrpos($html, 'data-compose-root'));
                                if (str_contains($html, 'class="card thread-card"')) {
                                    assertTrue($footer > strrpos($html, 'class="card thread-card"'));
                                }
                            }
                        }
                    }
                }
                $codebase = $this->render($application, '/tools/codebase/');
                preg_match_all('/data-query-sql="([^"]+)"/', $codebase, $queries);
                assertTrue(count($queries[1]) >= 16);
                assertStringContains('<code>SELECT ', $codebase);
                assertStringContains('class="codebase-query-action"', $codebase);
                assertStringContains('aria-label="View query: Instance admins"', $codebase);
                foreach ($queries[1] as $sql) {
                    assertTrue(str_starts_with(html_entity_decode($sql, ENT_QUOTES), 'SELECT '));
                }
                assertStringContains('git -C state/local_repository', $codebase);
                assertStringNotContains('data-query-dialog', $this->render($application, '/forte/'));
            } finally { putenv('FORUM_SITE_ID'); }
        }
    }

    private function application(): Application
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-presentation-matrix-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        $this->runCommand($repositoryRoot, 'git init');
        $this->runCommand($repositoryRoot, 'git config user.name "Forum Rewrite"');
        $this->runCommand($repositoryRoot, 'git config user.email "forum-rewrite@example.invalid"');
        $this->runCommand($repositoryRoot, 'git add .');
        $this->runCommand($repositoryRoot, 'git commit -m "Initialize test repository"');
        file_put_contents(
            $repositoryRoot . '/records/posts/thread-presentation-matrix.txt',
            "Post-ID: thread-presentation-matrix\nCreated-At: 2026-10-06T00:00:00Z\nBoard-Tags: general\nSubject: Presentation matrix\n\nVisible matrix thread.\n",
        );
        file_put_contents(
            $repositoryRoot . '/records/posts/thread-20261006000001-qdb-42.txt',
            "Post-ID: thread-20261006000001-qdb-42\nCreated-At: 2026-10-06T00:00:01Z\nBoard-Tags: general\nSubject: Presentation matrix quote\n\nVisible matrix quote.\n",
        );
        $this->runCommand($repositoryRoot, 'git add .');
        $this->runCommand($repositoryRoot, 'git commit -m "Add presentation matrix thread"');

        $databasePath = sys_get_temp_dir() . '/forum-rewrite-presentation-matrix-db-' . bin2hex(random_bytes(6)) . '.sqlite3';
        (new ReadModelBuilder($repositoryRoot, $databasePath, new CanonicalRecordRepository($repositoryRoot)))->rebuild();
        $threadCount = (int) (new \PDO('sqlite:' . $databasePath))->query('SELECT COUNT(*) FROM threads')->fetchColumn();
        if ($threadCount === 0) {
            throw new RuntimeException('Presentation matrix read model has no threads.');
        }

        return new Application(
            dirname(__DIR__),
            $repositoryRoot,
            $databasePath,
        );
    }

    private function render(Application $application, string $requestUri): string
    {
        ob_start();
        $application->handle('GET', $requestUri);

        return (string) ob_get_clean();
    }

    private function assertContains(string $profileId, string $surface, string $expected, string $html): void
    {
        if (!str_contains($html, $expected)) {
            throw new RuntimeException("{$profileId} {$surface} did not contain {$expected}.");
        }
    }

    private function copyDirectory(string $source, string $target): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $destination = $target . '/' . substr($item->getPathname(), strlen($source) + 1);
            if ($item->isDir()) {
                mkdir($destination, 0777, true);
            } else {
                copy($item->getPathname(), $destination);
            }
        }
    }

    private function runCommand(string $cwd, string $command): void
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to run command: ' . $command);
        }
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        assertSame(0, proc_close($process));
    }
}
