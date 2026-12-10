<?php

declare(strict_types=1);

/*
 * Rough "how tangled is this file" scan for v3, using PHP's own tokenizer.
 * No dependencies. Prints a tab-separated table, worst first.
 *
 *   php complexity_scan.php code <repo root>        all non-test PHP files
 *   php complexity_scan.php templates <repo root>   templates/pages and templates/partials
 *
 * A decision point is if, elseif, for, foreach, while, case, catch, &&, ||, and, or,
 * ??, match or ?. A function's decision points include those of closures inside it.
 * The scores are weighted sums for ranking only; read the columns, not the score.
 */

if ($argc !== 3 || !in_array($argv[1], ['code', 'templates'], true)) {
    fwrite(STDERR, "usage: php complexity_scan.php code|templates <repo root>\n");
    exit(2);
}
[, $mode, $root] = $argv;
$root = rtrim($root, '/');

const DECISIONS = [T_IF, T_ELSEIF, T_FOR, T_FOREACH, T_WHILE, T_CASE, T_CATCH, T_BOOLEAN_AND,
    T_BOOLEAN_OR, T_LOGICAL_AND, T_LOGICAL_OR, T_COALESCE, T_MATCH];
const SUPERGLOBAL = '/^\$(_GET|_POST|_SERVER|_REQUEST|_COOKIE|_SESSION|_FILES|_ENV|GLOBALS)$/';

$rows = $mode === 'code' ? scanCode($root) : scanTemplates($root);
usort($rows, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
echo implode("\t", array_keys($rows[0])), "\n";
foreach ($rows as $row) {
    echo implode("\t", $row), "\n";
}

/** @return list<array<string, int|float|string>> */
function scanCode(string $root): array
{
    $rows = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = $file->getPathname();
        if (!str_ends_with($path, '.php') || preg_match('#/(vendor|node_modules|\.git|tests)/#', $path)) {
            continue;
        }
        $relative = substr($path, strlen($root) + 1);
        $source = (string) file_get_contents($path);
        $m = codeMetrics($source);
        $over80 = count(array_filter($m['functions'], static fn (array $f): bool => $f['lines'] > 80));
        $over25 = count(array_filter($m['functions'], static fn (array $f): bool => $f['decisions'] > 25));
        $longest = maxBy($m['functions'], 'lines');
        $busiest = maxBy($m['functions'], 'decisions');
        // Request data read outside the HTTP layer, and exit outside scripts, count against a file.
        $superglobals = preg_match('#/(Http|Host)/#', $relative) ? 0 : $m['superglobals'];
        $exits = str_starts_with($relative, 'src/') ? $m['exits'] : 0;
        $score = $m['lines'] / 500 + $longest['lines'] / 100 + $busiest['decisions'] / 20
            + max(0, $m['nesting'] - 3) + $m['decisions'] / 200 + $superglobals / 4 + $exits / 3
            + $over80 / 2 + $over25 / 2;
        $rows[] = [
            'score' => round($score, 1),
            'file' => $relative,
            'lines' => $m['lines'],
            'functions' => count($m['functions']),
            'longest_function' => $longest['name'],
            'longest_lines' => $longest['lines'],
            'busiest_function' => $busiest['name'],
            'busiest_decisions' => $busiest['decisions'],
            'max_nesting' => $m['nesting'],
            'decisions' => $m['decisions'],
            'functions_over_80_lines' => $over80,
            'functions_over_25_decisions' => $over25,
            'superglobal_reads' => $m['superglobals'],
            'exits' => $m['exits'],
        ];
    }

    return $rows;
}

/** @return array{lines:int, decisions:int, nesting:int, superglobals:int, exits:int, functions:list<array{name:string, lines:int, decisions:int}>} */
function codeMetrics(string $source): array
{
    $tokens = token_get_all($source);
    $count = count($tokens);
    $m = ['lines' => substr_count($source, "\n") + 1, 'decisions' => 0, 'nesting' => 0,
        'superglobals' => 0, 'exits' => 0, 'functions' => []];
    $open = [];        // functions whose body is open: name, start line, brace level, decisions, nesting base
    $pending = null;   // a `function` keyword whose body has not opened yet
    $braces = 0;
    $depth = 0;
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (is_array($token)) {
            [$id, $text, $line] = $token;
            if (in_array($id, DECISIONS, true)) {
                $m['decisions']++;
                foreach (array_keys($open) as $k) {
                    $open[$k]['decisions']++;
                }
            } elseif ($id === T_VARIABLE && preg_match(SUPERGLOBAL, $text)) {
                $m['superglobals']++;
            } elseif ($id === T_EXIT) {
                $m['exits']++;
            } elseif ($id === T_FUNCTION) {
                $name = '{closure}';
                for ($j = $i + 1; $j < min($count, $i + 6); $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $name = $tokens[$j][1];
                        break;
                    }
                    if ($tokens[$j] === '(') {
                        break;
                    }
                }
                $pending = ['name' => $name, 'start' => $line];
            } elseif ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $braces++;
                $depth++;
            }
            continue;
        }
        if ($token === '?') {
            $m['decisions']++;
            foreach (array_keys($open) as $k) {
                $open[$k]['decisions']++;
            }
        } elseif ($token === ';' && $pending !== null) {
            $pending = null; // abstract or interface method: no body
        } elseif ($token === '{') {
            $braces++;
            if ($pending !== null) {
                $open[] = $pending + ['braces' => $braces, 'decisions' => 1, 'base' => $depth];
                $pending = null;
            }
            $depth++;
            // Nesting counts from the innermost function body, or from the file for top-level code.
            $base = $open !== [] ? end($open)['base'] + 1 : 0;
            $m['nesting'] = max($m['nesting'], $depth - $base);
        } elseif ($token === '}') {
            if ($open !== [] && end($open)['braces'] === $braces) {
                $function = array_pop($open);
                $m['functions'][] = [
                    'name' => $function['name'],
                    'lines' => lastLine($tokens, $i) - $function['start'] + 1,
                    'decisions' => $function['decisions'],
                ];
            }
            $braces--;
            $depth--;
        }
    }

    return $m;
}

/** @return list<array<string, int|float|string>> */
function scanTemplates(string $root): array
{
    $rows = [];
    foreach (['templates/pages', 'templates/partials'] as $directory) {
        foreach (glob($root . '/' . $directory . '/*.php') ?: [] as $path) {
            $source = (string) file_get_contents($path);
            $m = templateMetrics($source);
            $score = $m['decisions'] / 25 + max(0, $m['nesting'] - 2) + $m['assignments'] / 20
                + $m['functions'] / 2 + $m['new'] / 2 + $m['static_calls'] / 6 + $m['longest_php_block'] / 40
                + $m['superglobals'] + $m['switches'] / 2 + $m['inline_js_css'] / 4 + $m['lines'] / 250;
            $rows[] = ['score' => round($score, 1), 'file' => substr($path, strlen($root) + 1)]
                + ['decisions_per_100_lines' => (int) round($m['decisions'] * 100 / max(1, $m['lines']))]
                + $m;
        }
    }

    return $rows;
}

/** @return array<string, int> */
function templateMetrics(string $source): array
{
    $tokens = token_get_all($source);
    $count = count($tokens);
    $m = ['lines' => substr_count($source, "\n") + 1, 'decisions' => 0, 'loops' => 0, 'nesting' => 0,
        'switches' => 0, 'assignments' => 0, 'functions' => 0, 'new' => 0, 'static_calls' => 0,
        'longest_php_block' => 0, 'html_chunks' => 0, 'inline_js_css' => 0, 'superglobals' => 0];
    $depth = 0;
    $phpStart = null;
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            if ($token === '{') {
                $m['nesting'] = max($m['nesting'], ++$depth);
            } elseif ($token === '}') {
                $depth--;
            } elseif ($token === '?') {
                $m['decisions']++;
            } elseif ($token === '=') {
                $m['assignments']++;
            }
            continue;
        }
        [$id, $text, $line] = $token;
        if (in_array($id, [T_IF, T_ELSEIF, T_CASE, T_BOOLEAN_AND, T_BOOLEAN_OR, T_COALESCE, T_MATCH], true)) {
            $m['decisions']++;
        } elseif (in_array($id, [T_FOR, T_FOREACH, T_WHILE], true)) {
            $m['loops']++;
            $m['decisions']++;
        } elseif ($id === T_FUNCTION || $id === T_FN) {
            $m['functions']++;
        } elseif ($id === T_NEW) {
            $m['new']++;
        } elseif ($id === T_DOUBLE_COLON) {
            $m['static_calls']++;
        } elseif ($id === T_INLINE_HTML) {
            if (trim($text) !== '') {
                $m['html_chunks']++;
            }
            if (preg_match('/<script\b(?![^>]*\bsrc=)|<style\b|\son\w+=|style="/i', $text)) {
                $m['inline_js_css']++;
            }
        } elseif ($id === T_VARIABLE && preg_match(SUPERGLOBAL, $text)) {
            $m['superglobals']++;
        } elseif ($id === T_OPEN_TAG) {
            $phpStart = $line;
        } elseif ($id === T_CLOSE_TAG && $phpStart !== null) {
            $m['longest_php_block'] = max($m['longest_php_block'], $line - $phpStart + 1);
            $phpStart = null;
        } elseif (in_array($id, [T_ENDIF, T_ENDFOREACH, T_ENDFOR, T_ENDWHILE, T_ENDSWITCH], true)) {
            $depth--;
        }
        if ($id === T_SWITCH) {
            $m['switches']++;
        }
        // Alternative syntax (`if (...):`) opens a block the same way a brace does.
        if (in_array($id, [T_IF, T_FOREACH, T_FOR, T_WHILE, T_SWITCH], true) && opensAlternativeBlock($tokens, $i)) {
            $m['nesting'] = max($m['nesting'], ++$depth);
        }
    }
    if ($phpStart !== null) {
        $m['longest_php_block'] = max($m['longest_php_block'], $m['lines'] - $phpStart + 1);
    }

    return $m;
}

/** @param list<mixed> $tokens */
function opensAlternativeBlock(array $tokens, int $i): bool
{
    $count = count($tokens);
    $parens = 0;
    for ($j = $i + 1; $j < $count; $j++) {
        if ($tokens[$j] === '(') {
            $parens++;
        } elseif ($tokens[$j] === ')' && --$parens === 0) {
            break;
        }
    }
    for ($k = $j + 1; $k < $count && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE; $k++) {
    }

    return $k < $count && $tokens[$k] === ':';
}

/** @param list<mixed> $tokens */
function lastLine(array $tokens, int $i): int
{
    for ($j = $i; $j >= 0; $j--) {
        if (is_array($tokens[$j])) {
            return $tokens[$j][2] + substr_count($tokens[$j][1], "\n");
        }
    }

    return 0;
}

/**
 * @param list<array{name:string, lines:int, decisions:int}> $functions
 * @return array{name:string, lines:int, decisions:int}
 */
function maxBy(array $functions, string $key): array
{
    $best = ['name' => '', 'lines' => 0, 'decisions' => 0];
    foreach ($functions as $function) {
        if ($function[$key] > $best[$key]) {
            $best = $function;
        }
    }

    return $best;
}
