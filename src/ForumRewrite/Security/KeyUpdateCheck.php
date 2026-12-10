<?php

declare(strict_types=1);

namespace ForumRewrite\Security;

use RuntimeException;

/**
 * Decides whether a registered public key may be replaced by an updated copy of itself: the
 * same primary key, every old packet kept, and the only additions are subkeys that the primary
 * key has validly bound. This is how a key gains an encryption subkey (turns on private
 * messages) without changing its fingerprint. Each refusal says why.
 */
final class KeyUpdateCheck
{
    public function __construct(private readonly OpenPgpKeyInspector $inspector = new OpenPgpKeyInspector())
    {
    }

    /** @return array{fingerprint:string,added_subkeys:int} */
    public function check(string $currentArmor, string $updatedArmor): array
    {
        $current = $this->inspector->packets($currentArmor);
        $updated = $this->inspector->packets($updatedArmor);
        if ($current === null || $updated === null) {
            throw new RuntimeException('Key update refused: a key could not be read.');
        }
        if (($current[0]['tag'] ?? null) !== 6 || ($updated[0]['tag'] ?? null) !== 6 || $current[0]['body'] !== $updated[0]['body']) {
            throw new RuntimeException('Key update refused: the updated key has a different primary key.');
        }

        // Every current packet must still be there, in order; anything else must be a subkey and its signatures.
        $index = 0;
        $added = [];
        foreach ($updated as $packet) {
            if ($index < count($current) && $packet['tag'] === $current[$index]['tag'] && $packet['body'] === $current[$index]['body']) {
                $index++;
                continue;
            }
            $added[] = $packet;
        }
        if ($index !== count($current)) {
            throw new RuntimeException('Key update refused: the updated key drops or changes parts of the current key.');
        }
        $newSubkeys = 0;
        $afterSubkey = false;
        foreach ($added as $packet) {
            if ($packet['tag'] === 14) {
                $newSubkeys++;
                $afterSubkey = true;
            } elseif ($packet['tag'] !== 2 || !$afterSubkey) {
                throw new RuntimeException('Key update refused: only new subkeys can be added.');
            }
        }
        if ($newSubkeys === 0) {
            throw new RuntimeException('Key update refused: nothing new to add.');
        }

        // gpg drops a subkey whose binding signature isn't valid for this primary key.
        $listed = $this->listedSubkeys($updatedArmor);
        $expected = count(array_filter($updated, static fn (array $packet): bool => $packet['tag'] === 14));
        if ($listed !== $expected) {
            throw new RuntimeException('Key update refused: a new subkey is not validly bound to the primary key.');
        }

        return ['fingerprint' => $this->inspector->inspectPublicOnly($updatedArmor)['fingerprint'], 'added_subkeys' => $newSubkeys];
    }

    private function listedSubkeys(string $armor): int
    {
        $home = sys_get_temp_dir() . '/forum-rewrite-keyupdate-' . bin2hex(random_bytes(6));
        mkdir($home, 0700, true);
        try {
            file_put_contents($home . '/key.asc', $armor);
            $gpg = 'gpg --batch --no-tty --homedir ' . escapeshellarg($home);
            exec($gpg . ' --import ' . escapeshellarg($home . '/key.asc') . ' 2>&1', $ignored, $code);
            if ($code !== 0) {
                throw new RuntimeException('Key update refused: gpg could not import the updated key.');
            }
            exec($gpg . ' --list-keys --with-colons 2>/dev/null', $lines);

            return count(array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'sub:')));
        } finally {
            GpgHomeCleaner::dispose($home);
        }
    }
}
