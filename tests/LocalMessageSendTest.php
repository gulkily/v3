<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Messaging\PrivateMessageStore;
use ForumRewrite\Support\LocalDevelopmentRemote;
use ForumRewrite\Support\LocalMessageSend;

/**
 * Sending a waiting message to the source: only the source's matching answer marks it sent and
 * takes the source's time; refusals, garbage and unreachable sources are recorded and leave it
 * waiting; a repeated send is answered by the source (same ID) or locally once sent.
 */
final class LocalMessageSendTest
{
    private const ENVELOPE = "-----BEGIN PGP MESSAGE-----\nCiphertext\n-----END PGP MESSAGE-----\n";
    private const OWN = ['identity_id' => 'openpgp:alice', 'username_token' => 'alice'];

    /** @var list<string> */
    private array $calls = [];

    public function testAcceptedMessageTakesTheSourceTimeAndRepeatsCostNothing(): void
    {
        $store = $this->store(['m-ok' => false]);
        $result = (new LocalMessageSend($store))->send($this->remote(), self::OWN, 'm-ok', static function (): void {});
        assertSame(['message_id' => 'm-ok', 'created_at' => '2026-11-28T12:00:09Z', 'delivery_state' => 'sent', 'already_sent' => false], $result);
        assertSame('2026-11-28T12:00:09Z', $store->message('m-ok')['created_at']);
        assertSame('sent', $store->deliveries()->get('m-ok')['state']);
        assertSame(['POST /api/private_messages m-ok'], $this->calls);
        // Sent already: answered here, the source is not asked again and no sign-in is spent.
        $signedIn = false;
        $again = (new LocalMessageSend($store))->send($this->remote(), self::OWN, 'm-ok', static function () use (&$signedIn): void { $signedIn = true; });
        assertSame(true, $again['already_sent']);
        assertSame(false, $signedIn);
        assertSame(1, count($this->calls));
    }

    public function testFailuresAreRecordedAndTheMessageStaysWaiting(): void
    {
        $store = $this->store(['m-refuse' => false, 'm-bad' => false, 'm-other' => false, 'm-down' => false]);
        $send = new LocalMessageSend($store);
        foreach (['m-refuse' => 'Recipient has no approved profile keys', 'm-bad' => 'unexpected response', 'm-other' => 'different message'] as $id => $expected) {
            $error = $this->failure(fn () => $send->send($this->remote(), self::OWN, $id, static function (): void {}));
            assertStringContains($expected, $error);
            $record = $store->deliveries()->get($id);
            assertSame('waiting', $record['state'], $id);
            assertSame(1, $record['attempts'], $id);
            assertStringContains($expected, $record['last_error']);
            assertSame('2026-11-28T12:00:00Z', $store->message($id)['created_at'], 'A failed send keeps the local time');
        }
        $down = new LocalDevelopmentRemote('https://source.example', static function (): array { throw new RuntimeException('Could not reach https://source.example. Check the connection and retry.'); });
        assertStringContains('Could not reach', $this->failure(fn () => $send->send($down, self::OWN, 'm-down', static function (): void {})));
        assertSame('waiting', $store->deliveries()->get('m-down')['state']);
        // A failed sign-in is recorded too.
        assertStringContains('not approved', $this->failure(fn () => $send->send($this->remote(), self::OWN, 'm-down', static function (): void { throw new InvalidArgumentException('This key is not approved on https://source.example.'); })));
        assertSame(2, $store->deliveries()->get('m-down')['attempts']);
    }

    public function testReencryptFirstAndOnlyYourOwnWaitingMessages(): void
    {
        $store = $this->store(['m-fallback' => true, 'm-ok' => false]);
        $send = new LocalMessageSend($store);
        assertStringContains('Re-encrypt it', $this->failure(fn () => $send->send($this->remote(), self::OWN, 'm-fallback', static function (): void {})));
        assertSame([], $this->calls, 'An envelope for old keys never reaches the source');
        assertStringContains('not an encrypted message', $this->failure(fn () => $send->replaceEnvelope(self::OWN, 'm-fallback', 'plain text')));
        $send->replaceEnvelope(self::OWN, 'm-fallback', str_replace('Ciphertext', 'Re-encrypted', self::ENVELOPE));
        assertStringContains('Re-encrypted', $store->message('m-fallback')['encrypted_envelope']);
        assertSame(0, $store->deliveries()->get('m-fallback')['reencrypt']);
        assertStringContains('does not need re-encrypting', $this->failure(fn () => $send->replaceEnvelope(self::OWN, 'm-fallback', self::ENVELOPE)));
        $send->send($this->remote(), self::OWN, 'm-ok', static function (): void {});
        assertStringContains('already sent', $this->failure(fn () => $send->replaceEnvelope(self::OWN, 'm-ok', self::ENVELOPE)));
        // Someone else's message, another key, an unknown ID, a kept message: refused before the source.
        $this->calls = [];
        assertStringContains('No message of yours', $this->failure(fn () => $send->send($this->remote(), ['identity_id' => 'openpgp:other', 'username_token' => 'alice'], 'm-fallback', static function (): void {})));
        assertStringContains('No message of yours', $this->failure(fn () => $send->send($this->remote(), self::OWN, 'm-missing', static function (): void {})));
        $store->deliveries()->markEarlier('m-kept', 'kept_local');
        $store->acceptEnvelope($this->row('m-kept'));
        assertStringContains('kept here only', $this->failure(fn () => $send->send($this->remote(), self::OWN, 'm-kept', static function (): void {})));
        assertSame([], $this->calls);
    }

    public function testAMessageNoKeyOpensIsKeptAndCanBeSentLater(): void
    {
        $store = $this->store(['m-old' => true]);
        $deliveries = $store->deliveries();
        assertSame(false, $deliveries->unkeep('m-old'), 'Only a kept message can be sent later');
        assertSame(true, $deliveries->keepLocal('m-old', 'No key in this browser can open this message.'));
        $record = $deliveries->get('m-old');
        assertSame(['kept_local', 'No key in this browser can open this message.'], [$record['state'], $record['last_error']]);
        assertSame([], $store->waitingFrom('alice'), 'A kept message no longer blocks catch-up');
        assertSame([], $store->earlierFrom('alice'), 'Nor is it asked about as an earlier message');
        assertSame(false, $deliveries->keepLocal('m-old', 'again'), 'Keeping needs a waiting message');
        // Send now from a browser that holds its key: waiting again, re-encrypt first.
        assertSame(true, $deliveries->unkeep('m-old'));
        assertSame(['waiting', 1], [$deliveries->get('m-old')['state'], $deliveries->get('m-old')['reencrypt']]);
        assertSame(['m-old'], array_column($store->waitingFrom('alice'), 'message_id'));
    }

    public function testKeysComeFromTheSourceForBothSides(): void
    {
        $keys = (new LocalMessageSend($this->store([])))->keys($this->remote(), self::OWN, 'Bob');
        assertSame(['sender_keys' => ["-----BEGIN PGP PUBLIC KEY BLOCK-----\nalice-1\n", "-----BEGIN PGP PUBLIC KEY BLOCK-----\nalice-2\n"],
            'recipient_keys' => ["-----BEGIN PGP PUBLIC KEY BLOCK-----\nbob-1\n"]], $keys);
        assertStringContains('no keys for nobody', $this->failure(fn () => (new LocalMessageSend($this->store([])))->keys($this->remote(), self::OWN, 'nobody')));
        assertStringContains('Recipient username is invalid', $this->failure(fn () => (new LocalMessageSend($this->store([])))->keys($this->remote(), self::OWN, '../x')));
    }

    /** @param array<string, bool> $waiting message ID => reencrypt */
    private function store(array $waiting): PrivateMessageStore
    {
        $this->calls = [];
        $store = new PrivateMessageStore(new \PDO('sqlite::memory:'));
        foreach ($waiting as $id => $reencrypt) {
            $store->acceptEnvelope($this->row($id));
            $store->deliveries()->recordWaiting($id, $reencrypt);
        }
        return $store;
    }

    /** @return array<string, string> */
    private function row(string $id): array
    {
        return ['message_id' => $id, 'created_at' => '2026-11-28T12:00:00Z', 'sender_username_token' => 'alice', 'recipient_username_token' => 'bob',
            'sender_identity_id' => 'openpgp:alice', 'encrypted_envelope' => self::ENVELOPE];
    }

    /** A stand-in source, scripted by message ID. */
    private function remote(): LocalDevelopmentRemote
    {
        return new LocalDevelopmentRemote('https://source.example', function (string $method, string $url, array $headers, string $body): array {
            $path = (string) parse_url($url, PHP_URL_PATH);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $json = static fn (int $status, array $data): array => ['status' => $status, 'headers' => [], 'body' => json_encode($data)];
            if ($path === '/api/private_messages/recipient_keys') {
                $keys = ['alice' => ['alice-1', 'alice-2'], 'bob' => ['bob-1']][$query['username_token']] ?? [];
                return $json(200, ['status' => 'ok', 'keys' => array_map(static fn (string $k): array => ['public_key' => "-----BEGIN PGP PUBLIC KEY BLOCK-----\n$k\n"], $keys)]);
            }
            $data = json_decode($body, true);
            $this->calls[] = $method . ' ' . $path . ' ' . $data['message_id'];
            $message = ['message_id' => $data['message_id'], 'created_at' => '2026-11-28T12:00:09Z', 'sender_username_token' => 'alice', 'recipient_username_token' => $data['recipient_username_token']];
            return match ($data['message_id']) {
                'm-refuse' => $json(400, ['status' => 'error', 'error' => 'Recipient has no approved profile keys.']),
                'm-bad' => ['status' => 502, 'headers' => [], 'body' => '<html>Bad gateway</html>'],
                'm-other' => $json(201, ['status' => 'ok', 'message' => ['message_id' => 'someone-else'] + $message]),
                default => $json(201, ['status' => 'ok', 'message' => $message]),
            };
        });
    }

    private function failure(\Closure $work): string
    {
        try {
            $work();
        } catch (\Throwable $error) {
            return $error->getMessage();
        }
        throw new RuntimeException('Expected a failure.');
    }
}
