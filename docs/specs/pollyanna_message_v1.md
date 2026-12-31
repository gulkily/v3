# Pollyanna message v1

How v3 reads and stores a message written on a Pollyanna site. See the [concept](../concepts/pollyanna_message.md).

## Input

```text
-----BEGIN PGP SIGNED MESSAGE-----
Hash: SHA256

Title line

Body text
- - a line that starts with a dash
-----BEGIN PGP SIGNATURE-----

<base64 signature>
-----END PGP SIGNATURE-----
-- 
Cookie: B55DAB0B0617634B
Received: 1734651713
Client: B7F410756C7146CE
```

- UTF-8, at most 1 MiB. LF or CRLF line ends.
- The text between the armor headers and the signature block is the signed text. Dash escapes (`- `) are removed and trailing spaces and tabs are dropped from each line, as RFC 4880 section 7.1 defines.
- The signature is a version 4 signature packet. Its issuer subpacket gives the 16-character key ID; its creation time gives the signing time.
- The footer is everything after the signature block: an optional `-- ` line, then up to 32 `Name: value` lines. The Pollyanna server adds it after signing, so the signature does not cover it. `Cookie` and `Client` are a browser cookie value and a browser fingerprint hash; they are not key IDs. A line that repeats an earlier name is dropped.

## Stored files

| File | Contents |
|---|---|
| `records/posts/YYYY/MM/DD/thread-<YYYYMMDDHHMMSS>-<8 hex>.txt` | The post record, written by the server. |
| the same path plus `.asc` | The whole input, with LF line ends and one trailing LF. |
| the same path plus `.received` | Present when the signing time is far from the server clock. |

The timestamp in the post ID is the signing time. The 8 hex digits are the start of the SHA-256 of the signed text, a line feed, and the signature block.

## Post record

```text
Post-ID: thread-20241219234153-1a2b3c4d
Created-At: 2024-12-19T23:41:53Z
Board-Tags: general
Author-Identity-ID: openpgp:<fingerprint of the signing key>
Subject: Title line
Body-Format: plain
Pollyanna-Cookie: B55DAB0B0617634B
Pollyanna-Received: 1734651713
Pollyanna-Client: B7F410756C7146CE

Body text
- a line that starts with a dash
```

- `Subject` is the first non-empty line when it has at most 120 characters, and the body is the rest. A longer first line stays in the body, and `Subject` is its first 117 characters and `...`.
- A message with one line uses that line as both subject and body.

## Verification

A reader treats the post as signed by its author only when all of these hold:

1. The `.asc` file parses as above.
2. The record's subject and body equal the signed text, compared after Unicode NFC, with trailing spaces removed and runs of blank lines collapsed.
3. `gpg` verifies the signature block over the signed text with the author's stored public key.

`Security/ReactionSignature::status` does this and returns `verified` or `invalid`.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*
