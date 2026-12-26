<?php

declare(strict_types=1);

// Makes a seed-only copy for tests/browser/first_operator.mjs and prints the server environment as JSON.
require_once __DIR__ . '/../../autoload.php';
require_once __DIR__ . '/SeedOnlyCopy.php';

$copy = new SeedOnlyCopy();
$base = dirname($copy->repositoryRoot);
file_put_contents($base . '/secrets.php', '<?php return [];');
echo json_encode([
    'V3_DEV_LOG' => '1',
    'FORUM_REPOSITORY_ROOT' => $copy->repositoryRoot,
    'FORUM_DATABASE_PATH' => $copy->databasePath,
    'FORUM_STATIC_HTML_ROOT' => $base . '/static',
    // Fingerprinted assets are served from the public-artifact root.
    'FORUM_PUBLIC_ARTIFACT_ROOT' => $copy->projectRoot . '/public',
    'FORUM_TASK_QUEUE_DATABASE_PATH' => $base . '/private/tasks.sqlite3',
    'FORUM_SECRETS_PATH' => $base . '/secrets.php',
    'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
    'FAST_SCORING_ENABLED' => 'false',
    'BASE' => $base,
], JSON_THROW_ON_ERROR) . "\n";
