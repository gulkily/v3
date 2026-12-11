<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\ReadModel\ReadModelSchema;

/** A conversation with an old username can say where the account went (renamed). */
final class ProfileRenamedAwayTest
{
    public function testFindsTheAccountThatLeftAName(): void
    {
        $pdo = $this->pdo();
        $this->profile($pdo, 'openpgp:aaa', 'claude-ilya-agent', 1);
        $this->rename($pdo, 'openpgp:aaa', '2026-12-10T10:00:00Z', 'claude', 'claude-ilya-agent');
        // Leftover keys still called claude do not hide the move.
        $this->profile($pdo, 'openpgp:bbb', 'claude', 1);

        $moved = ProfileRepository::renamedAwayFrom($pdo, 'Claude');
        assertSame('claude-ilya-agent', $moved['username_token'] ?? null);
        assertSame('claude-ilya-agent', $moved['profile_slug'] ?? null);
        assertSame(null, ProfileRepository::renamedAwayFrom($pdo, 'claude-ilya-agent'), 'the current name did not move');
        assertSame(null, ProfileRepository::renamedAwayFrom($pdo, 'nobody'));
    }

    public function testIntermediateNamesNewestMoveAndApproval(): void
    {
        $pdo = $this->pdo();
        $this->profile($pdo, 'openpgp:ccc', 'third', 1);
        $this->rename($pdo, 'openpgp:ccc', '2026-12-01T00:00:00Z', 'first', 'second');
        $this->rename($pdo, 'openpgp:ccc', '2026-12-02T00:00:00Z', 'second', 'third');
        assertSame('third', ProfileRepository::renamedAwayFrom($pdo, 'second')['username_token'] ?? null, 'an intermediate name points at the current one');
        assertSame('third', ProfileRepository::renamedAwayFrom($pdo, 'first')['username_token'] ?? null);

        $this->profile($pdo, 'openpgp:ddd', 'newer', 1);
        $this->rename($pdo, 'openpgp:ddd', '2026-12-05T00:00:00Z', 'first', 'newer');
        assertSame('newer', ProfileRepository::renamedAwayFrom($pdo, 'first')['username_token'] ?? null, 'the newest move wins');

        $this->profile($pdo, 'openpgp:eee', 'unapproved', 0);
        $this->rename($pdo, 'openpgp:eee', '2026-12-06T00:00:00Z', 'gone', 'unapproved');
        assertSame(null, ProfileRepository::renamedAwayFrom($pdo, 'gone'), 'only approved accounts are pointed at');
    }

    private function pdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        foreach (ReadModelSchema::statements() as $statement) $pdo->exec($statement);
        return $pdo;
    }

    private function profile(PDO $pdo, string $identity, string $name, int $approved): void
    {
        $pdo->prepare('INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint, bootstrap_post_id, bootstrap_thread_id, public_key, is_approved)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$identity, $name, $name, $name, $name . '-x', substr($identity, 8), 'p', 't', 'k', $approved]);
    }

    private function rename(PDO $pdo, string $identity, string $at, string $from, string $to): void
    {
        $pdo->prepare("INSERT INTO activity (created_at, kind, record_family, label, board_tags_json, author_identity_id, author_label)
            VALUES (?, 'profile_name_change', 'profile_name', ?, '[]', ?, ?)")
            ->execute([$at, 'Changed username from ' . $from . ' to ' . $to, $identity, $to]);
    }
}
