<?php
/**
 * One more line under a board thread while the board's π is on (dialog_pi cycle): its tags, when it
 * was last active and its score. Only data the board row already has.
 *
 * @var array<string, mixed> $thread
 */
if (!\ForumRewrite\View\LayerSetting::active()) {
    return;
}
$moreTags = array_values(array_unique(array_filter(
    array_merge((array) ($thread['board_tags'] ?? []), (array) ($thread['thread_labels'] ?? [])),
    static fn ($tag): bool => is_string($tag) && $tag !== '' && !in_array($tag, ['general', 'identity'], true),
)));
?>
  <p class="meta thread-row__more layer-advanced"><?php foreach ($moreTags as $moreTag): ?><a href="/tags/<?= $e(rawurlencode($moreTag)) ?>">#<?= $e($moreTag) ?></a> <?php endforeach; ?><?= $moreTags !== [] ? '· ' : '' ?>last active <?= $shortDate((string) ($thread['last_activity_at'] ?? $thread['root_post_created_at'] ?? '')) ?> · score <?= (int) ($thread['score_total'] ?? 0) ?></p>
