<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ImportTestWorkspace.php';

use ForumRewrite\Images\ImageProblem;
use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;

final class ImageStoreInspectTest
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';

    public function testEachFailureKindIsNamedWithItsObjectAndNoPath(): void
    {
        $w = new ImportTestWorkspace();
        $root = $w->repository('source');
        $imageRoot = $w->root . '/images'; mkdir($imageRoot);
        $w->put($w->root . '/pixel.png', base64_decode(self::PIXEL));
        $ref = ImageStore::inspect($w->root . '/pixel.png', '');
        $name = ImageReference::filename($ref);
        $store = new ImageStore($root, $imageRoot);
        $path = $imageRoot . '/' . $name;

        $kind = static function (callable $call): ImageProblem {
            try { $call(); } catch (ImageProblem $problem) { return $problem; }
            throw new RuntimeException('Expected an ImageProblem.');
        };

        $missing = $kind(fn () => $store->resolve($ref));
        assertSame(ImageProblem::MISSING, $missing->kind);
        assertSame($name, $missing->object);
        assertStringContains($name, $missing->getMessage());
        assertSame(false, str_contains($missing->getMessage(), $imageRoot));

        symlink($w->root . '/pixel.png', $path);
        assertSame(ImageProblem::UNSAFE, $kind(fn () => $store->resolve($ref))->kind);
        unlink($path);
        mkdir($path);
        assertSame(ImageProblem::UNSAFE, $kind(fn () => $store->resolve($ref))->kind);
        rmdir($path);

        $big = fopen($path, 'wb'); ftruncate($big, ImageReference::MAX_BYTES + 1); fclose($big);
        assertSame(ImageProblem::OVERSIZED, $kind(fn () => $store->resolve($ref))->kind);

        file_put_contents($path, 'not an image');
        assertSame(ImageProblem::UNSUPPORTED, $kind(fn () => $store->resolve($ref))->kind);

        file_put_contents($path, base64_decode(self::PIXEL));
        assertSame($path, $store->resolve($ref));
        $other = ['width' => $ref['width'] + 1] + $ref;
        $mismatch = $kind(fn () => $store->resolve($other));
        assertSame(ImageProblem::MISMATCH, $mismatch->kind);
        assertSame($name, $mismatch->object);

        if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
            chmod($path, 0000);
            assertSame(ImageProblem::UNREADABLE, $kind(fn () => $store->resolve($ref))->kind);
            chmod($path, 0600);
        }

        // Still a RuntimeException for every existing caller.
        assertTrue($missing instanceof RuntimeException);
    }
}
