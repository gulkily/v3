<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

final class MusicQueueTest
{
    public function testAddedListsPlayableSharesAndPlayNextMarksAfterTheTime(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-before', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2026-11-29T18:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-old', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2025-01-01T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-after', "Subject: Lupe Fiasco - Sailing Flavor\n\nhttps://www.youtube.com/watch?v=mVslaF2r0Zk", '2026-11-29T19:05:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-29T19:06:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-lecture', "Subject: Not music\n\nhttps://www.youtube.com/watch?v=CGeaFnDZPNY", '2025-01-01T00:00:00Z');
            $this->writeReply($repositoryRoot, 'reply-mark-old', 'thread-music-old', '#playnext', '2026-11-29T19:10:00Z');
            $this->writeReply($repositoryRoot, 'reply-mark-early', 'thread-music-before', '#playnext', '2026-11-29T18:30:00Z');
            $this->writeReply($repositoryRoot, 'reply-mark-words', 'thread-music-before', 'love this #playnext', '2026-11-29T19:11:00Z');
            $this->writeReply($repositoryRoot, 'reply-mark-lecture', 'thread-lecture', '#playnext', '2026-11-29T19:12:00Z');
            $this->commit($repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

            $text = $this->render($application, '/tracks/slides/added.txt?after=2026-11-29T19:00:00Z');
            assertSame(200, http_response_code());
            assertStringContains("Checked-At: ", $text);
            assertStringContains("Next-After: ", $text);
            preg_match_all('/^Thread-ID: (\S+)\nKind: (\S+)\nAdded-At: (\S+)\nHref: (\S+)$/m', $text, $items, PREG_SET_ORDER);
            assertSame([
                ['thread-music-after', 'share', '2026-11-29T19:05:00Z', '/tracks/slides/thread-music-after'],
                ['thread-music-old', 'playnext', '2026-11-29T19:10:00Z', '/tracks/slides/thread-music-old'],
            ], array_map(static fn (array $m): array => array_slice($m, 1), $items), 'A share and a bare #playnext after the time, oldest first; nothing before it, no text post, no mark with other words, no mark on a non-music thread.');
        });
    }

    public function testUnreadableTimeAndFlagsOff(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $bad = $this->render($application, '/tracks/slides/added.txt?after=yesterday');
            assertSame(400, http_response_code());
            assertStringContains("Error: ", $bad);
            assertStringContains("Detail: Step: music queue added", $bad);

            $slides = $this->render($application, '/tracks/slides/');
            assertStringContains('data-music-queue-src="/tracks/slides/added.txt"', $slides, 'The slides know where to check.');
            assertTrue(preg_match('/data-music-queue-opened-at="\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z"/', $slides) === 1, 'The server time the queue starts from.');
        });
        putenv('FORUM_MUSIC_QUEUE_ENABLED=false');
        try {
            $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
                $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
                $this->render($application, '/tracks/slides/added.txt?after=2026-11-29T19:00:00Z');
                assertSame(404, http_response_code(), 'The flag turns the check off.');
                assertStringNotContains('data-music-queue', $this->render($application, '/tracks/slides/'), 'No checks from the slides.');
            });
        } finally {
            putenv('FORUM_MUSIC_QUEUE_ENABLED');
        }
        $this->withSite('zenmemes', function (string $repositoryRoot, string $databasePath): void {
            $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/slides/added.txt?after=2026-11-29T19:00:00Z');
            assertSame(404, http_response_code(), 'No Music page, no queue.');
        });
    }

    private function writeReply(string $repositoryRoot, string $postId, string $threadId, string $body, string $createdAt): void
    {
        file_put_contents($repositoryRoot . '/records/posts/' . $postId . '.txt', "Post-ID: {$postId}\nCreated-At: {$createdAt}\nBoard-Tags: general\nThread-ID: {$threadId}\nParent-ID: {$threadId}\n\n{$body}\n");
    }

    private function withSite(string $site, callable $test): void
    {
        $old = getenv('FORUM_SITE_ID');
        putenv('FORUM_SITE_ID=' . $site);
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-music-queue-' . bin2hex(random_bytes(6)) . '/repo';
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
