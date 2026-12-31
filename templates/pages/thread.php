<?= $partial('partials/agent_response_mode_catalog.php') ?>
<section class="stack"<?= $createdPostId !== '' ? ' data-created-post-id="' . $e($createdPostId) . '"' : '' ?><?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
  <?= $partial('partials/dialog_pi.php', ['piId' => 'thread-' . $thread['root_post_id']]) ?>
<?php
// Continuations: same-author quick replies within this window merge visually with the previous post.
$continuationWindowSeconds = 15 * 60;
$isThreadPostContinuation = function (array $previousPost, array $post, int $windowSeconds): bool {
    $previousAuthor = (string) ($previousPost['author_label'] ?? '');
    $author = (string) ($post['author_label'] ?? '');
    if ($previousAuthor === '' || $author === '' || $previousAuthor !== $author) {
        return false;
    }
    if ($previousAuthor === 'reply-agent' || $author === 'reply-agent') {
        return false;
    }
    // A retracted post stands alone: merged into a run, it would say who wrote it.
    if (($previousPost['retracted_at'] ?? null) !== null || ($post['retracted_at'] ?? null) !== null) {
        return false;
    }
    try {
        $previousTime = new DateTimeImmutable((string) ($previousPost['created_at'] ?? ''));
        $time = new DateTimeImmutable((string) ($post['created_at'] ?? ''));
    } catch (\Exception) {
        return false;
    }
    $delta = $time->getTimestamp() - $previousTime->getTimestamp();
    return $delta >= 0 && $delta <= $windowSeconds;
};

$rootPost = null;
$replyPosts = [];
foreach ($posts as $post) {
    if ((string) $post['post_id'] === (string) $thread['root_post_id']) {
        $rootPost = $post;
        continue;
    }

    $replyPosts[] = $post;
}
$replyPosts = \ForumRewrite\ReadModel\RetractedLeafFilter::apply($replyPosts);
// A bare pledge withdrawal or fill folds into its pledge, which links to it.
if (is_array($pledgeCampaign ?? null)) {
    $replyPosts = \ForumRewrite\ReadModel\WithdrawLeafFilter::apply($replyPosts, $pledgeCampaign['withdrawals'] ?? [], $pledgeCampaign['fills'] ?? [], $pledgeCampaign['reviews'] ?? []);
}
// Tag-only and title-only leaves leave the conversation for the Activity drawer; filter before runs are computed.
$threadActivityEntries = [];
if ($threadActivityDrawerEnabled ?? false) {
    ['shown' => $replyPosts, 'entries' => $threadActivityEntries] = \ForumRewrite\View\ThreadActivity::partition(
        $rootPost, $replyPosts, $signalActors ?? null, $postRecordsEnabled ?? false, $threadReactionRecordIds ?? [], $titleDirectiveEnabled ?? false,
        array_merge($thread['board_tags'] ?? [], $thread['thread_labels'] ?? []));
}

// A ported thread reads as a tree: each reply under the post it answers (docs/concepts/ported_thread.md).
$replyDepths = [];
if ($rootPost !== null && ($rootPost['ported_from'] ?? null) !== null) {
    $replyTree = \ForumRewrite\View\ReplyTree::flatten($replyPosts);
    $replyPosts = array_column($replyTree, 'post');
    $replyDepths = array_column($replyTree, 'depth');
}

// Pre-compute continuation flags so the root card can show a true reply count before the reply loop runs.
$replyContinuationFlags = [];
$previousPost = $rootPost;
$trueReplyCount = 0;
// A pledge row (see post_card.php) stands alone: it never joins or extends a same-author run.
$isPledgeRowPost = static fn (?array $candidate): bool => $candidate !== null && is_array($pledgeCampaign ?? null)
    && ($candidate['retracted_at'] ?? null) === null
    && (($pledgeCampaign['pledges'][(string) $candidate['post_id']]['amount'] ?? null) !== null);
// A post with a speaker line ("bfeld:", see Support/SpeakerLine) stands alone too: in a run, the
// poster's next post would read as the speaker's words.
$hasSpeakerLine = static fn (?array $candidate): bool => ($speakerBylineEnabled ?? false) && $candidate !== null
    && ($candidate['retracted_at'] ?? null) === null
    && \ForumRewrite\Support\SpeakerLine::has((string) ($candidate['body'] ?? ''));
foreach ($replyPosts as $post) {
    $isContinuation = ($collapseSameAuthorPostsEnabled ?? true) && $replyDepths === [] && $previousPost !== null
        && !$isPledgeRowPost($post) && !$isPledgeRowPost($previousPost)
        && !$hasSpeakerLine($post) && !$hasSpeakerLine($previousPost)
        && $isThreadPostContinuation($previousPost, $post, $continuationWindowSeconds);
    $replyContinuationFlags[] = $isContinuation;
    if (!$isContinuation) {
        $trueReplyCount++;
    }
    $previousPost = $post;
}

// The byline for a merged run renders under the run's LAST post, not its first. Only one run can
// ever start at the root: the contiguous stretch of continuations immediately following it.
$rootRunTailIndex = -1;
foreach ($replyContinuationFlags as $flagIndex => $flag) {
    if (!$flag) {
        break;
    }
    $rootRunTailIndex = $flagIndex;
}
$rootMetaVisible = $rootRunTailIndex === -1;
?>
<?php if (($qdbModerationState ?? 'approved') === 'pending'): ?>
  <p class="meta qdb-pending" data-qdb-moderation="pending">Pending approval · <a href="/queue">Queue</a></p>
<?php endif; ?>
<?php if ($rootPost !== null): ?>
<?php if ($siteGuestbookThreadId !== null && (string) $thread['root_post_id'] === $siteGuestbookThreadId): ?>
  <p class="meta guestbook-thread-link"><a href="/guestbook/">Open as a book</a></p>
<?php endif; ?>
<?php if (($siteSupportThreadId ?? null) !== null && (string) $thread['root_post_id'] === $siteSupportThreadId): ?>
  <p class="meta support-thread-link"><a href="/support/">Open the wall</a></p>
<?php endif; ?>
<?= $indent($partial('partials/thread_root_card.php', ['post' => $rootPost, 'trueReplyCount' => $trueReplyCount, 'metaVisible' => $rootMetaVisible, 'voteCaptionPair' => $voteCaptionPair ?? null]), 1) ?>
<?php if (($threeTapsEnabled ?? false) === true): foreach ($thread['board_tags'] ?? [] as $threeTapsTag): ?>
<?php if (str_starts_with((string) $threeTapsTag, \ForumRewrite\Support\ThreeTapsRooms::TAG_PREFIX) && ($threeTapsRoom = \ForumRewrite\Support\ThreeTapsRooms::shipped()->room(substr((string) $threeTapsTag, strlen(\ForumRewrite\Support\ThreeTapsRooms::TAG_PREFIX)))) !== null): ?>
<?= $indent($partial('partials/three_taps_room.php', ['room' => $threeTapsRoom]), 1) ?>
<?php break; endif; ?>
<?php endforeach; endif; ?>
<?php else: ?>
  <article class="card" data-thread-reactions-root data-thread-id="<?= $e($thread['root_post_id']) ?>">
    <h1><?= $e($title) ?></h1>
    <p class="meta"><?= $contentMeta($thread, 'root_post_created_at', '') ?></p>
  </article>
<?php endif; ?>
<?php foreach ($replyPosts as $index => $post): ?>
<?php
$isRunTail = $index === count($replyPosts) - 1 || !$replyContinuationFlags[$index + 1];
$showRootMetaExtras = $index === $rootRunTailIndex;
?>
<?= $indent($partial('partials/post_card.php', [
    'post' => $post,
    'isContinuation' => $replyContinuationFlags[$index],
    'isRunTail' => $isRunTail,
    'showRootMetaExtras' => $showRootMetaExtras,
    'trueReplyCount' => $trueReplyCount,
    'replyDepth' => $replyDepths[$index] ?? 0,
]), 1) ?>
<?php endforeach; ?>
<?php if ($threadActivityEntries !== []): ?>
<?= $indent($partial('partials/thread_activity_drawer.php', ['entries' => $threadActivityEntries]), 1) ?>
<?php endif; ?>
  <article class="card inline-reply-composer" data-compose-root data-unicode-authored-text="<?= $unicodeAuthoredTextEnabled ? '1' : '0' ?>" data-emoji-authored-text="<?= $emojiAuthoredTextEnabled ? '1' : '0' ?>">
    <div class="inline-reply-expanded" data-inline-reply-compose data-inline-reply-expanded="0" data-reply-panel>
        <p class="meta inline-reply-identity-status" data-role="compose-identity-status" hidden></p>
<?= $indent($partial('partials/reply_form.php', [
    'threadId' => $thread['root_post_id'],
    'parentId' => $thread['root_post_id'],
    'boardTags' => 'general',
    'body' => '',
    'submitLabel' => 'Post reply',
    'phoneReplyEnabled' => true,
    'showBodyLabel' => false,
    'bodyPlaceholder' => 'Write a reply...',
]), 2) ?>
    </div>
  </article>
</section>
