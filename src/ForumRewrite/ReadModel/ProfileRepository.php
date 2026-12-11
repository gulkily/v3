<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use PDO;

/**
 * Profile lookups by slug, identity ID, or username token - pure PDO
 * queries against the `profiles` table with no other dependencies, used
 * across nearly every route group (board, activity, profiles, users, lobby,
 * account, compose, ...). First piece of the shared query service called
 * for in docs/plans/codebase_cleanup_audit_findings_v1.md's Phase 2 slice 3
 * discussion: the remaining un-extracted route groups (/tags, /profiles,
 * /users) turned out to be entangled with content-visibility queries, not
 * just framework plumbing like /about and /instance/backup/downloads were -
 * pulling the query layer out first makes those slices cheap again.
 *
 * Deliberately does not include viewer-identity resolution
 * (Application::authenticatedViewerProfile()/resolveViewerProfileFromIdentityHint())
 * even though those also do profile lookups - those read the viewer session and
 * feature-flag state, so they're request-scoped, not a pure data-access
 * concern, and stay on Application.
 */
final class ProfileRepository
{
    private const COLUMNS = '*';

    /**
     * @return array<string, mixed>|null
     */
    public static function bySlug(PDO $pdo, string $slug): ?array
    {
        $stmt = $pdo->prepare('SELECT ' . self::COLUMNS . ' FROM profiles WHERE profile_slug = :profile_slug');
        $stmt->execute(['profile_slug' => $slug]);
        $profile = $stmt->fetch();

        return $profile === false ? null : $profile;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function byIdentityId(PDO $pdo, string $identityId): ?array
    {
        $stmt = $pdo->prepare('SELECT ' . self::COLUMNS . ' FROM profiles WHERE identity_id = :identity_id');
        $stmt->execute(['identity_id' => $identityId]);
        $profile = $stmt->fetch();

        return $profile === false ? null : $profile;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function byUsernameToken(PDO $pdo, string $usernameToken): array
    {
        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM profiles WHERE username_token = :username_token
             ORDER BY is_approved DESC, profile_slug ASC'
        );
        $stmt->execute(['username_token' => $usernameToken]);

        return $stmt->fetchAll();
    }

    /**
     * Where an account that was called $usernameToken went: the newest approved profile whose verified
     * rename history leaves that name and that no longer uses it. Read from the profile_name_change
     * activity rows, so intermediate names count too. Null when no account left that name.
     *
     * @return array{username:string,username_token:string,profile_slug:string}|null
     */
    public static function renamedAwayFrom(PDO $pdo, string $usernameToken): ?array
    {
        $usernameToken = strtolower(trim($usernameToken));
        if ($usernameToken === '') return null;
        $stmt = $pdo->prepare(
            "SELECT a.label, p.username, p.username_token, p.profile_slug FROM activity a
             JOIN profiles p ON p.identity_id = a.author_identity_id
             WHERE a.kind = 'profile_name_change' AND p.is_approved = 1 AND p.username_token != :username_token
             ORDER BY a.created_at DESC, a.id DESC"
        );
        $stmt->execute(['username_token' => $usernameToken]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            // Label written by ReadModelBuilder: "Changed username from <old> to <new>".
            if (preg_match('/^Changed username from (\S+) to \S+$/', (string) $row['label'], $match) === 1
                && strtolower($match[1]) === $usernameToken) {
                return ['username' => (string) $row['username'], 'username_token' => (string) $row['username_token'], 'profile_slug' => (string) $row['profile_slug']];
            }
        }
        return null;
    }

    /**
     * Approved profiles rolled up by username_token, for the user directory
     * (both the classic /users/ page and Forte's own).
     *
     * @return array<int, array<string, mixed>>
     */
    /** Approved members rolled up by username, unordered: shared by the directories below. */
    private const APPROVED_MEMBERS_SQL = 'SELECT username_token, MIN(username) AS username,
                    COUNT(*) AS approved_profile_count,
                    SUM(thread_count) AS thread_count,
                    SUM(post_count) AS post_count
             FROM profiles
             WHERE is_approved = 1
             GROUP BY username_token';

    /** First and latest visible post per approved username (see activityBoundsByUsernameToken). */
    private const ACTIVITY_BOUNDS_SQL = 'SELECT profiles.username_token,
                    MIN(posts.created_at) AS earliest_activity_at,
                    MAX(posts.created_at) AS latest_activity_at
             FROM posts
             JOIN profiles ON profiles.identity_id = posts.author_identity_id
             WHERE profiles.is_approved = 1 AND posts.is_hidden = 0
             GROUP BY profiles.username_token';

    /** The Forte directory's members, most threads first. */
    public const APPROVED_DIRECTORY_USERS_SQL = self::APPROVED_MEMBERS_SQL . '
             ORDER BY SUM(thread_count) DESC, SUM(post_count) DESC, username_token ASC';

    /**
     * The members directory (/users/) in one query, in the chosen sort: what the page lists and
     * what its View query shows. `active_at` is the member's latest visible post ('' when none).
     * Sorts: `active` (latest first, members with none last, then by name), `name`, `activity`
     * (most threads, then posts, then name).
     */
    public static function directoryUsersSql(string $sort): string
    {
        $order = match ($sort) {
            'name' => 'members.username_token ASC',
            'active' => "COALESCE(activity.latest_activity_at, '') DESC, members.username_token ASC",
            default => 'members.thread_count DESC, members.post_count DESC, members.username_token ASC',
        };

        return 'SELECT members.username_token, members.username, members.approved_profile_count,
                    members.thread_count, members.post_count,
                    COALESCE(activity.latest_activity_at, \'\') AS active_at
             FROM (' . self::APPROVED_MEMBERS_SQL . ') AS members
             LEFT JOIN (' . self::ACTIVITY_BOUNDS_SQL . ') AS activity ON activity.username_token = members.username_token
             ORDER BY ' . $order;
    }

    /** @return list<array<string, mixed>> */
    public static function directoryUsers(PDO $pdo, string $sort): array
    {
        return $pdo->query(self::directoryUsersSql($sort))->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function approvedDirectoryUsers(PDO $pdo): array
    {
        $stmt = $pdo->query(self::APPROVED_DIRECTORY_USERS_SQL);

        return $stmt->fetchAll();
    }

    /** Public profile identifiers for the same approved people as approvedDirectoryUsers, in one read.
     * @return array<string, list<array<string, mixed>>>
     */
    public static function approvedDirectoryIdentities(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT username_token, profile_slug, retired_at FROM profiles WHERE is_approved = 1 ORDER BY username_token, profile_slug')->fetchAll(PDO::FETCH_ASSOC);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row['username_token']][] = $row;
        }
        return $grouped;
    }

    /**
     * First and latest visible post per approved username, keyed by username_token:
     * the "Joined" and "Active" dates of the directories (/users/ and /forte/users).
     * Each key's account bootstrap anchor is one of its posts, so it counts as activity:
     * a member approved before posting anything is active from the bootstrap.
     *
     * @return array<string, array{earliest: string, latest: string}>
     */
    public static function activityBoundsByUsernameToken(PDO $pdo): array
    {
        $stmt = $pdo->query(self::ACTIVITY_BOUNDS_SQL);

        $boundsByToken = [];
        foreach ($stmt->fetchAll() as $row) {
            $boundsByToken[(string) $row['username_token']] = [
                'earliest' => (string) $row['earliest_activity_at'],
                'latest' => (string) $row['latest_activity_at'],
            ];
        }

        return $boundsByToken;
    }

    /**
     * Account bootstrap time per identity: the created_at of the post each profile names
     * as its bootstrap_post_id. Identities without that post are left out.
     *
     * @param list<string> $identityIds
     * @return array<string, string>
     */
    public static function bootstrapTimesByIdentity(PDO $pdo, array $identityIds): array
    {
        if ($identityIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($identityIds), '?'));
        $stmt = $pdo->prepare(
            'SELECT profiles.identity_id, posts.created_at
             FROM profiles
             JOIN posts ON posts.post_id = profiles.bootstrap_post_id
             WHERE profiles.identity_id IN (' . $placeholders . ')'
        );
        $stmt->execute(array_values($identityIds));

        $times = [];
        foreach ($stmt->fetchAll() as $row) {
            $times[(string) $row['identity_id']] = (string) $row['created_at'];
        }

        return $times;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function pendingDirectoryProfiles(PDO $pdo, bool $includeProfileNameChanges = false): array
    {
        $stmt = $pdo->prepare(
            'SELECT profiles.profile_slug, profiles.identity_id, profiles.username, profiles.username_token, profiles.fallback_label,
                    profiles.post_count, profiles.thread_count, profiles.bootstrap_post_id, profiles.bootstrap_thread_id,
                    latest_activity.label AS latest_activity_label,
                    latest_activity.created_at AS latest_activity_at,
                    latest_activity.post_id AS latest_activity_post_id
             FROM profiles
             LEFT JOIN activity AS latest_activity ON latest_activity.id = (
                 SELECT candidate.id
                 FROM activity AS candidate
                 WHERE (candidate.author_identity_id = profiles.identity_id
                        OR candidate.post_id = profiles.bootstrap_post_id)
                   AND (:include_profile_name_changes = 1 OR candidate.record_family != \'profile_name\')
                 ORDER BY candidate.created_at DESC, candidate.action_key DESC, candidate.id DESC
                 LIMIT 1
             )
             WHERE is_approved = 0 AND retired_at IS NULL
             ORDER BY CASE WHEN latest_activity.created_at IS NULL THEN 1 ELSE 0 END ASC,
                      latest_activity.created_at DESC,
                      latest_activity.action_key DESC,
                      latest_activity.id DESC,
                      profiles.username_token ASC,
                      profiles.profile_slug ASC'
        );

        $stmt->bindValue('include_profile_name_changes', $includeProfileNameChanges ? 1 : 0, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
