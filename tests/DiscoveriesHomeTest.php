<?php
declare(strict_types=1);

use ForumRewrite\Application;

/**
 * The discoveries home page at a bare /: shown only on a site that chooses it, with the
 * flag on and a discovery to show; every other case is the board as before.
 */
final class DiscoveriesHomeTest
{
    public function testTheNewestDiscoveryLeadsTheHomePage(): void
    {
        $this->withSite('zenmemes', true, function (Application $application): void {
            $home = $this->markup($this->render($application, '/'));

            assertStringContains('class="stack discoveries"', $home);
            assertSame(1, preg_match('#<article class="card discovery-lead">(.*?)</article>#s', $home, $lead));
            assertStringContains('href="/threads/discovery-fresh"', $lead[1]);
            assertStringContains('Retries per post fell from 9.1 to 1.0.', $lead[1]);
            assertStringContains('Proof: 12 runs before, 12 after.', $lead[1]);
            assertStringNotContains('No new discovery yet', $home);
            // The earlier discovery is a board row; ordinary threads and a guest's tag are not on the page.
            assertSame(1, preg_match('#Earlier discoveries</h2>\s*<div class="thread-rows">(.*?)</section>#s', $home, $earlier));
            assertStringContains('href="/threads/discovery-older"', $earlier[1]);
            assertStringNotContains('href="/threads/guest-discovery"', $home);
            assertStringNotContains('href="/threads/root-001"', $home);
            assertStringContains('href="/tags/discovery">All discoveries</a>', $home);
            assertStringContains('href="/threads/">Board</a>', $home);
            // No composer or board controls on the discoveries page.
            assertStringNotContains('board-thread-composer', $home);
        });
    }

    public function testSuggestAQuestionOpensTheComposerWithTheTagAndChoices(): void
    {
        $this->withSite('zenmemes', true, function (Application $application): void {
            $home = $this->markup($this->render($application, '/'));
            assertSame(1, preg_match('#href="(/compose/thread\?[^"]+)">Suggest a question</a>#', $home, $link));
            $composer = $this->markup($this->render($application, html_entity_decode($link[1])));
            assertStringContains('value="nextdiscovery"', $composer);
            assertSame(1, preg_match('#<textarea[^>]*name="body"[^>]*>([^<]*)</textarea>#', $composer, $body));
            assertStringContains("Who it helps: \n\nA. \nB. \nC. ", html_entity_decode($body[1]));
        });
    }

    public function testTheBoardStaysAtThreadsAndAChosenViewOrSort(): void
    {
        $this->withSite('zenmemes', true, function (Application $application): void {
            foreach (['/threads/', '/?sort=newest', '/?view=all'] as $path) {
                $page = $this->markup($this->render($application, $path));
                assertStringNotContains('class="stack discoveries"', $page, $path);
                assertStringContains('href="/threads/root-001"', $page, $path);
            }
        });
    }

    public function testFlagOffOrAnotherSiteKeepsTheBoardAtHome(): void
    {
        $this->withSite('zenmemes', false, function (Application $application): void {
            $home = $this->markup($this->render($application, '/'));
            assertStringNotContains('class="stack discoveries"', $home);
            assertStringContains('href="/threads/root-001"', $home);
        });
        $this->withSite('plain', true, function (Application $application): void {
            $home = $this->markup($this->render($application, '/'));
            assertStringNotContains('class="stack discoveries"', $home);
            assertStringContains('href="/threads/root-001"', $home);
        });
    }

    public function testAQuietDayShowsNoLeadAndNoDiscoveriesShowsTheBoard(): void
    {
        $this->withSite('zenmemes', true, function (Application $application, string $databasePath): void {
            $pdo = new PDO('sqlite:' . $databasePath);
            $pdo->exec("UPDATE threads SET root_post_created_at = '2026-01-02T00:00:00Z' WHERE root_post_id = 'discovery-fresh'");
            $pdo = null;
            $quiet = $this->markup($this->render($application, '/'));
            assertStringContains('No new discovery yet today.', $quiet);
            assertStringNotContains('discovery-lead', $quiet);
            assertStringContains('href="/threads/discovery-fresh"', $quiet);

            $pdo = new PDO('sqlite:' . $databasePath);
            $pdo->exec("UPDATE posts SET author_identity_id = NULL, attribution_counted = 0 WHERE post_id LIKE 'discovery-%'");
            $pdo = null;
            $empty = $this->markup($this->render($application, '/'));
            assertStringNotContains('class="stack discoveries"', $empty);
            assertStringContains('href="/threads/root-001"', $empty);
        });
    }

    public function testAnErrorPickingDiscoveriesFallsBackToTheBoard(): void
    {
        $this->withSite('zenmemes', true, function (Application $application): void {
            $routeServices = (new ReflectionMethod(Application::class, 'routeServices'))->invoke($application);
            $failing = new \ForumRewrite\Http\DiscoveriesPageController(
                $routeServices,
                static fn (): DateTimeImmutable => throw new RuntimeException('clock broke'),
            );
            $logged = ini_get('error_log');
            ini_set('error_log', '/dev/null');
            try {
                assertSame(null, $failing->render(), 'An error means no discoveries page, so / shows the board.');
            } finally {
                ini_set('error_log', (string) $logged);
            }
        });
    }

    public function testOpeningTextDropsARepeatedTitleAndStopsNearTheLimit(): void
    {
        $text = \ForumRewrite\Http\DiscoveriesPageController::openingText([
            'subject' => 'A finding',
            'root_post_body' => "A finding\n\nFirst paragraph.\n\nProof: logs.\n\n" . str_repeat('x', 700),
            'root_post_body_format' => null,
        ]);
        assertSame(['First paragraph.', 'Proof: logs.'], $text);
    }

    public function testMarkdownOpeningTextStopsBeforeTablesAndCode(): void
    {
        $opening = static fn (string $body): array => \ForumRewrite\Http\DiscoveriesPageController::openingText([
            'subject' => 'A finding',
            'root_post_body' => $body,
            'root_post_body_format' => 'markdown',
        ]);
        assertSame(['I fetched five threads.'], $opening("A finding\n\nI fetched five threads.\n\n| A | B |\n|---|---:|\n| 1 | 2 |\n\nAfter the table."));
        assertSame(['To count it:'], $opening("To count it:\n\n```\ngit log\n```\n\nAfter the code."));
        assertSame(['1,556 of 1,681.'], $opening("1,556 of 1,681.\n\nTo count it yourself:\n\n```\ngit log\n```"));
        assertSame(['Indented next:'], $opening("Indented next:\n\n    git log\n\nAfter the code."));
        assertSame([], $opening("| A | B |\n|---|---|\n| 1 | 2 |\n\nAfter the table."));
        assertSame(['Plain | pipes stay.', '```not a fence in plain text'], \ForumRewrite\Http\DiscoveriesPageController::openingText([
            'subject' => '',
            'root_post_body' => "Plain | pipes stay.\n\n```not a fence in plain text",
            'root_post_body_format' => null,
        ]));
    }

    /** @param callable(Application, string): void $test */
    private function withSite(string $siteId, bool $flag, callable $test): void
    {
        [$repositoryRoot, $databasePath] = $this->createTempEnvironment();
        putenv('FORUM_SITE_ID=' . $siteId);
        putenv('FORUM_DISCOVERIES_HOME_ENABLED=' . ($flag ? '1' : '0'));
        try {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $this->render($application, '/threads/');
            // Model an approved member's signed posts without changing the production approval rules.
            $pdo = new PDO('sqlite:' . $databasePath);
            $pdo->exec("INSERT INTO profiles (identity_id,profile_slug,username,username_token,fallback_label,signer_fingerprint,bootstrap_post_id,bootstrap_thread_id,public_key,is_approved,was_approved) VALUES ('id-finder','finder','finder','finder','finder','fp','b','b','k',1,1)");
            $pdo->exec("UPDATE posts SET author_identity_id = 'id-finder', attribution_counted = 1 WHERE post_id LIKE 'discovery-%'");
            $pdo = null;
            $test($application, $databasePath);
        } finally {
            putenv('FORUM_SITE_ID');
            putenv('FORUM_DISCOVERIES_HOME_ENABLED');
        }
    }

    /** @return array{string, string} */
    private function createTempEnvironment(): array
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-discoveries-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        $fresh = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
        $this->writePost($repositoryRoot, 'discovery-fresh', "Subject: Agents stop retrying when the busy page names its wait\n\nRetries per post fell from 9.1 to 1.0.\n\nProof: 12 runs before, 12 after.", $fresh, 'discovery');
        $this->writePost($repositoryRoot, 'discovery-older', "Subject: Plain-text pages cost agents fewer tokens\n\nA third of the tokens.", '2026-06-02T00:00:00Z', 'discovery');
        $this->writePost($repositoryRoot, 'guest-discovery', "Subject: A guest's claim\n\nUnsigned.", gmdate('Y-m-d\TH:i:s\Z', time() - 60), 'discovery');
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-discoveries-db-' . bin2hex(random_bytes(6)) . '.sqlite3';
        foreach (['git init', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"', 'git add .', 'git commit -m "Initialize test repository"'] as $command) {
            $this->runCommand($repositoryRoot, $command);
        }

        return [$repositoryRoot, $databasePath];
    }

    private function writePost(string $repositoryRoot, string $postId, string $rest, string $createdAt, string $tags): void
    {
        file_put_contents($repositoryRoot . '/records/posts/' . $postId . '.txt', "Post-ID: {$postId}\nCreated-At: {$createdAt}\nBoard-Tags: {$tags}\n{$rest}\n");
    }

    /** The page without its inline critical CSS, which names every class. */
    private function markup(string $html): string
    {
        return (string) preg_replace('/<style data-role="critical-css">.*?<\/style>/s', '', $html);
    }

    private function render(Application $application, string $path): string
    {
        ob_start();
        $parts = parse_url($path);
        $_GET = [];
        parse_str((string) ($parts['query'] ?? ''), $_GET);
        $application->handle('GET', $path);

        return (string) ob_get_clean();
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
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Command failed: ' . $command);
        }
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $targetPath = $destination . '/' . $iterator->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0777, true);
                }
                continue;
            }
            copy($item->getPathname(), $targetPath);
        }
    }
}
