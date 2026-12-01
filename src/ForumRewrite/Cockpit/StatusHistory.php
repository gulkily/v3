<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * Keeps each change of a module's level in state/logs/status_history.txt, one
 * `Key: value` block per change, never rotated (the format of
 * deploy_history.txt). state/ is outside the content repository, so the file
 * stays out of every export. status_history.last holds the last level per
 * module so a run compares without reading the whole history; it is rebuilt
 * from the history when missing.
 *
 * Levels change only when someone looks (a Tools view or /tools/status.txt),
 * so the history has gaps between views.
 */
final class StatusHistory
{
    private readonly string $historyPath;
    private readonly string $lastPath;

    public function __construct(string $stateRoot)
    {
        $this->historyPath = rtrim($stateRoot, '/') . '/logs/status_history.txt';
        $this->lastPath = rtrim($stateRoot, '/') . '/logs/status_history.last';
    }

    /**
     * Appends one block per module whose level differs from its last recorded
     * level. If another run holds the lock, this run skips: that run records
     * the same state.
     *
     * @param list<StatusResult> $results
     * @return int blocks appended
     */
    public function record(array $results, string $at): int
    {
        $directory = dirname($this->historyPath);
        if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            return 0;
        }
        $lock = @fopen($this->lastPath, 'c+');
        if ($lock === false) {
            return 0;
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return 0;
            }
            $last = $this->readLast($lock);
            $blocks = '';
            $appended = 0;
            foreach ($results as $result) {
                $old = $last[$result->module] ?? '-';
                if ($old === $result->level) {
                    continue;
                }
                $blocks .= self::block(['Changed-At' => $at, 'Module' => $result->module, 'Old-Level' => $old, 'New-Level' => $result->level, 'Value' => $result->value]);
                $last[$result->module] = $result->level;
                $appended++;
            }
            if ($appended > 0) {
                if (@file_put_contents($this->historyPath, $blocks, FILE_APPEND | LOCK_EX) === false) {
                    return 0;
                }
                $lines = '';
                foreach ($last as $module => $level) {
                    $lines .= $module . ': ' . $level . "\n";
                }
                ftruncate($lock, 0);
                rewind($lock);
                fwrite($lock, $lines);
                fflush($lock);
            }
            flock($lock, LOCK_UN);

            return $appended;
        } finally {
            fclose($lock);
        }
    }

    /**
     * Newest first.
     *
     * @return list<array<string, string>>
     */
    public function entries(int $limit = 50): array
    {
        $blocks = self::blocks(is_file($this->historyPath) ? (string) @file_get_contents($this->historyPath) : '');

        return array_slice(array_reverse($blocks), 0, $limit);
    }

    /**
     * @param resource $lock
     * @return array<string, string>
     */
    private function readLast($lock): array
    {
        $last = [];
        rewind($lock);
        $text = (string) stream_get_contents($lock);
        if (trim($text) === '') {
            foreach (self::blocks(is_file($this->historyPath) ? (string) @file_get_contents($this->historyPath) : '') as $fields) {
                if (isset($fields['Module'], $fields['New-Level'])) {
                    $last[$fields['Module']] = $fields['New-Level'];
                }
            }

            return $last;
        }
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^([a-z]+): (\S+)$/', trim($line), $m) === 1) {
                $last[$m[1]] = $m[2];
            }
        }

        return $last;
    }

    /** @param array<string, string> $fields */
    private static function block(array $fields): string
    {
        $lines = [];
        foreach ($fields as $label => $value) {
            $value = trim(str_replace(["\r", "\n"], ' ', $value));
            $lines[] = $label . ': ' . ($value === '' ? '-' : $value);
        }

        return implode("\n", $lines) . "\n\n";
    }

    /** @return list<array<string, string>> */
    private static function blocks(string $text): array
    {
        $blocks = [];
        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $chunk) {
            $fields = [];
            foreach (explode("\n", $chunk) as $line) {
                $parts = explode(': ', $line, 2);
                if (count($parts) === 2) {
                    $fields[trim($parts[0])] = trim($parts[1]);
                }
            }
            if ($fields !== []) {
                $blocks[] = $fields;
            }
        }

        return $blocks;
    }
}
