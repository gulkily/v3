<?php
/**
 * @var array<int, array{tag: string, count: int, threads: array}> $tagGroups
 * @var int $totalThreadCount
 * @var string $selectedTag
 * @var string $sortColumn
 * @var string $sortDir
 */
$selectedTag ??= '';
$sortColumn ??= '';
$sortDir ??= '';
// Folders are links so they work without scripts; paned_board_reader.js
// handles plain clicks in place.
$folderUrl = static fn (string $tag): string => \ForumRewrite\Http\ForteThreadList::boardUrl($tag, $sortColumn, $sortDir);
?>
<div class="paned-folder-tree" data-paned-folder-tree role="listbox" aria-label="Tags">
  <a
    class="paned-folder-item<?= $selectedTag === '' ? ' paned-folder-item--selected' : '' ?>"
    href="<?= $e($folderUrl('')) ?>"
    data-paned-folder=""
    role="option"
    aria-selected="<?= $selectedTag === '' ? 'true' : 'false' ?>"
    tabindex="<?= $selectedTag === '' ? '0' : '-1' ?>"
  >
    <span>All Threads</span><span class="paned-folder-count"><?= (int) $totalThreadCount ?></span>
  </a>
<?php foreach ($tagGroups as $group): ?>
  <a
    class="paned-folder-item<?= $selectedTag === $group['tag'] ? ' paned-folder-item--selected' : '' ?>"
    href="<?= $e($folderUrl($group['tag'])) ?>"
    data-paned-folder="<?= $e($group['tag']) ?>"
    role="option"
    aria-selected="<?= $selectedTag === $group['tag'] ? 'true' : 'false' ?>"
    tabindex="<?= $selectedTag === $group['tag'] ? '0' : '-1' ?>"
  >
    <span>#<?= $e($group['tag']) ?></span><span class="paned-folder-count"><?= (int) $group['count'] ?></span>
  </a>
<?php endforeach; ?>
</div>
