<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ImportTestWorkspace.php';
require_once __DIR__ . '/Support/ImportHttpServer.php';

use ForumRewrite\Host\WwwRedirect;

final class WwwRedirectTest
{
    public function testAWwwPageGoesToTheSameAddressOnTheBareDomain(): void
    {
        assertSame('https://example.com/threads/?page=2', WwwRedirect::target('GET', '/threads/?page=2', ['HTTP_HOST' => 'www.example.com', 'HTTPS' => 'on']));
        assertSame('http://example.com/', WwwRedirect::target('HEAD', '/', ['HTTP_HOST' => 'WWW.Example.com']));
        assertSame('http://example.com:8080/a', WwwRedirect::target('GET', '/a', ['HTTP_HOST' => 'www.example.com:8080', 'HTTPS' => 'off']));
        assertSame('https://board.example.co.uk/', WwwRedirect::target('GET', '/', ['HTTP_HOST' => 'www.board.example.co.uk', 'HTTPS' => 'on']));
    }

    public function testEverythingElseIsAnsweredWhereItWasAsked(): void
    {
        foreach (['example.com', 'wwwexample.com', 'www2.example.com', 'www.localhost', 'www.', '', 'www.exa mple.com', 'www.example.com/evil', 'www.evil.com@example.com'] as $host) {
            assertSame(null, WwwRedirect::target('GET', '/', ['HTTP_HOST' => $host]), $host);
        }
        // A redirected POST would lose its body.
        assertSame(null, WwwRedirect::target('POST', '/api/create_thread', ['HTTP_HOST' => 'www.example.com']));
        // The request target never chooses the destination host.
        foreach (['//evil.example/', 'http://evil.example/', '', "/a\r\nSet-Cookie: x=1", '/a b', '/\\evil.example'] as $target) {
            assertSame(null, WwwRedirect::target('GET', $target, ['HTTP_HOST' => 'www.example.com']), $target);
        }
        assertSame(null, WwwRedirect::target('GET', '/', []));
    }

    public function testTheFlagTurnsTheRedirectOnAndItIsOffByDefault(): void
    {
        $w = new ImportTestWorkspace();
        $w->git($w->repository('source', true));

        $on = $this->server($w, ['FORUM_WWW_REDIRECT_ENABLED' => 'true']);
        $bare = substr($on->url, strlen('http://'));
        [$status, $headers] = $this->request($on->url . '/threads/?page=2', 'www.example.com');
        assertSame(301, $status);
        assertStringContains('Location: http://example.com/threads/?page=2', $headers);
        // Turning the flag off has to reach browsers that already followed the redirect.
        assertStringContains('Cache-Control: no-cache', $headers);
        [$status, $headers] = $this->request($on->url . '/threads/', 'example.com');
        assertTrue($status !== 301 && !str_contains($headers, 'Location: http://example.com'), 'bare host answered ' . $status);
        [$status] = $this->request($on->url . '/threads/', $bare);
        assertSame(200, $status);

        $off = $this->server($w, []);
        [$status, $headers] = $this->request($off->url . '/threads/', 'www.example.com');
        assertSame(200, $status);
        assertTrue(!str_contains($headers, 'Location:'), $headers);
    }

    /** @param array<string, string> $extra */
    private function server(ImportTestWorkspace $w, array $extra): ImportHttpServer
    {
        static $n = 0;
        $n++;
        return new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), $w->root . '/server' . $n . '.log', $extra + [
            'FORUM_REPOSITORY_ROOT' => $w->root . '/source', 'FORUM_DATABASE_PATH' => $w->root . '/cache/index.sqlite3',
            'FORUM_STATIC_HTML_ROOT' => $w->root . '/static', 'FORUM_TASK_QUEUE_DATABASE_PATH' => $w->root . '/queue.sqlite3',
            'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
        ]);
    }

    /** @return array{int, string} */
    private function request(string $url, string $host): array
    {
        file_get_contents($url, false, stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'header' => 'Host: ' . $host]]));
        preg_match('#^HTTP/\S+ (\d+)#', $http_response_header[0], $match);
        return [(int) $match[1], implode("\n", $http_response_header)];
    }
}
