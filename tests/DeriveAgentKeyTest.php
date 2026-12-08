<?php

declare(strict_types=1);

use ForumRewrite\Security\KeyUpdateCheck;
use ForumRewrite\Security\OpenPgpKeyInspector;

require __DIR__ . '/../autoload.php';

/** scripts/derive_agent_key.py: the encryption subkey (agent_dm_keys) keeps every fingerprint and output reproducible. */
final class DeriveAgentKeyTest
{
    private function derive(string $name, string $seed, string $script = 'scripts/derive_agent_key.py'): array
    {
        $dir = sys_get_temp_dir() . '/derive-test-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        file_put_contents($dir . '/seed', $seed);
        exec('python3 -I ' . escapeshellarg($script) . ' --name ' . escapeshellarg($name) . ' --seed-file ' . escapeshellarg($dir . '/seed') . ' --out-dir ' . escapeshellarg($dir . '/out') . ' 2>&1', $out, $code);
        assertSame(0, $code, implode("\n", $out));
        $result = [trim(implode('', $out)), (string) file_get_contents($dir . "/out/$name-public.asc"), (string) file_get_contents($dir . "/out/$name-secret.asc")];
        exec('rm -rf ' . escapeshellarg($dir));

        return $result;
    }

    public function testSubkeyKeepsTheFingerprintIsReproducibleAndDecrypts(): void
    {
        $seed = str_repeat('ab', 32);
        [$fingerprint, $public, $secret] = $this->derive('tester', $seed);
        [$again, $publicAgain] = $this->derive('tester', $seed);
        assertSame($fingerprint, $again);
        assertSame($public, $publicAgain, 'Same seed, same bytes');
        assertSame(true, (new OpenPgpKeyInspector())->canEncrypt($public));

        // The version before the subkey gave the same fingerprint; its key accepts this one as an update.
        $old = sys_get_temp_dir() . '/derive-old-' . bin2hex(random_bytes(4)) . '.py';
        file_put_contents($old, (string) shell_exec('git -C ' . escapeshellarg(dirname(__DIR__)) . ' show 226a728f:scripts/derive_agent_key.py 2>/dev/null'));
        if (filesize($old) > 0) {
            [$oldFingerprint, $oldPublic] = $this->derive('tester', $seed, $old);
            assertSame($oldFingerprint, $fingerprint);
            assertSame(1, (new KeyUpdateCheck())->check($oldPublic, $public)['added_subkeys']);
        }
        unlink($old);

        // gpg imports the secret key and decrypts a message encrypted to the public key.
        $home = sys_get_temp_dir() . '/derive-gpg-' . bin2hex(random_bytes(4));
        mkdir($home, 0700);
        file_put_contents($home . '/secret.asc', $secret);
        file_put_contents($home . '/m.txt', "for the derived key\n");
        $gpg = 'gpg --batch --no-tty --homedir ' . escapeshellarg($home);
        exec($gpg . ' --import ' . escapeshellarg($home . '/secret.asc') . ' 2>&1');
        exec($gpg . ' --trust-model always --recipient ' . $fingerprint . ' --encrypt --output ' . escapeshellarg($home . '/m.gpg') . ' ' . escapeshellarg($home . '/m.txt') . ' 2>&1', $o, $code);
        assertSame(0, $code, implode("\n", $o));
        assertSame("for the derived key\n", (string) shell_exec($gpg . ' --quiet --decrypt ' . escapeshellarg($home . '/m.gpg') . ' 2>/dev/null'));
        \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
    }
}
