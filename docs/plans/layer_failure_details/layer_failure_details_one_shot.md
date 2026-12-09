Cycle: `v3/layer_failure_details`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Debug log: [layer_failure_details_debug_log.md](layer_failure_details_debug_log.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/layer_failure_details`; host ledger [layer_failure_details.md](../effort_ledger/layer_failure_details.md); standing P2 enrollment
**Cycle estimate: 0.1**
Status: implemented; PR pending

Storage changes: none.

## Original request

2026-12-08, Ilya pasted the Details block from a failed π switch and asked what useful information was missing:

```text
Step: layer stylesheet
Error: StylesheetError: Stylesheet error event; HTTP status unavailable
Waited: 214 ms
Requested view: beginner on, advanced off
Online: true
Version: unavailable
Authentication: not required for this public view preference
Display: browser tab
Browser: Mozilla/5.0 (Windows NT 10.0; Win64; x64) ... Chrome/158.0.0.0 Safari/537.36
```

After Claude listed the gaps: "Can you please close this gap in v3 code? You can make a PR if you have enough information"

## Authorization

The request above authorizes a bounded one-shot through a PR. Scope: the layer-failure Details text (`public/assets/layer_switch.js`, the head bootstrap and failure card in `templates/layout.php`) and its browser test. Excluded: any change to how `/layer.css` is served, retry behaviour, server-side logging, report IDs.

## Outcome

The Details block names what someone needs to diagnose a failed layer stylesheet without the device in hand (CONTRIBUTING.md, Error messages and diagnostics):

- `Stylesheet:` the URL that failed.
- `Page:` the page path.
- `Time:` local ISO time with UTC offset.
- `Version:` always filled. Today it reads the `app-version` meta, which exists only when the app-version notification flag is on; that is why the report said "unavailable".
- `Trigger:` page load, this tab's switch, or another tab's change; and `Previous view:`.
- `Probe:` after a `StylesheetError` or `Timeout`, a bounded `fetch` of the same URL (5 s, `no-store`) records HTTP status and `Content-Type`, or the fetch error. The `error` event of a `<link>` never exposes the status, so this is the way to learn whether it was a 404, an HTML page served as CSS, a block, or the network.
- `Timing:` the Resource Timing entry for the failed URL when the browser kept one (`responseStatus`, transfer size, duration).
- `Service worker:` whether a service worker controls the page.
- `Online:` relabelled `Online (browser says):` since `navigator.onLine` doesn't prove the server is reachable.

## Approach and risks

- Version comes from a `data-app-version` attribute on the failure card, rendered from the same `$appVersion` the meta uses. No new flag dependency.
- The probe line is filled in after the card shows ("Probe: checking…" then the result). The card is a failure state, so a post-paint update there is a real state change.
- Risk: the probe adds one GET of `/layer.css` on failure only. It is `private, no-store` and cheap. A retry of the failure itself stays the user's choice.
- Risk: a stale probe result landing on a newer report. Each report gets a sequence number; a probe writes only if it still belongs to the shown report.
- Secrets: no cookies or query strings beyond the cache-buster; the page line is the path only.

## Reuse decisions

- Reuse the existing `report()` function, failure card, Copy control and test harness (`tests/browser/layer_switch.mjs`, which already aborts `/layer.css` to force failures).
- Reuse `$appVersion` already passed to `layout.php` by `TemplateRenderer`.
- No new component.

## Completion conditions

- Ordinary entry: tap the π while `/layer.css` fails. The Details show the new lines, and the probe line resolves (or names its own timeout).
- Initial-load failure shows the same lines with `Trigger: page load`.
- Retry and Reload keep working.

## Concepts touched

Layered interface (used unchanged; failure diagnostics only). No inventory change.

## Verification and recovery plan

- `tests/browser/layer_switch.mjs`: extend the existing failure section to assert the new lines, including a probe that reports a real HTTP status (route `/layer.css` to a 404 with `text/html`).
- `./v3 test --smoke LayerSettingTest` plus the smoke set. Full suite not run (maintainer runs it).
- The reported environment (Chrome 158 on Windows) can't be replayed here; the cause of that failure stays unknown until a report with the new lines comes in.

## Starting revisions and branch

Branch `fix/layer-failure-details` from `origin/main` at `5ffe2b0b6`.

Planning commit: `c05ed7b69` (confirmed with Git before implementation).

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

## Dated execution history

- 2026-12-09: Implemented as planned. The head bootstrap now records the failed link's URL, the time and `Trigger: page load`; `refresh()` records the URL, trigger (this tab's switch or another tab's change) and the view that was applied. The failure card carries `data-app-version`.
- 2026-12-09: The probe runs whenever the report has a stylesheet URL (not only for `StylesheetError`/`Timeout`), which is the same set in practice: `CookieError` has no URL.
- 2026-12-09: Report lines added: Time, Page, Stylesheet, Trigger, Previous view, Timing, Probe, Service worker; `Online` relabelled `Online (browser says)`. A sequence number keeps a late probe from writing into a newer report.

## Outcome (closeout)

Delivered as scoped. A failure report now looks like (404 case, abridged):

```text
Step: layer stylesheet
Error: StylesheetError: Stylesheet error event; HTTP status unavailable
Waited: 12 ms
Time: 2026-12-09T03:10:41+00:00
Page: /posts/<id>
Stylesheet: http://127.0.0.1:<port>/layer.css?t=<ms>
Trigger: this tab's switch
Previous view: beginner on, advanced on
Requested view: beginner on, advanced off
Timing: status 404, transfer … bytes, … ms
Probe: HTTP 404 Not Found, Content-Type text/html
Service worker: none
Online (browser says): true
Version: <commit>
...
```

Limitations: the reporter's original failure (Chrome 158, Windows, 214 ms) was not replayed and its cause is still unknown; the next report from that browser should name it. No report ID or server-side log (excluded).

## Verification

- `CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/layer_switch.mjs`: all sections pass, including the new assertions (network failure probe, HTML 404 probe, page-load trigger, version filled with the notification flag off).
- `./v3 test --smoke LayerSettingTest`: 514 run, 514 passed. Full suite not run.
- Not tried on a real phone or on zenmemes.com.

## Final review

Diff limited to `public/assets/layer_switch.js`, `templates/layout.php`, `tests/browser/layer_switch.mjs` and this cycle's docs. No duplicated component; no secrets in the details (path only, no cookies). No storage change.

## Commit/merge/publication status

Planning commit `c05ed7b69`; implementation commit `e1daa017e` (confirmed with Git); branch `fix/layer-failure-details` pushed; PR #596 open, not merged.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
