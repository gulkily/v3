<?php
/**
 * One contribution on Recent (and Unread), in the board's thread-row shape. A
 * line says who did what where; under it a reply shows its own text, and a new
 * thread its title and the start of its body. A reply that follows another post
 * of the same thread leaves the thread's name to the row above.
 *
 * @var array<string, mixed> $item
 */
$isReply = (bool) $item['is_reply'];
$continues = (bool) ($item['continues_thread'] ?? false);
$text = $isReply ? (string) $item['excerpt'] : '';
$showExcerpt = !$isReply && $item['excerpt'] !== '' && $item['excerpt'] !== $item['context_title'];
$threadHref = $item['thread_href'] ?? null;
?>
<?php $thumbnail = $item['thumbnail'] ?? null; ?>
<article id="post-<?= $e($item['post_id']) ?>" class="thread-row recent-entry<?= $thumbnail !== null ? ' thread-row--thumb' : '' ?>" data-post-id="<?= $e($item['post_id']) ?>" data-heat="<?= $heat($item['created_at'] ?? null) ?>" data-kind="<?= $isReply ? 'reply' : 'thread' ?>"<?= $continues ? ' data-continues' : '' ?>>
<?php if ($thumbnail !== null): ?>
  <?= $partial('partials/row_thumbnail.php', ['thumbnail' => $thumbnail, 'href' => $item['href']]) ?>
<?php endif; ?>
<?php if ($isReply): ?>
  <p class="meta thread-row__meta recent-entry__context"><?= $authorWithoutChip($item) ?> replied<?php if ($threadHref === null): ?> in <?= $e($item['context_title']) ?><?php elseif (!$continues): ?> in <a class="recent-entry__thread" href="<?= $e($threadHref) ?>"><?= $e($item['context_title']) ?></a><?php endif; ?> · <?= $rowMeta($item, 'created_at', false) ?></p>
  <p class="recent-entry__text"><a href="<?= $e($item['href']) ?>"><?= $e($text !== '' ? $text : 'Post') ?></a></p>
<?php else: ?>
  <p class="meta thread-row__meta recent-entry__context"><?= $authorWithoutChip($item) ?> started a thread · <?= $rowMeta($item, 'created_at', false) ?></p>
  <h3 class="thread-row__title"><a href="<?= $e($item['href']) ?>"><?= $e($item['context_title']) ?></a></h3>
<?php if ($showExcerpt): ?>
  <p class="thread-row__excerpt"><?= $e($item['excerpt']) ?></p>
<?php endif; ?>
<?php endif; ?>
</article>
