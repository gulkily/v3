<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

/**
 * A message written on a Pollyanna site: a clearsigned OpenPGP text, then an
 * optional footer the Pollyanna server added after the signature
 * (docs/concepts/pollyanna_message.md, docs/specs/pollyanna_message_v1.md).
 *
 * This class only reads the bytes. It proves nothing: the caller checks
 * `signedText` against `signature` with OpenPgpSignatureVerifier::verifyClearsigned.
 */
final class PollyannaMessage
{
    public const BEGIN = '-----BEGIN PGP SIGNED MESSAGE-----';
    private const SIGNATURE_BEGIN = '-----BEGIN PGP SIGNATURE-----';
    private const SIGNATURE_END = '-----END PGP SIGNATURE-----';
    public const KEY_BEGIN = '-----BEGIN PGP PUBLIC KEY BLOCK-----';
    private const KEY_END = '-----END PGP PUBLIC KEY BLOCK-----';
    private const MAX_FOOTER_LINES = 32;

    /**
     * @param array<string, string> $footer footer lines by name, each kept once, in first-seen order
     */
    private function __construct(
        public readonly string $signedText,
        public readonly string $signature,
        public readonly string $keyId,
        public readonly ?int $signedAt,
        public readonly string $title,
        public readonly string $body,
        public readonly array $footer,
    ) {
    }

    /** True when the whole text is one clearsigned message (with optional footer), not a post that mentions one. */
    public static function looksLikeMessage(string $text): bool
    {
        $text = ltrim(str_replace("\r\n", "\n", $text));

        return str_starts_with($text, self::BEGIN . "\n") && str_contains($text, "\n" . self::SIGNATURE_END);
    }

    /** True when the whole text is one armored public key block. */
    public static function looksLikePublicKey(string $text): bool
    {
        $text = trim(str_replace("\r\n", "\n", $text));

        return str_starts_with($text, self::KEY_BEGIN . "\n") && str_ends_with($text, "\n" . self::KEY_END)
            && substr_count($text, self::KEY_BEGIN) === 1;
    }

    /** The key block with LF line endings and one trailing LF, as records/public-keys stores it. */
    public static function normalizePublicKey(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text)) . "\n";
    }

    public static function parse(string $bytes): self
    {
        if (strlen($bytes) > RecordLimits::ARMOR) {
            throw new CanonicalRecordParseException('Pollyanna message is larger than 1 MiB.');
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            throw new CanonicalRecordParseException('Pollyanna message is not UTF-8 text.');
        }
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", ltrim($bytes)));
        if (($lines[0] ?? '') !== self::BEGIN) {
            throw new CanonicalRecordParseException('Pollyanna message must start with ' . self::BEGIN . '.');
        }
        // Armor headers (Hash: ...) run to the first empty line.
        $index = 1;
        while (isset($lines[$index]) && trim($lines[$index]) !== '') {
            if (preg_match('/^[A-Za-z]+: /', $lines[$index]) !== 1) {
                throw new CanonicalRecordParseException('Pollyanna message has a line that is not an armor header before the text.');
            }
            $index++;
        }
        if (!isset($lines[$index])) {
            throw new CanonicalRecordParseException('Pollyanna message has no text.');
        }
        $index++;

        $text = [];
        while (isset($lines[$index]) && $lines[$index] !== self::SIGNATURE_BEGIN) {
            $line = $lines[$index];
            if (str_starts_with($line, '- ')) {
                $line = substr($line, 2);
            } elseif (str_starts_with($line, '-')) {
                throw new CanonicalRecordParseException('Pollyanna message has a text line that starts with a dash and is not dash-escaped.');
            }
            // Clearsigned text is signed without trailing spaces and tabs (RFC 4880, 7.1).
            $text[] = rtrim($line, " \t");
            $index++;
        }
        if (!isset($lines[$index])) {
            throw new CanonicalRecordParseException('Pollyanna message has no signature block.');
        }
        $signatureLines = [];
        while (isset($lines[$index])) {
            $signatureLines[] = $lines[$index];
            if ($lines[$index] === self::SIGNATURE_END) {
                break;
            }
            $index++;
        }
        if (end($signatureLines) !== self::SIGNATURE_END) {
            throw new CanonicalRecordParseException('Pollyanna message signature block does not end.');
        }
        $signature = implode("\n", $signatureLines) . "\n";
        $signedText = implode("\n", $text);
        [$keyId, $signedAt] = self::signatureFacts($signatureLines);

        $footer = [];
        $footerLines = array_slice($lines, $index + 1);
        if (count($footerLines) > self::MAX_FOOTER_LINES) {
            throw new CanonicalRecordParseException('Pollyanna message footer has more than ' . self::MAX_FOOTER_LINES . ' lines.');
        }
        foreach ($footerLines as $line) {
            $line = rtrim($line);
            if ($line === '' || $line === '--') {
                continue;
            }
            if (preg_match('/^([A-Za-z][A-Za-z0-9-]{0,39}): ([\x20-\x7E]{1,200})$/D', $line, $match) !== 1) {
                throw new CanonicalRecordParseException('Pollyanna message footer line is not "Name: value": ' . substr($line, 0, 60));
            }
            $footer[$match[1]] ??= $match[2];
        }

        $title = '';
        $bodyStart = 0;
        foreach ($text as $position => $line) {
            if (trim($line) !== '') {
                $title = trim($line);
                $bodyStart = $position + 1;
                break;
            }
        }
        if ($title === '') {
            throw new CanonicalRecordParseException('Pollyanna message text is empty.');
        }
        $body = trim(implode("\n", array_slice($text, $bodyStart)), "\n");

        return new self($signedText, $signature, $keyId, $signedAt, $title, $body, $footer);
    }

    public const SUBJECT_MAX = 120;

    /**
     * The Subject and body a post record for this message carries. A first line of up to
     * SUBJECT_MAX characters is the subject and the rest is the body. A longer first line stays
     * in the body, and the subject is its start.
     *
     * @return array{0:string,1:string}
     */
    public function recordSubjectAndBody(): array
    {
        if (mb_strlen($this->title) <= self::SUBJECT_MAX && $this->body !== '') {
            return [$this->title, $this->body];
        }
        if (mb_strlen($this->title) <= self::SUBJECT_MAX) {
            return [$this->title, $this->title];
        }

        return [mb_substr($this->title, 0, self::SUBJECT_MAX - 3) . '...', trim($this->signedText, "\n")];
    }

    /**
     * Whether a post record's subject and body are this message's signed text. The record is
     * written by the server, so every reader of the signature checks this before it trusts it.
     * Text rules may have normalized Unicode or blank lines; nothing else may differ.
     */
    public function matchesRecord(?string $subject, string $body): bool
    {
        [$expectedSubject, $expectedBody] = $this->recordSubjectAndBody();

        return $subject !== null
            && self::comparable($subject) === self::comparable($expectedSubject)
            && self::comparable($body) === self::comparable($expectedBody);
    }

    private static function comparable(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }
        $lines = array_map(static fn (string $line): string => rtrim($line, " \t"), explode("\n", $text));

        return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }

    /** Footer lines as post record headers: `Cookie` becomes `Pollyanna-Cookie`. */
    public function recordHeaders(): string
    {
        $out = '';
        foreach ($this->footer as $name => $value) {
            $out .= 'Pollyanna-' . $name . ': ' . $value . "\n";
        }

        return $out;
    }

    /**
     * Key ID and signing time from the signature packet. Only read to find the
     * key and to name a waiting message; gpg decides whether the signature is good.
     *
     * @param list<string> $armorLines
     * @return array{0:string,1:?int}
     */
    private static function signatureFacts(array $armorLines): array
    {
        $base64 = '';
        $inBody = false;
        foreach (array_slice($armorLines, 1, -1) as $line) {
            if (!$inBody) {
                if (trim($line) === '') {
                    $inBody = true;
                }
                continue;
            }
            if (str_starts_with($line, '=')) {
                break;
            }
            $base64 .= trim($line);
        }
        if (!$inBody) {
            // No armor headers and no blank line: the body starts on the second line.
            foreach (array_slice($armorLines, 1, -1) as $line) {
                if (str_starts_with($line, '=')) {
                    break;
                }
                $base64 .= trim($line);
            }
        }
        $packet = base64_decode($base64, true);
        if ($packet === false || strlen($packet) < 12) {
            throw new CanonicalRecordParseException('Pollyanna message signature is not valid armor.');
        }
        $offset = 0;
        $tagByte = ord($packet[0]);
        if (($tagByte & 0x80) === 0) {
            throw new CanonicalRecordParseException('Pollyanna message signature is not an OpenPGP packet.');
        }
        if (($tagByte & 0x40) !== 0) {
            $tag = $tagByte & 0x3F;
            $first = ord($packet[1]);
            $offset = $first < 192 ? 2 : ($first < 224 ? 3 : 6);
        } else {
            $tag = ($tagByte & 0x3C) >> 2;
            $offset = [2, 3, 5][$tagByte & 0x03] ?? 0;
        }
        if ($tag !== 2 || $offset === 0 || ord($packet[$offset] ?? "\0") !== 4) {
            throw new CanonicalRecordParseException('Pollyanna message signature is not a version 4 signature packet.');
        }
        $keyId = null;
        $signedAt = null;
        $cursor = $offset + 4;
        foreach ([true, false] as $hashed) {
            if (strlen($packet) < $cursor + 2) {
                break;
            }
            $length = unpack('n', substr($packet, $cursor, 2))[1];
            $area = substr($packet, $cursor + 2, $length);
            $cursor += 2 + $length;
            $at = 0;
            while ($at < strlen($area)) {
                $size = ord($area[$at]);
                $at++;
                if ($size >= 192 && $size < 255) {
                    $size = (($size - 192) << 8) + ord($area[$at] ?? "\0") + 192;
                    $at++;
                } elseif ($size === 255) {
                    $size = unpack('N', substr($area, $at, 4) . "\0\0\0\0")[1];
                    $at += 4;
                }
                if ($size < 1) {
                    break;
                }
                $type = ord($area[$at] ?? "\0") & 0x7F;
                $data = substr($area, $at + 1, $size - 1);
                $at += $size;
                if ($type === 2 && strlen($data) === 4 && $hashed) {
                    $signedAt = unpack('N', $data)[1];
                } elseif ($type === 16 && strlen($data) === 8) {
                    $keyId ??= strtoupper(bin2hex($data));
                } elseif ($type === 33 && strlen($data) >= 21) {
                    $keyId ??= strtoupper(bin2hex(substr($data, -8)));
                }
            }
        }
        if ($keyId === null) {
            throw new CanonicalRecordParseException('Pollyanna message signature does not name its key.');
        }

        return [$keyId, $signedAt];
    }
}
