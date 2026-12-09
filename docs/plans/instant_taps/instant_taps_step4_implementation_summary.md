> **Feature plan:** [Step 1](./instant_taps_step1_solution_assessment.md) · [Step 2](./instant_taps_step2_feature_description.md) · [Step 3](./instant_taps_step3_development_plan.md) · [Step 4](./instant_taps_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/instant_taps; [ledger](../effort_ledger/instant_taps.md); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), cycle 1
Status: Step 4 in progress. Planning gate passed: Step 1 41279a9, Step 2 434e727, Step 3 71be64e (contents inspected; branch `plans/instant-taps`, not pushed: this session cannot push to gulkily/v3)

**Cycle estimate: 0.85** (Step 4 entry; Step 3 value reaffirmed, unchanged)

Stage estimates below are copied from the approved Step 3; copying is not a new rating. Rater: Claude (Opus 5.5), exposed to the source throughout.

## Stage 1 - Replay the reported failures

**Original estimate: 0.08** (unchanged)

- Changes:
  - New browser check `tests/browser/instant_taps.mjs`: the installed app (standalone) on a fixture site with Fast navigation, Navbar pages from last copy and Installed app opens instantly on. Each case is named and reported; the check exits 1 if any fail.
  - Cases: a query-string address is kept under its full address; All/Liked answers from the device with a stalled server; offline, a kept navbar page answers from its copy; offline, `/tools/` and `/recent/` (never visited) land in the site, not a browser error.
- Verification:
  - `CHROMIUM_PATH=/opt/google/chrome/chrome node tests/browser/instant_taps.mjs` on `main` (5ffe2b0): all 5 cases fail, as intended. The offline cases fail with `net::ERR_FAILED`, the Chromium form of Safari's error page.
  - `node tests/browser/nav_cached_copy.mjs`: ok (baseline).
- Notes:
  - The fixture's zenmemes nav has no Calendar, so Users stands in for the kept page and Tools and Recent for pages never visited.
  - A stalled navigation left the tab unusable; offline cases run in a fresh tab.
  - `nav_cached_copy.mjs` simulates offline by killing the server, so the phone still counts as online. That is why it never caught the offline bug; this check uses `setOffline(true)`.
- Retrospective stage-work assessment: 0.10 (the stalled-tab problem cost one extra round).

## Stage 2 - Keep copies under the full address

**Original estimate: 0.12** (unchanged)

- Changes:
  - `public/service_worker.js` (`navCopyTarget`): a query string no longer disqualifies an address. The copy key is the full address without its hash; `path` (used for the refresh-status lookup) includes the query. Addresses carrying `__v` (Reload for a new version) or the offline bootstrap parameter always go to the network.
  - `public/assets/nav_cached_copy.js`: navbar links with a query string list their path too; the refresh-status message sends path plus query.
  - The board's view, sort and tag links all point at `/threads/` with a query, so no new link selector was needed.
- Verification:
  - `instant_taps.mjs`: the two online cases pass; the three offline cases still fail (Stages 3–4).
  - `nav_cached_copy.mjs`: ok. `owa_instant_launch.mjs`: ok.
  - `./v3 test --smoke OfflineNavigationWorkerTest`: 530 run, 530 passed. Full suite not run.
- Notes: the 150-copy limit is unchanged; more keys now compete for it, oldest dropped first.
- Retrospective stage-work assessment: 0.06 (smaller than planned: no toolbar selector needed).

## Stage 3 - Serve kept copies offline

**Original estimate: 0.06** (unchanged)

- Changes:
  - `public/service_worker.js` (`navCopyTarget`): no longer gives up when the worker sees `navigator.onLine === false`. Offline, a kept copy answers; its background refresh fails quietly. With no copy, `offlineFallback` runs as before.
  - `instant_taps.mjs`: waits for the navbar list before the first visits (the first visit after a reload could race the list write and leave Users unkept), and prints the kept addresses.
- Verification:
  - `instant_taps.mjs`: 4 of 5 pass; the offline `/tools/` and `/recent/` cases wait for Stage 4.
  - With this stage's worker change stashed, the offline kept-page case fails (`net::ERR_FAILED`); with it, it passes.
  - `nav_cached_copy.mjs`, `owa_instant_launch.mjs`, `visit_history_offline.mjs`: ok.
  - `./v3 test --smoke OfflineNavigationWorkerTest`: 530 run, 530 passed. Full suite not run.
- Notes: this was the main reason Ilya's saved Tools page never showed offline.
- Retrospective stage-work assessment: 0.05.
