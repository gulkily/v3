<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Canonical\PostReactionRecord;
use ForumRewrite\ReadModel\PostResolution;
use ForumRewrite\Support\Tagsets;

final class PostResolutionTest
{
    private const KEY = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testALaterMillisecondWinsInTheSameSecond(): void
    {
        $records = [
            $this->mark('post-reaction-ffff', 'claimed', '2026-12-09T20:37:07Z', '2026-12-09T20:37:07.900Z'),
            $this->mark('post-reaction-0000', 'open', '2026-12-09T20:37:07Z', '2026-12-09T20:37:07.100Z'),
        ];
        assertSame('claimed', PostResolution::derive($records, [self::KEY => true], $this->tagsets())['state'],
            'the record ID no longer decides marks one second apart');
    }

    public function testWholeSecondAndMillisecondTimesCompareAsInstants(): void
    {
        $records = [
            $this->mark('post-reaction-aaaa', 'resolved', '2026-12-09T20:37:07Z', null),
            $this->mark('post-reaction-0001', 'claimed', '2026-12-09T20:37:07Z', '2026-12-09T20:37:07.500Z'),
        ];
        assertSame('claimed', PostResolution::derive($records, [self::KEY => true], $this->tagsets())['state'],
            '…:07.500Z is later than …:07Z, though it sorts first as text');
        $records = [
            $this->mark('post-reaction-0002', 'claimed', '2026-12-09T20:37:06Z', '2026-12-09T20:37:06.999Z'),
            $this->mark('post-reaction-0001', 'resolved', '2026-12-09T20:37:07Z', null),
        ];
        assertSame('resolved', PostResolution::derive($records, [self::KEY => true], $this->tagsets())['state']);
    }

    private function mark(string $id, string $tag, string $createdAt, ?string $actionAt): PostReactionRecord
    {
        return new PostReactionRecord($id, $createdAt, 'reply-001', 'add', [$tag], self::KEY, null, '', $actionAt);
    }

    private function tagsets(): Tagsets
    {
        return Tagsets::parse("Parent: issue\nUnlocks: claimed, resolved, closed, open\nExclusive: yes\n");
    }
}
