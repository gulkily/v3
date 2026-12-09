> **Feature plan:** [Step 1](./instant_taps_step1_solution_assessment.md) · [Step 2](./instant_taps_step2_feature_description.md) · [Step 3](./instant_taps_step3_development_plan.md) · Step 4

Debug mode: enabled
Effort study: railspike-effort / v3/instant_taps; [ledger](../effort_ledger/instant_taps.md); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), cycle 1
Status: Step 3 approved 2026-12-08 22:18 Eastern ("approved step 3"). Step 2 approved (commit 434e727), Step 1 approved (commit 41279a9); neither pushed yet

**Cycle estimate: 0.85**

Storage changes: none. Kept copies and tap times live in the browser (Cache Storage, localStorage); no read-model column, table or index changes.

# Step 3: Development Plan — taps answered from the device

## Concepts touched

*Kept page copies* (added to `docs/concepts/` in Stage 8); *not-on-device page* (added in Stage 8); [navigation slots](../../concepts/navigation_slots.md) and [busy page](../../concepts/busy_page.md) (used unchanged; check their entries still read true in Stage 8). The *offline reader* entry stays proposed: this cycle uses it unchanged.

## Completion Contract

- Normal entry: the installed app on Ilya's iPhone SE, tapping navbar items and the Board's All/Liked and sort links.
- Outcome: a page the phone holds appears at once; the fresh copy loads behind it and never swaps the page; All/Liked switches in the page.
- Recovery: offline, a page the phone doesn't hold shows the not-on-device page with the nav; it loads by itself when the connection returns. The Offline Reading page says when no worker controlled a launch.
- Deployment: deploy to zenmemes.com with Deploy now; the Rap Club site follows its usual deploy.
- Release: smoke tests and the changed-area tests pass; Ilya repeats the recording's taps on both sites and sees no Safari error page.

## Key Risks

- **High risk:** **Stale personal pages.** A kept Unread or Messages copy shows old counts. Early validation: Stage 2 test with a reply arriving between visits. Mitigation: the existing new-version notice; copies are dropped when the identity changes (already true).
- **Launch load on DreamHost.** Idle fetches add requests. Early validation: Stage 5 counts requests per launch. Mitigation: one at a time, while idle, skipping copies younger than 5 minutes, capped at the listed paths plus the current page's view and sort links.
- **Safari drops the worker.** Nothing here helps if it is gone. Early validation: Stage 7 report. Mitigation: report it; a fix becomes an epic item.
- **Change from the Step 2 mitigation.** Step 2 named a capped second list in the page. Stage 6 instead swaps the list from the kept copy of the other view, so no page grows. The approved requirement (in-page switch, no network request) is unchanged.

## Stage 1

**Estimate: 0.08**

- Goal: replay Ilya's reported failures as failing browser tests before any fix.
- Dependencies: none.
- Expected changes: a new browser check `tests/browser/instant_taps.mjs`. Online: a second visit to `/threads/?view=all` reaches the network. Offline: a tap to `/tools/` and `/users/` lands on a browser error; a kept `/calendar/` copy is not used offline.
- Verification approach: the check fails on `main` for each case, with the case named in its output.
- Estimate details: driver: emulating the installed app's flags in Playwright; uncertainty: low.
- Risks or open questions: Chromium is not Safari; Stage 8 covers the iPhone.
- Canonical components/API contracts touched: reuses the setup in `tests/browser/nav_cached_copy.mjs` and `owa_instant_launch.mjs`.

## Stage 2

**Estimate: 0.12**

- Goal: keep copies under the full address.
- Dependencies: Stage 1.
- Expected changes: `navCopyTarget` in `public/service_worker.js` accepts a query string. The key is the full address without its hash. A listed path qualifies with any query. `nav_cached_copy.js` lists the paths of view and sort links in `board_toolbar.php` as well.
- Verification approach: Stage 1's `?view=all` case passes; `nav_cached_copy.mjs` and `OfflineNavigationWorkerTest.php` pass.
- Estimate details: driver: the 150-copy limit with more keys; uncertainty: low.
- Risks or open questions:
  - Impact: more addresses fill the 150-copy limit sooner.
  - Early warning / validation: count keys after a session of paging.
  - Mitigation: keep the oldest-first drop; leave the limit unchanged.
- Canonical components/API contracts touched: `navCopyTarget`, `keepCopy`, `nav_cached_copy.js` (`paths`) — extended.

## Stage 3

**Estimate: 0.06**

- Goal: serve kept copies offline.
- Dependencies: Stage 2.
- Expected changes: `navCopyTarget` no longer returns nothing when the worker sees the phone offline. Offline, a kept copy answers first; with no copy, `offlineFallback` runs as before.
- Verification approach: Stage 1's offline `/calendar/` case passes.
- Estimate details: driver: one branch; uncertainty: low.
- Risks or open questions: none beyond the stale-page risk above.
- Canonical components/API contracts touched: `navCopyTarget`, `networkFirstNavigation` — extended.

## Stage 4

**Estimate: 0.15**

- Goal: the not-on-device page for any offline address without a copy.
- Dependencies: Stage 3.
- Expected changes: a server page `/offline/missing/` rendered with the normal layout and nav. Text: "Not on this device yet", the address asked for, and links to the Board and the Offline Reading page. `refreshOfflineReader` caches it. `offlineFallback` returns it for any same-origin GET navigation not already handled. A small script on it reloads the asked-for address on the `online` event.
- Verification approach: Stage 1's `/tools/` and `/users/` cases pass; a new case: going online reloads the page.
- Estimate details: driver: the layout needs a viewer; it renders signed-out; uncertainty: medium (offline install path on a private site).
- Risks or open questions:
  - Impact: a signed-out nav could confuse a member.
  - Early warning / validation: view the page as a member offline.
  - Mitigation: the page shows the nav without account items.
- Canonical components/API contracts touched: `offlineFallback`, `refreshOfflineReader` — extended; layout and nav — reused; no new nav.

## Stage 5

**Estimate: 0.12**

- Goal: fetch copies of listed pages after launch, while idle.
- Dependencies: Stage 2.
- Expected changes: `nav_cached_copy.js` posts `warm-nav-copies` to the worker after load, when idle. The worker fetches each listed path (and the current page's view and sort links) it lacks or holds for over 5 minutes, one at a time. It stops when the phone goes offline.
- Verification approach: a browser case: after one launch, every listed path has a copy; a second launch within 5 minutes makes no fetches.
- Estimate details: driver: idle timing in Safari; uncertainty: medium.
- Risks or open questions: launch load (see Key Risks).
- Canonical components/API contracts touched: worker message handler, `keepCopy` — extended.

## Stage 6

**Estimate: 0.14**

- Goal: All/Liked and sort switch in the page.
- Dependencies: Stages 2 and 5.
- Expected changes: a script on the Board and tag pages catches clicks on the view and sort links. It fetches the address (the worker answers from the kept copy), swaps the thread list and toolbar from the response, and pushes the address. Back restores the earlier list. With no copy, it shows the busy state and swaps when the response arrives. Without JavaScript, the links work as now.
- Verification approach: a browser case: switching makes no network request when copies exist; Back works; `offline_board_toolbar.cjs` and `board_toolbar_align.mjs` pass.
- Estimate details: driver: keeping the open-beside and fast-navigation scripts working on swapped content; uncertainty: medium.
- Risks or open questions:
  - Impact: scripts bound to the old list stop working.
  - Early warning / validation: run `open_beside_offline.mjs` after a switch.
  - Mitigation: after a swap, run the page's setup for the new list again (no shared page-change event exists today).
- Canonical components/API contracts touched: `BoardViewOptions.php`, `board_toolbar.php` — reused unchanged; `fast_navigation.js` — reused.

## Stage 7

**Estimate: 0.10**

- Goal: report a missing worker and recent tap times.
- Dependencies: none.
- Expected changes: `pwa_registration.js` notes a load with no controlling worker when one had been registered before. Each page saves its tap-to-page time (navigation start to first paint) in a ring of the last 10. The Offline Reading page (`/offline/`) shows both, with plain words and closed Details.
- Verification approach: a browser case reads both on `/offline/`; `OfflineNavigationWorkerTest.php` passes.
- Estimate details: driver: Safari's paint timing support; uncertainty: low.
- Risks or open questions: Safari may lack paint timing; fall back to `domContentLoaded` and say so.
- Canonical components/API contracts touched: `pwa_registration.js`, offline health page — extended; no new page.

## Stage 8

**Estimate: 0.08**

- Goal: replay the recording on Ilya's phone, and update concepts and the epic.
- Dependencies: Stages 1–7.
- Expected changes: concept entries for kept page copies and the not-on-device page; the epic checklist status; the PR with a checkout snippet.
- Verification approach: smoke set plus every test named above. After deploy, Ilya repeats the taps from the recording on both sites, online and offline. Evidence: a new recording and the tap times on `/offline/`.
- Estimate details: driver: waits on Ilya's deploy and phone; uncertainty: low.
- Risks or open questions: if the app still opens to Safari's error, the Stage 7 report decides the epic item.
- Canonical components/API contracts touched: `docs/concepts/`, `docs/plans/device_first_checklist.md`.

## Study snapshots

Step 3 handoff: 0.85 (v1/B). Stage estimates are not summed into it. Single exposed rater; R1 hashes not re-verified in this session.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
