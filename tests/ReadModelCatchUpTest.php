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

    public function testLabelsSubjectsFormatsAndReactionsMatchAFreshBuild(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $this->commitPost($root, 'thread-20260602000001-aaaa0001', null, 'A new thread');
            $this->rebuild($root, $live);
            $candidate = $this->candidateAtHead($root, $live);
            $this->commitRecord($root, 'thread-labels/thread-label-20260602000010-bbbb0010', "Thread-ID: thread-20260602000001-aaaa0001\nOperation: add\nLabels: upvote catchup\nAuthor-Identity-ID: " . self::AUTHOR . "\n");
            $this->commitRecord($root, 'thread-labels/thread-label-20260602000011-bbbb0011', "Thread-ID: root-001\nOperation: add\nLabels: pinned\nAuthor-Identity-ID: " . self::AUTHOR . "\n");
            $this->commitRecord($root, 'thread-subjects/thread-subject-20260602000012-bbbb0012', "Thread-ID: root-001\nOperation: set\nSubject: Caught up\n");
            $this->commitRecord($root, 'post-formats/post-format-reply-001-20260602000013-bbbb0013', "Post-ID: reply-001\nBody-Format: markdown\nActor-Identity-ID: " . self::AUTHOR . "\n");
            $this->commitRecord($root, 'post-reactions/post-reaction-20260602000014-bbbb0014', "Post-ID: reply-001\nOperation: add\nTags: like\nAuthor-Identity-ID: " . self::AUTHOR . "\n");
            $this->commitRecord($root, 'post-reactions/post-reaction-20260602000015-bbbb0015', "Post-ID: thread-20260602000001-aaaa0001\nOperation: add\nTags: like\nAuthor-Identity-ID: " . self::AUTHOR . "\n");

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, 6, ''], [$result->caughtUp, $result->commits, $result->reason]);
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    public function testADeletedLabelAndReactionMatchAFreshBuild(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $this->commitRecord($root, 'thread-labels/thread-label-20260602000010-bbbb0010', "Thread-ID: root-001\nOperation: add\nLabels: upvote\nAuthor-Identity-ID: " . self::AUTHOR . "\n");
            $this->commitRecord($root, 'post-reactions/post-reaction-20260602000014-bbbb0014', "Post-ID: reply-001\nOperation: add\nTags: like\nAuthor-Identity-ID: " . self::AUTHOR . "\n");
            $this->rebuild($root, $live);
            $candidate = $this->candidateAtHead($root, $live);
            LabelRemoval::git($root, ['rm', '-q', 'records/thread-labels/thread-label-20260602000010-bbbb0010.txt', 'records/post-reactions/post-reaction-20260602000014-bbbb0014.txt']);
            LabelRemoval::git($root, ['commit', '-qm', 'Remove a label and a like']);

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, ''], [$result->caughtUp, $result->reason]);
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    public function testApprovalSeedsTagsetsAndFlagsMatchAFreshBuild(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            file_put_contents($root . '/records/approval-seeds/openpgp-1111111111111111111111111111111111111111.txt', "Approved-Identity-ID: openpgp:1111111111111111111111111111111111111111\nSeed-Reason: catch-up test\n\nSeed.\n");
            LabelRemoval::git($root, ['add', 'records']);
            LabelRemoval::git($root, ['commit', '-qm', 'Seed']);
            $this->commitFlags($root, "FORUM_APPROVED_MEMBERS_ONLY: true\n", 'Set feature flag FORUM_APPROVED_MEMBERS_ONLY=true');
            $this->commitRecord($root, 'feature-flag-changes/feature-flag-change-20260602000020-cccc0020', "Flag-Key: FORUM_APPROVED_MEMBERS_ONLY\nValue: false\nOperator-Identity-ID: " . self::AUTHOR . "\n",
                [\ForumRewrite\Canonical\CanonicalPathResolver::featureFlags() => self::flags("FORUM_APPROVED_MEMBERS_ONLY: false\n")]);
            $this->commitFlags($root, "FORUM_APPROVED_MEMBERS_ONLY: true\nFORUM_AGENT_RESPONSES_ENABLED: true\n", 'Set feature flag FORUM_AGENT_RESPONSES_ENABLED=true');
            file_put_contents($root . '/' . \ForumRewrite\Canonical\CanonicalPathResolver::tagsets(), (string) file_get_contents(dirname(__DIR__) . '/resources/tagsets.txt'));
            LabelRemoval::git($root, ['add', 'records']);
            LabelRemoval::git($root, ['commit', '-qm', 'Site tagsets']);

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, 5, ''], [$result->caughtUp, $result->commits, $result->reason]);
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    /** Writes made through the real write service while a candidate waits, as on a live site. */
    public function testWritesThroughTheWriteServiceMatchAFreshBuild(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $this->rebuild($root, $live);
            $candidate = $this->candidateAtHead($root, $live);
            $service = new \ForumRewrite\Write\LocalWriteService($root, $live, dirname($live) . '/public', new CanonicalRecordRepository($root),
                featureFlags: \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator::forRepository($root));
            $thread = $service->createThread(['board_tags' => 'general', 'subject' => 'Written during the build', 'body' => 'A thread.']);
            $service->createReply(['thread_id' => $thread['thread_id'], 'parent_id' => $thread['thread_id'], 'body' => 'A reply.']);
            $linked = $service->linkIdentity(['public_key' => $this->publicKey('catch-up-member')]);
            $service->approveUser(['approver_identity_id' => self::AUTHOR, 'target_identity_id' => $linked['identity_id'],
                'target_profile_slug' => $linked['profile_slug'], 'thread_id' => $linked['bootstrap_thread_id'], 'parent_id' => $linked['bootstrap_post_id']]);

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([true, ''], [$result->caughtUp, $result->reason]);
            $this->assertMatchesAFreshBuild($root, $candidate);
        });
    }

    private function publicKey(string $username): string
    {
        $home = sys_get_temp_dir() . '/forum-rewrite-catch-up-gpg-' . bin2hex(random_bytes(6));
        mkdir($home, 0700, true);
        $gpg = 'gpg --batch --no-tty --homedir ' . escapeshellarg($home);
        exec($gpg . ' --pinentry-mode loopback --passphrase "" --quick-generate-key ' . escapeshellarg($username) . ' ed25519 sign 0 2>&1');
        exec($gpg . ' --armor --export 2>/dev/null', $lines);
        \ForumRewrite\Security\GpgHomeCleaner::dispose($home);

        return trim(implode("\n", $lines)) . "\n";
    }

    public function testKindsThatLiveWritesRebuildForFallBack(): void
    {
        $cases = [
            'profile name' => ['records/profile-names/profile-name-20260602000030-dddd0030.txt', "Record-ID: profile-name-20260602000030-dddd0030\n"],
            'attribution cutoff' => ['records/attribution-cutoffs/attribution-cutoff-20260602000031-dddd0031.txt', "Record-ID: attribution-cutoff-20260602000031-dddd0031\n"],
            'changed public key' => ['records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc', null],
        ];
        foreach ($cases as $name => [$path, $text]) {
            $this->withEnvironment(function (string $root, string $live) use ($name, $path, $text): void {
                $candidate = $this->candidateAtHead($root, $live);
                @mkdir(dirname($root . '/' . $path), 0777, true);
                $text === null ? file_put_contents($root . '/' . $path, "\n", FILE_APPEND) : file_put_contents($root . '/' . $path, $text);
                LabelRemoval::git($root, ['add', 'records']);
                LabelRemoval::git($root, ['commit', '-qm', $name]);

                $result = (new ReadModelCatchUp($root))->catchUp($candidate);

                assertSame([$name, false, true], [$name, $result->caughtUp, str_contains($result->reason, $path)], $result->reason);
            });
        }
    }

    public function testTurningOnVerifiedAttributionFallsBack(): void
    {
        $this->withEnvironment(function (string $root, string $live): void {
            $candidate = $this->candidateAtHead($root, $live);
            $this->commitFlags($root, "FORUM_VERIFIED_ATTRIBUTION: true\n", 'Set feature flag FORUM_VERIFIED_ATTRIBUTION=true');

            $result = (new ReadModelCatchUp($root))->catchUp($candidate);

            assertSame([false, true], [$result->caughtUp, str_contains($result->reason, 'verified-attribution')], $result->reason);
        });
    }

    /** @param array<string, string> $extra other files in the same commit */
    private function commitRecord(string $root, string $name, string $fields, array $extra = []): void
    {
        $id = basename($name);
        preg_match('/-(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})-[a-z0-9]+$/', $id, $m);
        $path = 'records/' . $name . '.txt';
        @mkdir(dirname($root . '/' . $path), 0777, true);
        file_put_contents($root . '/' . $path, "Record-ID: {$id}\nCreated-At: {$m[1]}-{$m[2]}-{$m[3]}T{$m[4]}:{$m[5]}:{$m[6]}Z\n{$fields}\n");
        foreach ($extra as $other => $text) {
            file_put_contents($root . '/' . $other, $text);
        }
        LabelRemoval::git($root, ['add', 'records']);
        LabelRemoval::git($root, ['commit', '-qm', 'Record ' . $id]);
    }

    private static function flags(string $values): string
    {
        return "Schema: site-feature-flags-v1\n\n" . $values;
    }

    private function commitFlags(string $root, string $values, string $message): void
    {
        file_put_contents($root . '/' . \ForumRewrite\Canonical\CanonicalPathResolver::featureFlags(), self::flags($values));
        LabelRemoval::git($root, ['add', 'records']);
        LabelRemoval::git($root, ['commit', '-qm', $message]);
    }

    private function assertMatchesAFreshBuild(string $root, string $candidate): void
    {
        $fresh = dirname($candidate) . '/fresh-' . bin2hex(random_bytes(4)) . '.sqlite3';
        $this->rebuild($root, $fresh);
        assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($fresh, true), ReadModelSnapshot::take($candidate, true)));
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
