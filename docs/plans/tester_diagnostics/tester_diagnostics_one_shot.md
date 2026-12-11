Cycle: `v3/tester_diagnostics`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`); log [tester_diagnostics_debug_log.md](tester_diagnostics_debug_log.md).

Effort study: `railspike-effort` / `v3/tester_diagnostics`; host ledger [tester_diagnostics.md](../effort_ledger/tester_diagnostics.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.35**

Storage changes: none

Status: implemented and committed locally; next permitted action: push and PR by the coordinating session, then maintainer review.

Original request (guest tester, https://zenmemes.com/threads/thread-20261209193732-6706dcc5): "as a tester, i want an easy diagnostics page to attach what browser im usig to everything else i do on the site for diagnostics help. please use pollyanna browser test page for reference http://ilyagulko.com/jstest1.html". Claude's plan in the thread (reply-20261209201508-d19fd932): reuse the `key: value` Details format from `failure_details.js` for one block to paste into a thread, and keep the page basic-first (no service worker, no wasm) so it loads when the rest of the site won't.

Feedback item: [PF-20261210-F01](../../feedback/items/PF-20261210-F01.txt). Related, not in scope: [PF-20261210-B06](../../feedback/items/PF-20261210-B06.txt) (Waterfox freezes), from the same thread.

Authorization: the maintainer's reply to Claude's plan (reply-20261209210456-d1832db4, 2026-12-09): "i like your plan, please make a pr of it", plus his pick of this item from a ranked list on 2026-12-10, relayed to this session as a one-shot brief. Scope: the page, its route, a Tools launcher entry and its icons, a focused test, this record, the index, ledger, debug log, a concept entry and the item update. Excluded: push, PR, thread reply and claim (another session does those); merge and deploy; storage; the Waterfox freeze (PF-20261210-B06); changes to the service worker or `/offline/`.

Claim: not posted; zenmemes.com is unreachable from this session.

Outcome and work type: application change. A tester opens Tools → Browser check (`/diagnostics/`) and gets one `key: value` block in a read-only text box: what the server saw (browser as sent, language header, HTTPS or not, cookies sent or not, site version, server time) and, when scripts run, what the browser reports (viewport, screen, pixel ratio, language, time zone, storage, cookies enabled, online, touch, installed app or tab, colour scheme, service worker, missing features). Copy puts it on the clipboard; without scripts the box still holds the server lines and says `javascript: off`. The page links to Offline Reading for the service worker and cache checks.

Approach and risks:
- Served by the front controller before sessions, the read model, high-traffic and static caches, like the instance discovery path. It needs nothing but the request, so it answers during a rebuild, a prebuild switch or with a broken read model, and on members-only sites (it shows the visitor only their own request and the public version that `/api/version` already gives).
- Basic-first: one HTML document in the plain markup of the front controller's own fallback pages (`.shell`, `.site-header`, `.main`, `.stack`, `.card`, `site.css` only). No theme stylesheet, no site scripts, no service worker registration, no wasm. The script is inlined (one request), written for old engines (no `const`, arrow functions, `forEach` or trailing commas) and wraps each check in `try`, so one failure shows as an `error:` value instead of stopping the rest.
- Considered: the full site layout under Tools. Rejected: it registers the service worker and loads every site script, which is what may be failing for the tester. Considered: the standalone layout. Rejected: it adds the flag-driven media scripts.
- Considered: repeating `/offline/`'s service worker, cache and snapshot checks. Rejected: they load sql-wasm and are async; this page states whether a service worker controls the page and links to Offline Reading.
- Per-request content: the page echoes the request, so it is sent `no-store` and never cached or published statically. This is the page's content, not viewer-specific UI added to a shared page.
- First paint: the server lines are in the HTML; the script runs inline right after the box, before the page's first paint, and only synchronous checks are used, so nothing changes after load.
- Risk: the Tools launcher is close to the 720 px limit at 1280×720. The Diagnostics group has two tools; a third stays on the same row at desktop widths. To be checked in the rendered HTML only (no browser here).
- Risk: no browser in this session, so rendering and the icons can only be checked as HTML and as rasterised SVG.

Reuse decisions:
- Format: the `key: value` lines of `failure_details.js` (`text()`) and `WaitPageContent::detailsHtml()`, with the same key names where they overlap (`browser`, `online`, `at`, `page` dropped as it is always this page). `failure_details.js` itself needs `Object.assign` and Promises, so the basic page cannot load it; the format is reused, not the file.
- Markup: the front controller's plain pages (`renderUnexpectedError()`, `renderWaitPage()`'s fallback) for the shell; `/offline/`'s read-only report textarea with Copy (`templates/pages/offline_health.php`) for the block.
- Tools: one entry in `ToolsPageSupport::registry()` under the existing `diagnostics` group, beside Sign-in check and Offline Reading; `standalone` like them. Icons in `public/assets/theme-nav-icons.css` in all three sets, and the Tools bar sizing list, per AGENTS.md.
- HTTPS test: the same rule as `Application`'s layer switch (`HTTPS` or `X-Forwarded-Proto: https`).
- Version: `ReadModelMetadata::repositoryHead($projectRoot)`, as `/api/version`.
- Test harness: `HashtagTagsTest`'s pattern of running a page script under node with fakes.

Completion conditions: from Tools, Browser check opens `/diagnostics/`, which answers 200 with the server lines and no site scripts; with scripts, the inline script fills the browser lines and adds Copy; a check that throws shows `error:` for that line and the rest still appear. Recovery: revert the commits. Deployment and production checks are outside this session.

Concepts touched: new [Browser check](../../concepts/browser_check.md); [Tools launcher](../../concepts/tools_launcher.md) and [Theme navigation icons](../../concepts/theme_navigation_icons.md) changed (one more tool and glyph).

Verification and recovery plan: a focused PHP test for the route (status, headers, server lines, no site scripts or service worker, HTTPS and cookie detection, escaping) and for the script under node (lines filled, `javascript: on`, a throwing check isolated); `./v3 test --smoke DiagnosticsPageTest ToolsRegistryTest NavIconSetsTest` plus any other touched tests; `php -l`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`; the page through the local server; icons rasterised. Not possible here: a real browser render, phone and desktop screenshots, old browsers. The reported condition (a tester's browser) can't be replayed.

Starting revisions and branch: `feat/tester-diagnostics` from `origin/main` `756ed5a`.

Planning commit: `b2d73931b` (plan only, before any implementation).

Dated execution history:
- 2026-12-10: intake. `http://ilyagulko.com/jstest1.html` did not resolve from this session; Pollyanna's `default/template/js/jstest1.js` was read from GitHub as a reference for which checks to show (navigator, storage, JSON, Promise, XMLHttpRequest, cookies, DOM methods). Read as data only.

- 2026-12-10: planning commit `b2d73931b`, then implementation. `DiagnosticsPage` (new, `src/ForumRewrite/Host/`) builds the server lines and renders `templates/diagnostics.php` with `public/assets/diagnostics.js` inlined; `FrontController::handleRequest()` answers `GET`/`HEAD` `/diagnostics/` and `/diagnostics` right after the instance discovery path, `no-store` plus `X-Robots-Tag: noindex`. Tools: `browser-check` (label Browser check, tone `browser`) after Offline Reading in the Diagnostics group; `ToolsRegistryTest` counts 26 tools (27 after merging main, which added Local development). Icons: a window with a tick in the pixel, smooth-line and cute sets, plus the Tools bar sizing list.
- 2026-12-10: the Pollyanna reference shaped the feature list (DOM methods, JSON, Promise, storage, cookies); v3's own needs added fetch, async functions, CSS variables and grid, IndexedDB, Web Crypto, TextEncoder, WebAssembly and Clipboard. Copy tries `navigator.clipboard`, then IE's `clipboardData`, then select and `execCommand("copy")`, else says "Select the text to copy".
- 2026-12-10: decided not to link the page from `failure_details.js`'s Details: those sit beside composers, and leaving the page could lose a draft; the Details already carry the browser string. Tools is the entry.
- 2026-12-10: correction during testing: the node harness first defined the throwing `screen` and `sessionStorage` getters outside the vm context, where they did not throw as in a browser; moved inside the context.
- 2026-12-10: added a pointer in the [basic-first checklist](../basic_first_checklist.md)'s reuse inventory; concept [Browser check](../../concepts/browser_check.md) created, Tools launcher and Theme navigation icons updated.

Study history:
- 2026-12-10 UTC, intake and execution entry, scope v1. Projected whole cycle 0.35, R1/P2, single exposed Claude rater. Recorded after reading the front controller, the offline health page, the Tools registry and the icon stylesheet, so not a pristine intake.
- 2026-12-10 UTC, closeout. Retrospective 0.35; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: `/diagnostics/` (Tools → Browser check) answers from the request alone with a plain page: one read-only box of `key: value` lines from the server (site, version, server time, connection, browser as sent, accept language, cookies sent, `javascript: off`) and, when scripts run, from the browser (language, time zone, at, viewport, screen, pixel ratio, colour scheme, touch, opened as, online, cookies enabled, local and session storage, theme, browser key, service worker, missing features, and the script's browser string only when it differs), with Copy. Links Offline Reading. Not done: a link from failure Details (see history); old-browser checks (IE6, text browsers); the Waterfox freeze PF-20261210-B06.

Verification:
- `./v3 test --smoke DiagnosticsPageTest ToolsRegistryTest NavIconSetsTest FrontendProbeTest`: 521 run, 521 passed (includes `LocalAppSmokeTest`, which checks every registry tool's launcher button and tone on `/tools/`). Passed.
- `DiagnosticsPageTest::testAnswersFromTheRequestAloneWithNoSiteScripts`: a real PHP server with `FrontController` whose repository, database and static roots don't exist: 200, `no-store`, `noindex`, no cookie set, the server lines (escaped browser string, https from `X-Forwarded-Proto`, cookies yes without values), no external script, worker, manifest or wasm, `/diagnostics` and `HEAD` too, and no state created. Passed.
- `DiagnosticsPageTest::testScriptAddsTheBrowserLinesAndCopy`: the inlined script under node with a fake document, navigator and window: every browser line, `javascript: on`, a throwing `screen` shows `error: TypeError: ...` while the rest still appear, blocked session storage, WebAssembly listed missing, rows grow, Copy copies the whole report and says Copied. Passed.
- `./v3 start` on port 18731: `/diagnostics/` 200 with the server lines; `/tools/` shows Browser check third in Diagnostics; the Tools bar on Preferences shows it with the ↗ marker. Passed.
- Icons: pixel and cute glyphs rasterised from the stylesheet's rects beside Sign-in check and Offline Reading; the smooth-line glyph drawn from its shapes (no SVG renderer here). Passed by eye.
- `php -l` on the changed PHP, `node --check` on the script, `git diff --check`, `./v3 feedback check` (0 problems), `./v3 feedback index`. Passed.
- Not verified: rendering in a real browser (none in this session), phone and desktop widths, the Tools launcher's 1280×720 fit, the icons in the live themes, Copy in real browsers, old browsers (IE6, Lynx). Pending, for the maintainer or a session with a browser. The tester's own browser can't be replayed. Full suite not run.

Final review: diff limited to the new page class, template, script and test; the front controller's route; one Tools registry entry and its test count; three icon rules and one sizing selector; concepts, this record, the index, ledger, debug log, the basic-first pointer and the item. No dependency (delta zero), schema, storage, service worker or deployment change.

Commit/merge/publication status: planning `b2d73931b`; implementation and completion `b4bfdf365`; this hash is recorded in a later record-only commit. Not pushed, merged or deployed.

Attribution: Claude, 2026-12-10 UTC.
