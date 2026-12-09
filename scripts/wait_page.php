<?php

declare(strict_types=1);

// Run with ./v3 wait-page; all scripts: scripts/README.md.
require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\Host\SavedWaitPage;
use ForumRewrite\Support\DeploymentSettings;
use ForumRewrite\Support\LocalRepositoryBootstrap;

$usage = "Usage: ./v3 wait-page refresh|status [--repository-root=PATH --database-path=PATH --public-root=PATH]\n"
    . "refresh renders the wait page through the site's layout and saves it; each finished rebuild, including ./v3 rebuild, does this on its own.\n"
    . "status shows whether a saved wait page is in use.\n";
$arguments = [];
$paths = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(repository-root|database-path|public-root)=(.+)$/', $argument, $match) === 1) {
        $paths[$match[1]] = $match[2];
    } else {
        $arguments[] = $argument;
    }
}
$command = $arguments[0] ?? 'status';
if (in_array($command, ['help', '--help', '-h'], true)) { echo $usage; exit(0); }
if (!in_array($command, ['refresh', 'status'], true) || count($arguments) > 1) {
    fwrite(STDERR, (in_array($command, ['refresh', 'status'], true) ? 'Unexpected argument.' : 'Unknown wait-page command: ' . $command) . "\n" . $usage);
    exit(1);
}

$project = dirname(__DIR__);
$repository = $paths['repository-root'] ?? (DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: LocalRepositoryBootstrap::defaultRepositoryRoot($project));
$database = $paths['database-path'] ?? (DeploymentSettings::value('FORUM_DATABASE_PATH') ?: LocalRepositoryBootstrap::defaultDatabasePath($project));
$public = $paths['public-root'] ?? (DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT') ?: $project . '/public');
$page = new SavedWaitPage($project, $repository);

if ($command === 'status') {
    $path = $page->pagePath();
    echo $page->load() !== null
        ? 'Saved wait page: in use (saved ' . gmdate('Y-m-d\TH:i:s\Z', (int) filemtime($path)) . ")\n"
        : (is_file($path) ? "Saved wait page: present but unusable (older format); the plain page is used until the next refresh.\n" : "Saved wait page: none yet; the plain page is used until the next rebuild or ./v3 wait-page refresh.\n");
    exit(0);
}

$startedAt = microtime(true);
try {
    $page->refresh($repository, $database, $public, static function (string $message) use ($startedAt): void {
        fwrite(STDERR, sprintf('[%6.2fs] %s' . "\n", microtime(true) - $startedAt, $message));
    });
    echo 'Saved wait page: ' . $page->pagePath() . "\n";
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Wait page refresh failed: ' . $error->getMessage() . "\n");
    exit(1);
}
