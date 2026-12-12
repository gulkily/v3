<?php $composerAtBottom = ($composerPosition ?? 'top') === 'bottom'; ?>
<section class="stack thread-list"<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
  <?= $partial('partials/dialog_pi.php', ['piId' => 'board']) ?>
<?php if (($zenStrip ?? null) !== null): ?>
<?= $indent($partial('partials/zen_strip.php', $zenStrip), 1) ?>
<?php endif; ?>
<?= $indent($partial('partials/visitor_intro.php', []), 1) ?>
<?php if (!$isQdbInstance && ($boardControls ?? true)): ?>
  <article class="card<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
    <div class="nav board-controls-nav<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
      <a class="nav-link" href="/tags/">Tags</a>
<?php if (($feedPath ?? null) !== null): ?>
      <a class="nav-link board-feed-link" href="<?= $e($feedPath) ?>">RSS</a>
<?php endif; ?>
<?php foreach ($viewOptions as $option): ?>
<?php $class = $option['is_active'] ? 'nav-link is-active' : 'nav-link'; ?>
      <a class="<?= $e($class) ?>" href="<?= $e($option['href']) ?>" data-nav-key="<?= $e($option['key']) ?>"><?= $e($option['label']) ?></a>
<?php endforeach; ?>
<?php foreach ($sortOptions as $option): ?>
<?php $class = $option['is_active'] ? 'nav-link is-active' : 'nav-link'; ?>
      <a class="<?= $e($class) ?>" href="<?= $e($option['href']) ?>" data-nav-key="<?= $e($option['key']) ?>"><?= $e($option['label']) ?></a>
<?php endforeach; ?>
<?php if (!empty($showGettingStarted)): ?>
      <a class="nav-link" href="/start/">Getting started</a>
<?php endif; ?>
    </div>
  </article>
<?php endif; ?>
<?php if (!empty($layeredInterfaceEnabled) && !($isQdbInstance ?? false) && ($boardControls ?? true)): ?>
<?= $indent($partial('partials/layer_shortcuts.php', ['layerBeginnerOffHref' => $layerBeginnerOffHref, 'view' => $view, 'sort' => $sort, 'tag' => $tag ?? '']), 1) ?>
<?php endif; ?>
<?php if (!empty($pagination)): ?>
<?= $indent($partial('partials/board_pagination_nav.php', ['pagination' => $pagination]), 0) ?>
<?php endif; ?>
<?php $composer = $partial('partials/board_thread_composer.php', ['pendingThreadPosition' => $composerAtBottom ? 'top' : 'after']); ?>
<?php if (!$composerAtBottom): ?>
<?= $composer ?>
<?php endif; ?>
<?= $partial('partials/qdb_moderation_access.php', ['qdbModerationActors' => $boardCardData['qdbModerationActors'] ?? []]) ?>
<?php foreach ($threads as $thread): ?>
<?= $indent($partial($boardCardPartial, ['thread' => $thread, 'rowMoreLine' => true] + $boardCardData), 1) ?>
<?php endforeach; ?>
<?php if (!empty($pagination)): ?>
<?= $indent($partial('partials/board_pagination_nav.php', ['pagination' => $pagination]), 0) ?>
<?php endif; ?>
<?php if ($composerAtBottom): ?>
<?= $composer ?>
<?php endif; ?>
<?php if (!empty($listingQuery)): ?>
  <footer class="listing-query-footer<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
<?= $partial('partials/query_action.php', $listingQuery) ?>
  </footer>
<?php endif; ?>
</section>
<?php if ($boardFooterPartial !== null): ?>
<?= $partial($boardFooterPartial, ['qdbQuoteCount' => $qdbQuoteCount, 'qdbPendingCount' => $qdbPendingCount ?? null]) ?>
<?php endif; ?>
