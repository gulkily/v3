<?php

declare(strict_types=1);

require_once __DIR__ . '/SingleRequestHttpTest.php';

use ForumRewrite\Host\SavedCopy;
use ForumRewrite\Host\WaitPageContent;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

/** "Read the saved copy": signed-in readers browse the static release while a rebuild runs, never after. */
final class SavedCopyTest
{
    public function testASignedInReaderReadsTheSavedCopyOnlyWhileTheRebuildRuns(): void
    {
        $queue = sys_get_temp_dir() . '/v3-saved-copy-queue-' . bin2hex(random_bytes(4)) . '.sqlite3';
        [$server, , , $root] = SingleRequestHttpTest::server(['FORUM_TASK_QUEUE_DATABASE_PATH' => $queue]);
        try {
            self::publishRelease($server, $root);
            $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queue));
            $taskId = (int) $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model')['id'];

            [$headers] = self::request($server, 'POST', SavedCopy::START_PATH, ['Referer: ' . $server->url . '/about/']);
            assertStringContains('303', $headers[0]);
            assertTrue(in_array('Location: /about/', $headers, true), implode("\n", $headers));
            assertTrue(self::hasHeader($headers, 'Set-Cookie: ' . SavedCopy::COOKIE . '=' . $taskId . ';'), 'the choice names the running rebuild');

            $cookies = ['Cookie: session=abc; ' . SavedCopy::COOKIE . '=' . $taskId];
            [$headers, $body] = self::request($server, 'GET', '/', $cookies);
            assertStringContains('200', $headers[0]);
            assertStringContains('class="saved-copy-banner"', $body);
            assertStringContains('action="' . SavedCopy::STOP_PATH . '"', $body);
            assertTrue(in_array('Cache-Control: no-store', $headers, true), 'a bannered copy is never cached');

            // Another rebuild's choice, or none, gets the live answer.
            [, $body] = self::request($server, 'GET', '/', ['Cookie: session=abc; ' . SavedCopy::COOKIE . '=' . ($taskId + 1)]);
            assertStringNotContains('saved-copy-banner', $body);

            $claimed = $store->claimNext(1, $taskId)[0];
            $store->markCompleted($taskId, (string) $claimed['claimed_at']);
            [$headers, $body] = self::request($server, 'GET', '/', $cookies);
            assertStringNotContains('saved-copy-banner', $body);
            assertTrue(self::hasHeader($headers, 'Set-Cookie: ' . SavedCopy::COOKIE . '=deleted; Max-Age=0'), 'a finished rebuild forgets the choice');

            [$headers] = self::request($server, 'POST', SavedCopy::STOP_PATH, $cookies);
            assertStringContains('303', $headers[0]);
            assertTrue(in_array('Location: /', $headers, true), 'no referer: home');
        } finally {
            $server->close();
            @unlink($queue);
        }
    }

    public function testMembersOnlyBoardsNeverOfferOrHonorIt(): void
    {
        $queue = sys_get_temp_dir() . '/v3-saved-copy-queue-' . bin2hex(random_bytes(4)) . '.sqlite3';
        [$server, , , $root] = SingleRequestHttpTest::server(['FORUM_TASK_QUEUE_DATABASE_PATH' => $queue, 'FORUM_APPROVED_MEMBERS_ONLY' => 'true']);
        try {
            mkdir($root . '/static/releases/a', 0777, true);
            file_put_contents($root . '/static/releases/a/index.html', '<html><body>saved</body></html>');
            symlink($root . '/static/releases/a', $root . '/static/current');
            $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queue));
            $taskId = (int) $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model')['id'];

            [$headers] = self::request($server, 'POST', SavedCopy::START_PATH);
            assertTrue(self::hasHeader($headers, 'Set-Cookie: ' . SavedCopy::COOKIE . '=deleted; Max-Age=0'), implode("\n", $headers));
            [, $body] = self::request($server, 'GET', '/', ['Cookie: ' . SavedCopy::COOKIE . '=' . $taskId]);
            assertStringNotContains('saved-copy-banner', $body);
            [, $body] = self::request($server, 'GET', '/preview/site-update');
            assertStringNotContains(SavedCopy::START_PATH, $body);
        } finally {
            $server->close();
            @unlink($queue);
        }
    }

    public function testTheWaitPageOffersItOrLinksBackIntoIt(): void
    {
        $offer = WaitPageContent::forState('updating')->withSavedCopy('offer')->linksHtml();
        assertStringContains('<form method="post" action="' . SavedCopy::START_PATH . '"><button type="submit">Read the saved copy</button></form>', $offer);
        assertStringContains('href="/"', WaitPageContent::forState('updating')->withSavedCopy('reading')->linksHtml());
        assertStringNotContains(SavedCopy::START_PATH, WaitPageContent::forState('updating')->linksHtml());
        assertSame('/', SavedCopy::returnPath('https://evil.example/threads/', 'zenmemes.com'));
        assertSame('/threads/x', SavedCopy::returnPath('https://zenmemes.com/threads/x?y=1', 'zenmemes.com'));
        assertSame('/', SavedCopy::returnPath('https://zenmemes.com/wait-page/live', 'zenmemes.com'));
    }

    public function testThePreviewShowsTheOfferWhenThereIsACopy(): void
    {
        [$server, , , $root] = SingleRequestHttpTest::server();
        try {
            [, $body] = self::request($server, 'GET', '/preview/site-update');
            assertStringNotContains(SavedCopy::START_PATH, $body);
            self::publishRelease($server, $root);
            [, $body] = self::request($server, 'GET', '/preview/site-update');
            assertStringContains(SavedCopy::START_PATH, $body);
        } finally {
            $server->close();
        }
    }

    /** The live home page, signed out, as the static release's index. */
    private static function publishRelease(FrontendTestServer $server, string $root): void
    {
        [, $home] = self::request($server, 'GET', '/');
        mkdir($root . '/static/releases/a', 0777, true);
        file_put_contents($root . '/static/releases/a/index.html', $home);
        symlink($root . '/static/releases/a', $root . '/static/current');
    }

    /** @param list<string> $headers */
    private static function hasHeader(array $headers, string $prefix): bool
    {
        foreach ($headers as $header) {
            if (str_starts_with($header, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<string> $headers
     * @return array{0: list<string>, 1: string}
     */
    private static function request(FrontendTestServer $server, string $method, string $path, array $headers = []): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 40, 'content' => '']]);
        $body = (string) file_get_contents($server->url . $path, false, $context);

        return [$http_response_header, $body];
    }
}
