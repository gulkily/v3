<?php
$subject = $threadTitle($thread);
$showPinnedMarker ??= false;
$showLabels ??= false;
// A site's boardFullText setting: the whole first post, rendered as on the thread page.
$fullText = ($fullText ?? false) && isset($thread['root_post_body']);
$isPinned = $showPinnedMarker && in_array('pinned', $thread['thread_labels'] ?? [], true);
$previewDuplicatesTitle = trim((string) $thread['body_preview']) === trim($subject)
    && !$hasMediaEmbed($thread['body_preview']);
$bareMediaEmbedWarmBeacon = $partial('partials/media_embed_warm_beacon.php', ['thread' => $thread, 'beaconBody' => (string) ($thread['body_preview'] ?? $thread['body'] ?? '')]);
?>
<article id="post-<?= $e($thread['root_post_id']) ?>" class="card thread-card" data-heat="<?= $heat($thread['last_activity_at'] ?? null, (int) ($thread['reply_count'] ?? 0)) ?>">
  <h2><a href="/threads/<?= $e($thread['root_post_id']) ?>"><?= $e($subject) ?></a><?php if ($isPinned): ?> <span class="pinned-thread-marker">Pinned</span><?php endif; ?></h2>
<?= $bareMediaEmbedWarmBeacon ?>
  <p class="meta"><?= $contentMeta($thread, 'root_post_created_at', '') ?></p>
<?= $partial('partials/event_block.php') ?>
<?php if ($showLabels && ($thread['thread_labels'] ?? []) !== []): ?>
  <p class="meta">Labels: <?= $renderLabels($thread['thread_labels']) ?></p>
<?php endif; ?>
<?php if ($fullText && ($thread['retracted_at'] ?? null) === null): ?>
  <div class="body thread-card__body<?= $isMarkdownPost($thread, 'root_post_body_format') ? ' post-markdown' : '' ?>"><?= $renderPostBody($thread, (string) $thread['root_post_body'], 'root_post_body_format') ?></div>
<?php elseif (!$previewDuplicatesTitle && ($thread['retracted_at'] ?? null) === null): ?>
<?php if ($hasMediaEmbed($thread['body_preview'])): ?>
  <div class="thread-card__preview"><?= $br($plainText($thread, (string) $thread['body_preview'])) ?></div>
<?php else: ?>
  <p class="thread-card__preview"><?= $br($plainText($thread, (string) $thread['body_preview'])) ?></p>
<?php endif; ?>
<?php endif; ?>
<?php if ((int) $thread['reply_count'] > 0): ?>
  <p class="meta"><?= (int) $thread['reply_count'] ?> <?= (int) $thread['reply_count'] === 1 ? 'reply' : 'replies' ?></p>
<?php endif; ?>
<?php if ($rowMoreLine ?? false): ?>
<?= $partial('partials/thread_more_line.php', ['thread' => $thread]) ?>
<?php endif; ?>
</article>
