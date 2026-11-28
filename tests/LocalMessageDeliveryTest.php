<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Http\PrivateMessageApiController;
use ForumRewrite\Http\PrivateMessagePageController;
use ForumRewrite\Http\RouteServices;
use ForumRewrite\Messaging\PrivateMessageStore;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\LocalConnection;
use ForumRewrite\View\TemplateRenderer;

/**
 * A connected local copy saves a message with a "waiting" delivery record in one step, marks it
 * on the conversation's first paint, and refuses "delivery" anywhere else.
 */
final class LocalMessageDeliveryTest
{
    private const ENVELOPE = "-----BEGIN PGP MESSAGE-----\nCiphertext\n-----END PGP MESSAGE-----\n";

    public function testConnectedCopySavesTheMessageAndItsWaitingRecordTogether(): void
    {
        [$database, $store] = $this->setUp();
        try {
            $connection = ['source' => 'https://source.example', 'identity_id' => 'openpgp:alice', 'username_token' => 'alice', 'connected_at' => '2026-11-28T00:00:00Z'];
            $sent = $this->api($database, $store, $connection, 'send', 'POST', $this->message('m-1') + ['delivery' => 'waiting']);
            assertSame('ok', $sent['status'], json_encode($sent));
            assertSame('waiting', $sent['message']['delivery_state']);
            assertSame(0, $sent['message']['reencrypt']);
            assertSame('waiting', $store->deliveries()->get('m-1')['state']);

            $fallback = $this->api($database, $store, $connection, 'send', 'POST', $this->message('m-2') + ['delivery' => 'reencrypt']);
            assertSame(1, $fallback['message']['reencrypt']);

            // A retried send with the same ID keeps the first record, even once sent.
            $store->deliveries()->markSent('m-1', '2026-11-28T00:00:05Z');
            $again = $this->api($database, $store, $connection, 'send', 'POST', $this->message('m-1') + ['delivery' => 'waiting']);
            assertSame('sent', $again['message']['delivery_state']);

            $page = $this->api($database, $store, $connection, 'conversation', 'GET', ['username_token' => 'bob']);
            $states = array_column($page['messages'], 'delivery_state', 'message_id');
            assertSame(['m-1' => 'sent', 'm-2' => 'waiting'], $states);

            $html = $this->page($database, $store, $connection);
            assertStringContains('data-private-message-id="m-2" data-sender="alice"', $html);
            assertStringContains('data-delivery-state="waiting"', $html);
            assertSame(1, substr_count($html, 'data-delivery-state="waiting"'));
            // The waiting message's status is in the first paint, and the page carries the source and relay token.
            assertSame(1, substr_count($html, 'data-role="delivery-send-now"'));
            assertStringContains('data-local-source="https://source.example" data-local-token="relay-token"', $html);
            assertStringContains('/assets/local_relay', $html);
        } finally {
            @unlink($database);
        }
    }

    public function testDeliveryIsRefusedWithoutAConnectionOrForAnotherKey(): void
    {
        [$database, $store] = $this->setUp();
        try {
            $refused = $this->api($database, $store, null, 'send', 'POST', $this->message('m-1') + ['delivery' => 'waiting']);
            assertSame('error', $refused['status']);
            assertStringContains('not connected', $refused['error']);
            assertSame(null, $store->message('m-1'), 'Nothing is saved when delivery is refused');

            $other = ['source' => 'https://source.example', 'identity_id' => 'openpgp:other', 'username_token' => 'alice', 'connected_at' => '2026-11-28T00:00:00Z'];
            assertStringContains('another key', $this->api($database, $store, $other, 'send', 'POST', $this->message('m-1') + ['delivery' => 'waiting'])['error']);
            $connection = $other; $connection['identity_id'] = 'openpgp:alice';
            assertStringContains('Delivery is invalid', $this->api($database, $store, $connection, 'send', 'POST', $this->message('m-1') + ['delivery' => 'later'])['error']);

            // A never-connected copy sends as before, with no record and no marks.
            $plain = $this->api($database, $store, null, 'send', 'POST', $this->message('m-3'));
            assertSame('ok', $plain['status']);
            assertSame(false, array_key_exists('delivery_state', $plain['message']));
            assertSame(null, $store->deliveries()->get('m-3'));
            $plainPage = $this->page($database, $store, null);
            assertStringNotContains('data-delivery-state', $plainPage);
            assertStringNotContains('data-local-source', $plainPage);
        } finally {
            @unlink($database);
        }
    }

    public function testConnectionNoteNeedsALoopbackDevelopmentRequest(): void
    {
        $path = sys_get_temp_dir() . '/local-connection-' . bin2hex(random_bytes(4)) . '/local_connection.json';
        $connection = new LocalConnection($path);
        assertSame(null, $connection->read());
        $connection->write('https://source.example', 'OPENPGP:ALICE', 'Alice');
        assertSame(['source' => 'https://source.example', 'identity_id' => 'openpgp:alice', 'username_token' => 'alice'],
            array_intersect_key((array) $connection->read(), array_flip(['source', 'identity_id', 'username_token'])));
        assertSame('600', substr(sprintf('%o', fileperms($path)), -3));
        // Outside `./v3 start` on loopback, the note is ignored.
        assertSame(null, $connection->activeFor(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_HOST' => 'example.com']));
        @unlink($path); @rmdir(dirname($path));
    }

    /** @return array{0:string,1:PrivateMessageStore} */
    private function setUp(): array
    {
        $database = sys_get_temp_dir() . '/local-message-delivery-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $pdo = new \PDO('sqlite:' . $database);
        $pdo->exec('CREATE TABLE profiles (identity_id TEXT PRIMARY KEY, profile_slug TEXT NOT NULL, username TEXT NOT NULL,
            username_token TEXT NOT NULL, fallback_label TEXT NOT NULL, signer_fingerprint TEXT NOT NULL, bootstrap_post_id TEXT NOT NULL,
            bootstrap_thread_id TEXT NOT NULL, public_key TEXT NOT NULL, is_approved INTEGER NOT NULL, approved_by_identity_id TEXT NULL,
            approved_by_profile_slug TEXT NULL, approved_by_label TEXT NULL, post_count INTEGER NOT NULL, thread_count INTEGER NOT NULL)');
        foreach (['alice', 'bob'] as $name) {
            $pdo->prepare('INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint, bootstrap_post_id,
                bootstrap_thread_id, public_key, is_approved, post_count, thread_count) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, 0)')
                ->execute(['openpgp:' . $name, 'openpgp-' . $name, $name, $name, $name, str_repeat('A', 40), 'identity-' . $name, 'thread-' . $name, 'PUBLIC KEY ' . $name]);
        }
        return [$database, new PrivateMessageStore(new \PDO('sqlite::memory:'))];
    }

    /** @return array<string, string> */
    private function message(string $id): array
    {
        return ['message_id' => $id, 'recipient_username_token' => 'bob', 'encrypted_envelope' => self::ENVELOPE];
    }

    private function services(string $database): RouteServices
    {
        $viewer = ['identity_id' => 'openpgp:alice', 'username_token' => 'alice', 'is_approved' => 1];
        return new RouteServices($database, new TemplateRenderer(__DIR__ . '/../templates', 'test'), 'test', false, static fn (): array => $viewer,
            __DIR__ . '/fixtures/parity_minimal_v1', dirname(__DIR__), null, null,
            FeatureFlagEvaluator::forApplication(__DIR__ . '/fixtures/parity_minimal_v1', dirname(__DIR__)), static fn (): array => $viewer);
    }

    /** @param array<string, mixed>|null $connection @param array<string, mixed> $query @return array<string, mixed> */
    private function api(string $database, PrivateMessageStore $store, ?array $connection, string $action, string $method, array $query): array
    {
        $viewer = ['identity_id' => 'openpgp:alice', 'username_token' => 'alice', 'is_approved' => 1];
        $controller = new PrivateMessageApiController($this->services($database), static fn (): array => $viewer,
            static fn (): PrivateMessageStore => $store, null, null, static fn (): ?array => $connection);
        ob_start();
        $controller->$action($method, $query);
        return json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed>|null $connection */
    private function page(string $database, PrivateMessageStore $store, ?array $connection): string
    {
        $viewer = ['identity_id' => 'openpgp:alice', 'username_token' => 'alice', 'is_approved' => 1];
        $controller = new PrivateMessagePageController($this->services($database), static fn (): array => $viewer,
            static fn (): PrivateMessageStore => $store, static fn (): ?array => $connection, static fn (): string => 'relay-token');
        ob_start();
        $controller->conversation('GET', 'bob');
        return (string) ob_get_clean();
    }
}
