<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Import\InstanceArchiveDownloader;
use RuntimeException;

/**
 * Relays a fixed set of calls from a loopback development clone to its source instance.
 * The browser signs every request; this class only forwards and never sees a private key.
 * Session cookies live in this object, so they end with the local request that created it.
 */
final class LocalDevelopmentRemote
{
    /** Exact paths this relay may call. Nothing else is forwarded. */
    public const PATHS = [
        'GET /api/get_username',
        'GET /api/get_profile',
        'GET /api/auth_challenge',
        'POST /api/authenticate_identity',
        'GET /api/private_messages/export',
        'GET /api/private_messages/recipient_keys',
        'POST /api/private_messages',
    ];

    /** Responses are read up to this many bytes; a body this long was cut off. */
    public const MAX_RESPONSE_BYTES = 8 * 1048576;

    /** @var array<string, string> */
    private array $cookies = [];
    private string $lastCall = '';
    /** @var \Closure(string, string, list<string>, string): array{status:int,headers:list<string>,body:string} */
    private \Closure $transport;

    public function __construct(private readonly string $source, ?\Closure $transport = null)
    {
        $parts = InstanceArchiveDownloader::validateUrl($source);
        if (isset($parts['query']) || (isset($parts['path']) && trim($parts['path'], '/') !== '')) {
            throw new RuntimeException('Source must be the instance address only, such as https://zenmemes.com.');
        }
        $this->transport = $transport ?? self::streamTransport(...);
    }

    public function source(): string
    {
        return rtrim($this->source, '/');
    }

    /** Approved keys under this username on the source. */
    public function approvedKeyCount(string $username): int
    {
        $response = $this->call('GET', '/api/get_username', ['username' => $username]);
        if ($response['status'] === 400) return 0;
        $this->assertOk($response, 'Could not check the username on ' . $this->source() . '.');
        if (preg_match('/^Approved-Keys: (\d+)$/m', $response['body'], $match) !== 1) {
            throw new RuntimeException($this->source() . ' sent an unexpected username response.');
        }
        return (int) $match[1];
    }

    /** Whether the source knows this key, whether it is approved there, and its name there. @return array{registered:bool,approved:bool,source_username:?string} */
    public function keyState(string $identityId): array
    {
        $response = $this->call('GET', '/api/get_profile', ['profile_slug' => str_replace(':', '-', $identityId)]);
        if ($response['status'] === 404) return ['registered' => false, 'approved' => false, 'source_username' => null];
        $this->assertOk($response, 'Could not check the key on ' . $this->source() . '.');
        return ['registered' => true, 'approved' => preg_match('/^Approved: (?:yes|1|true)$/mi', $response['body']) === 1,
            'source_username' => preg_match('/^Username: (.+)$/m', $response['body'], $match) === 1 ? trim($match[1]) : null];
    }

    public function challenge(): string
    {
        $response = $this->call('GET', '/api/auth_challenge');
        $this->assertOk($response, 'Could not get a sign-in challenge from ' . $this->source() . '.');
        if (preg_match('/^challenge=([a-f0-9]+)$/m', $response['body'], $match) !== 1) {
            throw new RuntimeException($this->source() . ' sent an unexpected sign-in challenge.');
        }
        return $match[1];
    }

    /** Signs in for the rest of this object's life. @return array{approved:bool} */
    public function signIn(string $identityId, string $challenge, string $signature): array
    {
        $response = $this->call('POST', '/api/authenticate_identity', [], [
            'identity_id' => $identityId, 'challenge' => $challenge, 'detached_signature' => $signature,
        ]);
        if ($response['status'] !== 200) {
            $error = preg_match('/^error=(.+)$/m', $response['body'], $match) === 1 ? trim($match[1]) : 'Sign-in failed.';
            throw new RuntimeException($this->source() . ': ' . $error);
        }
        return ['approved' => preg_match('/^approved=1$/m', $response['body']) === 1];
    }

    /** @return array<string, mixed> */
    public function export(string $afterTime = '', string $afterId = ''): array
    {
        $query = $afterTime === '' ? [] : ['after_time' => $afterTime, 'after_id' => $afterId];
        $response = $this->call('GET', '/api/private_messages/export', $query);
        if ($response['status'] === 404) {
            throw new RuntimeException($this->source() . ' does not support pulling messages yet. Deploy a newer version there, then retry.');
        }
        return $this->okOrThrow($this->json($response), 'Could not read messages from ' . $this->source() . '.');
    }

    /** The source's current encryption keys for a username, as armored public keys. Needs a signed-in session. @return list<string> */
    public function recipientKeys(string $usernameToken): array
    {
        $response = $this->call('GET', '/api/private_messages/recipient_keys', ['username_token' => $usernameToken, 'purpose' => 'encryption']);
        $result = $this->okOrThrow($this->json($response), 'Could not get the keys of ' . $usernameToken . ' from ' . $this->source() . '.');
        $keys = [];
        foreach (is_array($result['keys'] ?? null) ? $result['keys'] : [] as $row) {
            $key = is_array($row) ? (string) ($row['public_key'] ?? '') : '';
            if (!str_contains($key, '-----BEGIN PGP PUBLIC KEY BLOCK-----')) {
                throw new RuntimeException($this->source() . ' sent a key for ' . $usernameToken . ' that is not a public key.');
            }
            $keys[] = $key;
        }
        if ($keys === []) throw new RuntimeException($this->source() . ' has no keys for ' . $usernameToken . ' that can receive messages.');
        return $keys;
    }

    /**
     * Sends a message written in the local copy, with its local ID. The source returns the stored
     * message for a repeated ID, so a retry cannot make a second copy. Needs a signed-in session.
     *
     * @return array{message_id:string,created_at:string,sender_username_token:string,recipient_username_token:string}
     */
    public function sendMessage(string $messageId, string $recipientUsernameToken, string $envelope): array
    {
        $response = $this->call('POST', '/api/private_messages', [], null, json_encode([
            'message_id' => $messageId, 'recipient_username_token' => $recipientUsernameToken, 'encrypted_envelope' => $envelope,
        ], JSON_THROW_ON_ERROR));
        if ($response['status'] === 404 || $response['status'] === 405) {
            throw new RuntimeException($this->source() . ' does not accept messages from here (HTTP ' . $response['status'] . ').');
        }
        $result = $this->okOrThrow($this->json($response), $this->source() . ' did not accept the message (HTTP ' . $response['status'] . ').');
        $message = is_array($result['message'] ?? null) ? $result['message'] : [];
        foreach (['message_id', 'created_at', 'sender_username_token', 'recipient_username_token'] as $field) {
            if (!is_string($message[$field] ?? null) || $message[$field] === '') {
                throw new RuntimeException($this->source() . ' sent an incomplete answer for the message (no ' . $field . ').');
            }
        }
        return array_intersect_key($message, array_flip(['message_id', 'created_at', 'sender_username_token', 'recipient_username_token']));
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string>|null $form
     * @return array{status:int,headers:list<string>,body:string}
     */
    private function call(string $method, string $path, array $query = [], ?array $form = null, ?string $json = null): array
    {
        if (!in_array($method . ' ' . $path, self::PATHS, true)) {
            throw new RuntimeException('This relay does not forward ' . $method . ' ' . $path . '.');
        }
        $url = $this->source() . $path . ($query === [] ? '' : '?' . http_build_query($query));
        $headers = ['Accept: application/json, text/plain', 'User-Agent: ForumLocalPull/1'];
        $body = '';
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'X-Requested-With: ForumPrivateMessages';
            $body = $json;
        } elseif ($form !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $body = http_build_query($form);
        }
        if ($this->cookies !== []) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(static fn (string $name, string $value): string => $name . '=' . $value,
                array_keys($this->cookies), $this->cookies));
        }
        $this->lastCall = $method . ' ' . $path;
        $response = ($this->transport)($method, $url, $headers, $body);
        foreach ($response['headers'] as $header) {
            if (preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', $header, $match) === 1) {
                $this->cookies[$match[1]] = $match[2];
            }
        }
        return $response;
    }

    /** @return array<string, mixed> */
    private function json(array $response): array
    {
        $body = (string) $response['body'];
        if (strlen($body) >= self::MAX_RESPONSE_BYTES) {
            throw new RuntimeException($this->source() . ' sent a response too large for the relay (' . $this->lastCall . ', 8 MiB or more).');
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            // Name the call and quote both ends, so the actual cause is visible in the page.
            $clean = static fn (string $text): string => trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text));
            $tail = strlen($body) > 160 ? ' … ' . $clean(substr($body, -80)) : '';
            throw new RuntimeException($this->source() . ' sent an unexpected response to ' . $this->lastCall . ' (HTTP ' . $response['status']
                . ', ' . strlen($body) . ' bytes): ' . $clean(substr($body, 0, 80)) . $tail);
        }
        return $decoded;
    }

    /** @return array<string, mixed> */
    private function okOrThrow(array $result, string $fallback): array
    {
        if (($result['status'] ?? '') === 'ok') return $result;
        throw new RuntimeException(is_string($result['error'] ?? null) && $result['error'] !== '' ? $this->source() . ': ' . $result['error'] : $fallback);
    }

    private function assertOk(array $response, string $message): void
    {
        if ($response['status'] !== 200) throw new RuntimeException($message . ' (HTTP ' . $response['status'] . ')');
    }

    /** @param list<string> $headers @return array{status:int,headers:list<string>,body:string} */
    private static function streamTransport(string $method, string $url, array $headers, string $body): array
    {
        $context = stream_context_create([
            'http' => ['method' => $method, 'header' => implode("\r\n", $headers) . "\r\n", 'content' => $body,
                'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
        ]);
        $content = @file_get_contents($url, false, $context, 0, self::MAX_RESPONSE_BYTES);
        $responseHeaders = $http_response_header ?? [];
        if ($content === false || $responseHeaders === []) {
            throw new RuntimeException('Could not reach ' . (parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST)) . '. Check the connection and retry.');
        }
        $status = preg_match('#^HTTP/\S+ (\d{3})#', (string) $responseHeaders[0], $match) === 1 ? (int) $match[1] : 0;
        return ['status' => $status, 'headers' => array_slice($responseHeaders, 1), 'body' => $content];
    }
}
