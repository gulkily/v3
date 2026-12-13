<?php
/**
 * @var array<int, array<string, mixed>> $threads
 * @var string $selectedTag
 * @var string $selectedThreadId
 * @var string $sortColumn
 * @var string $sortDir
 * @var int $listSize rows in the current folder; $threads may be a window of them
 * @var int $windowStart the window's first row within the folder
 */
$selectedTag ??= '';
$selectedThreadId ??= '';
$sortColumn ??= '';
$sortDir ??= '';
$listSize ??= count($threads);
$windowStart ??= 0;
$ariaSort = static function (string $column) use ($sortColumn, $sortDir): string {
    if ($column !== $sortColumn) {
        return 'none';
    }

    return $sortDir === 'desc' ? 'descending' : 'ascending';
};
$threadTags = static function (array $thread): array {
    $tags = [];
    foreach (['board_tags', 'thread_labels'] as $field) {
        $values = $thread[$field] ?? [];
        if (!is_array($values)) {
            continue;
        }

        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                $tag = strtolower($value);
                if (!in_array($tag, $tags, true)) {
                    $tags[] = $tag;
                }
            }
        }
    }

    return $tags;
};
$authorText = static function (array $thread): string {
    $label = trim((string) ($thread['author_label'] ?? ''));

    return $label === '' ? 'guest' : $label;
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
<?php foreach ($threads as $thread): ?>
<?php
$tags = $threadTags($thread);
$visible = $selectedTag === '' || in_array($selectedTag, $tags, true);
$isSelected = $selectedThreadId !== '' && (string) $thread['root_post_id'] === $selectedThreadId;
$isTabStop = $selectedThreadId !== '' ? $isSelected : ($visible && !$tabStopAssigned);
if ($isTabStop) {
    $tabStopAssigned = true;
}
?>
    <a class="paned-list-row<?= $isSelected ? ' paned-list-row--selected' : '' ?>" href="<?= $e(\ForumRewrite\Http\ForteThreadList::boardUrl($selectedTag, $sortColumn, $sortDir, (string) $thread['root_post_id'])) ?>" data-paned-thread-id="<?= $e($thread['root_post_id']) ?>" data-paned-thread-tags="<?= $e(implode(',', $tags)) ?>" role="option" aria-selected="<?= $isSelected ? 'true' : 'false' ?>" tabindex="<?= $isTabStop ? '0' : '-1' ?>"<?= $visible ? '' : ' hidden' ?>><span class="paned-list-subject"><?= $e($threadTitle($thread)) ?></span><span class="paned-list-from"><?= $e($authorText($thread)) ?></span><span class="paned-list-date"><?= $relativeTimestamp((string) ($thread['root_post_created_at'] ?? '')) ?></span><span class="paned-list-replies"><?= (int) $thread['reply_count'] ?></span><span class="paned-list-score"><?= (int) ($thread['score_total'] ?? 0) ?></span></a>
<?php endforeach; ?>
  </div>
<?php if ($listSize > count($threads)): ?>
  <p class="paned-list-more" data-paned-list-more>Showing <?= number_format($windowStart + 1) ?>–<?= number_format($windowStart + count($threads)) ?> of <?= number_format($listSize) ?> · <a href="<?= $e($tagPagePath) ?>"><?= $selectedTag === '' ? 'All threads' : 'All #' . $e($selectedTag) . ' threads' ?></a></p>
<?php endif; ?>
</div>
