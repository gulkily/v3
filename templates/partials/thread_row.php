<?php /* Generated from templates/definitions/thread_row.html by ./v3 render-definitions. Edit the definition, not this file. */ use ForumRewrite\View\RenderDefinitions\Runtime as RD; ?>
<?php $subject = RD::piece('title', $threadTitle(($thread ?? null))); ?>
<?php $replyCount = ((int) ($thread['reply_count'] ?? null)); ?>
<?php $excerpt = RD::piece('excerpt', RD::rowExcerpt(($thread ?? null), ($rowPlayer ?? null), ($rowPlayerLink ?? null))); ?>
<?php $showExcerpt = ((($excerpt !== '') && ($excerpt !== trim(RD::s($subject)))) && (($thread['retracted_at'] ?? null) === null)); ?>
<?php $thumbnail = ($thread['thumbnail'] ?? null); ?>
<article id="post-<?= $e(($thread['root_post_id'] ?? null)) ?>" class="thread-row<?php if (($thumbnail !== null)): ?> thread-row--thumb<?php endif; ?>" data-heat="<?= $heat(($thread['last_activity_at'] ?? null), $replyCount) ?>">
<?php if (($thumbnail !== null)): ?>
  <?= $partial('partials/row_thumbnail.php', ['thumbnail' => $thumbnail, 'href' => (RD::s('/threads/') . RD::s(($thread['root_post_id'] ?? null)))]) ?>
<?php endif; ?>
  <h3 class="thread-row__title"><a href="/threads/<?= $e(($thread['root_post_id'] ?? null)) ?>"><?= $e($subject) ?></a></h3>
<?php $pledgeCampaign = ($thread['pledge_campaign'] ?? null); ?>
<?php if (RD::truthy(is_array($pledgeCampaign))): ?>
<?php $statusLabel = RD::pledgeStatusLabel(($pledgeCampaign['status'] ?? null)); ?>
  <p class="meta thread-row__pledge" data-pledge-row data-pledge-status="<?= $e(RD::s(($pledgeCampaign['status'] ?? null))) ?>"><strong><?= $e(($pledgeCampaign['pledged'] ?? null)) ?></strong> / <?= $e(($pledgeCampaign['goal'] ?? null)) ?><?php if ((($pledgeCampaign['unit'] ?? null) !== '')): ?> <?= $e(($pledgeCampaign['unit'] ?? null)) ?><?php endif; ?><?php if (($statusLabel !== '')): ?> <span class="pledge-status"><?= $e($statusLabel) ?></span><?php endif; ?></p>
<?php endif; ?>
<?php if (!RD::truthy(($rowBare ?? null))): ?>
  <p class="thread-row__count"><?php if (($replyCount > 0)): ?><span class="thread-row__count-number"><?= $replyCount ?></span> <span class="thread-row__count-label"><?php if (($replyCount === 1)): ?>reply<?php else: ?>replies<?php endif; ?></span><?php endif; ?></p>
<?php endif; ?>
<?php if (RD::truthy($showExcerpt)): ?>
  <p class="thread-row__excerpt"><?= $e($excerpt) ?></p>
<?php endif; ?>
  <p class="meta thread-row__meta"><?= $rowMeta(($thread ?? null), 'root_post_created_at', !RD::truthy(($rowBare ?? null))) ?></p>
<?php if (RD::truthy(($rowMoreLine ?? null))): ?>
<?= $partial('partials/thread_more_line.php', ['thread' => ($thread ?? null)]) ?>
<?php endif; ?>
<?php if ((($rowAdvancedSource ?? null) !== null)): ?>
  <p class="meta music-source layer-advanced"><?= $e(RD::s(($thread['author_label'] ?? null))) ?><?php if ((($rowAdvancedSource ?? null) !== '')): ?> · <a href="<?= $e(($rowAdvancedSource ?? null)) ?>" rel="noopener noreferrer"><?= $e(($rowAdvancedSource ?? null)) ?></a><?php endif; ?></p>
<?php endif; ?>
<?php if ((RD::s(($rowPlayer ?? null)) !== '')): ?>
  <div class="thread-row__player"><?= ($rowPlayer ?? null) ?><?= RD::piece('warm_beacon', $partial('partials/' . 'media_embed_warm_beacon' . '.php', ['thread' => ($thread ?? null), 'beaconBody' => RD::s(($thread['body_preview'] ?? null))])) ?></div>
<?php endif; ?>
<?php if ((RD::s(($rowAction ?? null)) !== '')): ?>
  <div class="thread-row__action"><?= ($rowAction ?? null) ?></div>
<?php endif; ?>
<?= $partial('partials/event_block.php') ?>
</article>
