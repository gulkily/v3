<section class="stack" data-sign-in-readout data-readout-url="/api/sign_in_readout" data-bootstrap-url="/api/key_bootstrap_status">
  <article class="card codebase-status-card">
    <h1>Sign-in check</h1>
    <p class="codebase-status offline-health-status" data-role="readout-status" data-status="checking" aria-live="polite">CHECKING</p>
    <ul data-role="readout-findings" aria-live="polite"></ul>
    <noscript><p class="meta">This check needs JavaScript. <a href="/api/sign_in_readout">The server’s side alone</a></p></noscript>
  </article>
  <article class="card offline-health-card">
    <h2>This browser</h2>
    <table class="codebase-facts">
      <tbody data-role="readout-browser"></tbody>
    </table>
  </article>
  <article class="card offline-health-card">
    <h2>This site</h2>
    <table class="codebase-facts">
      <tbody data-role="readout-server"></tbody>
    </table>
  </article>
  <script type="text/plain" data-role="readout-as-found"><?= htmlspecialchars((string) ($asFound ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></script>
  <article class="card offline-health-card">
    <h2>Report</h2>
    <textarea data-role="readout-report" rows="12" readonly aria-label="Sign-in check report"></textarea>
    <div class="button-row button-row-natural">
      <button class="offline-health-action" type="button" data-action="copy-readout">Copy</button>
      <button class="offline-health-action" type="button" data-action="recheck-readout">Check again</button>
    </div>
  </article>
</section>
