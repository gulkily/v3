<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($message !== '' ? $message . ' ' : '') . 'Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

/** /account and /account/ show the Account page itself, not a 404 or a redirect (PF-20261206-B02). */
final class AccountPathTest
{
    private string $repositoryRoot;
    private string $databasePath;

    public function __construct()
    {
        $this->repositoryRoot = __DIR__ . '/fixtures/parity_minimal_v1';
        $this->databasePath = sys_get_temp_dir() . '/forum-rewrite-account-path-' . bin2hex(random_bytes(6)) . '.sqlite3';
    }

    public function testAccountShowsTheAccountPage(): void
    {
        try {
            TestViewerSession::signedOut();
            [, $keyPage] = $this->render('GET', '/account/key/');
            foreach (['/account', '/account/'] as $path) {
                [$status, $body] = $this->render('GET', $path);
                assertSame(200, $status, $path);
                assertSame(true, str_contains($body, 'data-action="generate-browser-key"'), $path . ' shows the Account page.');
                assertSame(substr_count($keyPage, 'data-action='), substr_count($body, 'data-action='), $path . ' matches /account/key/.');
            }
            // "Link a public key" posts to the page's own address.
            $_POST = ['public_key' => ''];
            [$keyStatus, $keyAnswer] = $this->render('POST', '/account/key/');
            [$status, $answer] = $this->render('POST', '/account/');
            $_POST = [];
            assertSame($keyStatus, $status, 'POST /account/ is handled like POST /account/key/.');
            assertSame(false, str_contains($answer, 'Not Found'));
        } finally {
            $this->cleanup();
        }
    }

    public function testAccountOpensBeforeSignInOnAMembersOnlySite(): void
    {
        $previous = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        try {
            TestViewerSession::signedOut();
            [$status, $body] = $this->render('GET', '/account/');
            assertSame(200, $status, 'Like /account/key/, it is open before sign-in.');
            assertSame(true, str_contains($body, 'data-action="generate-browser-key"'));
        } finally {
            putenv($previous === false ? 'FORUM_APPROVED_MEMBERS_ONLY' : 'FORUM_APPROVED_MEMBERS_ONLY=' . $previous);
            $this->cleanup();
        }
    }

    /** @return array{0: int, 1: string} */
    private function render(string $method, string $path): array
    {
        http_response_code(200);
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
        ob_start();
        $application->handle($method, $path);
        $body = (string) ob_get_clean();
        return [(int) http_response_code(), $body];
    }

    private function cleanup(): void
    {
        TestViewerSession::reset();
        @unlink($this->databasePath);
    }
}
