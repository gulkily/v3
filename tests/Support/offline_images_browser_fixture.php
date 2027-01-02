<?php

declare(strict_types=1);

// Fixture steps for tests/browser/offline_images.mjs. Run as:
//   php tests/Support/offline_images_browser_fixture.php <step> <repository> <image root> [arguments]
// Each step prints one line the test reads.

require __DIR__ . '/../../autoload.php';

use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;
use ForumRewrite\Images\ThumbnailStore;
use ForumRewrite\Offline\OfflineImagePacks;

[, $step, $repository, $imageRoot] = $argv;
$arguments = array_slice($argv, 4);
$store = new ImageStore($repository, $imageRoot);
$packs = new OfflineImagePacks($store);

/** A distinct photo-like PNG, stored as an original. */
$picture = static function (int $number) use ($store, $imageRoot): array {
    if (!is_dir($imageRoot)) mkdir($imageRoot, 0700, true);
    $image = imagecreatetruecolor(600, 400);
    mt_srand($number);
    for ($y = 0; $y < 400; $y += 4) {
        for ($x = 0; $x < 600; $x += 4) {
            imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, imagecolorallocate($image, ($x + $number * 37) % 256, ($y + mt_rand(0, 40)) % 256, ($number * 53) % 256));
        }
    }
    $path = sys_get_temp_dir() . '/offline-images-fixture-' . bin2hex(random_bytes(6)) . '.png';
    imagepng($image, $path);
    $reference = ImageStore::inspect($path, 'Picture ' . $number);
    $store->put($path, $reference);
    unlink($path);
    return $reference;
};

switch ($step) {
    case 'post':
        // A thread with an image, as a canonical record (commit it before the server starts).
        $number = (int) $arguments[0];
        $reference = $picture($number);
        file_put_contents($repository . '/records/posts/picture-' . $number . '.txt',
            'Post-ID: picture-' . $number . "\nCreated-At: 2026-07-0" . $number . "T00:00:00Z\nBoard-Tags: general\nSubject: Picture " . $number . "\n\nLook at picture " . $number . ".\n" . ImageReference::line($reference) . "\n");
        echo $reference['sha256'], "\n";
        break;
    case 'add':
        // A new image goes straight to the newest pack, as the pack step does after a publish.
        $reference = $picture((int) $arguments[0]);
        $packs->add($reference, (new ThumbnailStore($store))->path($reference, 'tile'));
        echo $reference['sha256'], "\n";
        break;
    case 'filler':
        // A large entry, to fill a pack without making hundreds of pictures.
        $name = hash('sha256', 'filler-' . $arguments[0]);
        $path = sys_get_temp_dir() . '/offline-images-filler-' . bin2hex(random_bytes(6)) . '.webp';
        file_put_contents($path, random_bytes((int) $arguments[1]));
        $packs->add(['sha256' => $name, 'type' => 'jpg', 'bytes' => 1000, 'width' => 10, 'height' => 10, 'description' => ''], $path);
        unlink($path);
        echo $name, "\n";
        break;
    case 'remove':
        // As an operator's removal does: the original, its copies and its pack copy.
        $removed = 'absent';
        foreach ($store->inventory() as $name => $reference) {
            if (str_starts_with($name, $arguments[0])) {
                $removed = $store->remove($reference + ['description' => '']) ? 'removed' : 'absent';
            }
        }
        echo $removed, "\n";
        break;
    case 'append':
        // Raw bytes on the end of the newest pack: a cut-off entry, or a line that is not an entry.
        file_put_contents($packs->root . '/' . $packs->newest() . '.pack', base64_decode($arguments[0]), FILE_APPEND);
        echo $packs->size($packs->newest()), "\n";
        break;
    case 'truncate':
        $handle = fopen($packs->root . '/' . $packs->newest() . '.pack', 'r+b');
        ftruncate($handle, (int) $arguments[0]);
        fclose($handle);
        echo $packs->size($packs->newest()), "\n";
        break;
    case 'state':
        echo $packs->newest(), ' ', $packs->size(max(1, $packs->newest())), "\n";
        break;
    default:
        fwrite(STDERR, "Unknown step\n");
        exit(1);
}
