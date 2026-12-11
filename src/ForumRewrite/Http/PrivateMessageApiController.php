<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Messaging\ApprovedUserKeyResolver;
use ForumRewrite\Messaging\PrivateMessageMailboxService;
use ForumRewrite\Messaging\PrivateMessageStore;
use ForumRewrite\Messaging\InvalidHistoryCursor;
use InvalidArgumentException;
use RuntimeException;

final class PrivateMessageApiController
{
    /**
     * @param \Closure(): (array<string, mixed>|null) $authenticatedViewerProfile
     * @param \Closure(): PrivateMessageStore $privateMessageStore
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $authenticatedViewerProfile,
        private readonly \Closure $privateMessageStore,
        private readonly ?\Closure $recordHistoryActivity = null,
        private readonly ?\Closure $historySyncStore = null,
        /** @var (\Closure(): (array{source:string,identity_id:string,username_token:string,connected_at:string}|null))|null */
        private readonly ?\Closure $localConnection = null,
    ) {
    }

    /** @return array{source:string,identity_id:string,username_token:string,connected_at:string}|null */
    private function connection(): ?array
    {
        return $this->localConnection === null ? null : ($this->localConnection)();
    }

    /** @param array<string, mixed> $query */
    public function send(string $method, array $query): void
    {
        if ($method !== 'POST') {
            $this->methodNotAllowed();
            return;
        }

        $viewer = $this->viewer();
        if ($viewer === null) {
            return;
        }

        try {
            $input = $this->routeServices->requestData($query);
            $message = array_key_exists('delivery', $input) ? $this->sendForDelivery($viewer, $input) : $this->service()->send($viewer, $input);
            $this->routeServices->sendJson(['status' => 'ok', 'message' => $message], 201, $this->routeServices->noStoreHeaders());
        } catch (InvalidArgumentException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 403, $this->routeServices->noStoreHeaders());
        }
    }

    /**
     * A connected local copy saves the message and its "waiting" record together; the page then
     * delivers it to the source through the relay. Only there: elsewhere "delivery" is refused.
     *
     * @param array<string, mixed> $viewer
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function sendForDelivery(array $viewer, array $input): array
    {
        $delivery = $input['delivery'];
        if (!is_string($delivery) || !in_array($delivery, ['waiting', 'reencrypt'], true)) throw new InvalidArgumentException('Delivery is invalid.');
        $connection = $this->connection();
        if ($connection === null) throw new InvalidArgumentException('This copy is not connected to a source, so it keeps messages here only.');
        if ($connection['identity_id'] !== strtolower((string) ($viewer['identity_id'] ?? ''))) {
            throw new InvalidArgumentException('This copy is connected for another key. Press Connect on the Local development page.');
        }
        $store = ($this->privateMessageStore)();
        $deliveries = $store->deliveries();
        $message = $deliveries->transaction(function () use ($viewer, $input, $delivery, $deliveries): array {
            $message = $this->service()->send($viewer, $input);
            $deliveries->recordWaiting((string) $message['message_id'], $delivery === 'reencrypt');
            return $message;
        });
        $record = $deliveries->get((string) $message['message_id']);
        return $message + ['delivery_state' => (string) ($record['state'] ?? 'waiting'), 'reencrypt' => (int) ($record['reencrypt'] ?? 0)];
    }

    /** @param array<string, mixed> $query */
    public function inbox(string $method, array $query): void
    {
        $this->listMailbox($method, $query, 'inbox');
    }

    /** @param array<string, mixed> $query */
    public function sent(string $method, array $query): void
    {
        $this->listMailbox($method, $query, 'sent');
    }

    /** @param array<string, mixed> $query */
    public function export(string $method, array $query): void
    {
        if ($method !== 'GET') {
            $this->methodNotAllowed();
            return;
        }
        $viewer = $this->viewer();
        if ($viewer === null) {
            return;
        }
        try {
            foreach (['after_time', 'after_id'] as $field) {
                if (isset($query[$field]) && !is_string($query[$field])) throw new InvalidArgumentException('Export position is invalid.');
            }
            $page = $this->service()->export($viewer, (string) ($query['after_time'] ?? ''), (string) ($query['after_id'] ?? ''),
                $this->historySyncStore === null ? null : ($this->historySyncStore)());
            $this->routeServices->sendJson(['status' => 'ok'] + $page, 200, $this->routeServices->noStoreHeaders(), true);
        } catch (InvalidArgumentException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 403, $this->routeServices->noStoreHeaders());
        }
    }

    /** @param array<string, mixed> $query */
    public function conversations(string $method, array $query): void
    {
        if ($method !== 'GET') {
            $this->methodNotAllowed();
            return;
        }
        $viewer = $this->viewer();
        if ($viewer === null) {
            return;
        }
        try {
            if (isset($query['cursor']) && !is_string($query['cursor'])) {
                throw new InvalidArgumentException('This message list has expired. Reload Messages to start again.');
            }
            $page = $this->service()->conversations($viewer, $query['cursor'] ?? null);
            $this->routeServices->sendJson(['status' => 'ok'] + $page, 200, $this->routeServices->noStoreHeaders());
        } catch (InvalidArgumentException $exception) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => $exception->getMessage(), 'restart' => true], 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 403, $this->routeServices->noStoreHeaders());
        }
    }

    /** @param array<string, mixed> $query */
    public function conversation(string $method, array $query): void
    {
        if ($method !== 'GET') {
            $this->methodNotAllowed();
            return;
        }

        $viewer = $this->viewer();
        if ($viewer === null) {
            return;
        }

        try {
            if (isset($query['cursor']) && !is_string($query['cursor'])) throw new InvalidHistoryCursor();
            if (isset($query['username_token']) && !is_string($query['username_token'])) throw new InvalidArgumentException('Conversation counterpart is invalid.');
            $page = $this->service()->conversationPage($viewer, (string) ($query['username_token'] ?? ''), $query['cursor'] ?? null);
            $page['messages'] = \ForumRewrite\Messaging\LocalMessageDeliveryView::decorate(($this->privateMessageStore)(), $this->connection(),
                (string) ($viewer['username_token'] ?? ''), $page['messages']);
            $this->routeServices->sendJson(['status' => 'ok'] + $page, 200, $this->routeServices->noStoreHeaders());
        } catch (InvalidHistoryCursor $exception) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => $exception->getMessage(), 'restart' => true], 400, $this->routeServices->noStoreHeaders());
        } catch (InvalidArgumentException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 403, $this->routeServices->noStoreHeaders());
        }
    }

    /** @param array<string, mixed> $query */
    public function recipientKeys(string $method, array $query): void
    {
        if ($method !== 'GET') {
            $this->methodNotAllowed();
            return;
        }

        $viewer = $this->viewer();
        if ($viewer === null) {
            return;
        }

        try {
            $purpose = (string)($query['purpose'] ?? 'encryption');
            if (!in_array($purpose,['encryption','verification'],true)) throw new InvalidArgumentException('Invalid key purpose.');
            $keys = $this->service()->recipientKeys($viewer, (string) ($query['username_token'] ?? ''), $purpose==='verification');
            if ($purpose === 'encryption') {
                // Lets the composer say before typing that a recipient can't receive DMs (keys that only sign).
                $inspector = new \ForumRewrite\Security\OpenPgpKeyInspector();
                $keys = array_map(static fn (array $key): array => $key + ['can_encrypt' => $inspector->canEncrypt((string) ($key['public_key'] ?? ''))], $keys);
            }
            $payload = ['status' => 'ok', 'keys' => $keys];
            if ($purpose === 'encryption' && !in_array(true, array_column($keys, 'can_encrypt'), true)) {
                $payload += $this->renamedTo($viewer, $query);
            }
            $this->routeServices->sendJson($payload, 200, $this->routeServices->noStoreHeaders());
        } catch (InvalidArgumentException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception) + $this->renamedTo($viewer, $query), 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 403, $this->routeServices->noStoreHeaders());
        }
    }

    /** `renamed_to` when an account left this name, so the composer can say where it went; never fails the request. */
    private function renamedTo(array $viewer, array $query): array
    {
        try {
            $moved = $this->service()->renamedTo($viewer, (string) ($query['username_token'] ?? ''));
        } catch (\Throwable) {
            return [];
        }
        return $moved === null ? [] : ['renamed_to' => $moved];
    }

    /** @param array<string, mixed> $query */
    private function listMailbox(string $method, array $query, string $kind): void
    {
        if ($method !== 'GET') {
            $this->methodNotAllowed();
            return;
        }

        $viewer = $this->viewer();
        if ($viewer === null) {
            return;
        }

        try {
            $messages = $kind === 'inbox'
                ? $this->service()->inbox($viewer)
                : $this->service()->sent($viewer);
            $this->routeServices->sendJson(['status' => 'ok', 'messages' => $messages], 200, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 403, $this->routeServices->noStoreHeaders());
        }
    }

    /** @return array<string, mixed>|null */
    private function viewer(): ?array
    {
        $viewer = ($this->authenticatedViewerProfile)();
        if ($viewer !== null) {
            return $viewer;
        }

        $this->routeServices->sendJson(
            ['status' => 'error', 'error' => 'Authentication is required.'],
            401,
            $this->routeServices->noStoreHeaders(),
        );
        return null;
    }

    public function unread(string $method, array $query): void
    {
        if ($method !== 'GET') { $this->methodNotAllowed(); return; }
        $viewer = $this->viewer();
        if ($viewer === null) return;
        try {
            $counterparts = $query['counterparts'] ?? [];
            if (!is_array($counterparts)) throw new InvalidArgumentException('Conversation states must be a list.');
            $state = $this->service()->unreadState($viewer, $counterparts);
            if (($query['foreground'] ?? '') === '1' && $this->recordHistoryActivity) ($this->recordHistoryActivity)($viewer);
            $this->routeServices->sendJson(['status' => 'ok'] + $state, 200, $this->routeServices->noStoreHeaders());
        } catch (InvalidArgumentException $error) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => $error->getMessage()], 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $error) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($error), 403, $this->routeServices->noStoreHeaders());
        }
    }

    public function read(string $method, array $query): void
    {
        if ($method !== 'POST') { $this->methodNotAllowed(); return; }
        $viewer = $this->viewer();
        if ($viewer === null) return;
        try {
            // A non-simple request plus a private signed receipt prevents cross-site form writes.
            if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'ForumPrivateMessages'
                || !str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')
                || in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site', 'same-site'], true)) {
                throw new RuntimeException('A same-origin JSON request is required.');
            }
            $input = $this->routeServices->requestData($query);
            if (!is_string($input['counterpart'] ?? null) || !is_string($input['read_token'] ?? null)) {
                throw new InvalidArgumentException('A counterpart and read token are required.');
            }
            $state = $this->service()->acknowledge($viewer, $input['counterpart'], $input['read_token']);
            $this->routeServices->sendJson(['status' => 'ok'] + $state, 200, $this->routeServices->noStoreHeaders());
        } catch (InvalidArgumentException $error) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => $error->getMessage(), 'reopen' => true], 400, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $error) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($error), 403, $this->routeServices->noStoreHeaders());
        }
    }

    private function service(): PrivateMessageMailboxService
    {
        return new PrivateMessageMailboxService(
            ($this->privateMessageStore)(),
            $this->routeServices->pdo(),
            new ApprovedUserKeyResolver($this->routeServices->repositoryRoot()),
            $this->routeServices->repositoryRoot(),
            $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PUSH_ENABLED)
                ? fn (string $messageId, string $sender, string $recipient): int => $this->routeServices->recordPushNotices(
                    static fn (\ForumRewrite\Push\PushNotices $notices): int => $notices->recordMessage($messageId, $sender, $recipient))
                : null,
        );
    }

    private function methodNotAllowed(): void
    {
        $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
    }
}
