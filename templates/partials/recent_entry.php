<?php /* Generated from templates/definitions/recent_entry.html by ./v3 render-definitions. Edit the definition, not this file. */ use ForumRewrite\View\RenderDefinitions\Runtime as RD; ?>
<?php $isReply = ($item['is_reply'] ?? null); ?>
<?php $continues = ($item['continues_thread'] ?? null); ?>
<?php $threadHref = ($item['thread_href'] ?? null); ?>
<?php $thumbnail = ($item['thumbnail'] ?? null); ?>
<?php $showExcerpt = ((!RD::truthy($isReply) && (($item['excerpt'] ?? null) !== '')) && (($item['excerpt'] ?? null) !== ($item['context_title'] ?? null))); ?>
<article id="post-<?= $e(($item['post_id'] ?? null)) ?>" class="thread-row recent-entry<?php if (($thumbnail !== null)): ?> thread-row--thumb<?php endif; ?>" data-post-id="<?= $e(($item['post_id'] ?? null)) ?>" data-heat="<?= $heat(($item['created_at'] ?? null)) ?>" data-kind="<?php if (RD::truthy($isReply)): ?>reply<?php else: ?>thread<?php endif; ?>"<?php if (RD::truthy($continues)): ?> data-continues<?php endif; ?>>
<?php if (($thumbnail !== null)): ?>
  <?= $partial('partials/row_thumbnail.php', ['thumbnail' => $thumbnail, 'href' => ($item['href'] ?? null)]) ?>
<?php endif; ?>
<?php if (RD::truthy($isReply)): ?>
  <p class="meta thread-row__meta recent-entry__context"><?= $authorWithoutChip(($item ?? null)) ?> replied<?php if (($threadHref === null)): ?> in <?= $e(($item['context_title'] ?? null)) ?><?php elseif (!RD::truthy($continues)): ?> in <a class="recent-entry__thread" href="<?= $e($threadHref) ?>"><?= $e(($item['context_title'] ?? null)) ?></a><?php endif; ?> · <?= $rowMeta(($item ?? null), 'created_at', false) ?></p>
  <p class="recent-entry__text"><a href="<?= $e(($item['href'] ?? null)) ?>"><?php if ((RD::s(($item['excerpt'] ?? null)) !== '')): ?><?= $e(($item['excerpt'] ?? null)) ?><?php else: ?>Post<?php endif; ?></a></p>
<?php else: ?>
  <p class="meta thread-row__meta recent-entry__context"><?= $authorWithoutChip(($item ?? null)) ?> started a thread · <?= $rowMeta(($item ?? null), 'created_at', false) ?></p>
  <h3 class="thread-row__title"><a href="<?= $e(($item['href'] ?? null)) ?>"><?= $e(($item['context_title'] ?? null)) ?></a></h3>
<?php if (RD::truthy($showExcerpt)): ?>
  <p class="thread-row__excerpt"><?= $e(($item['excerpt'] ?? null)) ?></p>
<?php endif; ?>
<?php endif; ?>
</article>
