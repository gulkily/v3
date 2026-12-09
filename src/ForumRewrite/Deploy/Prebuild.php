<?php

declare(strict_types=1);

namespace ForumRewrite\Deploy;

use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\Support\DeploymentSettings;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\TaskQueue\AutomaticReadModelRebuild;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\TaskQueue\TaskQueueDatabaseConfig;

/**
 * A deploy (or rollback) that changes the read-model schema prepares first: the incoming commit
 * is exported under `state/prebuild/`, its code builds its read model beside the live one while
 * this code keeps serving, and the switch moves code and data together once that is done.
 *
 * State is one `Key: value` file, `state/prebuild.txt`, present from the start of a prebuild
 * until its switch finishes or it is cancelled. Its `Step` says how far the switch got, so a
 * crash in the middle can be finished from it.
 */
final class Prebuild
{
    /** The automatic-recovery reason the prebuild's task runs under (attempts, worker starts). */
    public const REASON = 'deploy_prebuild';

    public const STEP_BUILDING = 'building';
    public const STEP_SWITCHING = 'switching';
    public const STEP_CODE_MOVED = 'code_moved';
    public const STEP_FAILED = 'failed';

    private const SCHEMA_FILE = 'src/ForumRewrite/ReadModel/ReadModelMetadata.php';
    private const BUILD_SCRIPT = 'scripts/task_queue.php';

    private string $stateRoot;

    /**
     * @param (\Closure(): bool)|null $enabled the site flag; defaults to the instance's flags
     * @param (\Closure(): string)|null $requestBuild queues the build and starts a worker; returns
     *        what {@see AutomaticReadModelRebuild::request()} returns
     */
    public function __construct(
        private readonly string $appRoot,
        ?string $stateRoot = null,
        private readonly ?\Closure $enabled = null,
        private readonly ?\Closure $requestBuild = null,
    ) {
        $this->stateRoot = $stateRoot ?? $appRoot . '/state';
    }

    public function recordPath(): string
    {
        return $this->stateRoot . '/prebuild.txt';
    }

    /** Written when a switch finishes; page requests wait out OPcache's recheck after it. */
    public function settlePath(): string
    {
        return $this->stateRoot . '/prebuild.settle';
    }

    public function exportPath(string $commit): string
    {
        return $this->stateRoot . '/prebuild/' . $commit;
    }

    /** @return array<string, string>|null the current prebuild, or null when none runs */
    public function record(): ?array
    {
        $raw = @file_get_contents($this->recordPath());
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $record = [];
        foreach (explode("\n", $raw) as $line) {
            if (preg_match('/^([A-Za-z-]+): ?(.*)$/', $line, $m) === 1) {
                $record[$m[1]] = $m[2];
            }
        }

        return isset($record['Target-Commit']) ? $record : null;
    }

    /** Rewrites the record with some fields changed; the write is atomic. */
    public function update(array $fields): void
    {
        $record = array_merge($this->record() ?? [], $fields);
        $body = '';
        foreach ($record as $key => $value) {
            $body .= $key . ': ' . str_replace("\n", ' ', (string) $value) . "\n";
        }
        if (!is_dir($this->stateRoot)) {
            @mkdir($this->stateRoot, 0775, true);
        }
        $temporary = $this->recordPath() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($temporary, $body) === false || !@rename($temporary, $this->recordPath())) {
            @unlink($temporary);
            throw new \RuntimeException('Could not write the prebuild record: ' . $this->recordPath());
        }
    }

    /**
     * Whether moving from $old to $target should prepare first, and if not, why. Prepares only
     * when both schema versions can be read and differ, the flag is on, and the target's code
     * has the build command (code older than this feature does not).
     *
     * @return array{prepare: bool, reason: string}
     */
    public function decide(string $old, string $target): array
    {
        $from = $this->schemaVersionAt($old);
        $to = $this->schemaVersionAt($target);
        if ($from === null || $to === null) {
            return ['prepare' => false, 'reason' => 'schema_unknown'];
        }
        if ($from === $to) {
            return ['prepare' => false, 'reason' => 'same_schema'];
        }
        if (!$this->isEnabled()) {
            return ['prepare' => false, 'reason' => 'flag_off'];
        }
        if (!str_contains((string) $this->gitShow($target, self::BUILD_SCRIPT), "'prebuild-candidate'")) {
            return ['prepare' => false, 'reason' => 'target_without_prebuild'];
        }

        return ['prepare' => true, 'reason' => 'schema_changed'];
    }

    /** The read-model schema version a commit's code expects, or null when it can't be read. */
    public function schemaVersionAt(string $commit): ?string
    {
        $source = $this->gitShow($commit, self::SCHEMA_FILE);

        return $source !== null && preg_match("/SCHEMA_VERSION = '([^']+)'/", $source, $m) === 1 ? $m[1] : null;
    }

    /**
     * Exports the target, writes the record and queues the build. Leaves nothing behind when a
     * step fails, so the caller can deploy the usual way instead.
     *
     * @return array{ok: bool, message: string}
     */
    public function start(string $target, string $old, string $action, string $mode, string $actor): array
    {
        $export = $this->exportPath($target);
        $failure = $this->export($target, $export);
        if ($failure !== null) {
            self::removeTree($export);
            return ['ok' => false, 'message' => $failure];
        }
        try {
            $this->update([
                'Target-Commit' => $target,
                'Old-Commit' => $old,
                'Action' => $action,
                'Mode' => $mode,
                'Actor' => $actor,
                'Started-At' => gmdate('Y-m-d\TH:i:s\Z'),
                'Step' => self::STEP_BUILDING,
            ]);
            $state = $this->requestBuild();
        } catch (\Throwable $error) {
            $this->clear();
            return ['ok' => false, 'message' => 'Could not queue the build: ' . $error->getMessage()];
        }
        if ($state === 'maintenance') {
            $this->clear();
            return ['ok' => false, 'message' => 'Could not queue the build (task queue unavailable).'];
        }

        return ['ok' => true, 'message' => ''];
    }

    /** Seconds between pokes from page requests. */
    public const POKE_EVERY_SECONDS = 60;

    /**
     * Called after each page response: while a prebuild runs, at most once a minute ask for its
     * build again, so a dead worker is restarted even though no page waits on it. One stat when
     * no prebuild runs.
     */
    public static function pokeIfDue(string $projectRoot, ?int $now = null): bool
    {
        $prebuild = new self($projectRoot);
        if (!is_file($prebuild->recordPath())) {
            return false;
        }
        $mark = $prebuild->stateRoot . '/prebuild.poke';
        $now ??= time();
        if (is_file($mark) && (int) @filemtime($mark) > $now - self::POKE_EVERY_SECONDS) {
            return false;
        }
        @touch($mark, $now);
        try {
            $prebuild->poke();
        } catch (\Throwable $error) {
            error_log('Prebuild poke failed: ' . $error->getMessage());
        }

        return true;
    }

    /** Asks for the build again: restarts a dead worker within its attempts (cycle 1's liveness). */
    public function poke(): string
    {
        return $this->record() === null ? 'none' : $this->requestBuild(false);
    }

    /** Ends the prebuild: removes the record, the export and any prebuild candidate. */
    public function clear(): void
    {
        $record = $this->record();
        @unlink($this->recordPath());
        @unlink($this->stateRoot . '/prebuild.poke');
        if ($record !== null) {
            self::removeTree($this->exportPath($record['Target-Commit']));
        }
        foreach (ReadModelCandidateBuilder::prebuildCandidates($this->databasePath()) as $candidate) {
            ReadModelCandidateBuilder::remove($candidate);
        }
    }

    public function repositoryRoot(): string
    {
        return DeploymentSettings::value('FORUM_REPOSITORY_ROOT', $this->appRoot) ?: $this->appRoot . '/state/local_repository';
    }

    public function databasePath(): string
    {
        return DeploymentSettings::value('FORUM_DATABASE_PATH', $this->appRoot) ?: $this->appRoot . '/state/cache/post_index.sqlite3';
    }

    private function isEnabled(): bool
    {
        if ($this->enabled !== null) {
            return ($this->enabled)();
        }
        try {
            return FeatureFlagEvaluator::forApplication($this->repositoryRoot(), $this->appRoot)
                ->isEnabled(FeatureFlagRegistry::DEPLOY_PREBUILD_ENABLED);
        } catch (\Throwable) {
            return true; // the flag's default
        }
    }

    private function requestBuild(bool $fresh = true): string
    {
        if ($this->requestBuild !== null) {
            return ($this->requestBuild)();
        }
        if ($fresh) {
            // A new prebuild starts with fresh attempts, whatever an earlier one used up.
            $queue = TaskQueueDatabaseConfig::path($this->appRoot);
            if (is_file($queue)) {
                (new SqliteTaskQueueStore(new \PDO('sqlite:' . $queue)))->resetAutomaticRecovery(self::REASON);
            }
        }

        return (new AutomaticReadModelRebuild($this->appRoot))->request(self::REASON);
    }

    private function export(string $commit, string $directory): ?string
    {
        if (is_dir($directory)) {
            self::removeTree($directory);
        }
        if (!@mkdir($directory, 0775, true)) {
            return 'Could not create ' . $directory . '.';
        }
        $archive = $directory . '.tar';
        $steps = [
            ['git', '-C', $this->appRoot, 'archive', '--format=tar', '-o', $archive, $commit],
            ['tar', '-xf', $archive, '-C', $directory],
        ];
        try {
            foreach ($steps as $command) {
                [$code, , $err] = self::run($command, 120);
                if ($code !== 0) {
                    return 'Could not export ' . substr($commit, 0, 12) . ' (' . $command[0] . '): ' . trim($err);
                }
            }
        } finally {
            @unlink($archive);
        }

        return null;
    }

    private function gitShow(string $commit, string $path): ?string
    {
        [$code, $out] = self::run(['git', '-C', $this->appRoot, 'show', $commit . ':' . $path], 30);

        return $code === 0 ? $out : null;
    }

    /**
     * @param list<string> $command
     * @return array{0: int, 1: string, 2: string}
     */
    private static function run(array $command, int $timeoutSeconds): array
    {
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return [127, '', 'could not start ' . $command[0]];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $deadline = microtime(true) + $timeoutSeconds;
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $out .= (string) stream_get_contents($pipes[1]);
                $err .= (string) stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                return [(int) $status['exitcode'], $out, $err];
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                return [124, $out, $err . ' (timed out after ' . $timeoutSeconds . ' s)'];
            }
            usleep(10000);
        }
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($path);
    }
}
