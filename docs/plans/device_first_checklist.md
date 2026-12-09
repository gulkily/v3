# Device-first reading checklist

Coordination record for taps answered from the device: read pages come from what the phone already holds, and the server handles syncing and writes. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by Ilya on 2026-12-08 after a screen recording of slow navigation and a broken offline mode on zenmemes.com and the Rap Club site. Approver: Ilya.

## Resume here

Next: item 1 `instant_taps` (staged), built through Stage 8; waiting on a push (this session could not push to gulkily/v3), deploy, and Ilya's replay on his iPhone. Branch `plans/instant-taps` from `main` at `5ffe2b0`. Last session: 2026-12-08 (Eastern).

## Reuse inventory

Read at `5ffe2b0`. Each item re-checks its own part before planning.

- `public/service_worker.js`: network-first navigation, kept copies (`navCopyTarget`, `keepCopy`), instant launch, offline fallbacks (`offlineFallback`, `supportsOfflineNavigation`), snapshot and update download.
- `public/assets/nav_cached_copy.js`: lists navbar paths for kept copies; skips addresses with a query string.
- `public/assets/offline_reader.js`, `sql-wasm.js`: the offline reader already renders the board and threads from `snapshot.sqlite3` in the browser.
- `/offline/snapshot.sqlite3` (1.4 MB on zenmemes.com, 2026-12-08) and `/offline/update.sqlite3`.
- [Nav speed checklist](./nav_speed_checklist.md): earlier cycles `nav_quick_wins` and `nav_cached_copy`; `nav_timing` was skipped.

## Items

- [ ] **1. `instant_taps`** (staged; estimate 0.85) — kept copies for every nav, π-menu and query-string address; an in-app page instead of Safari's error offline; in-page All/Liked switch. [Step 1](./instant_taps/instant_taps_step1_solution_assessment.md) · [Step 4](./instant_taps/instant_taps_step4_implementation_summary.md)
  - Status: built 2026-12-09 · PR not opened (no push access in that session) · merged — · deployed — · checked — · accepted —
- [ ] **2. `device_lists`** (staged; estimate 1.60 from `instant_taps` Step 1 Option C, logged as a future task 2026-12-08) — board, tag, Recent and Music lists render in the browser from the on-device database; server HTML stays the basic level.
- [ ] **3. `background_sync`** (staged) — download the snapshot on a first visit and apply updates in the background; new posts arrive as a notice, never a swap.
- [ ] **4. `device_pages`** (staged) — Calendar, Gallery, Users and thread pages from the device.
- [ ] **5. `tap_budget`** (one-shot) — a check that fails when a tap on a page the device holds takes over 100 ms, or when any page lands on a browser error page offline.
- MVP line: items 1–2.

## Decisions so far

- `instant_taps`: Option B now; Option C (lists from the device) logged as a future task, item 2 (2026-12-08).

- Reuse a kept copy and fetch a fresh one in the background; never swap the page on screen (2026-11-16, nav speed checklist).
- Basic-first stays: server-rendered HTML is the basic level, and reading from the device is the upgrade (2026-12-08).

## Open questions

1. ~~Which Rap Club page carries the All/Liked switch?~~ In code it is the Board and tag pages (`BoardViewOptions.php`); `/tracks/` has none. Ilya to confirm which page he meant (item 1).
2. Why the installed app opened offline to Safari's error: missing worker or something else? `instant_taps` Stage 7 now reports launches without a worker on `/offline/`; Ilya's next recording decides (item 1).
