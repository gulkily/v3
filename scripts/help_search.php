<?php

declare(strict_types=1);

// Run with ./v3 help <word>...; all scripts: scripts/README.md.
// Lists the ./v3 commands whose usage line or description has every word.
// The usage text arrives on stdin (the launcher owns it); descriptions come
// from the tables in scripts/README.md.

$words = array_values(array_filter(array_map(
    static fn (string $word): string => strtolower(trim($word)),
    array_slice($argv, 1),
), static fn (string $word): bool => $word !== ''));

if ($words === [] || in_array($words[0], ['-h', '--help'], true)) {
    fwrite(STDOUT, "Usage: ./v3 help [word ...]\n\nWith no word: every command. With words: the commands whose usage line or\ndescription (scripts/README.md) has every word.\n");
    exit(0);
}

$usage = [];
foreach (preg_split('/\R/', (string) stream_get_contents(STDIN)) ?: [] as $line) {
    if (trim($line) === '') {
        if ($usage !== []) break; // the command list ends at the first blank line; examples follow
        continue;
    }
    if (preg_match('/^\s*\.\/v3\s+(\S+)(?:\s+(\S+))?/', $line, $m) === 1) {
        $usage[] = ['line' => rtrim($line), 'name' => $m[1], 'subcommands' => explode('|', $m[2] ?? '')];
    }
}
if ($usage === []) {
    fwrite(STDERR, "No command list was given. Run ./v3 help <word>, not this script.\n");
    exit(1);
}

/** @return list<array{name:string, subcommand:?string, text:string}> */
function descriptions(string $readme): array
{
    $rows = [];
    foreach (preg_split('/\R/', $readme) ?: [] as $line) {
        $cells = array_map('trim', explode('|', trim($line, " |")));
        if (count($cells) < 3 || !str_contains($cells[1], './v3 ')) continue;
        // [text](address) reads as text.
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $cells[2]);
        preg_match_all('/`\.\/v3\s+([^`\s]+)(?:\s+([^`\s]+))?[^`]*`/', $cells[1], $commands, PREG_SET_ORDER);
        foreach ($commands as $command) {
            $subcommand = $command[2] ?? null;
            if ($subcommand !== null && str_starts_with($subcommand, '-')) $subcommand = null;
            $rows[] = ['name' => $command[1], 'subcommand' => $subcommand, 'text' => $text];
        }
    }
    return $rows;
}

$readmePath = dirname(__DIR__) . '/scripts/README.md';
$rows = is_file($readmePath) ? descriptions((string) file_get_contents($readmePath)) : [];

$found = 0;
foreach ($usage as $entry) {
    $texts = [];
    foreach ($rows as $row) {
        if ($row['name'] !== $entry['name']) continue;
        if ($row['subcommand'] !== null && !in_array($row['subcommand'], $entry['subcommands'], true)) continue;
        if (!in_array($row['text'], $texts, true)) $texts[] = $row['text'];
    }
    $haystack = strtolower($entry['line'] . "\n" . implode("\n", $texts));
    foreach ($words as $word) {
        if (!str_contains($haystack, $word)) continue 2;
    }
    $found++;
    $block = $entry['line'] . "\n";
    foreach ($texts as $text) $block .= '      ' . $text . "\n";
    // A reader that stops early (./v3 help word | head) closes the pipe; stop without a PHP notice.
    if (@fwrite(STDOUT, $block) === false) exit(0);
}

if ($found === 0) {
    fwrite(STDERR, 'No command matches: ' . implode(' ', $words) . "\nRun ./v3 help to see all commands.\n");
    exit(1);
}
