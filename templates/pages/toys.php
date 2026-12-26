<?php
// "Keep offline" and the saved marks stay hidden until the worker (service_worker.js, withToyStates)
// adds data-toy-state, from what this device really holds, before the page is painted.
/** @var list<array{slug: string, name: string, description: string, document: string, icon: string, about: string}> $toys */
?>
<section class="stack">
  <h1 class="visually-hidden">Toys</h1>
  <article class="card tool-launcher toys-page">
    <noscript><p>Needs JavaScript.</p></noscript>
    <ul class="tool-launcher-list">
<?php foreach ($toys as $toy): ?>
      <li class="tool-launcher-item" data-toy="<?= $e($toy['slug']) ?>" data-toy-document="<?= $e($toy['document']) ?>" data-toy-icon="<?= $e($toy['icon']) ?>">
        <a class="tool-launcher-button" href="/toys/<?= $e($toy['slug']) ?>/" target="_top"><img src="<?= $e($toy['icon']) ?>" alt="" width="24" height="24"><?= $e($toy['name']) ?></a>
        <p class="tool-launcher-description"><?= $e($toy['description']) ?> <span class="meta"><?= $e($toy['about']) ?></span>
          <span class="toy-offline"><label><input type="checkbox" data-toy-keep="<?= $e($toy['slug']) ?>" checked> Keep offline</label> <span class="meta" data-toy-mark="saved">Saved on this device</span><span class="meta" data-toy-mark="missing">Not saved yet</span><span class="meta" data-toy-mark="failed">Couldn't save it. Check your connection and free space, then try again.</span></span></p>
      </li>
<?php endforeach; ?>
    </ul>
  </article>
</section>
