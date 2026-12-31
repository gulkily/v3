<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\Support\BlockLog;

/**
 * What this host lets a request do after its response is out (docs/reference/host_check.md).
 *
 * One check is three requests to /api/host_check:
 *
 * 1. `?run=1` answers at once with a token. After the response the same request waits
 *    WAIT_SECONDS and writes a marker; it also starts one detached command that writes a
 *    second marker. At most one run per RUN_EVERY_SECONDS, so the address cannot be used to
 *    hold PHP processes.
 * 2. The caller measures how long step 1 took to answer, waits, and sends
 *    `?token=<token>&elapsed=<milliseconds>`. The site compares the markers with that time and
 *    saves the result as a `Key: value` file.
 * 3. A request with no arguments returns the saved result.
 *
 * search aliases: host check, after-response check, fastcgi_finish_request check.
 */
final class HostCheck
{
    public const WAIT_SECONDS = 2;
    public const RUN_EVERY_SECONDS = 30;
    /** The caller reports within this long of the run, or the run is forgotten. */
    public const REPORT_WITHIN_SECONDS = 120;

    private static ?string $pendingToken = null;

    /**
     * @param (\Closure(): bool)|null $finish ends the response; default AfterResponse::finish()
     * @param (\Closure(string): bool)|null $startDetached starts a shell command apart from this request
     * @param (\Closure(): array{status: string, last_completed_at: ?string})|null $worker the task worker's last run
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly ?\Closure $finish = null,
        private readonly ?\Closure $startDetached = null,
        private readonly ?\Closure $worker = null,
        private readonly ?\Closure $sleep = null,
        private readonly ?\Closure $clock = null,
        /** Sends the buffered response when $finish could not; default AfterResponse::flush(). */
        private readonly ?\Closure $flush = null,
    ) {
    }

    public function resultPath(): string { return $this->directory() . '/host_check.txt'; }

    private function directory(): string { return $this->projectRoot . '/state/private'; }

    private function runPath(): string { return $this->directory() . '/host_check_run.txt'; }

    private function markerPath(string $kind): string { return $this->directory() . '/host_check_' . $kind . '_marker.txt'; }

    private function now(): float { return $this->clock !== null ? (float) ($this->clock)() : microtime(true); }

    /**
     * Step 1. Returns the response text; when it starts a run, afterResponse() must be called
     * once the text is sent (FrontController does this).
     */
    public function start(): string
    {
        $now = $this->now();
        $run = $this->readRun();
        if ($run !== null && $now - (float) $run['Started'] < self::RUN_EVERY_SECONDS) {
            return "Host-Check: wait\nRetry-After: " . (int) ceil(self::RUN_EVERY_SECONDS - ($now - (float) $run['Started'])) . "\n";
        }
        $token = bin2hex(random_bytes(8));
        if (!is_dir($this->directory()) && !@mkdir($this->directory(), 0700, true) && !is_dir($this->directory())) {
            return "Host-Check: failed\nStep: create " . $this->directory() . "\n";
        }
        @unlink($this->markerPath('response'));
        @unlink($this->markerPath('detached'));
        if (@file_put_contents($this->runPath(), BlockLog::format(['Token' => $token, 'Started' => sprintf('%.3f', $now)]), LOCK_EX) === false) {
            return "Host-Check: failed\nStep: write " . $this->runPath() . "\n";
        }
        self::$pendingToken = $token;

        return "Host-Check: started\nToken: " . $token . "\nWait-Seconds: " . (self::WAIT_SECONDS + 2) . "\n";
    }

    public static function pending(): bool { return self::$pendingToken !== null; }

    /** The work after step 1's response: the two markers. */
    public function afterResponse(): void
    {
        $token = self::$pendingToken;
        self::$pendingToken = null;
        if ($token === null) {
            return;
        }
        $detached = $this->markerPath('detached');
        $command = 'sleep 1; printf %s ' . escapeshellarg($token) . ' > ' . escapeshellarg($detached);
        $started = ($this->startDetached ?? self::startDetachedProcess(...))($command);

        $finish = $this->finish ?? AfterResponse::finish(...);
        $method = 'flush';
        if ($finish()) {
            $method = 'fastcgi_finish_request';
        } else {
            ($this->flush ?? AfterResponse::flush(...))();
        }
        ignore_user_abort(true);
        $respondedAt = $this->now();
        ($this->sleep ?? static function (int $seconds): void { sleep($seconds); })(self::WAIT_SECONDS);
        @file_put_contents($this->markerPath('response'), BlockLog::format([
            'Token' => $token,
            'Method' => $method,
            'Responded' => sprintf('%.3f', $respondedAt),
            'Written' => sprintf('%.3f', $this->now()),
            'Detached-Started' => $started ? 'yes' : 'no',
        ]), LOCK_EX);
    }

    /**
     * Step 2. `$elapsedMs` is how long the caller waited for step 1's answer. Returns the
     * saved result text, or a refusal that names what was wrong.
     */
    public function report(string $token, int $elapsedMs): string
    {
        $run = $this->readRun();
        if ($run === null || preg_match('/^[a-f0-9]{16}$/D', $token) !== 1 || !hash_equals((string) $run['Token'], $token)) {
            return "Host-Check: failed\nStep: report\nError: no run with this token\n";
        }
        if ($this->now() - (float) $run['Started'] > self::REPORT_WITHIN_SECONDS) {
            return "Host-Check: failed\nStep: report\nError: the run is older than " . self::REPORT_WITHIN_SECONDS . " seconds; run the check again\n";
        }
        $marker = $this->readBlock($this->markerPath('response'));
        $markerOk = $marker !== null && hash_equals($token, (string) ($marker['Token'] ?? ''));
        $method = $markerOk ? (string) $marker['Method'] : 'none';
        // The work took WAIT_SECONDS. An answer that arrived well before that left the request early.
        $early = $elapsedMs < self::WAIT_SECONDS * 750;
        if (!$markerOk) {
            $after = 'no';
            $detail = 'the request was stopped before its work finished';
        } elseif ($early) {
            $after = 'yes';
            $detail = $method === 'fastcgi_finish_request' ? 'fastcgi_finish_request()' : 'the response left on flush';
        } else {
            $after = 'no';
            $method = 'none';
            $detail = 'the response waited for the work (' . $elapsedMs . ' ms)';
        }
        $detachedMarker = is_file($this->markerPath('detached')) ? trim((string) @file_get_contents($this->markerPath('detached'))) : '';
        $detached = $detachedMarker !== '' && hash_equals($token, $detachedMarker);
        $worker = $this->worker !== null ? ($this->worker)() : ['status' => 'not_observed', 'last_completed_at' => null];

        $fields = [
            'Checked' => gmdate('Y-m-d\TH:i:s\Z', (int) $this->now()),
            'After-Response' => $after,
            'Method' => $method,
            'Detail' => $detail,
            'Response-Ms' => (string) $elapsedMs,
            'Detached-Worker' => $detached ? 'yes' : 'no',
            'Cron' => (string) $worker['status'],
            'Cron-Last-Run' => (string) ($worker['last_completed_at'] ?? 'none'),
            'Php' => PHP_VERSION . ' ' . PHP_SAPI,
        ];
        if (@file_put_contents($this->resultPath(), BlockLog::format($fields), LOCK_EX) === false) {
            return "Host-Check: failed\nStep: write " . $this->resultPath() . "\n";
        }
        // Keep the start time so the next run still waits RUN_EVERY_SECONDS; the token is spent.
        @file_put_contents($this->runPath(), BlockLog::format(['Token' => 'spent', 'Started' => (string) $run['Started']]), LOCK_EX);

        return "Host-Check: done\n" . rtrim(BlockLog::format($fields)) . "\n";
    }

    /** Step 3: the saved result, or null when no check has finished on this host. */
    public function saved(): ?array
    {
        return $this->readBlock($this->resultPath());
    }

    public function savedText(): string
    {
        $saved = $this->saved();

        return $saved === null ? "Host-Check: none\n" : "Host-Check: saved\n" . rtrim(BlockLog::format($saved)) . "\n";
    }

    /** True when the last check found that a request can keep working after its response. */
    public function afterResponseAllowed(): bool
    {
        return ($this->saved()['After-Response'] ?? 'no') === 'yes';
    }

    /** @return array<string, string>|null */
    private function readRun(): ?array
    {
        $run = $this->readBlock($this->runPath());

        return $run !== null && isset($run['Token'], $run['Started']) ? $run : null;
    }

    /** @return array<string, string>|null */
    private function readBlock(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        return BlockLog::parse((string) @file_get_contents($path))[0] ?? null;
    }

    private static function startDetachedProcess(string $command): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        $process = @proc_open('nohup sh -c ' . escapeshellarg($command) . ' > /dev/null 2>&1 &', [], $pipes);
        if (!is_resource($process)) {
            return false;
        }
        proc_close($process);

        return true;
    }
}
