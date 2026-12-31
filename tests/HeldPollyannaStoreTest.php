<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Write\HeldPollyannaStore;

final class HeldPollyannaStoreTest
{
    public function testHoldFindReleaseOrderErrorAndExpiry(): void
    {
        $directory = sys_get_temp_dir() . '/held-pollyanna-' . bin2hex(random_bytes(6));
        try {
            $store = new HeldPollyannaStore($directory);
            $now = 1800000000;
            $first = $store->hold('first', 'aaaaaaaaaaaaaaaa', "Title\nwith break", $now);
            assertSame($first, $store->hold('first', 'AAAAAAAAAAAAAAAA', 'Title', $now + 5), 'the same bytes are held once');
            $second = $store->hold('second', 'AAAAAAAAAAAAAAAA', 'Second', $now + 10);
            $store->hold('other', 'BBBBBBBBBBBBBBBB', 'Other', $now + 20);

            assertSame([$first, $second], array_column($store->forKey('aaaaaaaaaaaaaaaa', $now + 30), 'id'), 'oldest first');
            assertSame('Title with break', $store->find($first)['title']);
            assertSame('first', $store->find($first)['bytes']);

            $store->recordError($first, "Signature check failed\nfor key");
            assertSame('Signature check failed for key', $store->find($first)['error']);
            assertSame('AAAAAAAAAAAAAAAA', $store->find($first)['key_id']);

            $store->discard($second);
            assertSame(null, $store->find($second));
            assertSame(2, count($store->all($now + 30)));
            assertSame([], $store->all($now + HeldPollyannaStore::LIFETIME_SECONDS + 60), 'held messages expire');
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }

    public function testLimitNamesTheNextStep(): void
    {
        $directory = sys_get_temp_dir() . '/held-pollyanna-' . bin2hex(random_bytes(6));
        try {
            $store = new HeldPollyannaStore($directory);
            for ($i = 0; $i < HeldPollyannaStore::MAX_HELD; $i++) {
                $store->hold('m' . $i, 'AAAAAAAAAAAAAAAA', 't', 1800000000);
            }
            $message = '';
            try {
                $store->hold('one more', 'AAAAAAAAAAAAAAAA', 't', 1800000000);
            } catch (RuntimeException $error) {
                $message = $error->getMessage();
            }
            assertStringContains('Paste the public key first', $message);
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }
}
