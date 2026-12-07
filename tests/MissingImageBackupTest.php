<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ImportTestWorkspace.php';

use ForumRewrite\Images\ImageBackup;
use ForumRewrite\Images\ImageProblem;
use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;

final class MissingImageBackupTest
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';

    public function testCheckListsEveryProblemOnceWithAllItsPosts(): void
    {
        [$w, $root, $imageRoot, $refs] = $this->board();
        $problems = ImageBackup::problems($root, new ImageStore($root, $imageRoot));
        $byObject = array_column($problems, null, 'object');
        assertSame(2, count($problems));
        $missing = $byObject[ImageReference::filename($refs['missing'])];
        assertSame(ImageProblem::MISSING, $missing['kind']);
        assertSame(['records/posts/shared-a.txt', 'records/posts/shared-b.txt'], $this->sorted($missing['posts']));
        assertSame(ImageProblem::UNSUPPORTED, $byObject[ImageReference::filename($refs['damaged'])]['kind']);
        assertSame(false, isset($byObject[ImageReference::filename($refs['present'])]));

        [$status, $output] = $w->command([dirname(__DIR__) . '/v3', 'images', 'check', $root, '--image-root=' . $imageRoot]);
        assertSame(1, $status);
        assertStringContains('missing ' . ImageReference::filename($refs['missing']), $output);
        assertStringContains('  records/posts/shared-b.txt', $output);
        assertStringContains('unsupported ' . ImageReference::filename($refs['damaged']), $output);
        assertStringContains('2 image(s) cannot be served.', $output);

        unlink($imageRoot . '/' . ImageReference::filename($refs['damaged']));
        unlink($root . '/records/posts/damaged.txt');
        unlink($root . '/records/posts/shared-a.txt');
        unlink($root . '/records/posts/shared-b.txt');
        [$status, $output] = $w->command([dirname(__DIR__) . '/v3', 'images', 'check', $root, '--image-root=' . $imageRoot]);
        assertSame(0, $status);
        assertStringContains('All referenced images are present and valid.', $output);
    }

    public function testContentBackupListsUnusableImagesInsteadOfFailing(): void
    {
        [$w, $root, , $refs] = $this->board();
        $backup = new ImageBackup($root, $w->root . '/cache/index.sqlite3');
        foreach (['tar.gz', 'zip'] as $format) {
            $export = $backup->export($format);
            $list = $this->member($w, $export['path'], $format, 'repository/' . ImageBackup::MISSING_IMAGES_PATH);
            assertStringContains('missing ' . ImageReference::filename($refs['missing']) . "\n  records/posts/shared-a.txt\n  records/posts/shared-b.txt\n", $list);
            assertStringContains('unsupported ' . ImageReference::filename($refs['damaged']), $list);
            assertStringContains($export['revision'], $list);
            assertSame(false, str_contains($list, ImageReference::filename($refs['present'])));
            assertStringContains('missing-images.txt', $this->member($w, $export['path'], $format, 'repository/README.md'));
            assertTrue(str_contains($this->member($w, $export['path'], $format, 'repository/records/posts/shared-a.txt'), 'Body shared-a'));
        }
    }

    public function testRestoringTheImageGivesAFreshArchiveWithoutTheList(): void
    {
        [$w, $root, $imageRoot, $refs] = $this->board();
        foreach (['shared-a', 'shared-b', 'damaged'] as $id) { unlink($root . '/records/posts/' . $id . '.txt'); }
        unlink($imageRoot . '/' . ImageReference::filename($refs['damaged']));
        $w->command(['git', '-C', $root, 'add', '-A']);
        $w->command(['git', '-C', $root, '-c', 'user.name=t', '-c', 'user.email=t@example.com', 'commit', '-qm', 'drop']);
        $name = ImageReference::filename($refs['present']);
        rename($imageRoot . '/' . $name, $w->root . '/kept.png');
        $backup = new ImageBackup($root, $w->root . '/cache/index.sqlite3');
        $first = $backup->export('tar.gz');
        assertStringContains('missing ' . $name, $this->member($w, $first['path'], 'tar.gz', 'repository/' . ImageBackup::MISSING_IMAGES_PATH));
        $cached = $backup->export('tar.gz');
        assertStringContains('missing ' . $name, $this->member($w, $cached['path'], 'tar.gz', 'repository/' . ImageBackup::MISSING_IMAGES_PATH));
        rename($w->root . '/kept.png', $imageRoot . '/' . $name);
        $fresh = $backup->export('tar.gz');
        assertSame($first['revision'], $fresh['revision']);
        [$status] = $w->command(['tar', '-xOzf', $fresh['path'], 'repository/' . ImageBackup::MISSING_IMAGES_PATH]);
        assertTrue($status !== 0);
    }

    public function testImageBackupStillRefusesAndNamesTheObject(): void
    {
        [$w, $root] = $this->board();
        try {
            (new ImageBackup($root, $w->root . '/cache/index.sqlite3'))->export('images');
        } catch (RuntimeException $error) {
            $message = $error->getMessage();
            assertStringContains('2 referenced image(s) cannot be backed up', $message);
            assertStringContains('missing ' . str_repeat('a', 64) . '.jpg (records/posts/shared-a.txt, records/posts/shared-b.txt)', $message);
            assertStringContains('unsupported ' . str_repeat('b', 64) . '.png', $message);
            assertStringContains('./v3 images check', $message);
            assertSame([], glob($w->root . '/cache/archive-exports/*/work') ?: []);
            return;
        }
        throw new RuntimeException('Expected the image backup to refuse.');
    }

    private function member(ImportTestWorkspace $w, string $archive, string $format, string $path): string
    {
        [$status, $output] = $w->command($format === 'zip' ? ['unzip', '-p', $archive, $path] : ['tar', '-xOzf', $archive, $path]);
        assertSame(0, $status);
        return $output;
    }

    /** A repository whose posts reference one present, one missing (twice) and one damaged image. */
    private function board(): array
    {
        $w = new ImportTestWorkspace();
        $root = $w->repository('source');
        $imageRoot = $root . '-images'; mkdir($imageRoot);
        $w->put($w->root . '/pixel.png', base64_decode(self::PIXEL));
        $present = ImageStore::inspect($w->root . '/pixel.png', '');
        (new ImageStore($root, $imageRoot))->put($w->root . '/pixel.png', $present);
        $missing = ['sha256' => str_repeat('a', 64), 'type' => 'jpg', 'bytes' => 1000, 'width' => 10, 'height' => 10, 'description' => ''];
        $damaged = ['sha256' => str_repeat('b', 64), 'type' => 'png', 'bytes' => 12, 'width' => 1, 'height' => 1, 'description' => ''];
        file_put_contents($imageRoot . '/' . ImageReference::filename($damaged), 'not an image');
        foreach (['present' => $present, 'shared-a' => $missing, 'shared-b' => $missing, 'damaged' => $damaged] as $id => $ref) {
            $w->put($root . '/records/posts/' . $id . '.txt', $w->post($id, '', 'Body ' . $id . "\n" . ImageReference::line($ref)));
        }
        $w->put($root . '/records/posts/plain.txt', $w->post('plain'));
        $w->git($root);
        return [$w, $root, $imageRoot, ['present' => $present, 'missing' => $missing, 'damaged' => $damaged]];
    }

    private function sorted(array $values): array
    {
        sort($values);
        return $values;
    }
}
