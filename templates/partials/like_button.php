<?php
/**
 * A card's Like: a heart and the count of eligible likers, their names in the tooltip.
 * The word ("Like"/"Liked") stays for screen readers in data-reaction-label, which
 * thread_reactions.js updates; the heart fills from aria-pressed in CSS.
 *
 * @var string $likeAction 'apply-thread-tag' (root) or 'apply-post-tag' (reply)
 * @var string $likePostId the reply's post ID, for apply-post-tag
 * @var bool $likeApplied whether the viewer has liked it
 * @var list<array{username: string, profile_slug: ?string}> $likeActors eligible likers
 */
$likeActors = is_array($likeActors ?? null) ? $likeActors : [];
$likeCount = count($likeActors);
$likeNames = array_map(static fn (array $actor): string => (string) $actor['username'], $likeActors);
$likeApplied = (bool) ($likeApplied ?? false);
?>
<button
  type="button"
  class="thread-reaction-button reaction-like"
  data-action="<?= $e($likeAction) ?>"
<?php if (($likePostId ?? '') !== ''): ?>
  data-post-id="<?= $e($likePostId) ?>"
<?php endif; ?>
  data-tag="like"
  data-applied-label="Liked"
  aria-pressed="<?= $likeApplied ? 'true' : 'false' ?>"
<?php if ($likeNames !== []): ?>
  title="Liked by <?= $e(implode(', ', $likeNames)) ?>"
<?php endif; ?>
<?= $likeApplied ? '  disabled="disabled"' . "\n" : '' ?>><span class="reaction-like-icon" aria-hidden="true"></span><span class="visually-hidden" data-reaction-label><?= $likeApplied ? 'Liked' : 'Like' ?></span><span class="reaction-count" data-reaction-count<?= $likeCount === 0 ? ' hidden' : '' ?>><?= $likeCount ?></span></button>
