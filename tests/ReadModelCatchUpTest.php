<?php

declare(strict_types=1);

require_once __DIR__ . '/Support/ReadModelSnapshot.php';

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\LabelRemoval;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCatchUp;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\Support\LocalRepositoryBootstrap;

/**
 * A read model built at an older HEAD, caught up to the current one, must equal a fresh build
 * table for table; anything the catch-up can't map falls back with a reason.
 */
final class ReadModelCatchUpTest
{
    private const AUTHOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    /**
     * Replies go on a new thread: the fixture's old posts have undated paths, which a fresh
     * build orders after dated ones. A live write differs from a fresh build there too.
     */
    public function testNewThreadsAndRepliesOverSeveralCommitsMatchAFreshBuild(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            $this->commitPost($root, 'thread-20260602000001-aaaa0001', null, 'A new thread');
            $this->commitPost($root, 'reply-20260602000002-aaaa0002', 'thread-20260602000001-aaaa0001', 'First reply');
            $this->commitPost($root, 'reply-20260602000003-aaaa0003', 'thread-20260602000001-aaaa0001', 'Second reply');

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, 3, ''], [$result->caughtUp, $result->commits, $result->reason]);
            assertSame(ReadModelMetadata::repositoryHead($root), ReadModelCatchUp::headOf($candidate));
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    public function testAnInterruptedCatchUpRunsAgainWithoutDuplicates(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            $start = ReadModelCatchUp::headOf($candidate);
            $this->commitPost($root, 'thread-20260602000001-aaaa0001', null, 'A new thread');
            $this->commitPost($root, 'reply-20260602000002-aaaa0002', 'thread-20260602000001-aaaa0001', 'A reply');
            (new ReadModelCatchUp($root))->catchUp($candidate);
            // As if killed before the HEAD moved: the next run sees the whole range again.
            $pdo = new PDO('sqlite:' . $candidate);
            $pdo->prepare("UPDATE metadata SET value = :head WHERE key = 'repository_head'")->execute(['head' => $start]);
            $pdo = null;

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, 2], [$result->caughtUp, $result->commits]);
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    public function testARemovedPostMatchesAFreshBuild(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $this->commitPost($root, 'reply-20260602000002-aaaa0002', 'root-001', 'A reply that stays');
            $this->rebuild($root, $live);
            $candidate = $this->candidateAtHead($root, $live);
            $result = \ForumRewrite\Write\SourceLabelRemoval::run($root, $live, 'reply-001', false, [], dirname($live) . '/public');
            assertSame('ok', $result['status']);

            $caught = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, ''], [$caught->caughtUp, $caught->reason]);
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    public function testNothingToDoWhenAlreadyCurrent(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            $result = (new ReadModelCatchUp($root))->catchUp($candidate);
            assertSame([true, 0], [$result->caughtUp, $result->commits]);
        });
    }

    public function testRewrittenHistoryFallsBack(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $this->commitPost($root, 'thread-20260602000001-aaaa0001', null, 'Soon rewritten');
            $candidate = $this->candidateAtHead($root, $live);
            LabelRemoval::git($root, ['reset', '-q', '--hard', 'HEAD~1']);
            $this->commitPost($root, 'thread-20260602000009-aaaa0009', null, 'Another history');

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame(false, $result->caughtUp);
            assertSame(true, str_contains($result->reason, 'history was rewritten'), $result->reason);
        });
    }

    public function testAnUnmappedFileFallsBackAndLeavesTheFileUntouched(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            $start = ReadModelCatchUp::headOf($candidate);
            $this->commitPost($root, 'thread-20260602000001-aaaa0001', null, 'A new thread');
            file_put_contents($root . '/records/unknown-family.txt', "Something new\n");
            LabelRemoval::git($root, ['add', '.']);
            LabelRemoval::git($root, ['commit', '-qm', 'Unknown file']);
            $lines = [];

            $result = (new ReadModelCatchUp($root, static function (string $line) use (&$lines): void { $lines[] = $line; }))->catchUp($candidate);

            assertSame(false, $result->caughtUp);
            assertSame(true, str_contains($result->reason, 'records/unknown-family.txt'), $result->reason);
            assertSame($start, ReadModelCatchUp::headOf($candidate));
            assertSame(true, in_array('Read model: catch-up falls back to building again: ' . $result->reason, $lines, true));
        });
    }

    public function testAChangedPostFileFallsBack(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            file_put_contents($root . '/records/posts/reply-001.txt', "\nEdited by hand.\n", FILE_APPEND);
            LabelRemoval::git($root, ['commit', '-qam', 'Edit a post']);

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame(false, $result->caughtUp);
            assertSame(true, str_contains($result->reason, 'records/posts/reply-001.txt'), $result->reason);
        });
    }

    private function assertMatchesAFreshBuild(string $root, string $candidate): void
    {
        $fresh = dirname($candidate) . '/fresh-' . bin2hex(random_bytes(4)) . '.sqlite3';
        $this->rebuild($root, $fresh);
        assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($fresh), ReadModelSnapshot::take($candidate)));
    }

    /** A copy of the live read model, as a candidate built at the current HEAD would be. */
    private function candidateAtHead(string $root, string $live): string
    {
        if (!is_file($live)) {
            $this->rebuild($root, $live);
        }
        $candidate = dirname($live) . '/candidate-' . bin2hex(random_bytes(4)) . '.sqlite3';
        copy($live, $candidate);

        return $candidate;
    }

    private function commitPost(string $root, string $postId, ?string $threadId, string $body): void
    {
        $created = preg_match('/-(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})-/', $postId, $m) === 1
            ? "{$m[1]}-{$m[2]}-{$m[3]}T{$m[4]}:{$m[5]}:{$m[6]}Z" : '2026-06-01T00:00:00Z';
        $path = \ForumRewrite\Canonical\CanonicalPathResolver::datedPost($postId, $created);
        @mkdir(dirname($root . '/' . $path), 0777, true);
        $headers = "Post-ID: {$postId}\nCreated-At: {$created}\nBoard-Tags: general\n";
        $headers .= $threadId === null ? "Subject: {$body}\n" : "Thread-ID: {$threadId}\nParent-ID: {$threadId}\n";
        file_put_contents($root . '/' . $path, $headers . 'Author-Identity-ID: ' . self::AUTHOR . "\n\n{$body}\n");
        LabelRemoval::git($root, ['add', 'records']);
        LabelRemoval::git($root, ['commit', '-qm', 'Post ' . $postId]);
    }

    private function rebuild(string $root, string $database): void
    {
        (new ReadModelBuilder($root, $database, new CanonicalRecordRepository($root)))->rebuild();
    }

    private function withEnvironment(\Closure $test): void
    {
        $project = sys_get_temp_dir() . '/forum-rewrite-catch-up-' . bin2hex(random_bytes(6));
        $fixture = $project . '/tests/fixtures/parity_minimal_v1';
        mkdir($fixture, 0777, true);
        exec('cp -R ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . '/. ' . escapeshellarg($fixture));
        LocalRepositoryBootstrap::initializeLocalRepository($project, $project . '/state/local_repository', $fixture);
        mkdir($project . '/state/cache/public', 0777, true);
        try {
            $test($project . '/state/local_repository', $project . '/state/cache/post_index.sqlite3');
        } finally {
            exec('rm -rf ' . escapeshellarg($project));
        }
    }
}
