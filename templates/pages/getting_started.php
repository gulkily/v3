<section class="stack" data-getting-started>
  <article class="card stack">
    <h1>Getting started</h1>
    <p>This v3 board is running.</p>
    <ol class="getting-started-steps">
<?php if (($firstOperator ?? null) !== null && $firstOperator['open']): ?>
      <li data-first-operator data-token="<?= $e($firstOperator['token']) ?>">
        <button type="button" data-first-operator-claim>Become the operator</button>
        <span class="meta" data-first-operator-status role="status">Start here</span>
        <noscript>Or run <code>./v3 approval seed openpgp:&lt;fingerprint&gt;</code></noscript>
      </li>
<?php elseif (($firstOperator ?? null) !== null): ?>
<?php foreach ($firstOperator['operators'] as $fingerprint): ?>
      <li data-first-operator-done="<?= $e($fingerprint) ?>" hidden><a href="/approvals/root/openpgp-<?= $e($fingerprint) ?>/">You are the operator</a></li>
<?php endforeach; ?>
      <script>
        (function () {
          var own = '';
          try { own = (localStorage.getItem('forum_pki_fingerprint') || '').trim().toLowerCase(); } catch (error) {}
          document.querySelectorAll('[data-first-operator-done]').forEach(function (item) {
            item.hidden = own === '' || item.getAttribute('data-first-operator-done') !== own;
          });
        })();
      </script>
<?php endif; ?>
      <li><a href="/compose/thread">Start a thread</a></li>
<?php if ($localServer): ?>
      <li><a href="/local/">Import public content</a> from another instance</li>
<?php else: ?>
      <li><a href="#import">Import public content</a> from another instance</li>
<?php endif; ?>
      <li><a href="/themes/">Pick a theme</a></li>
      <li><a href="/docs/">Read the documentation</a></li>
    </ol>
    <div class="getting-started-footer">
      <p><a href="/threads/">Go to the board</a></p>
<?= $indent($partial('partials/getting_started_links.php', ['part' => 'try', 'compose' => false]), 3) ?>
    </div>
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
</section>
