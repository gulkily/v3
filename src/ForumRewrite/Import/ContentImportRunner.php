<?php

declare(strict_types=1);

namespace ForumRewrite\Import;

use Closure;
use ForumRewrite\Support\ExecutionLock;
use RuntimeException;

/** Durable additive merge. The publisher runs under the same lock as normal forum writes. */
final class ContentImportRunner
{
    private readonly string $stateRoot;

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly ?Closure $checkpoint = null,
        private readonly ?Closure $progress = null,
        private readonly array $publicationContext = [],
        private readonly ?string $projectRoot = null,
        private readonly bool $withApprovals = false,
    ) {
        if (!is_dir($repositoryRoot . '/.git') || is_link($repositoryRoot . '/.git')) {
            throw new RuntimeException('Destination must be a Git checkout with a local .git directory.');
        }
        $this->stateRoot = $repositoryRoot . '/.git/instance-import';
    }

    public function run(?string $source, callable $publisher, bool $dryRun = false, string $sourceLabel = '', array $archiveExclusions = []): array
    {
        return (new ExecutionLock(dirname($this->databasePath) . '/forum-rewrite.lock'))->withExclusiveLock(function () use ($source, $publisher, $dryRun, $sourceLabel, $archiveExclusions): array {
            // A repository lock also serializes invocations with different database overrides.
            return (new ExecutionLock($this->repositoryRoot . '/.git/instance-import.lock'))->withExclusiveLock(function () use ($source, $publisher, $dryRun, $sourceLabel, $archiveExclusions): array {
                $pending = $this->stateRoot . '/pending.json';
                // Reuse signature checks saved beside the read model; planning would otherwise rerun GPG for each one.
                \ForumRewrite\Security\SignatureCheckCache::useBeside($this->databasePath);
                $scoreImport = new FastmodScoreImport($this->projectRoot ?? dirname(__DIR__, 3), $this->repositoryRoot);
                if ($dryRun) {
                    if ($source === null) {
                        throw new RuntimeException('Preview requires a source.');
                    }
                    $entries = (new ContentImportPlanner($this->withApprovals))->plan($source, $this->repositoryRoot);
                    $report = $this->report($entries, $sourceLabel, $archiveExclusions, true);
                    $scores = new FastmodScoreImport($this->projectRoot ?? dirname(__DIR__, 3), $this->repositoryRoot);
                    $supplement = $scores->read($source, $archiveExclusions);
                    $report['scores'] = $scores->process($supplement, $supplement['rows'] === [] ? [] : $scores->hashes($entries, $source, $this->repositoryRoot), true);
                    if ($report['scores']['status'] === 'rejected') $report['status'] = 'partial';
                    return $report;
                }
                \ForumRewrite\Host\HighTrafficSafety::beforeWrite($this->repositoryRoot, $this->databasePath, "records/post-retractions/import.txt");
                if (is_file($pending)) {
                    if ($source !== null) {
                        throw new RuntimeException('An interrupted import needs recovery. Run import-instance --resume with the same destination options first, or --cancel to discard it.');
                    }
                    $run = json_decode((string) file_get_contents($pending), true, 512, JSON_THROW_ON_ERROR);
                    if (($run['repository'] ?? null) !== $this->repositoryRoot || ($run['database'] ?? null) !== $this->databasePath
                        || ($run['publication_context'] ?? []) !== $this->publicationContext) {
                        throw new RuntimeException('Recovery destination does not match the saved import.');
                    }
                } else {
                    if ($source === null) {
                        throw new RuntimeException('No interrupted import to resume.');
                    }
                    $this->assertClean([]);
                    $this->say('Planning public records, dependencies, and conflicts...');
                    // Reading the local records comes first and takes a while on a large instance.
                    $this->say('Progress: plan');
                    $entries = (new ContentImportPlanner($this->withApprovals, fn (string $line) => $this->say($line)))->plan($source, $this->repositoryRoot);
                    $id = gmdate('YmdTHis') . '-' . bin2hex(random_bytes(6));
                    $directory = $this->stateRoot . '/' . $id;
                    $this->directory($directory);
                    $writes = [];
                    foreach ($entries as $path => $entry) {
                        if (in_array($entry['state'], ['import', 'conflict'], true)) {
                            $saved = $directory . '/' . $path;
                            $this->directory(dirname($saved));
                            if (!copy($source . '/' . $path, $saved) || hash_file('sha256', $saved) !== $entry['hash']) {
                                throw new RuntimeException('Source changed while preparing import: ' . $path);
                            }
                        }
                        if ($entry['state'] === 'import') {
                            $writes[$path] = $entry['hash'];
                        }
                    }
                    $run = [
                        'id' => $id, 'repository' => $this->repositoryRoot, 'database' => $this->databasePath,
                        'base_head' => trim($this->git(['rev-parse', 'HEAD'])), 'phase' => 'prepared',
                        'publication_context' => $this->publicationContext,
                        'writes' => $writes, 'report' => $this->report($entries, $sourceLabel, $archiveExclusions),
                    ];
                    $supplement = $scoreImport->read($source, $archiveExclusions);
                    $run['score_input'] = ['status' => $supplement['status'], 'reason' => $supplement['reason'] ?? ''];
                    if ($supplement['status'] === 'valid') {
                        $bytes = \ForumRewrite\Scoring\FastmodScoreTransfer::encode($supplement['rows']);
                        $saved = $directory . '/' . \ForumRewrite\Scoring\FastmodScoreTransfer::PATH;
                        if (file_put_contents($saved, $bytes) !== strlen($bytes)) throw new RuntimeException('Cannot save score recovery input.');
                        chmod($saved, 0600);
                        $run['score_input'] += ['hash' => hash('sha256', $bytes), 'database' => $scoreImport->databasePath()];
                    }
                    $run['report']['review_path'] = $directory;
                    $this->save($pending, $run);
                    $this->at('prepared');
                }
                $directory = $this->stateRoot . '/' . $run['id'];
                // Validate saved score bytes and destination before any content or score writes.
                $scoreInput = $run['score_input'] ?? ['status' => 'absent'];
                $supplement = ['status' => $scoreInput['status'], 'reason' => $scoreInput['reason'] ?? '', 'rows' => []];
                if ($scoreInput['status'] === 'valid') {
                    $saved = $directory . '/' . \ForumRewrite\Scoring\FastmodScoreTransfer::PATH;
                    if (($scoreInput['database'] ?? null) !== $scoreImport->databasePath()) throw new RuntimeException('Recovery score destination does not match the saved import.');
                    if (!is_file($saved) || is_link($saved) || hash_file('sha256', $saved) !== ($scoreInput['hash'] ?? null)) throw new RuntimeException('Saved score recovery payload is missing or changed.');
                    $supplement = $scoreImport->read($directory);
                    if ($supplement['status'] !== 'valid') throw new RuntimeException('Saved score recovery payload is invalid.');
                }
                $message = 'Import instance content (' . $run['id'] . ')';
                if ($run['phase'] === 'prepared') {
                    $head = trim($this->git(['rev-parse', 'HEAD']));
                    if ($head !== $run['base_head']) {
                        // Recover the narrow crash window after commit but before journal update.
                        if (trim($this->git(['log', '-1', '--format=%s'])) !== $message
                            || trim($this->git(['rev-parse', 'HEAD^'])) !== $run['base_head']) {
                            throw new RuntimeException('Repository changed during interrupted import; inspect saved run before recovery.');
                        }
                        $this->verifyWrites($run['writes']);
                    } else {
                        $this->assertClean($run['writes']);
                        $copied = 0;
                        $this->say('Installing ' . count($run['writes']) . ' record file(s)...');
                        $this->say('Progress: install 0/' . count($run['writes']));
                        foreach ($run['writes'] as $path => $hash) {
                            $target = $this->repositoryRoot . '/' . $path;
                            $this->assertSafeParents($path);
                            if (file_exists($target) || is_link($target)) {
                                if (is_link($target) || !is_file($target) || hash_file('sha256', $target) !== $hash) {
                                    throw new RuntimeException('Import-owned file diverged; preserving it: ' . $path);
                                }
                            } else {
                                $saved = $directory . '/' . $path;
                                if (!is_file($saved) || hash_file('sha256', $saved) !== $hash) {
                                    throw new RuntimeException('Recovery payload is missing or changed: ' . $path);
                                }
                                $this->directory(dirname($target), 0777);
                                $temporary = $this->stateRoot . '/copy.tmp';
                                if (stat(dirname($target))['dev'] !== stat($this->stateRoot)['dev']) {
                                    throw new RuntimeException('Atomic import requires records and .git on the same filesystem: ' . $path);
                                }
                                if (!copy($saved, $temporary) || hash_file('sha256', $temporary) !== $hash) {
                                    throw new RuntimeException('Unable to prepare complete import record: ' . $path);
                                }
                                $this->at('copy_prepared', $path);
                                if (!rename($temporary, $target)) {
                                    throw new RuntimeException('Unable to install import record: ' . $path);
                                }
                            }
                            $this->at('copied', $path);
                            if (++$copied % 100 === 0) {
                                $this->say('Installed ' . $copied . ' record files...');
                                $this->say('Progress: install ' . $copied . '/' . count($run['writes']));
                            }
                        }
                        $this->say('Progress: install ' . count($run['writes']) . '/' . count($run['writes']));
                        foreach (array_chunk(array_keys($run['writes']), 100) as $paths) {
                            $this->git(['add', '--', ...$paths]);
                        }
                        $this->at('staged');
                        if ($run['writes'] !== []) {
                            $this->say('Committing imported content...');
                            $this->say('Progress: commit');
                            $this->git(['commit', '-m', $message]);
                        }
                        $this->at('committed');
                    }
                    $run['commit'] = trim($this->git(['rev-parse', 'HEAD']));
                    $run['phase'] = 'publication';
                    $this->save($pending, $run);
                }
                $this->assertClean([]);
                $this->verifyWrites($run['writes']);
                $this->git(['merge-base', '--is-ancestor', $run['commit'], 'HEAD']);
                $this->at('before_scores');
                // Canonical bytes are already installed and verified under the writer lock.
                // Merge before publication so rebuild/offline consumers see the same scores.
                $run['report']['scores'] = $scoreImport->process($supplement,
                    $supplement['rows'] === [] ? [] : $scoreImport->hashes($run['report']['entries'], $this->repositoryRoot, $this->repositoryRoot, true), false);
                if ($run['report']['scores']['status'] === 'rejected') $run['report']['status'] = 'partial';
                $this->at('scores_merged');
                $this->save($pending, $run);
                // Publication is required even on duplicate-only runs and interrupted retries.
                $this->say('Refreshing read model and applicable offline data...');
                $this->say('Progress: publish');
                $publisher();
                $this->at('published');
                $run['phase'] = 'complete';
                $run['report']['commit'] = $run['commit'];
                // First in the file, so LastImportSummary's head read sees it: orders runs that finish in the same second.
                $this->save($directory . '/report.json', ['completed_at' => sprintf('%.6f', microtime(true))] + $run['report']);
                if (!unlink($pending)) {
                    throw new RuntimeException('Published successfully, but recovery journal could not be cleared.');
                }
                return $run['report'];
            });
        });
    }

    /**
     * Discard an interrupted import instead of resuming it. Only a run whose content is not yet
     * committed can be canceled: record files it installed are removed (a file that no longer
     * matches the import's bytes is kept), and the journal moves into the run's saved directory
     * as `canceled.json`, so the saved copies and the report stay available for review.
     *
     * @return array{id: string, removed: list<string>, kept: list<string>, saved: string}
     */
    public function cancel(): array
    {
        return (new ExecutionLock(dirname($this->databasePath) . '/forum-rewrite.lock'))->withExclusiveLock(function (): array {
            return (new ExecutionLock($this->repositoryRoot . '/.git/instance-import.lock'))->withExclusiveLock(function (): array {
                $pending = $this->stateRoot . '/pending.json';
                if (!is_file($pending)) {
                    throw new RuntimeException('No interrupted import to cancel.');
                }
                $run = json_decode((string) file_get_contents($pending), true, 512, JSON_THROW_ON_ERROR);
                if (($run['repository'] ?? null) !== $this->repositoryRoot) {
                    throw new RuntimeException('Cancel destination does not match the saved import.');
                }
                // Other writes may have committed since the interruption; only the import's own
                // commit (the crash window resume also recovers) means its content is in.
                $head = trim($this->git(['rev-parse', 'HEAD']));
                $committed = ($run['phase'] ?? '') !== 'prepared'
                    || ($head !== ($run['base_head'] ?? '')
                        && trim($this->git(['log', '-1', '--format=%s'])) === 'Import instance content (' . $run['id'] . ')');
                if ($committed) {
                    throw new RuntimeException('The interrupted import already committed its content; only publication is left. Use --resume to finish it.');
                }
                $removed = [];
                $kept = [];
                foreach (array_keys($run['writes'] ?? []) as $path) {
                    $path = (string) $path;
                    $this->assertSafeParents($path);
                    $target = $this->repositoryRoot . '/' . $path;
                    if (!file_exists($target) && !is_link($target)) {
                        continue;
                    }
                    if (trim($this->git(['ls-tree', '--name-only', 'HEAD', '--', $path])) !== '') {
                        $kept[] = $path;
                        continue;
                    }
                    if (is_link($target) || !is_file($target) || hash_file('sha256', $target) !== $run['writes'][$path]) {
                        $kept[] = $path;
                        continue;
                    }
                    $this->git(['rm', '--cached', '--quiet', '--ignore-unmatch', '--', $path]);
                    if (!unlink($target)) {
                        throw new RuntimeException('Unable to remove import-owned file: ' . $path);
                    }
                    $removed[] = $path;
                }
                $temporary = $this->stateRoot . '/copy.tmp';
                if (is_file($temporary)) {
                    unlink($temporary);
                }
                $directory = $this->stateRoot . '/' . $run['id'];
                $this->directory($directory);
                $run['phase'] = 'canceled';
                $run['canceled_at'] = gmdate('Y-m-d\TH:i:s\Z');
                $run['kept'] = $kept;
                $this->save($directory . '/canceled.json', $run);
                if (!unlink($pending)) {
                    throw new RuntimeException('Canceled, but the recovery journal could not be cleared.');
                }
                $this->say('Canceled interrupted import ' . $run['id'] . '; removed ' . count($removed) . ' installed record file(s).');
                return ['id' => (string) $run['id'], 'removed' => $removed, 'kept' => $kept, 'saved' => $directory];
            });
        });
    }

    private function report(array $entries, string $source, array $excluded, bool $preview = false): array
    {
        $counts = array_fill_keys(['import', 'duplicate', 'conflict', 'invalid', 'unsupported', 'excluded'], 0);
        $causes = [];
        $exclusions = [];
        foreach ($entries as $path => $entry) {
            $counts[$entry['state']]++;
            if ($entry['state'] === 'excluded') {
                $exclusions[$entry['reason']] = ($exclusions[$entry['reason']] ?? 0) + 1;
            }
            if (!in_array($entry['state'], ['conflict', 'invalid', 'unsupported'], true)) { continue; }
            $root = $entry['root_cause'] ?? $path;
            $cause = $entries[$root] ?? $entry;
            $causes[$root] ??= ['path' => $root, 'state' => $cause['state'], 'reason' => $cause['reason'], 'affected_count' => 0];
            $causes[$root]['affected_count']++;
        }
        ksort($causes);
        ksort($exclusions);
        return ['source' => $source, 'destination' => $this->repositoryRoot, 'preview' => $preview, 'with_approvals' => $this->withApprovals,
            'status' => $counts['conflict'] + $counts['invalid'] + $counts['unsupported'] > 0 ? 'partial' : 'complete',
            'counts' => $counts, 'excluded_archive_categories' => $excluded, 'entries' => $entries,
            'review_causes' => array_values($causes), 'exclusion_reasons' => $exclusions];
    }

    private function assertClean(array $owned): void
    {
        foreach (explode("\0", $this->git(['status', '--porcelain=v1', '-z', '--untracked-files=all'])) as $line) {
            if ($line === '') {
                continue;
            }
            $path = substr($line, 3);
            if (!isset($owned[$path]) || str_contains(substr($line, 0, 2), 'R') || str_contains(substr($line, 0, 2), 'C')) {
                throw new RuntimeException('Destination has unrelated pending changes; preserve or commit them before importing: ' . $path);
            }
        }
    }

    private function verifyWrites(array $writes): void
    {
        foreach ($writes as $path => $hash) {
            $this->assertSafeParents($path);
            $full = $this->repositoryRoot . '/' . $path;
            if (is_link($full) || !is_file($full) || hash_file('sha256', $full) !== $hash) {
                throw new RuntimeException('Import-owned record changed; automatic recovery stopped: ' . $path);
            }
        }
    }

    private function assertSafeParents(string $path): void
    {
        $parent = $this->repositoryRoot;
        foreach (explode('/', dirname($path)) as $part) {
            $parent .= '/' . $part;
            if (is_link($parent) || (file_exists($parent) && !is_dir($parent))) {
                throw new RuntimeException('Unsafe destination directory: ' . $parent);
            }
        }
    }

    private function git(array $arguments): string
    {
        $process = proc_open(['git', '-C', $this->repositoryRoot, ...$arguments], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start Git.');
        }
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Git ' . $arguments[0] . ' failed: ' . trim($error));
        }
        return $output;
    }

    private function directory(string $path, int $mode = 0700): void
    {
        if (!is_dir($path) && !mkdir($path, $mode, true)) {
            throw new RuntimeException('Unable to create import directory.');
        }
    }

    private function save(string $path, array $data): void
    {
        $temporary = $path . '.tmp';
        if (file_put_contents($temporary, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false
            || !rename($temporary, $path)) {
            throw new RuntimeException('Unable to persist import recovery state.');
        }
    }

    private function say(string $message): void
    {
        if ($this->progress !== null) { ($this->progress)($message); }
    }

    private function at(string $phase, string $path = ''): void
    {
        if ($this->checkpoint !== null) {
            ($this->checkpoint)($phase, $path);
        }
    }
}
