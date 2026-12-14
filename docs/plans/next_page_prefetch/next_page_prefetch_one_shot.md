Cycle: `v3/next_page_prefetch`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (Ilya, 2026-12-14): "i'm not sure if this makes sense for other sites, but for qdb, can we please preload the next page whenever we're browsing paginated things?"

Authorization: the request above asks for the change on qdb; bounded to qdb's numbered pagination (Latest, Top, Leetness and other paginated sections, and search). Excluded: the shared Previous/Next component other sites use (`page_navigation.php`), merge, deploy.

Outcome and work type: application. On a qdb list or search page with a next page, the browser fetches that page while the reader reads, so Next opens without waiting on the server.

Approach and risks:
- The page script `next_page_prefetch.js` finds the Next link marked `data-prefetch-next` and, once the page is idle, asks the offline helper (`service_worker.js`) to fetch it. Without a controlling worker it adds `<link rel="prefetch">` instead (Chrome and Firefox honour it; Safari doesn't, which is why the worker path exists: every iPhone browser is WebKit).
- The worker keeps the answer in a small Cache Storage cache (`<prefix>prefetch`, four entries, ten minutes) rather than in memory, because iOS stops an idle worker long before a reader finishes a page of quotes. The next navigation to that address takes it once.
- Only `board_pagination_nav.php` (qdb's numbered paginator) marks its Next link, so no other site changes. Its Next link also gets `rel="next"`, like the shared component. Not `rel="prev"`: `site.css` pushes a `rel="prev"` link to the left edge of `.pagination-nav`, which would move qdb's <Prev.
- Flag `FORUM_NEXT_PAGE_PREFETCH_ENABLED` ("Next page ahead", on by default, site-mutable) gives an off switch, per the feature-flag principle.
- Risk: one extra request per page view. Anonymous qdb readers send no cookie, so on the shared host the request is the Apache-served static artifact; members' requests reach PHP. `Save-Data` and offline skip it. Risk: a kept page is up to ten minutes old; qdb pages change slowly and the page is never swapped after display.

Reuse decisions: `fast_navigation.js`'s worker message pattern and `service_worker.js`'s `early-fetch` hand-off into `networkFirstNavigation`, plus `keepable()`. Early fetches are held in memory for ten seconds, too short for reading time, so prefetches get their own cache rather than a longer early-fetch window. Script loading follows the fast-navigation slot in `TemplateRenderer`/`layout.php`. Sign-out already deletes every cache under the site prefix, so the new cache needs no extra clearing.

Completion conditions: on qdb `/latest` (more than 25 quotes), the worker holds `/latest/2` shortly after load, and clicking Next> opens page 2 even with the server stopped. With the flag off, no script loads. Other sites' pagination is unchanged.

Concepts touched: none.

Verification and recovery plan: new `NextPagePrefetchTest` (paginator markup, script with flag on/off); new browser test `tests/browser/next_page_prefetch.mjs` (qdb site, worker in control, prefetch held, Next answered with server gone, flag off sends nothing); smoke set. Full suite not run. Recovery: switch the flag off in Tools, or revert.

Starting revisions and branch: `feat/next-page-prefetch` from `origin/main` `fa54ec9ae`.

Planning commit: `bb3337441`.

Dated execution history:
- 2026-12-14: planned (`bb3337441`).
- 2026-12-14: implemented as planned: flag, `next_page_prefetch.js`, worker `prefetch-page` message and `<prefix>prefetch` cache taken by `networkFirstNavigation`, `rel="next" data-prefetch-next` on qdb's Next>. A running prefetch is awaited by a click that arrives before it finishes, so a quick click sends no second request.
- 2026-12-14: correction to the plan: no `rel="prev"` on qdb's <Prev (see Approach).
- 2026-12-14: pre-existing failure fixed (maintainer rule: tests failing on the base commit get fixed). `tests/browser/instant_taps.mjs` failed about 2 runs in 5 on `fa54ec9ae` too: Chromium fired `online` on the not-on-device page while `navigator.onLine` was still false, so `offline_missing.js` reloaded it and cancelled the reader's next navigation (`/docs/`). Instrumented runs showed `online@/themes/ nav.onLine=false` both times it failed. The retry now requires `navigator.onLine !== false`; 6 of 6 runs passed afterwards.

Outcome: on qdb Latest/Top/Leetness/search pages with a next page, the next page is fetched once the page is idle and Next> opens from it. Other sites are unchanged (only qdb's paginator marks its link).

Verification:
- `./v3 test --smoke NextPagePrefetchTest FeatureFlagEvaluatorTest FastNavigationLayoutTest OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest` — 565 passed; `./v3 test --smoke NextPagePrefetchTest FeatureFlagEvaluatorTest OfflineNavigationWorkerTest WebServerRoutingTest` — 554 passed (after the offline_missing fix). Full suite not run.
- `node tests/browser/next_page_prefetch.mjs` (Chromium, local qdb site with 30 quotes): hint added before the worker controls the page; worker keeps `/latest/2`; Next> opens page 2 with the server killed; flag off loads no script and keeps nothing — ok.
- `node tests/browser/fast_navigation.mjs`, `nav_cached_copy.mjs` — ok; `instant_taps.mjs` — 6 of 6 ok after the fix.
- Not verified: iPhone Safari on the real worker (no device here); the Apache-direct static path on the shared host. Members' prefetches reach PHP; anonymous ones get the static artifact.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-14.*
