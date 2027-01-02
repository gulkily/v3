<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Images\ImageStore;
use ForumRewrite\Offline\OfflineImagePacks;

/**
 * offline_images: /offline/images/<number>.pack answers with the part of a pack that a device
 * does not have; on a private site only a signed-in approved member gets it.
 */
final class OfflineImagePacksRouteTest
{
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
    private const FLAG = 'FORUM_OFFLINE_IMAGES_ENABLED';

    public function testAPackIsSentWholeInPartOrEmpty(): void
    {
        [$application, $root] = $this->environment();
        $packs = new OfflineImagePacks(new ImageStore($root), 400);
        putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
        try {
            // No packs yet.
            $this->render($application, '/offline/images/newest.pack');
            assertSame(404, http_response_code());

            foreach (['a', 'b', 'c'] as $name) {
                $packs->add($this->reference($name), $this->copy($root, $name));
            }
            // Pack 1 holds a and b and is closed; pack 2 holds c and is the newest.
            $whole = $this->render($application, '/offline/images/1.pack');
            assertSame(200, http_response_code());
            assertSame($packs->read(1), $whole);
            assertSame($packs->read(2), $this->render($application, '/offline/images/newest.pack'));
            assertSame($packs->read(2), $this->render($application, '/offline/images/2.pack'));

            $place = $packs->entries(1)[1]['offset'] - strlen('Image ' . hash('sha256', 'b') . " webp 100\n");
            assertSame(substr($whole, $place), $this->render($application, '/offline/images/1.pack', '?from=' . $place));
            assertSame('', $this->render($application, '/offline/images/1.pack', '?from=' . strlen($whole)));
            assertSame(200, http_response_code());
            // A place that is not a number is read as the start.
            assertSame($whole, $this->render($application, '/offline/images/1.pack', '?from=abc'));

            $this->render($application, '/offline/images/3.pack');
            assertSame(404, http_response_code());
            $this->render($application, '/offline/images/0.pack');
            assertTrue(http_response_code() !== 200);

            // What the headers carry.
            assertSame(['pack' => 1, 'bytes' => '', 'closed' => true, 'newest' => 2, 'size' => strlen($whole), 'packs_on_device' => 2], $packs->answer('1', strlen($whole)));
            $newest = $packs->answer('newest');
            assertSame([2, false, 2], [$newest['pack'], $newest['closed'], $newest['newest']]);
            assertSame(null, $packs->answer('3'));
            assertSame(null, $packs->answer('../1'));

            putenv(self::FLAG . '=false');
            $this->render($application, '/offline/images/1.pack');
            assertSame(404, http_response_code());
            // Image attachments off: no pack either.
            putenv(self::FLAG);
            putenv('FORUM_IMAGE_CONTENT_ENABLED=false');
            $this->render($application, '/offline/images/1.pack');
            assertSame(404, http_response_code());
        } finally {
            putenv('FORUM_IMAGE_CONTENT_ENABLED');
            putenv(self::FLAG);
            TestViewerSession::reset();
        }
    }

    public function testOnAPrivateSiteOnlyASignedInApprovedMemberGetsAPack(): void
    {
        [$application, $root] = $this->environment();
        $packs = new OfflineImagePacks(new ImageStore($root));
        try {
            $packs->add($this->reference('a'), $this->copy($root, 'a'));
            putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
            putenv('FORUM_APPROVED_MEMBERS_ONLY=true');

            TestViewerSession::signedOut();
            $refused = $this->render($application, '/offline/images/1.pack');
            assertTrue(http_response_code() !== 200, 'a signed-out visitor must not get a pack');
            assertTrue(!str_contains($refused, str_repeat('a', 100)), 'no image bytes for a signed-out visitor');

            TestViewerSession::signIn(self::OPERATOR);
            assertSame($packs->read(1), $this->render($application, '/offline/images/1.pack'));
            assertSame(200, http_response_code());
        } finally {
            putenv('FORUM_IMAGE_CONTENT_ENABLED');
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
            TestViewerSession::reset();
        }
    }

    public function testAPackIsNeverMarkedShareable(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/src/ForumRewrite/Application.php');
        $start = strpos($source, 'private function sendOfflineImagePack');
        assertTrue($start !== false, 'pack sender exists');
        $body = substr($source, $start, 1400);
        assertStringContains("'Cache-Control: private, no-store'", $body);
        assertStringNotContains('public,', $body);
    }

    /** @return array{0: Application, 1: string} */
    private function environment(): array
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-offline-image-packs-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $root);
        foreach (['git init', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"', 'git add .', 'git -c commit.gpgsign=false commit -m init'] as $command) {
            exec('cd ' . escapeshellarg($root) . ' && ' . $command . ' 2>&1', $output, $status);
            if ($status !== 0) {
                throw new RuntimeException('Command failed: ' . $command);
            }
        }
        $artifacts = $root . '-public';
        mkdir($artifacts, 0777, true);
        $application = new Application(dirname(__DIR__), $root, $root . '.sqlite3', $artifacts, $root . '-static');
        $this->render($application, '/');

        return [$application, $root];
    }

    private function reference(string $name): array
    {
        return ['sha256' => hash('sha256', $name), 'type' => 'jpg', 'bytes' => 1000, 'width' => 10, 'height' => 10, 'description' => ''];
    }

    private function copy(string $root, string $name): string
    {
        $path = $root . '-copy-' . $name . '.webp';
        file_put_contents($path, str_repeat($name, 100));
        return $path;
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
