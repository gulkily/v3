<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * An append-only file of `Key: value` blocks separated by blank lines: the format of
 * state/logs/deploy_history.txt and status_history.txt. Writing never throws; a page or a
 * rebuild must not fail because its log could not be written.
 */
final class BlockLog
{
    /** @param array<string, string> $fields */
    public static function format(array $fields): string
    {
        $lines = [];
        foreach ($fields as $label => $value) {
            $value = trim(str_replace(["\r", "\n"], ' ', $value));
            $lines[] = $label . ': ' . ($value === '' ? '-' : $value);
        }

        return implode("\n", $lines) . "\n\n";
    }

    /** @return list<array<string, string>> oldest first */
    public static function parse(string $text): array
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

    /**
     * Appends one block. When the file has grown past $capBytes, the older half is dropped
     * first so the newest entries stay.
     *
     * @param array<string, string> $fields
     */
    public static function append(string $path, array $fields, int $capBytes = 1048576): bool
    {
        try {
            $directory = dirname($path);
            if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
                return false;
            }
            $handle = @fopen($path, 'c+');
            if ($handle === false) {
                return false;
            }
            try {
                if (!flock($handle, LOCK_EX)) {
                    return false;
                }
                $size = fstat($handle)['size'] ?? 0;
                if ($size > $capBytes) {
                    rewind($handle);
                    $blocks = self::parse((string) stream_get_contents($handle));
                    $kept = '';
                    foreach (array_slice($blocks, intdiv(count($blocks), 2)) as $block) {
                        $kept .= self::format($block);
                    }
                    ftruncate($handle, 0);
                    rewind($handle);
                    fwrite($handle, $kept);
                }
                fseek($handle, 0, SEEK_END);
                $written = fwrite($handle, self::format($fields));
                fflush($handle);
                flock($handle, LOCK_UN);

                return $written !== false;
            } finally {
                fclose($handle);
            }
        } catch (\Throwable $error) {
            error_log('Could not write ' . basename($path) . ': ' . $error->getMessage());

            return false;
        }
    }

    /** @return list<array<string, string>> newest first */
    public static function newest(string $path, int $limit): array
    {
        $text = is_file($path) ? @file_get_contents($path) : false;

        return array_slice(array_reverse(self::parse($text === false ? '' : $text)), 0, $limit);
    }
}
