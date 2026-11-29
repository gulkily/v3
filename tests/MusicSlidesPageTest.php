<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

final class MusicSlidesPageTest
{
    public function testSetIsTheTracksSinceAnEasternDayOldestFirst(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            // Nov 20, 23:30 Eastern: the evening before the set's first day.
            $this->writePost($repositoryRoot, 'thread-music-thursday', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2026-11-21T04:30:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-first', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2026-11-21T05:30:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-second', "Subject: Lupe Fiasco - Sailing Flavor\n\nhttps://www.youtube.com/watch?v=mVslaF2r0Zk", '2026-11-24T18:00:00Z', 'general music');
            $this->writePost($repositoryRoot, 'thread-lecture', "Subject: Not music\n\nhttps://www.youtube.com/watch?v=CGeaFnDZPNY", '2026-11-23T00:00:00Z');
            $this->commit($repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

            $first = $this->markup($this->render($application, '/music/slides/?since=2026-11-21'));
            assertSame(200, http_response_code());
            assertStringContains('id="post-thread-music-first"', $first, 'The set opens on its oldest track.');
            assertStringContains('1 / 2', $first, 'Thursday night and the untagged video are not in the set.');
            assertStringContains('href="/music/slides/thread-music-second?since=2026-11-21"', $first, 'Next keeps the day in the address.');
            assertStringContains('value="2026-11-21"', $first, 'The date form shows the set\'s day.');
            assertStringContains('<title>Music slides', $first);

            $second = $this->markup($this->render($application, '/music/slides/thread-music-second?since=2026-11-21'));
            assertStringContains('2 / 2', $second);
            assertStringContains('href="/music/slides/thread-music-first?since=2026-11-21"', $second, 'Previous goes back.');
            assertStringContains('Next →</span>', $second, 'The last slide has no Next link.');
        });
    }

    public function testDefaultSetIsTheLastWeek(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-recent', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", gmdate('Y-m-d\TH:i:s\Z', time() - 2 * 86400), 'music');
            $this->writePost($repositoryRoot, 'thread-music-stale', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", gmdate('Y-m-d\TH:i:s\Z', time() - 10 * 86400), 'music');
            $this->commit($repositoryRoot);
            $page = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/music/slides/'));
            assertStringContains('id="post-thread-music-recent"', $page);
            assertStringContains('1 / 1', $page, 'A track from ten days ago is outside the default set.');
        });
    }

    public function testEmptySetAndUnreadableDateKeepTheDateForm(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $empty = $this->markup($this->render($application, '/music/slides/?since=2026-11-21'));
            assertSame(200, http_response_code());
            assertStringContains('No tracks since Nov 21', $empty);
            assertStringContains('name="since"', $empty);

            $bad = $this->markup($this->render($application, '/music/slides/?since=2026-02-30'));
            assertSame(400, http_response_code(), 'An impossible date is a client error.');
            assertStringContains('role="alert"', $bad);
            assertStringContains('<summary>Details</summary>', $bad, 'Details name the step and the value.');
            assertStringContains('Step: music slides since', $bad);
            assertStringContains('href="/music/slides/"', $bad, 'A way back to the default set.');
        });
    }

    public function testTrackOutsideTheSetRedirectsToItsStart(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-old', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2026-11-01T12:00:00Z', 'music');
            $this->commit($repositoryRoot);
            $redirect = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/music/slides/thread-music-old?since=2026-11-21');
            assertSame(303, http_response_code());
            assertStringContains('/music/slides/?since=2026-11-21', $redirect);
        });
    }

    public function testSlidesAreNotFoundWithoutTheSectionOrWithTheFlagOff(): void
    {
        foreach (['zenmemes', 'chouse', 'qdb'] as $site) {
            $this->withSite($site, function (string $repositoryRoot, string $databasePath) use ($site): void {
                $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/music/slides/');
                assertSame(404, http_response_code(), $site . ' has no Music slides');
            });
        }
        putenv('FORUM_MUSIC_SLIDES_ENABLED=false');
        try {
            $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
                $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/music/slides/');
                assertSame(404, http_response_code(), 'The flag turns the slides off.');
            });
        } finally {
            putenv('FORUM_MUSIC_SLIDES_ENABLED');
        }
    }

    private function withSite(string $site, callable $test): void
    {
        $old = getenv('FORUM_SITE_ID');
        putenv('FORUM_SITE_ID=' . $site);
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-music-slides-' . bin2hex(random_bytes(6)) . '/repo';
        try {
            mkdir($repositoryRoot, 0777, true);
            $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
            foreach (['git init', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"'] as $command) {
                $this->runCommand($repositoryRoot, $command);
            }
            $this->commit($repositoryRoot);
            $test($repositoryRoot, dirname($repositoryRoot) . '/read-model.sqlite3');
        } finally {
            $old === false ? putenv('FORUM_SITE_ID') : putenv('FORUM_SITE_ID=' . $old);
            exec('rm -rf ' . escapeshellarg(dirname($repositoryRoot)));
        }
    }

    private function writePost(string $repositoryRoot, string $postId, string $rest, string $createdAt, string $tags = 'general'): void
    {
        file_put_contents($repositoryRoot . '/records/posts/' . $postId . '.txt', "Post-ID: {$postId}\nCreated-At: {$createdAt}\nBoard-Tags: {$tags}\n{$rest}\n");
    }

    private function commit(string $repositoryRoot): void
    {
        $this->runCommand($repositoryRoot, 'git add .');
        $this->runCommand($repositoryRoot, 'git commit -q --allow-empty -m "Update test repository"');
    }

    /** The page without its inline critical CSS, which names every class. */
    private function markup(string $html): string
    {
        return (string) preg_replace('/<style data-role="critical-css">.*?<\/style>/s', '', $html);
    }

    private function render(Application $application, string $path): string
    {
        http_response_code(200);
        ob_start();
        $application->handle('GET', $path);

        return (string) ob_get_clean();
    }

    private function runCommand(string $cwd, string $command): void
    {
        exec('cd ' . escapeshellarg($cwd) . ' && ' . $command . ' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Command failed: ' . $command . "\n" . implode("\n", $output));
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
