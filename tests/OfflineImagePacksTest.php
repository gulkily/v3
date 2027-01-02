<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Images\ImageStore;
use ForumRewrite\Offline\OfflineImagePacks;

final class OfflineImagePacksTest
{
    public function testAddReadAndDuplicate(): void
    {
        [$base, $packs] = $this->packs();
        try {
            assertSame(0, $packs->newest());
            assertSame(true, $packs->add($this->reference('a'), $this->copy($base, 'a', 100)));
            assertSame(false, $packs->add($this->reference('a'), $this->copy($base, 'a', 100)));
            assertSame(true, $packs->add($this->reference('b'), $this->copy($base, 'b', 50, 'png')));
            assertSame(1, $packs->newest());
            assertSame(true, $packs->has($this->sha('a')));
            assertSame(false, $packs->has($this->sha('c')));
            $entries = $packs->entries(1);
            assertSame(['Image', 'Image'], array_column($entries, 'kind'));
            assertSame(['webp', 'png'], array_column($entries, 'type'));
            assertSame([100, 50], array_column($entries, 'length'));
            $whole = $packs->read(1);
            assertSame(strlen($whole), $packs->size(1));
            // A device that has the first entry gets only the second.
            $place = $entries[1]['offset'] - strlen('Image ' . $this->sha('b') . " png 50\n");
            assertSame(substr($whole, $place), $packs->read(1, $place));
            assertSame('', $packs->read(1, strlen($whole)));
            assertSame('', $packs->read(2));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testFullPackClosesAndNextStarts(): void
    {
        [$base, $packs] = $this->packs(400);
        try {
            foreach (['a', 'b', 'c', 'd'] as $name) {
                assertSame(true, $packs->add($this->reference($name), $this->copy($base, $name, 100)));
            }
            // Each entry is 100 bytes plus a 79-byte line; two fit in 400 bytes.
            assertSame(2, $packs->newest());
            assertSame(true, $packs->isClosed(1));
            assertSame(false, $packs->isClosed(2));
            assertTrue($packs->size(1) <= 400);
            assertTrue($packs->size(2) <= 400);
            $closed = $packs->read(1);
            assertSame(true, $packs->add($this->reference('e'), $this->copy($base, 'e', 100)));
            assertSame($closed, $packs->read(1));
            assertSame(3, $packs->newest());
            // A copy larger than a pack is refused, and nothing changes.
            assertSame(false, $packs->add($this->reference('f'), $this->copy($base, 'f', 500)));
            assertSame(3, $packs->newest());
            assertSame(false, $packs->has($this->sha('f')));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testBlankZeroesBytesInPlaceAndAddsGoneEntry(): void
    {
        [$base, $packs] = $this->packs(400);
        try {
            foreach (['a', 'b', 'c'] as $name) {
                $packs->add($this->reference($name), $this->copy($base, $name, 100));
            }
            // 'a' is in the closed pack 1; pack 2 is the newest.
            $before = $packs->size(1);
            $newestBefore = $packs->size(2);
            assertSame(true, $packs->blank($this->sha('a')));
            assertSame($before, $packs->size(1));
            assertSame(false, str_contains($packs->read(1), str_repeat('a', 100)));
            assertSame(['Blank', 'Image'], array_column($packs->entries(1), 'kind'));
            assertSame(str_repeat("\0", 100), substr($packs->read(1), $packs->entries(1)[0]['offset'], 100));
            assertSame(false, $packs->has($this->sha('a')));
            $newest = $packs->entries(2);
            assertSame('Gone', $newest[count($newest) - 1]['kind']);
            assertSame($this->sha('a'), $newest[count($newest) - 1]['sha256']);
            assertSame('Gone ' . $this->sha('a') . " - 0\n", $packs->read(2, $newestBefore));
            // A second removal, and a removal of an unknown image, do nothing.
            assertSame(false, $packs->blank($this->sha('a')));
            assertSame(false, $packs->blank($this->sha('z')));
            // An image in the newest pack is blanked the same way.
            assertSame(true, $packs->blank($this->sha('c')));
            assertSame(false, str_contains($packs->read(2), str_repeat('c', 100)));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testBlankWithNoPacksDoesNothing(): void
    {
        [$base, $packs] = $this->packs();
        try {
            assertSame(false, $packs->blank($this->sha('a')));
            assertSame(false, is_dir($packs->root));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testTwoWritersKeepThePackReadable(): void
    {
        [$base, $first] = $this->packs(100000);
        try {
            $second = new OfflineImagePacks(new ImageStore($base . '/repository', $base . '/images'), 100000);
            for ($i = 0; $i < 20; $i++) {
                $name = chr(ord('a') + $i);
                ($i % 2 === 0 ? $first : $second)->add($this->reference($name), $this->copy($base, $name, 64));
                // Both writers try every image; the lock and the index let one win.
                ($i % 2 === 0 ? $second : $first)->add($this->reference($name), $this->copy($base, $name, 64));
            }
            $entries = $first->entries(1);
            assertSame(20, count($entries));
            assertSame(20, count(array_unique(array_column($entries, 'sha256'))));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testRemoveAllAndLimits(): void
    {
        [$base, $packs] = $this->packs();
        try {
            assertSame(1440000, OfflineImagePacks::PACK_BYTES);
            assertSame(['pack_bytes' => 1440000, 'packs_on_device' => 2], $packs->limits());
            $packs->add($this->reference('a'), $this->copy($base, 'a', 10));
            $packs->removeAll();
            assertSame(0, $packs->newest());
            assertSame(false, $packs->has($this->sha('a')));
        } finally {
            $this->removeTree($base);
        }
    }

    /** @return array{0:string,1:OfflineImagePacks} */
    private function packs(?int $packBytes = null): array
    {
        $base = sys_get_temp_dir() . '/forum-offline-packs-' . bin2hex(random_bytes(6));
        mkdir($base . '/copies', 0700, true);
        return [$base, new OfflineImagePacks(new ImageStore($base . '/repository', $base . '/images'), $packBytes)];
    }

    private function sha(string $name): string
    {
        return hash('sha256', $name);
    }

    private function reference(string $name): array
    {
        return ['sha256' => $this->sha($name), 'type' => 'jpg', 'bytes' => 1000, 'width' => 10, 'height' => 10, 'description' => ''];
    }

    private function copy(string $base, string $name, int $bytes, string $type = 'webp'): string
    {
        $path = $base . '/copies/' . $name . '.' . $type;
        file_put_contents($path, str_repeat($name, $bytes));
        return $path;
    }

    private function removeTree(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->removeTree($path . '/' . $entry);
                }
            }
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
}
