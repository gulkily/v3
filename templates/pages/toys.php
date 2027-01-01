<?php
// "Keep offline" and the saved marks stay hidden until the worker (service_worker.js, withToyStates)
// adds data-toy-state, from what this device really holds, before the page is painted.
// Update and Start its thread are in everyone's page and show for an operator (:root[data-operator], layout.php);
// Update only when the toy may have a newer version (data-toy-newest hides it). Last in its line, so nothing moves when it appears.
// The name is a second link to the toy for a pointer; Open is the one stop for the keyboard (tabindex="-1").
// Licences are not shown here; `./v3 toys check` prints them (toy_row_plain).
// data-toys-checked is when the server last looked; an operator's browser remembers the status with it (toys.js).
/** @var string $checkedAt */
/** @var list<array{slug: string, name: string, description: string, document: string, icon: string, thread: array{id: string, replies: int}|null, startThread: string, canUpdate: bool, newest: bool, size: string}> $toys */
?>
<section class="stack">
  <h1 class="visually-hidden">Toys</h1>
  <article class="card tool-launcher toys-page" data-toys-checked="<?= $e($checkedAt) ?>">
    <noscript><p>Needs JavaScript.</p></noscript>
    <ul class="tool-launcher-list">
<?php foreach ($toys as $toy): ?>
      <li class="tool-launcher-item" data-toy="<?= $e($toy['slug']) ?>" data-toy-document="<?= $e($toy['document']) ?>" data-toy-icon="<?= $e($toy['icon']) ?>" data-toy-thread="<?= $e($toy['thread']['id'] ?? '') ?>"<?= $toy['dataAddress'] === null ? '' : ' data-toy-data="' . $e($toy['dataAddress']) . '"' ?>>
        <div class="toy-head">
          <img src="<?= $e($toy['icon']) ?>" alt="" width="56" height="56">
          <h2><a href="/toys/<?= $e($toy['slug']) ?>/" target="_top" tabindex="-1"><?= $e($toy['name']) ?></a></h2>
          <p><?= $e($toy['description']) ?></p>
          <a class="tool-launcher-button" href="/toys/<?= $e($toy['slug']) ?>/" target="_top" aria-label="Open <?= $e($toy['name']) ?>">Open</a>
          <div class="toy-foot">
            <span class="toy-offline"><label><input type="checkbox" data-toy-keep="<?= $e($toy['slug']) ?>" checked> Keep offline (<?= $e($toy['size']) ?>)</label> <span class="meta" data-toy-mark="saved">Saved</span><span class="meta" data-toy-mark="missing">Not saved yet</span><span class="meta" data-toy-mark="failed">Couldn't save it. Check your connection and free space, then try again.</span></span>
            <span class="toy-links">
<?php if ($toy['thread'] !== null): ?>
              <span class="toy-discuss"><a href="/threads/<?= $e(rawurlencode($toy['thread']['id'])) ?>" aria-label="Discuss <?= $e($toy['name']) ?>">Discuss<?= $toy['thread']['replies'] > 0 ? ' (' . $toy['thread']['replies'] . ')' : '' ?></a></span>
<?php else: ?>
              <span class="toy-discuss toy-start"><a href="<?= $e($toy['startThread']) ?>" aria-label="Start a thread for <?= $e($toy['name']) ?>">Start its thread</a></span>
<?php endif; ?>
<?php if ($toy['startDataThread'] !== null): ?>
              <span class="toy-discuss toy-start"><a href="<?= $e($toy['startDataThread']) ?>" aria-label="Start a content thread for <?= $e($toy['name']) ?>">Start its content thread</a></span>
<?php endif; ?>
<?php if ($toy['canUpdate']): ?>
              <span class="toy-update"<?= $toy['newest'] ? ' data-toy-newest' : '' ?>><button type="button" data-toy-update="<?= $e($toy['slug']) ?>" aria-label="Update <?= $e($toy['name']) ?>">Update</button></span>
<?php endif; ?>
            </span>
          </div>
        </div>
<?php if ($toy['canUpdate']): ?>
        <div class="toy-answer"><span role="status" data-toy-update-status></span></div>
<?php endif; ?>
      </li>
<?php endforeach; ?>
    </ul>
  </article>
</section>
