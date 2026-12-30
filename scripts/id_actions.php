<?php

declare(strict_types=1);

// Run with ./v3 <post-id>; all scripts: scripts/README.md.
// Prints what a thread or reply is and the ./v3 commands that take its ID.
// Reads only; changes nothing.

require dirname(__DIR__) . '/autoload.php';
require __DIR__ . '/lib/record_files.php';

use ForumRewrite\Host\HighTrafficRoute;
use ForumRewrite\Support\DeploymentSettings;
use ForumRewrite\Support\LocalRepositoryBootstrap;

$projectRoot = dirname(__DIR__);
$id = (string) ($argv[1] ?? '');

if ($id === '' || in_array($id, ['-h', '--help'], true)) {
    fwrite($id === '' ? STDERR : STDOUT, "Usage: ./v3 <post-id> [repository_root]\n\nPrints what the thread or reply is and the commands that take its ID. Changes nothing.\n");
    exit($id === '' ? 1 : 0);
}
if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,200}$/D', $id) !== 1) {
    fwrite(STDERR, "A post ID has only ASCII letters, numbers, dot, underscore or hyphen.\n");
    exit(1);
}
if (count($argv) > 3) {
    fwrite(STDERR, "Usage: ./v3 <post-id> [repository_root]\n");
    exit(1);
}

$repositoryRoot = (string) ($argv[2] ?? (DeploymentSettings::value('FORUM_REPOSITORY_ROOT') ?: LocalRepositoryBootstrap::defaultRepositoryRoot($projectRoot)));
$repositoryRoot = rtrim($repositoryRoot, '/');

$path = is_dir($repositoryRoot . '/records') ? existingPostPath($repositoryRoot, $id) : null;
if ($path === null) {
    fwrite(STDERR, "No post record with the ID {$id} in {$repositoryRoot}.\nRun ./v3 help to see all commands.\n");
    exit(1);
}

// Headers are the first block of the record; body text that looks like a header is not one.
$bytes = (string) file_get_contents($repositoryRoot . '/' . $path);
$headers = [];
foreach (explode("\n", strstr($bytes, "\n\n", true) ?: $bytes) as $line) {
    if (preg_match('/^([A-Za-z-]+):\s*(.*)$/', rtrim($line, "\r"), $m) === 1) $headers[$m[1]] = $m[2];
}
$threadId = $headers['Thread-ID'] ?? '';
$isReply = $threadId !== '' && $threadId !== $id;
$subject = $headers['Subject'] ?? '';

$what = $isReply ? 'reply in ' . $threadId : 'thread' . ($subject !== '' ? ' "' . $subject . '"' : '');
fwrite(STDOUT, "{$id}: {$what}\nFile: {$path}\n\n");

$commands = [['thread-attributes ' . $id, $isReply ? 'show the attributes and labels of its thread' : 'show its attributes and labels']];
if ($isReply) {
    $commands[] = ['delete-record ' . $id . ' --inspect', 'list what a delete removes; changes nothing'];
    $commands[] = ['delete-record ' . $id, 'delete this reply'];
} else {
    $commands[] = ['delete-thread ' . $id . ' --inspect', 'list what a delete removes; changes nothing'];
    $commands[] = ['delete-thread ' . $id, 'delete the thread and its replies'];
    $commands[] = ['archive-thread ' . $id, 'archive the thread out of the live repository'];
}
$route = '/threads/' . ($isReply ? $threadId : $id);
if (HighTrafficRoute::canonical($route) !== null) {
    $commands[] = ['static-page-serving refresh ' . $route, $isReply ? "rebuild its thread's saved page" : 'rebuild its saved page'];
}
foreach ($commands as [$command, $does]) {
    fwrite(STDOUT, '  ./v3 ' . $command . "\n      " . $does . "\n");
}
