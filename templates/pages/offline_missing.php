<?php
// The not-on-device page: what the installed app shows offline for an address it holds no copy of.
// The service worker serves it at the address that was asked for; offline_missing.js names that
// address and opens it when the connection comes back.
// Still loading (owa_launch_bound): the same page with the second card showing, which the worker
// serves online when a page hasn't arrived within its limit; the worker swaps `hidden` before delivery.
?>
<section class="stack" data-offline-missing>
  <article class="card" data-offline-missing-state="offline">
    <h1>Not on this device yet</h1>
    <p>You're offline, and <code data-role="offline-missing-address">this page</code> hasn't been saved on this device.</p>
    <p class="meta" data-role="offline-missing-retry" aria-live="polite">It opens by itself when you're back online.</p>
    <p class="nav">
      <a class="nav-link" href="/threads/">Board</a>
      <a class="nav-link" href="/offline/">What's on this device</a>
      <button type="button" class="nav-link" data-action="offline-missing-retry">Try again</button>
    </p>
  </article>
  <article class="card" data-offline-missing-state="slow" hidden>
    <h1>Still loading</h1>
    <p><code data-role="offline-missing-address">This page</code> is slow to arrive on this connection.</p>
    <p class="meta" data-role="offline-missing-retry" aria-live="polite">It opens by itself as soon as it does.</p>
    <p class="nav">
      <a class="nav-link" href="/threads/">Board</a>
      <button type="button" class="nav-link" data-action="offline-missing-retry">Try again</button>
    </p>
  </article>
</section>
