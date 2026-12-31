<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

/**
 * speaker_byline on the thread page: a post that opens with a speaker line shows its byline
 * under the body and never joins a same-author run (docs/plans/speaker_byline/).
 */
final class SpeakerBylinePageTest
{
    private const COLLAPSE_ON = 'FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED: true';
    private const SPEAKER_OFF = 'FORUM_SPEAKER_BYLINE_ENABLED: false';

    public function testSpeakerReplyShowsBylineUnderBodyAndPlainReplyAbove(): void
    {
        [$root, $db] = $this->site([
            'root' => ['10:00', "Plain root body."],
            'r1' => ['11:00', "bfeld:\n\nThis morning, I named one of my sessions."],
            'r2' => ['12:00', "Update:\n\nAn exception word keeps the usual order."],
            'r3' => ['13:00', "theme: gloss\n\nA line with a value keeps the usual order."],
        ]);
        $page = $this->render($root, $db, '/threads/spk-root');

        speakerPageAssertTrue($this->bylineIsAfterBody($this->card($page, 'spk-r1')), 'speaker reply: byline under body');
        speakerPageAssertTrue($this->bylineIsBeforeBody($this->card($page, 'spk-r2')), 'exception word: byline above body');
        speakerPageAssertTrue($this->bylineIsBeforeBody($this->card($page, 'spk-r3')), 'directive line: byline above body');
        // The speaker line is still the first thing in the body, and the byline is above the buttons.
        $card = $this->card($page, 'spk-r1');
        speakerPageAssertTrue(preg_match('/<div class="body[^"]*">\s*(<p>)?bfeld:/', $card) === 1, 'body opens with the speaker line');
        speakerPageAssertTrue(strpos($card, 'data-post-byline') < strpos($card, 'post-card-actions'), 'byline above the buttons');
        speakerPageAssertSame(1, substr_count($card, 'data-post-byline'));
        $this->cleanup($root, $db);
    }

    public function testFlagOffKeepsEveryBylineAboveTheBody(): void
    {
        [$root, $db] = $this->site([
            'root' => ['10:00', "Plain root body."],
            'r1' => ['11:00', "bfeld:\n\nQuoted words."],
        ], [self::SPEAKER_OFF]);
        $page = $this->render($root, $db, '/threads/spk-root');
        speakerPageAssertTrue($this->bylineIsBeforeBody($this->card($page, 'spk-r1')), 'flag off: byline above body');
        $this->cleanup($root, $db);
    }

    public function testSpeakerPostNeverJoinsOrStartsAMergedRun(): void
    {
        // All by "guest", each inside 15 minutes of the one before, with collapsing on.
        [$root, $db] = $this->site([
            'root' => ['10:00', "Plain root body."],
            'r1' => ['10:05', "A quick plain reply."],
            'r2' => ['10:10', "bfeld:\n\nQuoted words."],
            'r3' => ['10:15', "My own words again."],
            'r4' => ['10:20', "And once more."],
        ], [self::COLLAPSE_ON]);
        $page = $this->render($root, $db, '/threads/spk-root');

        speakerPageAssertTrue(str_contains($this->tag($page, 'spk-r1'), 'continuation'), 'r1 joins the root run');
        speakerPageAssertTrue(!str_contains($this->tag($page, 'spk-r2'), 'continuation'), 'speaker post does not join a run');
        speakerPageAssertTrue(!str_contains($this->tag($page, 'spk-r2'), 'meta-deferred'), 'speaker post keeps its own byline');
        speakerPageAssertTrue(!str_contains($this->tag($page, 'spk-r3'), 'continuation'), 'no post joins a speaker post');
        speakerPageAssertTrue(str_contains($this->tag($page, 'spk-r4'), 'continuation'), 'later plain posts still merge');
        speakerPageAssertTrue($this->bylineIsAfterBody($this->card($page, 'spk-r2')), 'speaker post: byline under body');
        // r1 is the tail of the root run, so its byline is shown; it is not pushed onto the speaker post.
        speakerPageAssertSame(1, substr_count($this->card($page, 'spk-r1'), 'data-post-byline'));

        // With the speaker flag off the same thread is one run again.
        [$root2, $db2] = $this->site([
            'root' => ['10:00', "Plain root body."],
            'r1' => ['10:05', "A quick plain reply."],
            'r2' => ['10:10', "bfeld:\n\nQuoted words."],
        ], [self::COLLAPSE_ON, self::SPEAKER_OFF]);
        $off = $this->render($root2, $db2, '/threads/spk-root');
        speakerPageAssertTrue(str_contains($this->tag($off, 'spk-r2'), 'continuation'), 'flag off: usual merging');
        $this->cleanup($root, $db);
        $this->cleanup($root2, $db2);
    }

    public function testSpeakerRootKeepsItsBylineWhenAQuickReplyFollows(): void
    {
        [$root, $db] = $this->site([
            'root' => ['10:00', "bfeld:\n\nQuoted words in the first post."],
            'r1' => ['10:05', "My own quick reply."],
        ], [self::COLLAPSE_ON]);
        $page = $this->render($root, $db, '/threads/spk-root');
        $rootCard = $this->card($page, 'spk-root');
        speakerPageAssertTrue(!str_contains($this->tag($page, 'spk-root'), 'meta-deferred'), 'speaker root keeps its byline');
        speakerPageAssertTrue($this->bylineIsAfterBody($rootCard), 'speaker root: byline under body');
        speakerPageAssertTrue(!str_contains($this->tag($page, 'spk-r1'), 'continuation'), 'reply does not join the speaker root');
        $this->cleanup($root, $db);
    }

    public function testPlainRootAndFlagOffRootStillStartARun(): void
    {
        // A root that opens with an exception word starts a run as before.
        [$root, $db] = $this->site([
            'root' => ['10:00', "Update:\n\nA label word in the first post."],
            'r1' => ['10:05', "My own quick reply."],
        ], [self::COLLAPSE_ON]);
        $page = $this->render($root, $db, '/threads/spk-root');
        speakerPageAssertTrue(str_contains($this->tag($page, 'spk-root'), 'meta-deferred'), 'label root hands its byline to the run tail');
        speakerPageAssertTrue(str_contains($this->tag($page, 'spk-r1'), 'continuation'), 'reply joins the label root');
        $this->cleanup($root, $db);

        // A speaker root with the flag off does too.
        [$root, $db] = $this->site([
            'root' => ['10:00', "bfeld:\n\nQuoted words in the first post."],
            'r1' => ['10:05', "My own quick reply."],
        ], [self::COLLAPSE_ON, self::SPEAKER_OFF]);
        $page = $this->render($root, $db, '/threads/spk-root');
        speakerPageAssertTrue(str_contains($this->tag($page, 'spk-root'), 'meta-deferred'), 'flag off: speaker root starts a run');
        speakerPageAssertTrue(str_contains($this->tag($page, 'spk-r1'), 'continuation'), 'flag off: reply joins the root');
        $this->cleanup($root, $db);
    }

    /**
     * @param array<string, array{string, string}> $posts suffix => [HH:MM, body]; "root" is the thread
     * @param list<string> $flagLines
     * @return array{string, string}
     */
    private function site(array $posts, array $flagLines = []): array
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-speaker-byline-repo-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $root);
        foreach ($posts as $suffix => [$time, $body]) {
            $record = "Post-ID: spk-{$suffix}\nCreated-At: 2026-05-01T{$time}:00Z\nBoard-Tags: general\n";
            $record .= $suffix === 'root' ? "Subject: Speaker byline test\n" : "Thread-ID: spk-root\nParent-ID: spk-root\n";
            file_put_contents($root . "/records/posts/spk-{$suffix}.txt", $record . "\n" . $body . "\n");
        }
        if ($flagLines !== []) {
            $flagPath = $root . '/records/instance/feature-flags.txt';
            if (!is_dir(dirname($flagPath))) {
                mkdir(dirname($flagPath), 0777, true);
            }
            file_put_contents($flagPath, "Schema: site-feature-flags-v1\n\n" . implode("\n", $flagLines) . "\n");
        }

        return [$root, sys_get_temp_dir() . '/forum-rewrite-speaker-byline-db-' . bin2hex(random_bytes(6)) . '.sqlite3'];
    }

    private function render(string $root, string $db, string $path): string
    {
        ob_start();
        (new Application(dirname(__DIR__), $root, $db))->handle('GET', $path);

        return (string) ob_get_clean();
    }

    private function tag(string $page, string $postId): string
    {
        speakerPageAssertTrue(preg_match('/<article id="post-' . preg_quote($postId, '/') . '"[^>]*>/', $page, $match) === 1, 'article tag for ' . $postId);

        return $match[0];
    }

    private function card(string $page, string $postId): string
    {
        speakerPageAssertTrue(preg_match('/<article id="post-' . preg_quote($postId, '/') . '"[^>]*>.*?<\/article>/s', $page, $match) === 1, 'card for ' . $postId);

        return $match[0];
    }

    private function bylineIsAfterBody(string $card): bool
    {
        $byline = strpos($card, 'data-post-byline');
        $body = strpos($card, '<div class="body');

        return $byline !== false && $body !== false && $byline > $body;
    }

    private function bylineIsBeforeBody(string $card): bool
    {
        $byline = strpos($card, 'data-post-byline');
        $body = strpos($card, '<div class="body');

        return $byline !== false && $body !== false && $byline < $body;
    }

    private function cleanup(string $root, string $db): void
    {
        exec('rm -rf ' . escapeshellarg($root));
        @unlink($db);
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $target = $destination . '/' . $iterator->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0777, true);
                }
                continue;
            }
            copy($item->getPathname(), $target);
        }
    }
}

function speakerPageAssertTrue(bool $condition, string $message = ''): void
{
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $message);
    }
}

function speakerPageAssertSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . '.');
    }
}
