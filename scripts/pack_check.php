<?php

declare(strict_types=1);

// Run with ./v3 pack check [path]; all scripts: scripts/README.md.
// Reads a site pack without a server and says what it found, or each problem with its
// file and line. Exit status: 0 usable, 1 problems, 2 usage. Format: docs/reference/site_pack.md.

require dirname(__DIR__) . '/autoload.php';

use ForumRewrite\SitePack;

$args = array_slice($argv, 1);
$command = array_shift($args) ?? '';
$path = array_shift($args);
if ($command === 'check' && $path === null) {
    // No path: the pack this checkout is set to use.
    $path = \ForumRewrite\Support\DeploymentSettings::value('FORUM_SITE_PACK');
    if ($path !== null && !str_starts_with($path, '/')) $path = dirname(__DIR__) . '/' . $path;
}

if ($command !== 'check' || $path === null || $path === '' || $args !== []) {
    fwrite(STDERR, "Usage:\n  ./v3 pack check [path to the pack folder]   (default: FORUM_SITE_PACK)\n\nFormat: docs/reference/site_pack.md\n");
    exit(2);
}

$pack = SitePack::fromDirectory($path);
$lines = ['Pack: ' . $pack->path()];

if ($pack->isUsable()) {
    $profile = $pack->profile();
    $lines[] = 'Status: ok';
    $lines[] = 'Site-ID: ' . $profile['name'];
    $lines[] = 'Display-Name: ' . $profile['displayName'];
    $lines[] = 'Default-Theme: ' . $profile['defaultTheme']
        . (isset($profile['autoThemes']) ? ' (Auto: ' . $profile['autoThemes']['light'] . ' / ' . $profile['autoThemes']['dark'] . ')' : '');
    foreach ($pack->themes() as $theme) {
        $lines[] = 'Theme: ' . $theme['name'] . ' | ' . $theme['label'] . ' | ' . $theme['mode']
            . ($theme['counterpart'] !== null ? ' | ' . $theme['counterpart'] : '')
            . ' (themes/' . $theme['stylesheet'] . '.css)';
    }
    $builtIns = array_values(array_diff($profile['permittedThemes'], ['auto'], array_map(static fn (array $t): string => $t['name'], $pack->themes())));
    $lines[] = 'Built-in themes: ' . ($builtIns === [] ? 'none' : implode(', ', $builtIns));
    $about = $pack->about();
    $lines[] = 'About: ' . ($about === null ? 'none (about.txt absent)' : count($about['paragraphs']) . ' paragraph(s), ' . count($about['links']) . ' link(s)');
    $lines[] = 'Favicon: ' . ($pack->value('Favicon') ?? 'none');
    $lines[] = 'Search indexing: ' . ($pack->searchIndexing() ? 'on' : 'off (robots.txt disallows all; pages send noindex)');
    foreach ($pack->fonts() as $font) {
        $lines[] = 'Font: ' . $font['family'] . ' | fonts/' . $font['file'] . ' | ' . $font['weight'] . ' | ' . $font['style']
            . ' (licence ' . $font['licence'] . ')';
    }
    if ($pack->fonts() === []) $lines[] = 'Fonts: none (the site uses the system font stack)';
    $lines[] = 'Assets: ' . implode(', ', $pack->assets());
} else {
    $lines[] = 'Status: ' . count($pack->problems()) . ' problem(s); the site would show plain until they are fixed';
    foreach ($pack->problems() as $problem) {
        $lines[] = 'Problem: ' . $problem;
    }
}
foreach ($pack->warnings() as $warning) {
    $lines[] = 'Warning: ' . $warning;
}
$lines[] = 'Commit: ' . ($pack->commit() ?? 'none (not a Git checkout)');

fwrite(STDOUT, implode("\n", $lines) . "\n");
exit($pack->isUsable() ? 0 : 1);
