<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Support\ThreeTapsRoomSeeder;
use ForumRewrite\Support\ThreeTapsRooms;
use ForumRewrite\Write\LocalWriteService;

final class ThreeTapsRoomSeederTest
{
    public function testCreatesTwelveRoomsOnceAndRecreatesADeletedRoom(): void
    {
        [$repositoryRoot, $databasePath, $artifactRoot] = self::environment();
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        ob_start();
        $application->handle('GET', '/');
        ob_end_clean();
        $pdo = new PDO('sqlite:' . $databasePath);
        $seeder = new ThreeTapsRoomSeeder(ThreeTapsRooms::shipped());
        $writer = new LocalWriteService($repositoryRoot, $databasePath, $artifactRoot, new CanonicalRecordRepository($repositoryRoot));

        assertSame(12, count($seeder->missing($pdo)));
        $created = $seeder->seedMissing($pdo, $writer);
        assertSame(12, count($created));
        assertSame([], $seeder->missing($pdo));
        assertSame([], $seeder->seedMissing($pdo, $writer), 'A second run creates nothing.');

        $existing = $seeder->existing($pdo);
        $row = $pdo->query("SELECT subject, board_tags_json FROM threads WHERE root_post_id = " . $pdo->quote($existing['quiet-readers']))->fetch(PDO::FETCH_ASSOC);
        assertSame('Quiet Readers', $row['subject']);
        assertSame(['room-quiet-readers'], json_decode((string) $row['board_tags_json'], true));

        $pdo->exec("DELETE FROM threads WHERE root_post_id = " . $pdo->quote($existing['quiet-readers']));
        assertSame(['quiet-readers'], $seeder->missing($pdo));
        assertSame(['quiet-readers'], array_keys($seeder->seedMissing($pdo, $writer)));
    }

    /** @return array{string,string,string} */
    private static function environment(): array
    {
        $suffix = bin2hex(random_bytes(6));
        $repositoryRoot = sys_get_temp_dir() . '/three-taps-repo-' . $suffix;
        $artifactRoot = sys_get_temp_dir() . '/three-taps-public-' . $suffix;
        mkdir($artifactRoot, 0777, true);
        exec('cp -R ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($repositoryRoot));
        exec('cd ' . escapeshellarg($repositoryRoot) . ' && git init -q && git config user.name "Forum Rewrite" && git config user.email "forum-rewrite@example.invalid" && git add . && git commit -q -m init');
        return [$repositoryRoot, sys_get_temp_dir() . '/three-taps-db-' . $suffix . '.sqlite3', $artifactRoot];
    }
}
