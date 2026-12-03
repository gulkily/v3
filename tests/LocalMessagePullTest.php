<?php

declare(strict_types=1);
require __DIR__ . '/../autoload.php';

use ForumRewrite\Messaging\PrivateMessageHistorySyncStore;
use ForumRewrite\Messaging\PrivateMessageMailboxService;
use ForumRewrite\Messaging\PrivateMessageStore;
use ForumRewrite\Messaging\PrivateMessageReadState;
use ForumRewrite\Support\LocalDevelopmentRemote;
use ForumRewrite\Support\LocalMessagePull;

final class LocalMessagePullTest
{
    /** A source whose export is the real service over its own stores. */
    private function remote(PDO $sourceMessages, PrivateMessageHistorySyncStore $sourceSync, string $viewer, ?int &$calls = null): LocalDevelopmentRemote
    {
        $calls = 0;
        $transport = function (string $method, string $url) use ($sourceMessages, $sourceSync, $viewer, &$calls): array {
            $calls++;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $service = new PrivateMessageMailboxService(new PrivateMessageStore($sourceMessages), new PDO('sqlite::memory:'));
            $page = $service->export(['username_token' => $viewer, 'identity_id' => 'openpgp:' . str_repeat('b', 40), 'is_approved' => 1],
                (string) ($query['after_time'] ?? ''), (string) ($query['after_id'] ?? ''), $sourceSync);
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['status' => 'ok'] + $page)];
        };
        return new LocalDevelopmentRemote('https://source.example', $transport(...));
    }

    private function seed(PDO $pdo, int $count): void
    {
        $store = new PrivateMessageStore($pdo);
        for ($i = 0; $i < $count; $i++) {
            $store->storeEnvelope(sprintf('m-%03d', $i), sprintf('2026-11-01T00:%02d:00Z', $i % 60), $i % 2 ? 'alice' : 'bob', $i % 2 ? 'bob' : 'alice', 'key', 'cipher-' . $i);
        }
        $store->storeEnvelope('not-yours', '2026-11-01T00:00:00Z', 'bob', 'carol', 'key', 'carol-cipher');
    }

    public function testPullCopiesOwnMailAndTransfersWithOriginalIdsAndRepeatsCleanly(): void
    {
        $source = new PDO('sqlite::memory:');
        $this->seed($source, 30);
        $sourceSync = new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:'));
        $transferId = $sourceSync->upload('alice', 'old-key', str_repeat('b', 40), 'bundle', [['message_id' => 'm-000', 'digest' => 'd0'], ['message_id' => 'm-029', 'digest' => 'd29']]);
        $local = new PDO('sqlite::memory:');
        $localSync = new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:'));
        $progress = sys_get_temp_dir() . '/local-pull-' . bin2hex(random_bytes(5)) . '/progress.json';
        $pull = new LocalMessagePull(new PrivateMessageStore($local), $localSync, $progress);

        $first = $pull->run($this->remote($source, $sourceSync, 'alice'), 'alice');
        assertSame(true, $first['done']);
        assertSame(30, $first['added']);
        assertSame(1, $first['transfers_added']);
        assertSame(30, (int) $local->query("SELECT COUNT(*) FROM private_messages")->fetchColumn());
        assertSame(0, (int) $local->query("SELECT COUNT(*) FROM private_messages WHERE message_id = 'not-yours'")->fetchColumn());
        assertSame('cipher-7', $local->query("SELECT encrypted_envelope FROM private_messages WHERE message_id = 'm-007'")->fetchColumn());
        assertSame(['m-000', 'm-029'], array_column($localSync->transfersFor('alice', ['m-000', 'm-029'])[0]['items'], 'message_id'));
        assertSame($transferId, $localSync->transfersFor('alice', ['m-000'])[0]['transfer_id']);
        assertTrue(!is_file($progress), 'A finished pass removes its progress file');

        $again = $pull->run($this->remote($source, $sourceSync, 'alice'), 'alice');
        assertSame([true, 0, 30, 0], [$again['done'], $again['added'], $again['existing'], $again['transfers_added']]);
    }

    public function testPullMarksYourMessagesOnTheSourceSentAndLeavesOnlyLocalOnesEarlier(): void
    {
        $source = new PDO('sqlite::memory:');
        $this->seed($source, 4); // m-001 and m-003 are alice's
        $local = new PrivateMessageStore(new PDO('sqlite::memory:'));
        // A send whose answer was lost: same envelope here, still waiting, with this copy's time.
        $local->storeEnvelope('m-003', '2026-11-01T09:59:00Z', 'alice', 'bob', 'key', 'cipher-3');
        $local->deliveries()->recordWaiting('m-003', false);
        // Written here and not on the source: one from before delivery records, one waiting now.
        $local->storeEnvelope('here-1', '2026-11-02T00:00:00Z', 'alice', 'bob', 'key', 'here-cipher-1');
        $local->storeEnvelope('here-2', '2026-11-02T00:01:00Z', 'alice', 'bob', 'key', 'here-cipher-2');
        $local->deliveries()->recordWaiting('here-2', true);
        $pull = new LocalMessagePull($local, new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:')),
            sys_get_temp_dir() . '/local-pull-' . bin2hex(random_bytes(5)) . '/p.json');

        $result = $pull->run($this->remote($source, new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:')), 'alice'), 'alice');
        assertSame(true, $result['done']);
        assertSame('sent', $local->deliveries()->get('m-001')['state'], 'Pulled messages of yours are sent');
        assertSame('sent', $local->deliveries()->get('m-003')['state'], 'A lost answer is resolved by the pull');
        assertSame('2026-11-01T00:03:00Z', $local->message('m-003')['created_at'], 'And takes the source time');
        assertSame(null, $local->deliveries()->get('m-000'), 'Messages to you need no record');
        assertSame('waiting', $local->deliveries()->get('here-2')['state']);
        assertSame(['here-1'], array_column($local->earlierFrom('alice'), 'message_id'));
        assertSame(['here-2'], array_column($local->waitingFrom('alice'), 'message_id'));
    }

    public function testInterruptedPullResumesAndLocalMessagesAlwaysWin(): void
    {
        $source = new PDO('sqlite::memory:');
        $this->seed($source, 30);
        $sourceSync = new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:'));
        $local = new PDO('sqlite::memory:');
        (new PrivateMessageStore($local))->storeEnvelope('m-004', '2026-11-01T00:04:00Z', 'bob', 'alice', 'key', 'a local copy');
        $progress = sys_get_temp_dir() . '/local-pull-' . bin2hex(random_bytes(5)) . '/progress.json';
        $pull = new LocalMessagePull(new PrivateMessageStore($local), new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:')), $progress);

        $partial = $pull->run($this->remote($source, $sourceSync, 'alice'), 'alice', 1);
        assertSame(false, $partial['done']);
        assertSame(['m-004'], $partial['mismatched']);
        assertTrue(is_file($progress));
        $rest = $pull->run($this->remote($source, $sourceSync, 'alice', $calls), 'alice');
        assertSame(true, $rest['done']);
        assertSame(1, $calls, 'Resume starts after the saved position');
        assertSame(30, (int) $local->query("SELECT COUNT(*) FROM private_messages")->fetchColumn());
        assertSame('a local copy', $local->query("SELECT encrypted_envelope FROM private_messages WHERE message_id = 'm-004'")->fetchColumn());
    }

    public function testPullCopiesReadStateAndRefusesAnotherAccount(): void
    {
        $source = new PDO('sqlite::memory:');
        $sourceStore = new PrivateMessageStore($source);
        $sourceStore->storeEnvelope('read-1', '2026-11-01T00:00:00Z', 'bob', 'alice', 'key', 'c');
        $sourceStore->storeEnvelope('unread-1', '2026-11-02T00:00:00Z', 'bob', 'alice', 'key', 'c');
        (new PrivateMessageReadState($source))->mark('alice', 'bob', 'read-1');
        $local = new PDO('sqlite::memory:');
        $localStore = new PrivateMessageStore($local);
        $pull = new LocalMessagePull($localStore, new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:')), sys_get_temp_dir() . '/local-pull-' . bin2hex(random_bytes(5)) . '/p.json');
        $sync = new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:'));
        $result = $pull->run($this->remote($source, $sync, 'alice'), 'alice');
        assertSame(1, $result['read_marked']);
        assertSame(1, $localStore->unreadStateFor('alice')['unread_count']);
        try { $pull->run($this->remote($source, $sync, 'bob'), 'alice'); throw new LogicException('Pulled another account'); }
        catch (\ForumRewrite\Support\LocalPullFailure $expected) {
            assertStringContains('source.example has this key as "bob", this clone as "alice". Nothing was pulled.', $expected->getMessage());
            assertStringContains('use a key named "bob" here', $expected->getMessage());
            assertSame(['source_account' => 'bob', 'local_account' => 'alice'], $expected->details);
        }
    }

    public function testAMessageCoveredByOneDonorIsNotOfferedAgainFromAnother(): void
    {
        $sync = new PrivateMessageHistorySyncStore(new PDO('sqlite::memory:'));
        $target = str_repeat('b', 40);
        $fromOldDevice = $sync->upload('alice', 'old-key', $target, 'bundle-1', [['message_id' => 'm1', 'digest' => 'd1'], ['message_id' => 'm2', 'digest' => 'd2']]);
        $fromBob = $sync->upload('alice', 'bob-key', $target, 'bundle-2', [['message_id' => 'm1', 'digest' => 'd1']]);
        assertSame(2, count($sync->unverifiedFor('alice', $target)['transfers']));
        $sync->acknowledge('alice', $target, [['message_id' => 'm1', 'digest' => 'd1', 'transfer_id' => $fromOldDevice]]);
        // m2 is still open in the old device's transfer; Bob's only covers m1, which is now done.
        assertSame([$fromOldDevice], array_column($sync->unverifiedFor('alice', $target)['transfers'], 'transfer_id'));
        $sync->acknowledge('alice', $target, [['message_id' => 'm2', 'digest' => 'd2', 'transfer_id' => $fromOldDevice]]);
        assertSame([], $sync->unverifiedFor('alice', $target)['transfers']);
        assertTrue($fromBob !== $fromOldDevice);
    }
}
