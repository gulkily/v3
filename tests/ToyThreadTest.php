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
use ForumRewrite\Support\ToyThread;
use ForumRewrite\Write\LocalWriteService;

/** A toy's thread is chosen by an operator's tag, and the Toys page leads to it. */
final class ToyThreadTest
{
    /** The fixture's committed root-approved operator. */
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testAnOperatorsTagChoosesTheThreadForThatToyOnly(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service): void {
            $resolve = static function (string $slug) use ($root, $database): ?string {
                SiteChosenThread::forget();
                return ToyThread::resolve($root, $database, $slug);
            };
            $first = $this->thread($service, 'Spinner', 'What would you like?');
            assertSame(null, $resolve('spinner'));

            // Someone who isn't an operator changes nothing.
            $this->commitLabel($root, $database, $first, 'openpgp:' . str_repeat('ab', 20), '2099-01-01T00:00:00Z');
            assertSame(null, $resolve('spinner'));

            // A thread started from "Start its thread": the tag is in its opening post.
            $second = $this->thread($service, 'Spinner', "More of these.\n\n#toy-spinner");
            assertSame($second, $resolve('spinner'));
            assertSame(null, $resolve('probe'));

            // A newer operator tag wins.
            $this->commitLabel($root, $database, $first, self::OPERATOR, '2099-01-02T00:00:00Z');
            assertSame($first, $resolve('spinner'));
        });
    }

    public function testTheToysPageLeadsToTheThreadOrLetsAnOperatorStartOne(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service): void {
            $get = static function (string $path) use ($root, $database): string {
                SiteChosenThread::forget();
                ob_start();
                (new Application(dirname(__DIR__), $root, $database))->handle('GET', $path);
                return (string) ob_get_clean();
            };
            $page = $get('/toys/');
            assertSame(2, substr_count($page, 'class="toy-discuss toy-start"'));
            assertStringContains('href="/compose/thread?subject=Spinner&amp;body=%23toy-spinner"', $page);

            $thread = $this->thread($service, 'Spinner', '#toy-spinner');
            assertStringContains('<a href="/threads/' . $thread . '" aria-label="Discuss Spinner">Discuss</a>', $get('/toys/'));
            $service->createReply(['thread_id' => $thread, 'parent_id' => $thread, 'body' => 'Faster!', 'author_identity_id' => self::OPERATOR]);
            $page = $get('/toys/');
            assertStringContains('>Discuss (1)</a>', $page);
            assertSame(1, substr_count($page, 'class="toy-discuss toy-start"'));
        });
    }

    public function testTheWritePanelOffersAScreenshotOnlyWhereImagesAreOn(): void
    {
        $this->withSite(function (string $root, string $database, LocalWriteService $service): void {
            $get = static function () use ($root, $database): string {
                SiteChosenThread::forget();
                ob_start();
                (new Application(dirname(__DIR__), $root, $database))->handle('GET', '/toys/spinner/');
                return (string) ob_get_clean();
            };
            $this->thread($service, 'Spinner', '#toy-spinner');
            $before = getenv(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED);
            try {
                putenv(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED . '=false');
                $page = $get();
                assertStringContains('data-toy-panel', $page);
                assertSame(false, str_contains($page, 'compose-picture'));
                assertSame(false, str_contains($page, 'name="image"'));

                // On: the box is in the page, hidden until the toy and the reader both qualify (toys.js),
                // with the composer's image fields for the preview, and still no ··· menu or Attach image.
                putenv(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED . '=true');
                $page = $get();
                assertStringContains('<label class="compose-picture" data-role="compose-picture" hidden><input type="checkbox" data-role="compose-picture-box"> Attach screenshot</label>', $page);
                assertSame(1, substr_count($page, 'name="image"'));
                assertSame(true, strpos($page, 'data-role="compose-picture"') < strpos($page, 'class="image-upload-preview"'));
                assertSame(false, str_contains($page, 'image-upload-choose'));
                assertSame(false, str_contains($page, 'compose-action-menu'));
            } finally {
                putenv($before === false ? FeatureFlagRegistry::IMAGE_CONTENT_ENABLED : FeatureFlagRegistry::IMAGE_CONTENT_ENABLED . '=' . $before);
            }
        });
    }

    private function withSite(callable $test): void
    {
        $base = sys_get_temp_dir() . '/toy-thread-' . bin2hex(random_bytes(6));
        mkdir($base . '/public', 0700, true);
        $root = $base . '/repo';
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root) . ' && cd ' . escapeshellarg($root)
            . ' && git init -q && git config user.name T && git config user.email t@example.invalid && git add . && git -c commit.gpgsign=false commit -qm one');
        $database = $base . '/read.sqlite3';
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
        $settings = ['FORUM_TOY_PACKS' => __DIR__ . '/fixtures/toy_pack', 'FORUM_TOY_INSTALL_ROOT' => $base . '/installed', FeatureFlagRegistry::TOYS_ENABLED => 'true', 'FORUM_SITE_ID' => 'plain'];
        $previous = [];
        foreach ($settings as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        ActiveToyPacks::reset();
        SiteChosenThread::forget();
        try {
            $test($root, $database, new LocalWriteService($root, $database, $base . '/public', new CanonicalRecordRepository($root), featureFlags: FeatureFlagEvaluator::forRepository($root)));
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

    private function commitLabel(string $root, string $database, string $threadId, string $author, string $createdAt): void
    {
        $id = 'thread-label-' . preg_replace('/\D/', '', $createdAt) . '-' . bin2hex(random_bytes(4));
        file_put_contents($root . '/records/thread-labels/' . $id . '.txt', "Record-ID: {$id}\nCreated-At: {$createdAt}\nThread-ID: {$threadId}\nOperation: add\nLabels: toy-spinner\nAuthor-Identity-ID: {$author}\n\n");
        exec('cd ' . escapeshellarg($root) . ' && git add . && git -c commit.gpgsign=false commit -qm label');
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
    }
}
