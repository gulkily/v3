<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\View\TemplateRenderer;

/**
 * A retracted post's placeholder shows no author or time, in text or in attributes (PF-20261104-B28),
 * and keeps its anchor so links and reply trees still work.
 */
final class RetractedPlaceholderMetadataTest
{
    private const AUTHOR = 'zzbylineauthor';
    private const CREATED_AT = '2026-11-03T17:15:55Z';
    private const NOTICE = 'This post was retracted by its author.';

    public function testReplyCardShowsThePlaceholderWithoutAuthorOrTime(): void
    {
        $html = $this->render('partials/post_card.php', ['post' => $this->post('reply-retracted')]);

        assertSame(true, str_contains($html, self::NOTICE));
        assertSame(true, str_contains($html, 'id="post-reply-retracted"'));
        assertSame(true, str_contains($html, 'data-post-id="reply-retracted"'));
        $this->assertNoAuthorOrTime($html);
    }

    public function testRetractedAgentReplyDropsItsAgentMarks(): void
    {
        $html = $this->render('partials/post_card.php', ['post' => ['author_label' => 'reply-agent'] + $this->post('agent-retracted')]);

        assertSame(true, str_contains($html, self::NOTICE));
        foreach (['agent-authored-post', 'data-agent-authored', 'Agent-authored reply', 'reply-agent'] as $mark) {
            assertSame(false, str_contains($html, $mark));
        }
    }

    public function testUnretractedReplyKeepsItsByline(): void
    {
        $post = ['retracted_at' => null, 'retraction_attribution' => null, 'body' => 'Still here.'] + $this->post('reply-kept');
        $html = $this->render('partials/post_card.php', ['post' => $post]);

        assertSame(true, str_contains($html, 'data-post-byline'));
        assertSame(true, str_contains($html, 'data-author="' . self::AUTHOR . '"'));
        assertSame(true, str_contains($html, 'data-heat="'));
        assertSame(true, str_contains($html, '<time'));
    }

    public function testRootCardShowsThePlaceholderWithoutAuthorOrTime(): void
    {
        foreach ([true, false] as $metaVisible) {
            $html = $this->render('partials/thread_root_card.php', [
                'thread' => $this->thread('thread-retracted'),
                'post' => $this->post('thread-retracted'),
                'title' => 'Deleted post',
                'trueReplyCount' => 1,
                'metaVisible' => $metaVisible,
            ]);

            assertSame(true, str_contains($html, self::NOTICE));
            assertSame(true, str_contains($html, 'id="post-thread-retracted"'));
            $this->assertNoAuthorOrTime($html);
        }
    }

    public function testPanedViewsShowThePlaceholderWithoutAuthorOrTime(): void
    {
        $reply = $this->post('paned-reply') + ['thread_id' => 'paned-root'];
        $tree = $this->render('partials/paned_thread_reply_tree.php', ['replyTree' => [['post' => $reply, 'children' => []]]]);
        assertSame(true, str_contains($tree, self::NOTICE));
        assertSame(true, str_contains($tree, 'data-post-id="paned-reply"'));
        $this->assertNoAuthorOrTime($tree);

        $article = $this->render('partials/paned_board_content_article.php', [
            'thread' => $this->thread('paned-root') + ['author_label' => self::AUTHOR, 'body_preview' => ''],
            'replyTree' => [],
            'isSelectedThread' => true,
        ]);
        assertSame(true, str_contains($article, self::NOTICE));
        assertSame(false, str_contains($article, 'From:'));
        $this->assertNoAuthorOrTime($article);
    }

    private function assertNoAuthorOrTime(string $html): void
    {
        foreach ([self::AUTHOR, 'data-author', 'data-time', 'data-heat', 'data-post-byline', '<time', 'Nov 3', '17:15', '2026-11-03'] as $leak) {
            if (str_contains($html, $leak)) {
                throw new RuntimeException('Retracted placeholder shows "' . $leak . '": ' . $html);
            }
        }
    }

    /** A placeholder post as the read model keeps it: prose gone, author and time still stored. */
    private function post(string $postId): array
    {
        return [
            'post_id' => $postId,
            'thread_id' => $postId,
            'parent_id' => null,
            'author_label' => self::AUTHOR,
            'created_at' => self::CREATED_AT,
            'body' => '',
            'body_format' => null,
            'board_tags_json' => '[]',
            'retracted_at' => '2026-11-04T09:00:00Z',
            'retraction_class' => 'operator',
            'retraction_attribution' => 'author',
        ];
    }

    private function thread(string $rootPostId): array
    {
        return [
            'root_post_id' => $rootPostId,
            'root_post_created_at' => self::CREATED_AT,
            'last_activity_at' => self::CREATED_AT,
            'subject' => null,
            'score_total' => 0,
            'vote_count' => 0,
            'thread_labels' => [],
            'board_tags' => [],
            'reply_count' => 0,
            'retracted_at' => '2026-11-04T09:00:00Z',
            'retraction_class' => 'operator',
            'retraction_attribution' => 'author',
        ];
    }

    private function render(string $template, array $data): string
    {
        return (new TemplateRenderer(dirname(__DIR__) . '/templates'))->renderFragment($template, $data);
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Failed asserting that values are identical. Expected '
                . var_export($expected, true)
                . ' but got '
                . var_export($actual, true)
            );
        }
    }
}
