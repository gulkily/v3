<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Http\ProfilePageController;
use ForumRewrite\Http\RouteServices;
use ForumRewrite\ReadModel\ReadModelSchema;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\View\TemplateRenderer;

/**
 * /users/ sorts with the board's sort menu (partials/board_sort.php): Last active is
 * the default, ?sort=activity is most threads then posts, ?sort=name is alphabetical,
 * anything else is Last active. A key's account bootstrap anchor counts as activity.
 */
final class UsersDirectorySortTest
{
    public function testSortMenuAndOrders(): void
    {
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-users-sort-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            $pdo = new \PDO('sqlite:' . $databasePath);
            foreach (ReadModelSchema::statements() as $statement) {
                $pdo->exec($statement);
            }
            $this->addProfile($pdo, 'openpgp:zed', 'openpgp-zed', 'zed', 1, 5, 9);
            $this->addProfile($pdo, 'openpgp:amy', 'openpgp-amy', 'amy', 1, 1, 2);
            $this->addProfile($pdo, 'openpgp:mel', 'openpgp-mel', 'mel', 1, 3, 1);
            $this->addProfile($pdo, 'openpgp:pending', 'openpgp-pending', 'pending', 0, 9, 9);
            // neo was just approved: no posts yet, only the account bootstrap anchor.
            $this->addProfile($pdo, 'openpgp:neo', 'openpgp-neo', 'neo', 1, 0, 0);
            $this->addPost($pdo, 'identity-openpgp-neo', 'openpgp:neo', '2026-11-28T18:00:00+00:00', 0, '["identity","internal"]');
            // amy posted last; zed's latest post is hidden, so her visible activity is older; mel never posted.
            $this->addPost($pdo, 'p-zed-1', 'openpgp:zed', '2024-03-03T10:00:00+00:00', 0);
            $this->addPost($pdo, 'p-zed-2', 'openpgp:zed', '2026-10-30T10:00:00+00:00', 1);
            $this->addPost($pdo, 'p-amy-1', 'openpgp:amy', '2026-10-20T10:00:00+00:00', 0);
            $this->addPost($pdo, 'p-pending', 'openpgp:pending', '2026-10-31T10:00:00+00:00', 0);

            $default = $this->render($databasePath, []);
            assertSame(['neo', 'amy', 'zed', 'mel'], $this->rowOrder($default));
            assertStringContains('<details class="board-sort" data-role="board-sort">', $default);
            assertStringContains('<summary class="nav-link"><span class="visually-hidden">Sort by </span>Last active</summary>', $default);
            assertStringContains('<a class="nav-link is-active" href="/users/?sort=active" data-nav-key="active" aria-current="true">Last active</a>', $default);
            assertStringContains('<a class="nav-link" href="/users/?sort=activity" data-nav-key="activity">Activity</a>', $default);
            assertTrue(strpos($default, 'data-nav-key="active"') < strpos($default, 'data-nav-key="activity"'));
            assertStringContains('0 threads · 0 posts · Active <time datetime="2026-11-28T18:00:00+00:00"', $default);

            $activity = $this->render($databasePath, ['sort' => 'activity']);
            assertSame(['zed', 'mel', 'amy', 'neo'], $this->rowOrder($activity));
            assertStringContains('<summary class="nav-link"><span class="visually-hidden">Sort by </span>Activity</summary>', $activity);
            assertStringContains('<a class="nav-link is-active" href="/users/?sort=activity" data-nav-key="activity" aria-current="true">Activity</a>', $activity);
            assertStringContains('<a class="nav-link" href="/users/?sort=name" data-nav-key="name">Name</a>', $activity);
            // Each row's meta line ends with when the member last posted (a fixed short date, as thread rows do); none for a member without posts.
            assertStringContains('data-user-name="zed" data-user-active="2024-03-03T10:00:00+00:00">', $activity);
            assertStringContains('5 threads · 9 posts · Active <time datetime="2024-03-03T10:00:00+00:00" title="', $activity);
            assertStringContains('>Mar 3, 2024</time></p>', $activity);
            assertStringContains('data-user-name="amy" data-user-active="2026-10-20T10:00:00+00:00">', $activity);
            assertStringContains('1 thread · 2 posts · Active <time datetime="2026-10-20T10:00:00+00:00"', $activity);
            assertStringContains('data-user-name="mel" data-user-active="">', $activity);
            assertStringContains('3 threads · 1 post</p>', $activity);
            assertStringNotContains('<select', $activity);
            // The tabs, the sort menu and the search box share the board toolbar, in that order.
            assertStringContains('<div class="board-toolbar">', $activity);
            assertStringContains('<nav class="board-filter" aria-label="Users" data-member-only>', $activity);
            assertTrue(strpos($activity, 'data-role="board-sort"') < strpos($activity, 'class="board-toolbar__search"'));

            $byName = $this->render($databasePath, ['sort' => 'name']);
            assertSame(['amy', 'mel', 'neo', 'zed'], $this->rowOrder($byName));
            assertStringContains('<span class="visually-hidden">Sort by </span>Name</summary>', $byName);
            assertStringContains('<a class="nav-link is-active" href="/users/?sort=name" data-nav-key="name" aria-current="true">Name</a>', $byName);

            $byActive = $this->render($databasePath, ['sort' => 'active']);
            assertSame(['neo', 'amy', 'zed', 'mel'], $this->rowOrder($byActive));
            assertStringContains('<span class="visually-hidden">Sort by </span>Last active</summary>', $byActive);
            assertStringContains('<a class="nav-link is-active" href="/users/?sort=active" data-nav-key="active" aria-current="true">Last active</a>', $byActive);

            $unknown = $this->render($databasePath, ['sort' => 'bogus']);
            assertSame(['neo', 'amy', 'zed', 'mel'], $this->rowOrder($unknown));
            assertStringContains('<span class="visually-hidden">Sort by </span>Last active</summary>', $unknown);

            // The Identities tab counts the bootstrap anchor too: neo's key is active, not "No posts".
            $neo = $this->controller($databasePath)->username('neo', ['tab' => 'identities']);
            assertStringContains('<span class="meta person-identity__status">Active ', $neo);
            assertStringNotContains('No posts', $neo);
            $mel = $this->controller($databasePath)->username('mel', ['tab' => 'identities']);
            assertStringContains('<span class="meta person-identity__status">No posts', $mel);
        } finally {
            @unlink($databasePath);
            @unlink($databasePath . '-journal');
        }
    }

    public function testRapClubDirectoryKeepsMultipleApprovedIdentitiesAndExcludesPending(): void
    {
        $root = sys_get_temp_dir() . '/crew-layer-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        $db = $root . '/read.sqlite3';
        $site = getenv('FORUM_SITE_ID');
        $flag = getenv('FORUM_LAYERED_INTERFACE_ENABLED');
        try {
            $pdo = new \PDO('sqlite:' . $db);
            foreach (ReadModelSchema::statements() as $statement) $pdo->exec($statement);
            $this->addProfile($pdo, 'openpgp:one', 'openpgp-one', 'person', 1, 1, 2);
            $this->addProfile($pdo, 'openpgp:two', 'openpgp-two', 'person', 1, 0, 1);
            $this->addProfile($pdo, 'openpgp:secret', 'openpgp-pending', 'person', 0, 0, 0);
            putenv('FORUM_SITE_ID=mitrapclub');
            putenv('FORUM_LAYERED_INTERFACE_ENABLED=true');
            $html = $this->render($db, []);
            assertStringContains('crew-identities layer-advanced', $html);
            assertStringContains('href="/profiles/openpgp-one"', $html);
            assertStringContains('href="/profiles/openpgp-two"', $html);
            assertStringNotContains('href="/profiles/openpgp-pending"', $html);
            assertSame(['person'], $this->rowOrder($html));
            putenv('FORUM_LAYERED_INTERFACE_ENABLED=false');
            assertStringNotContains('class="crew-identities', $this->render($db, []));
        } finally {
            putenv($site === false ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $site);
            putenv($flag === false ? 'FORUM_LAYERED_INTERFACE_ENABLED' : 'FORUM_LAYERED_INTERFACE_ENABLED=' . $flag);
            @unlink($db); @unlink($db . '-journal'); rmdir($root);
        }
    }

    public function testAgentChipFollowsTheAgentRule(): void
    {
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-users-agent-' . bin2hex(random_bytes(6)) . '.sqlite3';
        try {
            $pdo = new \PDO('sqlite:' . $databasePath);
            foreach (ReadModelSchema::statements() as $statement) {
                $pdo->exec($statement);
            }
            $this->addProfile($pdo, 'openpgp:codex', 'openpgp-codex', 'codex-agent', 1, 0, 0);
            $this->addProfile($pdo, 'openpgp:claude', 'openpgp-claude', 'claude', 1, 0, 0);
            $this->addProfile($pdo, 'openpgp:amy', 'openpgp-amy', 'amy', 1, 0, 0);
            $pdo->exec("INSERT INTO viewer_tags (record_family, target_id, author_identity_id, tag) VALUES ('post-reactions', 'identity-openpgp-claude', 'openpgp:claude', 'agent')");
            $html = $this->render($databasePath, ['sort' => 'name']);
            assertStringContains('>codex-agent</a> <span class="chip agent-label">Agent</span>', $html);
            assertStringContains('>claude</a> <span class="chip agent-label">Agent</span>', $html);
            assertStringContains('>amy</a></h3>', $html);
        } finally {
            @unlink($databasePath);
            @unlink($databasePath . '-journal');
        }
    }

    /** @return list<string> */
    private function rowOrder(string $html): array
    {
        preg_match_all('/data-user-name="([^"]+)"/', $html, $matches);
        return $matches[1];
    }

    /** @param array<string, mixed> $query */
    private function render(string $databasePath, array $query): string
    {
        return $this->controller($databasePath)->directory($query);
    }

    private function controller(string $databasePath): ProfilePageController
    {
        $services = new RouteServices(
            $databasePath,
            new TemplateRenderer(__DIR__ . '/../templates', 'test'),
            'test',
            false,
            static fn (): ?array => null,
            __DIR__ . '/fixtures/parity_minimal_v1',
            dirname(__DIR__),
            null,
            null,
            FeatureFlagEvaluator::forApplication(__DIR__ . '/fixtures/parity_minimal_v1', dirname(__DIR__)),
            static fn (): ?array => null,
        );
        return new ProfilePageController(
            $services,
            static fn (): ?array => null,
            static fn (array $profile, bool $self, ?string $notice, ?string $error): string => '',
        );
    }

    private function addPost(\PDO $pdo, string $postId, string $identityId, string $createdAt, int $hidden, string $tags = '["general"]'): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO posts (post_id, created_at, thread_id, parent_id, body, board_tags_json, author_identity_id, sequence_number, is_hidden)
             VALUES (:post_id, :created_at, :thread_id, NULL, :body, :tags, :identity_id, 1, :hidden)'
        );
        $stmt->execute(['post_id' => $postId, 'created_at' => $createdAt, 'thread_id' => $postId, 'body' => 'hello', 'tags' => $tags, 'identity_id' => $identityId, 'hidden' => $hidden]);
    }

    private function addProfile(\PDO $pdo, string $identityId, string $profileSlug, string $username, int $approved, int $threads, int $posts): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO profiles (
                identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint,
                bootstrap_post_id, bootstrap_thread_id, public_key, is_approved, thread_count, post_count
             ) VALUES (
                :identity_id, :profile_slug, :username, :username_token, :fallback_label, :signer_fingerprint,
                :bootstrap_post_id, :bootstrap_thread_id, :public_key, :is_approved, :thread_count, :post_count
             )'
        );
        $stmt->execute([
            'identity_id' => $identityId,
            'profile_slug' => $profileSlug,
            'username' => $username,
            'username_token' => $username,
            'fallback_label' => $username,
            'signer_fingerprint' => str_repeat('A', 40),
            'bootstrap_post_id' => 'identity-' . $profileSlug,
            'bootstrap_thread_id' => 'thread-' . $profileSlug,
            'public_key' => 'PUBLIC KEY ' . $profileSlug,
            'is_approved' => $approved,
            'thread_count' => $threads,
            'post_count' => $posts,
        ]);
    }
}
