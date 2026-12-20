<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\Http\DeployController;

require_once __DIR__ . '/../autoload.php';

final class DeployPageTest
{
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testOpeningThePageDoesNotFetch(): void
    {
        $base = sys_get_temp_dir() . '/deploy-page-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $this->run(['git', 'init', '-q', '--bare', '-b', 'main', $base . '/remote.git']);
        $this->run(['git', 'init', '-q', '-b', 'main', $base . '/app']);
        file_put_contents($base . '/app/README.md', "app\n");
        $this->run(['git', '-c', 'user.name=T', '-c', 'user.email=t@example.invalid', '-C', $base . '/app', 'add', '.']);
        $this->run(['git', '-c', 'user.name=T', '-c', 'user.email=t@example.invalid', '-C', $base . '/app', 'commit', '-q', '-m', 'initial']);
        $this->run(['git', '-C', $base . '/app', 'remote', 'add', 'origin', $base . '/remote.git']);

        $application = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $base . '/index.sqlite3');
        $routeServices = (fn () => $this->routeServices())->call($application);
        $state = (new DeployController($routeServices, new AppUpdate($base . '/app'), $base . '/missing-queue.sqlite3'))->state();

        assertSame(false, is_file($base . '/app/.git/FETCH_HEAD'));
        assertSame(null, $state['last_checked_at']);
        assertSame('not_observed', $state['worker']);
        assertSame('main', $state['branch']);
        assertSame(false, is_file($base . '/missing-queue.sqlite3'));
    }

    public function testPageListsIncomingCommitsWithSourceLinks(): void
    {
        $base = sys_get_temp_dir() . '/deploy-incoming-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $git = static fn (string $dir, string ...$args): array => ['git', '-c', 'user.name=Ada', '-c', 'user.email=a@example.invalid', '-C', $dir, ...$args];
        $this->run(['git', 'init', '-q', '--bare', '-b', 'main', $base . '/remote.git']);
        $this->run(['git', 'init', '-q', '-b', 'main', $base . '/seed']);
        file_put_contents($base . '/seed/README.md', "app\n");
        $this->run($git($base . '/seed', 'add', '.'));
        $this->run($git($base . '/seed', 'commit', '-q', '-m', 'initial'));
        $this->run($git($base . '/seed', 'remote', 'add', 'origin', $base . '/remote.git'));
        $this->run($git($base . '/seed', 'push', '-q', 'origin', 'main'));
        $this->run(['git', 'clone', '-q', $base . '/remote.git', $base . '/app']);
        file_put_contents($base . '/seed/feature.txt', "one\ntwo\n");
        $this->run($git($base . '/seed', 'add', '.'));
        $this->run($git($base . '/seed', 'commit', '-q', '-m', 'Show <incoming> commits'));
        $this->run($git($base . '/seed', 'push', '-q', 'origin', 'main'));
        $incoming = trim($this->capture(['git', '-C', $base . '/seed', 'rev-parse', 'HEAD']));
        (new AppUpdate($base . '/app'))->check();

        $application = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $base . '/index.sqlite3');
        $routeServices = (fn () => $this->routeServices())->call($application);
        $render = static fn (?string $repository): string => (new DeployController($routeServices, new AppUpdate($base . '/app'), $base . '/missing-queue.sqlite3', $repository))->render();

        $linked = $render('https://github.com/example/app');
        foreach (['<th scope="row">Incoming</th>', '1 file changed, +2 −0', 'Show &lt;incoming&gt; commits', 'Ada, ', 'href="https://github.com/example/app/commit/' . $incoming . '"', '<code>' . substr($incoming, 0, 8) . '</code>'] as $needle) {
            assertTrue(str_contains($linked, $needle), 'Incoming row missing: ' . $needle);
        }
        assertTrue(str_contains($linked, '<span data-deploy-field="behind">1 commit</span>'), 'A commit count stays plain text.');
        $plain = $render('https://git.example.org/app');
        assertTrue(str_contains($plain, '<code>' . substr($incoming, 0, 8) . '</code>'), 'Expected the commit without a link.');
        assertTrue(!str_contains($plain, '/commit/'), 'Only GitHub repositories get commit links.');
    }

    public function testUpToDateShowsAsAStatusChip(): void
    {
        $base = sys_get_temp_dir() . '/deploy-current-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $git = static fn (string $dir, string ...$args): array => ['git', '-c', 'user.name=Ada', '-c', 'user.email=a@example.invalid', '-C', $dir, ...$args];
        $this->run(['git', 'init', '-q', '--bare', '-b', 'main', $base . '/remote.git']);
        $this->run(['git', 'init', '-q', '-b', 'main', $base . '/seed']);
        file_put_contents($base . '/seed/README.md', "app\n");
        $this->run($git($base . '/seed', 'add', '.'));
        $this->run($git($base . '/seed', 'commit', '-q', '-m', 'initial'));
        $this->run($git($base . '/seed', 'remote', 'add', 'origin', $base . '/remote.git'));
        $this->run($git($base . '/seed', 'push', '-q', 'origin', 'main'));
        $this->run(['git', 'clone', '-q', $base . '/remote.git', $base . '/app']);
        (new AppUpdate($base . '/app'))->check();

        $application = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $base . '/index.sqlite3');
        $routeServices = (fn () => $this->routeServices())->call($application);
        $page = (new DeployController($routeServices, new AppUpdate($base . '/app'), $base . '/missing-queue.sqlite3'))->render();

        assertTrue(str_contains($page, '<span class="chip chip--approved" data-deploy-field="behind">Up to date</span>'), 'Up to date must show as the green status chip.');
    }

    public function testPageRendersForOperatorAndReadOnlyForOthers(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;

$databasePath = sys_get_temp_dir() . '/deploy-page-' . bin2hex(random_bytes(6)) . '.sqlite3';
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . sys_get_temp_dir() . '/deploy-page-missing-' . bin2hex(random_bytes(6)) . '/tasks.sqlite3');
$render = static function (Application $app, string $path): string {
    ob_start();
    $app->handle('GET', $path);
    return (string) ob_get_clean();
};
try {
    $_COOKIE = [];
    TestViewerSession::signIn($argv[3]);
    $app = new Application($argv[1], $argv[2], $databasePath);
    $render($app, '/threads/');
    $page = $render($app, '/tools/deploy/');
    foreach (['<h1>Deploy</h1>', 'Behind origin/main', 'Task worker', 'href="/tools/deploy/"', 'data-deploy-form', 'value="now"', 'value="check"', '>Queue deploy</button>', '/assets/deploy_control', '/assets/deploy_celebrate', 'tool-details', 'which has not run on this server yet. Deploy now runs immediately.'] as $needle) {
        if (!str_contains($page, $needle)) throw new RuntimeException('Operator page missing: ' . $needle);
    }
    $tools = $render($app, '/tools/');
    if (!str_contains($tools, 'href="/tools/deploy/"')) throw new RuntimeException('Tools launcher does not list Deploy.');

    TestViewerSession::reset();
    $_COOKIE = ['identity_hint' => $argv[3]];
    $app = new Application($argv[1], $argv[2], $databasePath);
    $render($app, '/threads/');
    $hinted = $render($app, '/tools/deploy/');
    if (!str_contains($hinted, '<h1>Deploy</h1>') || str_contains($hinted, 'data-deploy-form') || str_contains($hinted, 'Deploy now runs immediately')) {
        throw new RuntimeException('Identity-hint-only viewer must see the read-only page without controls.');
    }
} finally {
    TestViewerSession::reset();
    @unlink($databasePath);
}
PHP;
        $command = sprintf(
            'php -r %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'),
            escapeshellarg(self::OPERATOR),
        );
        exec($command . ' 2>&1', $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testPageFollowsAQueuedReadModelRebuild(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

$databasePath = sys_get_temp_dir() . '/deploy-rebuild-' . bin2hex(random_bytes(6)) . '.sqlite3';
$queuePath = sys_get_temp_dir() . '/deploy-rebuild-queue-' . bin2hex(random_bytes(6)) . '.sqlite3';
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $queuePath);
$render = static function (Application $app, string $path): string {
    ob_start();
    $app->handle('GET', $path);
    return (string) ob_get_clean();
};
try {
    $_COOKIE = [];
    TestViewerSession::signIn($argv[3]);
    $app = new Application($argv[1], $argv[2], $databasePath);
    $render($app, '/threads/');
    $store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
    $page = $render($app, '/tools/deploy/');
    if (str_contains($page, 'Site data')) throw new RuntimeException('No rebuild: the row stays hidden.');

    $task = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
    $page = $render($app, '/tools/deploy/');
    foreach (['Site data', 'rebuild waiting for the task worker', 'run <code>./v3 rebuild</code> over SSH', 'data-deploy-pending="1"'] as $needle) {
        if (!str_contains($page, $needle)) throw new RuntimeException('Queued rebuild page missing: ' . $needle);
    }

    $store->claimNext();
    $store->recordTaskProgress((int) $task['id'], 'Read model: index posts...');
    $page = $render($app, '/tools/deploy/');
    foreach (['rebuilding', 'Read model: index posts...', 'data-deploy-pending="1"', 'Run it every minute with cron', 'php scripts/task_queue.php run --quiet --limit=1'] as $needle) {
        if (!str_contains($page, $needle)) throw new RuntimeException('Running rebuild page missing: ' . $needle);
    }

    file_put_contents(dirname($queuePath) . '/worker.log', "=== worker started\nPHP Fatal error: Allowed memory size exhausted\n=== worker exited with status 255\n");
    $store->markFailed((int) $task['id'], 'read_model_rebuild_failed', 'Allowed memory size exhausted', false);
    $page = $render($app, '/tools/deploy/');
    foreach (['rebuild failed after 1 of 3 attempts', 'read_model_rebuild_failed: Allowed memory size exhausted', 'It tries again on its own', '<summary>Worker log</summary>', 'exited with status 255'] as $needle) {
        if (!str_contains($page, $needle)) throw new RuntimeException('Failed rebuild page missing: ' . $needle);
    }

    $done = $store->enqueue(SqliteTaskQueueStore::REBUILD_READ_MODEL, 'read-model');
    $claimed = $store->claimNext()[0];
    $store->recordTaskProgress((int) $done['id'], 'Read model: phase times: index_posts 1.2 s, index_thread_labels 6.7 s (attempt 2)');
    $store->markCompleted((int) $done['id']);
    (new PDO('sqlite:' . $queuePath))->exec("UPDATE internal_tasks SET requested_at = '2026-12-06T10:00:00+00:00', completed_at = '2026-12-06T10:04:12+00:00' WHERE id = " . (int) $done['id']);
    $page = $render($app, '/tools/deploy/');
    if (str_contains($page, 'Site data') && !str_contains($page, 'in 4 min 12 s, attempt 1 of 3')) throw new RuntimeException('Finished rebuild missing its time.');
    if (str_contains($page, 'Site data') && !str_contains($page, '<summary>Phase times</summary>')) throw new RuntimeException('Finished rebuild missing its phase times.');
} finally {
    @unlink(dirname($queuePath) . '/worker.log');
    TestViewerSession::reset();
    @unlink($databasePath);
    @unlink($queuePath);
}
PHP;
        $command = sprintf(
            'php -r %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'),
            escapeshellarg(self::OPERATOR),
        );
        exec($command . ' 2>&1', $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testHistoryListsVersionsAndRollsBackThroughAConfirmation(): void
    {
        $base = sys_get_temp_dir() . '/deploy-history-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $git = static fn (string $dir, string ...$args): array => ['git', '-c', 'user.name=Ada', '-c', 'user.email=a@example.invalid', '-C', $dir, ...$args];
        $this->run(['git', 'init', '-q', '--bare', '-b', 'main', $base . '/remote.git']);
        $this->run(['git', 'init', '-q', '-b', 'main', $base . '/seed']);
        file_put_contents($base . '/seed/.gitignore', "state/\n");
        $this->run($git($base . '/seed', 'remote', 'add', 'origin', $base . '/remote.git'));
        $commits = [];
        foreach (['initial', 'Add <second> thing', 'c3', 'c4', 'c5', 'c6', 'c7', 'Merge pull request #12 from ada/short-name'] as $i => $subject) {
            file_put_contents($base . '/seed/file' . $i . '.txt', $subject . "\n");
            $this->run($git($base . '/seed', 'add', '.'));
            $this->run($git($base . '/seed', 'commit', '-q', '-m', $subject));
            $this->run($git($base . '/seed', 'push', '-q', 'origin', 'main'));
            $commits[] = trim($this->capture(['git', '-C', $base . '/seed', 'rev-parse', 'HEAD']));
            if ($i === 0) {
                $this->run(['git', 'clone', '-q', $base . '/remote.git', $base . '/app']);
            } else {
                (new AppUpdate($base . '/app'))->deploy('openpgp:test', AppUpdate::MODE_INSTANT);
            }
        }

        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\Http\DeployController;

[$base, $first, $second, $third] = array_slice($argv, 4);
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $base . '/missing/tasks.sqlite3');
$_COOKIE = [];
TestViewerSession::signIn($argv[3]);
$_SERVER = array_merge($_SERVER, ['HTTP_HOST' => 'forum.test', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
$application = new Application($argv[1], $argv[2], $base . '/index.sqlite3');
ob_start();
$application->handle('GET', '/threads/');
ob_end_clean();
$routeServices = (fn () => $this->routeServices())->call($application);
$update = new AppUpdate($base . '/app', null, static fn (): array => ['status' => 'current', 'message' => '']);
$controller = new DeployController($routeServices, $update, $base . '/missing/tasks.sqlite3', 'https://github.com/example/app');
$head = static fn (): string => trim((string) shell_exec('git -C ' . escapeshellarg($base . '/app') . ' rev-parse HEAD'));
$post = static function (array $fields) use ($controller): string {
    $_POST = $fields;
    ob_start();
    $controller->submit([]);
    return (string) ob_get_clean();
};
$need = static function (string $page, array $needles, string $what): void {
    foreach ($needles as $needle) {
        if (!str_contains($page, $needle)) throw new RuntimeException($what . ' missing: ' . $needle);
    }
};
$count = static fn (string $page, string $needle): int => substr_count($page, $needle);

$page = $controller->render();
$need($page, ['<h2>History</h2>', 'Add &lt;second&gt; thing', '· <strong>running</strong>', 'before the first recorded deploy',
    '</code></a> #12 short-name</span>', 'title="Merge pull request #12 from ada/short-name"', '<summary>3 earlier</summary>',
    'href="https://github.com/example/app/commit/' . $second . '"', 'name="commit" value="' . $second . '"', 'name="commit" value="' . $first . '"',
    'value="rollback_preview"'], 'History');
if ($count($page, 'value="rollback_preview"') !== 7) throw new RuntimeException('The running version must not offer Roll back.');
if (preg_match('/<span class="meta">\d{4}-\d{2}-\d{2} \d{2}:\d{2} · /', $page) !== 1 || preg_match('/<span class="meta">[^<]*\dT\d/', $page) === 1) {
    throw new RuntimeException('History times should read as a short date and time.');
}
if (strpos($page, '<summary>3 earlier</summary>') < strpos($page, 'c4</span>') || strpos($page, '<summary>3 earlier</summary>') > strpos($page, 'c3</span>')) {
    throw new RuntimeException('The five newest versions show; older ones sit under the disclosure.');
}
if (str_contains($page, 'class="deploy-rollback"')) throw new RuntimeException('No confirmation before it is asked for.');

// The status poll after a queued deploy carries what the latest deploy shipped, for the Deployed dialog.
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'ForumDeploy';
$status = json_decode($post(['action' => 'status']), true);
unset($_SERVER['HTTP_X_REQUESTED_WITH']);
$shipped = $status['shipped'] ?? null;
if (!is_array($shipped) || $shipped['new_commit'] !== $third || ($shipped['commits'][0]['subject'] ?? null) !== 'Merge pull request #12 from ada/short-name'
    || count($shipped['commits']) !== 1 || $shipped['more'] !== 0 || $shipped['notes'] !== ''
    || ($shipped['commits'][0]['url'] ?? null) !== 'https://github.com/example/app/commit/' . $third
    || $shipped['compare_url'] !== 'https://github.com/example/app/compare/' . $shipped['old_commit'] . '...' . $third) {
    throw new RuntimeException('Status shipped: ' . json_encode($status));
}

$confirm = $post(['action' => 'rollback_preview', 'commit' => $second]);
$need($confirm, ['class="deploy-rollback"', 'Roll back to', 'Undoes 6 commits', 'short-name', 'value="rollback"', 'name="commit" value="' . $second . '"', '>Cancel</a>'], 'Confirmation');
if ($head() !== $third) throw new RuntimeException('A preview must not move the checkout.');
$need($post(['action' => 'rollback_preview', 'commit' => $third]), ['That version is already running.'], 'Refused preview');

$done = $post(['action' => 'rollback', 'commit' => $second]);
if ($head() !== $second) throw new RuntimeException('Rollback did not move the checkout: ' . substr($done, 0, 300));
$need($done, ['/tools/deploy/', 'Rolled back to ' . substr($second, 0, 12)], 'Rollback reply');
$after = $controller->render();
$need($after, ['rolled back ', '<strong>rolled back</strong>'], 'Page after rollback');
if ($count($after, 'value="rollback_preview"') !== 1 || str_contains($after, 'name="commit" value="' . $third . '"')) {
    throw new RuntimeException('After rolling back, only the version behind the running one offers Roll back.');
}

$_SERVER['HTTP_X_REQUESTED_WITH'] = 'ForumDeploy';
$json = json_decode($post(['action' => 'rollback', 'commit' => str_repeat('a', 40)]), true);
if (($json['result']['outcome'] ?? null) !== 'refused' || ($json['result']['reason'] ?? null) !== 'not_deployed_here') {
    throw new RuntimeException('Unknown version must be refused: ' . json_encode($json));
}
$json = json_decode($post(['action' => 'rollback_preview', 'commit' => $first]), true);
if (($json['result']['commit'] ?? null) !== $first || count($json['result']['commits'] ?? []) !== 1) {
    throw new RuntimeException('JSON preview: ' . json_encode($json));
}

TestViewerSession::reset();
$_COOKIE = [];
$application = new Application($argv[1], $argv[2], $base . '/index.sqlite3');
$readOnly = (new DeployController((fn () => $this->routeServices())->call($application), $update, $base . '/missing/tasks.sqlite3'))->render();
if (!str_contains($readOnly, '<h2>History</h2>') || str_contains($readOnly, 'rollback_preview')) {
    throw new RuntimeException('A reader sees the history without Roll back.');
}
PHP;
        $this->runScript($script, [$base, $commits[0], $commits[1], $commits[7]]);
    }

    public function testBranchOffersReturnToMainThroughAConfirmation(): void
    {
        $base = sys_get_temp_dir() . '/deploy-return-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $git = static fn (string $dir, string ...$args): array => ['git', '-c', 'user.name=Ada', '-c', 'user.email=a@example.invalid', '-C', $dir, ...$args];
        $this->run(['git', 'init', '-q', '--bare', '-b', 'main', $base . '/remote.git']);
        $this->run(['git', 'init', '-q', '-b', 'main', $base . '/seed']);
        file_put_contents($base . '/seed/.gitignore', "state/\n");
        file_put_contents($base . '/seed/a.txt', "a\n");
        $this->run($git($base . '/seed', 'add', '.'));
        $this->run($git($base . '/seed', 'commit', '-q', '-m', 'initial'));
        $this->run($git($base . '/seed', 'remote', 'add', 'origin', $base . '/remote.git'));
        $this->run($git($base . '/seed', 'push', '-q', 'origin', 'main'));
        $this->run(['git', 'clone', '-q', $base . '/remote.git', $base . '/app']);
        $this->run($git($base . '/app', 'checkout', '-q', '-b', 'hotfix/live'));
        file_put_contents($base . '/app/fix.txt', "fix\n");
        $this->run($git($base . '/app', 'add', 'fix.txt'));
        $this->run($git($base . '/app', 'commit', '-q', '-m', 'Unmerged <live> fix'));
        file_put_contents($base . '/seed/b.txt', "b\n");
        $this->run($git($base . '/seed', 'add', '.'));
        $this->run($git($base . '/seed', 'commit', '-q', '-m', 'upstream'));
        $this->run($git($base . '/seed', 'push', '-q', 'origin', 'main'));
        $this->run($git($base . '/app', 'fetch', '-q', 'origin'));
        $remote = trim($this->capture(['git', '-C', $base . '/seed', 'rev-parse', 'HEAD']));

        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\Http\DeployController;

[$base, $remote] = array_slice($argv, 4);
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $base . '/missing/tasks.sqlite3');
$_COOKIE = [];
TestViewerSession::signIn($argv[3]);
$_SERVER = array_merge($_SERVER, ['HTTP_HOST' => 'forum.test', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
$application = new Application($argv[1], $argv[2], $base . '/index.sqlite3');
ob_start();
$application->handle('GET', '/threads/');
ob_end_clean();
$routeServices = (fn () => $this->routeServices())->call($application);
$update = new AppUpdate($base . '/app', null, static fn (): array => ['status' => 'current', 'message' => '']);
$controller = new DeployController($routeServices, $update, $base . '/missing/tasks.sqlite3');
$branch = static fn (): string => trim((string) shell_exec('git -C ' . escapeshellarg($base . '/app') . ' symbolic-ref --short HEAD'));
$post = static function (array $fields) use ($controller): string {
    $_POST = $fields;
    ob_start();
    $controller->submit([]);
    return (string) ob_get_clean();
};

$page = $controller->render();
if (!str_contains($page, 'value="return_preview"')) throw new RuntimeException('A branch other than main offers Return to main.');
if (str_contains($page, 'value="return_to_main"')) throw new RuntimeException('No confirmation before it is asked for.');

$confirm = $post(['action' => 'return_preview']);
foreach (['Return to main from <code>hotfix/live</code>?', 'These commits stop running.', '1 commit not on origin/main', 'Unmerged &lt;live&gt; fix', 'value="return_to_main"', '>Cancel</a>'] as $needle) {
    if (!str_contains($confirm, $needle)) throw new RuntimeException('Confirmation missing: ' . $needle);
}
if ($branch() !== 'hotfix/live') throw new RuntimeException('A preview must not move the checkout.');

$done = $post(['action' => 'return_to_main']);
if ($branch() !== 'main') throw new RuntimeException('Return to main did not switch: ' . substr($done, 0, 300));
if (trim((string) shell_exec('git -C ' . escapeshellarg($base . '/app') . ' rev-parse HEAD')) !== $remote) throw new RuntimeException('Not at origin/main.');
$after = $controller->render();
foreach (['returned to main ', '<strong>returned</strong>'] as $needle) {
    if (!str_contains($after, $needle)) throw new RuntimeException('Page after return missing: ' . $needle);
}
if (str_contains($after, 'value="return_preview"')) throw new RuntimeException('On main there is nothing to return from.');
PHP;
        $this->runScript($script, [$base, $remote]);
    }

    public function testActionsRequireSameOriginOperatorSession(): void
    {
        $same = ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'http://forum.test'];
        $refused = [
            'signed out' => [null, $same, null],
            'identity hint only' => [null, $same, self::OPERATOR],
            'non-operator session' => ['openpgp:' . str_repeat('ab', 20), $same, null],
            'cross-site' => [self::OPERATOR, ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://evil.test'], null],
            'origin mismatch' => [self::OPERATOR, ['HTTP_ORIGIN' => 'https://evil.test'], null],
            'no origin evidence' => [self::OPERATOR, [], null],
        ];
        foreach ($refused as $name => [$identity, $server, $hint]) {
            foreach (['queue', 'rollback', 'rollback_preview', 'return_preview', 'return_to_main'] as $action) {
                $result = $this->postAction($identity, $server, $action, $hint);
                assertSame('error', $result['status'] ?? null, "Deploy action {$action} allowed for {$name}");
            }
        }
        $ok = $this->postAction(self::OPERATOR, $same, 'status');
        assertSame('ok', $ok['status'] ?? null, json_encode($ok));
        assertSame(true, array_key_exists('commit', $ok['state'] ?? []));
        assertSame('error', $this->postAction(self::OPERATOR, $same, 'reboot')['status'] ?? null);
    }

    /**
     * One request per process, as on a server.
     *
     * @param array<string, string> $server
     * @return array<string, mixed>
     */
    private function postAction(?string $identity, array $server, string $action, ?string $hint = null): array
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;

[$identity, $server, $action, $hint] = json_decode($argv[3], true);
$databasePath = sys_get_temp_dir() . '/deploy-actions-' . bin2hex(random_bytes(6)) . '.sqlite3';
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . sys_get_temp_dir() . '/deploy-actions-queue-' . bin2hex(random_bytes(6)) . '.sqlite3');
$_COOKIE = [];
if ($identity !== null) {
    TestViewerSession::signIn($identity);
}
if ($hint !== null) $_COOKIE['identity_hint'] = $hint;
$_SERVER = array_merge($_SERVER, ['HTTP_X_REQUESTED_WITH' => 'ForumDeploy', 'HTTP_HOST' => 'forum.test'], $server);
// A single POST, with no earlier request in this process to start the session.
$app = new Application($argv[1], $argv[2], $databasePath);
$_POST = ['action' => $action];
ob_start();
$app->handle('POST', '/tools/deploy/');
echo "\n---JSON---\n" . ob_get_clean();
@unlink($databasePath);
PHP;
        $command = sprintf(
            'php -r %s %s %s %s 2>&1',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'),
            escapeshellarg((string) json_encode([$identity, $server, $action, $hint])),
        );
        $output = (string) shell_exec($command);
        $json = substr($output, (int) strrpos($output, "---JSON---\n") + 11);

        return json_decode($json, true) ?? ['raw' => $output];
    }

    public function testDeployNowThatRewritesThisPageStillResponds(): void
    {
        $base = sys_get_temp_dir() . '/deploy-self-' . bin2hex(random_bytes(6));
        mkdir($base, 0777, true);
        $head = trim($this->capture(['git', '-C', dirname(__DIR__), 'rev-parse', 'HEAD']));
        $this->run(['git', 'clone', '-q', '--bare', '--shared', dirname(__DIR__), $base . '/remote.git']);
        $this->run(['git', '-C', $base . '/remote.git', 'update-ref', 'refs/heads/main', $head]);
        $this->run(['git', '-C', $base . '/remote.git', 'symbolic-ref', 'HEAD', 'refs/heads/main']);
        $this->run(['git', 'clone', '-q', '--shared', '-b', 'main', $base . '/remote.git', $base . '/app']);
        $this->run(['git', 'clone', '-q', '--shared', '-b', 'main', $base . '/remote.git', $base . '/seed']);
        file_put_contents($base . '/seed/templates/pages/deploy.php', "<?php // replaced by the deploy under test\n", FILE_APPEND);
        $this->run(['git', '-c', 'user.name=T', '-c', 'user.email=t@example.invalid', '-C', $base . '/seed', 'commit', '-q', '-am', 'change the deploy page']);
        $this->run(['git', '-C', $base . '/seed', 'push', '-q', 'origin', 'main']);
        $target = trim($this->capture(['git', '-C', $base . '/seed', 'rev-parse', 'HEAD']));

        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;

$databasePath = $argv[4] . '/index.sqlite3';
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $argv[4] . '/tasks.sqlite3');
$_COOKIE = [];
TestViewerSession::signIn($argv[3]);
$_SERVER = array_merge($_SERVER, ['HTTP_X_REQUESTED_WITH' => 'ForumDeploy', 'HTTP_HOST' => 'forum.test', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
$app = new Application($argv[4] . '/app', $argv[2], $databasePath);
$send = static function (string $action) use ($app): array {
    $_POST = ['action' => $action];
    ob_start();
    $app->handle('POST', '/tools/deploy/');
    return json_decode((string) ob_get_clean(), true) ?? [];
};
$queued = $send('queue');
$again = $send('queue');
if (($queued['result']['outcome'] ?? null) !== 'queued' || ($again['result']['task_id'] ?? null) !== ($queued['result']['task_id'] ?? 0) || !str_contains($again['result']['message'] ?? '', 'already queued')) {
    throw new RuntimeException('Queue action did not coalesce: ' . json_encode([$queued, $again]));
}
$now = $send('now');
if (($now['status'] ?? null) !== 'ok' || ($now['result']['outcome'] ?? null) !== 'deployed' || ($now['state']['commit'] ?? null) !== $argv[5]) {
    throw new RuntimeException('Deploy now did not complete its response: ' . json_encode($now));
}
$shipped = $now['shipped'] ?? null;
if (!is_array($shipped) || $shipped['new_commit'] !== $argv[5] || array_column($shipped['commits'], 'subject') !== ['change the deploy page'] || $shipped['more'] !== 0) {
    throw new RuntimeException('Deploy now did not say what it shipped: ' . json_encode($now));
}
if (!str_contains((string) file_get_contents($argv[4] . '/app/templates/pages/deploy.php'), 'replaced by the deploy under test')) {
    throw new RuntimeException('Deployed template was not written.');
}
PHP;
        $this->runScript($script, [$base, $target]);
    }

    public function testPageFollowsAnUpdateThatPrepares(): void
    {
        // A project of its own (links to this checkout, read only) so its state/prebuild.txt is private to the test.
        $project = sys_get_temp_dir() . '/deploy-prebuild-page-' . bin2hex(random_bytes(6));
        mkdir($project . '/state', 0777, true);
        foreach (scandir(dirname(__DIR__)) ?: [] as $entry) {
            if (!in_array($entry, ['.', '..', 'state'], true)) {
                symlink(dirname(__DIR__) . '/' . $entry, $project . '/' . $entry);
            }
        }
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
require $argv[1] . '/tests/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Deploy\Prebuild;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

$project = $argv[4];
$databasePath = $project . '/state/index.sqlite3';
$queuePath = $project . '/state/tasks.sqlite3';
putenv('FORUM_TASK_QUEUE_DATABASE_PATH=' . $queuePath);
$render = static function (Application $app, string $path): string {
    ob_start();
    $app->handle('GET', $path);
    return (string) ob_get_clean();
};
$_COOKIE = [];
TestViewerSession::signIn($argv[3]);
$app = new Application($project, $argv[2], $databasePath);
$render($app, '/threads/');
$page = $render($app, '/tools/deploy/');
if (str_contains($page, 'Deploy without preparing')) throw new RuntimeException('No prebuild: no button.');

$target = str_repeat('c', 40);
(new Prebuild($project))->update(['Target-Commit' => $target, 'Old-Commit' => str_repeat('a', 40), 'Action' => 'deploy', 'Step' => 'building', 'Started-At' => '2026-12-09T05:00:00Z']);
$store = new SqliteTaskQueueStore(new PDO('sqlite:' . $queuePath));
$task = $store->requestAutomaticRebuild(Prebuild::REASON)['task'];
$store->claimNext();
$store->recordTaskProgress((int) $task['id'], 'Read model: posts (12400/30000)');
$page = $render($app, '/tools/deploy/');
foreach (['preparing <code>cccccccccccc</code>: rebuilding site data', 'Read model: posts (12400/30000)', 'switches on its own', 'Deploy without preparing', 'name="prepare" value="0"', 'data-deploy-pending="1"'] as $needle) {
    if (!str_contains($page, $needle)) throw new RuntimeException('Preparing page missing: ' . $needle);
}
if (str_contains($page, '<th scope="row">Site data</th>')) throw new RuntimeException('The prebuild task shows as a rebuild too.');

$store->markFailed((int) $task['id'], 'read_model_rebuild_failed', 'Building the site data for cccccccccccc failed (exit 255)', false);
$page = $render($app, '/tools/deploy/');
foreach (['preparing <code>cccccccccccc</code> failed', 'failed (exit 255)', 'Deploy without preparing ships it now'] as $needle) {
    if (!str_contains($page, $needle)) throw new RuntimeException('Failed prebuild page missing: ' . $needle);
}

(new Prebuild($project))->update(['Step' => 'switching', 'Switch-At' => gmdate('Y-m-d\TH:i:s\Z')]);
$_SERVER = array_merge($_SERVER, ['HTTP_X_REQUESTED_WITH' => 'ForumDeploy', 'HTTP_HOST' => 'forum.test', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
$_POST = ['action' => 'status'];
ob_start();
try {
    $app->handle('POST', '/tools/deploy/');
    throw new RuntimeException('A request during the switch went on: ' . ob_get_contents());
} catch (ForumRewrite\Deploy\PrebuildSwitching) {
    // The front controller answers this with busy JSON, which the page script retries.
} finally {
    ob_end_clean();
}
PHP;
        try {
            $this->runScript($script, [$project]);
        } finally {
            exec('rm -rf ' . escapeshellarg($project));
        }
    }

    private function runScript(string $script, array $extra = []): void
    {
        $command = sprintf(
            'php -r %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'),
            escapeshellarg(self::OPERATOR),
        );
        foreach ($extra as $argument) {
            $command .= ' ' . escapeshellarg($argument);
        }
        exec($command . ' 2>&1', $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }

    /**
     * @param list<string> $command
     */
    private function capture(array $command): string
    {
        return (string) shell_exec(implode(' ', array_map('escapeshellarg', $command)));
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command): void
    {
        $pipes = [];
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException(implode(' ', $command) . ' failed: ' . $err);
        }
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($message !== '' ? $message . ': ' : '') . 'Failed asserting identical values. Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }
}

if (!function_exists('assertTrue')) {
    function assertTrue(bool $condition, string $message = 'Failed asserting that condition is true.'): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
}
