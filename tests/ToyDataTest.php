<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\SiteChosenThread;
use ForumRewrite\Support\ToyData;
use ForumRewrite\Write\LocalWriteService;

/**
 * A toy is given the replies of the thread an operator chose for it, as text, and nothing that a
 * signed-out visitor could not read (docs/concepts/toy_pack.md). The fixture's spinner reads a thread.
 */
final class ToyDataTest
{
    /** The fixture's committed root-approved operator. */
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testTheListIsTheChosenThreadsRepliesInOrder(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service, callable $get): void {
            assertSame(ToyData::HEADER . "\n", $get('/toys/spinner/data.txt'), 'no thread chosen: an empty list');
            // The Toys page offers an operator the start, once, for the toy that reads a thread; the new post has the tag.
            $page = $get('/toys/');
            assertSame(1, substr_count($page, '>Start its content thread</a>'));
            assertStringContains('<span class="toy-discuss toy-start"><a href="/compose/thread?subject=Spinner&amp;body=%23toy-data-spinner" aria-label="Start a content thread for Spinner">Start its content thread</a></span>', $page);
            assertStringContains(' data-toy-thread="" data-toy-data="/toys/spinner/data.txt">', $page);
            putenv(FeatureFlagRegistry::TOY_DATA_ENABLED . '=false');
            try {
                assertStringNotContains('content thread', $get('/toys/'));
                assertStringNotContains('data-toy-data', $get('/toys/'));
            } finally {
                putenv(FeatureFlagRegistry::TOY_DATA_ENABLED . '=true');
            }
            $thread = $this->thread($service, 'Spinner', "Write a line for the spinner.\n\n#toy-data-spinner");
            assertSame(ToyData::HEADER . "\n", $get('/toys/spinner/data.txt'), 'the opening post is not an item');
            foreach (['First.', "Second,\nover two lines.", 'Third \\ with a backslash.'] as $body) $this->reply($service, $thread, $body);
            assertSame(ToyData::HEADER . "\nFirst.\nSecond,\\nover two lines.\nThird \\\\ with a backslash.\n", $get('/toys/spinner/data.txt'));
            // A toy without a Data line has no such address, and neither has a toy that does not exist.
            assertStringContains('Not Found', $get('/toys/probe/data.txt'));
            assertStringContains('Not Found', $get('/toys/nothing/data.txt'));
        });
    }

    public function testOnlyWhatAnyoneMayReadIsGiven(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service, callable $get): void {
            $thread = $this->thread($service, 'Spinner', '#toy-data-spinner');
            $kept = $this->reply($service, $thread, 'Kept.');
            $retracted = $this->reply($service, $thread, 'Retracted words.');
            $hidden = $this->reply($service, $thread, 'Hidden words.');
            $this->reply($service, $thread, "#toy-spinner #thanks");
            $this->reply($service, $thread, "Words, then a tag.\n#thanks");
            $pdo = new PDO('sqlite:' . $database);
            $pdo->prepare("UPDATE posts SET retracted_at = '2027-01-01T00:00:00Z' WHERE post_id = ?")->execute([$retracted]);
            $pdo->prepare('UPDATE posts SET is_hidden = 1 WHERE post_id = ?')->execute([$hidden]);
            $pdo = null;
            $list = $get('/toys/spinner/data.txt');
            assertSame(ToyData::HEADER . "\nKept.\nWords, then a tag.\\n#thanks\n", $list, 'no retracted reply, no hidden reply, no reply of only tags');
            assertStringNotContains($kept, $list);

            // On a members-only site a toy is given nothing, whoever asks.
            putenv(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY . '=true');
            try {
                assertStringNotContains('Kept.', $get('/toys/spinner/data.txt'));
            } finally {
                putenv(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY . '=false');
            }
            assertStringContains('Kept.', $get('/toys/spinner/data.txt'));

            // A thread is chosen, so the Toys page no longer offers to start one.
            assertStringNotContains('Start its content thread', $get('/toys/'));
            // The toy's page names the address for toys.js, only for a toy that reads a thread, only with the flag on.
            assertStringContains(' data-toy-data="/toys/spinner/data.txt">', $get('/toys/spinner/'));
            assertStringNotContains('data-toy-data', $get('/toys/probe/'));
            // With the flag off there is no address.
            putenv(FeatureFlagRegistry::TOY_DATA_ENABLED . '=false');
            try {
                assertStringNotContains('data-toy-data', $get('/toys/spinner/'));
                assertStringNotContains('Kept.', $get('/toys/spinner/data.txt'));
                assertStringContains('Not Found', $get('/toys/spinner/data.txt'));
            } finally {
                putenv(FeatureFlagRegistry::TOY_DATA_ENABLED . '=true');
            }
        });
    }

    public function testOnlyAnOperatorsNewestTagChoosesTheThread(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service, callable $get): void {
            $first = $this->thread($service, 'Lines', 'For the spinner.');
            $this->reply($service, $first, 'From the first thread.');
            // Someone who isn't an operator changes nothing.
            $this->commitLabel($root, $database, $first, 'openpgp:' . str_repeat('ab', 20), '2099-01-01T00:00:00Z');
            assertSame(ToyData::HEADER . "\n", $get('/toys/spinner/data.txt'));
            // The toy's own thread (#toy-spinner) is a different thing.
            $talk = $this->thread($service, 'Spinner', '#toy-spinner');
            $this->reply($service, $talk, 'Make it faster.');
            assertSame(ToyData::HEADER . "\n", $get('/toys/spinner/data.txt'));

            $this->commitLabel($root, $database, $first, self::OPERATOR, '2099-01-02T00:00:00Z');
            assertSame(ToyData::HEADER . "\nFrom the first thread.\n", $get('/toys/spinner/data.txt'));
            // A newer operator tag moves the toy to another thread.
            $second = $this->thread($service, 'More lines', 'Also for the spinner.');
            $this->reply($service, $second, 'From the second thread.');
            $this->commitLabel($root, $database, $second, self::OPERATOR, '2099-01-03T00:00:00Z');
            assertSame(ToyData::HEADER . "\nFrom the second thread.\n", $get('/toys/spinner/data.txt'));
        });
    }

    public function testTheLimitsKeepTheNewest(): void
    {
        $post = static fn (int $n, string $body): array => ['post_id' => 'reply-' . $n, 'parent_id' => 'root', 'retracted_at' => null, 'body' => $body];
        $posts = [['post_id' => 'root', 'parent_id' => null, 'retracted_at' => null, 'body' => 'Opening.']];
        for ($n = 1; $n <= ToyData::MAX_ITEMS + 5; $n++) $posts[] = $post($n, 'Line ' . $n);
        $items = ToyData::items('root', $posts);
        assertSame(ToyData::MAX_ITEMS, count($items));
        assertSame('Line 6', $items[0]);
        assertSame('Line ' . (ToyData::MAX_ITEMS + 5), $items[ToyData::MAX_ITEMS - 1]);

        // A long reply is cut, by characters, not in the middle of one.
        $long = ToyData::items('root', [$post(1, str_repeat('é', ToyData::ITEM_MAX_CHARACTERS + 10))])[0];
        assertSame(ToyData::ITEM_MAX_CHARACTERS, mb_strlen($long));
        assertSame(true, mb_check_encoding($long, 'UTF-8'));

        // The whole list stays under its size; the oldest go first.
        $big = [];
        for ($n = 1; $n <= ToyData::MAX_ITEMS; $n++) $big[] = $post($n, $n . ' ' . str_repeat('€', ToyData::ITEM_MAX_CHARACTERS - 10));
        $items = ToyData::items('root', $big);
        assertSame(true, array_sum(array_map('strlen', $items)) <= ToyData::MAX_BYTES);
        assertSame(true, count($items) < ToyData::MAX_ITEMS && count($items) > 10);
        assertSame(true, str_starts_with($items[count($items) - 1], ToyData::MAX_ITEMS . ' '));

        // An attached image's line is not text, and a reply that is only an image is not an item.
        assertSame(['A picture of it.'], ToyData::items('root', [$post(1, "A picture of it.\nImage-v1: abc image/png 10 1 1"), $post(2, 'Image-v1: abc image/png 10 1 1')]));
        assertSame(ToyData::HEADER . "\n", ToyData::render([]));
    }

    public function testTwoHundredRepliesAnswerQuickly(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service, callable $get): void {
            $thread = $this->thread($service, 'Spinner', '#toy-data-spinner');
            // Straight into the read model: two hundred commits would time the write path, not this read.
            $pdo = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $first = $this->reply($service, $thread, 'Reply 0');
            $row = $pdo->query('SELECT * FROM posts WHERE post_id = ' . $pdo->quote($first))->fetch(PDO::FETCH_ASSOC);
            $columns = array_keys($row);
            $insert = $pdo->prepare('INSERT INTO posts (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');
            for ($n = 1; $n < ToyData::MAX_ITEMS; $n++) {
                $copy = $row;
                $copy['post_id'] = 'reply-copy-' . $n;
                $copy['body'] = 'Reply ' . $n . ' ' . str_repeat('words ', 60);
                $copy['sequence_number'] = (int) $row['sequence_number'] + $n;
                $insert->execute(array_values($copy));
            }
            $pdo = null;
            $started = microtime(true);
            $list = $get('/toys/spinner/data.txt');
            $took = microtime(true) - $started;
            assertSame(ToyData::MAX_ITEMS + 1, substr_count($list, "\n"));
            assertSame(true, $took < 1.0, sprintf('the list for %d replies took %.2f s', ToyData::MAX_ITEMS, $took));
        });
    }

    private function withSite(callable $test): void
    {
        $base = sys_get_temp_dir() . '/toy-data-' . bin2hex(random_bytes(6));
        mkdir($base . '/public', 0700, true);
        $root = $base . '/repo';
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root) . ' && cd ' . escapeshellarg($root)
            . ' && git init -q && git config user.name T && git config user.email t@example.invalid && git add . && git -c commit.gpgsign=false commit -qm one');
        $database = $base . '/read.sqlite3';
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
        $settings = ['FORUM_TOY_PACKS' => __DIR__ . '/fixtures/toy_pack', 'FORUM_TOY_INSTALL_ROOT' => $base . '/installed', FeatureFlagRegistry::TOYS_ENABLED => 'true',
            FeatureFlagRegistry::TOY_DATA_ENABLED => 'true', FeatureFlagRegistry::APPROVED_MEMBERS_ONLY => 'false', 'FORUM_SITE_ID' => 'plain'];
        $previous = [];
        foreach ($settings as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        ActiveToyPacks::reset();
        SiteChosenThread::forget();
        $get = static function (string $path) use ($root, $database): string {
            SiteChosenThread::forget();
            ob_start();
            (new Application(dirname(__DIR__), $root, $database))->handle('GET', $path);
            return (string) ob_get_clean();
        };
        try {
            $test($root, $database, new LocalWriteService($root, $database, $base . '/public', new CanonicalRecordRepository($root), featureFlags: FeatureFlagEvaluator::forRepository($root)), $get);
        } finally {
            foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
            ActiveToyPacks::reset();
            SiteChosenThread::forget();
            exec('rm -rf ' . escapeshellarg($base));
        }
    }

    private function thread(LocalWriteService $service, string $subject, string $body): string
    {
        return (string) $service->createThread(['board_tags' => 'general', 'subject' => $subject, 'body' => $body, 'author_identity_id' => self::OPERATOR])['thread_id'];
    }

    private function reply(LocalWriteService $service, string $thread, string $body): string
    {
        return (string) $service->createReply(['thread_id' => $thread, 'parent_id' => $thread, 'body' => $body, 'author_identity_id' => self::OPERATOR])['post_id'];
    }

    private function commitLabel(string $root, string $database, string $threadId, string $author, string $createdAt): void
    {
        $id = 'thread-label-' . preg_replace('/\D/', '', $createdAt) . '-' . bin2hex(random_bytes(4));
        file_put_contents($root . '/records/thread-labels/' . $id . '.txt', "Record-ID: {$id}\nCreated-At: {$createdAt}\nThread-ID: {$threadId}\nOperation: add\nLabels: toy-data-spinner\nAuthor-Identity-ID: {$author}\n\n");
        exec('cd ' . escapeshellarg($root) . ' && git add . && git -c commit.gpgsign=false commit -qm label');
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
    }
}
