<?php
// Tools → Backlog → Board: the feedback items as cards, one column per workflow. No script.
?>
<section class="stack backlog-page backlog-board-page">
  <h1 class="visually-hidden">Backlog board</h1>
<?php if ($backlogUnknownWords !== []): ?>
  <p class="feedback" role="status">Not understood, so the default is shown: <?= $e(implode(', ', $backlogUnknownWords)) ?></p>
<?php endif; ?>
  <article class="card backlog-card">
    <?= $partial('partials/backlog_views.php', ['current' => '/backlog/board']) ?>
    <div class="backlog-controls">
      <?= $partial('partials/backlog_links.php', ['label' => 'Sort by', 'options' => $backlogSortOptions]) ?>
      <?= $partial('partials/backlog_links.php', ['label' => 'Kind', 'options' => $backlogKindOptions]) ?>
    </div>
    <p class="meta backlog-count">version <code><?= $e($backlogVersion) ?></code></p>
  </article>
  <div class="backlog-board"><div class="backlog-board__columns">
<?php foreach ($boardColumns as $column): ?>
    <section class="backlog-board__column" data-column="<?= $e($column['key']) ?>" aria-labelledby="column-<?= $e($column['key']) ?>">
      <h2 class="backlog-board__heading" id="column-<?= $e($column['key']) ?>"><?= $e($column['label']) ?> <span class="meta" data-column-count><?= (int) $column['count'] ?></span></h2>
<?php if ($column['cards'] !== []): ?>
      <ul class="backlog-board__cards">
<?php foreach ($column['cards'] as $card): ?>
        <li class="card backlog-board__card">
          <a class="backlog-row__title" href="<?= $e($card['href']) ?>"><?= $e($card['title']) ?></a>
          <span class="backlog-board__meta meta"><?= $e($card['kind']) ?><?= $card['effort'] !== null ? ' · <span>effort ' . $e($card['effort']) . '</span>' : '' ?><?= $card['impact'] !== null ? ' · <span>impact ' . $e($card['impact']) . '</span>' : '' ?></span>
<?php if ($card['claim_lines'] !== []): ?>
          <span class="backlog-row__claim meta"><?= $e(implode(' · ', $card['claim_lines'])) ?></span>
<?php endif; ?>
        </li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
<?php if ($column['more'] > 0): ?>
      <p class="meta backlog-board__more"><?php if ($column['more_href'] !== null): ?><a href="<?= $e($column['more_href']) ?>"><?= (int) $column['more'] ?> more</a><?php else: ?><?= (int) $column['more'] ?> more<?php endif; ?></p>
<?php endif; ?>
    </section>
<?php endforeach; ?>
  </div></div>
</section>
