<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\PostAuthorRecordParser;
use ForumRewrite\Security\GpgHomeCleaner;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\PostAuthorDirective;
use ForumRewrite\Write\LocalWriteService;

/**
 * guest_post_author: an operator's signed `author: username` reply moves a guest or
 * unsigned post onto that approved account (docs/plans/guest_post_author/).
 */
final class PostAuthorDirectiveTest
{
    private const FIXTURE_OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
    private const FLAG_ON = "Schema: site-feature-flags-v1\n\nFORUM_POST_AUTHOR_DIRECTIVE_ENABLED: true\n";

    public function testExtractFollowsTitleLineRules(): void
    {
        assertSame('alice', PostAuthorDirective::extract("Moving this.\nauthor: alice\nthanks"));
        assertSame('Alice', PostAuthorDirective::extract("AUTHOR:   @Alice  "));
        assertSame('first', PostAuthorDirective::extract("author: first\nauthor: second"));
        assertSame('real', PostAuthorDirective::extract("> author: quoted\n author: real"));
        assertNullValue(PostAuthorDirective::extract("> author: quoted only"));
        assertNullValue(PostAuthorDirective::extract("author:   \nbody"));
        assertNullValue(PostAuthorDirective::extract("author: two words"));
        assertNullValue(PostAuthorDirective::extract("the author: of this"));
        assertNullValue(PostAuthorDirective::extract("coauthor: nope"));
    }

    public function testOperatorReplyMovesGuestPostAndRebuildAgrees(): void
    {
        [$repositoryRoot, $databasePath, $artifactRoot, $application, $operator] = $this->environmentWithOperator();
        $service = $this->service($repositoryRoot, $databasePath, $artifactRoot);
        $username = $this->username($databasePath, self::FIXTURE_OPERATOR);
        $before = $this->profileCounts($databasePath, self::FIXTURE_OPERATOR);
        $threadId = (string) $service->createThread(['board_tags' => 'general', 'subject' => 'Guest thread', 'body' => 'Posted as guest by mistake.'])['post_id'];
        assertSame('guest', $this->postRow($databasePath, $threadId)['author_label']);

        $reply = $this->finalizePrepared($application, $operator['home'], $operator['identity_id'],
            '/api/prepare_reply?thread_id=' . rawurlencode($threadId) . '&parent_id=' . rawurlencode($threadId)
            . '&body=' . rawurlencode("Moving this to its owner.\nauthor: " . $username) . '&author_identity_id=' . rawurlencode($operator['identity_id']));

        $record = $this->singleRecord($repositoryRoot);
        assertSame($threadId, $record->targetPostId);
        assertSame(self::FIXTURE_OPERATOR, $record->assignedIdentityId);
        assertSame($username, $record->assignedUsername);
        assertSame($operator['identity_id'], $record->authorIdentityId);
        assertSame((string) $reply['post_id'], $record->sourcePostId);
        assertSame(hash('sha256', (string) $reply['canonical_record']), $record->sourcePostSha256);
        $committed = trim($this->runCommand($repositoryRoot, 'git show --name-only --format= HEAD'));
        assertTrue(str_contains($committed, 'records/post-authors/' . $record->recordId . '.txt'));
        assertTrue(str_contains($committed, (string) $reply['record_path']));

        $expected = ['author_identity_id' => self::FIXTURE_OPERATOR, 'author_label' => $username, 'attribution_verified' => 1];
        assertSame($expected, array_intersect_key($this->postRow($databasePath, $threadId), $expected));
        $after = $this->profileCounts($databasePath, self::FIXTURE_OPERATOR);
        assertSame($before['post_count'] + 1, $after['post_count']);
        assertSame($before['thread_count'] + 1, $after['thread_count']);
        assertSame($before['verified_post_count'] + 1, $after['verified_post_count']);
        $original = (string) file_get_contents($repositoryRoot . '/' . $this->postPath($repositoryRoot, $threadId));
        assertFalse(str_contains($original, 'Author-Identity-ID'));

        $this->rebuild($application, $databasePath);
        assertSame($expected, array_intersect_key($this->postRow($databasePath, $threadId), $expected));
        assertSame($after, $this->profileCounts($databasePath, self::FIXTURE_OPERATOR));
    }

    public function testNewerMoveWinsAndRemovingItsReplyMovesBack(): void
    {
        [$repositoryRoot, $databasePath, $artifactRoot, $application, $operator] = $this->environmentWithOperator();
        $service = $this->service($repositoryRoot, $databasePath, $artifactRoot);
        $username = $this->username($databasePath, self::FIXTURE_OPERATOR);
        $threadId = (string) $service->createThread(['board_tags' => 'general', 'subject' => 'Guest thread', 'body' => 'Guest body.'])['post_id'];
        $replyId = (string) $service->createReply(['thread_id' => $threadId, 'parent_id' => $threadId, 'body' => 'A guest reply.'])['post_id'];

        $first = $this->finalizePrepared($application, $operator['home'], $operator['identity_id'], $this->replyRoute($threadId, $replyId, 'author: ' . $username, $operator['identity_id']));
        sleep(1);
        $second = $this->finalizePrepared($application, $operator['home'], $operator['identity_id'], $this->replyRoute($threadId, $replyId, 'author: mover', $operator['identity_id']));

        // The second move goes off an account, which has no targeted update: the write leaves it
        // to the worker (write_path Stage 3), which builds again.
        assertSame(\ForumRewrite\ReadModel\PendingWriteUpdate::REASON, (new \ForumRewrite\ReadModel\ReadModelStaleMarker($databasePath))->read()['reason'] ?? null);
        (new \ForumRewrite\TaskQueue\ReadModelRebuildTaskHandler($repositoryRoot, $databasePath))(0);
        assertSame($operator['identity_id'], $this->postRow($databasePath, $replyId)['author_identity_id']);
        assertSame('mover', $this->postRow($databasePath, $replyId)['author_label']);

        $this->runCommand($repositoryRoot, 'git rm -q ' . escapeshellarg((string) $second['record_path']) . ' ' . escapeshellarg((string) $second['record_path'] . '.asc'));
        $this->runCommand($repositoryRoot, 'git -c commit.gpgsign=false commit -q -m "Remove second move"');
        $this->rebuild($application, $databasePath);
        assertSame(self::FIXTURE_OPERATOR, $this->postRow($databasePath, $replyId)['author_identity_id']);

        $this->runCommand($repositoryRoot, 'git rm -q ' . escapeshellarg((string) $first['record_path']) . ' ' . escapeshellarg((string) $first['record_path'] . '.asc'));
        $this->runCommand($repositoryRoot, 'git -c commit.gpgsign=false commit -q -m "Remove first move"');
        $this->rebuild($application, $databasePath);
        $row = $this->postRow($databasePath, $replyId);
        assertNullValue($row['author_identity_id']);
        assertSame('guest', $row['author_label']);
    }

    public function testNonOperatorSignedTargetUnknownNameAndUnsignedWriteNothing(): void
    {
        [$repositoryRoot, $databasePath, $artifactRoot, $application, $operator] = $this->environmentWithOperator();
        $service = $this->service($repositoryRoot, $databasePath, $artifactRoot);
        $username = $this->username($databasePath, self::FIXTURE_OPERATOR);
        $threadId = (string) $service->createThread(['board_tags' => 'general', 'subject' => 'Guest thread', 'body' => 'Guest body.'])['post_id'];

        $stranger = $this->linkKey($application, 'stranger');
        $this->finalizePrepared($application, $stranger['home'], $stranger['identity_id'], $this->replyRoute($threadId, $threadId, 'author: ' . $username, $stranger['identity_id']));
        $this->finalizePrepared($application, $operator['home'], $operator['identity_id'], $this->replyRoute($threadId, $threadId, 'author: nobody-has-this-name', $operator['identity_id']));
        $signed = $this->finalizePrepared($application, $stranger['home'], $stranger['identity_id'], $this->replyRoute($threadId, $threadId, 'A signed reply.', $stranger['identity_id']));
        $this->finalizePrepared($application, $operator['home'], $operator['identity_id'], $this->replyRoute($threadId, (string) $signed['post_id'], 'author: ' . $username, $operator['identity_id']));
        $service->createReply(['thread_id' => $threadId, 'parent_id' => $threadId, 'body' => 'author: ' . $username, 'author_identity_id' => $operator['identity_id']]);

        assertSame([], $this->recordPaths($repositoryRoot));
        assertNullValue($this->postRow($databasePath, $threadId)['author_identity_id']);
    }

    public function testFlagOffByDefaultLeavesTheLineAsText(): void
    {
        [$repositoryRoot, $databasePath, $artifactRoot, $application, $operator] = $this->environmentWithOperator(null);
        $service = $this->service($repositoryRoot, $databasePath, $artifactRoot);
        $username = $this->username($databasePath, self::FIXTURE_OPERATOR);
        $threadId = (string) $service->createThread(['board_tags' => 'general', 'subject' => 'Guest thread', 'body' => 'Guest body.'])['post_id'];

        $this->finalizePrepared($application, $operator['home'], $operator['identity_id'], $this->replyRoute($threadId, $threadId, 'author: ' . $username, $operator['identity_id']));

        assertSame([], $this->recordPaths($repositoryRoot));
        assertNullValue($this->postRow($databasePath, $threadId)['author_identity_id']);
    }

    public function testParserRejectsMalformedRecords(): void
    {
        $valid = "Record-ID: post-author-20261220T220000Z-ab12cd34\nCreated-At: 2026-12-20T22:00:00Z\nTarget-Post-ID: thread-1\n"
            . "Assigned-Identity-ID: " . self::FIXTURE_OPERATOR . "\nAssigned-Username: alice\nAuthor-Identity-ID: " . self::FIXTURE_OPERATOR . "\n"
            . "Source-Post-ID: reply-1\nSource-Post-SHA256: " . str_repeat('a', 64) . "\n\n";
        assertSame('thread-1', (new PostAuthorRecordParser())->parse($valid)->targetPostId);
        foreach (['Assigned-Identity-ID: ' . self::FIXTURE_OPERATOR => 'Assigned-Identity-ID: alice', 'Source-Post-SHA256: ' . str_repeat('a', 64) => 'Source-Post-SHA256: nope', "Target-Post-ID: thread-1\n" => ''] as $from => $to) {
            $threw = false;
            try {
                (new PostAuthorRecordParser())->parse(str_replace($from, $to, $valid));
            } catch (\ForumRewrite\Canonical\CanonicalRecordParseException) {
                $threw = true;
            }
            assertTrue($threw);
        }
    }

    /**
     * A temp site with the flag on and a fresh key "mover" that is an operator (an approval seed),
     * committed and built.
     *
     * @return array{string,string,string,Application,array{home:string,identity_id:string}}
     */
    private function environmentWithOperator(?string $featureFlags = self::FLAG_ON): array
    {
        [$repositoryRoot, $databasePath, $artifactRoot, $application] = $this->createTempEnvironment($featureFlags);
        $operator = $this->linkKey($application, 'mover');
        $fingerprint = substr($operator['identity_id'], strlen('openpgp:'));
        file_put_contents($repositoryRoot . '/records/approval-seeds/openpgp-' . $fingerprint . '.txt',
            'Approved-Identity-ID: ' . $operator['identity_id'] . "\nSeed-Reason: test operator\n\nTest operator.\n");
        $this->runCommand($repositoryRoot, 'git add -A && git -c commit.gpgsign=false commit -q -m "Seed test operator"');
        $this->rebuild($application, $databasePath);

        return [$repositoryRoot, $databasePath, $artifactRoot, $application, $operator];
    }

    /** @return array{home:string,identity_id:string} */
    private function linkKey(Application $application, string $username): array
    {
        $key = $this->createSigningKey($username);
        $_POST = ['public_key' => $key['public_key']];
        $identityId = $this->extractValue($this->renderMethod($application, 'POST', '/api/link_identity'), 'identity_id');
        $_POST = [];

        return ['home' => $key['home'], 'identity_id' => $identityId];
    }

    private function replyRoute(string $threadId, string $parentId, string $body, string $identityId): string
    {
        return '/api/prepare_reply?thread_id=' . rawurlencode($threadId) . '&parent_id=' . rawurlencode($parentId)
            . '&body=' . rawurlencode($body) . '&author_identity_id=' . rawurlencode($identityId);
    }

    private function rebuild(Application $application, string $databasePath): void
    {
        foreach (glob($databasePath . '*') ?: [] as $path) {
            @unlink($path);
        }
        $this->renderMethod($application, 'GET', '/');
    }

    /** @return array<string, mixed> */
    private function postRow(string $databasePath, string $postId): array
    {
        $pdo = new PDO('sqlite:' . $databasePath);
        $stmt = $pdo->prepare('SELECT author_identity_id, author_label, attribution_verified FROM posts WHERE post_id = :id');
        $stmt->execute(['id' => $postId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        assertTrue(is_array($row));
        $row['attribution_verified'] = (int) $row['attribution_verified'];

        return $row;
    }

    /** @return array<string, int> */
    private function profileCounts(string $databasePath, string $identityId): array
    {
        $pdo = new PDO('sqlite:' . $databasePath);
        $stmt = $pdo->prepare('SELECT post_count, thread_count, verified_post_count FROM profiles WHERE identity_id = :id');
        $stmt->execute(['id' => $identityId]);

        return array_map('intval', (array) $stmt->fetch(PDO::FETCH_ASSOC));
    }

    private function username(string $databasePath, string $identityId): string
    {
        $pdo = new PDO('sqlite:' . $databasePath);
        $stmt = $pdo->prepare('SELECT username FROM profiles WHERE identity_id = :id');
        $stmt->execute(['id' => $identityId]);

        return (string) $stmt->fetchColumn();
    }

    private function singleRecord(string $repositoryRoot): \ForumRewrite\Canonical\PostAuthorRecord
    {
        $paths = $this->recordPaths($repositoryRoot);
        assertSame(1, count($paths));

        return (new PostAuthorRecordParser())->parse((string) file_get_contents($paths[0]));
    }

    /** @return list<string> */
    private function recordPaths(string $repositoryRoot): array
    {
        return glob($repositoryRoot . '/records/post-authors/*.txt') ?: [];
    }

    /**
     * @return array<string, mixed> prepared payload plus finalize status
     */
    private function finalizePrepared(Application $application, string $home, string $identityId, string $prepareRoute): array
    {
        $prepared = json_decode($this->renderMethod($application, 'POST', $prepareRoute), true, 512, JSON_THROW_ON_ERROR);
        $_POST = [
            'prepare_token' => $prepared['prepare_token'],
            'post_id' => $prepared['post_id'],
            'record_path' => $prepared['record_path'],
            'author_identity_id' => $identityId,
            'canonical_record' => $prepared['canonical_record'],
            'detached_signature' => $this->signCanonicalRecord($home, $prepared['canonical_record']),
        ];
        $finalized = json_decode($this->renderMethod($application, 'POST', '/api/create_prepared_post'), true, 512, JSON_THROW_ON_ERROR);
        $_POST = [];
        assertSame('ok', $finalized['status']);

        return $prepared;
    }

    private function service(string $repositoryRoot, string $databasePath, string $artifactRoot): LocalWriteService
    {
        return new LocalWriteService($repositoryRoot, $databasePath, $artifactRoot, new CanonicalRecordRepository($repositoryRoot), featureFlags: FeatureFlagEvaluator::forRepository($repositoryRoot));
    }



    private function postPath(string $repositoryRoot, string $postId): string
    {
        foreach (\ForumRewrite\Canonical\CanonicalPathResolver::postCandidates($postId) as $candidate) {
            if (is_file($repositoryRoot . '/' . $candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException('Post file not found for ' . $postId);
    }

    /**
     * @return array{string,string,string,Application} repository, database, artifacts, application with a built read model
     */
    private function createTempEnvironment(?string $featureFlagsRecord = null): array
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-post-author-repo-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        if ($featureFlagsRecord !== null) {
            file_put_contents($repositoryRoot . '/records/instance/feature-flags.txt', $featureFlagsRecord);
        }
        $databasePath = sys_get_temp_dir() . '/forum-rewrite-post-author-db-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $artifactRoot = sys_get_temp_dir() . '/forum-rewrite-post-author-public-' . bin2hex(random_bytes(6));
        mkdir($artifactRoot, 0777, true);
        $this->initializeGitRepository($repositoryRoot);
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        $this->renderMethod($application, 'GET', '/');

        return [$repositoryRoot, $databasePath, $artifactRoot, $application];
    }

    private function initializeGitRepository(string $repositoryRoot): void
    {
        $this->runCommand($repositoryRoot, 'git init');
        $this->runCommand($repositoryRoot, 'git config user.name "Forum Rewrite"');
        $this->runCommand($repositoryRoot, 'git config user.email "forum-rewrite@example.invalid"');
        $this->runCommand($repositoryRoot, 'git add .');
        $this->runCommand($repositoryRoot, 'git -c commit.gpgsign=false commit -m "Initialize test repository"');
    }

    /**
     * @return array{home:string,public_key:string}
     */
    private function createSigningKey(string $username): array
    {
        $home = sys_get_temp_dir() . '/forum-rewrite-post-author-gpg-' . bin2hex(random_bytes(6));
        mkdir($home, 0700, true);
        $homedir = escapeshellarg($home);
        $this->runCommand($home, 'gpg --batch --no-tty --pinentry-mode loopback --passphrase "" --homedir ' . $homedir . ' --quick-generate-key ' . escapeshellarg($username) . ' ed25519 sign 0');
        register_shutdown_function(static function () use ($home): void {
            GpgHomeCleaner::dispose($home);
        });

        return ['home' => $home, 'public_key' => trim($this->runCommand($home, 'gpg --batch --no-tty --homedir ' . $homedir . ' --armor --export')) . "\n"];
    }

    private function signCanonicalRecord(string $home, string $canonicalRecord): string
    {
        $recordPath = $home . '/record.txt';
        @unlink($recordPath . '.asc');
        file_put_contents($recordPath, $canonicalRecord);
        $this->runCommand($home, 'gpg --batch --no-tty --pinentry-mode loopback --passphrase "" --homedir ' . escapeshellarg($home) . ' --armor --detach-sign --output ' . escapeshellarg($recordPath . '.asc') . ' ' . escapeshellarg($recordPath));

        return (string) file_get_contents($recordPath . '.asc');
    }

    private function extractValue(string $response, string $key): string
    {
        $decoded = json_decode($response, true);
        if (is_array($decoded) && isset($decoded[$key])) {
            return (string) $decoded[$key];
        }
        foreach (explode("\n", trim($response)) as $line) {
            if (str_starts_with($line, $key . '=')) {
                return substr($line, strlen($key) + 1);
            }
        }
        throw new RuntimeException('Missing ' . $key . ' in response: ' . substr($response, 0, 300));
    }

    private function renderMethod(Application $application, string $method, string $path): string
    {
        ob_start();
        $application->handle($method, $path);
        return (string) ob_get_clean();
    }

    private function runCommand(string $workdir, string $command): string
    {
        $output = [];
        $exitCode = 0;
        exec('cd ' . escapeshellarg($workdir) . ' && ' . $command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Command failed: ' . $command . "\n" . implode("\n", $output));
        }

        return implode("\n", $output);
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $targetPath = $destination . '/' . $iterator->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0777, true);
                }
                continue;
            }
            copy($item->getPathname(), $targetPath);
        }
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('Failed asserting that values are identical. Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

if (!function_exists('assertTrue')) {
    function assertTrue(bool $condition): void
    {
        if (!$condition) {
            throw new RuntimeException('Failed asserting that condition is true.');
        }
    }
}

if (!function_exists('assertFalse')) {
    function assertFalse(bool $condition): void
    {
        if ($condition) {
            throw new RuntimeException('Failed asserting that condition is false.');
        }
    }
}

if (!function_exists('assertNullValue')) {
    function assertNullValue(mixed $value): void
    {
        if ($value !== null) {
            throw new RuntimeException('Failed asserting that value is null: ' . var_export($value, true));
        }
    }
}
