<?php

declare(strict_types=1);

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\Security\OpenPgpKeyInspector;
use ForumRewrite\Write\LocalWriteService;

require __DIR__ . '/../autoload.php';

/** agent_dm_keys Stage 3: /api/update_key end to end through the write service. */
final class KeyUpdateWriteTest
{
    public function testRegisteredKeyAddsAnEncryptionSubkeyAndKeepsItsFingerprint(): void
    {
        $this->withRegisteredSigningOnlyKey(function (LocalWriteService $writer, string $root, string $database, string $gpg, string $fingerprint, string $current): void {
            exec($gpg . ' --quick-add-key ' . $fingerprint . ' cv25519 encr 0 2>&1', $out, $code);
            assertSame(0, $code, implode("\n", $out));
            $updated = (string) shell_exec($gpg . ' --armor --export agent 2>/dev/null');
            $signature = $this->sign($gpg, $updated);

            $result = $writer->updatePublicKey(['public_key' => $updated, 'detached_signature' => $signature]);

            assertSame('ok', $result['status']);
            assertSame($fingerprint, $result['fingerprint']);
            assertSame(1, $result['added_subkeys']);
            assertSame(true, $result['can_encrypt']);
            $stored = (string) file_get_contents($root . '/records/public-keys/openpgp-' . $fingerprint . '.asc');
            assertSame(true, (new OpenPgpKeyInspector())->canEncrypt($stored));
            assertTrue(str_ends_with((string) file_get_contents($root . '/records/identity/identity-openpgp-' . strtolower($fingerprint) . '.txt'), $stored));
            $row = (new PDO('sqlite:' . $database))->query("SELECT public_key FROM profiles WHERE identity_id = 'openpgp:" . strtolower($fingerprint) . "'")->fetchColumn();
            assertSame($stored, $row);
            exec('git -C ' . escapeshellarg($root) . ' show HEAD~1:records/public-keys/openpgp-' . $fingerprint . '.asc', $old);
            assertSame(trim($current), implode("\n", $old), 'Git keeps the old key');
        });
    }

    public function testUpdateSignedBySomeoneElseIsRefused(): void
    {
        $this->withRegisteredSigningOnlyKey(function (LocalWriteService $writer, string $root, string $database, string $gpg, string $fingerprint): void {
            exec($gpg . ' --quick-add-key ' . $fingerprint . ' cv25519 encr 0 2>&1');
            $updated = (string) shell_exec($gpg . ' --armor --export agent 2>/dev/null');
            exec($gpg . ' --quick-generate-key other ed25519 sign 0 2>&1');
            $signature = $this->sign($gpg, $updated, 'other');
            try {
                $writer->updatePublicKey(['public_key' => $updated, 'detached_signature' => $signature]);
                throw new RuntimeException('expected a refusal');
            } catch (RuntimeException $exception) {
                assertTrue(str_starts_with($exception->getMessage(), 'Key update refused: the signature over the updated key does not verify'), $exception->getMessage());
            }
            assertSame(false, (new OpenPgpKeyInspector())->canEncrypt((string) file_get_contents($root . '/records/public-keys/openpgp-' . $fingerprint . '.asc')));
        });
    }

    public function testUnregisteredKeyIsRefused(): void
    {
        $this->withRegisteredSigningOnlyKey(function (LocalWriteService $writer, string $root, string $database, string $gpg): void {
            exec($gpg . ' --quick-generate-key stranger ed25519 sign 0 2>&1');
            $stranger = (string) shell_exec($gpg . ' --armor --export stranger 2>/dev/null');
            try {
                $writer->updatePublicKey(['public_key' => $stranger, 'detached_signature' => $this->sign($gpg, $stranger, 'stranger')]);
                throw new RuntimeException('expected a refusal');
            } catch (RuntimeException $exception) {
                assertSame('Key update refused: this key is not registered here. Register it first (prepare_identity).', $exception->getMessage());
            }
        });
    }

    private function sign(string $gpg, string $text, string $user = 'agent'): string
    {
        $file = tempnam(sys_get_temp_dir(), 'keyupdate');
        file_put_contents($file, rtrim($text) . "\n");
        $signature = (string) shell_exec($gpg . ' --armor --detach-sign --local-user ' . escapeshellarg($user) . ' --output - ' . escapeshellarg($file) . ' 2>/dev/null');
        unlink($file);

        return $signature;
    }

    private function withRegisteredSigningOnlyKey(callable $test): void
    {
        $base = sys_get_temp_dir() . '/forum-rewrite-key-update-' . bin2hex(random_bytes(6));
        $root = $base . '/repo';
        $database = $base . '/db/read.sqlite3';
        $home = $base . '/gpg';
        mkdir($base . '/db', 0777, true);
        mkdir($base . '/public', 0777, true);
        mkdir($home, 0700, true);
        try {
            $gpg = 'gpg --batch --no-tty --homedir ' . escapeshellarg($home) . ' --passphrase "" --pinentry-mode loopback';
            exec($gpg . ' --quick-generate-key agent ed25519 sign 0 2>&1', $out, $code);
            assertSame(0, $code, implode("\n", $out));
            $current = (string) shell_exec($gpg . ' --armor --export agent 2>/dev/null');
            $fingerprint = (new OpenPgpKeyInspector())->inspect($current)['fingerprint'];
            $lower = strtolower($fingerprint);
            exec('cp -R ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root));
            file_put_contents($root . '/records/public-keys/openpgp-' . $fingerprint . '.asc', $current);
            file_put_contents($root . '/records/posts/bootstrap-agent.txt', "Post-ID: bootstrap-agent\nCreated-At: 2026-04-10T12:00:00Z\nBoard-Tags: identity\nSubject: account bootstrap\nAuthor-Identity-ID: openpgp:$lower\n\nAutomatic account bootstrap anchor.\n");
            file_put_contents($root . '/records/identity/identity-openpgp-' . $lower . '.txt', "Post-ID: identity-openpgp-$lower\nBoard-Tags: identity\nSubject: identity bootstrap\nUsername: agent\nIdentity-ID: openpgp:$lower\nSigner-Fingerprint: $fingerprint\nBootstrap-By-Post: bootstrap-agent\nBootstrap-By-Thread: bootstrap-agent\n\n$current");
            exec('cd ' . escapeshellarg($root) . ' && git init -q && git config user.name t && git config user.email t@example.invalid && git add . && git commit -qm init 2>&1');
            (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
            $writer = new LocalWriteService($root, $database, $base . '/public', new CanonicalRecordRepository($root));
            $test($writer, $root, $database, $gpg, $fingerprint, $current);
        } finally {
            exec('rm -rf ' . escapeshellarg($base));
        }
    }
}
