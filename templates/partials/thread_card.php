<?php /* Generated from templates/definitions/thread_card.html by ./v3 render-definitions. Edit the definition, not this file. */ use ForumRewrite\View\RenderDefinitions\Runtime as RD; ?>
<?php $subject = RD::piece('title', $threadTitle(($thread ?? null))); ?>
<?php $showFullText = (RD::truthy(($fullText ?? null)) && (($thread['root_post_body'] ?? null) !== null)); ?>
<?php $isPinned = (RD::truthy(($showPinnedMarker ?? null)) && RD::truthy(RD::contains(($thread['thread_labels'] ?? null), 'pinned'))); ?>
<?php $previewHasEmbed = RD::piece('preview_has_embed', $hasMediaEmbed(($thread['body_preview'] ?? null))); ?>
<?php $previewDuplicatesTitle = ((trim(RD::s(($thread['body_preview'] ?? null))) === trim(RD::s($subject))) && !RD::truthy($previewHasEmbed)); ?>
<article id="post-<?= $e(($thread['root_post_id'] ?? null)) ?>" class="card thread-card" data-heat="<?= $heat(($thread['last_activity_at'] ?? null), ((int) ($thread['reply_count'] ?? null))) ?>">
  <h2><a href="/threads/<?= $e(($thread['root_post_id'] ?? null)) ?>"><?= $e($subject) ?></a><?php if (RD::truthy($isPinned)): ?> <span class="pinned-thread-marker">Pinned</span><?php endif; ?></h2>
<?= RD::piece('warm_beacon', $partial('partials/' . 'media_embed_warm_beacon' . '.php', ['thread' => ($thread ?? null), 'beaconBody' => RD::s((($thread['body_preview'] ?? null) ?? ($thread['body'] ?? null)))])) ?>
  <p class="meta"><?= $contentMeta(($thread ?? null), 'root_post_created_at', '') ?></p>
<?= $partial('partials/event_block.php') ?>
<?php if ((RD::truthy(($showLabels ?? null)) && RD::truthy(($thread['thread_labels'] ?? null)))): ?>
  <p class="meta">Labels: <?= $renderLabels(($thread['thread_labels'] ?? null)) ?></p>
<?php endif; ?>
<?php if ((RD::truthy($showFullText) && (($thread['retracted_at'] ?? null) === null))): ?>
  <div class="body thread-card__body<?php if (RD::truthy(RD::piece('full_text_markdown', $isMarkdownPost(($thread ?? null), 'root_post_body_format')))): ?> post-markdown<?php endif; ?>"><?= RD::piece('full_text', $renderPostBody(($thread ?? null), RD::s(($thread['root_post_body'] ?? null)), 'root_post_body_format')) ?></div>
<?php elseif ((!RD::truthy($previewDuplicatesTitle) && (($thread['retracted_at'] ?? null) === null))): ?>
<?php if (RD::truthy($previewHasEmbed)): ?>
  <div class="thread-card__preview"><?= RD::piece('preview', $br($plainText(($thread ?? null), RD::s(($thread['body_preview'] ?? null))))) ?></div>
<?php else: ?>
  <p class="thread-card__preview"><?= RD::piece('preview', $br($plainText(($thread ?? null), RD::s(($thread['body_preview'] ?? null))))) ?></p>
<?php endif; ?>
<?php endif; ?>
<?php if ((((int) ($thread['reply_count'] ?? null)) > 0)): ?>
  <p class="meta"><?= ((int) ($thread['reply_count'] ?? null)) ?> <?php if ((((int) ($thread['reply_count'] ?? null)) === 1)): ?>reply<?php else: ?>replies<?php endif; ?></p>
<?php endif; ?>
<?php if (RD::truthy(($rowMoreLine ?? null))): ?>
<?= $partial('partials/thread_more_line.php', ['thread' => ($thread ?? null)]) ?>
<?php endif; ?>
</article>
