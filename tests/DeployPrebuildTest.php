<?php

declare(strict_types=1);

use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\Deploy\Prebuild;

require_once __DIR__ . '/../autoload.php';

/**
 * A deploy that changes the read-model schema prepares first: the code stays where it is, the
 * incoming commit is exported and its build is queued. Other moves wait or stop it.
 */
final class DeployPrebuildTest
{
    public function testASchemaChangePreparesAndLeavesTheCodeInPlace(): void
    {
        [$app, $seed] = $this->fixture();
        $old = $this->head($app);
        $target = $this->pushSchema($seed, '60');
        $requests = 0;

        $result = $this->update($app, requests: $requests)->deploy('openpgp:op', AppUpdate::MODE_INSTANT);

        assertSame('preparing', $result['outcome']);
        assertStringContains('Preparing ' . substr($target, 0, 12), $result['message']);
        assertSame($old, $this->head($app));
        assertSame(1, $requests);
        $record = (new Prebuild($app))->record();
        assertSame($target, $record['Target-Commit']);
        assertSame($old, $record['Old-Commit']);
        assertSame('deploy', $record['Action']);
        assertSame('openpgp:op', $record['Actor']);
        assertSame(Prebuild::STEP_BUILDING, $record['Step']);
        assertStringContains("SCHEMA_VERSION = '60'", (string) file_get_contents($app . '/state/prebuild/' . $target . '/src/ForumRewrite/ReadModel/ReadModelMetadata.php'));
        assertSame([], (new AppUpdate($app))->history()); // nothing shipped yet
        assertSame('preparing', (new AppUpdate($app))->latestAttempt()['Outcome']);
    }

    public function testTheSameSchemaDeploysAsToday(): void
    {
        [$app, $seed] = $this->fixture();
        $target = $this->pushCommit($seed, 'copy change');
        $requests = 0;

        $result = $this->update($app, requests: $requests)->deploy('cli', AppUpdate::MODE_CLI);

        assertSame('deployed', $result['outcome']);
        assertSame($target, $this->head($app));
        assertSame(0, $requests);
        assertSame(null, (new Prebuild($app))->record());
    }

    public function testWithTheFlagOffTheCodeSwitchesFirst(): void
    {
        [$app, $seed] = $this->fixture();
        $target = $this->pushSchema($seed, '60');

        $result = $this->update($app, enabled: false)->deploy('cli', AppUpdate::MODE_CLI);

        assertSame('deployed', $result['outcome']);
        assertSame($target, $this->head($app));
        assertStringContains('preparing is off', $result['message']);
        assertSame(null, (new Prebuild($app))->record());
    }

    public function testATargetThatCannotBuildSwitchesFirst(): void
    {
        [$app, $seed] = $this->fixture();
        $target = $this->pushSchema($seed, '60', false);

        $result = $this->update($app)->deploy('cli', AppUpdate::MODE_CLI);

        assertSame('deployed', $result['outcome']);
        assertSame($target, $this->head($app));
        assertStringContains('that version cannot prepare', $result['message']);
    }

    public function testABuildThatCannotBeQueuedSwitchesFirstAndLeavesNothing(): void
    {
        [$app, $seed] = $this->fixture();
        $target = $this->pushSchema($seed, '60');
        $prebuild = new Prebuild($app, null, static fn (): bool => true, static function (): string {
            throw new RuntimeException('queue is read-only');
        });

        $result = (new AppUpdate($app, null, self::noCheck(), $prebuild))->deploy('cli', AppUpdate::MODE_CLI);

        assertSame('deployed', $result['outcome']);
        assertSame($target, $this->head($app));
        assertStringContains('Could not prepare: Could not queue the build: queue is read-only', $result['message']);
        assertSame(null, $prebuild->record());
        assertSame(false, is_dir($app . '/state/prebuild/' . $target));
    }

    public function testAnotherDeployWhilePreparingIsRefused(): void
    {
        [$app, $seed] = $this->fixture();
        $old = $this->head($app);
        $this->pushSchema($seed, '60');
        $this->update($app)->deploy('cli', AppUpdate::MODE_CLI);
        $this->pushCommit($seed, 'newer');

        $result = $this->update($app)->deploy('cli', AppUpdate::MODE_CLI);

        assertSame('refused', $result['outcome']);
        assertSame('preparing', $result['reason']);
        assertStringContains('Deploy without preparing', $result['message']);
        assertSame($old, $this->head($app));
    }

    public function testDeployWithoutPreparingStopsThePrebuildAndSwitchesFirst(): void
    {
        [$app, $seed] = $this->fixture();
        $first = $this->pushSchema($seed, '60');
        $this->update($app)->deploy('cli', AppUpdate::MODE_CLI);
        $newest = $this->pushCommit($seed, 'newer');

        $result = $this->update($app)->deploy('cli', AppUpdate::MODE_CLI, 60, null, false);

        assertSame('deployed', $result['outcome']);
        assertSame($newest, $this->head($app));
        assertStringContains('Stopped preparing ' . substr($first, 0, 12), $result['message']);
        assertSame(null, (new Prebuild($app))->record());
        assertSame(false, is_dir($app . '/state/prebuild/' . $first));
    }

    public function testAQueuedDeployThatPreparesCompletesItsTask(): void
    {
        [$app, $seed] = $this->fixture();
        $this->pushSchema($seed, '60');
        $queuePath = $app . '/state/tasks.sqlite3';
        $store = new \ForumRewrite\TaskQueue\SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
        $update = $this->update($app);
        $update->queue($store, 'openpgp:op');
        $worker = new \ForumRewrite\TaskQueue\TaskQueueWorker($store, static function (): void {
        }, runAppUpdate: static fn (): array => $update->runQueued());

        $worker->run(1);

        assertSame(1, $store->counts()['completed']);
        assertSame('openpgp:op', (new Prebuild($app))->record()['Actor']);
    }

    public function testARollbackAcrossASchemaChangePrepares(): void
    {
        [$app, $seed] = $this->fixture();
        $first = $this->head($app);
        $bumped = $this->pushSchema($seed, '60');
        $this->update($app, enabled: false)->deploy('cli', AppUpdate::MODE_CLI);
        assertSame($bumped, $this->head($app));

        $result = $this->update($app)->rollback($first, 'openpgp:op', AppUpdate::MODE_INSTANT);

        assertSame('preparing', $result['outcome']);
        assertStringContains('Preparing the rollback to ' . substr($first, 0, 12), $result['message']);
        assertSame($bumped, $this->head($app));
        $record = (new Prebuild($app))->record();
        assertSame('rollback', $record['Action']);
        assertSame($first, $record['Target-Commit']);
        $again = $this->update($app)->rollback($first, 'openpgp:op', AppUpdate::MODE_INSTANT);
        assertSame('preparing', $again['reason']);
    }

    public function testARollbackToAVersionFromBeforePreparingRollsBackTheUsualWay(): void
    {
        [$app, $seed] = $this->fixture(false);
        $first = $this->head($app);
        $this->pushSchema($seed, '60');
        $this->update($app, enabled: false)->deploy('cli', AppUpdate::MODE_CLI);

        $result = $this->update($app)->rollback($first, 'cli', AppUpdate::MODE_CLI);

        assertSame('rolled_back', $result['outcome']);
        assertSame($first, $this->head($app));
        assertStringContains('that version cannot prepare', $result['message']);
        assertSame(null, (new Prebuild($app))->record());
    }

    private function update(string $app, bool $enabled = true, int &$requests = 0): AppUpdate
    {
        $prebuild = new Prebuild($app, null, static fn (): bool => $enabled, static function () use (&$requests): string {
            $requests++;
            return 'updating';
        });

        return new AppUpdate($app, null, self::noCheck(), $prebuild);
    }

    private static function noCheck(): \Closure
    {
        return static fn (): array => ['status' => 'current', 'message' => ''];
    }

    /** @return array{0: string, 1: string} the app checkout and a seed that pushes to its origin */
    private function fixture(bool $canPrebuild = true): array
    {
        $base = sys_get_temp_dir() . '/deploy-prebuild-test-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $remote = $base . '/remote.git';
        $seed = $base . '/seed';
        $app = $base . '/app';
        $this->run(['git', 'init', '-q', '--bare', '-b', 'main', $remote]);
        $this->run(['git', 'init', '-q', '-b', 'main', $seed]);
        file_put_contents($seed . '/.gitignore', "state/\n");
        $this->git($seed, ['remote', 'add', 'origin', $remote]);
        $this->pushSchema($seed, '59', $canPrebuild);
        $this->run(['git', 'clone', '-q', $remote, $app]);
        mkdir($app . '/state', 0775, true);

        return [$app, $seed];
    }

    /** A commit whose code expects schema $version and, unless told otherwise, can prebuild. */
    private function pushSchema(string $seed, string $version, bool $canPrebuild = true): string
    {
        @mkdir($seed . '/src/ForumRewrite/ReadModel', 0777, true);
        @mkdir($seed . '/scripts', 0777, true);
        file_put_contents($seed . '/src/ForumRewrite/ReadModel/ReadModelMetadata.php', "<?php\nfinal class ReadModelMetadata\n{\n    public const SCHEMA_VERSION = '{$version}';\n}\n");
        file_put_contents($seed . '/scripts/task_queue.php', "<?php\n\$commands = ['run'" . ($canPrebuild ? ", 'prebuild-candidate'" : '') . "];\n");

        return $this->commitAndPush($seed, 'schema ' . $version);
    }

    private function pushCommit(string $seed, string $name): string
    {
        file_put_contents($seed . '/' . str_replace(' ', '-', $name) . '.txt', $name . "\n");

        return $this->commitAndPush($seed, $name);
    }

    private function commitAndPush(string $seed, string $message): string
    {
        $this->git($seed, ['add', '.']);
        $this->git($seed, ['commit', '-q', '-m', $message]);
        $this->git($seed, ['push', '-q', 'origin', 'main']);

        return $this->head($seed);
    }

    private function head(string $dir): string
    {
        return trim($this->git($dir, ['rev-parse', 'HEAD']));
    }

    /** @param list<string> $args */
    private function git(string $dir, array $args): string
    {
        return $this->run(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-C', $dir, ...$args]);
    }

    /** @param list<string> $command */
    private function run(array $command): string
    {
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException(implode(' ', $command) . ' failed: ' . $err);
        }

        return $out;
    }
}
