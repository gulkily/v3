<?php

declare(strict_types=1);
require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\ReadModel\ThreadCatalog;

/** The thread catalog agents choose from (`/discover.txt`). */
final class ThreadCatalogTest
{
    private const TODAY = '2026-12-25';

    /** @return array{0:Application,1:PDO,2:string} */
    private function environment(): array
    {
        $database = tempnam(sys_get_temp_dir(), 'thread-catalog-');
        $app = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $database);
        $this->render($app, '/discover.txt');
        $pdo = new PDO('sqlite:' . $database);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return [$app, $pdo, $database];
    }

    /** @param array<string, string|int> $set extra columns on the thread row */
    private function thread(PDO $pdo, string $id, string $activity, ?string $subject, string $body, string $tags = '["general"]', array $set = []): void
    {
        static $sequence = 1000;
        $pdo->prepare('INSERT INTO posts (post_id,created_at,thread_id,subject,body,board_tags_json,sequence_number) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $activity, $id, $subject, $body, $tags, $sequence++]);
        $pdo->prepare("INSERT INTO threads (root_post_id,root_post_created_at,last_activity_at,subject,body_preview,reply_count,last_post_id,board_tags_json,thread_labels_json) VALUES (?, ?, ?, ?, ?, 0, ?, ?, '[]')")
            ->execute([$id, $activity, $activity, $subject, substr($body, 0, 40), $id, $tags]);
        foreach ($set as $column => $value) {
            $pdo->prepare("UPDATE threads SET $column = ? WHERE root_post_id = ?")->execute([$value, $id]);
        }
    }

    private function render(Application $app, string $url): string
    {
        http_response_code(200);
        ob_start();
        $app->handle('GET', $url);
        return (string) ob_get_clean();
    }

    /** @return list<string> IDs this test added, in catalog order */
    private function ids(PDO $pdo, array $query): array
    {
        $page = ThreadCatalog::page($pdo, ThreadCatalog::words($query), self::TODAY);
        return array_values(array_filter(array_column($page['items'], 'root_post_id'), static fn (string $id): bool => str_starts_with($id, 'cat-')));
    }

    private function long(string $start = 'Opening words.'): string
    {
        return $start . ' ' . str_repeat('More to read here. ', 20);
    }

    public function testDefaultListsReadsAndLeavesOutNotesSiteTalkAndPastEvents(): void
    {
        [, $pdo, $database] = $this->environment();
        try {
            $this->thread($pdo, 'cat-essay', '2026-12-20', 'An essay', $this->long());
            $this->thread($pdo, 'cat-ported', '2026-12-19', 'A ported link', 'https://example.org/');
            $pdo->exec("UPDATE posts SET ported_from = 'https://news.ycombinator.com/item?id=1' WHERE post_id = 'cat-ported'");
            $this->thread($pdo, 'cat-soon', '2026-12-18', 'An event ahead', $this->long(), '["general"]', ['event_date' => '2026-12-25']);
            $this->thread($pdo, 'cat-running', '2026-12-17', 'A running event', $this->long(), '["general"]', ['event_date' => '2026-12-01', 'event_end_date' => '2026-12-31']);
            $this->thread($pdo, 'cat-over', '2026-12-24', 'A past event', $this->long(), '["general"]', ['event_date' => '2026-12-24']);
            $this->thread($pdo, 'cat-note', '2026-12-24', null, $this->long());
            $this->thread($pdo, 'cat-short', '2026-12-24', 'A short one', 'testing');
            $this->thread($pdo, 'cat-meta', '2026-12-24', 'Site talk', $this->long(), '["general","Meta"]');
            $this->thread($pdo, 'cat-label', '2026-12-24', 'Labelled later', $this->long(), '["general"]', ['thread_labels_json' => '["issue"]']);

            assertSame(['cat-essay', 'cat-ported', 'cat-soon', 'cat-running'], $this->ids($pdo, []));
            assertSame(9, count($this->ids($pdo, ['show' => 'all'])));
            assertSame(['cat-meta'], $this->ids($pdo, ['tag' => '#META']));
            assertSame(['cat-meta', 'cat-label', 'cat-essay', 'cat-ported', 'cat-soon', 'cat-running'], $this->ids($pdo, ['not' => 'none']));
            assertSame(['cat-label'], array_values(array_diff($this->ids($pdo, ['not' => 'meta, bug']), $this->ids($pdo, []))));
        } finally { @unlink($database); }
    }

    public function testNeverListsWhatTheBoardHides(): void
    {
        [, $pdo, $database] = $this->environment();
        try {
            $this->thread($pdo, 'cat-shown', '2026-12-20', 'Shown', $this->long());
            $this->thread($pdo, 'cat-retracted', '2026-12-21', 'Retracted', $this->long(), '["general"]', ['retracted_at' => '2026-12-22']);
            $this->thread($pdo, 'cat-bootstrap', '2026-12-21', 'Bootstrap', $this->long(), '["identity"]');
            $this->thread($pdo, 'cat-flagged', '2026-12-21', 'Flagged', $this->long());
            $pdo->exec("UPDATE posts SET post_score_total = -1 WHERE post_id = 'cat-flagged'");

            assertSame(['cat-shown'], $this->ids($pdo, []));
            assertSame(['cat-shown'], $this->ids($pdo, ['show' => 'all']));
        } finally { @unlink($database); }
    }

    public function testSortsAndPages(): void
    {
        [, $pdo, $database] = $this->environment();
        try {
            $this->thread($pdo, 'cat-a', '2026-12-10', 'A', $this->long(), '["zebra"]', ['last_activity_at' => '2026-12-24', 'score_total' => 1]);
            $this->thread($pdo, 'cat-b', '2026-12-12', 'B', $this->long(), '["zebra"]');
            $this->thread($pdo, 'cat-c', '2026-12-11', 'C', $this->long(), '["zebra"]', ['score_total' => 5]);

            assertSame(['cat-a', 'cat-b', 'cat-c'], $this->ids($pdo, ['tag' => 'zebra']));
            assertSame(['cat-b', 'cat-c', 'cat-a'], $this->ids($pdo, ['tag' => 'zebra', 'sort' => 'newest']));
            assertSame(['cat-c', 'cat-a', 'cat-b'], $this->ids($pdo, ['tag' => 'zebra', 'sort' => 'top']));
            assertSame(['cat-c'], $this->ids($pdo, ['tag' => 'zebra', 'limit' => '2', 'page' => '2']));
            assertSame([], $this->ids($pdo, ['tag' => 'zebra', 'limit' => '2', 'page' => '3']));
            assertSame(3, ThreadCatalog::page($pdo, ThreadCatalog::words(['tag' => 'zebra', 'limit' => '1']), self::TODAY)['total']);
        } finally { @unlink($database); }
    }

    public function testWordsItCannotUseAreNamedAndNeverFail(): void
    {
        $words = ThreadCatalog::words(['show' => 'best', 'sort' => ['x'], 'tag' => "a b\n", 'not' => 'ok,<b>', 'limit' => '5000', 'page' => '0', 'interests' => 'chess', 'q' => '']);
        assertSame(['show', 'sort', 'tag', 'not', 'page', 'interests'], $words['ignored']);
        assertSame(['reads', 'active', '', ThreadCatalog::SITE_TAGS, 100, 1], [$words['show'], $words['sort'], $words['tag'], $words['not'], $words['limit'], $words['page']]);
        assertSame([], ThreadCatalog::words(['show' => 'all'])['not']);
        assertSame('сомервиль', ThreadCatalog::words(['tag' => '#Сомервиль'])['tag']);
    }

    public function testServesKeyValueBlocksWithoutEmptyFields(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            $this->thread($pdo, 'cat-full', '2026-12-20T10:00:00Z', 'A title', "# Heading\n\nFirst **bold** words.\n" . $this->long(''), '["general","zebra"]', ['reply_count' => 3, 'score_total' => 2, 'thread_labels_json' => '["like","stripes"]']);
            $pdo->exec("UPDATE posts SET body_format = 'markdown', author_label = 'ann' WHERE post_id = 'cat-full'");
            $this->thread($pdo, 'cat-bare', '2026-12-19T10:00:00Z', null, "Two\nlines", '["zebra"]');

            $text = $this->render($app, '/discover.txt?tag=zebra&show=all&color=red');
            assertSame(200, http_response_code());
            assertStringContains("Show: all\nSort: active\nTag: zebra\nThreads: 2\nPage: 1 of 1\nIgnored: color\nRead-Address: /api/get_thread?thread_id=<Thread-ID>\n", $text);
            assertStringContains("\n\nThread-ID: cat-full\nTitle: A title\nOpening: Heading First bold words. More to read here.", $text);
            assertStringContains("...\nAuthor: ann\nTags: zebra stripes\nReplies: 3\nScore: 2\nLast-Activity: 2026-12-20\n", $text);
            assertStringContains("\n\nThread-ID: cat-bare\nOpening: Two lines\nAuthor: guest\nTags: zebra\nLast-Activity: 2026-12-19\n", $text);

            assertStringContains('Not: meta issue bug feature', $this->render($app, '/discover.txt'));
        } finally { @unlink($database); }
    }

    public function testMembersOnlySitesKeepTheCatalogFromVisitors(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'thread-catalog-members-');
        try {
            putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
            $app = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $database);
            $text = $this->render($app, '/discover.txt?show=all');
            assertSame(401, http_response_code());
            assertStringNotContains('Hello world', $text);
        } finally {
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
            @unlink($database);
        }
    }
}
