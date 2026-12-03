<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use Closure;
use ForumRewrite\Push\PushDelivery;
use ForumRewrite\Push\PushEndpointPolicy;
use ForumRewrite\Push\PushSender;
use ForumRewrite\Push\PushSendResult;
use ForumRewrite\Push\PushSubscription;
use ForumRewrite\Push\PushSubscriptionStore;
use ForumRewrite\Push\PushVapidKeys;
use ForumRewrite\Push\WebPushCrypto;

/**
 * Preferences → Notifications: the routes a signed-in member's browser uses to turn
 * notifications on and off for one device and to send itself a test.
 *
 *   GET  /api/push/key          the site's push key (made on first use)
 *   POST /api/push/subscribe    {endpoint, keys: {p256dh, auth}}
 *   POST /api/push/unsubscribe  {endpoint}
 *   POST /api/push/test         {endpoint}
 *
 * POSTs need JSON with X-Requested-With: ForumPush, which no other site's form can send.
 * The flag check (FORUM_PUSH_ENABLED) is the router's.
 */
final class PushApiController
{
    /** @return array{title:string,body:string,url:string,tag:string} The test notification, titled with the installed app's name. */
    public static function testPayload(): array
    {
        return ['title' => \ForumRewrite\Push\PushNotifier::siteTitle(), 'body' => 'Test notification', 'url' => '/tools/preferences/', 'tag' => 'push-test'];
    }

    /**
     * @param Closure(): (array<string, mixed>|null) $viewerProfile
     * @param Closure(): PushSubscriptionStore $openStore
     * @param Closure(): PushSender $sender
     * @param Closure(): int|null $clock
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly Closure $viewerProfile,
        private readonly Closure $openStore,
        private readonly PushVapidKeys $keys,
        private readonly Closure $sender,
        private readonly PushEndpointPolicy $policy = new PushEndpointPolicy(),
        private readonly ?Closure $clock = null,
    ) {
    }

    public function key(string $method): void
    {
        if ($method !== 'GET') {
            $this->error(405, 'Only GET is supported.', ['Allow: GET']);
            return;
        }
        if ($this->viewer() === null) {
            $this->error(401, 'Sign in to turn on notifications.');
            return;
        }
        $this->ok(['public_key' => WebPushCrypto::base64UrlEncode($this->keys->publicKeyRaw())]);
    }

    /** @param array<string, mixed> $query */
    public function subscribe(string $method, array $query = []): void
    {
        $input = $this->guardedInput($method, $query);
        if ($input === null) {
            return;
        }
        [$viewer, $data] = $input;
        $endpoint = is_string($data['endpoint'] ?? null) ? $data['endpoint'] : '';
        $keys = is_array($data['keys'] ?? null) ? $data['keys'] : [];
        try {
            $subscription = PushSubscription::fromBrowser($endpoint, (string) ($keys['p256dh'] ?? ''), (string) ($keys['auth'] ?? ''));
        } catch (\InvalidArgumentException) {
            $this->error(400, 'Send endpoint and keys (p256dh, auth) from the browser\'s subscription.');
            return;
        }
        if (!$this->policy->allows($endpoint)) {
            $this->error(422, 'This browser\'s push service is not one this site sends to.');
            return;
        }
        $sessionKey = $this->routeServices->viewerSessions()->sessionKey();
        if ($sessionKey === '') {
            $this->error(401, 'Sign in to turn on notifications.');
            return;
        }
        try {
            ($this->openStore)()->save($subscription, $viewer['username'], $viewer['identity_id'], $sessionKey, $this->now());
        } catch (\Throwable) {
            $this->error(503, 'Notifications could not be turned on; try again.');
            return;
        }
        $this->ok(['public_key' => WebPushCrypto::base64UrlEncode($this->keys->publicKeyRaw())]);
    }

    /** @param array<string, mixed> $query */
    public function unsubscribe(string $method, array $query = []): void
    {
        $input = $this->guardedInput($method, $query);
        if ($input === null) {
            return;
        }
        [$viewer, $data] = $input;
        $endpoint = is_string($data['endpoint'] ?? null) ? $data['endpoint'] : '';
        try {
            $store = ($this->openStore)();
            $row = $endpoint !== '' ? $store->find($endpoint) : null;
            if ($row !== null && $row['username'] === $viewer['username']) {
                $store->delete($endpoint);
            }
        } catch (\Throwable) {
            $this->error(503, 'Notifications could not be turned off; try again.');
            return;
        }
        $this->ok([]);
    }

    /** @param array<string, mixed> $query */
    public function test(string $method, array $query = []): void
    {
        $input = $this->guardedInput($method, $query);
        if ($input === null) {
            return;
        }
        [$viewer, $data] = $input;
        $endpoint = is_string($data['endpoint'] ?? null) ? $data['endpoint'] : '';
        try {
            $store = ($this->openStore)();
            $row = $endpoint !== '' ? $store->find($endpoint) : null;
            if ($row === null || $row['username'] !== $viewer['username']) {
                $this->ok(['outcome' => PushSendResult::GONE, 'reason' => 'not turned on']);
                return;
            }
            $delivery = new PushDelivery($store, ($this->sender)(), $this->routeServices->viewerSessions()->signedInIdentityForKey(...));
            $result = $delivery->toDevice($row, self::testPayload(), $this->now());
            if ($result->reason === 'signed out' && $result->status === 0) {
                $this->ok(['outcome' => PushSendResult::GONE, 'reason' => 'signed out']);
                return;
            }
        } catch (\Throwable) {
            $this->error(503, 'The test could not be sent; try again.');
            return;
        }
        $this->ok(['outcome' => $result->outcome, 'http_status' => $result->status, 'reason' => $result->reason]);
    }

    /**
     * A browser's Turn on failure details (Key: value text the page shows under Details),
     * kept for operators at /tools/push-reports/. Best effort for the browser.
     *
     * @param array<string, mixed> $query
     */
    public function report(string $method, array $query = []): void
    {
        $input = $this->guardedInput($method, $query);
        if ($input === null) {
            return;
        }
        [$viewer, $data] = $input;
        $text = is_string($data['report'] ?? null) ? str_replace("\r\n", "\n", $data['report']) : '';
        if (trim($text) === '' || !mb_check_encoding($text, 'UTF-8')) {
            $this->error(400, 'Send JSON {"report": "<text>"}.');
            return;
        }
        if (strlen($text) > PushSubscriptionStore::MAX_REPORT_BYTES) {
            $this->error(413, 'The report is over ' . PushSubscriptionStore::MAX_REPORT_BYTES . ' bytes.');
            return;
        }
        try {
            $stored = ($this->openStore)()->addReport($viewer['username'], $text, $this->now());
        } catch (\Throwable) {
            $this->error(503, 'The report could not be saved.');
            return;
        }
        if (!$stored) {
            $this->error(429, 'Too many reports this hour.', ['Retry-After: 3600']);
            return;
        }
        $this->ok([]);
    }

    /** Tools → push reports, operators only: the newest Turn on failure reports as plain text. */
    public function reportsPage(bool $viewerIsOperator): void
    {
        if (!$viewerIsOperator) {
            $this->routeServices->sendText("Only operators can read push reports.\n", 403, $this->routeServices->noStoreHeaders());
            return;
        }
        $reports = ($this->openStore)()->reports();
        if ($reports === []) {
            $this->routeServices->sendText("No push reports.\n", 200, $this->routeServices->noStoreHeaders());
            return;
        }
        $blocks = array_map(static fn (array $report): string => 'Report: ' . $report['id'] . "\n"
            . 'Received: ' . gmdate('Y-m-d\TH:i:s\Z', $report['received_at']) . "\n"
            . 'Username: ' . $report['username'] . "\n"
            . rtrim($report['body'], "\n") . "\n", $reports);
        $this->routeServices->sendText(implode("\n", $blocks), 200, $this->routeServices->noStoreHeaders());
    }

    /** @return array{username:string,identity_id:string}|null */
    private function viewer(): ?array
    {
        $profile = ($this->viewerProfile)();
        if (!is_array($profile)) {
            return null;
        }
        $identityId = strtolower((string) ($profile['identity_id'] ?? ''));
        if ($identityId === '') {
            return null;
        }
        $username = strtolower(trim((string) ($profile['username'] ?? '')));

        return ['username' => $username !== '' ? $username : $identityId, 'identity_id' => $identityId];
    }

    /**
     * @param array<string, mixed> $query
     * @return array{0:array{username:string,identity_id:string},1:array<string,mixed>}|null
     */
    private function guardedInput(string $method, array $query): ?array
    {
        if ($method !== 'POST') {
            $this->error(405, 'Only POST is supported.', ['Allow: POST']);
            return null;
        }
        $viewer = $this->viewer();
        if ($viewer === null) {
            $this->error(401, 'Sign in to use notifications.');
            return null;
        }
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'ForumPush'
            || !str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')
            || in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site', 'same-site'], true)) {
            $this->error(403, 'Send JSON with the header X-Requested-With: ForumPush.');
            return null;
        }

        return [$viewer, $this->routeServices->requestData($query)];
    }

    private function now(): int
    {
        return $this->clock !== null ? ($this->clock)() : time();
    }

    /** @param array<string, mixed> $payload */
    private function ok(array $payload): void
    {
        $this->routeServices->sendJson(['status' => 'ok'] + $payload, 200, $this->routeServices->noStoreHeaders());
    }

    /** @param list<string> $headers */
    private function error(int $status, string $message, array $headers = []): void
    {
        $this->routeServices->sendJson(['status' => 'error', 'error' => $message], $status, [...$headers, ...$this->routeServices->noStoreHeaders()]);
    }
}
