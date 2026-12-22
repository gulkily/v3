<?php
declare(strict_types=1);

use ForumRewrite\ReadModel\Discoveries;
use ForumRewrite\ReadModel\ReadModelSchema;

final class DiscoveriesTest
{
    private const NOW = '2026-12-14T12:00:00Z';

    public function testNewestApprovedDiscoveryLeadsAndTheRestFollowNewestFirst(): void
    {
        $result = Discoveries::load($this->fixture(), ['discovery'], new DateTimeImmutable(self::NOW));

        assertSame('fresh', $result['lead']['root_post_id']);
        assertSame(['labeled', 'older'], array_column($result['earlier'], 'root_post_id'));
    }

    public function testOnlyApprovedMembersTagsCount(): void
    {
        $ids = $this->allIds(Discoveries::load($this->fixture(), ['discovery'], new DateTimeImmutable(self::NOW), 20));

        foreach (['pending-author', 'pending-label', 'unsigned', 'label-retracted', 'retracted-thread'] as $out) {
            assertSame(false, in_array($out, $ids, true), $out);
        }
        assertSame(['fresh', 'labeled', 'older'], $ids);
    }

    public function testTheLeadLastsTwentyFourHours(): void
    {
        $pdo = $this->fixture();
        // 'fresh' was posted at 2026-12-14T06:00:00Z.
        $justBefore = Discoveries::load($pdo, ['discovery'], new DateTimeImmutable('2026-12-15T05:59:59Z'));
        assertSame('fresh', $justBefore['lead']['root_post_id']);

        $atTheMark = Discoveries::load($pdo, ['discovery'], new DateTimeImmutable('2026-12-15T06:00:00Z'));
        assertSame(null, $atTheMark['lead']);
        assertSame(['fresh', 'labeled', 'older'], array_column($atTheMark['earlier'], 'root_post_id'));
    }

    public function testAnOldQuestionLeadsForTwentyFourHoursFromItsAnswer(): void
    {
        $pdo = $this->fixture();
        $this->question($pdo, 'question', '2026-12-01T09:00:00Z');
        $this->reply($pdo, 'question', 'started', '2026-12-14T07:00:00Z', 'approved', 'Started. The answer will end in `#discovery`; see #discovery for others.');
        $this->reply($pdo, 'question', 'answer', '2026-12-14T08:00:00Z', 'approved', "**Answer: B.**\n\n#discovery");
        // Follow-up replies already repeat the tag today; they must not restart the clock.
        $this->reply($pdo, 'question', 'follow-up', '2026-12-15T07:00:00Z', 'approved', "One more source.\n\n#discovery");

        $lead = Discoveries::load($pdo, ['discovery'], new DateTimeImmutable(self::NOW))['lead'];
        assertSame('question', $lead['root_post_id'], 'It leads over a thread posted later but answered earlier.');
        assertSame('2026-12-14T08:00:00Z', $lead['discovered_at']);
        assertSame('2026-12-01T09:00:00Z', $lead['root_post_created_at']);
        assertSame('question', Discoveries::load($pdo, ['discovery'], new DateTimeImmutable('2026-12-15T07:59:59Z'))['lead']['root_post_id']);
        assertSame(null, Discoveries::load($pdo, ['discovery'], new DateTimeImmutable('2026-12-15T08:00:00Z'))['lead']);
    }

    public function testOnlyAnApprovedMembersOwnTagStartsTheClock(): void
    {
        $pdo = $this->fixture();
        $this->question($pdo, 'question', '2026-12-01T09:00:00Z');
        $this->reply($pdo, 'question', 'pending-tag', '2026-12-02T09:00:00Z', 'pending', '#discovery');
        $this->reply($pdo, 'question', 'longer-tag', '2026-12-03T09:00:00Z', 'approved', '#discovery-ideas #nextdiscovery');
        $this->reply($pdo, 'question', 'answer', '2026-12-14T08:00:00Z', 'approved', "Answer.\n\n#discovery");

        assertSame('2026-12-14T08:00:00Z', Discoveries::load($pdo, ['discovery'], new DateTimeImmutable(self::NOW))['lead']['discovered_at']);
    }

    public function testNoTagsOrNoDiscoveriesGiveAnEmptyPage(): void
    {
        $pdo = $this->fixture();
        assertSame(['lead' => null, 'earlier' => []], Discoveries::load($pdo, [], new DateTimeImmutable(self::NOW)));
        assertSame(['lead' => null, 'earlier' => []], Discoveries::load($pdo, ['nothing-has-this'], new DateTimeImmutable(self::NOW)));
    }

    public function testRowsCarryWhatTheCardsShow(): void
    {
        $lead = Discoveries::load($this->fixture(), ['Discovery'], new DateTimeImmutable(self::NOW))['lead'];

        assertSame(['root_post_id', 'root_post_created_at', 'discovered_at', 'subject', 'body_preview', 'reply_count'], array_keys($lead));
        assertSame('Title fresh', $lead['subject']);
        assertSame(3, $lead['reply_count']);
    }

    /** @param array{lead: array<string, mixed>|null, earlier: list<array<string, mixed>>} $result */
    private function allIds(array $result): array
    {
        return array_column(array_merge($result['lead'] === null ? [] : [$result['lead']], $result['earlier']), 'root_post_id');
    }

    /** A question someone else started, labeled #discovery by an approved member's reply. */
    private function question(PDO $pdo, string $id, string $createdAt): void
    {
        $this->insertPost($pdo, $id, $id, $createdAt, 'pending', "Which one?\n\n#nextdiscovery");
        $pdo->prepare("INSERT INTO threads (root_post_id,root_post_created_at,last_activity_at,subject,body_preview,reply_count,last_post_id,board_tags_json,thread_labels_json,score_total) VALUES (?,?,?,?,'',0,?,'[\"general\"]','[\"nextdiscovery\",\"discovery\"]',0)")
            ->execute([$id, $createdAt, $createdAt, 'Title ' . $id, $id]);
        $pdo->prepare("INSERT INTO viewer_tags (record_family,target_id,author_identity_id,tag) VALUES ('thread-labels',?,'id-approved','discovery')")->execute([$id]);
    }

    private function reply(PDO $pdo, string $threadId, string $id, string $createdAt, string $author, string $body): void
    {
        $this->insertPost($pdo, $threadId, $id, $createdAt, $author, $body);
    }

    private function insertPost(PDO $pdo, string $threadId, string $id, string $createdAt, string $author, string $body): void
    {
        $sequence = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
        $pdo->prepare("INSERT INTO posts (post_id,created_at,thread_id,subject,body,board_tags_json,author_identity_id,author_label,author_profile_slug,attribution_counted,sequence_number,post_score_total) VALUES (?,?,?,NULL,?,'[\"general\"]',?,?,?,1,?,0)")
            ->execute([$id, $createdAt, $threadId, $body, 'id-' . $author, $author, $author, $sequence]);
    }

    private function fixture(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        foreach (ReadModelSchema::statements() as $sql) { $pdo->exec($sql); }
        $profile = $pdo->prepare("INSERT INTO profiles (identity_id,profile_slug,username,username_token,fallback_label,signer_fingerprint,bootstrap_post_id,bootstrap_thread_id,public_key,is_approved,was_approved,retired_at) VALUES (?,?,?,?,?,'fp','b','b','k',?,?,?)");
        foreach ([['approved', 1, 1, null], ['pending', 0, 0, null]] as [$name, $approved, $was, $retired]) {
            $profile->execute(['id-' . $name, $name, $name, $name, $name, $approved, $was, $retired]);
        }
        $post = $pdo->prepare('INSERT INTO posts (post_id,created_at,thread_id,subject,body,board_tags_json,author_identity_id,author_label,author_profile_slug,attribution_counted,sequence_number,post_score_total) VALUES (?,?,?,?,?,?,?,?,?,?,?,0)');
        $thread = $pdo->prepare('INSERT INTO threads (root_post_id,root_post_created_at,last_activity_at,subject,body_preview,reply_count,last_post_id,board_tags_json,thread_labels_json,score_total,retracted_at) VALUES (?,?,?,?,?,?,?,?,?,0,?)');
        $label = $pdo->prepare("INSERT INTO viewer_tags (record_family,target_id,author_identity_id,tag) VALUES ('thread-labels',?,?,?)");
        // id, created, author, signed, board tags, labels on the thread, retracted, label records (labeler:tag), replies
        $rows = [
            ['older', '2026-12-10T09:00:00Z', 'approved', 1, '["discovery"]', '[]', null, [], 0],
            ['labeled', '2026-12-12T09:00:00Z', 'pending', 1, '["general"]', '["discovery"]', null, ['approved:discovery'], 1],
            ['fresh', '2026-12-14T06:00:00Z', 'approved', 1, '["discovery"]', '[]', null, [], 3],
            // Out, though all are newer than 'fresh': a pending author, a pending labeler, an unsigned post, a removed label, a retracted thread.
            ['pending-author', '2026-12-14T07:00:00Z', 'pending', 1, '["discovery"]', '[]', null, [], 0],
            ['pending-label', '2026-12-14T08:00:00Z', 'approved', 1, '["general"]', '["discovery"]', null, ['pending:discovery'], 0],
            ['unsigned', '2026-12-14T09:00:00Z', 'approved', 0, '["discovery"]', '[]', null, [], 0],
            ['label-retracted', '2026-12-14T10:00:00Z', 'pending', 1, '["general"]', '[]', null, ['approved:discovery'], 0],
            ['retracted-thread', '2026-12-14T11:00:00Z', 'approved', 1, '["discovery"]', '[]', '2026-12-14T11:30:00Z', [], 0],
        ];
        foreach ($rows as $index => [$id, $date, $author, $signed, $tags, $labels, $retracted, $labelers, $replies]) {
            $post->execute([$id, $date, $id, 'Title ' . $id, 'Body ' . $id, $tags, 'id-' . $author, $author, $author, $signed, $index]);
            $thread->execute([$id, $date, $date, 'Title ' . $id, 'Body ' . $id, $replies, $id, $tags, $labels, $retracted]);
            foreach ($labelers as $labeler) {
                [$who, $tag] = explode(':', $labeler, 2);
                $label->execute([$id, 'id-' . $who, $tag]);
            }
        }

        return $pdo;
    }
}
