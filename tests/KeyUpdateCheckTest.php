<?php

declare(strict_types=1);

use ForumRewrite\Security\KeyUpdateCheck;
use ForumRewrite\Security\OpenPgpKeyInspector;

require __DIR__ . '/../autoload.php';

/** agent_dm_keys Stage 3: a key may only gain validly bound subkeys. Refusals first. */
final class KeyUpdateCheckTest
{
    /** @var array<string,string> */
    private static array $keys = [];

    /** Signing-only key, the same key with a cv25519 subkey, and another key with its own subkey. */
    private function keys(): array
    {
        if (self::$keys !== []) {
            return self::$keys;
        }
        foreach (['alice', 'mallory'] as $name) {
            $out = [];
            $lines = [];
            $home = sys_get_temp_dir() . '/keyupdate-test-' . bin2hex(random_bytes(4));
            mkdir($home, 0700, true);
            $gpg = 'gpg --batch --no-tty --homedir ' . escapeshellarg($home) . ' --passphrase "" --pinentry-mode loopback';
            exec($gpg . ' --quick-generate-key ' . $name . ' ed25519 sign 0 2>&1', $out, $code);
            assertSame(0, $code, implode("\n", $out));
            self::$keys[$name] = (string) shell_exec($gpg . ' --armor --export ' . $name . ' 2>/dev/null');
            exec($gpg . ' --list-keys --with-colons ' . $name . ' 2>/dev/null', $lines);
            $fingerprint = '';
            foreach ($lines as $line) {
                if (str_starts_with($line, 'fpr:')) { $fingerprint = explode(':', $line)[9]; break; }
            }
            exec($gpg . ' --quick-add-key ' . escapeshellarg($fingerprint) . ' cv25519 encr 0 2>&1', $out, $code);
            assertSame(0, $code, implode("\n", $out));
            self::$keys[$name . '+sub'] = (string) shell_exec($gpg . ' --armor --export ' . $name . ' 2>/dev/null');
            exec('rm -rf ' . escapeshellarg($home));
        }

        return self::$keys;
    }

    /** @param list<array{tag:int,body:string}> $packets */
    private function armor(array $packets): string
    {
        $binary = '';
        foreach ($packets as $packet) {
            $length = strlen($packet['body']);
            $header = $length < 192 ? chr($length)
                : ($length < 8384 ? chr((($length - 192) >> 8) + 192) . chr(($length - 192) & 0xFF) : "\xFF" . pack('N', $length));
            $binary .= chr(0xC0 | $packet['tag']) . $header . $packet['body'];
        }

        return "-----BEGIN PGP PUBLIC KEY BLOCK-----\n\n" . chunk_split(base64_encode($binary), 64, "\n") . "-----END PGP PUBLIC KEY BLOCK-----\n";
    }

    private function refusal(string $current, string $updated): string
    {
        try {
            (new KeyUpdateCheck())->check($current, $updated);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        return 'accepted';
    }

    public function testRefusesASubkeyBoundByAnotherKey(): void
    {
        $keys = $this->keys();
        $inspector = new OpenPgpKeyInspector();
        $alice = $inspector->packets($keys['alice']);
        $mallory = $inspector->packets($keys['mallory+sub']);
        $subkeyAt = array_key_first(array_filter($mallory, static fn ($packet) => $packet['tag'] === 14));
        $grafted = $this->armor(array_merge($alice, array_slice($mallory, $subkeyAt)));

        assertSame('Key update refused: a new subkey is not validly bound to the primary key.', $this->refusal($keys['alice'], $grafted));
    }

    public function testRefusesAnUpdateThatDropsAPacket(): void
    {
        $keys = $this->keys();
        $packets = (new OpenPgpKeyInspector())->packets($keys['alice+sub']);
        $withoutUserIdSignature = array_values(array_filter($packets, static fn ($packet, $index) => $index !== 2, ARRAY_FILTER_USE_BOTH));

        assertSame('Key update refused: the updated key drops or changes parts of the current key.', $this->refusal($keys['alice'], $this->armor($withoutUserIdSignature)));
    }

    public function testRefusesADifferentPrimaryKey(): void
    {
        $keys = $this->keys();

        assertSame('Key update refused: the updated key has a different primary key.', $this->refusal($keys['alice'], $keys['mallory+sub']));
    }

    public function testRefusesAnUpdateWithNothingNew(): void
    {
        $keys = $this->keys();

        assertSame('Key update refused: nothing new to add.', $this->refusal($keys['alice'], $keys['alice']));
    }

    public function testRefusesAddedPacketsThatAreNotSubkeys(): void
    {
        $keys = $this->keys();
        $packets = (new OpenPgpKeyInspector())->packets($keys['alice']);
        $extraUserId = array_merge($packets, [['tag' => 13, 'body' => 'someone else']]);

        assertSame('Key update refused: only new subkeys can be added.', $this->refusal($keys['alice'], $this->armor($extraUserId)));
    }

    public function testAcceptsTheSameKeyWithAnEncryptionSubkey(): void
    {
        $keys = $this->keys();
        $result = (new KeyUpdateCheck())->check($keys['alice'], $keys['alice+sub']);

        assertSame(1, $result['added_subkeys']);
        assertSame((new OpenPgpKeyInspector())->inspect($keys['alice'])['fingerprint'], $result['fingerprint']);
        assertSame(true, (new OpenPgpKeyInspector())->canEncrypt($keys['alice+sub']));
    }
}
