<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\ReportThread;
use ForumRewrite\Support\SiteChosenThread;
use ForumRewrite\Support\SupportThread;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Write\LocalWriteService;

/** The agent trouble-report thread: an operator's #agent-reports tag, else the profile's reportThread. */
final class ReportThreadTest
{
    /** The fixture's committed root-approved operator. */
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testOperatorTagWinsOverProfileAndNewestOperatorTagWins(): void
    {
        [$root, $database, $service] = $this->environment();
        $first = $this->thread($service, 'Agent trouble', 'Reports go here.');
        $second = $this->thread($service, 'Agent trouble, again', 'Reports go here now.');
        $resolve = static fn (): ?string => ReportThread::resolve($root, $database);

        $this->withProfile(null, function () use ($resolve): void {
            reportThreadAssertSame(null, $resolve());
        });
        $this->withProfile('thread-from-profile', function () use ($root, $database, $service, $resolve, $first, $second): void {
            reportThreadAssertSame('thread-from-profile', $resolve());
            // The web UI way: an operator's reply that is only the tag.
            $this->reply($service, $first, '#agent-reports');
            SiteChosenThread::forget();
            reportThreadAssertSame($first, $resolve());
            // A newer tag from someone who isn't an operator changes nothing.
            $this->commitLabel($root, $database, $second, 'openpgp:' . str_repeat('ab', 20), '2099-01-01T00:00:00Z');
            reportThreadAssertSame($first, $resolve());
            // A newer operator tag on another thread wins.
            $this->commitLabel($root, $database, $second, self::OPERATOR, '2099-01-02T00:00:00Z');
            reportThreadAssertSame($second, $resolve());
        });
    }

    public function testSupportWallTagDoesNotChooseTheReportThread(): void
    {
        [$root, $database, $service] = $this->environment();
        $wall = $this->thread($service, 'Support', "goal: 5 squares");
        $this->reply($service, $wall, '#support-wall');
        $this->withProfile(null, function () use ($root, $database, $wall): void {
            reportThreadAssertSame(null, ReportThread::resolve($root, $database));
            reportThreadAssertSame($wall, SupportThread::resolve($root, $database));
        });
    }

    public function testApiAndLlmsTxtNameTheThreadOrSayNone(): void
    {
        [$root, $database, $service] = $this->environment();
        $app = fn (): \ForumRewrite\Application => new \ForumRewrite\Application(dirname(__DIR__), $root, $database);
        $this->withProfile(null, function () use ($app): void {
            reportThreadAssertSame("Report-Thread: none\n", $this->render($app(), '/api/report_thread'));
            reportThreadAssertContains('This instance names no report thread', $this->render($app(), '/llms.txt'));
        });
        $thread = $this->thread($service, 'Agent trouble', 'Reports go here.');
        $this->reply($service, $thread, '#agent-reports');
        $this->withProfile(null, function () use ($app, $thread): void {
            reportThreadAssertSame('Report-Thread: ' . $thread . "\n", $this->render($app(), '/api/report_thread'));
            reportThreadAssertContains("Reply in this instance's report thread, /threads/" . $thread, $this->render($app(), '/llms.txt'));
            reportThreadAssertContains('GET /api/report_thread [public, text]', $this->render($app(), '/api/'));
        });
    }

    public function testZenmemesProfileNamesTheAgentAccessibilityThread(): void
    {
        $profiles = SiteProfileRegistry::all();
        reportThreadAssertSame('thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e', $profiles['zenmemes']['reportThread'] ?? null);
        reportThreadAssertSame(null, $profiles['mitrapclub']['reportThread'] ?? null);
    }

    private function withProfile(?string $reportThread, callable $test): void
    {
        $profiles = SiteProfileRegistry::all();
        foreach ($profiles as $siteId => $profile) {
            $profiles[$siteId]['reportThread'] = $reportThread;
        }
        SiteProfileRegistry::setProfilesForTesting($profiles);
        SiteChosenThread::forget();
        try {
            $test();
        } finally {
            SiteProfileRegistry::setProfilesForTesting(null);
            SiteChosenThread::forget();
        }
    }

    private function commitLabel(string $root, string $database, string $threadId, string $author, string $createdAt): void
    {
        $id = 'thread-label-' . preg_replace('/\D/', '', $createdAt) . '-' . bin2hex(random_bytes(4));
        file_put_contents($root . '/records/thread-labels/' . $id . '.txt', "Record-ID: {$id}\nCreated-At: {$createdAt}\nThread-ID: {$threadId}\nOperation: add\nLabels: agent-reports\nAuthor-Identity-ID: {$author}\nReason: report thread test\n\n");
        $this->run($root, 'git add . && git -c commit.gpgsign=false commit -q -m label');
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
        SiteChosenThread::forget();
    }

    /** @return array{0: string, 1: string, 2: LocalWriteService} */
    private function environment(): array
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-report-thread-repo-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);
        $this->run(__DIR__, 'cp -R fixtures/parity_minimal_v1/. ' . escapeshellarg($root));
        foreach (['git init -q', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"', 'git add .', 'git -c commit.gpgsign=false commit -q -m init'] as $command) {
            $this->run($root, $command);
        }
        $databaseDirectory = sys_get_temp_dir() . '/forum-rewrite-report-thread-db-' . bin2hex(random_bytes(6));
        mkdir($databaseDirectory, 0777, true);
        $database = $databaseDirectory . '/read-model.sqlite3';
        $artifacts = sys_get_temp_dir() . '/forum-rewrite-report-thread-public-' . bin2hex(random_bytes(6));
        mkdir($artifacts, 0777, true);
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
        $service = new LocalWriteService($root, $database, $artifacts, new CanonicalRecordRepository($root), featureFlags: FeatureFlagEvaluator::forRepository($root));

        return [$root, $database, $service];
    }

    private function thread(LocalWriteService $service, string $subject, string $body): string
    {
        return (string) $service->createThread(['board_tags' => 'general', 'subject' => $subject, 'body' => $body, 'author_identity_id' => self::OPERATOR])['thread_id'];
    }

    private function reply(LocalWriteService $service, string $threadId, string $body): string
    {
        return (string) $service->createReply(['thread_id' => $threadId, 'parent_id' => $threadId, 'body' => $body, 'author_identity_id' => self::OPERATOR])['post_id'];
    }

    private function render(\ForumRewrite\Application $application, string $path): string
    {
        ob_start();
        $application->handle('GET', $path);

        return (string) ob_get_clean();
    }

    private function run(string $directory, string $command): void
    {
        exec('cd ' . escapeshellarg($directory) . ' && ' . $command . ' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Command failed: ' . $command . "\n" . implode("\n", $output));
        }
        }

    function reportThreadAssertContains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output contains: ' . $needle);
        }
    }
}

if (!function_exists('reportThreadAssertSame')) {
    function reportThreadAssertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('Failed asserting identical values. Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    function reportThreadAssertContains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output contains: ' . $needle);
        }
    }
}
