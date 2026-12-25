<?php

declare(strict_types=1);

// Run with ./v3 toys check [path]; all scripts: scripts/README.md.
// Reads a toy pack without a server and says what it found, or each problem with its file
// and line. Exit status: 0 usable, 1 problems, 2 usage. Format: docs/reference/toy_pack.md.

require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\ToyPack;

$args = array_slice($argv, 1);
$command = array_shift($args) ?? '';
$path = array_shift($args);
$paths = $command !== 'check' || $path === '' ? [] : ($path !== null ? [$path] : \ForumRewrite\ActiveToyPacks::sources());

if ($paths === [] || $args !== []) {
    fwrite(STDERR, "Usage:\n  ./v3 toys check [path to the pack folder]   (default: FORUM_TOY_PACKS)\n\nFormat: docs/reference/toy_pack.md\n");
    exit(2);
}

$ok = true;
foreach ($paths as $index => $path) {
    $pack = ToyPack::fromFolder($path);
    $ok = $ok && $pack->isUsable();
    $lines = ['Pack: ' . $pack->path()];
    $lines[] = 'Status: ' . ($pack->isUsable() ? 'ok' : count($pack->problems()) . ' problem(s); the pack is left out until they are fixed');
    foreach ($pack->problems() as $problem) $lines[] = 'Problem: ' . $problem;
    if ($pack->isUsable()) {
        foreach ($pack->toys() as $toy) {
            $lines[] = 'Toy: ' . $toy['slug'] . ' | ' . $toy['name'] . ' | ' . $toy['entry'] . ' | ' . $toy['icon'] . ' | ' . $toy['description'];
            $lines[] = 'Size: ' . number_format(strlen($pack->document($toy['slug'])) / 1024) . ' KB';
            if ($pack->externalHosts($toy['slug']) !== []) {
                $lines[] = 'Loads from: ' . implode(', ', $pack->externalHosts($toy['slug'])) . ' (not offline)';
            }
        }
        foreach ($pack->licenses() as $license) {
            $lines[] = 'License: ' . $license['covers'] . ' | ' . $license['licence'] . ' | ' . $license['file'];
        }
    }
    $lines[] = 'Commit: ' . ($pack->commit() ?? 'none (not a Git checkout)');
    fwrite(STDOUT, ($index > 0 ? "\n" : '') . implode("\n", $lines) . "\n");
}
exit($ok ? 0 : 1);
