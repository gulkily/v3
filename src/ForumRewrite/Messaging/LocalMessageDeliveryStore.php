<?php

declare(strict_types=1);

namespace ForumRewrite\Messaging;

use InvalidArgumentException;
use PDO;

/**
 * In a connected local development copy: which messages written here still have to reach the
 * source. The record, not the browser, decides "waiting"; only the source's acceptance clears it.
 * Lives in the private-message database, so an envelope and its record are saved together.
 *
 * States: waiting (not on the source yet), sent (the source has it), kept_local (the member chose
 * to keep an earlier message here). reencrypt = 1 means the envelope was encrypted with this
 * copy's keys and must be re-encrypted for the source's current keys before it is sent.
 */
final class LocalMessageDeliveryStore
{
    public const STATES = ['waiting', 'sent', 'kept_local'];

    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS private_message_deliveries (
            message_id TEXT PRIMARY KEY,
            state TEXT NOT NULL,
            reencrypt INTEGER NOT NULL DEFAULT 0,
            attempts INTEGER NOT NULL DEFAULT 0,
            last_error TEXT NOT NULL DEFAULT \'\',
            last_attempt_at TEXT NOT NULL DEFAULT \'\',
            sent_at TEXT NOT NULL DEFAULT \'\'
        )');
    }

    /** @template T @param callable(): T $work @return T */
    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) return $work();
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    /** A new waiting record; an existing record (a retried send) is left as it is. */
    public function recordWaiting(string $messageId, bool $reencrypt): void
    {
        $this->pdo->prepare('INSERT INTO private_message_deliveries (message_id, state, reencrypt) VALUES (?, \'waiting\', ?)
            ON CONFLICT(message_id) DO NOTHING')->execute([$messageId, $reencrypt ? 1 : 0]);
    }

    /** @return array{message_id:string,state:string,reencrypt:int,attempts:int,last_error:string,last_attempt_at:string,sent_at:string}|null */
    public function get(string $messageId): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM private_message_deliveries WHERE message_id = ?');
        $statement->execute([$messageId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) return null;
        $row['reencrypt'] = (int) $row['reencrypt'];
        $row['attempts'] = (int) $row['attempts'];
        return $row;
    }

    /** @param list<string> $messageIds @return array<string, array{state:string,reencrypt:int}> message ID => state */
    public function states(array $messageIds): array
    {
        $states = [];
        foreach (array_chunk(array_values(array_unique($messageIds)), 500) as $chunk) {
            $statement = $this->pdo->prepare('SELECT message_id, state, reencrypt FROM private_message_deliveries WHERE message_id IN ('
                . implode(',', array_fill(0, count($chunk), '?')) . ')');
            $statement->execute($chunk);
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $states[(string) $row['message_id']] = ['state' => (string) $row['state'], 'reencrypt' => (int) $row['reencrypt']];
            }
        }
        return $states;
    }

    public function markSent(string $messageId, string $sentAt): void
    {
        $this->pdo->prepare('INSERT INTO private_message_deliveries (message_id, state, sent_at) VALUES (?, \'sent\', ?)
            ON CONFLICT(message_id) DO UPDATE SET state = \'sent\', reencrypt = 0, last_error = \'\', sent_at = excluded.sent_at')
            ->execute([$messageId, $sentAt]);
    }

    public function markFailed(string $messageId, string $error): void
    {
        $this->pdo->prepare('UPDATE private_message_deliveries SET attempts = attempts + 1, last_error = ?, last_attempt_at = ?
            WHERE message_id = ? AND state = \'waiting\'')->execute([mb_substr($error, 0, 500), gmdate('Y-m-d\TH:i:s\Z'), $messageId]);
    }

    public function markReencrypted(string $messageId): void
    {
        $this->pdo->prepare('UPDATE private_message_deliveries SET reencrypt = 0 WHERE message_id = ? AND state = \'waiting\'')->execute([$messageId]);
    }

    /** A waiting message that cannot be sent (no key here opens it): kept here, with the reason. */
    public function keepLocal(string $messageId, string $reason): bool
    {
        $statement = $this->pdo->prepare('UPDATE private_message_deliveries SET state = \'kept_local\', last_error = ?, last_attempt_at = ?
            WHERE message_id = ? AND state = \'waiting\'');
        $statement->execute([mb_substr($reason, 0, 500), gmdate('Y-m-d\TH:i:s\Z'), $messageId]);
        return $statement->rowCount() === 1;
    }

    /** Send a kept message after all (another browser may hold its key): waiting again, re-encrypt first. */
    public function unkeep(string $messageId): bool
    {
        $statement = $this->pdo->prepare('UPDATE private_message_deliveries SET state = \'waiting\', reencrypt = 1
            WHERE message_id = ? AND state = \'kept_local\'');
        $statement->execute([$messageId]);
        return $statement->rowCount() === 1;
    }

    /** Earlier local-only messages: waiting (to send, re-encrypted) or kept_local. */
    public function markEarlier(string $messageId, string $state): void
    {
        if (!in_array($state, ['waiting', 'kept_local'], true)) throw new InvalidArgumentException('Unknown delivery state.');
        $this->pdo->prepare('INSERT INTO private_message_deliveries (message_id, state, reencrypt) VALUES (?, ?, ?)
            ON CONFLICT(message_id) DO NOTHING')->execute([$messageId, $state, $state === 'waiting' ? 1 : 0]);
    }
}
