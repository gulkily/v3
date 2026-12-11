<section class="stack" data-outbox>
  <article class="card">
    <h1>Outbox</h1>
    <p class="meta" data-role="outbox-status" aria-live="polite">Loading local work…</p>
    <div class="stack" data-role="outbox-items"></div>
    <p data-role="outbox-clear-row" hidden><button type="button" data-role="outbox-clear">Clear all</button></p>
  </article>
<?= $indent($partial('partials/tools_nav_card.php'), 2) ?>
</section>
