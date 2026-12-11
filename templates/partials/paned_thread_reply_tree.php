<?php
/**
 * @var array<int, array{post: array<string, mixed>, children: array}> $replyTree
 * @var array<string, true> $viewerLikedPostIds
 * @var array<string, true> $viewerFlaggedPostIds
 * @var string $highlightedPostId
 */
$viewerLikedPostIds ??= [];
$viewerFlaggedPostIds ??= [];
$highlightedPostId ??= '';
$signalActors ??= null;
$renderNode = null;
$renderNode = function (array $node, int $depth) use (&$renderNode, $e, $forteAuthor, $timestamp, $br, $isMarkdownPost, $renderPostBody, $partial, $signalActors, $viewerLikedPostIds, $viewerFlaggedPostIds, $highlightedPostId): string {
    $post = $node['post'];
    // A retracted reply's placeholder shows no author, time or agent badge (PF-20261104-B28).
    $isRetractedReply = ($post['retracted_at'] ?? null) !== null;
    $isAgentPost = !$isRetractedReply && (string) ($post['author_label'] ?? '') === 'reply-agent';

    $postId = (string) $post['post_id'];
    $threadId = (string) ($post['thread_id'] ?? '');
    $viewerHasLiked = isset($viewerLikedPostIds[$postId]);
    $viewerHasFlagged = isset($viewerFlaggedPostIds[$postId]);
    $isHighlighted = $highlightedPostId !== '' && $postId === $highlightedPostId;
    $permalinkHref = '/forte?selected=' . $e($threadId) . '&amp;created_post_id=' . $e($postId) . '#post-' . $e($postId);
    $html = '<div class="paned-reply-node post-card paned-post-card' . ($isHighlighted ? ' paned-highlight-new' : '') . '" data-paned-reply-post-id="' . $e($postId) . '" data-post-id="' . $e($postId) . '" style="margin-left:' . ($depth * 1.25) . 'rem">';
    if (!$isRetractedReply) {
        $html .= '<div class="paned-reply-meta">';
        if ($isAgentPost) {
            $html .= '<span class="paned-agent-badge">AGENT</span> ';
        }
        $html .= $forteAuthor($post) . ' &middot; ' . $timestamp((string) ($post['created_at'] ?? ''));
        $html .= '</div>';
    }
    $html .= $isRetractedReply
        ? '<div class="paned-reply-body retracted-post" data-retracted="true"><span class="meta">' . $e(\ForumRewrite\Support\RetractedPostNotice::text($post)) . '</span></div>'
        : '<div class="paned-reply-body' . ($isMarkdownPost($post) ? ' post-markdown' : '') . '">' . $renderPostBody($post) . '</div>';
    $postSignals = is_array($signalActors) ? ($signalActors['posts'][$postId] ?? []) : [];
    $html .= $partial('partials/post_signals.php', [
        'signals' => ['like' => $postSignals['like'] ?? [], 'flag' => $postSignals['flag'] ?? [], 'title_author' => null],
        'signalsScope' => 'post',
        'signalsClass' => 'paned-post-signals',
    ]);
    $html .= '<div class="paned-reaction-row"><button type="button" class="paned-reaction-button" data-action="apply-post-tag" data-tag="like" data-post-id="' . $e($postId) . '" data-applied-label="Liked" data-applied-message="Like added" aria-pressed="' . ($viewerHasLiked ? 'true' : 'false') . '"' . ($viewerHasLiked ? ' disabled' : '') . '>' . ($viewerHasLiked ? 'Liked' : 'Like') . '</button><button type="button" class="paned-reaction-button" data-action="apply-post-tag" data-tag="flag" data-post-id="' . $e($postId) . '" data-applied-label="Flagged" aria-pressed="' . ($viewerHasFlagged ? 'true' : 'false') . '"' . ($viewerHasFlagged ? ' disabled' : '') . '>' . ($viewerHasFlagged ? 'Flagged' : 'Flag') . '</button><a class="paned-permalink-link" href="' . $permalinkHref . '" title="Permalink to this post" aria-label="Permalink to this post">#</a></div>';
    $html .= '<p class="paned-reaction-feedback" data-role="post-reaction-feedback" hidden></p>';
    $html .= '</div>';

    foreach ($node['children'] as $child) {
        $html .= $renderNode($child, $depth + 1);
    }

    return $html;
};

$treeHtml = '';
foreach ($replyTree as $rootNode) {
    $treeHtml .= $renderNode($rootNode, 0);
}
?>
<div class="paned-reply-tree"><?= $treeHtml ?></div>
