<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use PDO;

/**
 * Who `/user/<name>` and @mentions reach when several keys share a name.
 *
 * The rule: of the profiles whose current name has the token, the one with the lowest
 * identity ID owns the route. Identity records must live at a path built from their ID
 * (`CanonicalRecordRepository::loadIdentity()`), so this is the same as the first identity
 * file in sorted path order, which is how a full rebuild has always assigned routes. The
 * rebuild and the in-place updates both call this class, so they cannot disagree.
 */
final class UsernameRoutes
{
    /** Fills username_routes from scratch; the profiles table must be complete. */
    public static function rebuildAll(PDO $pdo): void
    {
        $pdo->exec('DELETE FROM username_routes');
        $pdo->exec(
            'INSERT INTO username_routes (username_token, identity_id)
             SELECT username_token, MIN(identity_id) FROM profiles GROUP BY username_token'
        );
    }

    /** Reassigns one token after a profile gained or lost it. */
    public static function refresh(PDO $pdo, string $usernameToken): void
    {
        $owner = $pdo->prepare('SELECT MIN(identity_id) FROM profiles WHERE username_token = :username_token');
        $owner->execute(['username_token' => $usernameToken]);
        $identityId = $owner->fetchColumn();
        $pdo->prepare('DELETE FROM username_routes WHERE username_token = :username_token')
            ->execute(['username_token' => $usernameToken]);
        if (is_string($identityId) && $identityId !== '') {
            $pdo->prepare('INSERT INTO username_routes (username_token, identity_id) VALUES (:username_token, :identity_id)')
                ->execute(['username_token' => $usernameToken, 'identity_id' => $identityId]);
        }
    }
}
