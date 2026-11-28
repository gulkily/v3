<?php

declare(strict_types=1);

namespace ForumRewrite\Messaging;

/**
 * Adds delivery_state to the viewer's own messages in a connected local copy, so a message
 * that has not reached the source yet is marked in the first paint. Elsewhere nothing changes.
 */
final class LocalMessageDeliveryView
{
    /**
     * @param list<array<string, mixed>> $messages
     * @param array{username_token:string}|null $connection
     * @return list<array<string, mixed>>
     */
    public static function decorate(PrivateMessageStore $store, ?array $connection, string $viewerUsernameToken, array $messages): array
    {
        if ($connection === null || $connection['username_token'] !== strtolower($viewerUsernameToken) || $messages === []) return $messages;
        $own = array_values(array_filter(array_map(
            static fn (array $message): string => ($message['sender_username_token'] ?? '') === $connection['username_token'] ? (string) ($message['message_id'] ?? '') : '',
            $messages), static fn (string $id): bool => $id !== ''));
        $states = $store->deliveries()->states($own);
        foreach ($messages as $index => $message) {
            $state = $states[(string) ($message['message_id'] ?? '')] ?? null;
            if ($state === null) continue;
            $messages[$index]['delivery_state'] = $state['state'];
            if ($state['state'] === 'waiting' && $state['reencrypt'] === 1) $messages[$index]['delivery_reencrypt'] = 1;
        }
        return $messages;
    }
}
