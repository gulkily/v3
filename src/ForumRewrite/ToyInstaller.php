<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\Support\BlockLog;
use RuntimeException;

/**
 * Installs toy packs into the folder ActiveToyPacks reads by itself, one Git checkout per
 * pack. A pack is fetched and checked beside the one in use and takes its place only when it
 * has no mistakes, so a broken update leaves the working toy alone. Nothing in a pack is run.
 */
final class ToyInstaller
{
    /** How long an update waits for another one to finish. */
    private const LOCK_WAIT_SECONDS = 10;

    /** Unfinished copies older than this were left by an interrupted command. */
    private const LEFTOVER_SECONDS = 3600;

    /** @param int $timeoutSeconds for each Git command */
    public function __construct(private readonly string $folder, private readonly int $timeoutSeconds = 120)
    {
    }

    /**
     * Updates an installed pack from the address it was installed from.
     *
     * @return array{pack: ToyPack, result: 'added'|'updated'|'unchanged'}
     */
    public function update(string $name): array
    {
        $target = $this->installedPath($name);
        $origin = trim($this->git(['-C', $target, 'config', '--get', 'remote.origin.url'])['out']);
        if ($origin === '') throw new RuntimeException("{$name} has no Git address to update from.");

        return $this->add($origin);
    }

    /**
     * Fetches the pack at a Git address and installs it, or updates it when it is installed.
     *
     * @return array{pack: ToyPack, result: 'added'|'updated'|'unchanged'}
     */
    public function add(string $address): array
    {
        $lock = $this->lock();
        try {
            return $this->addLocked($address);
        } finally {
            fclose($lock);
        }
    }

    /** @return array{pack: ToyPack, result: 'added'|'updated'|'unchanged'} */
    private function addLocked(string $address): array
    {
        [$address, $name] = self::readAddress($address);
        $target = $this->folder . '/' . $name;
        if (file_exists($target)) {
            $origin = trim($this->git(['-C', $target, 'config', '--get', 'remote.origin.url'])['out']);
            if (self::withoutSuffix($origin) !== self::withoutSuffix($address)) {
                throw new RuntimeException("{$name} is already installed from {$origin}. Remove it first: ./v3 toys remove {$name}");
            }
        }
        $this->removeLeftovers();

        $incoming = $this->folder . '/.incoming-' . bin2hex(random_bytes(6));
        try {
            $clone = $this->git(['clone', '--quiet', '--depth', '1', '--', $address, $incoming]);
            if ($clone['code'] !== 0) {
                throw new RuntimeException("Could not fetch {$address}\n" . ($clone['code'] === 124
                    ? 'Git took longer than ' . $this->timeoutSeconds . ' seconds.' : trim($clone['err'])));
            }
            $new = ToyPack::fromFolder($incoming);
            $problems = [...$new->problems(), ...$this->takenNames($new, $target)];
            if ($problems !== []) {
                throw new RuntimeException("{$name} has mistakes, so nothing was changed:\n" . str_replace($incoming, $name, implode("\n", $problems)));
            }
            $before = is_dir($target) ? ToyPack::fromFolder($target) : null;
            $this->remember([$name => ['Newest-Commit' => (string) $new->commit()]]);
            if ($before !== null && $before->isUsable() && $before->commit() === $new->commit()) {
                return ['pack' => $before, 'result' => 'unchanged'];
            }
            $this->swap($incoming, $target);
        } finally {
            self::delete($incoming);
            ActiveToyPacks::reset();
        }

        return ['pack' => ToyPack::fromFolder($target), 'result' => $before === null ? 'added' : 'updated'];
    }

    /**
     * Asks each installed pack's repository for its newest commit and remembers the answer.
     * Nothing is installed. An answer younger than $maxAgeSeconds is used again.
     */
    public function check(int $maxAgeSeconds): void
    {
        $known = self::remembered($this->folder);
        $answers = [];
        foreach (self::installed($this->folder) as $path) {
            $name = basename($path);
            $age = time() - (int) strtotime($known[$name]['Checked-At'] ?? '');
            if ($age >= 0 && $age < $maxAgeSeconds) continue;
            $asked = $this->git(['-C', $path, 'ls-remote', 'origin', 'HEAD']);
            $answers[$name] = $asked['code'] === 0 && preg_match('/^([0-9a-f]{40})\tHEAD$/m', $asked['out'], $match) === 1
                ? ['Newest-Commit' => $match[1]]
                : ['Error' => $asked['code'] === 124 ? 'Git took longer than ' . $this->timeoutSeconds . ' seconds.' : (trim($asked['err']) ?: 'No answer from git ls-remote.')];
        }
        $this->remember($answers);
    }

    /** Whether an installed pack may have a newer version: yes too when nobody knows, so Update can say why. */
    public static function updateWaiting(ToyPack $pack): bool
    {
        $newest = self::remembered(dirname($pack->path()))[basename($pack->path())]['Newest-Commit'] ?? null;

        return $newest === null || $newest !== $pack->commit();
    }

    /** When a pack's repository was last asked, or its version last installed: the newest such time, '' when nothing is remembered. */
    public static function checkedAt(string $folder): string
    {
        $times = array_filter(array_column(self::remembered($folder), 'Checked-At'));

        return $times === [] ? '' : max($times);
    }

    /** @return array<string, array<string, string>> what is remembered about each pack, by its folder name */
    private static function remembered(string $folder): array
    {
        $text = @file_get_contents($folder . '.versions.txt');

        return array_column(BlockLog::parse($text === false ? '' : $text), null, 'Pack');
    }

    /** @param array<string, array<string, string>> $answers by pack name; each replaces what was known */
    private function remember(array $answers): void
    {
        if ($answers === []) return;
        $text = '';
        foreach ($answers + self::remembered($this->folder) as $name => $fields) {
            if (isset($answers[$name])) $fields = ['Pack' => $name, ...$fields, 'Checked-At' => gmdate('Y-m-d\TH:i:s\Z')];
            elseif (!is_dir($this->folder . '/' . $name)) continue;
            $text .= BlockLog::format($fields);
        }
        // Two writers at once: the last one stands, and the next check adds what it missed.
        $path = $this->folder . '.versions.txt';
        $temporary = $path . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($temporary, $text) !== strlen($text) || !@rename($temporary, $path)) {
            @unlink($temporary);
            error_log("Could not write {$path}; check that its folder is writable.");
        }
    }

    public function remove(string $name): void
    {
        $target = $this->installedPath($name);
        // Moved aside first: the site stops seeing it at once, not file by file.
        $old = $this->folder . '/.old-' . bin2hex(random_bytes(6));
        if (!@rename($target, $old)) throw new RuntimeException("Could not remove {$target}; check that {$this->folder} is writable.");
        self::delete($old);
        ActiveToyPacks::reset();
    }

    private function installedPath(string $name): string
    {
        $target = $this->folder . '/' . $name;
        if (!self::isName($name) || !is_dir($target)) {
            $installed = array_map('basename', self::installed($this->folder));
            throw new RuntimeException("{$name} is not installed. " . ($installed === [] ? 'No packs are.' : 'Installed: ' . implode(', ', $installed)));
        }

        return $target;
    }

    /**
     * One install or update at a time: two that met could each move the other's copy aside.
     *
     * @return resource held until closed
     */
    private function lock()
    {
        if (!is_dir($this->folder) && !@mkdir($this->folder, 0755, true) && !is_dir($this->folder)) {
            throw new RuntimeException("Could not create {$this->folder}; check that its parent folder is writable.");
        }
        $path = $this->folder . '.lock';
        $lock = @fopen($path, 'c');
        if ($lock === false) throw new RuntimeException("Could not write {$path}; check that its folder is writable.");
        $deadline = microtime(true) + self::LOCK_WAIT_SECONDS;
        while (!flock($lock, LOCK_EX | LOCK_NB)) {
            if (microtime(true) > $deadline) {
                fclose($lock);
                throw new RuntimeException('Another toy update is still running. Try again in a minute.');
            }
            usleep(100000);
        }

        return $lock;
    }

    /** @return list<string> Installed pack folders. */
    public static function installed(string $folder): array
    {
        $packs = [];
        foreach (@scandir($folder) ?: [] as $entry) {
            if (self::isName($entry) && is_dir($folder . '/' . $entry)) $packs[] = $folder . '/' . $entry;
        }

        return $packs;
    }

    /** @return array{string, string} the address for Git, and the pack's folder name */
    private static function readAddress(string $address): array
    {
        $address = rtrim(trim($address), '/');
        // PHP's is_dir() also says yes to a file:// address, which is already one for Git.
        if (!str_starts_with($address, 'file://') && is_dir($address)) {
            $address = 'file://' . realpath($address);
        } elseif (preg_match('#^(?:(?:https|ssh|file)://[^\s]+|[A-Za-z0-9._-]+@[A-Za-z0-9.-]+:[^\s]+)$#D', $address) !== 1) {
            throw new RuntimeException("Not a Git address: {$address}\nUse one that starts with https://, or a folder on this server.");
        }
        $name = self::withoutSuffix((string) preg_replace('#^.*[/:]#', '', $address));
        if (!self::isName($name)) throw new RuntimeException("No pack name at the end of {$address}");

        return [$address, $name];
    }

    private static function isName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $name) === 1;
    }

    private static function withoutSuffix(string $address): string
    {
        return (string) preg_replace('/\.git$/D', '', $address);
    }

    /** @return list<string> */
    private function takenNames(ToyPack $new, string $target): array
    {
        $problems = [];
        foreach (ActiveToyPacks::packs() as $pack) {
            if ($pack->path() === $target) continue;
            foreach (array_intersect(array_column($new->toys(), 'slug'), array_column($pack->toys(), 'slug')) as $slug) {
                $problems[] = "pack.txt: toy '{$slug}' is already in {$pack->path()}.";
            }
        }

        return $problems;
    }

    private function swap(string $incoming, string $target): void
    {
        $old = is_dir($target) ? $this->folder . '/.old-' . bin2hex(random_bytes(6)) : null;
        if ($old !== null && !@rename($target, $old)) {
            throw new RuntimeException("Could not replace {$target}; check that {$this->folder} is writable.");
        }
        if (!@rename($incoming, $target)) {
            if ($old !== null) @rename($old, $target);
            throw new RuntimeException("Could not write {$target}; check that {$this->folder} is writable.");
        }
        if ($old !== null) self::delete($old);
    }

    private function removeLeftovers(): void
    {
        foreach (@scandir($this->folder) ?: [] as $entry) {
            $path = $this->folder . '/' . $entry;
            if (preg_match('/^\.(?:incoming|old)-[0-9a-f]{12}$/D', $entry) === 1 && (int) @filemtime($path) < time() - self::LEFTOVER_SECONDS) self::delete($path);
        }
    }

    private static function delete(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) return;
        foreach (@scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') self::delete($path . '/' . $entry);
        }
        @rmdir($path);
    }

    /**
     * @param list<string> $arguments
     * @return array{code: int, out: string, err: string}
     */
    private function git(array $arguments): array
    {
        $environment = getenv();
        foreach (['GIT_DIR', 'GIT_WORK_TREE', 'GIT_COMMON_DIR', 'GIT_INDEX_FILE', 'GIT_OBJECT_DIRECTORY', 'GIT_ALTERNATE_OBJECT_DIRECTORIES', 'GIT_NAMESPACE', 'GIT_PREFIX'] as $key) {
            unset($environment[$key]);
        }
        $environment = ['GIT_TERMINAL_PROMPT' => '0', 'GIT_ALLOW_PROTOCOL' => 'https:ssh:file', 'LC_ALL' => 'C'] + $environment;
        $process = @proc_open(['git', ...$arguments], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) return ['code' => 127, 'out' => '', 'err' => 'Could not start git.'];
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = $err = '';
        $deadline = microtime(true) + $this->timeoutSeconds;
        do {
            // The state is read before the pipes, so output written just before the exit isn't missed.
            $status = proc_get_status($process);
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            if ($status['running'] && microtime(true) > $deadline) {
                proc_terminate($process, 9);
                $status = ['running' => false, 'exitcode' => 124];
            }
            if ($status['running']) usleep(10000);
        } while ($status['running']);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return ['code' => $status['exitcode'], 'out' => $out, 'err' => $err];
    }
}
