<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/RebuildHistoryFixture.php';

use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\PostRecordParser;
use ForumRewrite\ReadModel\IncrementalReadModelUpdater;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\Support\AgentMarker;

/** The agent marker: self-reported Agent headers and approved members' #agent tags. */
final class AgentMarkerTest
{
    private const APPROVED = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
    private const UNAPPROVED = 'openpgp:cccccccccccccccccccccccccccccccccccccccc';

    public function testAgentHeaderParsesYesNoAndRejectsOtherValues(): void
    {
        $parser = new PostRecordParser();
        $base = "Post-ID: p1\nCreated-At: 2026-06-01T00:00:00Z\nBoard-Tags: general\n";
        assertSame(true, $parser->parse($base . "Agent: yes\n\nBody\n")->agent);
        assertSame(false, $parser->parse($base . "Agent: no\n\nBody\n")->agent);
        assertSame(null, $parser->parse($base . "\nBody\n")->agent);
        $threw = false;
        try {
            $parser->parse($base . "Agent: maybe\n\nBody\n");
        } catch (CanonicalRecordParseException) {
            $threw = true;
        }
        assertSame(true, $threw);
    }

    public function testLatestDeclarationMarksAllOfAnIdentitysPosts(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $this->writePost($fixture, 'a-old', self::APPROVED, '2026-06-01T00:00:01Z', null);
            $this->writePost($fixture, 'a-new', self::APPROVED, '2026-06-01T00:00:02Z', 'yes');
            $this->writePost($fixture, 'guest-yes', null, '2026-06-01T00:00:03Z', 'yes');
            $this->writePost($fixture, 'guest-plain', null, '2026-06-01T00:00:04Z', null);
            $pdo = $this->rebuild($fixture);

            assertSame([self::APPROVED], AgentMarker::markedIdentityIds($pdo));
            assertSame(['a-new', 'a-old', 'guest-yes'], $this->markedPostIds($pdo, ['a-old', 'a-new', 'guest-yes', 'guest-plain']));

            // A later "no" from the same identity takes it back.
            $this->writePost($fixture, 'a-human', self::APPROVED, '2026-06-01T00:00:05Z', 'no');
            $pdo = $this->rebuild($fixture);
            assertSame([], AgentMarker::markedIdentityIds($pdo));
        } finally {
            $fixture->remove();
        }
    }

    public function testApprovedDeclarationCoversOtherKeysOfTheSameUsername(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $this->writePost($fixture, 'a-new', self::APPROVED, '2026-06-01T00:00:02Z', 'yes');
            $pdo = $this->rebuild($fixture);
            $token = (string) $pdo->query("SELECT username_token FROM profiles WHERE identity_id = '" . self::APPROVED . "'")->fetchColumn();
            $pdo->prepare("INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint, bootstrap_post_id, bootstrap_thread_id, public_key)
                VALUES (:id, 'second-key', 'x', :token, 'x', 'CC', 'b', 'b', 'k')")->execute(['id' => self::UNAPPROVED, 'token' => $token]);
            AgentMarker::reset();
            assertSame([self::APPROVED, self::UNAPPROVED], AgentMarker::markedIdentityIds($pdo));
        } finally {
            $fixture->remove();
        }
    }

    public function testOnlyApprovedMembersAgentTagsMarkAPostAndScopedWritesMatchFullScan(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $this->writeReaction($fixture, 'u1', 'reply-001', self::UNAPPROVED, '2026-06-01T00:00:01Z');
            $fixture->git('add', '.');
            $fixture->git('commit', '-qm', 'unapproved tag');
            $scoped = $fixture->root . '/scoped.sqlite';
            (new ReadModelBuilder($fixture->repository, $scoped, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            assertSame(0, (int) (new PDO('sqlite:' . $scoped))->query("SELECT agent_tagged FROM posts WHERE post_id = 'reply-001'")->fetchColumn());

            $path = $this->writeReaction($fixture, 'a1', 'reply-001', self::APPROVED, '2026-06-01T00:00:02Z');
            (new IncrementalReadModelUpdater($scoped, $fixture->repository))->applyPostReactionWrite('reply-001', 'deadbeef', [$path]);
            $full = $fixture->root . '/full.sqlite';
            (new ReadModelBuilder($fixture->repository, $full, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            foreach ([$scoped, $full] as $database) {
                assertSame(1, (int) (new PDO('sqlite:' . $database))->query("SELECT agent_tagged FROM posts WHERE post_id = 'reply-001'")->fetchColumn());
            }
        } finally {
            $fixture->remove();
        }
    }

    public function testIncrementalPostWriteRecordsTheDeclaration(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $database = $fixture->root . '/model.sqlite';
            (new ReadModelBuilder($fixture->repository, $database, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            $path = $this->writePost($fixture, 'inc', self::APPROVED, '2026-06-01T00:00:02Z', 'yes');
            $record = (new CanonicalRecordRepository($fixture->repository))->loadPost($path);
            (new IncrementalReadModelUpdater($database, $fixture->repository))->applyPostWrite($record, 'deadbeef');
            $pdo = new PDO('sqlite:' . $database);
            assertSame(1, (int) $pdo->query("SELECT agent_declared FROM posts WHERE post_id = 'inc'")->fetchColumn());
            assertSame([self::APPROVED], AgentMarker::markedIdentityIds($pdo));
        } finally {
            $fixture->remove();
        }
    }

    public function testAnAgentMarkIsDescribedAsRetractable(): void
    {
        $fixture = new RebuildHistoryFixture(0);
        try {
            $this->writeReaction($fixture, 'd1', 'reply-001', self::APPROVED, '2026-06-01T00:00:01Z');
            $described = \ForumRewrite\Canonical\ReactionTarget::describe($fixture->repository, 'post-reaction-agent-d1');
            assertSame(true, $described['is_agent_mark']);
            assertSame(false, $described['is_like']);
        } finally {
            $fixture->remove();
        }
    }

    private function rebuild(RebuildHistoryFixture $fixture): PDO
    {
        $fixture->git('add', '.');
        $fixture->git('commit', '-qm', 'posts');
        $database = $fixture->root . '/model-' . bin2hex(random_bytes(4)) . '.sqlite';
        (new ReadModelBuilder($fixture->repository, $database, new CanonicalRecordRepository($fixture->repository)))->rebuild();

        return new PDO('sqlite:' . $database);
    }

    /** @param list<string> $ids @return list<string> */
    private function markedPostIds(PDO $pdo, array $ids): array
    {
        $in = implode(',', array_map([$pdo, 'quote'], $ids));
        $rows = $pdo->query('SELECT post_id FROM posts WHERE post_id IN (' . $in . ') AND ' . AgentMarker::markedCondition($pdo, 'posts') . ' ORDER BY post_id')->fetchAll(PDO::FETCH_COLUMN);

        return array_map('strval', $rows);
    }

    private function writePost(RebuildHistoryFixture $fixture, string $id, ?string $identity, string $createdAt, ?string $agent): string
    {
        $path = 'records/posts/' . $id . '.txt';
        file_put_contents(
            $fixture->repository . '/' . $path,
            "Post-ID: {$id}\nCreated-At: {$createdAt}\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\n"
            . ($identity !== null ? "Author-Identity-ID: {$identity}\n" : '')
            . ($agent !== null ? "Agent: {$agent}\n" : '')
            . "\nReply {$id}.\n"
        );

        return $path;
    }

    private function writeReaction(RebuildHistoryFixture $fixture, string $suffix, string $postId, string $identity, string $createdAt): string
    {
        $id = 'post-reaction-agent-' . $suffix;
        $path = 'records/post-reactions/' . $id . '.txt';
        if (!is_dir($fixture->repository . '/records/post-reactions')) {
            mkdir($fixture->repository . '/records/post-reactions', 0777, true);
        }
        file_put_contents(
            $fixture->repository . '/' . $path,
            "Record-ID: {$id}\nCreated-At: {$createdAt}\nTarget-Kind: post\nTarget-ID: {$postId}\nOperation: add\nTags: agent\nAuthor-Identity-ID: {$identity}\n\n"
        );

        return $path;
    }
}
