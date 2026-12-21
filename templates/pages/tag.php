<section class="stack thread-list"<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
  <?= $partial('partials/dialog_pi.php', ['piId' => 'tag']) ?>
  <article class="card">
    <h1>#<?= $e($group['tag']) ?></h1>
    <p class="meta"><a href="/tags/">Back to Tags</a></p>
  </article>

<?php if ($paginationError !== null): ?>
  <p class="meta"><?= $e($paginationError) ?></p>
<?php endif; ?>
<?php foreach ($group['threads'] as $thread): ?>
<?= $indent($partial('partials/thread_card.php', [
    'thread' => $thread,
    'showLabels' => true,
]), 1) ?>
<?php endforeach; ?>
<?= $indent($partial('partials/page_navigation.php', ['pagination' => $pagination]), 1) ?>
<?php if (!empty($listingQuery)): ?>
  <?php // Each thread is its own card, so View query gets a small card of its own (loose_elements). ?>
  <div class="card tag-query<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
<?= $partial('partials/listing_query_footer.php', ['listingQuery' => $listingQuery]) ?>
  </div>
<?php endif; ?>
</section>
