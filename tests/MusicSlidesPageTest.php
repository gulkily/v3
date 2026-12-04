<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

final class MusicSlidesPageTest
{
    public function testQueueIsEveryPlayableTrackNewestSharedFirst(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-oldest', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2025-01-05T12:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-middle', "Subject: Deante' Hitchcock - I Done Changed A Lot\n\nhttps://open.spotify.com/album/3LVR5at2HIWpbqFfV7Zzdj", '2026-11-21T05:30:00Z', 'general music');
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-23T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-newest', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2026-11-24T18:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-lecture', "Subject: Not music\n\nhttps://www.youtube.com/watch?v=CGeaFnDZPNY", '2026-11-25T00:00:00Z');
            // A reply to the oldest track: activity, not a share; the queue keeps share order.
            file_put_contents($repositoryRoot . '/records/posts/reply-oldest.txt', "Post-ID: reply-oldest\nCreated-At: 2026-11-26T00:00:00Z\nBoard-Tags: general\nThread-ID: thread-music-oldest\nParent-ID: thread-music-oldest\n\nStill great.\n");
            $this->commit($repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

            $first = $this->markup($this->render($application, '/tracks/slides/'));
            assertSame(200, http_response_code());
            assertStringContains('id="post-thread-music-newest"', $first, 'The queue opens on the newest share.');
            assertStringContains('1 / 3', $first, 'The text-only post and the untagged video are not in the queue; a 2025 track is.');
            assertStringContains('href="/tracks/slides/thread-music-middle"', $first, 'Next goes to the next older track.');
            assertStringNotContains('name="since"', $first, 'No date to pick.');
            assertStringContains('<title>Music slides', $first);

            $last = $this->markup($this->render($application, '/tracks/slides/thread-music-oldest'));
            assertStringContains('3 / 3', $last, 'Back as far as the first share.');
            assertStringContains('href="/tracks/slides/thread-music-middle"', $last, 'Previous goes newer.');
            assertStringContains('Next →</span>', $last, 'The oldest track has no Next link.');

            $old = $this->markup($this->render($application, '/tracks/slides/?since=2026-11-21'));
            assertSame(200, http_response_code(), 'An address from the dated version still opens.');
            assertStringContains('id="post-thread-music-newest"', $old);
        });
    }

    public function testEmptyQueue(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-23T00:00:00Z', 'music');
            $this->commit($repositoryRoot);
            $page = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/slides/'));
            assertSame(200, http_response_code());
            assertStringContains('No tracks yet', $page, 'A text-only post does not make a slide.');
        });
    }

    public function testTrackOutsideTheQueueRedirectsToItsStart(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-23T00:00:00Z', 'music');
            $this->commit($repositoryRoot);
            $redirect = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/slides/thread-music-text');
            assertSame(303, http_response_code(), 'A post without a player has no slide.');
            assertStringContains('/tracks/slides/', $redirect);
        });
    }

    public function testSlidesAreNotFoundWithoutTheSectionOrWithTheFlagOff(): void
    {
        foreach (['zenmemes', 'chouse', 'qdb'] as $site) {
            $this->withSite($site, function (string $repositoryRoot, string $databasePath) use ($site): void {
                $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/slides/');
                assertSame(404, http_response_code(), $site . ' has no Music slides');
            });
        }
        putenv('FORUM_MUSIC_SLIDES_ENABLED=false');
        try {
            $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
                $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/slides/');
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
