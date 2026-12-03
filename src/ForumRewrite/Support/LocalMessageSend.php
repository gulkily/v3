<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Messaging\PrivateMessageStore;
use InvalidArgumentException;
use RuntimeException;

/**
 * Sends messages written in a connected local copy to the source, through the relay. The browser
 * signs in and encrypts; this class forwards ciphertext and keeps the delivery record honest:
 * only the source's matching answer marks a message sent, and every failure is recorded.
 */
final class LocalMessageSend
{
    public function __construct(private readonly PrivateMessageStore $store) {}

    /**
     * The source's current encryption keys for you and the recipient. The remote is signed in.
     *
     * @param array{identity_id:string,username_token:string} $own
     * @return array{sender_keys:list<string>,recipient_keys:list<string>}
     */
    public function keys(LocalDevelopmentRemote $remote, array $own, string $recipientUsernameToken): array
    {
        $recipient = $this->usernameToken($recipientUsernameToken);
        return ['sender_keys' => $remote->recipientKeys($own['username_token']), 'recipient_keys' => $remote->recipientKeys($recipient)];
    }

    /**
     * Delivers one waiting message. A message already sent answers at once without the source.
     *
     * @param array{identity_id:string,username_token:string} $own
     * @param \Closure(): void $signIn signs the remote in; called only when the source is needed
     * @return array{message_id:string,created_at:string,delivery_state:string,already_sent:bool}
     */
    public function send(LocalDevelopmentRemote $remote, array $own, string $messageId, \Closure $signIn): array
    {
        [$message, $record] = $this->ownWaiting($own, $messageId, allowSent: true);
        if ($record['state'] === 'sent') {
            return ['message_id' => $messageId, 'created_at' => (string) $message['created_at'], 'delivery_state' => 'sent', 'already_sent' => true];
        }
        if ($record['reencrypt'] === 1) {
            throw new InvalidArgumentException('This message was encrypted with keys from this copy. Re-encrypt it for current keys first.');
        }
        try {
            $signIn();
            $accepted = $remote->sendMessage($messageId, (string) $message['recipient_username_token'], (string) $message['encrypted_envelope']);
            if ($accepted['message_id'] !== $messageId || $accepted['sender_username_token'] !== $own['username_token']
                    || $accepted['recipient_username_token'] !== (string) $message['recipient_username_token']) {
                throw new RuntimeException($remote->source() . ' answered for a different message.');
            }
        } catch (\Throwable $error) {
            $this->store->deliveries()->markFailed($messageId, $error->getMessage());
            throw $error;
        }
        $deliveries = $this->store->deliveries();
        $deliveries->transaction(function () use ($messageId, $accepted, $deliveries): void {
            $this->store->setCreatedAt($messageId, $accepted['created_at']);
            $deliveries->markSent($messageId, gmdate('Y-m-d\TH:i:s\Z'));
        });
        return ['message_id' => $messageId, 'created_at' => $accepted['created_at'], 'delivery_state' => 'sent', 'already_sent' => false];
    }

    /**
     * Swaps a waiting message's envelope (encrypted with this copy's keys) for one the browser
     * re-encrypted for the source's current keys. Same ID, same sender; never once sent.
     *
     * @param array{identity_id:string,username_token:string} $own
     */
    public function replaceEnvelope(array $own, string $messageId, string $envelope): void
    {
        if (!str_starts_with(trim($envelope), '-----BEGIN PGP MESSAGE-----') || !str_contains($envelope, '-----END PGP MESSAGE-----')) {
            throw new InvalidArgumentException('The re-encrypted message is not an encrypted message.');
        }
        [, $record] = $this->ownWaiting($own, $messageId, allowSent: false);
        if ($record['reencrypt'] !== 1) throw new InvalidArgumentException('This message does not need re-encrypting.');
        $deliveries = $this->store->deliveries();
        $deliveries->transaction(function () use ($own, $messageId, $envelope, $deliveries): void {
            $this->store->replaceEnvelope($messageId, $own['username_token'], $envelope);
            $deliveries->markReencrypted($messageId);
        });
    }

    /**
     * @param array{identity_id:string,username_token:string} $own
     * @return array{0:array<string, string>,1:array<string, mixed>}
     */
    private function ownWaiting(array $own, string $messageId, bool $allowSent): array
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $messageId) !== 1) throw new InvalidArgumentException('Message ID is invalid.');
        $message = $this->store->message($messageId);
        if ($message === null || $message['sender_username_token'] !== $own['username_token'] || strtolower($message['sender_identity_id']) !== $own['identity_id']) {
            throw new InvalidArgumentException('No message of yours from this key has this ID here.');
        }
        $record = $this->store->deliveries()->get($messageId);
        if ($record === null || $record['state'] === 'kept_local') throw new InvalidArgumentException('This message is kept here only.');
        if ($record['state'] === 'sent' && !$allowSent) throw new InvalidArgumentException('This message was already sent.');
        return [$message, $record];
    }

    private function usernameToken(string $token): string
    {
        $token = strtolower(trim($token));
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $token) !== 1) throw new InvalidArgumentException('Recipient username is invalid.');
        return $token;
    }
}
