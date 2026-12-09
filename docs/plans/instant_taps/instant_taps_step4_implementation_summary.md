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

## Stage 4 - The not-on-device page

**Original estimate: 0.15** (unchanged)

- Changes:
  - New page `/offline/missing/` (`OfflineReaderController::missing`, `templates/pages/offline_missing.php`, `public/assets/offline_missing.js`): the normal layout and nav, "Not on this device yet", the address that was asked for, links to the Board and the Offline Reading page, and Try again. It reloads the asked-for address on the `online` event.
  - `Application.php`: the route, listed with the other application routes.
  - `public/service_worker.js`: `refreshOfflineReader` caches the page (optional: a server without it leaves the old behavior). New `notOnDevicePage`: when a navigation's network request fails and `offlineFallback` has nothing, the worker answers with the page at the asked-for address. A wait page or a server error still shows as before.
  - Bug caught by `OfflineNavigationWorkerTest`: the stored reader revision included the new page while `currentRevision` did not, so every check found a change and refetched. The revision now covers the same five pages as before.
  - `OfflineNavigationWorkerTest`: the uncached Activity/Recent case now expects the not-on-device page (never the reader shell); renamed to `testUncachedActivityPositionGetsTheNotOnDevicePageNotTheReaderShell`.
  - `nav_cached_copy.mjs`: About offline with the server gone now expects the not-on-device page instead of a browser error.
  - Pre-existing failure fixed: `offline_compose.mjs` failed on `main` (5ffe2b0) because Reply now sits in the post's ⋯ menu. The check opens the menu before clicking Reply.
- Verification:
  - `instant_taps.mjs`: all 6 cases pass, including the new "back online, the page opens the address again".
  - `offline_compose.mjs`: fails on 5ffe2b0, passes here. `owa_instant_launch.mjs`, `visit_history_offline.mjs`: ok.
  - `nav_cached_copy.mjs`: ok in 3 of 4 runs; one run failed and its output was lost. Watch for a flake.
  - `./v3 test --smoke OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest BoardListTest WriteApiSmokeTest`: 766 run, 766 passed. Full suite not run.
  - Screenshot of the page at 375 px: card, links and bottom nav read correctly.
- Notes:
  - Correction to Stages 2 and 3: `./v3 test --smoke OfflineNavigationWorkerTest` there reported 530 tests, so the named test probably did not run. Run alone at the Stage 3 commit (8d2ccad), `./v3 test OfflineNavigationWorkerTest` gives 23 of 23 passed.
  - The page is fetched cookie-free like the other offline pages, so its nav is the signed-out one.
- Retrospective stage-work assessment: 0.22 (the revision bug and the pre-existing compose failure).

## Stage 5 - Fetch copies while idle

**Original estimate: 0.12** (unchanged)

- Changes:
  - `public/assets/nav_cached_copy.js`: after the navbar list is written, when the browser is idle (`requestIdleCallback`, else 1.5 s), the page posts `warm-nav-copies` to the worker with up to 8 of its own All/Liked and sort links.
  - `public/service_worker.js` (`warmNavCopies`): fetches each listed path, plus those view links on listed paths, one at a time, up to 24. It skips a copy whose `Date` is under 5 minutes old, stops when the phone goes offline or a fetch fails, and runs one warm-up at a time. Pages the server marks no-store are not fetched again while the worker lives.
  - `nav_cached_copy.mjs`: copy lists are checked as "includes", since idle fetches add the other navbar pages.
  - `instant_taps.mjs`: two new cases; the offline never-visited cases moved to `/themes/` and `/docs/`, which are not in the navbar and so never fetched ahead.
- Verification:
  - `instant_taps.mjs`: all 8 cases pass. With this stage's two files stashed, "listed pages never visited get copies while idle" fails.
  - `nav_cached_copy.mjs`: ok twice. `owa_instant_launch.mjs`, `fast_navigation.mjs`: ok.
  - `./v3 test OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest`: 33 run, 33 passed. Full suite not run.
- Notes:
  - Launch load: on the fixture the navbar lists about 20 paths, so a cold launch makes up to about 20 requests, one at a time. Later launches within 5 minutes make none.
- Retrospective stage-work assessment: 0.10.

## Stage 6 - All/Liked and sort switch in the page

**Original estimate: 0.14** (unchanged)

- Changes:
  - New `public/assets/board_view_switch.js`, loaded on both board layouts (`BoardPageController.php`). In the installed app (`data-nav-cached-copy="1"`), a click on an All, Liked, Newest, Oldest or Top link for the same page reads that address's kept copy from Cache Storage and swaps the list section. The composer on screen stays, with its draft. The address is pushed, and Back swaps again from the copy. No copy, a different layout, or any error: the link navigates as usual. Without JavaScript, or in a browser tab, the links are plain links.
  - After a swap the script fires `forum:board-view-swapped`. No script needed it: scripts on the board bind at the document or query live.
  - `public/assets/open_beside.js`: the side pane treats the not-on-device page like the browser's error page and shows its own "could not be loaded" note. Stage 4 had broken `open_beside_offline.mjs`; this restores it.
  - `instant_taps.mjs`: a new case. Click Liked, then check that the address changed, the list was swapped, no page loaded and no document request was made; then Back.
  - Pre-existing failure fixed: `board_compose_focus.mjs` failed on `main` (5ffe2b0). It waited for network idle, which this page never reaches, and it counted one summary in the composer, but the shared composer now also has an Options row (`docs/concepts/shared_composer.md`). It now waits for load plus two frames, and expects exactly the action menu and Options.
- Verification:
  - `instant_taps.mjs`: all 9 cases pass; the switch took 118 ms as measured by the test (including its 200 ms polling), with no document request.
  - `offline_board_toolbar.cjs`, `board_toolbar_align.mjs`, `open_beside_offline.mjs`, `board_compose_focus.mjs`: ok. On 5ffe2b0, `board_compose_focus.mjs` fails and `open_beside_offline.mjs` passes.
  - `./v3 test BoardListTest FastNavigationLayoutTest`: 23 run, 23 passed. Full suite not run.
- Notes:
  - Plan change, recorded in Step 3 Key Risks: the switch swaps from the kept copy instead of carrying a second list in the page, so no page grows.
  - The swap works only between addresses on the same page with the same list section; Tags pages link to `/threads/` and keep normal navigation.
- Retrospective stage-work assessment: 0.20 (the pre-existing compose check and the side-pane follow-up).

## Stage 7 - Report a missing worker and recent tap times

**Original estimate: 0.10** (unchanged)

- Changes:
  - `public/assets/pwa_registration.js`: after each page loads, saves its tap-to-page time to a list of the last 10 (`<namespace>-tap-times`). The time runs from navigation start to first contentful paint, or to DOMContentLoaded where there is no paint timing. Each entry says whether the device (a kept copy) or the network answered. A load with no controlling worker, after one had controlled a page on this device, is saved to `<namespace>-offline-worker-missing` (last 5).
  - `templates/pages/offline_health.php`, `public/assets/offline_health.js`: a "Recent taps" card (newest first; 300 ms or less shows as ready), and a "Launches without a worker" row under Service worker with the count, the last time and page, and a plain sentence.
  - `instant_taps.mjs`: two cases. Tap rows appear on `/offline/`. On a fresh site, unregistering the worker and loading `/users/` records the launch, and the row reports it.
- Verification:
  - `instant_taps.mjs`: all 11 cases pass.
  - `./v3 test OfflineNavigationWorkerTest LocalAppSmokeTest`: 193 run, 193 passed. `push_preferences.mjs`: ok. Full suite not run.
  - A combined smoke run was killed by the machine (exit 137) with leftover browser and PHP processes; rerun as the separate commands above.
- Notes:
  - Limit: if Safari clears the site's storage along with the worker (its 7-day rule), the "seen" mark goes too, and that launch is not counted.
  - Nothing here leaves the device; the logged telemetry task in `todo.txt` covers sending times with opt-in telemetry.
- Retrospective stage-work assessment: 0.12.

## Stage 8 - Concepts, epic, final checks

**Original estimate: 0.08** (unchanged)

- Changes:
  - New concept entries `docs/concepts/kept_page_copies.md` and `docs/concepts/not_on_device_page.md`. Checked unchanged: `navigation_slots.md` (no copy behavior in it) and `busy_page.md` (its "the installed app shows what it keeps" still holds: the not-on-device page is used only when the network fails, never for a wait page).
  - `docs/plans/device_first_checklist.md`: item 1 status, Resume here, open question 2.
- Verification:
  - `./v3 test` (smoke set): 507 run, 507 passed. Full suite not run.
  - `git diff --check 5ffe2b0 HEAD`: clean.
  - Final diff review of `service_worker.js`, `nav_cached_copy.js`, `board_view_switch.js`, `pwa_registration.js`, `offline_health.js`, `open_beside.js`. Checked that idle fetches cannot change state: they fetch only navbar section links (invite links are excluded), Unread marks items read only on POST, and message pages are no-store, so they are never kept and not fetched again while the worker lives.
  - **Pending, not verified:** Ilya's replay on his iPhone SE on zenmemes.com and the Rap Club site, online and offline, after deploy. Chromium checks do not stand in for Safari.
- Notes: no PR yet. This session could not push to gulkily/v3 (the git proxy refused, and the request for push access was blocked).
- Retrospective stage-work assessment: 0.08.

## Cycle closeout

- Retrospective scope assessment: 1.10 against the 0.85 projection. The overrun came from two failures already on `main` (`offline_compose.mjs`, `board_compose_focus.mjs`), a revision bug caught by the worker test, and the side-pane follow-up. Scope did not change.
- Maintainer comfortable-fit judgment: pending.
- Pre-existing failures fixed: `offline_compose.mjs`, `board_compose_focus.mjs` (both fail on 5ffe2b0).
- Known flake to watch: `nav_cached_copy.mjs` failed once in 6 runs with its output lost.
