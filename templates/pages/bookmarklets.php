<section class="stack">
  <article class="card tool-launcher bookmarklets-page">
    <h1>Bookmarklets</h1>
    <p class="bookmarklets-hint meta">Drag a button to your bookmarks bar, then click it while viewing another page.</p>
<?php if ($portsWaitingLink ?? false): ?>
    <p class="meta"><a href="/port/">Ports waiting</a></p>
<?php endif; ?>
<?php
$bookmarkletSections = [
    [
        'heading' => 'Same window (for iPhone)',
        'mode' => 'same-window',
        'note' => '',
    ],
    [
        'heading' => 'New window (for anyone)',
        'mode' => 'new-window',
        'note' => 'Popup blockers may prevent opening a new window. iPhone does not support this.',
    ],
];
?>
<?php foreach ($bookmarkletSections as $section): ?>
    <section class="bookmarklet-group">
    <h2><?= $e($section['heading']) ?></h2>
<?php if ($section['note'] !== ''): ?>
    <p class="meta bookmarklet-group-note"><?= $e($section['note']) ?></p>
<?php endif; ?>
    <ul class="tool-launcher-list">
<?php foreach ($bookmarklets as $bookmarklet): ?>
<?php if ($bookmarklet['mode'] !== $section['mode']) { continue; } ?>
      <li class="tool-launcher-item bookmarklet-item">
        <div class="bookmarklet-actions">
        <a
          class="tool-launcher-button"
          href="#"
          data-bookmarklet="pending"
          data-bookmarklet-kind="<?= $e($bookmarklet['bookmarklet_kind']) ?>"
          data-bookmarklet-mode="<?= $e($bookmarklet['mode']) ?>"
          data-bookmarklet-script="<?= $e($bookmarklet['script']) ?>"
        ><?= $e($bookmarklet['label']) ?></a>
        <button type="button" class="bookmarklet-copy" data-bookmarklet-copy disabled
          aria-label="<?= $e('Copy ' . $bookmarklet['label'] . ' bookmarklet (' . $bookmarklet['mode'] . ')') ?>"
          title="Copy one-line bookmarklet">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h4"/></svg>
        </button>
        <span class="bookmarklet-feedback meta" data-bookmarklet-feedback role="status" aria-live="polite" aria-atomic="true"></span>
        </div>
        <p class="tool-launcher-description"><?= $e($bookmarklet['description']) ?></p>
      </li>
<?php endforeach; ?>
    </ul>
    </section>
<?php endforeach; ?>
  </article>
<?= $indent($partial('partials/tools_nav_card.php'), 2) ?>
</section>
