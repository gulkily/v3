<?php

declare(strict_types=1);

namespace ForumRewrite\Write;

final class StaticArtifactInvalidator
{
    /** @var list<string> */
    private readonly array $artifactRoots;

    public function __construct(
        string $artifactRoot,
        string ...$additionalArtifactRoots,
    ) {
        $roots = [];
        foreach (array_merge([$artifactRoot], $additionalArtifactRoots) as $root) {
            if ($root !== '' && !in_array($root, $roots, true)) {
                $roots[] = $root;
            }
        }

        $this->artifactRoots = $roots;
    }

    public function invalidateBoardThread(string $threadId): void
    {
        $this->deletePaths([
            '/index.html',
            '/threads.html',
            '/threads/index.html',
            '/instance.html',
            '/instance/index.html',
            '/recent.html',
            '/recent/index.html',
            '/activity.html',
            '/activity/index.html',
            '/users.html',
            '/users/index.html',
            '/threads/' . $threadId . '.html',
            '/threads/' . $threadId . '/index.html',
            '/posts/' . $threadId . '.html',
            '/posts/' . $threadId . '/index.html',
        ]);
    }

    public function invalidateReply(string $threadId, string $postId): void
    {
        $this->deletePaths([
            '/index.html',
            '/threads.html',
            '/threads/index.html',
            '/instance.html',
            '/instance/index.html',
            '/recent.html',
            '/recent/index.html',
            '/activity.html',
            '/activity/index.html',
            '/users.html',
            '/users/index.html',
            '/threads/' . $threadId . '.html',
            '/threads/' . $threadId . '/index.html',
            '/posts/' . $postId . '.html',
            '/posts/' . $postId . '/index.html',
        ]);
    }

    /** The board's baked pages, `/` and `/threads/`: a campaign row shows totals that approval can change. */
    public function invalidateBoardPages(): void
    {
        $this->deletePaths(['/index.html', '/threads.html', '/threads/index.html']);
    }

    /** @param list<string> $threadIds */
    public function invalidateThreads(array $threadIds): void
    {
        $paths = [];
        foreach ($threadIds as $threadId) {
            $paths[] = '/threads/' . $threadId . '.html';
            $paths[] = '/threads/' . $threadId . '/index.html';
        }
        if ($paths !== []) {
            $this->deletePaths($paths);
        }
    }

    public function invalidateIdentityLink(string $profileSlug, string $threadId, string $postId): void
    {
        $this->deletePaths([
            '/instance.html',
            '/instance/index.html',
            '/recent.html',
            '/recent/index.html',
            '/activity.html',
            '/activity/index.html',
            '/users.html',
            '/users/index.html',
            '/profiles/' . $profileSlug . '.html',
            '/profiles/' . $profileSlug . '/index.html',
            '/threads/' . $threadId . '.html',
            '/threads/' . $threadId . '/index.html',
            '/posts/' . $postId . '.html',
            '/posts/' . $postId . '/index.html',
        ]);
    }

    public function invalidateApproval(string $profileSlug, string $threadId, string $parentPostId, string $approvalPostId): void
    {
        $this->deletePaths([
            '/instance.html',
            '/instance/index.html',
            '/recent.html',
            '/recent/index.html',
            '/activity.html',
            '/activity/index.html',
            '/users.html',
            '/users/index.html',
            '/profiles/' . $profileSlug . '.html',
            '/profiles/' . $profileSlug . '/index.html',
            '/threads/' . $threadId . '.html',
            '/threads/' . $threadId . '/index.html',
            '/posts/' . $parentPostId . '.html',
            '/posts/' . $parentPostId . '/index.html',
            '/posts/' . $approvalPostId . '.html',
            '/posts/' . $approvalPostId . '/index.html',
        ]);
    }

    /**
     * Approval can change old content and every directory's membership/counts.
     * Retire generated presentation only; PHP serves the current model immediately.
     * Always repeat on retries, even if the database already contains the approval.
     */
    public function invalidateAccountHistory(string $username, array $profileSlugs): void
    {
        $paths = ['/recent.html', '/recent/index.html', '/user/' . $username . '.html', '/user/' . $username . '/index.html',
            '/forte/user/' . $username . '.html', '/forte/user/' . $username . '/index.html',
            '/forte/activity.html', '/forte/activity/index.html'];
        foreach ($profileSlugs as $slug) {
            foreach (['/profiles/', '/forte/profiles/'] as $prefix) {
                $paths[] = $prefix . $slug . '.html';
                $paths[] = $prefix . $slug . '/index.html';
            }
        }
        $this->deletePaths($paths);
    }

    public function invalidateApprovalSeed(): void
    {
        $this->invalidateAllGeneratedPresentation();
    }

    /**
     * Retires every generated presentation file and served snapshot copy, failing loudly so
     * callers can report a partial result. Used when content must stop being served anywhere.
     * Imports exclude documentation even when a legacy library is incomplete.
     */
    /**
     * Pages that can show one removed post: its thread and post pages, the QDB quote alias,
     * its tag pages, its author's profile, every top-level page and family index (listings,
     * latest/top/leetness, recent, activity, users, tags), and the offline snapshot. Other
     * threads' pages are kept. The high-traffic cache is withdrawn as for any removal.
     *
     * @param list<string> $tags board tags and thread labels shown with the thread
     */
    public function invalidateRemovedPost(string $threadId, string $postId, array $tags, ?string $profileSlug): void
    {
        foreach ($this->artifactRoots as $root) \ForumRewrite\Host\HighTrafficSafety::withdraw($root);
        $paths = ['/offline/snapshot.sqlite3', '/offline/update.sqlite3', '/offline/manifest.json', '/offline/update.sqlite3.manifest.json'];
        foreach (array_unique([$threadId, $postId]) as $id) {
            array_push($paths, '/threads/' . $id . '.html', '/threads/' . $id . '/index.html', '/posts/' . $id . '.html', '/posts/' . $id . '/index.html');
        }
        $number = \ForumRewrite\Qdb\QdbQuoteNumbers::fromThreadId($threadId);
        if ($number !== null) $paths[] = '/qdb/quotes/' . $number . '.html';
        foreach ($tags as $tag) {
            if (preg_match('/^[A-Za-z0-9._-]+$/', $tag) === 1) array_push($paths, '/tags/' . $tag . '.html', '/tags/' . $tag . '/index.html');
        }
        if ($profileSlug !== null && $profileSlug !== '') array_push($paths, '/profiles/' . $profileSlug . '.html', '/profiles/' . $profileSlug . '/index.html');
        foreach ($this->artifactRoots as $root) {
            foreach (array_merge(glob($root . '/*.html') ?: [], glob($root . '/*/index.html') ?: []) as $path) {
                $relative = substr($path, strlen($root));
                if (str_starts_with($relative, '/docs')) continue;
                $paths[] = $relative;
            }
        }
        $this->deletePaths(array_values(array_unique($paths)), true);
    }

    public function invalidateAllGeneratedPresentation(bool $includeDocumentation = true): void
    {
        foreach ($this->artifactRoots as $root) \ForumRewrite\Host\HighTrafficSafety::withdraw($root);
        $this->deletePaths($this->generatedPresentationPaths($includeDocumentation), true);
    }

    /**
     * Clears every saved page except documentation, and leaves high-traffic mode as it is. For
     * a read model that caught up after writes it had missed (PendingWriteUpdate): the content
     * is what the writes already announced, only the pages saved meanwhile are old.
     */
    public function invalidateSavedPages(): void
    {
        $this->deletePaths($this->generatedPresentationPaths(false), true);
    }

    /**
     * A member changed their name (registration_speed). Clears what invalidateAllGeneratedPresentation()
     * would, except per-item pages that cannot show the member: threads and posts outside the
     * threads they posted in, other members' profiles, other names' user pages, unrelated QDB
     * quotes, and documentation. Their old and new user pages are cleared too.
     *
     * @param list<string> $threadIds threads the member posted in
     * @param list<string> $postIds every post in those threads
     * @param list<string> $profileSlugs the member's profile and those of members they approved
     */
    public function invalidateRenamedMember(string $oldName, string $newName, array $threadIds, array $postIds, array $profileSlugs): void
    {
        foreach ($this->artifactRoots as $root) \ForumRewrite\Host\HighTrafficSafety::withdraw($root);
        $items = array_fill_keys(array_merge($threadIds, $postIds), true);
        $slugs = array_fill_keys($profileSlugs, true);
        $quotes = [];
        foreach ($threadIds as $threadId) {
            $number = \ForumRewrite\Qdb\QdbQuoteNumbers::fromThreadId($threadId);
            if ($number !== null) $quotes[(string) $number] = true;
        }
        $unrelated = static function (string $path) use ($items, $slugs, $quotes): bool {
            if (str_starts_with($path, '/docs/') || $path === '/docs.html') return true;
            if (preg_match('#^/(?:threads|posts)/([^/]+?)(?:\.html|/index\.html)$#', $path, $m) === 1) return !isset($items[$m[1]]);
            if (preg_match('#^/profiles/([^/]+?)(?:\.html|/index\.html)$#', $path, $m) === 1) return !isset($slugs[$m[1]]);
            if (preg_match('#^/qdb/quotes/([0-9]+)\.html$#', $path, $m) === 1) return !isset($quotes[$m[1]]);

            return false;
        };
        $paths = array_values(array_filter($this->generatedPresentationPaths(true), static fn (string $path): bool => !$unrelated($path)));
        $this->deletePaths($paths, true);
        foreach (array_unique([$oldName, $newName]) as $name) {
            if (preg_match('/^[A-Za-z0-9._-]+$/', $name) === 1) $this->invalidateAccountHistory($name, $profileSlugs);
        }
    }

    /** @return list<string> every generated page, plus the served offline snapshot copies */
    private function generatedPresentationPaths(bool $includeDocumentation): array
    {
        $paths = [];
        foreach ($this->artifactRoots as $root) {
            if (!file_exists($root)) {
                continue;
            }
            if (!is_dir($root) || !is_readable($root)) {
                throw new \RuntimeException('Unable to inspect approval artifacts: ' . $root);
            }
            $docs = new \ForumRewrite\Docs\DocsReleaseLocator($root);
            $docs->preserveLegacy();
            $legacy = $docs->legacy();
            foreach (glob($root . '/*.html') ?: [] as $path) {
                if (!$includeDocumentation && basename($path) === 'docs.html') continue;
                if ($legacy !== null && \ForumRewrite\Docs\DocsReleaseLocator::ownsLegacyPath($legacy['root'], realpath($root) . substr($path, strlen($root)))) continue;
                $paths[] = substr($path, strlen($root));
            }
            foreach (['threads', 'posts', 'profiles', 'users', 'tags', 'activity', 'recent', 'instance', 'tools', 'about', 'docs', 'latest', 'top', 'leetness', 'qdb'] as $family) {
                if (!$includeDocumentation && $family === 'docs') continue;
                $directory = $root . '/' . $family;
                if ($legacy !== null && \ForumRewrite\Docs\DocsReleaseLocator::ownsLegacyPath($legacy['root'], realpath($root) . '/' . $family)) continue;
                if (is_link($directory)) {
                    throw new \RuntimeException('Approval artifact directory must not be a symlink: ' . $directory);
                }
                if (!is_dir($directory)) {
                    continue;
                }
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($iterator as $file) {
                    if ($file->isLink() && $file->isDir()) {
                        throw new \RuntimeException('Approval artifact directory must not be a symlink: ' . $file->getPathname());
                    }
                    if ($file->getExtension() === 'html') {
                        $paths[] = substr($file->getPathname(), strlen($root));
                    }
                }
            }
        }
        // Drop served snapshot copies too; the existing snapshot endpoint can
        // create a fresh copy from the current model without rebuilding it.
        $paths = array_merge($paths, ['/offline/snapshot.sqlite3', '/offline/update.sqlite3', '/offline/manifest.json', '/offline/update.sqlite3.manifest.json']);

        return array_values(array_unique($paths));
    }

    public function invalidateFeatureFlags(): void
    {
        $this->deletePaths([
            '/index.html',
            '/threads.html',
            '/threads/index.html',
            '/about.html',
            '/about/index.html',
            '/instance.html',
            '/instance/index.html',
            '/recent.html',
            '/recent/index.html',
            '/activity.html',
            '/activity/index.html',
            '/users.html',
            '/users/index.html',
            '/tools.html',
            '/tools/index.html',
            '/tools/bookmarklets.html',
            '/tools/bookmarklets/index.html',
            '/tools/feature-flags.html',
            '/tools/feature-flags/index.html',
            '/tags.html',
            '/tags/index.html',
        ]);
    }

    /**
     * @param list<string> $paths
     */
    private function deletePaths(array $paths, bool $strict = false): void
    {
        foreach ($this->artifactRoots as $root) {
            $docs = new \ForumRewrite\Docs\DocsReleaseLocator($root);
            $docs->preserveLegacy();
            $legacy = $docs->legacy();
            // A release is an all-or-nothing snapshot. Removing its pointer is
            // safer than trying to edit files inside it after a canonical write.
            // The next anonymous request uses PHP until a new release is built.
            $activeReleasePointer = $root . '/current';
            if ($strict && file_exists($activeReleasePointer) && !is_link($activeReleasePointer)) {
                throw new \RuntimeException('Cannot retire static release: current must be a symlink at ' . $activeReleasePointer);
            }
            if (is_link($activeReleasePointer)) {
                if (!@unlink($activeReleasePointer) && $strict) {
                    throw new \RuntimeException('Unable to retire static release: ' . $activeReleasePointer);
                }
            }

            foreach ($paths as $path) {
                if ($legacy !== null && \ForumRewrite\Docs\DocsReleaseLocator::ownsLegacyPath($legacy['root'], realpath($root) . $path)) continue;
                $absolutePath = $root . $path;
                if ($strict) {
                    clearstatcache(true, $absolutePath);
                    if ((file_exists($absolutePath) || is_link($absolutePath)) && !@unlink($absolutePath)) {
                        throw new \RuntimeException('Unable to invalidate approval artifact: ' . $absolutePath);
                    }
                } elseif (is_file($absolutePath)) {
                    @unlink($absolutePath);
                }
            }
        }
    }
}
