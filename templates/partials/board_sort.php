<?php
// A native board disclosure with one link per option. Used for sort and tag filters.
// account_menu.js closes an open menu when the viewer clicks elsewhere.
?>
<details class="board-sort<?= !empty($isTagMenu) ? ' board-tag-filter' : '' ?>" data-role="board-sort">
  <summary class="nav-link<?= ($activeTag ?? '') !== '' ? ' is-active' : '' ?>"><?php if (empty($isTagMenu)): ?><span class="visually-hidden">Sort by </span><?php endif; ?><?= $e($sortLabel) ?></summary>
  <div class="board-sort__menu">
<?php foreach ($sortOptions as $option): ?>
    <a class="nav-link<?= $option['is_active'] ? ' is-active' : '' ?>" href="<?= $e($option['href']) ?>"<?php if (isset($option['key'])): ?> data-nav-key="<?= $e($option['key']) ?>"<?php endif; ?><?= $option['is_active'] ? ' aria-current="true"' : '' ?>><?= $e($option['label']) ?></a>
<?php endforeach; ?>
  </div>
</details>
