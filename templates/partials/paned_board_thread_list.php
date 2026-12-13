<?php
/**
 * @var array<int, array{id: string, title: string, author: string, date: string, replies: int, score: int, tags: list<string>}> $rows
 *      compact rows (ForteThreadList::rows); may be a window of the folder
 * @var string $selectedTag
 * @var string $selectedThreadId
 * @var string $sortColumn
 * @var string $sortDir
 * @var int $listSize rows in the current folder
 * @var int $windowStart the window's first row within the folder
 */
$selectedTag ??= '';
$selectedThreadId ??= '';
$sortColumn ??= '';
$sortDir ??= '';
$listSize ??= count($rows);
$windowStart ??= 0;
$ariaSort = static function (string $column) use ($sortColumn, $sortDir): string {
    if ($column !== $sortColumn) {
        return 'none';
    }

    return $sortDir === 'desc' ? 'descending' : 'ascending';
};
$tabStopAssigned = false;
// Rows, sort headers and the closing line are links, so the list works
// without scripts; paned_board_reader.js handles plain clicks in place.
$sortHeader = static function (string $column, string $label) use ($ariaSort, $selectedTag, $sortColumn, $sortDir, $selectedThreadId, $e): string {
    $href = \ForumRewrite\Http\ForteThreadList::sortHeaderUrl($column, $selectedTag, $sortColumn, $sortDir, $selectedThreadId);

    return '<span class="paned-list-' . $column . '-head" aria-sort="' . $ariaSort($column) . '"><a class="paned-sort-button" href="' . $e($href) . '" data-paned-sort-column="' . $column . '">' . $label . '</a></span>';
};
$tagPagePath = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $selectedTag) === 1 ? '/tags/' . $selectedTag . '/' : '/threads/';
?>
<div class="paned-list-pane" data-paned-board-list-pane>
  <div class="paned-list-head" data-paned-sort-head>
    <?= $sortHeader('subject', 'Subject') ?>

    <?= $sortHeader('from', 'From') ?>

    <?= $sortHeader('date', 'Date') ?>

    <?= $sortHeader('replies', 'Replies') ?>

    <?= $sortHeader('score', 'Score') ?>

  </div>
  <div class="paned-list-body" data-paned-board-list-body data-paned-list-size="<?= (int) $listSize ?>" data-paned-list-start="<?= (int) $windowStart ?>" role="listbox" aria-label="Threads">
<?php
// One line per row. The page carries at most ForteBoardController::WINDOW_ROWS
// rows of the current folder; the browser loads the whole list separately.
?>
<?php foreach ($rows as $rowIndex => $row): ?>
<?php
$isSelected = $selectedThreadId !== '' && $row['id'] === $selectedThreadId;
$isTabStop = $selectedThreadId !== '' ? $isSelected : !$tabStopAssigned;
$tabStopAssigned = $tabStopAssigned || $isTabStop;
?>
    <?= $partial('partials/forte_row.php', [
        'row' => $row,
        'href' => \ForumRewrite\Http\ForteThreadList::boardUrl($selectedTag, $sortColumn, $sortDir, $row['id']),
        'tagList' => implode(',', $row['tags']),
        'selected' => $isSelected,
        'tabStop' => $isTabStop,
        'position' => $windowStart + $rowIndex + 1,
        'setSize' => $listSize,
    ]) ?>

<?php endforeach; ?>
  </div>
<?php if ($listSize > count($rows)): ?>
  <p class="paned-list-more" data-paned-list-more>Showing <?= number_format($windowStart + 1) ?>–<?= number_format($windowStart + count($rows)) ?> of <?= number_format($listSize) ?> · <a href="<?= $e($tagPagePath) ?>"><?= $selectedTag === '' ? 'All threads' : 'All #' . $e($selectedTag) . ' threads' ?></a></p>
<?php endif; ?>
</div>
