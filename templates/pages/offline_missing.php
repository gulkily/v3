<?php
// The not-on-device page: what the installed app shows offline for an address it holds no copy of.
// The service worker serves it at the address that was asked for; offline_missing.js names that
// address on the Still loading card and opens it when the connection comes back. The offline card
// names no address and links only the Board, which offline is the reader of saved threads
// (PF-20261218-F02); some pages, such as Deploy, are never kept, so it doesn't say "yet".
// Still loading (owa_launch_bound): the same page with the second card showing, which the worker
// serves online when a page hasn't arrived within its limit; the worker swaps `hidden` before delivery.
?>
<section class="stack" data-offline-missing>
  <article class="card" data-offline-missing-state="offline">
    <h1>Not on this device</h1>
    <p>You're offline, and this page isn't saved here. The Board has the threads you can read and reply to now.</p>
    <p class="meta" data-role="offline-missing-retry" aria-live="polite">This page opens by itself when you're back online.</p>
    <p class="nav">
      <a class="nav-link" href="/threads/">Board</a>
      <button type="button" class="nav-link" data-action="offline-missing-retry">Try again</button>
    </p>
  </article>
  <article class="card" data-offline-missing-state="slow" hidden>
    <h1>Still loading</h1>
    <p><code data-role="offline-missing-address">This page</code> is on its way.</p>
    <p class="meta" data-role="offline-missing-retry" aria-live="polite">It opens by itself when it arrives.</p>
    <p class="nav">
      <a class="nav-link" href="/threads/">Board</a>
      <button type="button" class="nav-link" data-action="offline-missing-retry">Try again</button>
    </p>
  </article>
</section>
