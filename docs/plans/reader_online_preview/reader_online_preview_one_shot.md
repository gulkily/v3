# Threads open as themselves online, and the reader says Offline only offline — one-shot

Cycle: `v3/reader_online_preview`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](reader_online_preview_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/reader_online_preview`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/reader_online_preview.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.20**

Status: implemented on `fix/reader-online-preview`; [PR #700](https://github.com/gulkily/v3/pull/700) open, not merged or deployed.

Follows: [owa_never_blank](../owa_never_blank/owa_never_blank_step4_implementation_summary.md) (its Stage 7 note: a reader route opened for the first time shows the offline reader).

## Request and authorization

The maintainer, 2026-12-18 01:46 ET: "a lot of the time when I'm already in online mode, when I click through to a thread, it displays the offline mode banner at the top." Claude offered A (pre-save threads linked from the page while idle), B (no offline banner when online) and C (swap to the server page when it lands), recommending A + B; C goes against his rule of never swapping the shown page. The maintainer (01:48 ET): "Please go ahead with both" (this cycle as A + B, and `snapshot_retry`). Excluded: C, merging, deploying, dependency and read-model changes.

Feedback item: none matched (searched "offline banner", "offline mode").

## Diagnosis

Since owa_never_blank, the installed app answers a thread it holds no copy of with the offline reader at once. The reader always shows its mode bar ("Offline", "Outbox"), even online. Idle pre-saving (`warmNavCopies`) covers only navbar pages and the board's view links, so most thread taps miss.

## Outcome and work type

Application change, installed app only (**Installed app opens instantly** flag):

- **A. Pre-save linked threads.** When the phone is idle after a page loads, `nav_cached_copy.js` adds up to 12 thread links from the page to the existing idle request; the worker accepts thread addresses in instant mode and saves them one at a time with their assets, skipping copies under 5 minutes old, inside the existing 24-page limit per run. A tap on such a thread opens the real thread page from the phone.
- **B. Offline bar only offline.** The reader's mode bar shows when the phone is offline and hides when it is online, following the browser's `online`/`offline` events.

Storage changes: none.

## Reuse decisions

`warmNavCopies`, `keepCopy`, `NAV_COPY_WARM_LIMIT`, `NAV_COPY_FRESH_MS` and the `warm-nav-copies` message (instant_taps); `viewLinks` pattern in `nav_cached_copy.js`; the reader's `showOfflineMode` and `data-role="offline-mode-bar"`.

## Risks

- **Data use on a phone.** Up to 12 thread pages per page view, one at a time, while idle; copies under 5 minutes old are skipped, and a dropped connection stops the run.
- **A reader Like made online waits in the Outbox** until the phone reconnects (the reader sends queued work on the `online` event). With the bar hidden this is less visible. Not in scope; listed as a follow-up.

## Concepts touched

[Kept page copies](../../concepts/kept_page_copies.md): changed (threads linked from the page are pre-saved).

## Completion conditions

- Worker test: thread addresses passed as extras are saved in instant mode and refused without it; other extras still need a navbar path.
- Browser: after the board loads and the phone is idle, a linked thread is kept; with the server stalled, tapping it opens the real thread page, not the reader. In the reader, the mode bar is hidden online and shown offline.

## Verification plan

`./v3 test --smoke OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest`; browser checks `owa_launch_bound`, `instant_taps`, `nav_cached_copy`, `owa_instant_launch`. Full suite not run.

Starting revision: `d1183a5` (`main`); branch `fix/reader-online-preview`.
Planning commit: `821cf1d`.

## Study history

2026-12-18T07:10Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.20**.

- Closeout: retrospective scope assessment **0.30** (two pre-existing flaky checks found; one fixed, one filed). Maintainer judgment pending.

## Execution history

- 2026-12-18: branch from `d1183a5`; planning commit `821cf1d`.
- A: `nav_cached_copy.js` adds up to 12 `/threads/<id>` links from the page to the idle `warm-nav-copies` request; `warmNavCopies` accepts them when the instant-launch marker is present. B: the reader's `showOfflineMode` shows the mode bar only while `navigator.onLine === false`, following `online`/`offline` events.
- Pre-existing flaky check fixed (maintainer's rule): `owa_launch_bound.mjs` failed about 1 in 6 on `main` because the owa_resume lookup's 150 ms limit sometimes ran out while the worker was busy, so the launch stayed on `/`. The limit is now 400 ms (`templates/layout.php`); it only applies to a launch with a page to return to. The check also waits for the document instead of `load`, since under a stall an image may never load. After both: 10 of 10 passes.
- Correction caused by A: the trickling-thread step used a thread linked from the board, which A now pre-saves; it uses an unlinked thread address instead.
- Pre-existing flaky check filed, not fixed: `nav_cached_copy.mjs` fails 4 of 8 on `main` at two steps this change doesn't touch (that check doesn't run as the installed app, so A is off there). Filed as PF-20261218-B01 with the evidence; branch rate 2 of 8, the same as `main`.

## Verification

- `./v3 test --smoke OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest FastNavigationLayoutTest LocalAppSmokeTest`: 580 run, 580 passed. New: idle pre-saving keeps threads linked from the page in the installed app, and leaves them alone outside it.
- Browser `owa_launch_bound.mjs` (10 of 10): a thread linked from the board is kept while idle and, with the server stalled, opens as the thread page; on a reader page the Offline bar is hidden online, shown offline, hidden again online. `owa_instant_launch`, `instant_taps`, `owa_resume`, `open_beside_offline` ok. `nav_cached_copy` flaky as on `main` (PF-20261218-B01).
- Not checked on the iPhone. Full suite not run.

## Outcome

Delivered A + B. Follow-ups: PF-20261218-B01; a Like made in the reader while online still waits in the Outbox until the phone reconnects (not filed yet; offered to the maintainer).

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
