<?php

declare(strict_types=1);

namespace ForumRewrite\Write;

use RuntimeException;

/**
 * Pollyanna messages whose public key is not on the site yet
 * (docs/concepts/pollyanna_message.md). A message waits here, unchecked and
 * unpublished, until its key is pasted; operators see the list on /staged/.
 *
 * Lives outside the records tree, the read model and every export, like the
 * staged-post and held-port stores. StagedSubmissionStore does not fit: it is
 * keyed by post ID and author identity, and a waiting message has neither.
 * One folder per message: `message.txt` holds the pasted bytes and `held.txt`
 * holds `Key: value` lines.
 */
final class HeldPollyannaStore
{
    public const LIFETIME_SECONDS = 30 * 86400;
    public const MAX_HELD = 200;

    public function __construct(private readonly string $directory) {}

    /** Keeps a message and returns its short ID. A message already held returns the same ID. */
    public function hold(string $bytes, string $keyId, string $title, int $now): string
    {
        $this->expire($now);
        $id = substr(hash('sha256', $bytes), 0, 12);
        if ($this->find($id) !== null) {
            return $id;
        }
        if (count($this->ids()) >= self::MAX_HELD) {
            throw new RuntimeException('Too many messages are waiting for keys. Paste the public key first, then the message.');
        }
        $folder = $this->directory . '/' . $id;
        if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
            throw new RuntimeException('Unable to keep the message.');
        }
        if (file_put_contents($folder . '/message.txt', $bytes, LOCK_EX) === false
            || file_put_contents($folder . '/held.txt', self::meta($now, $keyId, $title, ''), LOCK_EX) === false) {
            throw new RuntimeException('Unable to keep the message.');
        }

        return $id;
    }

    /** @return array{id:string, bytes:string, key_id:string, title:string, held_at:string, error:string}|null */
    public function find(string $id): ?array
    {
        if (preg_match('/^[a-f0-9]{12}$/D', $id) !== 1) {
            return null;
        }
        $bytes = @file_get_contents($this->directory . '/' . $id . '/message.txt');
        $meta = @file_get_contents($this->directory . '/' . $id . '/held.txt');
        if ($bytes === false || $meta === false) {
            return null;
        }
        $fields = [];
        foreach (explode("\n", $meta) as $line) {
            if (str_contains($line, ': ')) {
                [$key, $value] = explode(': ', $line, 2);
                $fields[$key] = $value;
            }
        }

        return ['id' => $id, 'bytes' => $bytes, 'key_id' => $fields['Key-ID'] ?? '', 'title' => $fields['Title'] ?? '',
            'held_at' => $fields['Held-At'] ?? '', 'error' => $fields['Error'] ?? ''];
    }

    /** @return list<array{id:string, bytes:string, key_id:string, title:string, held_at:string, error:string}> oldest first */
    public function forKey(string $keyId, int $now): array
    {
        return array_values(array_filter(array_reverse($this->all($now)), static fn (array $item): bool => $item['key_id'] === strtoupper($keyId)));
    }

    /** Records why a release failed; the message stays held. */
    public function recordError(string $id, string $message): void
    {
        $held = $this->find($id);
        if ($held === null) {
            return;
        }
        $at = strtotime($held['held_at']) ?: time();
        file_put_contents($this->directory . '/' . $id . '/held.txt', self::meta($at, $held['key_id'], $held['title'], $message), LOCK_EX);
    }

    public function discard(string $id): void
    {
        if (preg_match('/^[a-f0-9]{12}$/D', $id) !== 1) {
            return;
        }
        foreach (['message.txt', 'held.txt'] as $file) {
            @unlink($this->directory . '/' . $id . '/' . $file);
        }
        @rmdir($this->directory . '/' . $id);
    }

    /** @return list<array{id:string, bytes:string, key_id:string, title:string, held_at:string, error:string}> newest first */
    public function all(int $now): array
    {
        $this->expire($now);
        $items = array_values(array_filter(array_map(fn (string $id): ?array => $this->find($id), $this->ids())));
        usort($items, static fn (array $a, array $b): int => strcmp($b['held_at'], $a['held_at']) ?: strcmp($a['id'], $b['id']));

        return $items;
    }

    private static function meta(int $at, string $keyId, string $title, string $error): string
    {
        $line = static fn (string $value): string => mb_substr(trim(str_replace(["\r", "\n"], ' ', $value)), 0, 300);

        return 'Held-At: ' . gmdate('Y-m-d\TH:i:s\Z', $at) . "\nKey-ID: " . strtoupper($keyId) . "\nTitle: " . $line($title) . "\n"
            . ($error !== '' ? 'Error: ' . $line($error) . "\n" : '');
    }

    private function expire(int $now): void
    {
        foreach ($this->ids() as $id) {
            $held = $this->find($id);
            $at = $held === null ? false : strtotime($held['held_at']);
            if ($held === null || $at === false || $at < $now - self::LIFETIME_SECONDS) {
                $this->discard($id);
            }
        }
    }

    /** @return list<string> */
    private function ids(): array
    {
        $ids = [];
        foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (preg_match('/^[a-f0-9]{12}$/D', basename($folder)) === 1) {
                $ids[] = basename($folder);
            }
        }

        return $ids;
    }
}
