<?php

declare(strict_types=1);

namespace ForumRewrite\Audio;

use RuntimeException;

/**
 * Instance-private, immutable audio files named by their hash, kept outside Git and outside
 * the web folder, as ImageStore keeps images. Mutations must hold the instance write lock.
 * Its own caps, so audio cannot crowd out images: 512 MiB and 512 files.
 */
final class AudioStore
{
    public const MAX_TOTAL_BYTES = 512 * 1024 * 1024;
    public const MAX_OBJECTS = 512;
    public readonly string $root;

    public function __construct(string $repositoryRoot, ?string $root = null)
    {
        $configured = $root ?? (\ForumRewrite\Support\DeploymentSettings::value('FORUM_AUDIO_ROOT') ?: dirname($repositoryRoot) . '/' . basename($repositoryRoot) . '-audio');
        if (!str_starts_with($configured, '/') || str_contains($configured, '..') || str_contains($configured, "\0")) {
            throw new RuntimeException('Audio root must be an absolute private directory without parent traversal.');
        }
        $this->root = rtrim($configured, '/');
        for ($path = $this->root; $path !== '/'; $path = dirname($path)) {
            if (is_link($path)) {
                throw new RuntimeException('Audio root must not contain symlinks.');
            }
        }
        $public = dirname(__DIR__, 3) . '/public';
        foreach ([$repositoryRoot, $public, (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')] as $unsafe) {
            $unsafe = rtrim($unsafe, '/');
            if ($unsafe !== '' && ($this->root === $unsafe || str_starts_with($this->root, $unsafe . '/') || str_starts_with($unsafe, $this->root . '/'))) {
                throw new RuntimeException('Audio root must be separate from repository and web roots.');
            }
        }
    }

    /** @param array<string, mixed> $reference */
    public function validateUpload(string $source, array $reference): void
    {
        $reference = AudioReference::validate($reference);
        $actual = AudioInspector::inspect($source, $reference['title']);
        // Browsers and the inspector may count MP3 metadata and padding frames differently.
        if ($actual['type'] === 'mp3'
            && abs($actual['milliseconds'] - $reference['milliseconds']) <= AudioReference::uploadMp3PaddingMilliseconds()) {
            $actual['milliseconds'] = $reference['milliseconds'];
        }
        if ($actual !== $reference) {
            throw new RuntimeException('Audio bytes do not match the signed reference.');
        }
        $inventory = $this->listing();
        $name = AudioReference::filename($reference);
        if (!isset($inventory[$name]) && (count($inventory) >= self::MAX_OBJECTS || array_sum($inventory) + $reference['bytes'] > self::MAX_TOTAL_BYTES)) {
            throw new RuntimeException('Audio store capacity reached (512 MiB / 512 files).');
        }
    }

    /** @param array<string, mixed> $reference */
    public function put(string $source, array $reference): void
    {
        $this->validateUpload($source, $reference);
        $this->ensureRoot();
        $target = $this->root . '/' . AudioReference::filename($reference);
        if (is_file($target)) {
            $this->resolve($reference);
            return;
        }
        $temp = tempnam($this->root, '.upload-');
        if ($temp === false) {
            throw new RuntimeException('Unable to stage audio.');
        }
        try {
            if (!copy($source, $temp) || !chmod($temp, 0600) || !rename($temp, $target)) {
                throw new RuntimeException('Unable to save audio; preserve the draft and retry.');
            }
        } finally {
            if (is_file($temp)) { unlink($temp); }
        }
    }

    /**
     * The stored file's path after checking its bytes against the reference.
     *
     * @param array<string, mixed> $reference
     */
    public function resolve(array $reference): string
    {
        $reference = AudioReference::validate($reference);
        $path = $this->root . '/' . AudioReference::filename($reference);
        if (is_link($path) || !is_file($path) || filesize($path) !== $reference['bytes'] || hash_file('sha256', $path) !== $reference['sha256']) {
            throw new RuntimeException('Audio unavailable or damaged.');
        }

        return $path;
    }

    /** Cheap presence check for pages: the file exists with the referenced size. Serving still verifies the hash. */
    public function isPresent(array $reference): bool
    {
        $path = $this->root . '/' . AudioReference::filename($reference);

        return !is_link($path) && is_file($path) && filesize($path) === AudioReference::validate($reference)['bytes'];
    }

    /**
     * Deletes a stored file. The caller must hold the publication lock and must already have
     * checked that no remaining record references it. Returns false when it was not stored.
     */
    public function remove(array $reference): bool
    {
        $name = AudioReference::filename($reference);
        $path = $this->root . '/' . $name;
        $present = !is_link($path) && is_file($path);
        if ($present && !unlink($path)) {
            throw new RuntimeException('Cannot remove audio ' . $name);
        }

        return $present;
    }

    /**
     * Stored files and their sizes, by name. For capacity and Tools; trusts the hashed names.
     *
     * @return array<string, int>
     */
    public function listing(): array
    {
        if (!is_dir($this->root)) { return []; }
        $result = [];
        foreach (scandir($this->root) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_starts_with($name, '.upload-')) { continue; }
            if (!preg_match('/^[a-f0-9]{64}\.(mp3|m4a)$/D', $name)) {
                throw new RuntimeException('Unexpected entry in audio store: ' . $name);
            }
            $result[$name] = (int) filesize($this->root . '/' . $name);
        }
        ksort($result);

        return $result;
    }

    private function ensureRoot(): void
    {
        if (!is_dir($this->root) && !mkdir($this->root, 0700, true) && !is_dir($this->root)) {
            throw new RuntimeException('Unable to create private audio store.');
        }
    }
}
