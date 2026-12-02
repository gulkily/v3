<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;

/**
 * private_site_offline: on a private site the offline snapshot reaches approved members only,
 * through the members' gate, and is published on the first member's request.
 */
final class MembersOfflineSnapshotTest
{
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testOnlyASignedInApprovedMemberGetsThePrivateSnapshot(): void
    {
        [$application, $static] = $this->environment();
        try {
            putenv('FORUM_APPROVED_MEMBERS_ONLY=true');

            TestViewerSession::signedOut();
            $refused = $this->render($application, '/offline/snapshot.sqlite3');
            assertTrue(http_response_code() !== 200, 'a signed-out visitor must not get the snapshot');
            assertTrue(!str_starts_with($refused, "SQLite format 3\0"), 'no snapshot bytes for a signed-out visitor');
            assertTrue(!is_file($static . '/offline/snapshot.sqlite3'), 'a refused request publishes nothing');

            TestViewerSession::signIn(self::OPERATOR);
            $snapshot = $this->render($application, '/offline/snapshot.sqlite3', '?__offline_bootstrap=zenmemes-offline-reader-v16');
            assertSame(200, http_response_code());
            assertTrue(str_starts_with($snapshot, "SQLite format 3\0"), 'the member gets the SQLite snapshot');
            assertTrue(is_file($static . '/offline/snapshot.sqlite3'), 'published under the static root, outside public/');

            // No compact update published yet: a plain 404, which the worker treats as optional.
            $this->render($application, '/offline/update.sqlite3');
            assertSame(404, http_response_code());
        } finally {
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
            TestViewerSession::reset();
        }
    }

    public function testThePrivateSnapshotIsNeverMarkedShareable(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/src/ForumRewrite/Application.php');
        $start = strpos($source, 'private function sendMembersOfflineSnapshot');
        assertTrue($start !== false, 'members snapshot sender exists');
        $body = substr($source, $start, 1400);
        assertStringContains("'Cache-Control: private, no-store'", $body);
        assertStringNotContains('public,', $body);
    }

    /** @return array{0: Application, 1: string} */
    private function environment(): array
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-members-offline-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $root);
        foreach (['git init', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"', 'git add .', 'git -c commit.gpgsign=false commit -m init'] as $command) {
            exec('cd ' . escapeshellarg($root) . ' && ' . $command . ' 2>&1', $output, $status);
            if ($status !== 0) {
                throw new RuntimeException('Command failed: ' . $command);
            }
        }
        $artifacts = $root . '-public';
        $static = $root . '-static';
        mkdir($artifacts, 0777, true);
        $application = new Application(dirname(__DIR__), $root, $root . '.sqlite3', $artifacts, $static);
        $this->render($application, '/');

        return [$application, $static];
    }

    private function render(Application $application, string $path, string $query = ''): string
    {
        http_response_code(200);
        ob_start();
        try {
            $application->handle('GET', $path . $query);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            $target = $destination . '/' . $items->getSubPathName();
            $item->isDir() ? (is_dir($target) || mkdir($target, 0777, true)) : copy($item->getPathname(), $target);
        }
    }
}
