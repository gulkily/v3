<?php

declare(strict_types=1);

use ForumRewrite\View\TemplateRenderer;

final class PersonPageReplyLinksTest
{
    /** Each reply under Replies opens its thread at that reply, as Recent does. */
    public function testRepliesOpenTheirThreadAtTheReply(): void
    {
        $html = $this->render([
            $this->reply('reply-20261225031323-8e5dda6d', 'thread-20261225024701-95e14c66', 'Right now /search only checks the title.'),
        ]);

        assertStringContains('<a href="/threads/thread-20261225024701-95e14c66#post-reply-20261225031323-8e5dda6d">Right now /search only checks the title.</a>', $html);
        assertStringNotContains('href="/posts/reply-20261225031323-8e5dda6d"', $html);
    }

    /** A reply whose thread is unknown keeps its own post page. */
    public function testReplyWithoutAThreadKeepsItsPostPage(): void
    {
        $html = $this->render([$this->reply('reply-20261225031323-8e5dda6d', '', 'Orphan reply.')]);

        assertStringContains('<a href="/posts/reply-20261225031323-8e5dda6d">Orphan reply.</a>', $html);
    }

    /** @param list<array<string, mixed>> $posts */
    private function render(array $posts): string
    {
        return (new TemplateRenderer(dirname(__DIR__) . '/templates'))->renderPageTemplate('username.php', [
            'feedPath' => null,
            'usernameToken' => 'claude',
            'historyOffset' => 0,
            'approvedProfiles' => [['username' => 'claude', 'profile_slug' => 'openpgp-ba132e21c90eb7e49a74cb86790ed3e31cc14c8e']],
            'historicalProfiles' => [],
            'approverUsernames' => [],
            'approvedThreadCount' => 0,
            'approvedPostCount' => count($posts),
            'approvedThreads' => [],
            'approvedPosts' => $posts,
            'identityRows' => [],
            'viewerProfile' => null,
            'canPrivateMessage' => false,
            'personTab' => 'replies',
            'isOwnPage' => false,
            'viewerIsOperator' => false,
        ], 'claude', 'profiles');
    }

    /** @return array<string, mixed> */
    private function reply(string $postId, string $threadId, string $body): array
    {
        return [
            'post_id' => $postId,
            'thread_id' => $threadId,
            'parent_id' => $threadId !== '' ? $threadId : 'thread-gone',
            'created_at' => '2026-12-25T03:13:23Z',
            'subject' => '',
            'body' => $body,
            'body_format' => null,
            'author_label' => 'claude',
            'author_profile_slug' => 'openpgp-ba132e21c90eb7e49a74cb86790ed3e31cc14c8e',
            'author_username_token' => 'claude',
            'author_is_approved' => 1,
            'board_tags_json' => '[]',
        ];
    }
}
