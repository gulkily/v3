# Installed app never waits on a slow connection with nothing on screen — one-shot

Cycle: `v3/owa_launch_bound`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](owa_launch_bound_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/owa_launch_bound`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/owa_launch_bound.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.2**

Status: planning; next permitted action: planning commit, then implementation.

Predecessor: [owa_instant_launch](../owa_instant_launch/owa_instant_launch_one_shot.md) (same symptom, fixed for reader routes only).

## Request and authorization

The maintainer, 2026-12-17 19:13 ET, in a Claude session, with a screen recording: opening the ZenMemes home-screen app on a poor connection shows a blank screen, sometimes for a very long time, sometimes for good; "it's obviously not an acceptable user experience." The recording (iPhone, Xfinity 5G, full bars) shows about 11 s of black, then 23 s or more of plain white, and nothing else.

Claude proposed: answer the launch from the device, and put a timeout with a device fallback on anything the launch waits on. The maintainer (19:16 ET): "Yes, please go ahead." That authorizes a one-shot carried to an open PR. Excluded: merging, deploying, dependency changes, read-model changes.

Feedback item: none matched in `docs/feedback/items/` (searched "blank", "white screen", "black screen", "launch"; `PF-20261111-B04` is the Search page).

## Diagnosis

`owa_instant_launch` already bounds the wait, but only in some cases. Holes, read from `public/service_worker.js` and `templates/layout.php`:

1. **Only reader routes are bounded.** The 3-second fallback applies only to `/`, the board, threads and tags. Every other page (Unread, Messages, profiles, Tools, search, any address with a query string) waits on the network with no limit.
2. **Resume sends the launch to exactly those pages.** `owa_resume` answers the launch at `/` from its kept copy, and its before-paint script immediately does `location.replace()` to the page left within 6 hours. Nothing has painted yet, so the screen stays black while that second navigation waits. When the page left was Unread, a DM, Tools or a `?view=` address, the wait is unbounded. This matches the recording's black stage.
3. **The bound covers headers, not the page.** `networkOrReader` races the fetch promise, which settles when headers arrive. A server that answers headers in 2.9 s and trickles the body for 30 s gets the trickle: a white page. This matches the white stage.

Not confirmed on the phone: which page the recorded launch went to. Each hole alone can produce the symptom, so the fix closes all three.

## Outcome and work type

Application change, behind the existing **Installed app opens instantly** flag (`FORUM_OWA_INSTANT_LAUNCH_ENABLED`), in the installed app only:

- Every same-origin `GET` page with no kept copy must arrive **whole** within 3 seconds (HTML bodies are read in full; other content types only need headers). Otherwise:
  - a reader route opens in the offline reader, as now;
  - any other page shows a **Still loading** page at its own address, naming the address, with Board and Try again. When the network answer lands, the page opens it at once, from the answer the worker already holds, without asking the network again.
- The late answer still becomes the kept copy where one is kept today.

Unchanged: browser tabs, form posts and other non-`GET` navigations, version reloads (`__v`) and offline bootstrap requests, pages answered from a kept copy, offline behaviour.

Storage changes: none (no read-model table, column or index; browser Cache Storage only, existing caches).

## Approach

- **Worker.** Split the marker check out of `navCopyTarget` so a page outside the reader routes still knows the app is in instant mode. Replace `networkOrReader` with a bound that races a *whole* answer: `wholeAnswer()` reads an HTML body to the end and rebuilds the response, keeping whether it was keepable (a rebuilt response is no longer `basic`). On timeout, the reader shell answers reader routes; other pages get the cached not-on-device page marked as still loading. The in-flight answer is held in a short-lived `lateAnswers` map (like `earlyFetches`) and kept alive with `waitUntil`; the next navigation to that address takes it once. A `late-page-wait` message with a port lets the page learn when it has landed.
- **Page.** `offline_missing.php` gets a second card for the still-loading state, `hidden`. The worker swaps which card is hidden and the `<title>` before delivery, so the page looks final on first paint (AGENTS.md). `offline_missing.js` fills every address slot, asks the worker for the late answer and reloads when it lands; with no answer held (a restarted worker), it retries on its own after 15 s.

## Reuse decisions

- Fallback page: the existing not-on-device page (`templates/pages/offline_missing.php`, `/offline/missing/`, cached by every reader refresh, retry script `offline_missing.js`), extended with one state rather than a new page, route or cache entry.
- Instant-mode marker, kept copies, `keepCopy`, `keepable`, reader shell lookup: unchanged from `owa_instant_launch`.
- Holding an in-flight answer for the next navigation: same shape as `earlyFetches`/`takeEarlyFetch` (fast navigation); a separate map because its lifetime starts when the answer lands, not when it was asked for.
- Worker-to-page status over a `MessageChannel` port: same pattern as `nav-copy-status`.
- Flag: the existing `OWA_INSTANT_LAUNCH_ENABLED`; its description is updated, no new flag.

## Risks

- **A slow but healthy page shows Still loading for a moment.** Accepted: after 3 s of nothing, a placeholder that opens the page by itself is better than a blank screen. It is never shown when the page arrives in time.
- **Buffering removes progressive rendering** of large HTML pages in the app. Pages are small compared with the limit; bounded to HTML in the installed app.
- **POST replay.** Non-`GET` navigations are left unbounded, because a form post can't be sent twice.
- **Worker restart loses the held answer.** The page falls back to retrying after 15 s, which asks the network again.
- **iPhone.** Timing on a real phone and connection is not reproducible here; the browser check replays the condition with a stalled server.

## Concepts touched

None changed.

## Completion conditions

- Worker, under Node with fake caches: a non-reader page with no copy and a stalled network shows Still loading after the limit, at its own address; the late answer then opens without a second network request; a reader route whose headers arrive but whose body trickles gets the reader after the limit; a fast answer is served whole and kept as before; a POST is never bounded; without the marker nothing changes.
- Browser, standalone emulated, stalled server: a resume launch to a page that isn't a reader route shows Still loading within about 3 s instead of a blank page, then opens the page when the server answers.
- Release: on the iPhone home-screen app on a poor connection, a launch never shows a blank screen for more than about 3 s.

## Verification plan

`./v3 test --smoke OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest FeatureFlagEvaluatorTest LocalAppSmokeTest FastNavigationLayoutTest`, plus the browser checks `tests/browser/owa_instant_launch.mjs` and `tests/browser/owa_resume.mjs` if Chrome is available. The full suite is not run (AGENTS.md).

Starting revision: `848ff8ee` (`main`); branch `feature/owa-launch-bound`.
Planning commit: pending.

## Execution history

- 2026-12-18: branch `feature/owa-launch-bound` from `848ff8ee`.

## Study history

2026-12-18T00:20Z; scope v1; starting revision `848ff8ee`; reference R1, hashes not re-verified. Claude, single exposed rater. Intake **0.2**.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
