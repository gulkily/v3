# Tools pages open beside within a second — one-shot

Cycle: `v3/tools_beside_fast`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](tools_beside_fast_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/tools_beside_fast`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/tools_beside_fast.md))

**Cycle estimate: 0.15** (retrospective 0.15)

Storage changes: none.

Status: technically complete on its branch. Next action: maintainer merges, deploys and tries it.

## Request and authorization

Original request, 2026-12-24 local (maintainer, Claude chat): "can you please help me make it so that all the tools buttons clicks load in the beside sidebar within 1 second"

Authorized as a one-shot. Related item: PF-20261224-F02 (pre-generate Tools pages when Tools opens beside), with the maintainer's condition there: stop if it would hurt the server.

## Baseline

zenmemes.com at `eb9d1d214`, signed out, two loads each, new connection each time, whole response: most tools pages 0.3–0.7 s. Slow: Platform Docs 2.1 and 11.8 s, System status 3.6 and 2.3 s, Deploy 0.9 and 1.3 s, Activity 1.1 and 1.0 s, Backlog 0.9 and 0.7 s. User Access, LLM Exchanges, Usage Reports and Visitor Statistics answered 403, so their real times are unknown.

## Approach and reuse

1. **Fetch ahead.** When Tools has room for the pane, ask the service worker for its pages while the reader looks at the buttons: one at a time, slowest first. Extends `next_page_prefetch.js` and the worker's prefetch cache, under the same flag (`FORUM_NEXT_PAGE_PREFETCH_ENABLED`). Copies last two minutes. Moving the pointer back over the buttons asks again for used or expired ones, so an idle page costs nothing.
2. **Live pages** (no-store: Deploy, Import, Usage Log and similar) are requested when the pointer rests on the button, through the worker's existing `early-fetch`.
3. **Platform Docs** read and hashed every document to show counts. The landing page now lists files without opening them.
4. **System status** ran the same Git command twice; it runs once. Its steps are added to Server-Timing.

Risks:
- Stale page after a change (a flag toggled, a post made, sign-out). Any write from this browser makes earlier copies unusable, and none is kept for three seconds after one.
- Server load. One request at a time, only with room for the pane, not with Save-Data, at most once per two minutes per page.

Concepts touched: [open beside](../../concepts/open_beside.md), updated.

## Verification plan

- New browser test: copies kept, one request at a time, a click answered from the copy, a write drops copies, a live page fetched on hover, nothing fetched without room.
- `next_page_prefetch.mjs`, `open_beside.mjs`, docs and Tools PHP tests, smoke set.

Starting revision and branch: `fdd39584a`, `perf/tools_beside_fast`.

## Study history

- 2026-12-25T03:26Z intake: projection **0.15**, scope v1, R1, P2, single Claude rater; not pristine (code read before scoring).
- 2026-12-25T03:37Z closeout: retrospective **0.15**, scope unchanged. Maintainer fit and acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Result

Planning commit: `5becd1f3b`. Implementation commit: the one that contains this section. Delivered as planned.

- `tests/browser/tools_beside_fast.mjs` (new, Chromium): passed. With each page held 1.5 s, a click showed System status, Platform Docs, Activity and Preferences in the pane in 161–287 ms.
- `next_page_prefetch.mjs`, `open_beside.mjs`: passed. Firefox: not run.
- Docs file listing on the same checkout: 790 ms before, 70 ms after.
- `./v3 test --smoke` with ToolsRegistry, PlatformDocsCatalog, PlatformDocsStatic, DocsPublication, IndependentDocsPublication and OwaInstantLaunchWorker tests: 574 run, 574 passed. The full suite was not run.
- Not checked: production, and User Access, LLM Exchanges, Usage Reports and Visitor Statistics as an operator.

Limitations:
- A click in the first seconds on Tools, before its page has arrived, waits for the server. System status is first in the list for that reason; its own 2–3 s remain.
- Deploy, Import, Usage Log, User Access, LLM Exchanges, Usage Reports and Browser check are never kept. Hover gives them a head start only; Deploy can still pass a second.
- A copy can be up to two minutes old, for example right after a deploy.
- Fast navigation's preload still sends its own request with each click.

Next: read `status_*` in System status's Server-Timing on production to see which step is slow.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
