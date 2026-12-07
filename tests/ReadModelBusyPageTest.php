<?php
require_once __DIR__ . '/SingleRequestHttpTest.php';

use ForumRewrite\ReadModel\ReadModelConnection;

/** A locked read model gives visitors the busy page quickly instead of a hang. */
final class ReadModelBusyPageTest
{
    public function testLockedReadModelShowsBusyPageWithinWaitLimit(): void
    {
        [$server, , $db] = SingleRequestHttpTest::server();
        try {
            $before = hash_file('sha256', $db);
            $holder = new PDO('sqlite:' . $db);
            $holder->exec('BEGIN EXCLUSIVE');
            try {
                $started = microtime(true);
                [$headers, $body] = self::get($server, '/');
                $elapsed = microtime(true) - $started;
            } finally {
                $holder->exec('ROLLBACK');
                $holder = null;
            }

            assertStringContains('503', $headers[0]);
            // The page backs off with JavaScript; Retry-After matches the 30 s no-script reload.
            assertTrue(in_array('Retry-After: 30', $headers, true), 'busy page sends Retry-After: 30');
            assertStringContains('<noscript><meta http-equiv="refresh" content="30"></noscript>', $body);
            assertStringContains('v3-wait-retry', $body);
            assertTrue(in_array('X-V3-Wait: 1', $headers, true), 'a wait answer is marked for the service worker');
            assertTrue($elapsed < 4.0, sprintf('busy page took %.2fs; expected about the 2s wait limit', $elapsed));
            assertSame($before, hash_file('sha256', $db), 'a locked read model is not rebuilt by the request');

            [$headers] = self::get($server, '/');
            assertStringContains('200', $headers[0]);
        } finally {
            $server->close();
        }
    }

    /** Each preview says its state in plain words; only updating shows progress, only failed shows Details. */
    public function testPreviewsShowEachStatesWordsProgressAndLinks(): void
    {
        [$server] = SingleRequestHttpTest::server();
        try {
            [$headers, $body] = self::get($server, '/preview/site-update');
            assertStringContains('200', $headers[0]);
            assertTrue(!in_array('X-V3-Wait: 1', $headers, true), 'a preview is not a wait answer');
            assertStringContains('Updating the site', $body);
            assertStringContains('re-reading its history', $body);
            assertStringContains('Index posts: 12,400 of 30,000', $body);
            assertStringContains('Started 4 minutes ago', $body);
            assertStringContains('About 3 minutes left', $body);
            assertStringContains('wait-page__progress--known', $body);
            assertStringContains('href="/docs/"', $body);
            assertStringNotContains('<details', $body);

            [, $body] = self::get($server, '/preview/rebuild-failed');
            assertStringContains('This update didn’t finish', $body);
            assertStringContains('It will try again on its own in about 15 minutes', $body);
            assertStringContains('<details class="wait-page__details">', $body);
            assertStringNotContains('wait-page__facts', $body);

            [, $body] = self::get($server, '/preview/maintenance');
            assertStringContains('Down for maintenance', $body);
            assertStringNotContains('wait-page__facts', $body);

            [, $body] = self::get($server, '/preview/busy');
            assertStringNotContains('href="/docs/"', $body);
        } finally {
            $server->close();
        }
    }

    /** The Deploy page script reads only JSON; a busy site answers it in JSON, visitors still get the page. */
    public function testDeployScriptGetsJsonWhenTheSiteIsBusyOrFailing(): void
    {
        [$server, , $db] = SingleRequestHttpTest::server();
        try {
            $holder = new PDO('sqlite:' . $db);
            $holder->exec('BEGIN EXCLUSIVE');
            try {
                [$headers, $body] = self::postDeploy($server, true);
                [$plainHeaders, $plainBody] = self::postDeploy($server, false);
            } finally {
                $holder->exec('ROLLBACK');
                $holder = null;
            }
            assertStringContains('503', $headers[0]);
            assertTrue(in_array('Retry-After: 10', $headers, true), 'busy JSON sends Retry-After: 10');
            $busy = json_decode($body, true);
            assertSame('busy', $busy['status'] ?? null, $body);
            assertSame(10, $busy['retry_after'] ?? null);
            assertStringContains('503', $plainHeaders[0]);
            assertStringContains('<noscript><meta http-equiv="refresh" content="30"></noscript>', $plainBody);

            unlink($db);
            mkdir($db);
            [$headers, $body] = self::postDeploy($server, true);
            assertStringContains('503', $headers[0]);
            $failed = json_decode($body, true);
            assertSame('temporarily_unavailable', $failed['code'] ?? null, $body);
            assertStringNotContains($db, $body);
        } finally {
            $server->close();
        }
    }

    /** @return array{0: list<string>, 1: string} */
    private static function postDeploy(FrontendTestServer $server, bool $script): array
    {
        $header = "Content-Type: application/json\r\n" . ($script ? "X-Requested-With: ForumDeploy\r\n" : '');
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => $header, 'content' => '{"action":"status"}', 'ignore_errors' => true, 'timeout' => 40]]);
        $body = (string) file_get_contents($server->url . '/tools/deploy/', false, $context);

        return [$http_response_header, $body];
    }

    public function testLockedErrorIsRecognizedThroughWrappers(): void
    {
        $locked = new PDOException('SQLSTATE[HY000]: General error: 5 database is locked');
        assertTrue(ReadModelConnection::isLocked(new RuntimeException('Page failed', 0, $locked)));
        assertTrue(!ReadModelConnection::isLocked(new RuntimeException('no such column: threads.vote_count')));
    }

    /** @return array{0: list<string>, 1: string} */
    private static function get(FrontendTestServer $server, string $path): array
    {
        $context = stream_context_create(['http' => ['method' => 'GET', 'ignore_errors' => true, 'timeout' => 40]]);
        $body = (string) file_get_contents($server->url . $path, false, $context);

        return [$http_response_header, $body];
    }
}
