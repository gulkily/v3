<?php

declare(strict_types=1);

use ForumRewrite\Security\OpenPgpKeyInspector;
use ForumRewrite\Security\OpenPgpSignatureVerifier;

require __DIR__ . '/../autoload.php';

final class OpenPgpKeyInspectorTest
{
    public function testFallbackArmorParserExtractsFingerprintAndUsername(): void
    {
        $publicKey = (string) file_get_contents(__DIR__ . '/fixtures/parity_minimal_v1/records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc');
        $inspector = new OpenPgpKeyInspector();
        $method = new ReflectionMethod(OpenPgpKeyInspector::class, 'inspectArmoredPublicKey');
        $method->setAccessible(true);

        $result = $method->invoke($inspector, $publicKey);

        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['fingerprint']);
        assertSame('forum-user', $result['username']);
    }

    public function testInspectorReportsGpgRecordShapeWhenFieldsAreMissing(): void
    {
        $inspector = new OpenPgpKeyInspector();
        $method = new ReflectionMethod(OpenPgpKeyInspector::class, 'compactGpgRecordSummary');
        $method->setAccessible(true);

        $result = $method->invoke($inspector, [
            'gpg: keybox ignored',
            'pub:-:255:22:F67D1E533FD2002F:1781031724:::-:::scESC:::::ed25519:::0:',
            'sub:-:255:18:AC4B2E27015C53D4:1781031724::::::e:::::cv25519::',
        ]);

        assertSame('pub(22/F67D1E533FD2002F), sub(18/AC4B2E27015C53D4)', $result);
    }

    public function testDetachedSignatureVerifierAcceptsValidSignature(): void
    {
        $verifier = new OpenPgpSignatureVerifier();

        $result = $verifier->verifyDetached(
            $this->readSignatureFixture('public-key.asc'),
            $this->readSignatureFixture('signed-post.txt'),
            $this->readSignatureFixture('signed-post.txt.asc'),
            '15c2ef95baee78f4c635a43323b6ae7ec7af9919'
        );

        assertSame(true, $result['ok']);
        assertSame('15C2EF95BAEE78F4C635A43323B6AE7EC7AF9919', $result['fingerprint']);
        assertSame('ok', $result['status']);
        assertSame(0, $result['diagnostics']['import_exit_code']);
        assertSame(true, $result['diagnostics']['import_accepted']);
        assertSame(0, $result['diagnostics']['public_key_packet_inspection_exit_code']);
        assertTrue(is_int($result['diagnostics']['public_key_creation_epoch']));
        assertTrue(is_int($result['diagnostics']['gpg_import_started_at_epoch']));
        assertTrue(is_int($result['diagnostics']['public_key_creation_offset_seconds']));
        assertSame(0, $result['diagnostics']['post_import_key_lookup_exit_code']);
        assertSame(true, $result['diagnostics']['post_import_key_lookup_found']);
        assertSame(0, $result['diagnostics']['verification_exit_code']);
        assertSame(true, $result['diagnostics']['validsig_present']);
        assertTrue(in_array('VALIDSIG', $result['diagnostics']['gpg_status_codes'], true));
        $this->assertPositiveTiming($result, 'gpg_public_key_import');
        $this->assertPositiveTiming($result, 'gpg_signature_verify');
    }

    public function testDetachedSignatureVerifierRejectsTamperedText(): void
    {
        $verifier = new OpenPgpSignatureVerifier();

        $result = $verifier->verifyDetached(
            $this->readSignatureFixture('public-key.asc'),
            str_replace('Signed body.', 'Tampered body.', $this->readSignatureFixture('signed-post.txt')),
            $this->readSignatureFixture('signed-post.txt.asc'),
            '15c2ef95baee78f4c635a43323b6ae7ec7af9919'
        );

        assertSame(false, $result['ok']);
        assertSame('signature_verification_failed', $result['status']);
        assertSame(0, $result['diagnostics']['import_exit_code']);
        assertSame(true, $result['diagnostics']['import_accepted']);
        assertSame(0, $result['diagnostics']['public_key_packet_inspection_exit_code']);
        assertTrue(is_int($result['diagnostics']['public_key_creation_epoch']));
        assertTrue(is_int($result['diagnostics']['gpg_import_started_at_epoch']));
        assertTrue(is_int($result['diagnostics']['public_key_creation_offset_seconds']));
        assertSame(0, $result['diagnostics']['post_import_key_lookup_exit_code']);
        assertSame(true, $result['diagnostics']['post_import_key_lookup_found']);
        assertTrue(is_int($result['diagnostics']['verification_exit_code']));
        assertSame(false, $result['diagnostics']['validsig_present']);
        assertTrue(in_array('BADSIG', $result['diagnostics']['gpg_status_codes'], true));
        $this->assertPositiveTiming($result, 'gpg_public_key_import');
        $this->assertPositiveTiming($result, 'gpg_signature_verify');
    }

    public function testDetachedSignatureVerifierRejectsWrongExpectedFingerprint(): void
    {
        $verifier = new OpenPgpSignatureVerifier();

        $result = $verifier->verifyDetached(
            $this->readSignatureFixture('public-key.asc'),
            $this->readSignatureFixture('signed-post.txt'),
            $this->readSignatureFixture('signed-post.txt.asc'),
            '0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'
        );

        assertSame(false, $result['ok']);
        assertSame('signer_fingerprint_mismatch', $result['status']);
        assertSame('15C2EF95BAEE78F4C635A43323B6AE7EC7AF9919', $result['fingerprint']);
    }

    public function testDetachedSignatureVerifierRejectsMalformedSignature(): void
    {
        $verifier = new OpenPgpSignatureVerifier();

        $result = $verifier->verifyDetached(
            $this->readSignatureFixture('public-key.asc'),
            $this->readSignatureFixture('signed-post.txt'),
            'not a signature',
            '15c2ef95baee78f4c635a43323b6ae7ec7af9919'
        );

        assertSame(false, $result['ok']);
        assertSame('invalid_signature', $result['status']);
    }

    private function readSignatureFixture(string $filename): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/openpgp_signature/' . $filename);
    }

    /** @param array<string, mixed> $result */
    private function assertPositiveTiming(array $result, string $name): void
    {
        $timing = $result['timings'][$name] ?? null;
        if ((!is_int($timing) && !is_float($timing)) || $timing < 0) {
            throw new RuntimeException('Expected non-negative timing for ' . $name . '.');
        }
    }

    public function testInspectAndVerifyLeaveNoGpgAgentsBehind(): void
    {
        $publicKey = (string) file_get_contents(__DIR__ . '/fixtures/parity_minimal_v1/records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc');
        $before = $this->gpgAgentCount();
        $homesBefore = count(glob(sys_get_temp_dir() . '/forum-rewrite-gpg-*') ?: []);

        (new OpenPgpKeyInspector())->inspect($publicKey);
        (new OpenPgpSignatureVerifier())->verifyDetached($publicKey, 'text', 'not a signature', '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954');

        // Agents told to stop by earlier operations may still be exiting; wait for the count to settle.
        for ($attempt = 0; $attempt < 20 && $this->gpgAgentCount() > $before; $attempt++) {
            usleep(100000);
        }
        assertTrue($this->gpgAgentCount() <= $before, 'GPG agents should not outlive the operations.');
        assertSame($homesBefore, count(glob(sys_get_temp_dir() . '/forum-rewrite-gpg-*') ?: []), 'No temp GPG homes should remain.');
    }

    private function gpgAgentCount(): int
    {
        $pids = [];
        exec('pgrep -x gpg-agent 2>/dev/null', $pids);

        return count($pids);
    }

    /** Generates a throwaway public key: signing-only, or with a cv25519 encryption subkey. */
    private function generatedPublicKey(bool $withEncryptionSubkey): string
    {
        $home = sys_get_temp_dir() . '/inspector-test-' . bin2hex(random_bytes(4));
        mkdir($home, 0700, true);
        $gpg = 'gpg --batch --no-tty --homedir ' . escapeshellarg($home) . ' --passphrase "" --pinentry-mode loopback';
        exec($gpg . ' --quick-generate-key tester ed25519 sign 0 2>&1', $out, $code);
        assertSame(0, $code, implode("\n", $out));
        if ($withEncryptionSubkey) {
            exec($gpg . ' --list-keys --with-colons tester 2>/dev/null', $lines);
            $fingerprint = '';
            foreach ($lines as $line) {
                if (str_starts_with($line, 'fpr:')) { $fingerprint = explode(':', $line)[9]; break; }
            }
            exec($gpg . ' --quick-add-key ' . escapeshellarg($fingerprint) . ' cv25519 encr 0 2>&1', $out, $code);
            assertSame(0, $code, implode("\n", $out));
        }
        $armor = (string) shell_exec($gpg . ' --armor --export tester 2>/dev/null');
        exec('rm -rf ' . escapeshellarg($home));

        return $armor;
    }

    public function testCanEncryptTellsSigningOnlyKeysFromKeysWithAnEncryptionSubkey(): void
    {
        $inspector = new OpenPgpKeyInspector();

        assertSame(false, $inspector->canEncrypt($this->generatedPublicKey(false)));
        assertSame(true, $inspector->canEncrypt($this->generatedPublicKey(true)));
        assertSame(null, $inspector->canEncrypt('not a key'));
    }
}
