<?php

declare(strict_types=1);

namespace ForumRewrite\Deploy;

use ForumRewrite\Support\PhpCli;

/**
 * Runs a deploy's prebuild inside the read-model rebuild task: the incoming code, from its
 * exported copy, builds its read model beside the live one. Every line it prints becomes a
 * progress line on the task, which is also the task's heartbeat (cycle 1), so a dead build is
 * noticed and retried like any rebuild.
 */
final class PrebuildTaskHandler
{
    /** A build silent this long is stopped; the rebuild heartbeat counts a task dead at 120 s. */
    public const SILENT_SECONDS = 110;

    /** Builds tried while content keeps moving, before the switch builds under the write lock. */
    public const BUILD_ATTEMPTS = 2;

    /**
     * @param \Closure(string): void $report records one progress line on the task
     * @param (\Closure(list<string>, \Closure(string): void): array{code: int, lines: list<string>})|null $runBuild
     *        runs a command and streams its lines; tests replace the child process
     */
    public function __construct(
        private readonly Prebuild $prebuild,
        private readonly \Closure $report,
        private readonly ?\Closure $runBuild = null,
        private readonly ?PrebuildSwitch $switch = null,
    ) {
    }

    /**
     * The task's work: build the candidate, then switch. Content that moves during the build is
     * caught up by the build itself (cycle 4b); a build that can't catch up builds again, up to
     * {@see self::BUILD_ATTEMPTS} times, and the switch takes it from there.
     *
     * @throws PrebuildFailed
     */
    public function run(): void
    {
        $candidate = '';
        for ($attempt = 1; $attempt <= self::BUILD_ATTEMPTS && $candidate === ''; $attempt++) {
            $built = $this->build();
            if ($built === null) {
                ($this->report)('Preparing update: stopped');
                return;
            }
            $candidate = $built;
            if ($candidate === '') {
                ($this->report)('Preparing update: new posts landed during the build; building again');
            }
        }
        if ($candidate !== '') {
            ($this->report)('Preparing update: site data built');
        }
        if ($this->switch === null) {
            if ($candidate === '') {
                throw new PrebuildFailed('New posts kept landing during the build (' . self::BUILD_ATTEMPTS . ' tries).');
            }
            return;
        }
        // A candidate still behind is caught up under the write lock, inside the switch; when it
        // can't be, the switch builds again outside the lock, and as a last resort inside it.
        $this->switch->run($candidate, $this->report, fn (): ?string => $this->build());
    }

    /**
     * Builds the candidate. Returns its path, or null when the prebuild was stopped meanwhile
     * (Deploy without preparing) and there is nothing left to do.
     *
     * @throws PrebuildFailed when the build fails; the task fails and is retried within its attempts
     */
    public function build(): ?string
    {
        $record = $this->prebuild->record();
        if ($record === null) {
            return null;
        }
        $target = $record['Target-Commit'];
        $script = $this->prebuild->exportPath($target) . '/scripts/task_queue.php';
        if (!is_file($script)) {
            throw new PrebuildFailed('The exported copy of ' . substr($target, 0, 12) . ' has no build script: ' . $script);
        }
        ($this->report)('Preparing update to ' . substr($target, 0, 12) . ': building its site data');
        $command = [PhpCli::binary(), $script, 'prebuild-candidate',
            '--repository-root=' . $this->prebuild->repositoryRoot(), '--database-path=' . $this->prebuild->databasePath()];
        $result = ($this->runBuild ?? self::stream(...))($command, $this->report);

        $current = $this->prebuild->record();
        if ($current === null || $current['Target-Commit'] !== $target) {
            return null; // stopped or replaced while building
        }
        if ($result['code'] === 3) {
            // Posts kept landing while it caught up: the kept file goes to the switch, which
            // catches up the rest under the write lock. No file: it couldn't catch up; build again.
            $kept = '';
            foreach ($result['lines'] as $line) {
                if (str_starts_with($line, 'Behind: ') && is_file(substr($line, strlen('Behind: ')))) {
                    $kept = substr($line, strlen('Behind: '));
                }
            }
            if ($kept !== '') {
                $this->prebuild->update(['Candidate' => $kept, 'Built-At' => gmdate('Y-m-d\TH:i:s\Z')]);
            }
            return $kept;
        }
        $candidate = '';
        foreach ($result['lines'] as $line) {
            if (str_starts_with($line, 'Candidate: ')) {
                $candidate = substr($line, strlen('Candidate: '));
            }
        }
        if ($result['code'] !== 0 || $candidate === '' || !is_file($candidate)) {
            $last = implode(' | ', array_slice($result['lines'], -3));
            throw new PrebuildFailed('Building the site data for ' . substr($target, 0, 12) . ' failed (exit ' . $result['code'] . ')'
                . ($last !== '' ? ': ' . $last : '.'));
        }
        $this->prebuild->update(['Candidate' => $candidate, 'Built-At' => gmdate('Y-m-d\TH:i:s\Z')]);

        return $candidate;
    }

    /**
     * Runs a command, passing each output line to $report as it arrives. A command silent for
     * {@see self::SILENT_SECONDS} is stopped and reported as exit 124.
     *
     * @param list<string> $command
     * @param \Closure(string): void $report
     * @return array{code: int, lines: list<string>}
     */
    public static function stream(array $command, \Closure $report): array
    {
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($process)) {
            return ['code' => 127, 'lines' => ['Could not start ' . $command[0]]];
        }
        stream_set_blocking($pipes[1], false);
        $lines = [];
        $buffer = '';
        $heardAt = microtime(true);
        $emit = static function (string $line) use (&$lines, $report): void {
            $line = rtrim($line, "\r");
            if ($line === '') {
                return;
            }
            $lines[] = $line;
            if (count($lines) > 200) {
                array_shift($lines);
            }
            $report($line);
        };
        while (true) {
            $chunk = (string) stream_get_contents($pipes[1]);
            if ($chunk !== '') {
                $heardAt = microtime(true);
                $buffer .= $chunk;
                while (($newline = strpos($buffer, "\n")) !== false) {
                    $emit(substr($buffer, 0, $newline));
                    $buffer = substr($buffer, $newline + 1);
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $buffer .= (string) stream_get_contents($pipes[1]);
                foreach (explode("\n", $buffer) as $line) {
                    $emit($line);
                }
                fclose($pipes[1]);
                proc_close($process);

                return ['code' => (int) $status['exitcode'], 'lines' => $lines];
            }
            if (microtime(true) - $heardAt > self::SILENT_SECONDS) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                proc_close($process);
                $lines[] = 'Stopped: no output for ' . self::SILENT_SECONDS . ' s';

                return ['code' => 124, 'lines' => $lines];
            }
            usleep(50000);
        }
    }
}
