<?php if (!empty($queryCompact)): ?>
<?php
// The icon stays on the line with the query's last word, so it never wraps alone.
$queryLastSpace = strrpos($querySql, ' ');
$queryHead = $queryLastSpace === false ? '' : substr($querySql, 0, $queryLastSpace + 1);
$queryTail = $queryLastSpace === false ? $querySql : substr($querySql, $queryLastSpace + 1);
?>
<div class="codebase-source"><?php if ($queryHead !== ''): ?><code><?= $e($queryHead) ?></code><?php endif; ?><span class="codebase-query-tail"><code><?= $e($queryTail) ?></code><button type="button" class="codebase-query-action" title="<?= $e('View query: ' . $queryLabel) ?>" aria-label="<?= $e('View query: ' . $queryLabel) ?>" data-view-query data-query-key="<?= $e($queryKey) ?>" data-query-label="<?= $e($queryLabel) ?>" data-query-sql="<?= $e($querySql) ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button></span></div>
<?php else: ?>
<button type="button" data-view-query data-query-key="<?= $e($queryKey) ?>" data-query-label="<?= $e($queryLabel) ?>" data-query-sql="<?= $e($querySql) ?>">View query<span class="meta">: <?= $e($queryLabel) ?></span></button>
<?php endif; ?>
