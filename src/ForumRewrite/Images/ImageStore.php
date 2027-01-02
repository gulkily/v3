<?php

declare(strict_types=1);

namespace ForumRewrite\Images;

use RuntimeException;

/** Instance-private immutable files. Mutations must hold the instance write lock. */
final class ImageStore
{
    public const MAX_TOTAL_BYTES = 256 * 1024 * 1024;
    public const MAX_OBJECTS = 1024;
    public readonly string $root;

    public function __construct(string $repositoryRoot, ?string $root = null)
    {
        $configured = $root ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_IMAGE_ROOT') ?: dirname($repositoryRoot) . '/' . basename($repositoryRoot) . '-images');
        if (!str_starts_with($configured, '/') || str_contains($configured, '..') || str_contains($configured, "\0")) {
            throw new RuntimeException('Image root must be an absolute private directory without parent traversal.');
        }
        $this->root = rtrim($configured, '/');
        for ($path = $this->root; $path !== '/'; $path = dirname($path)) {
            if (is_link($path)) {
                throw new RuntimeException('Image root must not contain symlinks.');
            }
        }
        $public = dirname(__DIR__, 3) . '/public';
        foreach ([$repositoryRoot, $public, (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')] as $unsafe) {
            $unsafe = rtrim($unsafe, '/');
            if ($unsafe !== '' && ($this->root === $unsafe || str_starts_with($this->root, $unsafe . '/') || str_starts_with($unsafe, $this->root . '/'))) {
                throw new RuntimeException('Image root must be separate from repository and web roots.');
            }
        }
    }

    public static function inspect(string $path, string $description): array
    {
        clearstatcache(true, $path);
        if (!is_link($path) && !file_exists($path)) {
            throw new ImageProblem(ImageProblem::MISSING, 'Image file is missing.');
        }
        if (is_link($path) || !is_file($path)) {
            throw new ImageProblem(ImageProblem::UNSAFE, 'Image is not a regular file.');
        }
        if (filesize($path) > ImageReference::MAX_BYTES) {
            throw new ImageProblem(ImageProblem::OVERSIZED, 'Image must be a regular JPEG/PNG of at most 5 MiB.');
        }
        if (!is_readable($path)) {
            throw new ImageProblem(ImageProblem::UNREADABLE, 'Image file cannot be read.');
        }
        $size = @getimagesize($path);
        if ($size === false || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw new ImageProblem(ImageProblem::UNSUPPORTED, 'Image is not a supported JPEG/PNG.');
        }
        return ImageReference::validate(['sha256' => hash_file('sha256', $path), 'type' => $size[2] === IMAGETYPE_PNG ? 'png' : 'jpg', 'bytes' => filesize($path), 'width' => $size[0], 'height' => $size[1], 'description' => $description]);
    }

    public function validateUpload(string $source, array $reference): void
    {
        if (self::inspect($source, $reference['description']) !== ImageReference::validate($reference)) {
            throw new RuntimeException('Image bytes do not match the signed reference.');
        }
        $inventory = $this->inventory();
        $name = ImageReference::filename($reference);
        if (!isset($inventory[$name]) && (count($inventory) >= self::MAX_OBJECTS || array_sum(array_column($inventory, 'bytes')) + $reference['bytes'] > self::MAX_TOTAL_BYTES)) {
            throw new RuntimeException('Image store capacity reached (256 MiB / 1024 images).');
        }
    }

    public function put(string $source, array $reference): void
    {
        $this->validateUpload($source, $reference);
        $this->write($source, $reference);
    }

    /**
     * Add several images with one inventory read. Each source must match its
     * reference exactly; existing images are verified, never overwritten.
     * Images that would exceed the capacity limit are skipped as full.
     *
     * @param list<array{source:string, reference:array}> $items
     * @return array{added:list<string>, present:list<string>, mismatched:list<string>, full:list<string>}
     */
    public function putAll(array $items): array
    {
        $inventory = $this->inventory();
        $count = count($inventory);
        $bytes = array_sum(array_column($inventory, 'bytes'));
        $result = ['added' => [], 'present' => [], 'mismatched' => [], 'full' => []];
        foreach ($items as $item) {
            $reference = ImageReference::validate($item['reference']);
            $name = ImageReference::filename($reference);
            if (isset($inventory[$name])) { $result['present'][] = $name; continue; }
            try {
                $matches = self::inspect($item['source'], $reference['description']) === $reference;
            } catch (RuntimeException) {
                $matches = false;
            }
            if (!$matches) { $result['mismatched'][] = $name; continue; }
            if ($count >= self::MAX_OBJECTS || $bytes + $reference['bytes'] > self::MAX_TOTAL_BYTES) {
                $result['full'][] = $name;
                continue;
            }
            $this->write($item['source'], $reference);
            $inventory[$name] = ['bytes' => $reference['bytes']];
            $count++;
            $bytes += $reference['bytes'];
            $result['added'][] = $name;
        }
        return $result;
    }

    private function write(string $source, array $reference): void
    {
        $this->ensureRoot();
        $target = $this->root . '/' . ImageReference::filename($reference);
        if (is_file($target)) {
            $this->resolve($reference);
            return;
        }
        $temp = tempnam($this->root, '.upload-');
        if ($temp === false) {
            throw new RuntimeException('Unable to stage image.');
        }
        try {
            if (!copy($source, $temp) || !chmod($temp, 0600) || !rename($temp, $target)) {
                throw new RuntimeException('Unable to save image; preserve the draft and retry.');
            }
        } finally {
            if (is_file($temp)) { unlink($temp); }
        }
    }

    public function resolve(array $reference): string
    {
        $name = ImageReference::filename($reference);
        $path = $this->root . '/' . $name;
        try {
            $found = self::inspect($path, $reference['description']);
        } catch (ImageProblem $problem) {
            throw $problem->about($name);
        }
        if ($found !== ImageReference::validate($reference)) {
            throw new ImageProblem(ImageProblem::MISMATCH, 'Image ' . $name . ': bytes or details do not match the post; restore from a verified image backup.', $name);
        }
        return $path;
    }

    /**
     * Cheap presence check for list thumbnails: the stored file exists with the
     * referenced size. Serving the image (ImageController) still verifies the
     * checksum, so this never hashes files on list pages.
     */
    public function isPresent(array $reference): bool
    {
        $path = $this->root . '/' . ImageReference::filename($reference);
        return !is_link($path) && is_file($path) && filesize($path) === ImageReference::validate($reference)['bytes'];
    }

    /**
     * Deletes a stored original, its cached thumbnails, any published copies and its offline pack copy. The caller must hold the publication
     * lock and must already have checked that no remaining record references the image.
     * Returns false when the original was not stored.
     */
    public function remove(array $reference): bool
    {
        $name = ImageReference::filename($reference);
        $path = $this->root . '/' . $name;
        $present = !is_link($path) && is_file($path);
        if ($present && !unlink($path)) throw new RuntimeException('Cannot remove image ' . $name);
        $thumbs = $this->root . '-thumbs';
        if (is_dir($thumbs) && !is_link($thumbs)) {
            foreach (glob($thumbs . '/' . ImageReference::validate($reference)['sha256'] . '-*') ?: [] as $thumb) {
                if (is_file($thumb) && !is_link($thumb)) @unlink($thumb);
            }
        }
        // Copies published for direct serving go with it, so its addresses stop answering at once.
        PublishedImages::forProject()->removeImage(ImageReference::validate($reference)['sha256']);
        // The copy saved for the offline web app is blanked in its pack, in place, so it stops being served at once.
        (new \ForumRewrite\Offline\OfflineImagePacks($this))->blank(ImageReference::validate($reference)['sha256']);
        return $present;
    }

    public function inventory(): array
    {
        if (!is_dir($this->root)) { return []; }
        $result = [];
        foreach (scandir($this->root) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_starts_with($name, '.upload-')) { continue; }
            if (!preg_match('/^([a-f0-9]{64})\.(png|jpg)$/D', $name, $m)) {
                throw new RuntimeException('Unexpected entry in image store: ' . $name);
            }
            try { $r = self::inspect($this->root . '/' . $name, 'Inventory'); }
            catch (ImageProblem $problem) { throw $problem->about($name); }
            if ($r['sha256'] !== $m[1] || $r['type'] !== $m[2]) {
                throw new RuntimeException('Image store checksum mismatch: ' . $name);
            }
            unset($r['description']);
            $result[$name] = $r;
            if (count($result) > self::MAX_OBJECTS || array_sum(array_column($result, 'bytes')) > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('Image store exceeds supported export capacity.');
            }
        }
        ksort($result);
        return $result;
    }

    /**
     * Cheap listing for freshness identity only: content-addressed filenames and
     * sizes, without reading or re-hashing image bytes. Trusts the filename, which
     * is the content sha256 (enforced on write and re-verified by inventory() on
     * the build path). Use inventory() — not this — wherever integrity matters.
     *
     * @return array<string, array{sha256:string,bytes:int}>
     */
    public function identityListing(): array
    {
        if (!is_dir($this->root)) { return []; }
        $result = [];
        foreach (scandir($this->root) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_starts_with($name, '.upload-')) { continue; }
            if (!preg_match('/^([a-f0-9]{64})\.(png|jpg)$/D', $name, $m)) {
                throw new RuntimeException('Unexpected entry in image store: ' . $name);
            }
            $bytes = filesize($this->root . '/' . $name);
            if ($bytes === false) { throw new RuntimeException('Cannot size image store entry: ' . $name); }
            $result[$name] = ['sha256' => $m[1], 'bytes' => $bytes];
        }
        ksort($result);
        return $result;
    }

    private function ensureRoot(): void
    {
        if (!is_dir($this->root) && !mkdir($this->root, 0700, true) && !is_dir($this->root)) {
            throw new RuntimeException('Unable to create private image store.');
        }
    }
}
