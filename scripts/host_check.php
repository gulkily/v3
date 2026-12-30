<?php

declare(strict_types=1);

// Run with ./v3 host check; all scripts: scripts/README.md. Reference: docs/reference/host_check.md.
require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\Host\HostCheck;
use ForumRewrite\Host\HostCheckClient;

$usage = "Usage: ./v3 host check --url=<site address> [--timeout=SECONDS]\n"
    . "       ./v3 host status\n"
    . "check asks the site at --url what its host allows after a response (work after the response, a detached worker, cron) and saves the result on that site.\n"
    . "status prints the result saved in this checkout.\n";
$url = null;
$timeout = 15;
$arguments = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--url=(.+)$/', $argument, $match) === 1) {
        $url = rtrim($match[1], '/');
    } elseif (preg_match('/^--timeout=(\d+)$/', $argument, $match) === 1) {
        $timeout = max(5, (int) $match[1]);
    } else {
        $arguments[] = $argument;
    }
}
$command = $arguments[0] ?? 'help';
if (in_array($command, ['help', '--help', '-h'], true)) { echo $usage; exit(0); }
if ($command === 'status' && count($arguments) === 1) {
    echo (new HostCheck(dirname(__DIR__)))->savedText();
    exit(0);
}
if ($command !== 'check' || count($arguments) > 1) {
    fwrite(STDERR, 'Unknown host command: ' . $command . "\n" . $usage);
    exit(1);
}
if ($url === null || preg_match('#^https?://[^/\s]+#', $url) !== 1) {
    fwrite(STDERR, "The check needs --url=<site address>, for example --url=https://zenmemes.com: it has to go through the web server.\n" . $usage);
    exit(1);
}

$result = (new HostCheckClient())->check($url, $timeout, static function (string $line): void { echo $line . "\n"; });
echo $result['text'];
exit($result['ok'] ? 0 : 1);
