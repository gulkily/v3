<?php
// The switch at the top of the Backlog pages: the same items as a list or a board, and the plans.
?><nav class="board-filter backlog-filter" aria-label="Backlog view"><?php foreach (['/backlog' => 'Items', '/backlog/board' => 'Board', '/backlog/plans' => 'Plans'] as $href => $label): ?><a class="nav-link<?= $href === $current ? ' is-active' : '' ?>" href="<?= $e($href) ?>"<?= $href === $current ? ' aria-current="true"' : '' ?>><?= $e($label) ?></a><?php endforeach; ?></nav>
