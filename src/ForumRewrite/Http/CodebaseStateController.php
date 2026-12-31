<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Images\ImageBackup;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\ReadModel\ReadModelStaleMarker;
use ForumRewrite\SiteConfig;
use ForumRewrite\Support\ByteSize;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\Support\OperatorStatusCollector;
use ForumRewrite\Support\RequestTiming;
use ForumRewrite\Tools\ToolsPageSupport;
use PDO;

/**
 * Eighth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md
 * and docs/plans/codebase_cleanup_audit_findings_v1.md): /tools/codebase/,
 * the last of the /tools/* pages. Deferred from the "simple /tools pages"
 * slice for its half-dozen collaborators - the most of any page in that
 * group, though each individual piece turned out small once traced.
 *
 * ExecutionLock and ReadModelStaleMarker are passed in already-constructed
 * (Application's own executionLock()/staleMarker() build a fresh instance
 * on every call already - no cache to preserve by passing a closure
 * instead). latestRepositoryCommit() and readMetadata() moved to
 * ReadModelMetadata alongside its existing repositoryHead()/
 * repositoryShortCommit() - readModelTableExists()/readModelRowCounts()
 * had no callers left outside this page and moved here wholesale.
 *
 * apiStatus() (added for the /api/read_model_status slice - see
 * docs/plans/codebase_cleanup_audit_plan_v1.md) is the plain-text twin of
 * render(): same read-model/staleness/lock domain, so it lives here rather
 * than with the unrelated /api text formatters in ApiTextController. Both
 * surfaces use OperatorStatusCollector so CLI and web health terminology
 * cannot drift.
 */
final class CodebaseStateController
{
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly string $queuePath,
        private readonly ExecutionLock $executionLock,
        private readonly ReadModelStaleMarker $staleMarker,
        private readonly string $projectRoot,
    ) {
    }

    public function render(): string
    {
        return $this->routeServices->renderPageTemplate(
            'codebase_state.php',
            [
                'state' => $this->collectState(),
                'toolNavOptions' => ToolsPageSupport::navOptions('codebase'),
                'siteName' => SiteConfig::displayName(),
                'admins' => ToolsPageSupport::fetchSeedApprovedUsers($this->routeServices->pdo()),
                'sitePack' => self::sitePackState(),
                'toyPacks' => self::toyPackState($this->projectRoot . '/public'),
                'recentRebuilds' => self::rebuildLines((new \ForumRewrite\ReadModel\RebuildLog($this->databasePath))->entries(20)),
                'rebuildCounts' => (new \ForumRewrite\ReadModel\RebuildLog($this->databasePath))->countsByReason(time() - 7 * 86400),
                'hostCheck' => (new \ForumRewrite\Host\HostCheck($this->projectRoot))->saved(),
                'slowPages' => self::slowPageLines(RequestTiming::slowPages($this->projectRoot, 20)),
            ],
            'System status',
            'tools',
        );
    }

    public function apiStatus(): string
    {
        $snapshot = $this->operatorStatus()->collect();
        $readModel = $snapshot['read_model'];
        $taskQueue = $snapshot['task_queue'];

        return 'status=' . $readModel['status'] . "\n"
            . 'schema_version=' . $readModel['schema_version'] . "\n"
            . 'expected_schema_version=' . $readModel['expected_schema_version'] . "\n"
            . 'schema_fingerprint=' . $readModel['schema_fingerprint'] . "\n"
            . 'expected_schema_fingerprint=' . $readModel['expected_schema_fingerprint'] . "\n"
            . 'repository_root=' . $readModel['repository_root'] . "\n"
            . 'repository_head=' . $readModel['repository_head'] . "\n"
            . 'current_repository_head=' . $readModel['current_repository_head'] . "\n"
            . 'rebuilt_at=' . $readModel['rebuilt_at'] . "\n"
            . 'lock_status=' . $readModel['lock_status'] . "\n"
            . 'stale_marker=' . $readModel['stale_marker'] . "\n"
            . 'stale_reason=' . $readModel['stale_reason'] . "\n"
            . 'stale_commit_sha=' . $readModel['stale_commit_sha'] . "\n"
            . 'rebuild_reason=' . $readModel['rebuild_reason'] . "\n"
            . 'commits_capability=' . $readModel['commits_capability'] . "\n"
            . 'rebuild_required=' . ($readModel['status'] === 'ready' ? 'no' : 'yes') . "\n"
            . 'task_queue_status=' . $taskQueue['status'] . "\n"
            . 'task_queue_queued=' . $taskQueue['queued'] . "\n"
            . 'task_queue_running=' . $taskQueue['running'] . "\n"
            . 'task_queue_failed=' . $taskQueue['failed'] . "\n"
            . 'task_queue_executor_status=' . $taskQueue['executor_status'] . "\n"
            . 'automatic_recovery_status=' . $taskQueue['automatic_recovery_status'] . "\n"
            . 'automatic_recovery_launch_status=' . $taskQueue['automatic_recovery_launch_status'] . "\n"
            . 'rebuild_task_status=' . $taskQueue['rebuild_task_status'] . "\n"
            . implode('', array_map(
                static fn (array $line): string => 'rebuild_log=' . $line['at'] . ' ' . $line['summary'] . "\n",
                self::rebuildLines((new \ForumRewrite\ReadModel\RebuildLog($this->databasePath))->entries(5)),
            ));
    }

    /**
     * One line per rebuild-log entry, newest first.
     *
     * @param list<array<string, string>> $entries
     * @return list<array{at: string, summary: string, unplanned: bool}>
     */
    private static function rebuildLines(array $entries): array
    {
        $lines = [];
        foreach ($entries as $entry) {
            $parts = [$entry['Event'] ?? '-', $entry['Reason'] ?? '-'];
            if (($entry['Stale-Reason'] ?? '-') !== '-') {
                $parts[] = 'marker ' . $entry['Stale-Reason'] . (($entry['Stale-Message'] ?? '-') !== '-' ? ' (' . $entry['Stale-Message'] . ')' : '');
            }
            foreach (['Update' => '', 'Cause' => '', 'Then' => '', 'Path' => '', 'Chosen' => '', 'Ran-In' => '', 'Target' => '', 'Duration-Ms' => ' ms', 'Error' => ''] as $key => $unit) {
                if (($entry[$key] ?? '-') !== '-') {
                    $parts[] = $entry[$key] . $unit;
                }
            }
            $lines[] = [
                'at' => $entry['At'] ?? '-',
                'summary' => implode(' · ', $parts),
                'unplanned' => \ForumRewrite\ReadModel\RebuildLog::unplanned($entry),
            ];
        }

        return $lines;
    }

    /**
     * @param list<array<string, string>> $entries
     * @return list<array{at: string, summary: string}>
     */
    private static function slowPageLines(array $entries): array
    {
        $lines = [];
        foreach ($entries as $entry) {
            $lines[] = [
                'at' => $entry['At'] ?? '-',
                'summary' => implode(' · ', array_filter([
                    ($entry['Method'] ?? 'GET') . ' ' . ($entry['Path'] ?? '-'),
                    ($entry['Total-Ms'] ?? '?') . ' ms',
                    $entry['Served-By'] ?? '',
                    ($entry['Cookies'] ?? 'no') === 'yes' ? 'with cookies' : 'no cookies',
                    $entry['Steps'] ?? '',
                ], static fn (string $part): bool => $part !== '' && $part !== '-')),
            ];
        }

        return $lines;
    }

    /**
     * @return array<string, mixed>
     */
    private function collectState(): array
    {
        $snapshot = RequestTiming::measure('status_collect', fn () => $this->operatorStatus()->collect());
        $readModel = $snapshot['read_model'];
        $rowCounts = [];

        if ($readModel['database_exists']) {
            try {
                $pdo = $this->routeServices->pdo();
                $rowCounts = RequestTiming::measure('status_rows', fn () => $this->readModelRowCounts($pdo));
            } catch (\Throwable) {
                $rowCounts = [];
            }
        }

        $overallStatus = $readModel['freshness_status'] === 'ready' ? 'ready' : 'stale';
        if ($readModel['lock_status'] === 'locked') {
            $overallStatus = 'locked';
        } elseif (!$readModel['database_exists'] || !$readModel['metadata_readable']) {
            $overallStatus = 'configuration issue';
        }

        $appCommit = $this->codebaseGitValue(['rev-parse', '--verify', 'HEAD']);

        return [
            'overall_status' => $overallStatus,
            'app_version' => $appCommit,
            'codebase' => [
                'Commit' => $appCommit,
                'Branch' => $this->codebaseGitValue(['symbolic-ref', '--quiet', '--short', 'HEAD'], 'detached or unavailable'),
                'Latest commit' => $this->codebaseGitValue(['log', '-1', '--format=%cI%x20%s']),
                'Working tree' => RequestTiming::measure('status_worktree', fn () => $this->codebaseGitValue(['status', '--porcelain', '--untracked-files=normal'], 'unavailable', 'clean', true)),
            ],
            'repository' => [
                'root_label' => basename($this->repositoryRoot),
                'git_exists' => is_dir($this->repositoryRoot . '/.git') ? 'yes' : 'no',
                'records_exists' => is_dir($this->repositoryRoot . '/records') ? 'yes' : 'no',
                'head' => $readModel['current_repository_head'],
                'short_head' => ReadModelMetadata::repositoryShortCommit($this->repositoryRoot),
                'latest_commit' => ReadModelMetadata::latestRepositoryCommit($this->repositoryRoot),
            ],
            'read_model' => [
                'database_label' => basename($this->databasePath),
                'database_exists' => $readModel['database_exists'] ? 'yes' : 'no',
                'metadata_status' => $readModel['metadata_readable'] ? 'readable' : 'unreadable',
                'schema_version' => $readModel['schema_version'],
                'expected_schema_version' => $readModel['expected_schema_version'],
                'schema_fingerprint' => $readModel['schema_fingerprint'],
                'expected_schema_fingerprint' => $readModel['expected_schema_fingerprint'],
                'repository_root' => $readModel['repository_root'],
                'repository_head' => $readModel['repository_head'],
                'current_repository_head' => $readModel['current_repository_head'],
                'rebuilt_at' => $readModel['rebuilt_at'],
                'rebuild_reason' => $readModel['rebuild_reason'],
                'lock_status' => $readModel['lock_status'],
                'stale_marker' => $readModel['stale_marker'],
                'stale_reason' => $readModel['stale_reason'],
                'stale_commit_sha' => $readModel['stale_commit_sha'],
                'row_counts' => $rowCounts,
            ],
            'sizes' => RequestTiming::measure('status_sizes', fn () => $this->sizes()),
            'downloads' => RequestTiming::measure('status_downloads', fn () => $this->downloads()),
        ];
    }

    /**
     * Archives are built on request, so their size is the cached build for
     * the current revision when one exists (null shows "built on request").
     * The source still names the command for that cache slot, so anyone can
     * check it once the archive has been built.
     *
     * @return list<array{href: string, label: string, bytes: ?int, on_request: bool, source: string}>
     */
    private function downloads(): array
    {
        $backup = new ImageBackup($this->repositoryRoot, $this->databasePath, $this->projectRoot);
        $downloads = [];
        foreach (['tar.gz' => 'Content repository (.tar.gz)', 'zip' => 'Content repository (.zip)'] as $kind => $label) {
            $cached = $backup->cachedArchive($kind);
            $downloads[] = [
                'href' => '/downloads/repository.' . $kind,
                'label' => $label,
                'bytes' => $cached['bytes'],
                'on_request' => true,
                'source' => $cached['path'] !== null
                    ? 'stat -c %s state/cache/' . $cached['path']
                    : 'stat -c %s state/cache/' . \ForumRewrite\Images\ArchiveCache::DIRECTORY . '/*/archive.' . $kind,
            ];
        }
        $downloads[] = [
            'href' => '/downloads/read_model.sqlite3',
            'label' => 'SQLite index database',
            'bytes' => ByteSize::file($this->databasePath),
            'on_request' => false,
            'source' => 'stat -c %s state/cache/' . basename($this->databasePath),
        ];

        return $downloads;
    }

    /**
     * Sources use the same relative state/... labels as the rest of the page
     * so no absolute deploy path is printed.
     *
     * @return array<string, array{bytes: ?int, source: string}>
     */
    private function sizes(): array
    {
        $database = 'state/cache/' . basename($this->databasePath);

        return [
            'Read-model database' => [
                'bytes' => ByteSize::file($this->databasePath),
                'source' => 'stat -c %s ' . $database,
            ],
            'Content records (committed)' => [
                'bytes' => ByteSize::trackedTree($this->repositoryRoot, 'records'),
                'source' => 'git -C state/local_repository ls-tree -r -l HEAD -- records',
            ],
            'Content repository Git store' => [
                'bytes' => ByteSize::gitStore($this->repositoryRoot),
                'source' => 'git -C state/local_repository count-objects -v',
            ],
            'App checkout Git store' => [
                'bytes' => ByteSize::gitStore($this->projectRoot),
                'source' => 'git count-objects -v',
            ],
        ];
    }

    /** @param list<string> $arguments git arguments; each is shell-escaped */
    private function codebaseGitValue(array $arguments, string $fallback = 'unavailable', string $empty = 'unavailable', bool $status = false): string
    {
        // A .git file is valid for linked worktrees and submodules. Do not
        // accidentally report an enclosing repository for a source-only deploy.
        if (!is_dir($this->projectRoot . '/.git') && !is_file($this->projectRoot . '/.git')) {
            return 'unavailable';
        }
        $output = [];
        $exitCode = 0;
        $command = ['git', '--no-optional-locks', '-C', $this->projectRoot, ...$arguments];
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $exitCode);
        if ($exitCode !== 0) {
            return $fallback;
        }
        $value = trim(implode("\n", $output));

        return $value === '' ? $empty : ($status ? 'modified' : $value);
    }

    /**
     * The Instance card's site pack lines: null when FORUM_SITE_PACK is unset. The folder
     * path stays out (a pack's folder name can name a private site); ./v3 status shows it.
     *
     * @return null|array{name:?string, siteId:?string, commit:?string, error:?string, details:string, assetError:?string, siteIdIgnored:bool}
     */
    public static function sitePackState(): ?array
    {
        $path = \ForumRewrite\ActiveSitePack::path();
        if ($path === null) {
            return null;
        }
        $pack = \ForumRewrite\ActiveSitePack::pack();
        $hide = static fn (?string $text): ?string => $text === null ? null : str_replace($path, '<pack folder>', $text);
        $profile = $pack?->profile();

        return [
            'name' => $profile['displayName'] ?? null,
            'siteId' => $profile['name'] ?? null,
            'commit' => $pack?->commit(),
            'error' => $error = $hide(\ForumRewrite\SiteProfileRegistry::packError()),
            // One fact per line for the Details block: the pack's problems, or the error itself.
            'details' => implode("\n", array_merge(
                ['step: site pack load'],
                array_map(static fn (string $problem): string => 'problem: ' . $hide($problem), \ForumRewrite\ActiveSitePack::problems())
                    ?: ($error !== null ? ['error: ' . $error] : []),
                ['check: ./v3 pack check'],
            )),
            'assetError' => $hide(\ForumRewrite\ActiveSitePack::assetError()),
            'siteIdIgnored' => \ForumRewrite\Support\DeploymentSettings::value('FORUM_SITE_ID') !== null,
        ];
    }

    /**
     * The Instance card's toy pack lines: null when no pack is listed. Folder paths stay out, as above.
     *
     * @return null|array{packs:list<array{name:string, commit:?string}>, details:?string, assetError:?string}
     */
    public static function toyPackState(string $publicRoot): ?array
    {
        $packs = \ForumRewrite\ActiveToyPacks::packs();
        $problems = \ForumRewrite\ActiveToyPacks::problems();
        if ($packs === [] && $problems === []) {
            return null;
        }
        $paths = [];
        try {
            foreach (\ForumRewrite\ActiveToyPacks::sources() as $index => $path) $paths[$path] = '<toy pack ' . ($index + 1) . '>';
        } catch (\RuntimeException) {
            // The setting itself couldn't be read; problems() already says so.
        }
        // strtr replaces the longest path first, so one folder inside another is hidden too.
        $hide = static fn (string $text): string => $paths === [] ? $text : strtr($text, $paths);
        $assetError = \ForumRewrite\ActiveToyPacks::publishError($publicRoot);

        return [
            'packs' => array_map(static fn (\ForumRewrite\ToyPack $pack): array => [
                'name' => implode(', ', array_column($pack->toys(), 'name')),
                'commit' => $pack->commit(),
            ], $packs),
            'details' => $problems === [] ? null : implode("\n", [
                'step: toy pack load',
                ...array_map(static fn (string $problem): string => 'problem: ' . $hide($problem), $problems),
                'check: ./v3 toys check',
            ]),
            'assetError' => $assetError === null ? null : $hide($assetError),
        ];
    }

    private function operatorStatus(): OperatorStatusCollector
    {
        return new OperatorStatusCollector(
            $this->repositoryRoot,
            $this->databasePath,
            $this->queuePath,
            $this->executionLock,
            $this->staleMarker,
            $this->routeServices->pdo(...),
        );
    }

    /**
     * @return array<string, string>
     */
    private function readModelRowCounts(PDO $pdo): array
    {
        $counts = [];
        foreach ([
            'posts' => 'Posts',
            'threads' => 'Threads',
            'profiles' => 'Profiles',
            'username_routes' => 'Username routes',
            'activity' => 'Activity rows',
            'post_analyses' => 'Post analyses',
            'post_unicode_risks' => 'Unicode risk rows',
            'post_generated_responses' => 'Generated responses',
        ] as $table => $label) {
            if (!$this->readModelTableExists($pdo, $table)) {
                $counts[$label] = 'missing';
                continue;
            }

            $counts[$label] = (string) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        }

        if ($this->readModelTableExists($pdo, 'profiles')) {
            $counts['Approved profiles'] = (string) $pdo->query('SELECT COUNT(*) FROM profiles WHERE is_approved = 1')->fetchColumn();
        }

        return $counts;
    }

    private function readModelTableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name");
        $stmt->execute(['name' => $table]);

        return $stmt->fetchColumn() !== false;
    }
}
