<?php
// Tools → Backlog → one item (/backlog/<ID>): the item file as a page. The section
// HTML comes from BacklogItemText, which escapes the file's text before linking it.
$item = $backlogItem;
?>
<section class="stack backlog-page backlog-item">
  <article class="card backlog-card">
    <h1 class="backlog-item__title"><?= $e($item['title']) ?></h1>
    <p class="backlog-row__meta meta">
      <span class="chip backlog-chip"><?= $e($item['workflow']) ?></span>
      <span class="backlog-row__id"><?= $e($item['id']) ?></span>
      <a href="<?= $e($item['text_href']) ?>">text</a>
<?php if ($item['github_href'] !== null): ?>
      <a href="<?= $e($item['github_href']) ?>">GitHub</a>
<?php endif; ?>
    </p>
<?php if ($item['claim_lines'] !== []): ?>
    <p class="backlog-row__claim meta"><span data-role="backlog-claim"><?= $e(implode(' · ', $item['claim_lines'])) ?></span><?php if ($item['release_post'] !== null): ?> <button type="submit" class="backlog-release requires-script" form="release-<?= $e($item['id']) ?>">Release</button><span data-role="backlog-claim-feedback" data-feedback-for="release-<?= $e($item['id']) ?>" role="status" aria-live="polite" hidden></span><?php endif; ?></p>
<?php endif; ?>
    <dl class="record-fields">
<?php foreach ($item['values'] as $value): ?>
      <dt><?= $e($value['label']) ?></dt><dd><?php if ($value['href'] !== null): ?><a href="<?= $e($value['href']) ?>"><?= $e($value['value']) ?></a><?php else: ?><?= $e($value['value']) ?><?php endif; ?></dd>
<?php endforeach; ?>
    </dl>
<?php foreach (['Request' => $item['request'], 'Done when' => $item['done_when']] as $heading => $html): ?>
<?php if ($html !== null): ?>
    <h2 class="backlog-item__heading"><?= $e($heading) ?></h2>
    <div class="backlog-item__text"><?= $html ?></div>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($item['sources'] !== []): ?>
    <h2 class="backlog-item__heading">Sources</h2>
    <ul class="backlog-item__sources">
<?php foreach ($item['sources'] as $source): ?>
      <li><?php if ($source['url'] !== null): ?><a href="<?= $e($source['url']) ?>"><?= $e($source['text']) ?></a><?php else: ?><?= $e($source['text']) ?><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($item['notes'] !== null): ?>
    <h2 class="backlog-item__heading">Notes</h2>
    <div class="backlog-item__text backlog-item__notes"><?= $item['notes'] ?></div>
<?php endif; ?>
<?php if ($item['start_href'] !== null): ?>
    <form class="backlog-start-bar" method="get" action="/backlog/start" data-backlog-item-start>
      <input type="hidden" name="items" value="<?= $e($item['id']) ?>">
      <button type="submit">Start</button>
    </form>
<?php endif; ?>
<?php if ($item['can_close']): ?>
    <form class="backlog-claim-form requires-script" method="post" action="/compose/reply" data-role="backlog-close-form" data-failure="Not closed." data-refresh=".backlog-item">
      <input type="hidden" name="thread_id" value="<?= $e($backlogClaimsThread) ?>">
      <input type="hidden" name="parent_id" value="<?= $e($backlogClaimsThread) ?>">
      <input type="hidden" name="board_tags" value="general">
      <input type="hidden" name="body" value="<?= $e(\ForumRewrite\Support\CloseDirective::body([$item['id']])) ?>">
      <button type="submit">Close</button>
      <span data-role="backlog-claim-feedback" role="status" aria-live="polite" hidden></span>
    </form>
<?php endif; ?>
<?= $item['release_post'] === null ? '' : $partial('partials/backlog_release.php', [
    'backlogClaimsThread' => $backlogClaimsThread,
    'releases' => [[$item['id'], $item['release_post']]],
    'refresh' => static fn (string $id): string => '.backlog-item .backlog-row__claim, #release-' . $id,
]) ?>
  </article>
</section>
<?php if ($item['start_href'] !== null && $backlogClaimsThread !== null): ?>
<script>
  // As Start on the list: tell the start page it was reached by pressing Start, so it claims the item.
  (function (form) {
    if (!form) return;
    form.addEventListener('submit', function () {
      try { sessionStorage.setItem('backlog-claim-intent', form.elements.items.value); } catch (error) {}
    });
  })(document.querySelector('[data-backlog-item-start]'));
</script>
<?php endif; ?>
