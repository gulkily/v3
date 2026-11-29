<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Feedback\BacklogItemText;

/** Item sections as HTML on the item page: escaped text, then IDs and repository paths linked. */
final class BacklogItemTextTest
{
    private const REPOSITORY = 'https://github.com/gulkily/v3';

    public function testPathsGoToPlatformDocsOrGitHubAndKnownIdsToTheirPages(): void
    {
        $html = BacklogItemText::html(
            "See docs/feedback/README.md and `templates/pages/backlog.php`.\nWith PF-20261021-F08, not PF-20990101-F01. Read AGENTS.md.",
            dirname(__DIR__),
            ['PF-20261021-F08' => true],
            self::REPOSITORY,
        );
        assertStringContains('<a href="/docs/feedback/README.md">docs/feedback/README.md</a>', $html, 'A docs path opens on the site.');
        assertStringContains('<code><a href="' . self::REPOSITORY . '/blob/main/templates/pages/backlog.php">templates/pages/backlog.php</a></code>', $html, 'Another file opens on GitHub.');
        assertStringContains('<a href="/backlog/PF-20261021-F08">PF-20261021-F08</a>', $html);
        assertStringContains('not PF-20990101-F01.', $html, 'An ID with no page stays text.');
        assertStringContains('<a href="/docs/_project/AGENTS.md">AGENTS.md</a>', $html);
    }

    public function testTextIsEscapedAndLinksAreNotLinkedAgain(): void
    {
        $html = BacklogItemText::html(
            "<b>bold</b> https://github.com/gulkily/v3/blob/main/docs/feedback/README.md and src/missing/File.php.",
            dirname(__DIR__),
            [],
            self::REPOSITORY,
        );
        assertStringContains('&lt;b&gt;bold&lt;/b&gt;', $html);
        assertSame(1, substr_count($html, '<a '), 'The URL is one link; the path inside it is not linked again.');
        assertStringContains('src/missing/File.php.', $html, 'A path that is not in the checkout stays text.');
    }

    public function testWithoutAGitHubRepositoryOnlyDocsPathsAreLinked(): void
    {
        $html = BacklogItemText::html('docs/feedback/README.md and templates/pages/backlog.php', dirname(__DIR__), [], null);
        assertStringContains('<a href="/docs/feedback/README.md">', $html);
        assertStringNotContains('github.com', $html);
        assertSame(null, BacklogItemText::githubHref('https://git.example.org/v3', 'README.md'));
    }

    public function testSourcesLinkUrlsAndKeepSessionLinesAsText(): void
    {
        assertSame([
            ['url' => 'https://zenmemes.com/posts/reply-1', 'text' => 'https://zenmemes.com/posts/reply-1'],
            ['url' => null, 'text' => 'Session: Claude chat with the maintainer, 2026-11-29'],
        ], BacklogItemText::sources("- https://zenmemes.com/posts/reply-1\n- Session: Claude chat with the maintainer, 2026-11-29\n"));
    }
}
