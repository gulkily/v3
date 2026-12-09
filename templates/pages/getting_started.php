<section class="stack" data-getting-started>
  <article class="card stack">
    <h1>Getting started</h1>
    <p>This v3 board is running. First steps:</p>
    <ol class="stack">
      <li><a href="/compose/thread">Start a thread</a></li>
<?php if ($localServer): ?>
      <li><a href="/local/">Import public content</a> from another instance</li>
<?php else: ?>
      <li><a href="#import">Import public content</a> from another instance</li>
<?php endif; ?>
      <li><a href="/themes/">Pick a theme</a></li>
      <li><a href="/docs/">Read the documentation</a></li>
      <li><a href="/threads/">Go to the board</a></li>
    </ol>
  </article>
<?php if (!$localServer): ?>
  <article class="card stack" id="import">
    <h2>Import public content</h2>
    <p>Bring in threads from another instance. Local posts and settings stay; conflicts keep the local version.</p>
    <ul class="stack">
<?php foreach ($knownInstances as $instance): ?>
      <li><strong><?= $e($instance['title']) ?></strong> <span class="meta"><?= $e($instance['url']) ?></span><br><code>./v3 import-instance <?= $e($instance['name']) ?> --dry-run</code></li>
<?php endforeach; ?>
      <li><strong>Another instance</strong><br><code>./v3 import-instance forum.example --dry-run</code></li>
    </ul>
    <p class="meta">Run it again without <code>--dry-run</code> to import.<?php if ($importPageEnabled): ?> Operators can also use <a href="/tools/import/">Tools → Import</a>.<?php endif; ?></p>
  </article>
<?php endif; ?>
  <article class="card stack">
    <h2>More to try</h2>
<?= $indent($partial('partials/getting_started_links.php', ['part' => 'try', 'compose' => false]), 2) ?>
  </article>
</section>
