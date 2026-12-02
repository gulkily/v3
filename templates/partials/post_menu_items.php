<?php
/**
 * Every viewer's items in a card's "…" menu (partials/retract_post_control.php): Reply, Flag and,
 * for approved members while agent opt-out is on, Mark agent.
 *
 * @var string $menuReplyHref the reply form for this post
 * @var bool $menuReplyInline the root's Reply jumps to the page's inline composer
 * @var bool $menuFlagApplied whether the viewer has flagged it
 * @var bool $menuCanFlag false for a retracted post
 * @var bool $menuCanMarkAgent offer Mark agent (approved viewer, flag on, post not yet marked)
 */
$menuFlagApplied = (bool) ($menuFlagApplied ?? false);
?>
          <a class="post-menu-item" href="<?= $e($menuReplyHref) ?>"<?= ($menuReplyInline ?? false) ? ' data-inline-reply-link' : '' ?>>Reply</a>
<?php if ($menuCanFlag ?? true): ?>
          <button
            type="button"
            class="thread-reaction-button"
            data-action="apply-post-tag"
            data-post-id="<?= $e($post['post_id']) ?>"
            data-tag="flag"
            data-applied-label="Flagged"
            aria-pressed="<?= $menuFlagApplied ? 'true' : 'false' ?>"
<?= $menuFlagApplied ? '            disabled="disabled"' . "\n" : '' ?>
          ><?= $menuFlagApplied ? 'Flagged' : 'Flag' ?></button>
<?php endif; ?>
<?php if ($menuCanMarkAgent ?? false): ?>
          <button
            type="button"
            class="thread-reaction-button"
            data-action="apply-post-tag"
            data-post-id="<?= $e($post['post_id']) ?>"
            data-tag="agent"
            data-applied-label="Marked agent"
            title="Mark this post as written by an AI agent. Readers who hide agent posts won't see it."
            aria-pressed="false"
          >Mark agent</button>
<?php endif; ?>
