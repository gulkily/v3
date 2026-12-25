<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\PostRecordList;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\View\TemplateRenderer;

require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

/** The signals line: partial output, and its inclusion on thread, post and Forte cards. */
final class PostSignalsTemplateTest
{
    private const APPROVED = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testPartialHidesWhenEmptyAndCapsNamesAtThreePlusCount(): void
    {
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $empty = $renderer->renderFragment('partials/post_signals.php', ['signals' => ['like' => [], 'flag' => [], 'title_author' => null]]);
        assertStringContains('data-role="post-signals" data-signal-scope="post" hidden>', $empty);
        assertStringContains('data-signal-tag="like" data-signal-count="0" hidden>', $empty);

        $actors = [];
        foreach (['ann', 'bob', 'cy', 'dee', 'eve'] as $name) {
            $actors[] = ['username' => $name, 'profile_slug' => $name === 'cy' ? null : $name . '-slug', 'identity_id' => 'openpgp:x'];
        }
        $full = $renderer->renderFragment('partials/post_signals.php', [
            'signals' => ['like' => $actors, 'flag' => [$actors[0]], 'title_author' => $actors[1]],
            'signalsScope' => 'thread',
            'signalsClass' => 'paned-post-signals',
        ]);
        assertStringContains('class="meta post-signals paned-post-signals" data-role="post-signals" data-signal-scope="thread">', $full);
        assertStringContains('data-signal-tag="like" data-signal-count="5">Liked by <span data-signal-names><a href="/profiles/ann-slug">ann</a>, <a href="/profiles/bob-slug">bob</a>, cy</span><span data-signal-more> +2</span>', $full);
        assertStringContains('data-signal-tag="flag" data-signal-count="1">Flagged by <span data-signal-names><a href="/profiles/ann-slug">ann</a></span><span data-signal-more hidden> +0</span>', $full);
        assertStringContains('<span data-signal-tag="title">Title set by <a href="/profiles/bob-slug">bob</a></span>', $full);
        assertStringNotContains('dee', $full);
    }

    public function testThreadPostAndFortePagesRenderSignalsFromReadModel(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $repository = $fixture->repository;
            $write = static function (string $family, string $id, string $kind, string $target, string $tag, string $identity): void {
                file_put_contents($GLOBALS['__signals_repo'] . "/records/{$family}/{$id}.txt", "Record-ID: {$id}\nCreated-At: 2026-06-01T00:00:01Z\nTarget-Kind: {$kind}\nTarget-ID: {$target}\nOperation: add\nTags: {$tag}\nAuthor-Identity-ID: {$identity}\n\n");
            };
            $GLOBALS['__signals_repo'] = $repository;
            @mkdir($repository . '/records/post-reactions');
            $write('thread-labels', 'thread-label-signals-1', 'thread', 'root-001', 'like', self::APPROVED);
            $write('post-reactions', 'post-reaction-signals-1', 'post', 'reply-001', 'flag', self::APPROVED);
            $write('post-reactions', 'post-reaction-signals-2', 'post', 'reply-001', 'like', self::APPROVED);
            $replyPath = $repository . '/records/posts/reply-title-1.txt';
            file_put_contents($replyPath, "Post-ID: reply-title-1\nCreated-At: 2026-06-01T00:00:02Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\nAuthor-Identity-ID: " . self::APPROVED . "\n\ntitle: Signals title\n");
            file_put_contents(
                $repository . '/records/thread-subjects/thread-subject-20260601000003-aa000001.txt',
                "Record-ID: thread-subject-20260601000003-aa000001\nCreated-At: 2026-06-01T00:00:03Z\nThread-ID: root-001\nOperation: set\nSubject: Signals title\nAuthor-Identity-ID: " . self::APPROVED . "\nSource-Post-ID: reply-title-1\nSource-Post-SHA256: " . hash('sha256', (string) file_get_contents($replyPath)) . "\nReason: Title directive in reply\n\n"
            );
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'signals');
            $databasePath = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($repository, $databasePath, new CanonicalRecordRepository($repository)))->rebuild();
            $username = (string) (new PDO('sqlite:' . $databasePath))->query("SELECT username FROM profiles WHERE identity_id = '" . self::APPROVED . "'")->fetchColumn();
            $application = new Application(dirname(__DIR__), $repository, $databasePath);

            $thread = $this->render($application, 'GET', '/threads/root-001');
            assertStringContains('<h1>Signals title</h1>', $thread);
            assertSame(1, preg_match('/data-signal-scope="thread">.*?Liked by <span data-signal-names><a href="\/profiles\/[^"]+">' . preg_quote($username, '/') . '<\/a>/s', $thread));
            assertStringContains('<span data-signal-tag="title">Title set by <a href="/profiles/', $thread);
            // The reply card: like and flag by the same approved member; the plain reply with the directive has no signals and stays hidden.
            assertSame(1, preg_match('/data-post-id="reply-001".*?data-signal-scope="post">.*?Liked by <span data-signal-names>.*?' . preg_quote($username, '/') . '.*?Flagged by <span data-signal-names>.*?' . preg_quote($username, '/') . '/s', $thread));
            assertSame(1, preg_match('/data-post-id="reply-title-1".*?data-signal-scope="post" hidden>/s', $thread));

            $post = $this->render($application, 'GET', '/posts/reply-001');
            assertSame(1, preg_match('/data-signal-scope="post">.*?Flagged by <span data-signal-names>.*?' . preg_quote($username, '/') . '/s', $post));

            $forte = $this->render($application, 'GET', '/forte?selected=root-001');
            assertStringContains('paned-post-signals', $forte);
            assertSame(1, preg_match('/data-signal-scope="thread">.*?Liked by <span data-signal-names>.*?' . preg_quote($username, '/') . '/s', $forte));
        } finally {
            unset($GLOBALS['__signals_repo']);
            $fixture->remove();
        }
    }

    public function testThreadActivityDrawerListsTagOnlyRepliesAndTheSignalLineActors(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $repository = $fixture->repository;
            @mkdir($repository . '/records/post-reactions');
            $write = static function (string $family, string $id, string $kind, string $target, string $tag) use ($repository): void {
                file_put_contents("{$repository}/records/{$family}/{$id}.txt", "Record-ID: {$id}\nCreated-At: 2026-06-01T00:00:01Z\nTarget-Kind: {$kind}\nTarget-ID: {$target}\nOperation: add\nTags: {$tag}\nAuthor-Identity-ID: " . self::APPROVED . "\n\n");
            };
            $write('thread-labels', 'thread-label-activity-1', 'thread', 'root-001', 'like');
            $write('post-reactions', 'post-reaction-activity-1', 'post', 'reply-001', 'flag');
            file_put_contents($repository . '/records/posts/reply-tag-only-1.txt', "Post-ID: reply-tag-only-1\nCreated-At: 2026-06-01T00:00:02Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\nAuthor-Identity-ID: " . self::APPROVED . "\n\n#bug #needs-review #fff\n");
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'activity');
            $databasePath = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($repository, $databasePath, new CanonicalRecordRepository($repository)))->rebuild();
            $username = (string) (new PDO('sqlite:' . $databasePath))->query("SELECT username FROM profiles WHERE identity_id = '" . self::APPROVED . "'")->fetchColumn();
            $page = fn (): string => $this->render(new Application(dirname(__DIR__), $repository, $databasePath), 'GET', '/threads/root-001');

            putenv('FORUM_THREAD_ACTIVITY_DRAWER_ENABLED');
            $off = $page();
            assertStringNotContains('thread-activity', $off);
            assertStringContains('data-post-id="reply-tag-only-1"', $off);

            putenv('FORUM_THREAD_ACTIVITY_DRAWER_ENABLED=1');
            try {
                $on = $page();
                putenv('FORUM_POST_RECORDS_ENABLED=1');
                $withRecords = $page();
            } finally {
                putenv('FORUM_THREAD_ACTIVITY_DRAWER_ENABLED');
                putenv('FORUM_POST_RECORDS_ENABLED');
            }
            assertSame(false, (bool) preg_match('/<article[^>]*data-post-id="reply-tag-only-1"/', $on));
            assertStringContains('<summary>Activity (3)</summary>', $on);
            $drawer = substr($on, (int) strpos($on, '<details class="card thread-activity"'));
            $drawer = substr($drawer, 0, (int) strpos($drawer, '</details>'));
            $name = preg_quote($username, '/');
            assertSame(1, preg_match('/data-activity-kind="tagged" data-post-id="reply-tag-only-1">(<a [^>]+>)?' . $name . '(<\/a>)? tagged <a href="\/tags\/bug">#bug<\/a> <a href="\/tags\/needs-review">#needs-review<\/a> and posted #fff · <a href="\/posts\/reply-tag-only-1"><time/', $drawer));
            assertSame(1, preg_match('/data-post-id="root-001"><a href="\/posts\/root-001">Root post<\/a> — Liked by (<a [^>]+>)?' . $name . '/', $drawer));
            assertSame(1, preg_match('/data-post-id="reply-001"><a href="\/posts\/reply-001">Reply by [^<]+<\/a> — Flagged by (<a [^>]+>)?' . $name . '/', $drawer));
            // The drawer sits after the last reply and before the reply box.
            assertSame(true, strpos($on, 'thread-activity') < strpos($on, 'inline-reply-composer'));
            assertStringContains('<a href="/posts/root-001#records">Root post</a>', $withRecords);
        } finally {
            $fixture->remove();
        }
    }

    public function testThreadActivityDrawerLinksEachReactorToTheRecordThatAddedIt(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $repository = $fixture->repository;
            @mkdir($repository . '/records/post-reactions');
            $write = static function (string $family, string $id, string $target, string $tag, string $createdAt, string $operation = 'add') use ($repository): void {
                $kind = $family === 'thread-labels' ? 'thread' : 'post';
                file_put_contents("{$repository}/records/{$family}/{$id}.txt", "Record-ID: {$id}\nCreated-At: {$createdAt}\nTarget-Kind: {$kind}\nTarget-ID: {$target}\nOperation: {$operation}\nTags: {$tag}\nAuthor-Identity-ID: " . self::APPROVED . "\n\n");
            };
            $write('thread-labels', 'thread-label-link-1', 'root-001', 'like', '2026-06-01T00:00:01Z');
            $write('post-reactions', 'post-reaction-link-old', 'reply-001', 'like', '2026-06-01T00:00:02Z');
            $write('post-reactions', 'post-reaction-link-new', 'reply-001', 'like', '2026-06-01T00:00:03Z');
            $write('post-reactions', 'post-reaction-link-flag', 'reply-001', 'flag', '2026-06-01T00:00:04Z');
            $write('post-reactions', 'post-reaction-link-other', 'not-in-thread', 'like', '2026-06-01T00:00:05Z');
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'reactions');

            $ids = PostRecordList::reactionRecordIds($repository, ['root-001', 'reply-001'], 'root-001');
            ksort($ids);
            $expected = [
                PostRecordList::reactionKey('root-001', 'like', self::APPROVED) => 'thread-label-link-1',
                PostRecordList::reactionKey('reply-001', 'like', self::APPROVED) => 'post-reaction-link-new',
                PostRecordList::reactionKey('reply-001', 'flag', self::APPROVED) => 'post-reaction-link-flag',
            ];
            ksort($expected);
            assertSame($expected, $ids);
            assertSame([], PostRecordList::reactionRecordIds($repository, [], 'root-001'));

            // A later remove is not an add, so it never becomes the link target.
            $write('post-reactions', 'post-reaction-link-remove', 'reply-001', 'flag', '2026-06-01T00:00:06Z', 'remove');
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'remove');
            assertSame('post-reaction-link-flag', PostRecordList::reactionRecordIds($repository, ['reply-001'], 'root-001')[PostRecordList::reactionKey('reply-001', 'flag', self::APPROVED)] ?? null);
            $fixture->git('rm', '-q', 'records/post-reactions/post-reaction-link-remove.txt');
            $fixture->git('commit', '-qm', 'drop remove');

            $databasePath = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($repository, $databasePath, new CanonicalRecordRepository($repository)))->rebuild();
            $page = fn (): string => $this->render(new Application(dirname(__DIR__), $repository, $databasePath), 'GET', '/threads/root-001');
            $drawerOf = static function (string $html): string {
                $drawer = substr($html, (int) strpos($html, '<details class="card thread-activity"'));
                return substr($drawer, 0, (int) strpos($drawer, '</details>'));
            };

            putenv('FORUM_THREAD_ACTIVITY_DRAWER_ENABLED=1');
            try {
                $withoutRecords = $drawerOf($page());
                putenv('FORUM_POST_RECORDS_ENABLED=1');
                $html = $page();
                $record = $this->render(new Application(dirname(__DIR__), $repository, $databasePath), 'GET', '/records/post-reaction-link-new');
            } finally {
                putenv('FORUM_THREAD_ACTIVITY_DRAWER_ENABLED');
                putenv('FORUM_POST_RECORDS_ENABLED');
            }
            $drawer = $drawerOf($html);
            // Like a tagged row: the name opens the profile, the date opens the record.
            assertSame(1, preg_match('#Root post</a> — Liked by <a href="/profiles/[^"]+">[^<]+</a> · <a href="/records/thread-label-link-1">.*?Jun 1, 2026.*?</a></li>#', $drawer));
            assertSame(1, preg_match('#Liked by <a href="/profiles/[^"]+">[^<]+</a> · <a href="/records/post-reaction-link-new">.*?Jun 1, 2026#', $drawer));
            assertSame(1, preg_match('#Flagged by <a href="/profiles/[^"]+">[^<]+</a> · <a href="/records/post-reaction-link-flag">.*?Jun 1, 2026#', $drawer));
            assertStringNotContains('post-reaction-link-old', $drawer);
            assertStringNotContains('/records/', $withoutRecords);
            assertStringContains('Record-ID', $record);
            assertStringContains('post-reaction-link-new', $record);
        } finally {
            $fixture->remove();
        }
    }

    private function render(Application $application, string $method, string $path): string
    {
        ob_start();
        try {
            $application->handle($method, $path);
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
