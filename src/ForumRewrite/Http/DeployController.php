<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\Deploy\AppUpdate;
use ForumRewrite\Support\BlockLog;
use ForumRewrite\TaskQueue\DetachedTaskQueueLauncher;
use ForumRewrite\TaskQueue\SqliteTaskQueueStore;
use ForumRewrite\Tools\ToolsPageSupport;
use ForumRewrite\ToyInstaller;
use ForumRewrite\ToyPack;
use PDO;

/**
 * `/tools/deploy/`: update the application checkout from the site.
 *
 * Opening the page never contacts GitHub: it shows AppUpdate::inspect(), the
 * latest queued deploy task and the worker heartbeat. The controls render only
 * for a session-authenticated root-approved operator; this is a security gate,
 * so it is decided on the server like the other operator tool pages.
 */
final class DeployController
{
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly AppUpdate $update,
        private readonly string $queueDatabasePath,
        private readonly ?string $sourceRepositoryUrl = null,
        /** For the cron line shown when the task worker isn't running. */
        private readonly ?string $projectRoot = null,
    ) {
    }

    /**
     * @param array<string, mixed>|null $rollbackPreview from {@see AppUpdate::rollbackPreview()}, to ask for confirmation
     * @param array<string, mixed>|null $returnPreview from {@see AppUpdate::returnToMainPreview()}, to ask for confirmation
     */
    public function render(?string $notice = null, ?array $rollbackPreview = null, ?array $returnPreview = null): string
    {
        $canDeploy = $this->routeServices->securityReviewAllowed();

        return $this->routeServices->renderPageTemplate(
            'deploy.php',
            [
                'toolNavOptions' => ToolsPageSupport::navOptions('deploy'),
                'canDeploy' => $canDeploy,
                'deployState' => $this->state(),
                'deployNotice' => $notice,
                'deployVersions' => $this->update->versions(),
                'rollbackPreview' => $rollbackPreview,
                'returnPreview' => $returnPreview,
                'commitLinkBase' => $this->commitLinkBase(),
                'cronLine' => $this->projectRoot === null ? null : \ForumRewrite\TaskQueue\TaskQueueCron::workerLine($this->projectRoot),
            ],
            'Deploy',
            'tools',
            $canDeploy ? ['/assets/deploy_control.js', '/assets/deploy_celebrate.js'] : [],
        );
    }

    /**
     * POST /tools/deploy/ with `action` = status | check | queue | now | rollback_preview | rollback
     * | return_preview | return_to_main | toys | toys_check (the rollback pair takes `commit`, a version from the
     * history; the return pair leaves a branch other than main for origin/main). `check` takes an optional
     * `max_age` in seconds: a fetch newer than that is reused instead of contacting GitHub.
     * `now` takes an optional `expect`, the full origin/main commit a `check` reported (state
     * `remote_commit`): the deploy is refused with `target_moved` if the tip has moved since.
     * `toys` updates the installed toy packs, or with `toy` only the pack that holds that toy.
     * `toys_check` asks their repositories for newer versions and installs nothing.
     * The page script sends JSON with `X-Requested-With: ForumDeploy` and gets
     * JSON back; a plain form post (no script) gets the page with a notice.
     */
    public function submit(array $query): void
    {
        $wantsJson = self::scriptHeaderPresent();
        $headers = ['Cache-Control: no-store'];
        if (!$this->sameOrigin()) {
            $this->respond($wantsJson, 403, ['status' => 'error', 'error' => 'Same-origin request required.'], $headers);
            return;
        }
        if (!$this->routeServices->securityReviewAllowed()) {
            $this->respond($wantsJson, 403, ['status' => 'error', 'error' => 'Deploying requires a signed-in root-approved operator.'], $headers);
            return;
        }
        $input = $this->routeServices->requestData($query);
        $action = (string) ($input['action'] ?? '');
        $actor = $this->routeServices->viewerSessions()->identityId();
        $expect = strtolower(trim((string) ($input['expect'] ?? '')));
        if ($action === 'now' && $expect !== '' && preg_match('/^[0-9a-f]{40,64}$/', $expect) !== 1) {
            $this->respond($wantsJson, 400, ['status' => 'error', 'error' => 'expect must be a full commit SHA, as deploy check reports it.'], $headers);
            return;
        }

        $result = match ($action) {
            'status' => ['outcome' => 'status', 'message' => ''],
            'check' => $this->update->check(self::INSTANT_TIMEOUT_SECONDS, self::maxAge($input['max_age'] ?? null)),
            'queue' => $this->queue($actor),
            'now' => $this->deployNow($actor, $expect === '' ? null : $expect, ($input['prepare'] ?? '1') !== '0'),
            'rollback_preview' => $this->update->rollbackPreview((string) ($input['commit'] ?? '')) + ['outcome' => 'preview'],
            'rollback' => $this->rollbackNow((string) ($input['commit'] ?? ''), $actor, ($input['prepare'] ?? '1') !== '0'),
            'return_preview' => $this->update->returnToMainPreview() + ['outcome' => 'preview'],
            'return_to_main' => $this->returnToMainNow($actor),
            'toys' => $this->updateToys((string) ($input['toy'] ?? ''), $actor),
            'toys_check' => $this->checkToys(($input['fresh'] ?? '') === '1' || ($input['fresh'] ?? null) === true),
            default => null,
        };
        if ($result === null) {
            $this->respond($wantsJson, 400, ['status' => 'error', 'error' => 'Unknown deploy action.'], $headers);
            return;
        }
        unset($result['state']);
        if (in_array($action, ['rollback', 'return_to_main'], true) && !$wantsJson && in_array($result['outcome'] ?? null, ['rolled_back', 'returned'], true)) {
            // Send the browser back to the page, so a reload does not post the rollback again.
            $this->routeServices->sendRedirect('/tools/deploy/', (string) $result['message'], 303, $headers, 'tools');
            return;
        }
        if ($action === 'rollback_preview' && !$wantsJson) {
            // Without a script the page itself asks for confirmation, or says why it cannot.
            $this->routeServices->sendHtml($this->render($result['commit'] === null ? $result['message'] : null, $result['commit'] === null ? null : $result), 200, $headers);
            return;
        }
        if ($action === 'return_preview' && !$wantsJson) {
            $this->routeServices->sendHtml($this->render($result['branch'] === null ? $result['message'] : null, null, $result['branch'] === null ? null : $result), 200, $headers);
            return;
        }
        $state = $this->publicState();
        $payload = ['status' => 'ok', 'action' => $action, 'result' => $result, 'state' => $state];
        // The Deployed dialog (deploy_celebrate.js) shows what a deploy shipped: from Deploy now's
        // own reply, or, after a queued deploy, from the status poll that sees it finish.
        $shipped = match (true) {
            ($result['outcome'] ?? null) === 'deployed' => $this->shipped((string) ($result['old_commit'] ?? ''), (string) ($result['new_commit'] ?? ''), (string) ($result['message'] ?? '')),
            $action === 'status' && ($state['latest']['Outcome'] ?? null) === 'deployed'
                => $this->shipped((string) ($state['latest']['Old-Commit'] ?? ''), (string) ($state['latest']['New-Commit'] ?? ''), (string) ($state['latest']['Message'] ?? '')),
            default => null,
        };
        if ($shipped !== null) {
            $payload['shipped'] = $shipped;
        }
        $this->respond($wantsJson, 200, $payload, $headers);
    }

    /**
     * What a deploy from $old to $new shipped, for the Deployed dialog: both commits, the commits
     * in between (capped, newest first), a link to the change and the server's notes beyond
     * "Updated to <commit>." (kept local edits, a queued rebuild).
     *
     * @return array{old_commit: string, new_commit: string, commits: list<array{commit: string, subject: string, url: ?string}>, more: int, compare_url: ?string, notes: string}|null
     */
    private function shipped(string $old, string $new, string $message): ?array
    {
        if (preg_match('/^[0-9a-f]{40,64}$/', $old) !== 1 || preg_match('/^[0-9a-f]{40,64}$/', $new) !== 1 || $old === $new) {
            return null;
        }
        [$commits, $more] = $this->update->commitsBetween($old, $new);
        $base = $this->commitLinkBase();

        return [
            'old_commit' => $old,
            'new_commit' => $new,
            'commits' => array_map(static fn (array $c): array => [
                'commit' => $c['commit'],
                'subject' => $c['subject'],
                'url' => $base === null ? null : $base . '/commit/' . $c['commit'],
            ], $commits),
            'more' => $more,
            'compare_url' => $this->compareUrl($old, $new),
            'notes' => trim((string) preg_replace('/^Updated to [0-9a-f]+\.\s*/', '', $message)),
        ];
    }

    /**
     * The one place that says where "See what changed" goes. GitHub's compare page for now; an
     * in-house "what changed" page can take its place here later.
     */
    private function compareUrl(string $old, string $new): ?string
    {
        $base = $this->commitLinkBase();

        return $base === null ? null : $base . '/compare/' . $old . '...' . $new;
    }

    /**
     * A request from the page script, which reads only JSON. The front controller uses this to
     * answer failures that happen before this controller runs (busy, site data updating) in
     * JSON too, rather than with the visitor's HTML page.
     */
    public static function isScriptRequest(string $method, string $requestUri): bool
    {
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

        return $method === 'POST' && ($path === '/tools/deploy/' || $path === '/tools/deploy') && self::scriptHeaderPresent();
    }

    private static function scriptHeaderPresent(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'ForumDeploy';
    }

    private const INSTANT_TIMEOUT_SECONDS = 60;
    private const TOY_CHECK_TIMEOUT_SECONDS = 10;
    private const TOY_ANSWER_SECONDS = 3600;

    /** Shortest and longest fetch age a `check` may accept; without `max_age` it always fetches. */
    private const MIN_MAX_AGE_SECONDS = 60;
    private const MAX_MAX_AGE_SECONDS = 86400;

    private static function maxAge(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return max(self::MIN_MAX_AGE_SECONDS, min(self::MAX_MAX_AGE_SECONDS, (int) $value));
    }

    /**
     * @return array<string, mixed>
     */
    private function queue(string $actor): array
    {
        try {
            $directory = dirname($this->queueDatabasePath);
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Task queue directory is not writable.');
            }
            $queued = $this->update->queue(new SqliteTaskQueueStore(new PDO('sqlite:' . $this->queueDatabasePath)), $actor);
        } catch (\Throwable $throwable) {
            return ['outcome' => 'failed', 'reason' => 'queue_unavailable', 'message' => 'Could not queue the deploy: ' . $throwable->getMessage()];
        }

        return ['outcome' => 'queued', 'reason' => null, 'task_id' => $queued['task_id'],
            'message' => $queued['enqueued'] ? 'Queued for the task worker.' : 'A deploy is already queued.'];
    }

    /**
     * @return array<string, mixed>
     */
    private function deployNow(string $actor, ?string $expect = null, bool $prepare = true): array
    {
        // Finish the pull even if the phone drops the connection; the result
        // is in the attempt log either way.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(self::INSTANT_TIMEOUT_SECONDS * 2 + 30);
        }

        return $this->update->deploy($actor, AppUpdate::MODE_INSTANT, self::INSTANT_TIMEOUT_SECONDS, $expect, $prepare);
    }

    /**
     * @return array<string, mixed>
     */
    private function rollbackNow(string $commit, string $actor, bool $prepare = true): array
    {
        // As with Deploy now: finish even if the phone drops the connection.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(self::INSTANT_TIMEOUT_SECONDS * 2 + 30);
        }

        return $this->update->rollback($commit, $actor, AppUpdate::MODE_INSTANT, self::INSTANT_TIMEOUT_SECONDS, $prepare);
    }

    /**
     * @return array<string, mixed>
     */
    private function returnToMainNow(string $actor): array
    {
        // As with Deploy now: finish even if the phone drops the connection.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(self::INSTANT_TIMEOUT_SECONDS * 2 + 30);
        }

        return $this->update->returnToMain($actor, AppUpdate::MODE_INSTANT, self::INSTANT_TIMEOUT_SECONDS);
    }

    /**
     * Updates toy packs from the addresses they were installed from; the request can't name one.
     *
     * @return array<string, mixed> with old_commit and new_commit when it was about one pack
     */
    private function updateToys(string $slug, string $actor): array
    {
        $folder = ActiveToyPacks::installFolder();
        $toy = $slug === '' ? null : ActiveToyPacks::toys()[$slug] ?? null;
        $paths = match (true) {
            $slug === '' => ToyInstaller::installed($folder),
            $toy !== null && ActiveToyPacks::isInstalled($toy['pack']) => [$toy['pack']->path()],
            default => [],
        };
        if ($paths === []) {
            return ['outcome' => 'refused', 'reason' => 'not_installed', 'message' => $slug === '' ? 'No toy packs are installed here.' : "No installed pack has the toy '{$slug}'."];
        }
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(count($paths) * (self::INSTANT_TIMEOUT_SECONDS + 30) + 30);
        }

        $installer = new ToyInstaller($folder, self::INSTANT_TIMEOUT_SECONDS);
        [$messages, $changed, $failed, $commits] = [[], false, false, []];
        foreach ($paths as $path) {
            $name = basename($path);
            $old = ToyPack::fromFolder($path)->commit();
            try {
                ['pack' => $pack, 'result' => $result] = $installer->update($name);
            } catch (\RuntimeException $error) {
                $failed = true;
                $messages[] = $error->getMessage();
                continue;
            }
            $commits = ['old_commit' => $old, 'new_commit' => $pack->commit()];
            $messages[] = implode(', ', array_column($pack->toys(), 'name')) . ($result === 'unchanged' ? ' is up to date.' : ' updated.');
            if ($result === 'unchanged') continue;
            $changed = true;
            BlockLog::append(dirname($folder) . '/logs/toy_updates.txt', [
                'Updated-At' => gmdate('Y-m-d\TH:i:s\Z'), 'Pack' => $name, 'Actor' => $actor,
                'Old-Commit' => (string) $old, 'New-Commit' => (string) $pack->commit(),
            ]);
        }
        $unpublished = $changed && $this->projectRoot !== null ? ActiveToyPacks::publishError($this->projectRoot . '/public') : null;
        if ($unpublished !== null) $messages[] = $unpublished;
        $failed = $failed || $unpublished !== null;

        return ['outcome' => $failed ? 'failed' : ($changed ? 'updated' : 'up_to_date'), 'reason' => $failed ? 'toy_update_failed' : null, 'message' => implode("\n", $messages)]
            + (count($paths) === 1 ? $commits : []);
    }

    /** @return array{outcome: string, reason: null, message: string, toys: list<string>, checked_at: string} the toys that show Update, and when that was last looked at */
    private function checkToys(bool $fresh): array
    {
        $folder = ActiveToyPacks::installFolder();
        if (function_exists('set_time_limit')) {
            @set_time_limit(count(ToyInstaller::installed($folder)) * self::TOY_CHECK_TIMEOUT_SECONDS + 30);
        }
        // An answer is good for an hour. A reload of the Toys page asks with `fresh`, and then for a minute.
        (new ToyInstaller($folder, self::TOY_CHECK_TIMEOUT_SECONDS))->check($fresh ? self::MIN_MAX_AGE_SECONDS : self::TOY_ANSWER_SECONDS);
        $waiting = array_filter(ActiveToyPacks::toys(), static fn (array $toy): bool => ActiveToyPacks::isInstalled($toy['pack']) && ToyInstaller::updateWaiting($toy['pack']));

        return ['outcome' => 'checked', 'reason' => null, 'message' => '', 'toys' => array_keys($waiting), 'checked_at' => ToyInstaller::checkedAt($folder)];
    }

    /**
     * @return array<string, mixed>
     */
    private function publicState(): array
    {
        $state = $this->state();

        return [
            'commit' => $state['commit'],
            // The origin/main commit of the last fetch: what `now` would ship, for its `expect`.
            'remote_commit' => $state['remote_commit'] ?? null,
            'behind' => $state['behind'],
            'last_checked_at' => $state['last_checked_at'],
            'busy' => $state['busy'],
            'worker' => $state['worker'],
            'task_status' => $state['task']['status'] ?? null,
            'rebuild_status' => $state['rebuild']['status'] ?? null,
            'rebuild_progress' => $state['rebuild']['progress'] ?? null,
            // A deploy preparing its site data: target, step (building, switching, code_moved) and whether it failed.
            'prebuild_target' => $state['prebuild']['target'] ?? null,
            'prebuild_step' => $state['prebuild']['step'] ?? null,
            'prebuild_failed' => $state['prebuild']['failed'] ?? false,
            'latest' => $state['latest'],
        ];
    }

    private function sameOrigin(): bool
    {
        return SameOriginRequest::check();
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $headers
     */
    private function respond(bool $json, int $status, array $payload, array $headers): void
    {
        if ($json) {
            $this->routeServices->sendJson($payload, $status, $headers);
            return;
        }
        $notice = $payload['status'] === 'ok'
            ? (string) ($payload['result']['message'] ?? '')
            : (string) ($payload['error'] ?? 'Request refused.');
        $this->routeServices->sendHtml($this->render($notice), $status, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $state = $this->update->inspect();
        $state['worker'] = 'not_observed';
        $state['worker_last_completed_at'] = null;
        $state['task'] = null;
        $state['rebuild'] = null;
        $record = $this->update->prebuild()->record();
        $state['prebuild'] = $record === null ? null : [
            'target' => $record['Target-Commit'],
            'action' => $record['Action'] ?? 'deploy',
            'step' => $record['Step'] ?? 'building',
            'started_at' => $record['Started-At'] ?? null,
            'failed' => false,
        ];
        $store = $this->existingStore();
        if ($store !== null) {
            try {
                $heartbeat = $store->executorHeartbeatStatus();
                $state['worker'] = $heartbeat['status'];
                $state['worker_last_completed_at'] = $heartbeat['last_completed_at'];
                $state['task'] = $store->latestByType(SqliteTaskQueueStore::APP_UPDATE);
                $state['rebuild'] = $this->rebuildState($store);
                if ($state['prebuild'] !== null) {
                    // The prebuild runs as the read-model task, under its own recovery reason.
                    $recovery = $store->automaticRecoveryStatus(\ForumRewrite\Deploy\Prebuild::REASON);
                    $state['prebuild']['failed'] = ($recovery['status'] ?? null) === 'blocked' || ($state['rebuild']['status'] ?? null) === 'failed';
                }
            } catch (\Throwable) {
                $state['worker'] = 'unavailable';
            }
        }

        return $state;
    }

    /**
     * Incoming commits link to the source repository only on GitHub, whose
     * /commit/<sha> and /compare/<a>...<b> paths are known; other hosts get
     * plain text rather than guessed URLs.
     */
    private function commitLinkBase(): ?string
    {
        $url = $this->sourceRepositoryUrl;
        if ($url === null || strtolower((string) parse_url($url, PHP_URL_HOST)) !== 'github.com') {
            return null;
        }

        return preg_replace('/\.git$/', '', $url);
    }

    /**
     * The latest read-model rebuild task, with its newest progress line, so the page can follow
     * a rebuild a deploy queued.
     *
     * @return array{status: string, progress: ?string, requested_at: ?string, attempts: string, duration_seconds: ?int, error: ?string, log: list<string>, phase_times: list<array{phase: string, seconds: float, attempt: int}>}|null
     */
    private function rebuildState(SqliteTaskQueueStore $store): ?array
    {
        $task = $store->latestByType(SqliteTaskQueueStore::REBUILD_READ_MODEL);
        if ($task === null) {
            return null;
        }
        $progress = null;
        foreach ($store->recentTaskProgress(50) as $event) {
            if ((int) $event['task_id'] === (int) $task['id']) {
                $progress = (string) $event['message'];
                break;
            }
        }

        $requestedAt = isset($task['requested_at']) ? strtotime((string) $task['requested_at']) : false;
        $completedAt = isset($task['completed_at']) ? strtotime((string) $task['completed_at']) : false;

        return [
            'status' => (string) $task['status'],
            'progress' => $progress,
            'requested_at' => $task['requested_at'] ?? null,
            'attempts' => $task['attempts'] . ' of ' . $task['max_attempts'],
            // From queued to done or failed: what a visitor waited, restarts included.
            'duration_seconds' => $requestedAt !== false && $completedAt !== false ? max(0, $completedAt - $requestedAt) : null,
            'error' => $task['status'] === 'failed' ? trim(($task['failure_code'] ?? '') . ': ' . ($task['failure_message'] ?? ''), ': ') : null,
            'log' => DetachedTaskQueueLauncher::logTail($this->queueDatabasePath, 40),
            'phase_times' => $task['status'] === 'completed' ? $store->phaseTimes((int) $task['id']) : [],
        ];
    }

    private function existingStore(): ?SqliteTaskQueueStore
    {
        if (!is_file($this->queueDatabasePath)) {
            return null;
        }
        try {
            return new SqliteTaskQueueStore(new PDO('sqlite:' . $this->queueDatabasePath));
        } catch (\Throwable) {
            return null;
        }
    }
}
