<?php
$agentReply = $agentRepliesByPostId[$post['post_id']] ?? null;
$agentReplyPostedId = is_array($agentReply) && isset($agentReply['agent_post_id']) ? (string) $agentReply['agent_post_id'] : '';
$agentReplyStatus = is_array($agentReply) ? (string) ($agentReply['status'] ?? '') : '';
$agentReplyModeLabel = is_array($agentReply) ? (string) ($agentReply['response_mode_label'] ?? '') : '';
$agentReplyFeedbackSubject = $agentReplyModeLabel !== '' ? $agentReplyModeLabel : 'Agent reply';
$agentReplyWork = (string) ($agentReplyWorkByPostId[$post['post_id']] ?? '');
// A retracted post's placeholder shows no author or time: no byline, no author, time or age attributes,
// and no agent marks (PF-20261104-B28). Its anchor and post id stay, so links and reply trees still work.
$isRetracted = ($post['retracted_at'] ?? null) !== null;
$isAgentPost = !$isRetracted && (string) ($post['author_label'] ?? '') === 'reply-agent';
$viewerCanRequestAgentReply = (bool) ($viewerCanRequestAgentReply ?? $viewerCanSeePostAnalysis ?? false);
$showAgentReplyRequestButton = $viewerCanRequestAgentReply && !$isAgentPost && !is_array($agentReply);
$agentReplyFeedbackText = '';
if ($agentReplyPostedId !== '') {
    $agentReplyFeedbackText = '';
} elseif ($agentReplyStatus === 'requested') {
    $agentReplyFeedbackText = $agentReplyFeedbackSubject . ' requested.';
} elseif (in_array($agentReplyStatus, ['pending', 'complete', 'posting'], true)) {
    $agentReplyFeedbackText = $agentReplyFeedbackSubject . ' request in progress.';
} elseif ($agentReplyStatus === 'skipped') {
    $agentReplyFeedbackText = $agentReplyFeedbackSubject . ' skipped.';
} elseif ($agentReplyStatus === 'failed') {
    $agentReplyFeedbackText = $agentReplyFeedbackSubject . ' failed.';
    if (in_array((string) ($agentReply['failure_code'] ?? ''), ['completion_limit_exhausted', 'provider_configuration_error'], true)) {
        $agentReplyFeedbackText .= ' ' . \ForumRewrite\Agent\AgentReplyFailure::message((string) $agentReply['failure_code']);
    }
}
$agentReplyIsUnfinished = $agentReplyPostedId === ''
    && in_array($agentReplyStatus, ['requested', 'pending', 'complete', 'posting'], true);
// Tags this reply's thread unlocks (resources/tagsets.txt), e.g. resolved/closed on #issue replies.
$unlockedPostTags = (($tagUnlocksEnabled ?? false) && isset($thread) && is_array($thread) && !$isRetracted
    && ($post['thread_id'] ?? '') !== '' && (string) $post['post_id'] !== (string) ($thread['root_post_id'] ?? ''))
    ? \ForumRewrite\Support\Tagsets::forApplication()->unlockedFor(array_merge($thread['board_tags'] ?? [], $thread['thread_labels'] ?? []))
    : [];
$postResolution = $unlockedPostTags !== [] && in_array((string) ($post['resolution_state'] ?? ''), $unlockedPostTags, true)
    ? (string) $post['resolution_state'] : null;
// A reply that can take a state renders inside <details>: open replies stay open (summary hidden),
// resolved and closed ones fold to the summary line, and any reader can expand them.
$postStateLabel = \ForumRewrite\Support\PostStateView::label($postResolution, (string) ($post['resolution_set_by_username'] ?? ''));
$postFoldable = array_filter($unlockedPostTags, static fn (string $tag): bool => \ForumRewrite\Support\Tagsets::forApplication()->exclusiveGroupOf($tag) !== null) !== [];
$postFoldExcerpt = '';
$postFoldDate = '';
if ($postFoldable) {
    $postFoldExcerpt = trim((string) preg_replace('/\s+/u', ' ', (string) ($post['body'] ?? '')));
    if (mb_strlen($postFoldExcerpt) > 90) {
        $postFoldExcerpt = rtrim(mb_substr($postFoldExcerpt, 0, 89)) . '…';
    }
    try {
        $postFoldDate = (new DateTimeImmutable((string) ($post['created_at'] ?? '')))->format('M j');
    } catch (\Exception) {
        $postFoldDate = '';
    }
}
// On a campaign's thread page a pledge with an amount is one row, closed: the summary shows name,
// amount and status, and opening it shows the rest. It takes the place of the tagset fold, so a
// card never has two.
$isPledgeRow = is_array($pledgeCampaign ?? null) && !$isRetracted
    && (($pledgeCampaign['pledges'][(string) $post['post_id']]['amount'] ?? null) !== null);
// On a campaign's thread page every reply card is compact: the list byline ("mara · Nov 17", with
// the Pending chip for an unapproved author) and its buttons in a "More" menu.
$compactCard = is_array($pledgeCampaign ?? null);
$viewerHasLikedPost = isset($viewerPostLikes[(string) $post['post_id']]);
$viewerHasFlaggedPost = isset($viewerPostFlags[(string) $post['post_id']]);
$postPermalinkLabel = 'Post ' . (string) $post['post_id'];
$postAnchorId = 'post-' . (string) $post['post_id'];
$isContinuation = (bool) ($isContinuation ?? false);
$isRunTail = (bool) ($isRunTail ?? true);
$showRootMetaExtras = (bool) ($showRootMetaExtras ?? false);
$postTimeLabel = '';
try {
    $postTimeLabel = (new DateTimeImmutable((string) ($post['created_at'] ?? '')))->format('H:i');
} catch (\Exception) {
    $postTimeLabel = '';
}
$hoverTimeLabel = $isRunTail || $isRetracted ? '' : $postTimeLabel;
?>
<?php
// A continuation's meta (when shown, i.e. it's the run's tail) reads as a trailing caption for the
// whole merged run, so it renders after the body. A standalone reply's meta keeps the ordinary
// byline-above-body order.
$metaLine = '';
if ($isRunTail && !$isRetracted) {
    $metaLine = '<p class="meta" data-post-byline>' . $rowMeta($post, 'created_at', !$isPledgeRow);
    if ($postFoldable) {
        $metaLine .= ' <span class="post-resolution-state" data-role="post-state-label"' . ($postStateLabel === '' ? ' hidden' : '') . '>' . $e($postStateLabel) . '</span>';
    }
    if ($showRootMetaExtras) {
        $bylineLabels = \ForumRewrite\Support\ThreadLabels::withoutReactions($thread['thread_labels']);
        if ($bylineLabels !== []) {
            $metaLine .= ' · Labels: ' . $renderLabels($bylineLabels);
        }
    }
    $metaLine .= '</p>';
}
?>
<article id="<?= $e($postAnchorId) ?>" class="card post-card<?= $isPledgeRow ? ' pledge-row' : '' ?><?= $isAgentPost ? ' agent-authored-post' : '' ?><?= $isContinuation ? ' continuation' : '' ?><?= $isRunTail ? '' : ' meta-deferred' ?>"<?= $isRetracted ? '' : ' data-heat="' . $heat($post['created_at'] ?? null) . '"' ?> data-post-id="<?= $e($post['post_id']) ?>"<?= isset($replyDepth) && $replyDepth > 0 ? ' data-reply-depth="' . (int) $replyDepth . '" style="margin-left:' . min((int) $replyDepth, \ForumRewrite\View\ReplyTree::MAX_INDENT_DEPTH) . 'rem"' : '' ?><?= $postResolution !== null ? ' data-resolution="' . $e($postResolution) . '"' : '' ?><?= $isRetracted ? '' : ' data-author="' . $e((string) ($post['author_label'] ?? '')) . '"' ?><?= $hoverTimeLabel !== '' ? ' data-time="' . $e($hoverTimeLabel) . '"' : '' ?><?= $isAgentPost ? ' data-agent-authored="reply-agent"' : '' ?><?= $agentReplyPostedId !== '' ? ' data-agent-reply-posted-id="' . $e($agentReplyPostedId) . '"' : '' ?><?= $agentReplyWork !== '' ? ' data-agent-reply-work="' . $e($agentReplyWork) . '"' : '' ?><?= ($agentReply['response_mode'] ?? '') === 'scripture_oriented_analysis' && in_array($agentReplyStatus, ['requested', 'pending', 'complete', 'posting'], true) ? ' data-scripture-pending="1"' : '' ?>>
<?php if ($isPledgeRow): ?>
<details class="post-resolution pledge-row-fold" data-role="pledge-row">
  <summary class="post-resolution-summary pledge-row-summary" data-role="pledge-row-summary"><?= $partial('partials/pledge_amount.php', ['post' => $post, 'pledgePart' => 'row']) ?></summary>
<?php elseif ($postFoldable): ?>
<details class="post-resolution" data-role="post-resolution"<?= \ForumRewrite\Support\PostStateView::folds($postResolution) ? '' : ' open' ?>>
  <summary class="post-resolution-summary" data-role="post-resolution-summary"><span class="post-resolution-header"><?= $e((string) ($post['author_label'] ?? '')) ?><?= $postFoldDate !== '' ? ' · ' . $e($postFoldDate) : '' ?></span> <span class="post-resolution-state" data-role="post-resolution-label"><?= $e(\ForumRewrite\Support\PostStateView::folds($postResolution) ? $postStateLabel : 'resolved') ?></span><?php if ($postFoldExcerpt !== ''): ?> <span class="post-resolution-line"><?= $e($postFoldExcerpt) ?></span><?php endif; ?></summary>
<?php if ($metaLine === ''): ?>
  <p class="meta post-resolution-root"><span class="post-resolution-state" data-role="post-state-label"<?= $postStateLabel === '' ? ' hidden' : '' ?>><?= $e($postStateLabel) ?></span></p>
<?php endif; ?>
<?php endif; ?>
<?php
// A post that opens with a speaker line ("bfeld:") shows its byline under the body, in the place
// a merged run's caption already uses, so the card opens with the speaker (Support/SpeakerLine).
$bylineAfterBody = $isContinuation || (($speakerBylineEnabled ?? false) && !$isRetracted
    && \ForumRewrite\Support\SpeakerLine::has((string) ($post['body'] ?? '')));
?>
<?php if ($metaLine !== '' && !$bylineAfterBody): ?>
  <?= $metaLine ?>
<?php endif; ?>
<?php if ($isAgentPost): ?>
  <p class="meta"><span class="agent-label">Agent-authored reply</span></p>
<?php endif; ?>
<?php if ($isRetracted): ?>
<?= $indent($partial('partials/retracted_post_notice.php'), 1) ?>
<?php else: ?>
<?php
// On a campaign's thread page, the pledge line this post's card already shows is left out of its text.
$pledgeLineKind = is_array($pledgeCampaign ?? null) ? ($pledgeCampaign['used_lines'][(string) $post['post_id']] ?? null) : null;
$pledgeShownBody = $pledgeLineKind !== null ? \ForumRewrite\Support\PledgeLines::hide((string) ($post['body'] ?? ''), $pledgeLineKind) : null;
?>
<?php if ($pledgeShownBody === null || trim($pledgeShownBody) !== ''): ?>
  <div class="body<?= $isMarkdownPost($post) ? ' post-markdown' : '' ?>"><?= $renderPostBody($post, $pledgeShownBody) ?></div>
<?php endif; ?>
<?= $partial('partials/pledge_amount.php', ['post' => $post, 'pledgePart' => 'rest']) ?>
<?php endif; ?>
<?php if ($metaLine !== '' && $bylineAfterBody): ?>
  <?= $metaLine ?>
<?php endif; ?>
<?= $partial('partials/scripture_expansion.php') ?>
<?= $indent($partial('partials/post_identity_details.php', ['post' => $post]), 1) ?>
<?php
$postAnalysis = ((bool) ($viewerCanSeePostAnalysis ?? false)) && !$isRetracted
    ? (($postAnalysesByPostId[$post['post_id']] ?? null))
    : null;
$postAnalysisModeration = is_array($postAnalysis) && is_array($postAnalysis['moderation'] ?? null) ? $postAnalysis['moderation'] : [];
$postAnalysisEngagement = is_array($postAnalysis) && is_array($postAnalysis['engagement'] ?? null) ? $postAnalysis['engagement'] : [];
$postAnalysisQuality = is_array($postAnalysis) && is_array($postAnalysis['quality'] ?? null) ? $postAnalysis['quality'] : [];
$postAnalysisRespondability = is_array($postAnalysis) && is_array($postAnalysis['respondability'] ?? null) ? $postAnalysis['respondability'] : [];
$postAnalysisRelatedContent = is_array($postAnalysis) && is_array($postAnalysis['related_content'] ?? null) ? $postAnalysis['related_content'] : [];
$postAnalysisUnicodeRisk = is_array($postAnalysis) && is_array($postAnalysis['unicode_risk'] ?? null) ? $postAnalysis['unicode_risk'] : [];
$postAnalysisUnicodeFacts = is_array($postAnalysisUnicodeRisk['deterministic_facts'] ?? null) ? $postAnalysisUnicodeRisk['deterministic_facts'] : [];
$postAnalysisUnicodeReview = is_array($postAnalysisUnicodeRisk['llm_review'] ?? null) ? $postAnalysisUnicodeRisk['llm_review'] : [];
$postAnalysisUnicodeFields = is_array($postAnalysisUnicodeFacts['fields'] ?? null) ? $postAnalysisUnicodeFacts['fields'] : [];
$postAnalysisUnicodeLabels = [];
$postAnalysisUnicodeScripts = [];
$postAnalysisUnicodeCodePoints = [];
foreach ($postAnalysisUnicodeFields as $unicodeFieldName => $unicodeFieldFacts) {
    if (!is_array($unicodeFieldFacts)) {
        continue;
    }
    foreach (($unicodeFieldFacts['risk_labels'] ?? []) as $riskLabel) {
        $postAnalysisUnicodeLabels[(string) $riskLabel] = true;
    }
    $scripts = $unicodeFieldFacts['scripts_present'] ?? [];
    if (is_array($scripts) && $scripts !== []) {
        $postAnalysisUnicodeScripts[] = (string) $unicodeFieldName . ': ' . implode(', ', array_map('strval', $scripts));
    }
    foreach (($unicodeFieldFacts['suspicious_code_points'] ?? []) as $codePointFinding) {
        if (!is_array($codePointFinding)) {
            continue;
        }
        $findingLabels = is_array($codePointFinding['labels'] ?? null) ? implode(', ', array_map('strval', $codePointFinding['labels'])) : '';
        $postAnalysisUnicodeCodePoints[] = (string) $unicodeFieldName . ' ' . (string) ($codePointFinding['code_point'] ?? '') . ($findingLabels !== '' ? ' (' . $findingLabels . ')' : '');
    }
}
$postAnalysisUnicodeLabels = array_keys($postAnalysisUnicodeLabels);
$postAnalysisLabels = $postAnalysisModeration['labels'] ?? [];
if (!is_array($postAnalysisLabels)) {
    $postAnalysisLabels = [];
}
?>
<?php if ($agentReplyIsUnfinished): ?>
  <p class="meta agent-reply-feedback" data-role="agent-reply-feedback"><?= $e($agentReplyFeedbackText) ?></p>
<?php endif; ?>
<?php $signalActors ??= null; $postSignals = is_array($signalActors) ? ($signalActors['posts'][(string) $post['post_id']] ?? []) : []; ?>
<?= $indent($partial('partials/post_signals.php', [
    'signals' => ['like' => $postSignals['like'] ?? [], 'flag' => $postSignals['flag'] ?? [], 'title_author' => null],
    'signalsScope' => 'post',
    'signalsFoldLikes' => !$compactCard,
]), 1) ?>
<?php if ($compactCard): ?>
  <details class="post-more" data-role="post-more">
    <summary class="meta post-more-summary">More</summary>
<?php endif; ?>
  <div class="button-row button-row-natural post-card-actions">
<?php if ($compactCard): ?>
    <a<?= \ForumRewrite\View\LayerSetting::cls('advanced') !== '' ? ' class="layer-advanced"' : '' ?> href="/compose/reply?thread_id=<?= $e($post['thread_id']) ?>&amp;parent_id=<?= $e($post['post_id']) ?>">Reply</a>
<?php elseif (!$isRetracted): ?>
<?= $indent($partial('partials/like_button.php', [
    'likeAction' => 'apply-post-tag',
    'likePostId' => (string) $post['post_id'],
    'likeApplied' => $viewerHasLikedPost,
    'likeActors' => $postSignals['like'] ?? [],
]), 2) ?>
<?php endif; ?>
<?php if ($compactCard && !$isRetracted): ?>
<?= $partial('partials/pledge_amount.php', ['post' => $post, 'pledgePart' => 'buttons']) ?>
<?php endif; ?>
<?php if ($compactCard && !$isRetracted): ?>
    <button
      type="button"
      class="thread-reaction-button"
      data-action="apply-post-tag"
      data-post-id="<?= $e($post['post_id']) ?>"
      data-tag="like"
      data-applied-label="Liked"
      aria-pressed="<?= $viewerHasLikedPost ? 'true' : 'false' ?>"
<?= $viewerHasLikedPost ? ' disabled="disabled"' : '' ?>
    ><?= $viewerHasLikedPost ? 'Liked' : 'Like' ?></button>
    <button
      type="button"
      class="thread-reaction-button"
      data-action="apply-post-tag"
      data-post-id="<?= $e($post['post_id']) ?>"
      data-tag="flag"
      data-applied-label="Flagged"
      aria-pressed="<?= $viewerHasFlaggedPost ? 'true' : 'false' ?>"
<?= $viewerHasFlaggedPost ? ' disabled="disabled"' : '' ?>
    ><?= $viewerHasFlaggedPost ? 'Flagged' : 'Flag' ?></button>
<?php endif; ?>
<?php if ($unlockedPostTags !== []): ?>
<?= $indent($partial('partials/post_unlocked_tags.php', ['post' => $post, 'unlockedPostTags' => $unlockedPostTags, 'postResolution' => $postResolution]), 2) ?>
<?php endif; ?>
<?php if ($showAgentReplyRequestButton && !$isRetracted): ?>
    <button
      type="button"
      class="thread-reaction-button"
      data-action="request-agent-reply"
      data-post-id="<?= $e($post['post_id']) ?>"
    >Agent</button>
<?php endif; ?>
<?= $partial('partials/retract_post_control.php', ['retractInline' => $compactCard, 'moreMenuItems' => $compactCard ? '' : $partial('partials/post_menu_items.php', [
    'menuReplyHref' => '/compose/reply?thread_id=' . $post['thread_id'] . '&parent_id=' . $post['post_id'],
    'menuFlagApplied' => $viewerHasFlaggedPost,
    'menuCanFlag' => !$isRetracted,
])]) ?>
    <p class="meta thread-reaction-feedback" data-role="post-reaction-feedback" hidden></p>
<?php if (!$agentReplyIsUnfinished): ?>
    <p class="meta agent-reply-feedback" data-role="agent-reply-feedback"<?= $agentReplyFeedbackText === '' ? ' hidden' : '' ?>><?= $e($agentReplyFeedbackText) ?></p>
<?php endif; ?>
<?php if (is_array($postAnalysis) && ($postAnalysis['status'] ?? '') === 'complete'): ?>
  <details class="post-analysis"<?= \ForumRewrite\View\LayerSetting::expandAttribute() ?>>
    <summary>Post analysis</summary>
    <div class="stack">
      <p class="meta">Provider: <?= $e(($postAnalysis['provider'] ?? 'unknown') . ' / ' . ($postAnalysis['provider_model'] ?? 'unknown')) ?></p>
      <p><strong>Moderation:</strong> <?= $e($postAnalysisModeration['severity'] ?? 'unknown') ?><?= $postAnalysisLabels !== [] ? ' (' . $e(implode(', ', array_map('strval', $postAnalysisLabels))) . ')' : '' ?></p>
<?php if (!in_array(strtolower(trim((string) ($postAnalysisModeration['recommended_action'] ?? ''))), ['', 'none'], true)): ?>
      <p><strong>Recommended action:</strong> <?= $e($postAnalysisModeration['recommended_action']) ?></p>
<?php endif; ?>
<?php if (isset($postAnalysisModeration['summary']) && trim((string) $postAnalysisModeration['summary']) !== ''): ?>
      <p><strong>Moderation summary:</strong> <?= $e($postAnalysisModeration['summary']) ?></p>
<?php endif; ?>
<?php if (isset($postAnalysisQuality['discussion_value']) || isset($postAnalysisQuality['good_faith_likelihood'])): ?>
      <p><strong>Quality:</strong> <?= $e($postAnalysisQuality['discussion_value'] ?? '') ?><?php if (isset($postAnalysisQuality['good_faith_likelihood'])): ?><?= isset($postAnalysisQuality['discussion_value']) ? ', ' : '' ?>good faith <?= $e($postAnalysisQuality['good_faith_likelihood']) ?><?php endif; ?></p>
<?php endif; ?>
<?php if ($postAnalysisRespondability !== []): ?>
      <p><strong>Respondability:</strong> <?= $e($postAnalysisRespondability['overall_score'] ?? 'unknown') ?><?php if (isset($postAnalysisRespondability['best_response_mode'])): ?>, <?= $e($postAnalysisRespondability['best_response_mode']) ?><?php endif; ?><?php if (array_key_exists('should_generate_response', $postAnalysisRespondability)): ?>, generate <?= ((bool) $postAnalysisRespondability['should_generate_response']) ? 'yes' : 'no' ?><?php endif; ?></p>
<?php if (isset($postAnalysisRespondability['audience_benefit']) || isset($postAnalysisRespondability['response_risk'])): ?>
      <p><strong>Response value:</strong> audience <?= $e($postAnalysisRespondability['audience_benefit'] ?? 'unknown') ?><?php if (isset($postAnalysisRespondability['author_benefit'])): ?>, author <?= $e($postAnalysisRespondability['author_benefit']) ?><?php endif; ?><?php if (isset($postAnalysisRespondability['response_risk'])): ?>, risk <?= $e($postAnalysisRespondability['response_risk']) ?><?php endif; ?></p>
<?php endif; ?>
<?php if (isset($postAnalysisRespondability['reason']) && trim((string) $postAnalysisRespondability['reason']) !== ''): ?>
      <p><strong>Response reason:</strong> <?= $e($postAnalysisRespondability['reason']) ?></p>
<?php endif; ?>
<?php endif; ?>
<?php if (isset($postAnalysisEngagement['suggested_response']) && trim((string) $postAnalysisEngagement['suggested_response']) !== ''): ?>
      <p><strong>Suggested response:</strong> <?= $e($postAnalysisEngagement['suggested_response']) ?></p>
<?php endif; ?>
<?php if ($postAnalysisUnicodeLabels !== [] || $postAnalysisUnicodeCodePoints !== []
    || ($postAnalysisUnicodeReview['review_priority'] ?? 'none') !== 'none'
    || ($postAnalysisUnicodeReview['concerns'] ?? []) !== []
    || !in_array(strtolower(trim((string) ($postAnalysisUnicodeReview['recommended_action'] ?? ''))), ['', 'none'], true)): ?>
      <p><strong>Unicode risk:</strong> <?= $e($postAnalysisUnicodeReview['review_priority'] ?? 'none') ?><?= $postAnalysisUnicodeLabels !== [] ? ' (' . $e(implode(', ', $postAnalysisUnicodeLabels)) . ')' : '' ?></p>
<?php if ($postAnalysisUnicodeScripts !== []): ?>
      <p><strong>Unicode scripts:</strong> <?= $e(implode('; ', $postAnalysisUnicodeScripts)) ?></p>
<?php endif; ?>
<?php if (isset($postAnalysisUnicodeReview['summary']) && trim((string) $postAnalysisUnicodeReview['summary']) !== ''): ?>
      <p><strong>Unicode review:</strong> <?= $e($postAnalysisUnicodeReview['summary']) ?></p>
<?php endif; ?>
<?php if ($postAnalysisUnicodeCodePoints !== []): ?>
      <p><strong>Unicode code points:</strong> <?= $e(implode('; ', array_slice($postAnalysisUnicodeCodePoints, 0, 8))) ?></p>
<?php endif; ?>
<?php endif; ?>
    </div>
  </details>
<?php endif; ?>
  </div>
<?php if ($compactCard): ?>
  </details>
<?php endif; ?>
<?php if ($postFoldable || $isPledgeRow): ?>
</details>
<?php endif; ?>
  <a class="post-card-permalink" href="/posts/<?= $e($post['post_id']) ?>" title="<?= $e($postPermalinkLabel) ?>" aria-label="<?= $e($postPermalinkLabel) ?>">#</a>
</article>
<?php if ($postAnalysisRelatedContent !== []): ?>
<article class="card possibly-related" aria-label="Possibly related">
  <p class="possibly-related-title">Possibly related</p>
  <ul>
<?php foreach (array_slice($postAnalysisRelatedContent, 0, 5) as $related): ?>
<?php
    $relatedPostUrl = (string) ($related['post_url'] ?? '');
    $relatedLabel = trim((string) ($related['subject'] ?? '')) ?: (string) ($related['post_id'] ?? 'Related post');
    $relatedExcerpt = trim((string) ($related['excerpt'] ?? ''));
?>
<?php if ($relatedPostUrl !== ''): ?>
    <li><a href="<?= $e($relatedPostUrl) ?>"><?= $e($relatedLabel) ?></a><?php if ($relatedExcerpt !== ''): ?>: <?= $e($relatedExcerpt) ?><?php endif; ?></li>
<?php endif; ?>
<?php endforeach; ?>
  </ul>
</article>
<?php endif; ?>
