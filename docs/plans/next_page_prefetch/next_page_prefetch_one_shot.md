Cycle: `v3/next_page_prefetch`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none

Status: planned; next permitted action: implement.

Original request (Ilya, 2026-12-14): "i'm not sure if this makes sense for other sites, but for qdb, can we please preload the next page whenever we're browsing paginated things?"

Authorization: the request above asks for the change on qdb; bounded to qdb's numbered pagination (Latest, Top, Leetness and other paginated sections, and search). Excluded: the shared Previous/Next component other sites use (`page_navigation.php`), merge, deploy.

Outcome and work type: application. On a qdb list or search page with a next page, the browser fetches that page while the reader reads, so Next opens without waiting on the server.

Approach and risks:
- The page script `next_page_prefetch.js` finds the Next link marked `data-prefetch-next` and, once the page is idle, asks the offline helper (`service_worker.js`) to fetch it. Without a controlling worker it adds `<link rel="prefetch">` instead (Chrome and Firefox honour it; Safari doesn't, which is why the worker path exists: every iPhone browser is WebKit).
- The worker keeps the answer in a small Cache Storage cache (`<prefix>prefetch`, four entries, ten minutes) rather than in memory, because iOS stops an idle worker long before a reader finishes a page of quotes. The next navigation to that address takes it once.
- Only `board_pagination_nav.php` (qdb's numbered paginator) marks its Next link, so no other site changes. Its Prev/Next links also get `rel="prev"`/`rel="next"`, like the shared component.
- Flag `FORUM_NEXT_PAGE_PREFETCH_ENABLED` ("Next page ahead", on by default, site-mutable) gives an off switch, per the feature-flag principle.
- Risk: one extra request per page view. Anonymous qdb readers send no cookie, so on the shared host the request is the Apache-served static artifact; members' requests reach PHP. `Save-Data` and offline skip it. Risk: a kept page is up to ten minutes old; qdb pages change slowly and the page is never swapped after display.

Reuse decisions: `fast_navigation.js`'s worker message pattern and `service_worker.js`'s `early-fetch` hand-off into `networkFirstNavigation`, plus `keepable()`. Early fetches are held in memory for ten seconds, too short for reading time, so prefetches get their own cache rather than a longer early-fetch window. Script loading follows the fast-navigation slot in `TemplateRenderer`/`layout.php`. Sign-out already deletes every cache under the site prefix, so the new cache needs no extra clearing.

Completion conditions: on qdb `/latest` (more than 25 quotes), the worker holds `/latest/2` shortly after load, and clicking Next> opens page 2 even with the server stopped. With the flag off, no script loads. Other sites' pagination is unchanged.

Concepts touched: none.

Verification and recovery plan: new `NextPagePrefetchTest` (paginator markup, script with flag on/off); new browser test `tests/browser/next_page_prefetch.mjs` (qdb site, worker in control, prefetch held, Next answered with server gone, flag off sends nothing); smoke set. Full suite not run. Recovery: switch the flag off in Tools, or revert.

Starting revisions and branch: `feat/next-page-prefetch` from `origin/main` `fa54ec9ae`.

Planning commit: pending.

Dated execution history:
- 2026-12-14: planned.

*Written by Claude (Opus 5.5), 2026-12-14.*
