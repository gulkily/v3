<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

final class MusicPageTest
{
    public function testMusicPageListsTheMusicTagOnASiteWithTheSection(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-old', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2026-07-01T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-new', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2026-07-02T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-hashtag', "Subject: Lupe Fiasco - Sailing Flavor\n\nhttps://www.youtube.com/watch?v=mVslaF2r0Zk", '2026-07-03T00:00:00Z', 'general music');
            $this->writePost($repositoryRoot, 'thread-lecture', "Subject: Where Do Minds Come From?\n\nhttps://www.youtube.com/watch?v=CGeaFnDZPNY", '2026-07-04T00:00:00Z');
            $this->commit($repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);

            $page = $this->markup($this->render($application, '/tracks/'));
            $tag = $this->markup($this->render($application, '/tags/music'));
            preg_match_all('#id="post-(thread-[a-z-]+)"#', $page, $listed);
            preg_match_all('#id="post-(thread-[a-z-]+)"#', $tag, $tagged);
            assertSame(['thread-music-hashtag', 'thread-music-new', 'thread-music-old'], $listed[1], 'Threads carrying the music tag, newest first, alongside other tags.');
            assertSame($tagged[1], $listed[1], 'The Music page lists exactly what /tags/music lists.');
            assertStringNotContains('Where Do Minds Come From?', $page, 'An untagged video stays off the page.');
            assertStringContains('<title>Music', $page);
            assertStringContains('No tracks on this page', $this->markup($this->render($application, '/tracks/?page=2')));
        });
    }

    public function testEachRowPlaysItsFirstLinkWithoutRepeatingIt(): void
    {
        putenv('FORUM_MEDIA_EMBEDS_ENABLED=true');
        putenv('FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED=true');
        try {
            $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
                $this->writePost($repositoryRoot, 'thread-music-note', "Subject: Deante' Hitchcock - I Done Changed A Lot\n\nhttps://open.spotify.com/album/3LVR5at2HIWpbqFfV7Zzdj\nthe whole album", '2026-07-01T00:00:00Z', 'music');
                $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-07-02T00:00:00Z', 'music');
                $this->commit($repositoryRoot);
                $page = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/'));
                $note = substr($page, strpos($page, 'id="post-thread-music-note"'));
                $text = substr($page, strpos($page, 'id="post-thread-music-text"'), strpos($page, 'id="post-thread-music-note"') - strpos($page, 'id="post-thread-music-text"'));
                assertStringContains('<div class="thread-row__player">', $note);
                assertStringContains('data-provider="spotify"', $note);
                assertStringContains('<details', $note, 'The player starts collapsed.');
                assertStringNotContains('thread-row__excerpt', substr($note, 0, strpos($note, '</article>')), 'The row does not repeat the played link as its excerpt.');
                assertStringNotContains('thread-row__player', $text, 'A track without a recognized link shows no player.');
                assertStringContains('Tell us.', $text);
            });
        } finally {
            putenv('FORUM_MEDIA_EMBEDS_ENABLED');
            putenv('FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED');
        }
    }

    public function testRowsLeaveOutTheReplyCountAndThePoster(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-talked', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2026-07-01T00:00:00Z', 'music');
            file_put_contents($repositoryRoot . '/records/posts/reply-music-talked.txt', "Post-ID: reply-music-talked\nCreated-At: 2026-07-02T00:00:00Z\nBoard-Tags: general\nThread-ID: thread-music-talked\nParent-ID: thread-music-talked\n\nGreat track.\n");
            $this->commit($repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $row = $this->row($this->markup($this->render($application, '/tracks/')), 'thread-music-talked');
            $boardRow = $this->row($this->markup($this->render($application, '/threads/')), 'thread-music-talked');
            assertStringContains('1 reply', $boardRow, 'The Board still counts replies.');
            assertStringContains('guest', $boardRow, 'The Board still names the poster.');
            assertStringNotContains('thread-row__count', $row, 'No reply count on a Music row.');
            assertStringNotContains('guest', $row, 'No poster on a Music row.');
            assertStringContains('<time datetime="2026-07-01T00:00:00Z"', $row, 'The date stays.');
        });
    }

    private function row(string $page, string $postId): string
    {
        $start = strpos($page, 'id="post-' . $postId . '"');
        assertTrue($start !== false, 'Row for ' . $postId);

        return substr($page, (int) $start, (int) strpos($page, '</article>', (int) $start) - (int) $start);
    }

    public function testPlayAllLinksEveryPlayableTrackAsSlides(): void
    {
        // Each case writes its posts before the first render, so it never depends on a read-model refresh.
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-23T00:00:00Z', 'music');
            $this->commit($repositoryRoot);
            assertStringNotContains('music-listen', $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/')), 'No link without a playable track.');
        });
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-23T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-recent', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2026-11-24T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-old', "Subject: DC3 - SEEK\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2025-03-01T00:00:00Z', 'music');
            $this->commit($repositoryRoot);
            $page = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/'));
            assertStringContains('<a class="music-listen" href="/tracks/slides/"', $page);
            assertStringContains('<strong>Play all</strong> <span class="meta">2 tracks</span>', $page, 'Counts every playable track, old ones included, and not the text post.');

            putenv('FORUM_MUSIC_SLIDES_ENABLED=false');
            try {
                $off = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/'));
                assertStringNotContains('music-listen', $off, 'The flag hides the link.');
            } finally {
                putenv('FORUM_MUSIC_SLIDES_ENABLED');
            }
        });
    }

    public function testQueuePlaysThisFortnightsUploadsFirstThenEverythingNewestFirst(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $ago = static fn (int $days): string => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400);
            $audio = static fn (string $hash): string => \ForumRewrite\Audio\AudioReference::line(['sha256' => str_repeat($hash, 64), 'type' => 'm4a', 'bytes' => 7261, 'milliseconds' => 2000, 'title' => '']);
            $this->writePost($repositoryRoot, 'thread-link-new', "Subject: New link\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", $ago(1), 'music');
            $this->writePost($repositoryRoot, 'thread-upload-fresh', "Subject: Fresh verse\n\nFrom Friday\n" . $audio('a'), $ago(3), 'music');
            $this->writePost($repositoryRoot, 'thread-upload-older', "Subject: Older verse\n\nFrom last month\n" . $audio('b'), $ago(30), 'music');
            $this->writePost($repositoryRoot, 'thread-link-old', "Subject: Old link\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", $ago(60), 'music');
            $this->writePost($repositoryRoot, 'thread-text', "Subject: Just talk\n\nNo track here.", $ago(2), 'music');
            $this->commit($repositoryRoot);

            putenv('FORUM_AUDIO_CONTENT_ENABLED=true');
            try {
                $order = [];
                $path = '/tracks/slides/';
                while ($path !== null && count($order) < 10) {
                    $slide = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), $path);
                    preg_match('#<article class="music-slide" id="post-([^"]+)"#', $slide, $m);
                    $order[] = $m[1] ?? '?';
                    $path = preg_match('#rel="next" href="([^"]+)"#', $slide, $next) === 1 ? html_entity_decode($next[1]) : null;
                    if ($m[1] === 'thread-upload-fresh') {
                        assertStringContains('data-post-audio', $slide, 'An upload slide plays its recording.');
                    }
                }
                assertSame(['thread-upload-fresh', 'thread-link-new', 'thread-upload-older', 'thread-link-old'], $order);

                $page = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/'));
                assertStringContains('<strong>Play all</strong> <span class="meta">4 tracks</span>', $page);
                assertStringContains('data-post-audio data-audio-reference="' . str_repeat('a', 64) . '"', $page, 'The upload row plays its recording.');

                $added = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/slides/added.txt?after=' . rawurlencode($ago(5)));
                assertStringContains('Thread-ID: thread-upload-fresh', $added, 'A new upload reaches an open queue.');
                assertStringNotContains('Thread-ID: thread-text', $added);
            } finally {
                putenv('FORUM_AUDIO_CONTENT_ENABLED');
            }

            // With audio off, uploads drop out and links keep today's order.
            $order = [];
            $path = '/tracks/slides/';
            while ($path !== null && count($order) < 10) {
                $slide = $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), $path);
                preg_match('#<article class="music-slide" id="post-([^"]+)"#', $slide, $m);
                $order[] = $m[1] ?? '?';
                $path = preg_match('#rel="next" href="([^"]+)"#', $slide, $next) === 1 ? html_entity_decode($next[1]) : null;
            }
            assertSame(['thread-link-new', 'thread-link-old'], $order);
        });
    }

    public function testPlayNextOnPlayableRowsPostsAMarkAndComesBackQueued(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $this->writePost($repositoryRoot, 'thread-music-track', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2026-11-24T00:00:00Z', 'music');
            $this->writePost($repositoryRoot, 'thread-music-text', "Subject: What are you listening to?\n\nTell us.", '2026-11-23T00:00:00Z', 'music');
            $this->commit($repositoryRoot);
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $page = $this->markup($this->render($application, '/tracks/'));
            $track = $this->row($page, 'thread-music-track');
            assertStringContains('<form class="music-play-next" method="post" action="/compose/reply">', $track);
            assertStringContains('<input type="hidden" name="body" value="#playnext">', $track);
            assertStringContains('name="return_to" value="/tracks/?queued=thread-music-track"', $track);
            assertStringNotContains('music-play-next', $this->row($page, 'thread-music-text'), 'No button without a player.');
            $queued = $this->row($this->markup($this->render($application, '/tracks/?queued=thread-music-track')), 'thread-music-track');
            assertStringContains('<p class="music-queued">Queued</p>', $queued);
            assertStringNotContains('music-play-next', $queued);

            // As a browser without JavaScript posts it, signed out.
            $_POST = ['thread_id' => 'thread-music-track', 'parent_id' => 'thread-music-track', 'body' => '#playnext', 'body_format' => 'plain', 'return_to' => '/tracks/?queued=thread-music-track'];
            try {
                ob_start();
                $application->handle('POST', '/compose/reply');
                $redirect = (string) ob_get_clean();
            } finally {
                $_POST = [];
            }
            assertStringContains('/tracks/?queued=thread-music-track&amp;created_post_id=', $redirect, 'A guest mark returns to the Music page.');
            $latest = trim((string) shell_exec('cd ' . escapeshellarg($repositoryRoot) . ' && git log -1 --name-only --format='));
            assertStringContains("\n#playnext\n", (string) file_get_contents($repositoryRoot . '/' . strtok($latest, "\n")));

            // Any other return address for another thread still goes to that thread.
            $_POST = ['thread_id' => 'thread-music-text', 'parent_id' => 'thread-music-text', 'body' => '#playnext', 'body_format' => 'plain', 'return_to' => '/tracks/?queued=thread-music-track'];
            try {
                ob_start();
                $application->handle('POST', '/compose/reply');
                $other = (string) ob_get_clean();
            } finally {
                $_POST = [];
            }
            assertStringContains('/threads/thread-music-text', $other);
        });
        putenv('FORUM_MUSIC_QUEUE_ENABLED=false');
        try {
            $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
                $this->writePost($repositoryRoot, 'thread-music-track', "Subject: KOAD - dirty\n\nhttps://www.youtube.com/watch?v=B7Gj3YodcWU", '2026-11-24T00:00:00Z', 'music');
                $this->commit($repositoryRoot);
                assertStringNotContains('music-play-next', $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/')), 'The flag hides the button.');
            });
        } finally {
            putenv('FORUM_MUSIC_QUEUE_ENABLED');
        }
    }

    public function testShareBoxPostsATaggedTrackAndReturnsToTheMusicPage(): void
    {
        putenv('FORUM_MEDIA_EMBEDS_ENABLED=true');
        try {
            $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
                $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
                $page = $this->markup($this->render($application, '/tracks/'));
                assertStringContains('data-compose-draft-scope="music"', $page, 'Its own drafts, apart from the Board composer.');
                assertStringContains('<input type="hidden" name="board_tags" value="music">', $page, 'The tag rides along unseen, as on the Board.');
                assertStringContains('class="card inline-reply-composer compact-thread-compose music-share"', $page, 'The Board composer: one line that grows on focus.');
                assertStringContains('name="return_to" value="/tracks/"', $page);
                assertStringContains('placeholder="Paste a link to a track"', $page);
                assertTrue(preg_match('#href="/assets/compose\.[0-9a-f]{12}\.css"#', $page) === 1 && preg_match('#href="/assets/thread-list\.[0-9a-f]{12}\.css"#', $page) === 1, 'The Board\'s composer and list styles load, so the box starts as one line.');

                // As a browser without JavaScript sends it, signed out.
                $_POST = ['body' => 'https://www.youtube.com/watch?v=B7Gj3YodcWU', 'subject' => '', 'board_tags' => 'music', 'return_to' => '/tracks/', 'body_format' => 'plain'];
                try {
                    ob_start();
                    $application->handle('POST', '/compose/thread');
                    $redirect = (string) ob_get_clean();
                } finally {
                    $_POST = [];
                }
                assertStringContains('/tracks/?created_post_id=thread-', $redirect, 'Back on the Music page.');
                $latest = trim((string) shell_exec('cd ' . escapeshellarg($repositoryRoot) . ' && git log -1 --name-only --format='));
                $record = (string) file_get_contents($repositoryRoot . '/' . strtok($latest, "\n"));
                assertStringContains("Board-Tags: music\n", $record);
                assertStringNotContains('Author-Identity-ID', $record, 'A guest share.');

                $after = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/'));
                assertStringContains('provider=youtube&amp;url=' . rawurlencode('https://www.youtube.com/watch?v=B7Gj3YodcWU'), $after, 'The untitled share asks for its title from the Music page.');
            });
        } finally {
            putenv('FORUM_MEDIA_EMBEDS_ENABLED');
        }
    }

    public function testShareFromAPageOpenedBeforeTheMoveLandsOnTracks(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $_POST = ['body' => 'https://www.youtube.com/watch?v=B7Gj3YodcWU', 'subject' => '', 'board_tags' => 'music', 'return_to' => '/music/', 'body_format' => 'plain'];
            try {
                ob_start();
                $application->handle('POST', '/compose/thread');
                $redirect = (string) ob_get_clean();
            } finally {
                $_POST = [];
            }
            assertStringContains('/tracks/?created_post_id=thread-', $redirect, 'The old return address lands on /tracks/.');
        });
    }

    public function testShareBoxReturnAddressIsIgnoredWithoutTheSection(): void
    {
        $this->withSite('zenmemes', function (string $repositoryRoot, string $databasePath): void {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $_POST = ['body' => 'Just a thought', 'subject' => 'A thought', 'board_tags' => 'general', 'return_to' => '/tracks/', 'body_format' => 'plain'];
            try {
                ob_start();
                $application->handle('POST', '/compose/thread');
                $redirect = (string) ob_get_clean();
            } finally {
                $_POST = [];
            }
            assertStringContains('/threads/thread-', $redirect, 'Lands on the new thread.');
            assertStringNotContains('/tracks/', $redirect);
        });
    }

    public function testEmptyMusicPageStillRenders(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $page = $this->markup($this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/tracks/'));
            assertStringContains('No tracks yet', $page);
        });
    }

    public function testOldMusicAddressesRedirectToTracks(): void
    {
        $this->withSite('mitrapclub', function (string $repositoryRoot, string $databasePath): void {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            foreach ([
                '/music' => '/tracks',
                '/music/' => '/tracks/',
                '/music/?page=2' => '/tracks/?page=2',
                '/music/?queued=thread-music-track' => '/tracks/?queued=thread-music-track',
                '/music/slides/' => '/tracks/slides/',
                '/music/slides/thread-music-track' => '/tracks/slides/thread-music-track',
                '/music/slides/added.txt?after=2026-11-29T19:00:00Z' => '/tracks/slides/added.txt?after=2026-11-29T19:00:00Z',
            ] as $old => $new) {
                $body = $this->render($application, $old);
                assertSame(301, http_response_code(), $old . ' moved permanently');
                assertStringContains(htmlspecialchars($new, ENT_QUOTES), $body, $old . ' points at ' . $new);
            }
        });
        foreach (['zenmemes', 'qdb'] as $site) {
            $this->withSite($site, function (string $repositoryRoot, string $databasePath) use ($site): void {
                $this->render(new Application(dirname(__DIR__), $repositoryRoot, $databasePath), '/music/');
                assertSame(404, http_response_code(), $site . ' has no Music page to redirect to');
            });
        }
    }

    public function testMusicPageIsNotFoundWithoutTheSection(): void
    {
        foreach (['zenmemes', 'chouse', 'qdb'] as $site) {
            $this->withSite($site, function (string $repositoryRoot, string $databasePath) use ($site): void {
                $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
                $this->render($application, '/tracks/');
                assertSame(404, http_response_code(), $site . ' has no Music page');
            });
        }
    }

    public function testRapClubAdvancedSourceDoesNotOpenThePlayer(): void
    {
        $old = getenv('FORUM_LAYERED_INTERFACE_ENABLED');
        putenv('FORUM_LAYERED_INTERFACE_ENABLED=true');
        $embed = getenv('FORUM_MEDIA_EMBEDS_ENABLED');
        $inline = getenv('FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED');
        putenv('FORUM_MEDIA_EMBEDS_ENABLED=false');
        putenv('FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED=false');
        try {
            $this->withSite('mitrapclub', function (string $repo, string $db): void {
                $this->writePost($repo, 'track-source', "Subject: Track source\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU", '2026-07-01T00:00:00Z', 'music');
                $this->commit($repo);
                $page = $this->markup($this->render(new Application(dirname(__DIR__), $repo, $db), '/tracks/'));
                assertStringContains('music-source layer-advanced', $page);
                assertStringContains('href="https://www.youtube.com/watch?v=GQLciY_ityU"', $page);
                assertStringNotContains('data-media-embed-card data-layer-expand', $page);
                assertSame(1, substr_count($page, '>https://www.youtube.com/watch?v=GQLciY_ityU</a>'), 'Plain URL appears once.');
                putenv('FORUM_MEDIA_EMBEDS_ENABLED=true');
                putenv('FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED=true');
                $inlinePage = $this->markup($this->render(new Application(dirname(__DIR__), $repo, $db), '/tracks/'));
                assertSame(1, substr_count($inlinePage, '>https://www.youtube.com/watch?v=GQLciY_ityU</a>'), 'Inline player gets one full source URL.');
                assertStringContains('data-media-embed-card', $inlinePage);
            });
        } finally {
            putenv($old === false ? 'FORUM_LAYERED_INTERFACE_ENABLED' : 'FORUM_LAYERED_INTERFACE_ENABLED=' . $old);
            putenv($embed === false ? 'FORUM_MEDIA_EMBEDS_ENABLED' : 'FORUM_MEDIA_EMBEDS_ENABLED=' . $embed);
            putenv($inline === false ? 'FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED' : 'FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED=' . $inline);
        }
    }

    private function withSite(string $site, callable $test): void
    {
        $old = getenv('FORUM_SITE_ID');
        putenv('FORUM_SITE_ID=' . $site);
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-music-' . bin2hex(random_bytes(6)) . '/repo';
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
