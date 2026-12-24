<?php
// One row of sort or filter links. The active sort shows its direction.
?><nav class="board-filter backlog-filter" aria-label="<?= $e($label) ?>"><?php
foreach ($options as $option):
    ?><a class="nav-link<?= $option['is_active'] ? ' is-active' : '' ?>" href="<?= $e($option['href']) ?>"<?= $option['is_active'] ? ' aria-current="true"' : '' ?>><?= $e($option['label']) ?><?php
    if (isset($option['order']) && $option['is_active']):
        ?><span class="visually-hidden">, <?= $e(\ForumRewrite\Feedback\FeedbackBacklog::orderLabel($option['key'], $option['order'])) ?></span><span class="backlog-order" aria-hidden="true"><?= $option['order'] === 'oldest' ? '↑' : '↓' ?></span><?php
    endif;
    ?></a><?php
endforeach; ?></nav>
