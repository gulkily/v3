<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

/**
 * ./v3 <post-id>: a thread or reply ID typed where the command goes prints what
 * it is and the commands that take it. The report behind it: the maintainer had
 * a thread ID and did not know the command was delete-thread.
 */
final class IdActionsCommandTest
{
    private const THREAD = 'thread-20261119204718-feb832b1';
    private const REPLY = 'reply-20261119205000-aaaa1111';

    public function testAThreadIdListsTheCommandsThatTakeItAndChangesNothing(): void
    {
        $root = $this->repository();
        try {
            $before = $this->listing($root);
            [$exit, $stdout, $stderr] = $this->run('./v3 ' . self::THREAD . ' ' . escapeshellarg($root));

            assertSame(0, $exit);
            assertSame('', $stderr);
            assertSame(0, strpos($stdout, self::THREAD . ': thread "Test thread"' . "\nFile: records/posts/2026/11/19/" . self::THREAD . ".txt\n"));
            foreach (['thread-attributes ' . self::THREAD, 'delete-thread ' . self::THREAD . ' --inspect', 'delete-thread ' . self::THREAD . "\n",
                'archive-thread ' . self::THREAD, 'static-page-serving refresh /threads/' . self::THREAD . "\n"] as $command) {
                assertStringContains('  ./v3 ' . $command, $stdout);
            }
            assertStringNotContains('delete-record', $stdout);
            assertSame($before, $this->listing($root));
        } finally {
            $this->remove($root);
        }
    }

    public function testAReplyIdGetsTheReplyCommandsAndItsThreadsPage(): void
    {
        $root = $this->repository();
        try {
            [$exit, $stdout] = $this->run('./v3 ' . self::REPLY . ' ' . escapeshellarg($root));

            assertSame(0, $exit);
            assertSame(0, strpos($stdout, self::REPLY . ': reply in ' . self::THREAD . "\n"));
            assertStringContains('  ./v3 delete-record ' . self::REPLY . ' --inspect', $stdout);
            assertStringContains('  ./v3 static-page-serving refresh /threads/' . self::THREAD . "\n", $stdout);
            assertStringNotContains('delete-thread', $stdout);
            assertStringNotContains('archive-thread', $stdout);
            // "Subject:" in the body is not a header.
            assertStringNotContains('not a header', $stdout);
        } finally {
            $this->remove($root);
        }
    }

    public function testAnIdWithNoRecordSaysSoAndOtherWordsAreStillUnknownCommands(): void
    {
        $root = $this->repository();
        try {
            [$exit, $stdout, $stderr] = $this->run('./v3 thread-20990101000000-00000000 ' . escapeshellarg($root));
            assertSame(1, $exit);
            assertSame('', $stdout);
            assertStringContains('No post record with the ID thread-20990101000000-00000000', $stderr);

            [$unknownExit, , $unknownStderr] = $this->run('./v3 no-such-thing');
            assertSame(1, $unknownExit);
            assertStringContains('Unknown command: no-such-thing', $unknownStderr);

            [$helpExit, $help] = $this->run('./v3 help');
            assertSame(0, $helpExit);
            assertStringContains('./v3 <post-id> [repository_root]', $help);
        } finally {
            $this->remove($root);
        }
    }

    private function repository(): string
    {
        $root = sys_get_temp_dir() . '/forum-id-actions-' . bin2hex(random_bytes(6));
        mkdir($root . '/records/posts/2026/11/19', 0775, true);
        file_put_contents($root . '/records/posts/2026/11/19/' . self::THREAD . '.txt',
            'Post-ID: ' . self::THREAD . "\nCreated-At: 2026-11-19T20:47:18Z\nBoard-Tags: general\nSubject: Test thread\n\nBody\n");
        file_put_contents($root . '/records/posts/2026/11/19/' . self::REPLY . '.txt',
            'Post-ID: ' . self::REPLY . "\nCreated-At: 2026-11-19T20:50:00Z\nBoard-Tags: general\nThread-ID: " . self::THREAD . "\nParent-ID: " . self::THREAD . "\n\nSubject: not a header\n");

        return $root;
    }

    /** @return array<string,string> path => content hash, to show nothing changed */
    private function listing(string $root): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[(string) $file] = hash_file('sha256', (string) $file);
        }
        ksort($files);

        return $files;
    }

    private function remove(string $root): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir((string) $file) : unlink((string) $file);
        }
        rmdir($root);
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
