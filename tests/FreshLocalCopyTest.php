<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Import\LastImportSummary;
use ForumRewrite\Support\FreshLocalCopy;

final class FreshLocalCopyTest
{
    public function testSeedOnlyCopyIsFreshUntilAThreadOrAnImport(): void
    {
        $root = sys_get_temp_dir() . '/fresh-local-copy-' . bin2hex(random_bytes(4));
        mkdir($root . '/.git/instance-import', 0700, true);
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE threads (root_post_id TEXT PRIMARY KEY)');
        $fresh = static fn (): bool => (new FreshLocalCopy(new LastImportSummary($root), static fn (): PDO => $pdo))->isFresh();

        assertTrue($fresh(), 'An empty copy (the seed thread deleted) is fresh.');
        $pdo->exec("INSERT INTO threads (root_post_id) VALUES ('root-001')");
        assertTrue($fresh(), 'The seed thread alone is fresh.');
        mkdir($root . '/.git/instance-import/preview');
        file_put_contents($root . '/.git/instance-import/preview/report.json', json_encode(['preview' => true, 'source' => 'https://zenmemes.com']));
        assertTrue($fresh(), 'A preview installs nothing.');
        $pdo->exec("INSERT INTO threads (root_post_id) VALUES ('thread-new')");
        assertTrue(!$fresh(), 'A new thread ends it.');
        $pdo->exec("DELETE FROM threads WHERE root_post_id = 'thread-new'");
        mkdir($root . '/.git/instance-import/done');
        file_put_contents($root . '/.git/instance-import/done/report.json', json_encode(['source' => 'https://zenmemes.com', 'counts' => []]));
        assertTrue(!$fresh(), 'A finished import ends it.');
    }

    public function testUnreadableReadModelCountsAsNotFresh(): void
    {
        $root = sys_get_temp_dir() . '/fresh-local-copy-' . bin2hex(random_bytes(4));
        mkdir($root, 0700, true);
        $broken = static function (): PDO { throw new RuntimeException('read model is rebuilding'); };
        assertTrue(!(new FreshLocalCopy(new LastImportSummary($root), $broken))->isFresh());
        $noTable = new PDO('sqlite::memory:');
        $noTable->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        assertTrue(!(new FreshLocalCopy(new LastImportSummary($root), static fn (): PDO => $noTable))->isFresh());
    }
}
