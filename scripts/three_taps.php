<?php

declare(strict_types=1);

// Run with ./v3 three-taps; all scripts: scripts/README.md.

require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\PresentationPathResolver;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\DeploymentSettings;
use ForumRewrite\Support\ThreeTapsRoomSeeder;
use ForumRewrite\Support\ThreeTapsRooms;

const THREE_TAPS_HELP = <<<'HELP'
Usage: ./v3 three-taps rooms|seed
  rooms   List the twelve rooms and the thread each one uses, or "missing".
  seed    Create the room threads that are missing, whether or not
          FORUM_THREE_TAPS_ENABLED is on. The cron worker does the same each
          minute while the flag is on. Rerunning creates nothing new.
Exit: 0 done; 1 failed; 2 usage error.
HELP;

$projectRoot = dirname(__DIR__);
$command = $argv[1] ?? '';
if (!in_array($command, ['rooms', 'seed'], true)) {
    fwrite($command === '--help' || $command === '-h' ? STDOUT : STDERR, THREE_TAPS_HELP . "\n");
    exit($command === '--help' || $command === '-h' ? 0 : 2);
}

$repositoryRoot = DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: ($projectRoot . '/state/local_repository');
$databasePath = DeploymentSettings::value('FORUM_DATABASE_PATH') ?: ($projectRoot . '/state/cache/post_index.sqlite3');
$staticHtmlRoot = DeploymentSettings::value('FORUM_STATIC_HTML_ROOT') ?: PresentationPathResolver::staticHtmlRoot($projectRoot, SiteProfileRegistry::active());

try {
    if ($command === 'seed') {
        $created = ThreeTapsRoomSeeder::reconcile($projectRoot, $repositoryRoot, $databasePath, $staticHtmlRoot, true);
        foreach ($created as $key => $threadId) {
            echo 'Created: ' . $key . ' ' . $threadId . "\n";
        }
        echo 'Created-Count: ' . count($created) . "\n";
    }
    if (!is_file($databasePath)) {
        throw new RuntimeException('No read model at ' . $databasePath . '; open the site once, then retry.');
    }
    $existing = (new ThreeTapsRoomSeeder(ThreeTapsRooms::shipped()))->existing(new PDO('sqlite:' . $databasePath));
    foreach (array_keys(ThreeTapsRooms::shipped()->rooms()) as $key) {
        echo 'Room: ' . $key . ' ' . ($existing[$key] ?? 'missing') . "\n";
    }
    exit(0);
} catch (Throwable $throwable) {
    fwrite(STDERR, 'Error: three-taps ' . $command . ' failed: ' . $throwable->getMessage() . "\n");
    exit(1);
}
