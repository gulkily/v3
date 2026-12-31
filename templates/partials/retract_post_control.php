<?php
// Inside a card's "More" the buttons sit in its action row, not in a second "…" menu.
$retractInline = (bool) ($retractInline ?? false);
// Every viewer's items (Reply, Flag) at the top of the "…" menu; Format and Retract follow for the author.
$moreMenuItems = $retractInline ? '' : (string) ($moreMenuItems ?? '');
$retractAuthorIdentityId = (string) ($post['author_identity_id'] ?? '');
$retractTags = json_decode((string) ($post['board_tags_json'] ?? '[]'), true);
$retractIsAuthority = is_array($retractTags) && array_intersect($retractTags, ['identity', 'approval', 'invitation']) !== [];
// Format and Retract are in every viewer's HTML for every eligible post, so shared
// high-traffic pages stay identical (shared_post_controls). layout.php's head script
// hides them before paint unless the saved key wrote the post or is a remembered
// operator; the write routes still check authority themselves.
// A guest post has no author; its controls carry an empty data-author-identity, so the same
// head script shows Retract to a remembered operator only. Format stays with authored posts.
$canRetractPost = ($post['retracted_at'] ?? null) === null
    && !$retractIsAuthority;
$canFormatPost = $canRetractPost && $retractAuthorIdentityId !== '';
$ownerControlAttributes = ' data-post-controls data-author-identity="' . $e($retractAuthorIdentityId) . '"';
?>
<?php if ($canRetractPost || $moreMenuItems !== ''): ?>
    <div class="post-retraction-control" data-role="retraction-control"<?= $canRetractPost && $moreMenuItems === '' ? $ownerControlAttributes : '' ?>>
<?php if (!$retractInline): ?>
      <details class="post-more-actions">
        <summary aria-label="More actions">…</summary>
        <div class="post-more-actions-panel">
<?php endif; ?>
<?php if ($moreMenuItems !== ''): ?>
<?= $moreMenuItems ?>
<?php endif; ?>
<?php if ($canRetractPost): ?>
<?php if ($moreMenuItems !== ''): ?>
          <span class="post-menu-divider" role="separator"<?= $ownerControlAttributes ?>></span>
<?php endif; ?>
<?php if ($canFormatPost): ?>
<?php $formatCurrent = ($post['body_format'] ?? null) === 'markdown' ? 'markdown' : 'plain'; ?>
          <div class="post-format-choice"<?= $ownerControlAttributes ?> role="group" aria-labelledby="post-format-<?= $e($post['post_id']) ?>">
            <span class="post-menu-heading" id="post-format-<?= $e($post['post_id']) ?>">Format</span>
<?php foreach (['plain' => 'Plain text', 'markdown' => 'Formatted'] as $formatValue => $formatLabel): ?>
<?php if ($formatValue === $formatCurrent): ?>
            <button type="button" class="thread-reaction-button post-format-option" aria-pressed="true"><?= $e($formatLabel) ?></button>
<?php else: ?>
            <button
              type="button"
              class="thread-reaction-button post-format-option"
              aria-pressed="false"
              data-action="switch-post-format"
              data-post-id="<?= $e($post['post_id']) ?>"
              data-body-format="<?= $e($formatValue) ?>"
            ><?= $e($formatLabel) ?></button>
<?php endif; ?>
<?php endforeach; ?>
          </div>
          <span class="post-menu-divider" role="separator"<?= $ownerControlAttributes ?>></span>
<?php endif; ?>
          <button
            type="button"
            class="thread-reaction-button post-retract-option"<?= $ownerControlAttributes ?>
            data-action="retract-post"
            data-post-id="<?= $e($post['post_id']) ?>"
            data-confirm="<?= $e(\ForumRewrite\Support\RetractedPostNotice::CONFIRM) ?>"
            data-done="<?= $e(\ForumRewrite\Support\RetractedPostNotice::DONE) ?>"
          ><svg class="post-menu-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3"/></svg>Retract post</button>
<?php endif; ?>
<?php if (!$retractInline): ?>
        </div>
      </details>
<?php endif; ?>
<?php if ($canRetractPost): ?>
      <button type="button" class="thread-reaction-button" data-role="retraction-retry" data-action="retract-post"
        data-post-id="<?= $e($post['post_id']) ?>" data-confirm="<?= $e(\ForumRewrite\Support\RetractedPostNotice::CONFIRM) ?>"
        data-done="<?= $e(\ForumRewrite\Support\RetractedPostNotice::DONE) ?>" hidden>Retry retraction</button>
      <p class="meta retraction-feedback" data-role="retraction-feedback" role="status" aria-live="polite" hidden></p>
      <details class="retraction-details" data-role="retraction-details" hidden>
        <summary>Details</summary>
        <p class="meta"></p>
      </details>
<?php endif; ?>
    </div>
<?php endif; ?>
