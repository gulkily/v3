<?php
/**
 * Every viewer's items in a card's "…" menu (partials/retract_post_control.php): Reply and Flag.
 *
 * @var string $menuReplyHref the reply form for this post
 * @var bool $menuReplyInline the root's Reply jumps to the page's inline composer
 * @var bool $menuFlagApplied whether the viewer has flagged it
 * @var bool $menuCanFlag false for a retracted post
 */
$menuFlagApplied = (bool) ($menuFlagApplied ?? false);
?>
          <a class="post-menu-item<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>" href="<?= $e($menuReplyHref) ?>"<?= ($menuReplyInline ?? false) ? ' data-inline-reply-link' : '' ?>>Reply</a>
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
