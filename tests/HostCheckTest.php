<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Host\HostCheck;
use ForumRewrite\Host\HostCheckClient;

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($message !== '' ? $message . ': ' : '') . 'Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

/** What the host check reports for each kind of host (docs/reference/host_check.md). */
final class HostCheckTest
{
    /** @var list<string> */
    private array $roots = [];

    public function __destruct()
    {
        foreach ($this->roots as $root) {
            foreach (glob($root . '/state/private/*') ?: [] as $file) { @unlink($file); }
            @rmdir($root . '/state/private'); @rmdir($root . '/state'); @rmdir($root);
        }
    }

    private function root(): string
    {
        $root = sys_get_temp_dir() . '/host-check-' . bin2hex(random_bytes(6));
        mkdir($root);

        return $this->roots[] = $root;
    }

    /** One whole check. `$detached` writes the second marker the way the shell command would. */
    private function check(string $root, bool $finishes, int $elapsedMs, bool $detached = true, ?array $worker = null, bool $killed = false): array
    {
        $now = 1000.0;
        $check = new HostCheck(
            $root,
            static fn (): bool => $finishes,
            static function (string $command) use ($detached): bool {
                if ($detached && preg_match("/printf %s '([a-f0-9]+)' > '([^']+)'/", $command, $match) === 1) {
                    file_put_contents($match[2], $match[1]);
                }
                return $detached;
            },
            static fn (): array => $worker ?? ['status' => 'fresh', 'last_completed_at' => '2026-12-30T12:00:00+00:00'],
            static function (int $seconds) use (&$now): void { $now += $seconds; },
            static function () use (&$now): float { return $now; },
            static function (): void {},
        );
        $token = HostCheckClient::fields($check->start())['Token'] ?? '';
        assertSame(true, HostCheck::pending());
        if ($killed) {
            // The host stopped the request: forget the pending work the way a dead process would.
            (new \ReflectionProperty(HostCheck::class, 'pendingToken'))->setValue(null, null);
        } else {
            $check->afterResponse();
        }
        assertSame(false, HostCheck::pending(), 'one run per request');

        return HostCheckClient::fields($check->report($token, $elapsedMs));
    }

    public function testFastcgiFinishRequestIsReportedAsWorkAfterTheResponse(): void
    {
        $result = $this->check($this->root(), true, 12);
        assertSame(['done', 'yes', 'fastcgi_finish_request', 'yes', 'fresh'], [$result['Host-Check'], $result['After-Response'], $result['Method'], $result['Detached-Worker'], $result['Cron']]);
    }

    public function testAnEarlyAnswerWithoutFastcgiIsReportedAsFlush(): void
    {
        $result = $this->check($this->root(), false, 40);
        assertSame(['yes', 'flush'], [$result['After-Response'], $result['Method']]);
    }

    public function testAnAnswerThatWaitedForTheWorkIsNo(): void
    {
        $result = $this->check($this->root(), false, 2010);
        assertSame(['no', 'none', 'the response waited for the work (2010 ms)'], [$result['After-Response'], $result['Method'], $result['Detail']]);
    }

    public function testARequestTheHostStoppedIsNo(): void
    {
        $result = $this->check($this->root(), true, 10, killed: true);
        assertSame(['no', 'the request was stopped before its work finished'], [$result['After-Response'], $result['Detail']]);
    }

    public function testNoDetachedWorkerAndNoCronAreReported(): void
    {
        $result = $this->check($this->root(), true, 10, detached: false, worker: ['status' => 'not_observed', 'last_completed_at' => null]);
        assertSame(['no', 'not_observed', 'none'], [$result['Detached-Worker'], $result['Cron'], $result['Cron-Last-Run']]);
    }

    public function testTheResultIsSavedAndReadBack(): void
    {
        $root = $this->root();
        assertSame("Host-Check: none\n", (new HostCheck($root))->savedText());
        assertSame(false, (new HostCheck($root))->afterResponseAllowed());
        $this->check($root, true, 10);
        $saved = (new HostCheck($root))->saved();
        assertSame(['yes', 'fastcgi_finish_request'], [$saved['After-Response'], $saved['Method']]);
        assertSame(true, (new HostCheck($root))->afterResponseAllowed());
        assertSame(true, str_starts_with((new HostCheck($root))->savedText(), "Host-Check: saved\nChecked: "));
    }

    public function testASecondRunWaitsAlsoAfterTheFirstWasReported(): void
    {
        $root = $this->root();
        $now = 1000.0;
        $clock = static function () use (&$now): float { return $now; };
        $check = new HostCheck($root, static fn (): bool => true, static fn (string $c): bool => false, null, static function (int $s): void {}, $clock, static function (): void {});
        $token = HostCheckClient::fields($check->start())['Token'];
        $check->afterResponse();
        assertSame('wait', HostCheckClient::fields($check->start())['Host-Check'], 'while the first run is open');
        assertSame('done', HostCheckClient::fields($check->report($token, 5))['Host-Check']);
        $now += 10;
        assertSame(['wait', '20'], array_values(HostCheckClient::fields($check->start())), 'after the report too');
        $now += 25;
        assertSame('started', HostCheckClient::fields($check->start())['Host-Check']);
        (new \ReflectionProperty(HostCheck::class, 'pendingToken'))->setValue(null, null);
    }

    public function testAReportNeedsTheTokenOfTheOpenRun(): void
    {
        $root = $this->root();
        $check = new HostCheck($root, static fn (): bool => true, static fn (string $c): bool => false, null, static function (int $s): void {}, null, static function (): void {});
        assertSame('failed', HostCheckClient::fields($check->report('0123456789abcdef', 5))['Host-Check'], 'no run');
        $token = HostCheckClient::fields($check->start())['Token'];
        $check->afterResponse();
        assertSame('failed', HostCheckClient::fields($check->report('0123456789abcdef', 5))['Host-Check'], 'wrong token');
        assertSame('done', HostCheckClient::fields($check->report($token, 5))['Host-Check']);
        assertSame('failed', HostCheckClient::fields($check->report('spent', 5))['Host-Check'], 'a spent run takes no report');
        assertSame('failed', HostCheckClient::fields($check->report($token, 5))['Host-Check'], 'a token works once');
    }

    public function testTheAddressAnswersWithoutARepositoryOrReadModel(): void
    {
        $root = $this->root();
        $front = new \ForumRewrite\Host\FrontController($root, $root . '/missing-repository', $root . '/missing.sqlite3', $root . '/missing-static');
        $get = static function (string $uri) use ($front): string {
            ob_start();
            try {
                $front->handle('GET', $uri);
            } finally {
                $text = (string) ob_get_clean();
            }
            return $text;
        };
        assertSame("Host-Check: none\n", $get('/api/host_check'));
        assertSame('failed', HostCheckClient::fields($get('/api/host_check?token=0123456789abcdef&elapsed=5'))['Host-Check']);
        assertSame("Host-Check: none\n", $get('/api/host_check?token=0123456789abcdef&elapsed=soon'), 'a report needs a number');
    }

    public function testTheClientRunsTheThreeRequestsAndSendsItsOwnTiming(): void
    {
        $asked = [];
        $slept = [];
        $client = new HostCheckClient(static function (string $url, int $timeout) use (&$asked): array {
            $asked[] = $url;
            return str_contains($url, 'run=1')
                ? ['body' => "Host-Check: started\nToken: 0123456789abcdef\nWait-Seconds: 4\n", 'ms' => 2100, 'error' => '']
                : ['body' => "Host-Check: done\nAfter-Response: no\n", 'ms' => 5, 'error' => ''];
        }, static function (int $seconds) use (&$slept): void { $slept[] = $seconds; });
        $result = $client->check('https://example.test', 15, static function (string $line): void {});
        assertSame(true, $result['ok']);
        assertSame(['https://example.test/api/host_check?run=1', 'https://example.test/api/host_check?token=0123456789abcdef&elapsed=2100'], $asked);
        assertSame([2], $slept, 'the wait is shortened by the time the answer already took');
    }

    public function testTheClientNamesTheStepThatFailed(): void
    {
        $client = new HostCheckClient(static fn (string $url, int $timeout): array => ['body' => null, 'ms' => 15000, 'error' => 'no complete answer (limit 15 s)'], static function (int $s): void {});
        $result = $client->check('https://example.test', 15, static function (string $line): void {});
        assertSame(false, $result['ok']);
        assertSame(true, str_contains($result['text'], "Step: start the check\n") && str_contains($result['text'], 'no complete answer (limit 15 s)'));

        $busy = new HostCheckClient(static fn (string $url, int $timeout): array => ['body' => "Host-Check: wait\nRetry-After: 12\n", 'ms' => 3, 'error' => ''], static function (int $s): void {});
        assertSame("A check ran a moment ago. Try again in 12 seconds.\n", $busy->check('https://example.test', 15, static function (string $line): void {})['text']);
    }
}
