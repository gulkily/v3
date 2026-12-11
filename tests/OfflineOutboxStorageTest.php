<?php

declare(strict_types=1);

final class OfflineOutboxStorageTest
{
    /** @return array<string, mixed> */
    private function runStorageScript(string $script): array
    {
        $command = sprintf(
            'node -e %s %s %s',
            escapeshellarg(<<<'NODE'
const fs = require('fs');
const vm = require('vm');
global.window = {};
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[2], 'utf8'));
NODE
                . "\n" . $script),
            escapeshellarg(__DIR__ . '/../public/assets/outbox_store.js'),
            escapeshellarg(__DIR__ . '/../public/assets/outbox_storage.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Outbox storage helper failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testUnavailableAndQuotaStorageErrorsAreActionable(): void
    {
        $result = $this->runStorageScript(<<<'NODE'
(async function () {
  let unavailable = '';
  try { await window.forumOutboxStorage.list(); } catch (error) { unavailable = error.message; }
  process.stdout.write(JSON.stringify({
    unavailable,
    quota: window.forumOutboxStorage.errorMessage({ name: 'QuotaExceededError' }),
    security: window.forumOutboxStorage.errorMessage({ name: 'SecurityError' })
  }));
})();
NODE);

        assertSame('Outbox storage is unavailable on this device.', $result['unavailable']);
        assertSame('Outbox storage is full. Export or discard local work before adding more.', $result['quota']);
        assertSame('This browser does not allow local Outbox storage.', $result['security']);
    }

    public function testDiscardAllKeepsItemsBeingSentAndCountsTheRest(): void
    {
        $result = $this->runStorageScript(<<<'NODE'
// Minimal IndexedDB: open, one store, a cursor that walks the records.
function fakeIndexedDB(records, options) {
  const db = {
    objectStoreNames: { contains: () => true },
    close() {},
    transaction() {
      const tx = {};
      tx.objectStore = () => ({
        openCursor() {
          const request = {};
          const keys = [...records.keys()];
          let index = 0;
          function step() {
            if (index >= keys.length) {
              request.result = null;
              request.onsuccess();
              setTimeout(() => tx.oncomplete());
              return;
            }
            const key = keys[index];
            request.result = {
              value: records.get(key),
              delete() {
                if (options.failDelete) {
                  tx.error = { name: 'QuotaExceededError', message: 'disk full' };
                  setTimeout(() => tx.onabort());
                  return;
                }
                records.delete(key);
              },
              continue() { index += 1; setTimeout(step); }
            };
            request.onsuccess();
          }
          setTimeout(step);
          return request;
        }
      });
      return tx;
    }
  };
  return {
    open() {
      const request = {};
      if (!options.stall) setTimeout(() => { request.result = db; request.onsuccess(); });
      return request;
    }
  };
}
function item(id, state) {
  return { id, action: 'reply', state, createdAt: '2026-12-11T00:00:00Z' };
}
(async function () {
  const records = new Map([
    ['a', item('a', 'draft')],
    ['b', item('b', 'sending')],
    ['c', item('c', 'accepted')],
    ['d', item('d', 'waiting_for_connection')],
    ['e', { id: 'e', state: 'broken' }]
  ]);
  window.indexedDB = fakeIndexedDB(records, {});
  const removed = await window.forumOutboxStorage.discardAll();
  const kept = [...records.keys()];

  const failing = new Map([['a', item('a', 'draft')]]);
  window.indexedDB = fakeIndexedDB(failing, { failDelete: true });
  let failure = null;
  try { await window.forumOutboxStorage.discardAll(); } catch (error) { failure = { message: error.message, details: error.details }; }

  window.indexedDB = fakeIndexedDB(new Map(), { stall: true });
  let stalled = null;
  try { await window.forumOutboxStorage.discardAll(20); } catch (error) { stalled = { message: error.message, details: error.details }; }

  process.stdout.write(JSON.stringify({ removed, kept, failure, failingKept: [...failing.keys()], stalled }));
})();
NODE);

        assertSame(4, $result['removed']);
        assertSame(['b'], $result['kept']);
        assertSame('Outbox storage is full. Export or discard local work before adding more.', $result['failure']['message']);
        assertSame(['step' => 'outbox clear all', 'error' => 'QuotaExceededError: disk full'], $result['failure']['details']);
        assertSame(['a'], $result['failingKept']);
        assertSame('Clearing the Outbox did not finish. Close other tabs of this site and try again.', $result['stalled']['message']);
        assertSame(['step' => 'outbox clear all', 'error' => 'timed out after 20 ms'], $result['stalled']['details']);
    }
}
