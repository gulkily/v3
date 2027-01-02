<?php

declare(strict_types=1);

namespace ForumRewrite\Offline;

use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;
use ForumRewrite\Support\ExecutionLock;
use RuntimeException;

/**
 * Small copies of stored images for the offline web app, kept in numbered pack
 * files beside the image root (1.pack, 2.pack, ...), as a mailing list keeps
 * digest volumes. Images are added to the end of the newest pack. When the next
 * image does not fit in PACK_BYTES, that pack is closed and the next number
 * starts. A closed pack never grows and every pack is kept.
 *
 * An entry is one text line, "<kind> <sha256> <type> <length>\n", then <length>
 * bytes. Kinds: Image (a copy), Blank (a removed copy: same length, zero
 * bytes), Gone (no bytes: tells a device to delete that image). A removal
 * blanks the copy in place, so no pack changes its length, and adds a Gone
 * entry to the newest pack, the only place a device reads again.
 *
 * Search aliases: offline image pack, offline images, image packs, pack file.
 */
final class OfflineImagePacks
{
    /** Largest size of one pack file. A default to iterate on; read it through limits(). */
    public const PACK_BYTES = 1440000;

    /** How many of the newest packs a device keeps. A default to iterate on; read it through limits(). */
    public const PACKS_ON_DEVICE = 2;

    public const KIND_IMAGE = 'Image';
    public const KIND_BLANK = 'Blank';
    public const KIND_GONE = 'Gone';

    private const TYPES = ['webp', 'png', 'jpg'];

    public readonly string $root;

    public function __construct(ImageStore $images, private readonly ?int $packBytes = null)
    {
        $this->root = $images->root . '-offline-packs';
    }

    /**
     * The one place the limits are read, so a later cycle can make them
     * settings or calculate them.
     *
     * @return array{pack_bytes:int,packs_on_device:int}
     */
    public function limits(): array
    {
        return ['pack_bytes' => $this->packBytes ?? self::PACK_BYTES, 'packs_on_device' => self::PACKS_ON_DEVICE];
    }

    /** True once the pack step has run with at least one image (the index exists). */
    public function started(): bool
    {
        return is_file($this->indexPath());
    }

    /** Number of the newest pack; 0 when there is none. */
    public function newest(): int
    {
        $newest = 0;
        foreach (glob($this->root . '/*.pack') ?: [] as $path) {
            if (preg_match('/\/([1-9][0-9]*)\.pack$/D', $path, $match) === 1 && is_file($path) && !is_link($path)) {
                $newest = max($newest, (int) $match[1]);
            }
        }
        return $newest;
    }

    /** A pack is closed when a later pack exists. Only the newest pack grows. */
    public function isClosed(int $pack): bool
    {
        return $pack >= 1 && $pack < $this->newest();
    }

    public function exists(int $pack): bool
    {
        $path = $this->path($pack);
        return $pack >= 1 && is_file($path) && !is_link($path);
    }

    public function size(int $pack): int
    {
        clearstatcache(true, $this->path($pack));
        return $this->exists($pack) ? (int) filesize($this->path($pack)) : 0;
    }

    /** The bytes of a pack from a place to its end; '' when the place is at or past the end. */
    public function read(int $pack, int $from = 0): string
    {
        if (!$this->exists($pack) || $from < 0 || $from >= $this->size($pack)) {
            return '';
        }
        $bytes = file_get_contents($this->path($pack), false, null, $from);
        if ($bytes === false) {
            throw new RuntimeException('Cannot read offline image pack ' . $pack . '.');
        }
        return $bytes;
    }

    /**
     * What one pack request is answered with: the bytes from a place to the
     * pack's end (maybe none), and what a device needs to continue: whether the
     * pack is closed, the newest pack's number, and the pack's size (a place
     * past the size means the packs were made again, so the device starts over).
     * $name is a pack number, or "newest". Null when there is no such pack.
     *
     * @return array{pack:int,bytes:string,closed:bool,newest:int,size:int,packs_on_device:int}|null
     */
    public function answer(string $name, int $from = 0): ?array
    {
        $newest = $this->newest();
        $pack = $name === 'newest' ? $newest : (preg_match('/^[1-9][0-9]{0,8}$/D', $name) === 1 ? (int) $name : 0);
        if ($pack < 1 || !$this->exists($pack)) {
            return null;
        }
        return [
            'pack' => $pack,
            'bytes' => $this->read($pack, max(0, $from)),
            'closed' => $pack < $newest,
            'newest' => $newest,
            'size' => $this->size($pack),
            'packs_on_device' => $this->limits()['packs_on_device'],
        ];
    }

    /**
     * True when the image was already decided: a pack holds it, or it was set
     * aside as older than the first pack. The pack step adds only images that
     * are not known.
     */
    public function known(string $sha256): bool
    {
        return isset($this->index()[self::sha($sha256)]) || isset($this->skipped()[$sha256]);
    }

    /** Sets images aside as older than the first pack, so later runs do not add them. */
    public function skip(array $sha256s): void
    {
        if ($sha256s === []) {
            return;
        }
        $lines = '';
        foreach ($sha256s as $sha256) {
            $lines .= 'Skipped: ' . self::sha($sha256) . "\n";
        }
        $this->lock()->withExclusiveLock(function () use ($lines): void {
            $this->ensureRoot();
            if (file_put_contents($this->indexPath(), $lines, FILE_APPEND | LOCK_EX) === false) {
                throw new RuntimeException('Cannot write the offline image pack index.');
            }
        });
    }

    /** True when some pack holds a copy of this image (blanked copies do not count). */
    public function has(string $sha256): bool
    {
        return isset($this->index()[self::sha($sha256)]);
    }

    /**
     * Adds a copy to the end of the newest pack, starting the next pack when it
     * does not fit. False when the image is already in a pack, or the copy is
     * too large for any pack.
     */
    public function add(array $reference, string $copyPath): bool
    {
        $sha = self::sha(ImageReference::validate($reference)['sha256']);
        $type = strtolower(pathinfo($copyPath, PATHINFO_EXTENSION));
        if (!in_array($type, self::TYPES, true) || is_link($copyPath) || !is_file($copyPath)) {
            throw new RuntimeException('Offline image copy must be a webp, png or jpg file.');
        }
        return $this->lock()->withExclusiveLock(function () use ($sha, $type, $copyPath): bool {
            if (isset($this->index()[$sha])) {
                return false;
            }
            $bytes = file_get_contents($copyPath);
            if ($bytes === false) {
                throw new RuntimeException('Cannot read offline image copy.');
            }
            $entry = self::header(self::KIND_IMAGE, $sha, $type, strlen($bytes)) . $bytes;
            if (strlen($entry) > $this->limits()['pack_bytes']) {
                return false;
            }
            $pack = $this->append($entry);
            $this->writeIndexLine($sha, $pack);
            return true;
        });
    }

    /**
     * Removes a copy at once: zeroes its bytes in place (the pack keeps its
     * length) and adds a Gone entry to the newest pack. False when no pack
     * holds the image.
     */
    public function blank(string $sha256): bool
    {
        $sha = self::sha($sha256);
        if (!is_dir($this->root)) {
            return false;
        }
        return $this->lock()->withExclusiveLock(function () use ($sha): bool {
            $index = $this->index();
            if (!isset($index[$sha])) {
                return false;
            }
            $pack = $index[$sha];
            $handle = fopen($this->path($pack), 'r+b');
            if ($handle === false) {
                throw new RuntimeException('Cannot open offline image pack ' . $pack . '.');
            }
            try {
                $blanked = false;
                while (($line = fgets($handle)) !== false) {
                    $entry = self::parseHeader($line);
                    if ($entry === null) {
                        throw new RuntimeException('Offline image pack ' . $pack . ' has a bad entry.');
                    }
                    $start = ftell($handle);
                    if ($entry['kind'] === self::KIND_IMAGE && $entry['sha256'] === $sha) {
                        // Same-length kind word, so nothing after it moves.
                        fseek($handle, $start - strlen($line));
                        fwrite($handle, self::KIND_BLANK);
                        fseek($handle, $start);
                        fwrite($handle, str_repeat("\0", $entry['length']));
                        fflush($handle);
                        $blanked = true;
                        break;
                    }
                    fseek($handle, $start + $entry['length']);
                }
            } finally {
                fclose($handle);
            }
            unset($index[$sha]);
            $this->writeIndex($index);
            if ($blanked) {
                $this->append(self::header(self::KIND_GONE, $sha, '-', 0));
            }
            return $blanked;
        });
    }

    /** Deletes every pack and the index (the feature was switched off). */
    public function removeAll(): void
    {
        if (!is_dir($this->root) || is_link($this->root)) {
            return;
        }
        $this->lock()->withExclusiveLock(function (): void {
            foreach (glob($this->root . '/*.pack') ?: [] as $path) {
                if (is_file($path) && !is_link($path)) {
                    @unlink($path);
                }
            }
            @unlink($this->indexPath());
        });
    }

    /**
     * The entries of a pack, for checks and the status page.
     *
     * @return list<array{kind:string,sha256:string,type:string,length:int,offset:int}>
     */
    public function entries(int $pack): array
    {
        $bytes = $this->read($pack);
        $entries = [];
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $end = strpos($bytes, "\n", $offset);
            $entry = $end === false ? null : self::parseHeader(substr($bytes, $offset, $end - $offset + 1));
            if ($entry === null || $end + 1 + $entry['length'] > strlen($bytes)) {
                throw new RuntimeException('Offline image pack ' . $pack . ' has a bad entry at ' . $offset . '.');
            }
            $entries[] = [...$entry, 'offset' => $end + 1];
            $offset = $end + 1 + $entry['length'];
        }
        return $entries;
    }

    private function append(string $entry): int
    {
        $this->ensureRoot();
        $pack = max(1, $this->newest());
        $size = $this->size($pack);
        if ($size > 0 && $size + strlen($entry) > $this->limits()['pack_bytes']) {
            $pack++;
        }
        if (file_put_contents($this->path($pack), $entry, FILE_APPEND | LOCK_EX) !== strlen($entry)) {
            throw new RuntimeException('Cannot write offline image pack ' . $pack . '.');
        }
        return $pack;
    }

    /** @return array<string,int> image sha256 => pack number */
    private function index(): array
    {
        $index = [];
        foreach (@file($this->indexPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('/^Image: ([a-f0-9]{64}) ([1-9][0-9]*)$/D', $line, $match) === 1) {
                $index[$match[1]] = (int) $match[2];
            }
        }
        return $index;
    }

    /** @return array<string,true> */
    private function skipped(): array
    {
        $skipped = [];
        foreach (@file($this->indexPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('/^Skipped: ([a-f0-9]{64})$/D', $line, $match) === 1) {
                $skipped[$match[1]] = true;
            }
        }
        return $skipped;
    }

    private function ensureRoot(): void
    {
        if (!is_dir($this->root) && !mkdir($this->root, 0700, true) && !is_dir($this->root)) {
            throw new RuntimeException('Cannot create the offline image pack folder.');
        }
    }

    private function writeIndexLine(string $sha, int $pack): void
    {
        if (file_put_contents($this->indexPath(), 'Image: ' . $sha . ' ' . $pack . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Cannot write the offline image pack index.');
        }
    }

    /** @param array<string,int> $index */
    private function writeIndex(array $index): void
    {
        $lines = '';
        foreach (array_keys($this->skipped()) as $sha) {
            $lines .= 'Skipped: ' . $sha . "\n";
        }
        foreach ($index as $sha => $pack) {
            $lines .= 'Image: ' . $sha . ' ' . $pack . "\n";
        }
        $temporary = $this->indexPath() . '.tmp';
        if (file_put_contents($temporary, $lines) === false || !rename($temporary, $this->indexPath())) {
            throw new RuntimeException('Cannot write the offline image pack index.');
        }
    }

    private static function header(string $kind, string $sha, string $type, int $length): string
    {
        return $kind . ' ' . $sha . ' ' . $type . ' ' . $length . "\n";
    }

    /** @return array{kind:string,sha256:string,type:string,length:int}|null */
    private static function parseHeader(string $line): ?array
    {
        if (preg_match('/^(Image|Blank|Gone) ([a-f0-9]{64}) (webp|png|jpg|-) (0|[1-9][0-9]*)\n$/D', $line, $match) !== 1) {
            return null;
        }
        return ['kind' => $match[1], 'sha256' => $match[2], 'type' => $match[3], 'length' => (int) $match[4]];
    }

    private static function sha(string $sha256): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1) {
            throw new RuntimeException('Offline image packs name an image by its sha256.');
        }
        return $sha256;
    }

    private function path(int $pack): string
    {
        return $this->root . '/' . $pack . '.pack';
    }

    private function indexPath(): string
    {
        return $this->root . '/index.txt';
    }

    private function lock(): ExecutionLock
    {
        return new ExecutionLock($this->root . '/packs.lock');
    }
}
