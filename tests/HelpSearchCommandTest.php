<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

/**
 * ./v3 help <word> lists the commands whose usage line or description
 * (scripts/README.md) has every word. The report behind it: `./v3 | grep retract`
 * did not find delete-thread.
 */
final class HelpSearchCommandTest
{
    public function testAWordFindsACommandByItsDescription(): void
    {
        [$exit, $stdout, $stderr] = $this->run('./v3 help retract');

        assertSame(0, $exit);
        assertSame('', $stderr);
        assertStringContains('./v3 delete-thread <thread-id>', $stdout);
        assertStringContains('./v3 delete-record <record_path_or_id>', $stdout);
        assertStringContains("\n      Delete (remove, retract) a thread root", $stdout);
        assertStringContains('./v3 retraction-sweep', $stdout);
        assertStringNotContains('./v3 start', $stdout);
    }

    public function testEveryWordMustMatchAndCaseIsIgnored(): void
    {
        [$exit, $stdout] = $this->run('./v3 help THREAD delete');

        assertSame(0, $exit);
        assertStringContains('./v3 delete-thread <thread-id>', $stdout);
        assertStringNotContains('./v3 delete-record', $stdout);
    }

    public function testAGroupLineGetsOnlyItsOwnDescription(): void
    {
        [$exit, $stdout] = $this->run('./v3 help approval audit');

        assertSame(0, $exit);
        assertStringContains('./v3 approval audit', $stdout);
        assertStringContains('Audit who approved whom', $stdout);
        assertStringNotContains('Inspect or convert approval receipts', $stdout);
    }

    public function testNoMatchSaysSoAndExitsOne(): void
    {
        [$exit, $stdout, $stderr] = $this->run('./v3 help zzzz-no-such-word');

        assertSame(1, $exit);
        assertSame('', $stdout);
        assertStringContains('No command matches: zzzz-no-such-word', $stderr);
        assertStringContains('Run ./v3 help to see all commands.', $stderr);
    }

    public function testHelpWithNoWordStillPrintsEveryCommand(): void
    {
        [$exit, $stdout] = $this->run('./v3 help');

        assertSame(0, $exit);
        assertStringContains("Usage:\n  ./v3 start", $stdout);
        assertStringContains('./v3 help [word ...]', $stdout);
        assertStringContains('./v3 publish-keys zenmemes.com --dry-run', $stdout);
    }

    /** @return array{int,string,string} */
    private function run(string $command): array
    {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to run command.');
        }
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('Failed asserting that values are identical. Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

if (!function_exists('assertStringContains')) {
    function assertStringContains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output contains: ' . $needle);
        }
    }
}

if (!function_exists('assertStringNotContains')) {
    function assertStringNotContains(string $needle, string $haystack): void
    {
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output does not contain: ' . $needle);
        }
    }
}
