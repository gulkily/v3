<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\View\LayerSetting;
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

    /**
     * Fills the slots for one state; $head goes before </head> (the reload script). Links the layout
     * made back to the page being rendered (the layer switch's return, its Reload) point at the render
     * route, which answers 404 on the web; they are pointed at $requestPath, the page asked for.
     */
    public static function fill(string $html, WaitPageContent $content, string $head, string $requestPath = '/'): string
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
        $path = LayerSetting::safeReturnPath($requestPath);
        if ($path === self::RENDER_ROUTE) {
            $path = '/';
        }
        $html = str_replace(
            ['return=' . rawurlencode(self::RENDER_ROUTE), 'href="' . self::RENDER_ROUTE . '"'],
            ['return=' . rawurlencode($path), 'href="' . $e($path) . '"'],
            $html,
        );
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
            $this->save($html);
        } finally {
            HighTrafficCache::removeTemporaryTree($workspace);
        }
    }

    /**
     * For the previews: with no usable saved page, start one refresh, at most once every ten
     * minutes (previews are public addresses), so a reload shortly after shows the real design.
     */
    public function startRefreshIfMissing(string $repositoryRoot, string $databasePath, string $publicRoot): bool
    {
        if (getenv('FORUM_WAIT_PAGE_AUTO_REFRESH') === '0' || $this->load() !== null) {
            return false;
        }
        $marker = $this->directory . '/refresh-started';
        if (is_file($marker) && time() - (int) filemtime($marker) < 600) {
            return false;
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return false;
        }
        @touch($marker);

        return self::startRefresh($this->projectRoot, $repositoryRoot, $databasePath, $publicRoot);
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
