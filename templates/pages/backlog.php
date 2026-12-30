<?php
// Tools → Backlog. Sort and filter are plain links with readable words; the page
// needs no script.
?>
<section class="stack backlog-page">
  <h1 class="visually-hidden">Backlog</h1>
<?php if ($backlogUnknownWords !== []): ?>
  <p class="feedback" role="status">Not understood, so the default is shown: <?= $e(implode(', ', $backlogUnknownWords)) ?></p>
<?php endif; ?>
  <article class="card backlog-card">
  <?= $partial('partials/backlog_views.php', ['current' => '/backlog']) ?>
  <form class="board-toolbar backlog-search" action="/backlog" method="get" role="search">
<?php foreach ($backlogSearchKeep as $name => $value): ?>
    <input type="hidden" name="<?= $e($name) ?>" value="<?= $e($value) ?>">
<?php endforeach; ?>
    <input type="search" class="board-toolbar__search" name="q" value="<?= $e($backlogSearch) ?>" placeholder="Search" aria-label="Search the backlog" autocomplete="off" spellcheck="false">
    <button type="submit">Search</button>
  </form>
  <div class="backlog-controls">
    <?= $partial('partials/backlog_links.php', ['label' => 'Sort by', 'options' => $backlogSortOptions]) ?>
    <?= $partial('partials/backlog_links.php', ['label' => 'Show', 'options' => $backlogShowOptions]) ?>
    <?= $partial('partials/backlog_links.php', ['label' => 'Kind', 'options' => $backlogKindOptions]) ?>
  </div>
  <p class="meta backlog-count"><?= count($backlogItems) ?> of <?= (int) $backlogOpenCount ?> open · version <code><?= $e($backlogVersion) ?></code> · <a href="<?= $e($backlogTextHref) ?>">text</a></p>
<?php if ($backlogItems === []): ?>
    <p class="meta">Nothing here.</p>
<?php else: ?>
    <form class="backlog-form" method="get" action="/backlog/start" data-backlog-form>
    <ul class="backlog-list">
<?php foreach ($backlogItems as $item): ?>
      <li class="backlog-row" data-workflow="<?= $e($item['workflow']) ?>"<?= $backlogClaimsThread !== null ? ' data-backlog-row="' . $e($item['id']) . '"' : '' ?>>
        <input class="backlog-row__pick" type="checkbox" name="items[]" value="<?= $e($item['id']) ?>" id="pick-<?= $e($item['id']) ?>">
        <label class="backlog-row__title" for="pick-<?= $e($item['id']) ?>"><?= $e($item['title']) ?></label>
        <span class="backlog-row__meta meta">
          <span class="chip backlog-chip"><?= $e($item['workflow']) ?></span>
          <span><?= $e($item['kind']) ?></span>
<?php if ($item['href'] !== null): ?>
          <a class="backlog-row__id" href="<?= $e($item['href']) ?>"><?= $e($item['id']) ?></a>
<?php else: ?>
          <span class="backlog-row__id"><?= $e($item['id']) ?></span>
<?php endif; ?>
          <span class="backlog-row__numbers">effort <?= $e($item['effort'] ?? '—') ?> · impact <?= $e($item['impact'] ?? '—') ?></span>
        </span>
<?php if ($item['claim_lines'] !== []): ?>
        <span class="backlog-row__claim meta"><span data-role="backlog-claim"><?= $e(implode(' · ', $item['claim_lines'])) ?></span><?php if ($item['release_post'] !== null): ?> <button type="submit" class="backlog-release requires-script" form="release-<?= $e($item['id']) ?>">Release</button><span data-role="backlog-claim-feedback" data-feedback-for="release-<?= $e($item['id']) ?>" role="status" aria-live="polite" hidden></span><?php endif; ?></span>
<?php endif; ?>
      </li>
<?php endforeach; ?>
    </ul>
    <div class="backlog-start-bar">
      <span class="meta" data-backlog-count hidden></span>
      <button type="submit">Start</button>
    </div>
    </form>
<?= $backlogClaimsThread === null ? '' : $partial('partials/backlog_release.php', [
    'backlogClaimsThread' => $backlogClaimsThread,
    'releases' => array_values(array_filter(array_map(static fn (array $item): ?array => $item['release_post'] === null ? null : [$item['id'], $item['release_post']], $backlogItems))),
    'refresh' => static fn (string $id): string => '[data-backlog-row="' . $id . '"], #release-' . $id,
]) ?>
<?php endif; ?>
  </article>
</section>
<script>
  // Shows how many items are ticked and sends the tidy address (?items=A,B).
  // Without this script the form still works: the server redirects to that address.
  (function (form) {
    if (!form) return;
    var count = form.querySelector('[data-backlog-count]');
    var picked = function () {
      return Array.prototype.map.call(form.querySelectorAll('input[name="items[]"]:checked'), function (box) { return box.value; });
    };
    var show = function () {
      var n = picked().length;
      count.hidden = n === 0;
      count.textContent = n + ' selected';
    };
    form.addEventListener('change', show);
    window.addEventListener('pageshow', show);
    form.addEventListener('submit', function (event) {
      var ids = picked();
      if (ids.length === 0) return;
      event.preventDefault();
<?php if ($backlogClaimsThread !== null): ?>
      // Tell the start page it was reached by pressing Start, so it claims these items.
      try { sessionStorage.setItem('backlog-claim-intent', ids.join(',')); } catch (error) {}
<?php endif; ?>
      location.href = form.getAttribute('action') + '?items=' + ids.join(',');
    });
    show();
  })(document.querySelector('[data-backlog-form]'));
</script>
