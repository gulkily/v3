<?php
// Tools → Backlog → Plans: Railspike cycles with no Step 4 summary or one-shot
// record (./v3 plans open), grouped by their Status: line. No script.
$planRows = static function (array $rows) use ($e): string {
    $html = '<ul class="backlog-list">';
    foreach ($rows as $row) {
        $name = $row['href'] !== null
            ? '<a class="backlog-row__title" href="' . $e($row['href']) . '">' . $e($row['cycle']) . '</a>'
            : '<span class="backlog-row__title">' . $e($row['cycle']) . '</span>';
        $html .= '<li class="backlog-row">' . $name
            . '<span class="backlog-row__meta meta"><span class="chip backlog-chip">Step ' . (int) $row['step'] . '</span>'
            . '<span>' . $e($row['updated'] !== '' ? $row['updated'] : '—') . '</span>'
            . ($row['view_href'] !== null ? '<a href="' . $e($row['view_href']) . '">View</a>' : '')
            . '</span>'
            . ($row['status'] !== '' ? '<span class="backlog-plan__status meta">' . $e($row['status']) . '</span>' : '')
            . '</li>';
    }
    return $html . '</ul>';
};
?>
<section class="stack backlog-page">
  <h1 class="visually-hidden">Plans in progress</h1>
  <article class="card backlog-card">
    <nav class="board-filter backlog-filter" aria-label="Backlog view"><a class="nav-link" href="/backlog">Items</a><a class="nav-link is-active" href="/backlog/plans" aria-current="true">Plans</a></nav>
    <p class="meta backlog-count">Oldest first · version <code><?= $e($backlogVersion) ?></code> · <a href="/backlog/plans.txt">text</a></p>
  </article>
<?php if ($planGroups === []): ?>
  <article class="card backlog-card"><p class="meta">Nothing in progress.</p></article>
<?php endif; ?>
<?php foreach ($planGroups as $group): ?>
<?php if ($group['state'] === \ForumRewrite\Plans\OpenCycles::PARKED): ?>
  <details class="card backlog-card backlog-plans-parked">
    <summary><?= $e($group['title']) ?> (<?= count($group['rows']) ?>)</summary>
    <?= $planRows($group['rows']) ?>
  </details>
<?php else: ?>
  <article class="card backlog-card">
    <h2 class="backlog-plans__heading"><?= $e($group['title']) ?> (<?= count($group['rows']) ?>)</h2>
    <?= $planRows($group['rows']) ?>
  </article>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($planCanEdit): ?>
  <article class="card backlog-card">
    <h2 class="backlog-plans__heading">Closing a plan</h2>
    <p class="meta backlog-plans__help">When a plan is done or replaced, open it on GitHub (its name links there), edit it with the pencil, and add <code>closed: &lt;reason&gt;</code> to its <code>Status:</code> line. If it has none, add <code>Status: closed: &lt;reason&gt;</code> under the title. It leaves this list after the next deploy.</p>
  </article>
<?php endif; ?>
</section>
