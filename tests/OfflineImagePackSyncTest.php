<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;
use ForumRewrite\Offline\OfflineImagePacks;
use ForumRewrite\Offline\OfflineImagePackSync;

final class OfflineImagePackSyncTest
{
    public function testFirstRunTakesTheNewestImagesOldestFirst(): void
    {
        [$base, $store, $packs] = $this->setUp();
        try {
            $references = [];
            foreach ([1, 2, 3, 4, 5] as $number) {
                $references[$number] = $this->store($base, $store, $number);
            }
            $archive = $this->archive($base, $references);
            // Room for three on the first run: images 1 and 2 are set aside, 3 to 5 go in, oldest first.
            $result = (new OfflineImagePackSync($store, $packs, null, 3, 20))->sync($archive);
            assertSame(['added' => 3, 'waiting' => 0, 'set_aside' => 2, 'failed' => 0], $result);
            assertSame([$references[3]['sha256'], $references[4]['sha256'], $references[5]['sha256']], array_column($packs->entries(1), 'sha256'));
            assertSame(true, $packs->known($references[1]['sha256']));
            assertSame(false, $packs->has($references[1]['sha256']));
            // The copy in the pack is the tile the site already serves.
            $entry = $packs->entries(1)[0];
            $tile = (new \ForumRewrite\Images\ThumbnailStore($store))->path($references[3], 'tile');
            assertSame(file_get_contents($tile), substr($packs->read(1), $entry['offset'], $entry['length']));

            // A second run with nothing new adds nothing and changes no byte.
            $before = $packs->read(1);
            assertSame(['added' => 0, 'waiting' => 0, 'set_aside' => 0, 'failed' => 0], (new OfflineImagePackSync($store, $packs, null, 3, 20))->sync($archive));
            assertSame($before, $packs->read(1));

            // A new image is added to the end; the images set aside stay out.
            $references[6] = $this->store($base, $store, 6);
            $archive = $this->archive($base, $references);
            assertSame(1, (new OfflineImagePackSync($store, $packs, null, 3, 20))->sync($archive)['added']);
            assertSame($before, substr($packs->read(1), 0, strlen($before)));
            assertSame($references[6]['sha256'], $packs->entries(1)[3]['sha256']);
        } finally {
            $this->removeTree($base);
        }
    }

    public function testRunAddsAtMostTheLimitAndTheNextRunContinues(): void
    {
        [$base, $store, $packs] = $this->setUp();
        try {
            $references = [];
            foreach ([1, 2, 3, 4, 5] as $number) {
                $references[$number] = $this->store($base, $store, $number);
            }
            $archive = $this->archive($base, $references);
            assertSame(['added' => 2, 'waiting' => 3, 'set_aside' => 0, 'failed' => 0], (new OfflineImagePackSync($store, $packs, null, 96, 2))->sync($archive));
            assertSame(['added' => 2, 'waiting' => 1, 'set_aside' => 0, 'failed' => 0], (new OfflineImagePackSync($store, $packs, null, 96, 2))->sync($archive));
            assertSame(1, (new OfflineImagePackSync($store, $packs, null, 96, 2))->sync($archive)['added']);
            $order = array_map(static fn (int $number): string => $references[$number]['sha256'], [1, 2, 3, 4, 5]);
            assertSame($order, array_column($packs->entries(1), 'sha256'));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testFullPackClosesAndARemovedImageIsNotAddedAgain(): void
    {
        [$base, $store, $packs] = $this->setUp(1);
        try {
            $references = [1 => $this->store($base, $store, 1), 2 => $this->store($base, $store, 2)];
            $archive = $this->archive($base, $references);
            // A pack limit of one byte: each copy is larger than a pack, so nothing is added.
            assertSame(['added' => 0, 'waiting' => 0, 'set_aside' => 0, 'failed' => 2], (new OfflineImagePackSync($store, $packs))->sync($archive));
        } finally {
            $this->removeTree($base);
        }
        [$base, $store, $packs] = $this->setUp(600);
        try {
            $references = [];
            foreach ([1, 2, 3] as $number) {
                $references[$number] = $this->store($base, $store, $number);
            }
            $archive = $this->archive($base, $references);
            (new OfflineImagePackSync($store, $packs))->sync($archive);
            assertTrue($packs->newest() >= 2);
            $first = $packs->read(1);
            // ImageStore::remove clears the original and blanks the pack copy; the archive still names it until the next publish.
            $copy = substr($first, $packs->entries(1)[0]['offset'], $packs->entries(1)[0]['length']);
            assertSame(true, $store->remove($references[1]));
            assertSame(strlen($first), $packs->size(1));
            assertSame('Blank', $packs->entries(1)[0]['kind']);
            foreach (range(1, $packs->newest()) as $pack) {
                assertSame(false, str_contains($packs->read($pack), $copy));
            }
            $newest = $packs->entries($packs->newest());
            assertSame(['Gone', $references[1]['sha256']], [$newest[count($newest) - 1]['kind'], $newest[count($newest) - 1]['sha256']]);
            // An image in the newest pack is removed the same way, and removing with no pack copy is quiet.
            assertSame(true, $store->remove($references[3]));
            assertSame(false, $packs->has($references[3]['sha256']));
            assertSame(false, $store->remove($references[3]));
            assertSame(0, (new OfflineImagePackSync($store, $packs))->sync($archive)['added']);
            assertSame(false, $packs->has($references[1]['sha256']));
        } finally {
            $this->removeTree($base);
        }
    }

    public function testAfterArchiveReportsASourceWithoutARepository(): void
    {
        assertSame('none: the archive source has no repository', OfflineImagePackSync::afterArchive('/nonexistent.sqlite3', null, dirname(__DIR__)));
    }

    public function testAfterArchiveFollowsTheFlag(): void
    {
        $base = sys_get_temp_dir() . '/forum-offline-pack-flag-' . bin2hex(random_bytes(6));
        mkdir($base . '/repository', 0700, true);
        $flag = \ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::OFFLINE_IMAGES_ENABLED;
        $old = getenv($flag);
        $oldImages = getenv('FORUM_IMAGE_CONTENT_ENABLED');
        try {
            // The default image root is beside the repository, as on a real instance.
            $store = new ImageStore($base . '/repository');
            $packs = new OfflineImagePacks($store);
            $archive = $this->archive($base, [1 => $this->store($base, $store, 1)]);
            putenv($flag);
            putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
            assertSame('added 1, waiting 0, set aside 0, failed 0', OfflineImagePackSync::afterArchive($archive, $base . '/repository', dirname(__DIR__)));
            assertSame(1, $packs->newest());
            putenv($flag . '=false');
            assertSame('off', OfflineImagePackSync::afterArchive($archive, $base . '/repository', dirname(__DIR__)));
            assertSame(0, $packs->newest());
            assertSame(false, $packs->started());
            // With image attachments off, the site shows no images, so no pack is kept either.
            putenv($flag);
            assertSame('added 1, waiting 0, set aside 0, failed 0', OfflineImagePackSync::afterArchive($archive, $base . '/repository', dirname(__DIR__)));
            putenv('FORUM_IMAGE_CONTENT_ENABLED=false');
            assertSame('off', OfflineImagePackSync::afterArchive($archive, $base . '/repository', dirname(__DIR__)));
            assertSame(0, $packs->newest());
        } finally {
            $old === false ? putenv($flag) : putenv($flag . '=' . $old);
            $oldImages === false ? putenv('FORUM_IMAGE_CONTENT_ENABLED') : putenv('FORUM_IMAGE_CONTENT_ENABLED=' . $oldImages);
            $this->removeTree($base);
        }
    }

    /** @return array{0:string,1:ImageStore,2:OfflineImagePacks} */
    private function setUp(?int $packBytes = null): array
    {
        $base = sys_get_temp_dir() . '/forum-offline-pack-sync-' . bin2hex(random_bytes(6));
        mkdir($base, 0700, true);
        $store = new ImageStore($base . '/repository', $base . '/images');
        return [$base, $store, new OfflineImagePacks($store, $packBytes)];
    }

    /** A small distinct PNG, stored as an original. */
    private function store(string $base, ImageStore $store, int $number): array
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, $number * 40 % 256, 90, 200));
        imagefilledrectangle($image, $number, $number, $number + 8, $number + 8, imagecolorallocate($image, 255, 255, 255));
        $path = $base . '/source-' . $number . '.png';
        imagepng($image, $path);
        $reference = ImageStore::inspect($path, '');
        $store->put($path, $reference);
        return $reference;
    }

    /** @param array<int,array> $references post number => image reference */
    private function archive(string $base, array $references): string
    {
        $path = $base . '/archive-' . bin2hex(random_bytes(4)) . '.sqlite3';
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('CREATE TABLE posts (post_id TEXT PRIMARY KEY, created_at TEXT, body TEXT)');
        $insert = $pdo->prepare('INSERT INTO posts (post_id, created_at, body) VALUES (?, ?, ?)');
        // Inserted newest first, to show that the post date sets the order.
        foreach (array_reverse($references, true) as $number => $reference) {
            $insert->execute(['post-' . $number, sprintf('2027-01-%02dT00:00:00Z', $number), "Text\n" . ImageReference::line($reference)]);
        }
        $insert->execute(['post-text', '2027-01-31T00:00:00Z', 'No image here']);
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
