<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use RuntimeException;
use Throwable;

/**
 * The wait page in the site's own layout and theme. It is rendered (signed out, through the real
 * layout) at the end of each read-model rebuild, while the read model works, and saved as a file.
 * During the next rebuild the front controller fills its marked slots and sends it, without
 * touching the read model. No saved page, an older format or an unreadable file: the hand-built
 * page is used instead.
 */
final class SavedWaitPage
{
    /** Bump when the slots change, so a page saved by older code is not filled wrongly. */
    public const FORMAT = 1;

    /** Rendered only by the CLI render worker; a web request gets 404. */
    public const RENDER_ROUTE = '/internal/wait-page';

    /** The layout escapes the title, so the slot is a plain token. */
    public const TITLE_SLOT = 'V3WAITTITLE';

    private const SLOTS = ['heading', 'message', 'progress', 'details', 'links'];

    public readonly string $directory;

    public function __construct(private readonly string $projectRoot, string $repositoryRoot)
    {
        $this->directory = $projectRoot . '/state/wait_page/' . substr(hash('sha256', realpath($repositoryRoot) ?: $repositoryRoot), 0, 16);
    }

    public function pagePath(): string
    {
        return $this->directory . '/page.html';
    }

    /** The saved page when it is usable, or null. */
    public function load(): ?string
    {
        $path = $this->pagePath();
        if (!is_file($path) || is_link($path)) {
            return null;
        }
        $html = @file_get_contents($path);

        return is_string($html) && self::usable($html) ? $html : null;
    }

    /** A rendered page qualifies when it has this format and every slot. */
    public static function usable(string $html): bool
    {
        if (!str_contains($html, 'data-v3-wait-format="' . self::FORMAT . '"') || !str_contains($html, self::TITLE_SLOT) || !str_contains($html, '</head>')) {
            return false;
        }
        foreach (self::SLOTS as $slot) {
            if (!str_contains($html, '<!--v3-wait:' . $slot . '-->')) {
                return false;
            }
        }

        return true;
    }

    public function save(string $html): void
    {
        if (!self::usable($html)) {
            throw new RuntimeException('The rendered wait page is missing its slots.');
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Cannot create ' . $this->directory);
        }
        $temporary = $this->directory . '/.page-' . bin2hex(random_bytes(6));
        if (file_put_contents($temporary, $html) === false || !rename($temporary, $this->pagePath())) {
            @unlink($temporary);
            throw new RuntimeException('Cannot save the wait page.');
        }
    }

    /** Fills the slots for one state; $head goes before </head> (the reload script). */
    public static function fill(string $html, WaitPageContent $content, string $head): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $values = [
            'heading' => $e($content->heading),
            'message' => $e($content->message),
            'progress' => $content->progressHtml(),
            'details' => $content->detailsHtml(),
            'links' => $content->linksHtml(),
        ];
        foreach ($values as $slot => $value) {
            $html = str_replace('<!--v3-wait:' . $slot . '-->', $value, $html);
        }
        $html = str_replace(self::TITLE_SLOT, $e($content->title), $html);
        $position = strpos($html, '</head>');

        return $position === false ? $html : substr($html, 0, $position) . $head . substr($html, $position);
    }

    /**
     * Renders the page through the real layout in the isolated render worker and saves it.
     *
     * @param \Closure(string):void|null $report
     */
    public function refresh(string $repositoryRoot, string $databasePath, string $publicRoot, ?\Closure $report = null): void
    {
        $cache = new HighTrafficCache($this->projectRoot, $repositoryRoot, $databasePath, $publicRoot, $report);
        $workspace = $this->projectRoot . '/state/wait_page/.render-' . bin2hex(random_bytes(8));
        try {
            $html = $cache->render(self::RENDER_ROUTE, $workspace . '/assets', HighTrafficPublication::captureForRender($repositoryRoot), 'wait_page_render.php');
            $kept = [];
            $html = $this->copyMemeImages($html, $repositoryRoot, $kept);
            $this->save($html);
            $this->pruneFiles($kept);
        } finally {
            HighTrafficCache::removeTemporaryTree($workspace);
        }
    }

    /** Where the saved meme's image copies are served, before the read model is touched. */
    public const FILES_PATH = '/wait-page/files/';

    /** A copy's name: an image or thumbnail file name, content-addressed, so it never changes. */
    public const FILE_NAME_PATTERN = '/^[a-f0-9]{64}(?:-[a-z0-9]+)?\.(?:png|jpg)(?:\.webp)?$/D';

    /** The copy to serve for /wait-page/files/NAME, or null. */
    public function file(string $name): ?string
    {
        if (preg_match(self::FILE_NAME_PATTERN, $name) !== 1) {
            return null;
        }
        $path = $this->directory . '/files/' . $name;

        return is_file($path) && !is_link($path) ? $path : null;
    }

    /**
     * Images answer 503 while the read model rebuilds, so the meme's image files are copied beside
     * the page and its addresses rewritten to the copies. An image that can't be copied keeps its
     * address (the box shows its blurred stand-in).
     *
     * @param array<string, true> $kept file names now in use
     */
    private function copyMemeImages(string $html, string $repositoryRoot, array &$kept): string
    {
        if (preg_match('#<!--v3-wait-meme-->.*?<!--/v3-wait-meme-->#s', $html, $block, PREG_OFFSET_CAPTURE) !== 1) {
            return $html;
        }
        $files = $this->directory . '/files';
        if (!is_dir($files) && !@mkdir($files, 0775, true) && !is_dir($files)) {
            return $html;
        }
        $images = new \ForumRewrite\Images\ImageStore($repositoryRoot);
        $thumbnails = new \ForumRewrite\Images\ThumbnailStore($images);
        $meme = preg_replace_callback(
            '#/images/(thumbs/)?(([a-f0-9]{64})(?:-([a-z0-9]+))?\.(png|jpg)(?:\.webp)?)#',
            function (array $match) use ($images, $thumbnails, $files, &$kept): string {
                $name = $match[2];
                try {
                    $source = $match[1] === '' ? $images->root . '/' . $name : $this->thumbnailFile($images, $thumbnails, $match);
                    if ($source === null || !is_file($source) || is_link($source)) {
                        return $match[0];
                    }
                    if (!is_file($files . '/' . $name) && !copy($source, $files . '/' . $name)) {
                        return $match[0];
                    }
                } catch (Throwable) {
                    return $match[0];
                }
                $kept[$name] = true;

                return self::FILES_PATH . $name;
            },
            $block[0][0],
        );

        return substr_replace($html, (string) $meme, $block[0][1], strlen($block[0][0]));
    }

    /** @param array<int, string> $match */
    private function thumbnailFile(\ForumRewrite\Images\ImageStore $images, \ForumRewrite\Images\ThumbnailStore $thumbnails, array $match): ?string
    {
        $cached = $thumbnails->root . '/' . $match[2];
        if (is_file($cached) && !is_link($cached)) {
            return $cached;
        }
        if ($match[4] === '') {
            return null;
        }
        $original = $images->root . '/' . $match[3] . '.' . $match[5];
        if (!is_file($original) || is_link($original)) {
            return null;
        }
        $path = $thumbnails->path(\ForumRewrite\Images\ImageStore::inspect($original, 'Image'), \ForumRewrite\Images\ThumbnailStore::LEGACY[$match[4]] ?? $match[4]);

        return basename($path) === $match[2] ? $path : null;
    }

    /** @param array<string, true> $kept */
    private function pruneFiles(array $kept): void
    {
        foreach (glob($this->directory . '/files/*') ?: [] as $file) {
            if (!isset($kept[basename($file)])) {
                @unlink($file);
            }
        }
    }

    /**
     * Starts `./v3 wait-page refresh` detached for these paths, so a rebuild never waits for it or
     * fails because of it. FORUM_WAIT_PAGE_AUTO_REFRESH=0 turns it off (the test runner does).
     */
    public static function startRefresh(string $projectRoot, string $repositoryRoot, string $databasePath, string $publicRoot): bool
    {
        if (getenv('FORUM_WAIT_PAGE_AUTO_REFRESH') === '0') {
            return false;
        }
        try {
            $script = $projectRoot . '/scripts/wait_page.php';
            if (!function_exists('proc_open') || !is_file($script)) {
                return false;
            }
            $arguments = [\ForumRewrite\Support\PhpCli::binary(), $script, 'refresh',
                '--repository-root=' . $repositoryRoot, '--database-path=' . $databasePath, '--public-root=' . $publicRoot];
            $command = 'nohup ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' >/dev/null 2>&1 &';
            $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, $projectRoot);

            return is_resource($process) && proc_close($process) === 0;
        } catch (Throwable) {
            return false;
        }
    }
}
