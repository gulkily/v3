<?php

declare(strict_types=1);

// Run with ./v3 plans; all scripts: scripts/README.md.

require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\Plans\OpenCycles;

$args = array_slice($argv, 1);
$command = array_shift($args) ?? '';
$root = dirname(__DIR__);
$text = false;
$branches = false;
foreach ($args as $arg) {
    if ($arg === '--text') {
        $text = true;
    } elseif ($arg === '--branches') {
        $branches = true;
    } elseif (str_starts_with($arg, '--repository-root=')) {
        $root = substr($arg, 18);
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}
if ($command !== 'open') {
    fwrite(STDERR, "Usage: ./v3 plans open [--text] [--branches] [--repository-root=PATH]\n"
        . "Lists Railspike cycles with a Step 1-3 and no Step 4 summary or one-shot record, oldest first.\n");
    exit($command === '' || $command === '--help' || $command === '-h' ? 0 : 2);
}
if (!is_dir($root . '/docs/plans')) {
    fwrite(STDERR, "No docs/plans directory under {$root}\n");
    exit(1);
}
echo OpenCycles::render(OpenCycles::scan($root, $branches), $text);
