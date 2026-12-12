Cycle: `v3/wait_page_layer_return`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none (string substitution when the saved wait page is served; no table, column, index or file format change)

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261212-B01](../../feedback/items/PF-20261212-B01.txt), thread https://zenmemes.com/threads/thread-20261211193509-83d8e64f. The maintainer reported ending up at `https://zenmemes.com/layer?toggle=advanced&return=%2Finternal%2Fwait-page`, which gave a 404, then (2026-12-12, reply-20261212025940-435cd824) "please take it to a pr".

Authorization: "please take it to a pr" (the maintainer, 2026-12-12), carried out by the maintainer's scheduled daily task (one-shot backlog item through to an open PR). Claimed in reply-20261212075827-27c85237. Scope: the links in the saved wait page that point back at the page being rendered. Excluded: keeping the saved page's layout and flags current after a deploy or flag change (PF-20261212-B02), merge, deploy.

Outcome and work type: application change. A visitor on the saved wait page who follows a layer link (the old corner π, the "I already know this stuff" ✕, or the layer failure panel's Reload) returns to the page they asked for, not to `/internal/wait-page`, which answers 404 to anyone outside the CLI.

Approach and risks:
- Cause (Claude's analysis on the thread, reply-20261212024124-88f5b273, confirmed in code): `SavedWaitPage::refresh()` renders the page through the CLI worker at `SavedWaitPage::RENDER_ROUTE`, so `TemplateRenderer::layerReturnPath()` bakes that route into `return=` and the Reload `href`.
- Considered: (a) map the render route to `/` in `layerReturnPath()`; (b) leave `return` empty for scripts to fill; (c) substitute the route when the page is served. Chosen (c): `SavedWaitPage::fill()` takes the request path and replaces `return=%2Finternal%2Fwait-page` and `href="/internal/wait-page"` with it. It fixes copies already saved by older code (the reported link came from a copy saved before Dec 8), returns visitors to the page they wanted rather than the home page, and needs no change to the render path.
- The path goes through `LayerSetting::safeReturnPath()` (falls back to `/`) and is HTML-escaped in the `href`.
- Risk: other text equal to those exact strings in the saved page would change too; only these links produce them.

Reuse decisions: `LayerSetting::safeReturnPath()` for validating the path; `SavedWaitPage::fill()` (existing slot filling); `FrontController` keeps the request path beside `requestCookies`. No new component.

Completion conditions: a page saved through the worker and served while the read model is busy at `/threads/` has its Reload link at `/threads/` and no link to the render route; an old-style saved copy with the corner π link returns to the page asked for; unsafe or empty paths fall back to `/`.

Concepts touched: none.

Verification and recovery plan: new unit test on `fill()`, integration assertions in `SavedWaitPageTest::testARefreshedPageIsServedInTheSiteLayoutWhileBusy` with the layered interface on; both fail on main and pass on the branch. `./v3 test --smoke SavedWaitPageTest`, `php -l`, `./v3 feedback check`. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/wait-page-layer-return` from `origin/main` `d89dda0`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-12: intake from the daily triage; item filed; claim posted; implemented as planned.

Outcome: layer links on the saved wait page lead back to the page asked for.

Verification:
- `SavedWaitPageTest::testLinksBackToTheRenderRouteLeadToThePageAskedFor` (new): the pre-Dec-8 π link, the ✕ link and Reload lead to `/threads/thread-1`; empty, protocol-relative and render-route paths fall back to `/`; quotes are escaped.
- `SavedWaitPageTest::testARefreshedPageIsServedInTheSiteLayoutWhileBusy`: with `FORUM_LAYERED_INTERFACE_ENABLED=true` the saved copy links Reload to the render route, and the page served at `/threads/` links it to `/threads/` and never to the render route.
- Both tests fail with the `SavedWaitPage.php` change reverted, and pass with it.
- `./v3 test --smoke SavedWaitPageTest BoardListTest::testTheSavedWaitPageCarriesTheTopZenMemeAndItsImageLoadsWithoutTheReadModel`: 526 run, 526 passed; `./v3 test ReadModelBusyPageTest WaitProgressTest`: 8 passed. Full suite not run.
- Not replayed on zenmemes.com: the saved wait page shows only during a rebuild.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-12.*
