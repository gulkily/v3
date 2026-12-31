<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\PollyannaMessage;
use ForumRewrite\Security\OpenPgpKeyInspector;
use ForumRewrite\Security\OpenPgpSignatureVerifier;

/** Stand-in fixtures: a 512-bit RSA key and messages made with OpenPGP.js 2.6.2, as old Pollyanna browsers made them. */
final class PollyannaMessageTest
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/pollyanna/' . $name);
    }

    public function testParseGivesTitleBodyKeyIdAndFooterOnce(): void
    {
        $message = PollyannaMessage::parse($this->fixture('message.txt'));

        assertSame('Stand-in title line', $message->title);
        assertStringContains("- a dash line\n-----not armor\nLast line.", $message->body);
        assertStringContains('Body text with trailing spaces', $message->body);
        assertSame(16, strlen($message->keyId));
        assertTrue($message->signedAt !== null && $message->signedAt > 1700000000);
        assertSame(['Cookie' => 'B55DAB0B0617634B', 'Received' => '1734651713', 'Client' => 'B7F410756C7146CE'], $message->footer);
    }

    public function testParseAcceptsNoFooterAndCrlf(): void
    {
        assertSame([], PollyannaMessage::parse($this->fixture('message_nofooter.txt'))->footer);
        $crlf = PollyannaMessage::parse($this->fixture('message_crlf.txt'));
        assertSame('Stand-in title line', $crlf->title);
        assertSame('1734651713', $crlf->footer['Received']);
        assertSame(PollyannaMessage::parse($this->fixture('message.txt'))->signedText, $crlf->signedText);
    }

    public function testParseRefusesTextThatIsNotAMessage(): void
    {
        foreach (['hello', PollyannaMessage::BEGIN . "\nHash: SHA256\n\ntext\n", str_replace("Cookie: B55", "not a header B55", $this->fixture('message.txt'))] as $bad) {
            $refused = false;
            try {
                PollyannaMessage::parse($bad);
            } catch (CanonicalRecordParseException) {
                $refused = true;
            }
            assertTrue($refused);
        }
    }

    public function testLooksLikeMatchesOnlyAWholeBlock(): void
    {
        assertTrue(PollyannaMessage::looksLikeMessage($this->fixture('message.txt')));
        assertTrue(PollyannaMessage::looksLikePublicKey($this->fixture('pub.asc')));
        assertFalse(PollyannaMessage::looksLikeMessage("I saw this:\n" . $this->fixture('message.txt')));
        assertFalse(PollyannaMessage::looksLikePublicKey("my key:\n" . $this->fixture('pub.asc')));
        assertFalse(PollyannaMessage::looksLikePublicKey($this->fixture('pub.asc') . $this->fixture('other_pub.asc')));
    }

    public function testGoodSignatureVerifiesAndChangedTextDoesNot(): void
    {
        $key = $this->fixture('pub.asc');
        $fingerprint = (new OpenPgpKeyInspector())->inspect($key)['fingerprint'];
        $message = PollyannaMessage::parse($this->fixture('message.txt'));
        $verifier = new OpenPgpSignatureVerifier();

        $good = $verifier->verifyClearsigned($key, $message->signedText, $message->signature, $fingerprint);
        assertSame('ok', $good['status']);
        assertSame(substr($fingerprint, -16), $message->keyId);

        $changed = PollyannaMessage::parse(str_replace('Last line.', 'Last lime.', $this->fixture('message.txt')));
        assertSame('signature_verification_failed', $verifier->verifyClearsigned($key, $changed->signedText, $changed->signature, $fingerprint)['status']);
    }

    public function testKeyTypeNamesAlgorithmAndSize(): void
    {
        $inspector = new OpenPgpKeyInspector();
        assertSame('RSA 512', $inspector->keyType($this->fixture('pub.asc')));
        assertSame('Ed25519', $inspector->keyType((string) file_get_contents(__DIR__ . '/fixtures/openpgp_signature/public-key.asc')));
        assertSame(null, $inspector->keyType('not a key'));
    }

    public function testWrongKeyDoesNotVerify(): void
    {
        $other = $this->fixture('other_pub.asc');
        $fingerprint = (new OpenPgpKeyInspector())->inspect($other)['fingerprint'];
        $message = PollyannaMessage::parse($this->fixture('message.txt'));

        assertFalse((new OpenPgpSignatureVerifier())->verifyClearsigned($other, $message->signedText, $message->signature, $fingerprint)['ok']);
    }
}
