<?php

declare(strict_types=1);
require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\ReadModel\TagPage;
use ForumRewrite\ReadModel\TagGrouping;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\ReadModel\ReadModelMetadata;

final class TagPaginationTest
{
    public function environment(): array
    {
        $database = tempnam(sys_get_temp_dir(), 'tag-pages-');
        $app = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $database);
        $this->render($app, '/tags/');
        $pdo = new PDO('sqlite:' . $database);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $post = $pdo->prepare("INSERT INTO posts (post_id,created_at,thread_id,body,board_tags_json,sequence_number) VALUES (?, '2026-10-30', ?, 'Tag body', '[]', ?)");
        $thread = $pdo->prepare("INSERT INTO threads (root_post_id,root_post_created_at,last_activity_at,subject,body_preview,reply_count,last_post_id,board_tags_json,thread_labels_json) VALUES (?, '2026-10-30', ?, ?, 'Tag preview', 0, ?, ?, ?)");
        for ($i = 0; $i < 65; $i++) {
            $id = sprintf('paged-%03d', $i);
            $post->execute([$id, $id, $i]);
            $thread->execute([$id, '2026-10-' . sprintf('%02d', 1 + intdiv($i, 10)), $id, $id,
                $i % 2 ? '["PAGE","page"]' : '[]', '["Page","page"]']);
        }
        return [$app, $pdo, $database];
    }

    public function render(Application $app, string $url): string
    {
        ob_start();
        $app->handle('GET', $url);
        return (string) ob_get_clean();
    }

    public function testFirstPageMatchesLegacyMembershipAndRendersNativeNext(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            $pdo->exec("UPDATE threads SET board_tags_json = '[\"identity\",\"page\"]' WHERE root_post_id = 'paged-064'");
            $pdo->exec("UPDATE threads SET retracted_at = '2026-10-30' WHERE root_post_id = 'paged-063'");
            $pdo->exec("UPDATE threads SET board_tags_json = 'broken', thread_labels_json = '{\"x\":\"PAGE\",\"y\":12}' WHERE root_post_id = 'paged-062'");
            $expected = TagGrouping::find(TagGrouping::byTag(ThreadRepository::fetchThreads($pdo)), 'page')['threads'];
            $page = TagPage::page($pdo, 'PAGE');
            assertSame(array_column(array_slice($expected, 0, 25), 'root_post_id'), array_column($page['items'], 'root_post_id'));
            $html = $this->render($app, '/tags/PaGe');
            assertStringContains('rel="next"', $html);
            assertStringContains('paged-062', $html);
            assertStringNotContains('paged-064', $html);
            assertStringNotContains('paged-000', $html);
            $this->render($app, '/tags/no-such-tag');
            assertSame(404, http_response_code());
        } finally { @unlink($database); }
    }

    public function testAPairOfTagsListsThreadsCarryingBoth(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            // Odd threads carry #page as a board tag; every thread has the #page label. Add #zen to a few.
            $pdo->exec("UPDATE threads SET thread_labels_json = '[\"page\",\"zen\"]' WHERE root_post_id IN ('paged-001','paged-002','paged-003')");
            $pdo->exec("UPDATE threads SET board_tags_json = '[\"ZEN\"]', thread_labels_json = '[]' WHERE root_post_id = 'paged-004'");
            assertSame(['paged-003', 'paged-002', 'paged-001'], array_column(TagPage::page($pdo, ['page', 'zen'])['items'], 'root_post_id'));
            assertSame(4, count(TagPage::page($pdo, ['zen'])['items']));

            $html = $this->render($app, '/tags/Page+Zen');
            assertSame(200, http_response_code());
            assertStringContains('<h1>#page + #zen</h1>', $html);
            assertStringContains('paged-003', $html);
            assertStringNotContains('paged-004', $html);
            assertStringNotContains('rel="next"', $html);
            // Both orders list the same threads; a single tag is unchanged.
            assertStringContains('<h1>#zen + #page</h1>', $this->render($app, '/tags/zen+page'));
            assertStringContains('paged-004', $this->render($app, '/tags/zen'));
            assertStringContains('/tags/page+zen#post-paged-001', $this->render($app, '/tags/page+zen?with=paged-001'));
            foreach (['/tags/page+page', '/tags/a+b+c+d+e', '/tags/page+', '/tags/page+no-such-tag'] as $url) {
                $this->render($app, $url);
                assertSame(404, http_response_code(), $url);
            }
        } finally { @unlink($database); }
    }

    public function testVersion38StartupRebuildsBeforeTagQuery(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            $pdo->exec("UPDATE metadata SET value = '38' WHERE key = 'schema_version'");
            $fresh = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $database);
            $html = $this->render($fresh, '/tags/general');
            // The startup rebuild swapped in a new file; reopen to read it.
            $pdo = new PDO('sqlite:' . $database);
            assertStringContains('Hello world', $html);
            assertSame(ReadModelMetadata::SCHEMA_VERSION, $pdo->query("SELECT value FROM metadata WHERE key='schema_version'")->fetchColumn());
            assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM threads WHERE root_post_id LIKE 'paged-%'")->fetchColumn());
        } finally { @unlink($database); }
    }
    public function testNumberedPagesCoverTheTagAndFindTheirThreads(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            $expected = array_column(TagGrouping::find(TagGrouping::byTag(ThreadRepository::fetchThreads($pdo)), 'page')['threads'], 'root_post_id');
            $seen = []; $pages = []; $number = 1;
            do {
                $page = TagPage::page($pdo, 'page', $number);
                $pages[] = $page;
                foreach ($page['items'] as $thread) assertSame($number, TagPage::pageOf($pdo, 'page', $thread['root_post_id']));
                $seen = array_merge($seen, array_column($page['items'], 'root_post_id'));
                $number++;
            } while ($page['has_next']);
            assertSame($expected, $seen);
            assertSame([25, 25, 15], array_map(static fn ($p) => count($p['items']), $pages));
            assertSame(null, TagPage::pageOf($pdo, 'news', 'paged-000'));
            $html = $this->render($app, '/tags/PAGE?page=2');
            assertStringContains('paged-039', $html);
            assertStringNotContains('paged-064', $html);
            assertStringContains('id="post-paged-039"', $html);
            assertStringContains('/tags/page?page=3#post-paged-000', $this->render($app, '/tags/page?with=paged-000'));
        } finally { @unlink($database); }
    }

    public function testThreadsTagFilterCombinesWithViewSortAndPagination(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            $pdo->exec("UPDATE threads SET board_tags_json = '[\"PAGE\"]', thread_labels_json = '[\"like\"]' WHERE root_post_id = 'paged-000'");
            $pdo->exec("UPDATE threads SET thread_labels_json = '[\"like\"]' WHERE root_post_id = 'paged-001'");
            $pdo->exec("UPDATE threads SET board_tags_json = '[\"other\"]', thread_labels_json = '[\"pinned\"]' WHERE root_post_id = 'paged-002'");
            $url = '/threads/?view=all&sort=oldest&tag=page';
            $html = $this->render($app, '/threads/?view=all&sort=oldest&tag=PaGe');
            assertStringContains('Tags #page</summary>', $html);
            assertStringContains('/threads/?view=liked&amp;sort=oldest&amp;tag=page', $html);
            assertStringContains('/threads/?view=all&amp;sort=top&amp;tag=page', $html);
            assertStringContains('href="/threads/?view=all&amp;sort=oldest">Any tag', $html);
            assertStringContains('href="/tags/">Browse all tags', $html);
            assertStringContains('id="post-paged-000"', $html);
            assertStringContains('id="post-paged-003"', $html);
            assertStringNotContains('id="post-paged-002"', $html);
            assertStringNotContains('id="post-paged-064"', $html);
            assertStringContains('/threads/?view=all&amp;sort=oldest&amp;tag=page&amp;page=2', $html);
            assertStringContains('id="post-paged-064"', $this->render($app, $url . '&page=2'));
            assertStringContains('page=2#post-paged-064', $this->render($app, $url . '&with=paged-064'));

            $liked = $this->render($app, '/threads/?view=liked&sort=oldest&tag=page');
            assertStringContains('id="post-paged-000"', $liked);
            assertStringNotContains('id="post-paged-003"', $liked);
            $empty = $this->render($app, '/threads/?view=liked&sort=oldest&tag=unknown');
            assertStringContains('No liked threads tagged #unknown', $empty);
            assertStringContains('Clear tag filter', $empty);
            assertStringContains('Show all threads tagged #unknown', $empty);
            assertStringNotContains('Tags #', $this->render($app, '/threads/?view=all&tag[]=page'));
        } finally { @unlink($database); }
    }

    public function testMalformedAndExhaustedPagesOfferRecovery(): void
    {
        [$app, $pdo, $database] = $this->environment();
        try {
            foreach (['/tags/page?page=bad', '/tags/page?page[]=bad', '/tags/page?position=old', '/tags/page?with=no-such-thread'] as $url) {
                assertStringContains('paged-064', $this->render($app, $url), $url . ' shows page 1');
            }
            $past = $this->render($app, '/tags/page?page=9');
            assertStringContains('href="/tags/page">First page</a>', $past);
            assertStringNotContains('paged-064', $past);
            $pdo->exec("UPDATE threads SET last_activity_at='2027-01-01' WHERE root_post_id='paged-000'");
            assertSame('paged-000', TagPage::page($pdo, 'page')['items'][0]['root_post_id']);
            assertSame(1, TagPage::pageOf($pdo, 'page', 'paged-000'));
        } finally { @unlink($database); }
    }

    public function testStaticFirstPageAndRuntimeContinuationAcrossProfiles(): void
    {
        $prior = getenv('FORUM_SITE_ID');
        try {
            foreach (['zenmemes', 'qdb'] as $profile) {
                putenv('FORUM_SITE_ID=' . $profile);
                [$app, $pdo, $database] = $this->environment();
                $root = sys_get_temp_dir() . '/tag-static-' . bin2hex(random_bytes(6));
                mkdir($root . '/public', 0700, true);
                try {
                    $publisher = new \ForumRewrite\Host\StaticArtifactReleasePublisher(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $root . '/static');
                    $release = $publisher->build($database);
                    $publisher->activate($release);
                    $artifact = (string) file_get_contents($release . '/tags/page.html');
                    assertStringContains('paged-064', $artifact);
                    assertStringNotContains('paged-000', $artifact);
                    assertTrue(preg_match('/rel="next" href="([^"]+)"/', $artifact, $match) === 1);
                    $url = html_entity_decode($match[1], ENT_QUOTES);
                    file_put_contents($release . '/tags/page.html', $artifact . '<!-- first-page-sentinel -->');
                    $front = new \ForumRewrite\Host\FrontController(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $database, $root . '/static', $root . '/public');
                    ob_start(); $front->handle('GET', '/tags/PaGe'); $first = (string) ob_get_clean();
                    assertStringContains('first-page-sentinel', $first);
                    ob_start(); $front->handle('GET', $url); $later = (string) ob_get_clean();
                    assertStringNotContains('first-page-sentinel', $later);
                    assertStringContains('paged-039', $later);
                    assertStringNotContains('paged-064', $later);
                    $refresh = $publisher->buildSharedRefresh($database);
                    assertSame((string) file_get_contents($release . '/tags/page.html'), (string) file_get_contents($refresh . '/tags/page.html'));
                } finally {
                    $this->removeTree($root);
                    @unlink($database);
                }
            }
        } finally { $prior === false ? putenv('FORUM_SITE_ID') : putenv('FORUM_SITE_ID=' . $prior); }
    }


    public function testResourceUseStaysBoundedAcrossCorpusSizesAndLargeRecord(): void
    {
        foreach (['route' => '32M', 'artifacts' => '64M', 'large' => '128M'] as $mode => $limit) {
            $peaks = [];
            foreach ($mode === 'large' ? [25] : [1000, 10000, 40000] as $count) {
                $root = sys_get_temp_dir() . '/tag-memory-' . bin2hex(random_bytes(6));
                mkdir($root, 0700);
                try {
                    $result = \ForumRewrite\Support\BoundedProcess::run(
                        [PHP_BINARY, '-d', 'memory_limit=' . $limit, __DIR__ . '/Support/tag_page_memory.php', $root, (string) $count, $mode],
                        new \ForumRewrite\Support\OperationBudget(120), 8192, 'tag resource regression');
                    assertSame(0, $result['exit_code'], $result['stderr'] . $result['stdout']);
                    assertTrue(preg_match('/Peak bytes: (\d+)/', $result['stdout'], $match) === 1);
                    $peaks[] = (int) $match[1];
                } finally { $this->removeTree($root); }
            }
            assertTrue(max($peaks) - min($peaks) <= 4 * 1024 * 1024, $mode . ' memory grows with corpus size');
        }
    }

    private function removeTree(string $root): void
    {
        if (is_link($root) || is_file($root)) { unlink($root); return; }
        foreach (scandir($root) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') $this->removeTree($root . '/' . $name);
        }
        rmdir($root);
    }

}
