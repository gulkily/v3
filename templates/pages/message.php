<section class="stack">
  <article class="card">
    <h1><?= $e($heading) ?></h1>
    <p><?= $e($message) ?></p>
<?php if (($actionUrl ?? '') !== ''): ?>
    <p><a href="<?= $e($actionUrl) ?>"><?= $e($actionLabel ?? 'Continue') ?></a></p>
<?php endif; ?>
<?php foreach ($moreLinks ?? [] as $link): ?>
    <p><a href="<?= $e($link['url']) ?>"><?= $e($link['label']) ?></a></p>
<?php endforeach; ?>
<?php if (($details ?? '') !== ''): ?>
    <details class="message-details"><summary>Details</summary>
<pre><?= $e($details) ?></pre>
    </details>
<?php endif; ?>
  </article>
</section>
