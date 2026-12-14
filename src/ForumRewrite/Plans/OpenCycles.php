<?php

declare(strict_types=1);

namespace ForumRewrite\Plans;

/**
 * Lists Railspike cycles that are not finished: a cycle under docs/plans/ (in its folder, or
 * flat in older plans) with a Step 1, 2 or 3 artifact and no Step 4 summary or one-shot record. Reads files only;
 * the Status: line is shown as written and decides the group.
 */
final class OpenCycles
{
    public const WAITING = 'waiting';
    public const APPROVED = 'approved';
    public const PARKED = 'parked';
    public const UNKNOWN = 'unknown';

    /** @return list<array{cycle:string,step:int,state:string,status:string,path:string,updated:string,branch:string}> */
    public static function scan(string $repoRoot, bool $withBranches = false): array
    {
        $plans = rtrim($repoRoot, '/') . '/docs/plans';
        $paths = [];
        foreach (array_merge(glob($plans . '/*/*.md') ?: [], glob($plans . '/*.md') ?: []) as $file) {
            $paths[] = substr($file, strlen($repoRoot) + 1);
        }
        $onHead = self::group($paths, true);
        $cycles = [];
        foreach ($onHead as $cycle => $info) {
            if ($info['closed']) {
                continue;
            }
            $status = self::statusLine((string) @file_get_contents($repoRoot . '/' . $info['path']));
            if (self::isClosed($status)) {
                continue;
            }
            $folder = substr_count($info['path'], '/') === 3 ? dirname($info['path']) : $info['path'];
            $cycles[$cycle] = self::entry($cycle, $info, $status, self::updated($repoRoot, $folder, 'HEAD'), '');
        }
        if ($withBranches) {
            foreach (self::branches($repoRoot) as $branch) {
                if (self::isAncestor($repoRoot, $branch)) {
                    continue; // already contained in what we are looking at
                }
                $branchPaths = self::git($repoRoot, ['ls-tree', '-r', '--name-only', $branch, '--', 'docs/plans']);
                foreach (self::group($branchPaths, true) as $cycle => $info) {
                    $head = $onHead[$cycle] ?? null;
                    if ($info['closed'] || ($head !== null && ($head['closed'] || $head['step'] >= $info['step']))) {
                        continue;
                    }
                    if (isset($cycles[$cycle]) && $cycles[$cycle]['branch'] !== '' && $cycles[$cycle]['step'] >= $info['step']) {
                        continue;
                    }
                    $status = self::statusLine(implode("\n", self::git($repoRoot, ['show', $branch . ':' . $info['path']])));
                    if (self::isClosed($status)) {
                        continue;
                    }
                    $cycles[$cycle] = self::entry($cycle, $info, $status, self::updated($repoRoot, $info['path'], $branch), $branch);
                }
            }
        }
        $list = array_values($cycles);
        usort($list, static fn (array $a, array $b): int => [$a['updated'], $a['cycle']] <=> [$b['updated'], $b['cycle']]);
        return $list;
    }

    /**
     * scan() for a web page: the result for the checkout's current commit is kept in
     * state/cache, so the Git history is read once per deploy, not on every visit.
     *
     * @return list<array{cycle:string,step:int,state:string,status:string,path:string,updated:string,branch:string}>
     */
    public static function cached(string $repoRoot, string $head): array
    {
        $file = rtrim($repoRoot, '/') . '/state/cache/open_cycles.txt';
        $saved = @file_get_contents($file);
        if (is_string($saved) && str_starts_with($saved, 'Head: ' . $head . "\n")) {
            return self::parse(substr($saved, strlen('Head: ' . $head . "\n")));
        }
        $cycles = self::scan($repoRoot);
        if (@is_dir(dirname($file)) || @mkdir(dirname($file), 0775, true)) {
            @file_put_contents($file . '.tmp', 'Head: ' . $head . "\n" . self::render($cycles, true));
            @rename($file . '.tmp', $file);
        }
        return $cycles;
    }

    /**
     * Reads back what render($cycles, true) printed.
     *
     * @return list<array{cycle:string,step:int,state:string,status:string,path:string,updated:string,branch:string}>
     */
    public static function parse(string $text): array
    {
        $cycles = [];
        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $block) {
            $fields = [];
            foreach (explode("\n", $block) as $line) {
                if (preg_match('/^([A-Z][a-z]+): ?(.*)$/', $line, $m) === 1) {
                    $fields[$m[1]] = $m[2];
                }
            }
            if (!isset($fields['Cycle'])) {
                continue;
            }
            $cycles[] = [
                'cycle' => $fields['Cycle'],
                'step' => (int) ($fields['Step'] ?? 0),
                'state' => $fields['State'] ?? self::UNKNOWN,
                'status' => ($fields['Status'] ?? '') === '(none)' ? '' : ($fields['Status'] ?? ''),
                'path' => $fields['Path'] ?? '',
                'updated' => $fields['Updated'] ?? '',
                'branch' => $fields['Branch'] ?? '',
            ];
        }
        return $cycles;
    }

    /** Group titles in display order. */
    public const GROUPS = [
        self::WAITING => 'Waiting on approval',
        self::APPROVED => 'Approved, not built',
        self::UNKNOWN => 'No Status line',
        self::PARKED => 'Parked',
    ];

    /**
     * Groups artifact paths by cycle. Folder layout: docs/plans/<cycle>/<cycle>_stepN_*.md.
     * Older flat layout (docs/plans/<cycle>_stepN_*.md) counts when $flat is true; a folder and
     * flat files with the same name are one cycle.
     *
     * @param list<string> $paths
     * Files in docs/plans/backlog/ are shelved proposals (shown as parked); docs/plans/archive/ is skipped.
     *
     * @return array<string,array{step:int,path:string,closed:bool,shelved:bool}>
     */
    public static function group(array $paths, bool $flat): array
    {
        $out = [];
        foreach ($paths as $path) {
            $parts = explode('/', $path);
            $shelved = false;
            if (count($parts) === 4 && $parts[0] === 'docs' && $parts[1] === 'plans' && $parts[2] === 'archive') {
                continue; // finished or retired plans
            } elseif (count($parts) === 4 && $parts[0] === 'docs' && $parts[1] === 'plans' && $parts[2] === 'backlog') {
                // Shelved proposals grouped by topic: the file name names the cycle.
                if (preg_match('/^(.+)_step[1-4]_[a-z_]+\.md$/', $parts[3], $m) !== 1) {
                    continue;
                }
                $cycle = $m[1];
                $shelved = true;
            } elseif (count($parts) === 4 && $parts[0] === 'docs' && $parts[1] === 'plans') {
                $cycle = $parts[2];
            } elseif ($flat && count($parts) === 3 && preg_match('/^(.+)_step[1-4]_[a-z_]+\.md$/', $parts[2], $m) === 1) {
                $cycle = $m[1];
            } else {
                continue;
            }
            $name = end($parts);
            $out[$cycle] ??= ['step' => 0, 'path' => '', 'closed' => false, 'shelved' => false];
            $out[$cycle]['shelved'] = $out[$cycle]['shelved'] || $shelved;
            if (preg_match('/_one_shot\.md$|_step4_implementation_summary\.md$/', $name) === 1) {
                $out[$cycle]['closed'] = true;
            } elseif (preg_match('/_step([1-3])_[a-z_]+\.md$/', $name, $m) === 1 && (int) $m[1] > $out[$cycle]['step']) {
                $out[$cycle]['step'] = (int) $m[1];
                $out[$cycle]['path'] = $path;
            }
        }
        return array_filter($out, static fn (array $i): bool => $i['closed'] || $i['step'] > 0);
    }

    public static function statusLine(string $markdown): string
    {
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            if (preg_match('/^\s*[-*>]?\s*\**Status\**:\**\s*(.+)$/i', $line, $m) === 1) {
                return trim(trim($m[1]), '*');
            }
        }
        return '';
    }

    /** A `closed: <reason>` Status (done without a Step 4 record, or superseded) ends the cycle. */
    public static function isClosed(string $status): bool
    {
        return preg_match('/(^|[;.]\s*)closed:/i', $status) === 1;
    }

    /** Decides the group from the Status: text for the given latest step. */
    public static function state(string $status, int $step): string
    {
        if ($status === '') {
            return self::UNKNOWN;
        }
        if (preg_match('/\bparked\b/i', $status) === 1) {
            return self::PARKED;
        }
        // A clause is about step N when it names it, or follows one that did ("Step 3 written …; approved …").
        $about = false;
        foreach (preg_split('/[;.]\s+|;/', $status) ?: [] as $clause) {
            if (self::mentionsStep($clause, $step)) {
                $about = true;
            } elseif (preg_match('/\bsteps?\s+\d/i', $clause) === 1) {
                $about = false;
            }
            if ($about && preg_match('/\bapproved\b/i', $clause) === 1
                && preg_match('/unapproved|not approved|awaiting/i', $clause) !== 1) {
                return self::APPROVED;
            }
        }
        return self::WAITING;
    }

    private static function mentionsStep(string $clause, int $step): bool
    {
        if (preg_match('/\bsteps?\s+' . $step . '\b/i', $clause) === 1) {
            return true;
        }
        if (preg_match_all('/\bsteps\s+(\d)\s*(?:–|-|to|and|through)\s*(\d)/iu', $clause, $all, PREG_SET_ORDER) > 0) {
            foreach ($all as $m) {
                if ($step >= (int) $m[1] && $step <= (int) $m[2]) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @param array{step:int,path:string,closed:bool,shelved:bool} $info */
    private static function entry(string $cycle, array $info, string $status, string $updated, string $branch): array
    {
        // A step written earlier than its last commit (moved, rescued) sorts by when it was written.
        if (preg_match('/\bwritten (\d{4}-\d{2}-\d{2})/', $status, $m) === 1 && ($updated === '' || $m[1] < $updated)) {
            $updated = $m[1];
        }
        return [
            'cycle' => $cycle,
            'step' => $info['step'],
            'state' => $info['shelved'] ? self::PARKED : self::state($status, $info['step']),
            'status' => $status,
            'path' => $info['path'],
            'updated' => $updated,
            'branch' => $branch,
        ];
    }

    private static function updated(string $repoRoot, string $path, string $rev): string
    {
        $line = self::git($repoRoot, ['log', '-1', '--no-merges', '--format=%cs', $rev, '--', $path]);
        return $line[0] ?? '';
    }

    private static function isAncestor(string $repoRoot, string $branch): bool
    {
        exec('git -C ' . escapeshellarg($repoRoot) . ' merge-base --is-ancestor ' . escapeshellarg($branch) . ' HEAD 2>/dev/null', $o, $code);
        return $code === 0;
    }

    /** @return list<string> */
    private static function branches(string $repoRoot): array
    {
        $current = self::git($repoRoot, ['symbolic-ref', '--quiet', '--short', 'HEAD'])[0] ?? '';
        $refs = self::git($repoRoot, ['for-each-ref', '--format=%(refname:short)', 'refs/remotes/origin/', 'refs/heads/']);
        return array_values(array_filter($refs, static fn (string $r): bool => $r !== $current && $r !== 'origin/HEAD' && $r !== 'origin'
            && $r !== 'origin/' . $current));
    }

    /** @param list<string> $args @return list<string> */
    private static function git(string $repoRoot, array $args): array
    {
        $command = 'git -C ' . escapeshellarg($repoRoot);
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }
        $output = [];
        exec($command . ' 2>/dev/null', $output);
        return array_values(array_filter($output, static fn (string $l): bool => $l !== ''));
    }

    /** @param list<array{cycle:string,step:int,state:string,status:string,path:string,updated:string,branch:string}> $cycles */
    public static function render(array $cycles, bool $text): string
    {
        if ($text) {
            $blocks = [];
            foreach ($cycles as $c) {
                $blocks[] = "Cycle: {$c['cycle']}\nStep: {$c['step']}\nState: {$c['state']}\nUpdated: {$c['updated']}\n"
                    . "Path: {$c['path']}\n" . ($c['branch'] !== '' ? "Branch: {$c['branch']}\n" : '')
                    . 'Status: ' . ($c['status'] === '' ? '(none)' : $c['status']) . "\n";
            }
            return count($cycles) . " open cycles, oldest first\n\n" . implode("\n", $blocks);
        }
        $out = '';
        foreach (self::GROUPS as $state => $title) {
            $group = array_values(array_filter($cycles, static fn (array $c): bool => $c['state'] === $state));
            if ($group === []) {
                continue;
            }
            $out .= $title . ' (' . count($group) . ")\n";
            foreach ($group as $c) {
                $where = $c['branch'] !== '' ? '  [' . $c['branch'] . ']' : '';
                $out .= sprintf("  %-10s  Step %d  %s%s\n", $c['updated'] ?: '?', $c['step'], $c['cycle'], $where);
                if ($c['status'] !== '') {
                    $out .= '              ' . mb_strimwidth($c['status'], 0, 110, '…') . "\n";
                }
            }
            $out .= "\n";
        }
        return $out === '' ? "No open cycles.\n" : $out;
    }
}
