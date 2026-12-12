<?php
// The board's filter, sort ▾ and Tags controls, shared by the list board and /tags/.
// The list board supplies tag options. On /tags/, Tags is the current page.
// $gettingStarted adds a Getting started link (a board that fell back to All on a new instance).
// $feedPath adds the board's feed link (the list board; not /tags/).
$tagsCurrent = (bool) ($tagsCurrent ?? false);
$isCurrent = static fn (array $option): bool => !$tagsCurrent && $option['is_active'];
?>
<div class="board-toolbar<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
  <nav class="board-filter" aria-label="Show">
<?php foreach ($viewOptions as $option): ?>
    <a class="nav-link<?= $isCurrent($option) ? ' is-active' : '' ?>" href="<?= $e($option['href']) ?>" data-nav-key="<?= $e($option['key']) ?>"<?= $isCurrent($option) ? ' aria-current="page"' : '' ?>><?php if ($option['key'] === 'liked'): ?><span class="like-mark" aria-hidden="true"></span><?php endif; ?><?= $e($option['label']) ?></a>
<?php endforeach; ?>
<?php if (isset($tagOptions)): ?>
<?= $indent($partial('partials/board_sort.php', [
    'sortOptions' => $tagOptions,
    'sortLabel' => $tag === '' ? 'Tags' : 'Tags #' . $tag,
    'isTagMenu' => true,
    'activeTag' => $tag,
]), 2) ?>
<?php endif; ?>
  </nav>
<?= $indent($partial('partials/board_sort.php', [
    'sortOptions' => array_map(static fn (array $option): array => ['is_active' => $isCurrent($option)] + $option, $sortOptions),
    'sortLabel' => $sortLabel,
]), 1) ?>
<?php if (!empty($gettingStarted)): ?>
  <a class="nav-link" href="/start/">Getting started</a>
<?php endif; ?>
<?php if (($feedPath ?? null) !== null): ?>
  <a class="nav-link board-feed-link" href="<?= $e($feedPath) ?>">RSS</a>
<?php endif; ?>
<?php if (!isset($tagOptions)): ?>
  <a class="nav-link board-tags-link<?= $tagsCurrent ? ' is-active' : '' ?>" href="/tags/"<?= $tagsCurrent ? ' aria-current="page"' : '' ?>>Tags</a>
<?php endif; ?>
</div>
