<?php

declare(strict_types=1);

// A minimal site with the twelve Three Taps rooms, for tests/browser/three_taps.mjs.
// Usage: php tests/Support/three_taps_browser_fixture.php ROOT  (prints room key => thread id)
require dirname(__DIR__, 2) . '/autoload.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Support\ThreeTapsRoomSeeder;
use ForumRewrite\Support\ThreeTapsRooms;
use ForumRewrite\Write\LocalWriteService;

$root = $argv[1] ?? '';
if ($root === '' || !is_dir($root)) {
    fwrite(STDERR, "Usage: three_taps_browser_fixture.php ROOT\n");
    exit(2);
}
foreach (['templates', 'public', 'resources'] as $directory) symlink(dirname(__DIR__, 2) . '/' . $directory, $root . '/' . $directory);
$repository = $root . '/repository';
$database = $root . '/read.sqlite3';
$static = $root . '/static';
@mkdir($static, 0777, true);
exec('cp -R ' . escapeshellarg(dirname(__DIR__) . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($repository));
exec('cd ' . escapeshellarg($repository) . ' && git init -q && git config user.name "Forum Rewrite" && git config user.email "forum-rewrite@example.invalid" && git add . && git commit -q -m init');
ob_start();
(new Application(dirname(__DIR__, 2), $repository, $database, $static))->handle('GET', '/');
ob_end_clean();
$seeder = new ThreeTapsRoomSeeder(ThreeTapsRooms::shipped());
$seeder->seedMissing(new PDO('sqlite:' . $database), new LocalWriteService($repository, $database, $static, new CanonicalRecordRepository($repository)));
echo json_encode($seeder->existing(new PDO('sqlite:' . $database)), JSON_THROW_ON_ERROR) . "\n";
