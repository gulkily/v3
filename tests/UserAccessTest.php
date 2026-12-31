<?php

declare(strict_types=1);
require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';
require_once __DIR__ . '/Support/ImportTestWorkspace.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;

final class UserAccessTest
{
    public function testToolsAccountHistoryAndForteDefaults(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $pdo = new PDO('sqlite:' . $db);
            $user = $pdo->query('SELECT * FROM profiles WHERE is_approved = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            $name = $user['username_token'];
            assertStringContains('href="/users/pending"', $this->render($root, $db, '/tools/'));
            // The Tools pages moved to Users › Waiting; their addresses redirect there.
            foreach (['/tools/user-access/', '/tools/user-access', '/tools/user-access/pending/'] as $old) {
                $this->render($root, $db, $old);
                assertSame(301, http_response_code());
            }
            $html = $this->render($root, $db, '/tools/user-access/accounts/' . $name);
            assertSame(200, http_response_code());
            assertStringContains('Account key history', $html);
            assertStringContains('/tools/user-access/profiles/' . $user['profile_slug'], $html);
            assertStringContains('Approval evidence', $html);
            assertStringContains('Account key history', $this->render($root, $db, '/forte/user/' . $name));
            assertStringContains('Account not found', $this->render($root, $db, '/tools/user-access/accounts/missing'));
            assertSame(404, http_response_code());
            // The Forte preview is one element, so the reader replaces all of it and the link shows once.
            $detail = json_decode($this->render($root, $db, '/api/forte_user_detail?username_token=' . rawurlencode($name)), true, 512, JSON_THROW_ON_ERROR);
            assertSame(1, substr_count($detail['html'], 'Account key history'));
            assertSame('</article>', substr(rtrim($detail['html']), -10));
        });
    }

    public function testForteListsAUsersThreadsByTheDateShown(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $workspace->git($root);
            $writer = new \ForumRewrite\Write\LocalWriteService($root, $db, $workspace->root . '/artifacts', new CanonicalRecordRepository($root));
            $pdo = new PDO('sqlite:' . $db);
            $user = $pdo->query('SELECT * FROM profiles WHERE is_approved = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            $older = (string) $writer->createThread(['board_tags' => 'general', 'subject' => 'Older thread', 'body' => 'one', 'author_identity_id' => $user['identity_id']])['thread_id'];
            $newer = (string) $writer->createThread(['board_tags' => 'general', 'subject' => 'Newer thread', 'body' => 'two', 'author_identity_id' => $user['identity_id']])['thread_id'];
            // The older thread has the later activity, as after a recent reply.
            $set = (new PDO('sqlite:' . $db))->prepare('UPDATE threads SET root_post_created_at = ?, last_activity_at = ? WHERE root_post_id = ?');
            $set->execute(['2099-01-01T00:00:00Z', '2099-03-01T00:00:00Z', $older]);
            $set->execute(['2099-02-01T00:00:00Z', '2099-02-01T00:00:00Z', $newer]);
            $detail = json_decode($this->render($root, $db, '/api/forte_user_detail?username_token=' . rawurlencode($user['username_token'])), true, 512, JSON_THROW_ON_ERROR);
            assertSame(true, strpos($detail['html'], 'selected=' . $newer . '"') < strpos($detail['html'], 'selected=' . $older . '"'), 'the preview lists the newer-created thread first');
            $page = $this->render($root, $db, '/forte/user/' . $user['username_token']);
            assertSame(true, strpos($page, 'selected=' . $newer . '"') < strpos($page, 'selected=' . $older . '"'), 'the username page lists the newer-created thread first');
        });
    }

    public function testPendingQueuePermissionsAndExactKeyReview(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $workspace->git($root);
            $writer = new \ForumRewrite\Write\LocalWriteService($root, $db, $workspace->root . '/artifacts', new CanonicalRecordRepository($root));
            $target = $writer->linkIdentity(['public_key' => file_get_contents(__DIR__ . '/fixtures/openpgp_signature/reaction-public-key.asc')]);
            $pdo = new PDO('sqlite:' . $db);
            $actor = $pdo->query('SELECT identity_id FROM profiles WHERE is_approved = 1 LIMIT 1')->fetchColumn();
            foreach (['', $target['identity_id']] as $viewer) {
                $viewer === '' ? TestViewerSession::signedOut() : TestViewerSession::signIn($viewer);
                assertStringContains('Only approved users', $this->render($root, $db, '/users/pending/'));
                assertSame(403, http_response_code());
            }
            $pendingProfile = \ForumRewrite\ReadModel\ProfileRepository::bySlug($pdo, $target['profile_slug']);
            $detail = json_decode($this->render($root, $db, '/api/forte_user_detail?username_token=' . rawurlencode($pendingProfile['username_token'])), true, 512, JSON_THROW_ON_ERROR);
            assertSame('ok', $detail['status']);
            assertStringContains('Pending approval', $detail['html']);
            TestViewerSession::signIn($actor);
            assertStringContains('/profiles/' . $target['profile_slug'], $this->render($root, $db, '/users/pending/'));
            assertSame(200, http_response_code());
            $html = $this->render($root, $db, '/tools/user-access/profiles/' . $target['profile_slug']);
            assertStringContains('data-profile-slug="' . $target['profile_slug'] . '"', $html);
            assertStringContains('data-approval-return="tools"', $html);
            assertStringContains($target['identity_id'], $html);
            assertStringNotContains('Approval complete.', $this->render($root, $db, '/tools/user-access/profiles/' . $target['profile_slug'] . '?approval=success'));
            // A thread the person posted in counts them differently once approved, so its baked page goes.
            $other = (string) $writer->createThread(['board_tags' => 'general', 'subject' => 'Campaign', 'body' => 'goal: 10 coffees'])['thread_id'];
            $writer->createReply(['thread_id' => $other, 'parent_id' => $other, 'body' => 'pledge: 2', 'author_identity_id' => $target['identity_id']]);
            // The board's campaign rows count them too, so its baked pages go as well.
            $baked = [$workspace->root . '/artifacts/threads/' . $other . '.html', $workspace->root . '/artifacts/threads/' . $other . '/index.html',
                $workspace->root . '/artifacts/index.html', $workspace->root . '/artifacts/threads.html', $workspace->root . '/artifacts/threads/index.html'];
            foreach ($baked as $path) {
                @mkdir(dirname($path), 0777, true);
                file_put_contents($path, 'stale');
            }
            $writer->approveUser(['approver_identity_id' => $actor, 'target_identity_id' => $target['identity_id'], 'target_profile_slug' => $target['profile_slug'], 'thread_id' => $target['bootstrap_thread_id'], 'parent_id' => $target['bootstrap_post_id']]);
            foreach ($baked as $path) {
                assertSame(false, is_file($path), 'approval should clear the baked page ' . $path);
            }
            assertStringContains('Approval complete.', $this->render($root, $db, '/tools/user-access/profiles/' . $target['profile_slug'] . '?approval=success'));
            assertStringNotContains('data-signed-approval-form', $this->render($root, $db, '/tools/user-access/profiles/' . $target['profile_slug']));
        });
    }

    public function testStandardSeparationLegacyLinksAndFortePreservation(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $pdo = new PDO('sqlite:' . $db);
            $user = $pdo->query('SELECT * FROM profiles WHERE is_approved = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            TestViewerSession::signIn($user['identity_id']);
            foreach (['/users/', '/user/' . $user['username_token'], '/profiles/' . $user['profile_slug']] as $url) {
                $html = $this->render($root, $db, $url);
                assertSame(200, http_response_code());
                foreach (['data-signed-approval-form', 'Account key history', 'Unapproved Profiles', 'Approved Profiles', 'Identity ID', '/users/pending/'] as $removed) assertStringNotContains($removed, $html);
                if (str_starts_with($url, '/profiles/')) assertStringContains('<summary>Public key</summary>', $html);
                else assertStringNotContains('Public key', $html);
            }
            $name = $user['username_token'];
            assertStringContains('/tools/user-access/accounts/' . $name . '?key_offset=50#account-keys', $this->render($root, $db, '/user/' . $name . '?key_offset=50'));
            // Users › Waiting lists the people waiting beside the member directory.
            assertStringContains('Waiting (', $this->render($root, $db, '/users/pending/'));
            assertSame(200, http_response_code());
            TestViewerSession::signedOut();
            $this->render($root, $db, '/users/pending/');
            assertSame(403, http_response_code());
            // Users is the same page for every viewer; its tabs are member-only and shown before paint by the client.
            $anonymous = $this->render($root, $db, '/users/');
            TestViewerSession::signIn($user['identity_id']);
            $approved = $this->render($root, $db, '/users/');
            TestViewerSession::signedOut();
            $tabs = static fn (string $html): string => preg_match('#<nav class="board-filter" aria-label="Users" data-member-only>.*?</nav>#s', $html, $match) ? $match[0] : '';
            assertStringContains('Waiting (', $tabs($anonymous));
            assertSame($tabs($anonymous), $tabs($approved));
            assertStringContains('Not Approved', $this->render($root, $db, '/forte/users/'));
            assertStringContains('Approved Profiles', $this->render($root, $db, '/forte/user/' . $name));
            assertStringContains('Public key', $this->render($root, $db, '/forte/profiles/' . $user['profile_slug']));
        });
    }

    public function testHistoryPaginationAndForteLinksStayInTheirJourneys(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $pdo = new PDO('sqlite:' . $db);
            $profile = $pdo->query('SELECT * FROM profiles LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            $copy = $pdo->prepare('INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint, bootstrap_post_id, bootstrap_thread_id, public_key, is_approved) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
            for ($i = 0; $i < 52; $i++) $copy->execute(['openpgp:' . str_pad(dechex($i + 100), 40, '0', STR_PAD_LEFT), 'history-key-' . $i, $profile['username'], $profile['username_token'], 'history', 'history-' . $i, 'history-' . $i, 'history-' . $i, '']);
            $name = $profile['username_token'];
            $first = $this->render($root, $db, '/tools/user-access/accounts/' . $name);
            assertStringContains('/tools/user-access/accounts/' . $name . '?key_offset=50#account-keys', $first);
            assertSame(50, substr_count($first, 'class="account-key-history-entry"'));
            $last = $this->render($root, $db, '/tools/user-access/accounts/' . $name . '?key_offset=50');
            assertSame(3, substr_count($last, 'class="account-key-history-entry"'));
            assertStringContains('?key_offset=0#account-keys', $last);
            assertStringNotContains('More keys', $last);
            $forte = $this->render($root, $db, '/forte/user/' . $name);
            assertStringContains('/forte/user/' . $name . '?key_offset=50#account-keys', $forte);
            assertStringContains('/forte/profiles/', $forte);
        });
    }

    public function testHostServesRegeneratedMemberPagesAndNeverCachesAccessViews(): void
    {
        $previous = getenv('FORUM_STATIC_PROFILE_PAGES_ENABLED');
        putenv('FORUM_STATIC_PROFILE_PAGES_ENABLED=true');
        try {
            $this->fixture(function ($workspace, $root, $db): void {
                $public = $workspace->root . '/public';
                $static = $workspace->root . '/static';
                (new \ForumRewrite\Host\StaticArtifactBuilder(dirname(__DIR__), $root, $db, $public))->buildFromReadModel();
                $pdo = new PDO('sqlite:' . $db);
                $user = $pdo->query('SELECT * FROM profiles WHERE is_approved = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
                assertStringNotContains('/users/pending/', file_get_contents($public . '/users.html'));
                $profile = file_get_contents($public . '/profiles/' . $user['profile_slug'] . '.html');
                assertStringContains('<summary>Public key</summary>', $profile);
                assertStringContains('/tools/user-access/profiles/', $profile);
                foreach (['/tools/user-access/index.html', '/tools/user-access/pending/index.html', '/users/pending/index.html'] as $path) $workspace->put($public . $path, 'STALE ACCESS');
                $host = new \ForumRewrite\Host\FrontController(dirname(__DIR__), $root, $db, $static, $public);
                foreach (['/tools/user-access/' => 301, '/tools/user-access/pending/' => 301, '/users/pending/' => 403, '/users/' => 200] as $url => $status) {
                    ob_start();
                    try { $host->handle('GET', $url, []); $html = (string) ob_get_contents(); }
                    finally { ob_end_clean(); }
                    assertStringNotContains('STALE ACCESS', $html);
                    assertSame($status, http_response_code());
                }
            });
        } finally {
            putenv($previous === false ? 'FORUM_STATIC_PROFILE_PAGES_ENABLED' : 'FORUM_STATIC_PROFILE_PAGES_ENABLED=' . $previous);
        }
    }

    public function testWaitingListPagesAHundredKeysAtATime(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $pdo = new PDO('sqlite:' . $db);
            $actor = (string) $pdo->query('SELECT identity_id FROM profiles WHERE is_approved = 1 LIMIT 1')->fetchColumn();
            $before = (int) $pdo->query('SELECT COUNT(*) FROM profiles WHERE is_approved = 0 AND retired_at IS NULL')->fetchColumn();
            $add = $pdo->prepare('INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint, bootstrap_post_id, bootstrap_thread_id, public_key, is_approved) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)');
            for ($i = 0; $i < 150; $i++) $add->execute(['openpgp:' . str_pad(dechex($i + 4096), 40, '0', STR_PAD_LEFT), 'waiting-key-' . $i, 'waiter' . $i, 'waiter' . $i, 'waiter', 'waiting-' . $i, 'waiting-' . $i, 'waiting-' . $i, '']);
            $total = $before + 150;
            assertSame($total, \ForumRewrite\ReadModel\ProfileRepository::pendingDirectoryCount($pdo));
            TestViewerSession::signIn($actor);
            $first = $this->render($root, $db, '/users/pending');
            assertSame(200, http_response_code());
            assertSame(100, substr_count($first, 'data-role="pending-approval-row"'));
            assertStringContains('Waiting (' . $total . ')', $first);
            assertStringContains('data-pending-total="' . $total . '"', $first);
            assertStringContains('href="/users/pending?page=2"', $first);
            assertStringNotContains('rel="prev" href="/users/pending', $first);
            $second = $this->render($root, $db, '/users/pending?page=2');
            assertSame($total - 100, substr_count($second, 'data-role="pending-approval-row"'));
            assertStringContains('Waiting (' . $total . ')', $second);
            assertStringContains('rel="prev" href="/users/pending"', $second);
            assertStringNotContains('rel="next" href="/users/pending', $second);
            $past = $this->render($root, $db, '/users/pending?page=9');
            assertSame(0, substr_count($past, 'data-role="pending-approval-row"'));
            assertStringContains('data-role="pending-approvals-empty" hidden', $past);
            assertStringContains('First page', $past);
            assertStringContains('Waiting (' . $total . ')', $this->render($root, $db, '/users/'));
        });
    }

    public function testFortePreviewCutsLongListsAndLinksToTheFullOnes(): void
    {
        $this->fixture(function ($workspace, $root, $db): void {
            $workspace->git($root);
            $writer = new \ForumRewrite\Write\LocalWriteService($root, $db, $workspace->root . '/artifacts', new CanonicalRecordRepository($root));
            $user = (new PDO('sqlite:' . $db))->query('SELECT * FROM profiles WHERE is_approved = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            $url = '/api/forte_user_detail?username_token=' . rawurlencode($user['username_token']);
            $short = json_decode($this->render($root, $db, $url), true, 512, JSON_THROW_ON_ERROR)['html'];
            assertStringNotContains('>All ', $short);
            $have = substr_count(explode('<h3>Posts</h3>', $short)[0], '/forte?selected=');
            for ($i = $have; $i < 101; $i++) {
                $writer->createThread(['board_tags' => 'general', 'subject' => 'Thread ' . $i, 'body' => 'text', 'author_identity_id' => $user['identity_id']]);
            }
            $long = json_decode($this->render($root, $db, $url), true, 512, JSON_THROW_ON_ERROR)['html'];
            [$threads, $posts] = explode('<h3>Posts</h3>', $long);
            assertSame(100, substr_count($threads, '/forte?selected='));
            assertStringContains('<span>101 threads</span>', $threads);
            assertStringContains('<a href="/forte/user/' . $user['username_token'] . '">All 101 threads</a>', $threads);
            assertSame(100, substr_count($posts, '/forte?selected='));
            assertStringContains('">All ', $posts);
        });
    }

    private function fixture(callable $test): void
    {
        $workspace = new ImportTestWorkspace();
        $root = $workspace->repository('repository', true);
        $db = $workspace->root . '/read.sqlite3';
        $flag = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        $cookies = $_COOKIE;
        $_COOKIE = [];
        putenv('FORUM_APPROVED_MEMBERS_ONLY=false');
        try {
            (new ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();
            $test($workspace, $root, $db);
        } finally {
            TestViewerSession::reset(); $_COOKIE = $cookies;
            putenv($flag === false ? 'FORUM_APPROVED_MEMBERS_ONLY' : 'FORUM_APPROVED_MEMBERS_ONLY=' . $flag);
        }
    }

    private function render(string $root, string $db, string $url): string
    {
        http_response_code(200);
        ob_start();
        try {
            (new Application(dirname(__DIR__), $root, $db))->handle('GET', $url);
            return (string) ob_get_contents();
        } finally { ob_end_clean(); }
    }
}
