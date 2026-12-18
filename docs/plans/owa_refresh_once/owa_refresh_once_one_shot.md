# Saving for offline runs once and keeps what arrives — one-shot

Cycle: `v3/owa_refresh_once`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](owa_refresh_once_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/owa_refresh_once`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/owa_refresh_once.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.25**

Status: implemented on `fix/owa-refresh-once`; [PR #697](https://github.com/gulkily/v3/pull/697) open, not merged or deployed. Next action: the maintainer merges and deploys; the next reader update (or a fresh install) should show SAVING, then READY.

Follows: [owa_install_fix](../owa_install_fix/owa_install_fix_one_shot.md) (PR #696, merged and deployed 2026-12-18).

## Request and authorization

After #696 the maintainer's installed app installed its worker. His first Offline Reading check (iPhone, 2026-12-18 05:27Z) said PARTIAL: "68 saved reader asset(s) missing; saved public snapshot missing", with eight page loads in the minute before taking 1.8–9.6 s. Opening it again later showed READY. Claude found two weaknesses and proposed this fix. The maintainer (00:31 ET): "Yes,, please one-shot to PR". Excluded: merging, deploying, dependency changes, read-model changes.

Feedback item: none matched (searched "partial", "refresh", "saving").

## Diagnosis

A first install saves only the reader shell; every page load then posts `refresh-offline-reader` (`pwa_registration.js`).

1. **No single-flight.** The worker starts a full refresh for every message, so eight page loads can run eight refreshes at once, each downloading about 70 files and the 1.7 MB snapshot over the same slow connection.
2. **All or nothing.** `refreshResources` waits for every file before it saves any. One failed request throws everything away, and the next refresh starts from zero. Content-hashed files never change, but are downloaded again anyway (`cache: "no-store"`).
3. **The page can't tell "saving" from "broken".** Offline Reading shows PARTIAL while a refresh is still running.

## Outcome and work type

Application change:

- **One refresh at a time.** A request that finds a refresh running joins it and gets its result.
- **Keep what arrives.** Each file is saved as soon as it downloads, at most six at a time. A content-hashed file already saved is not downloaded again. Pages are still saved last, after their required files, so a saved shell never points at missing scripts. An interrupted refresh resumes where it stopped.
- **Saving status.** The worker answers `reader-refresh-status` with files done and total. Offline Reading shows "SAVING" with "Saving for offline: n of N files" while one runs, and checks again when it ends.

Storage changes: none (no read-model table, column or index).

## Reuse decisions

- `refreshOfflineReader`, `refreshResources`, `fetchOfflineResource`: extended, not replaced. `OPTIONAL_RESOURCE` (images) and its skip rule stay.
- Content-hash test: `HASHED_ASSET` / `isHashedAsset` from owa_never_blank.
- Worker-to-page status: a `MessageChannel` reply, the same pattern as `nav-copy-status` and `late-page-wait`.
- Offline Reading: `setHealthStatus("checking", …)` styling already exists (`tool-details.css`); no new styles.

## Risks

- **A shell from a newer deploy saved with older assets.** Mitigation: pages are saved only after their required files; hashed names make mixing versions harmless.
- **The 15 s confirmation timeout on Offline Reading's Refresh button.** A joined refresh can take longer on a slow link. Mitigation: the status poll shows progress instead of failing; the button keeps its timeout.

## Concepts touched

None changed (offline reader refresh behavior; no concept entry describes its internals).

## Completion conditions

- Worker tests: two refresh requests at once fetch each file once; a failed required file keeps the files saved before it, and the next refresh skips them; a hashed file already saved isn't fetched; status reports done and total while running and "not running" after.
- Browser: Offline Reading shows SAVING with a count during a held refresh, then READY.
- Release: the maintainer's next fresh install (or a new reader version) shows SAVING, then READY, with no PARTIAL in between.

## Verification plan

`./v3 test --smoke OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest`; browser checks `owa_launch_bound`, `instant_taps`, `owa_instant_launch`. The full suite is not run (AGENTS.md).

Starting revision: `36eb512` (`main`); branch `fix/owa-refresh-once`.
Planning commit: `de7b367`. Completion commit: `820a905`.

## Study history

2026-12-18T05:35Z; scope v1; starting revision `36eb512`; reference R1, hashes not re-verified. Claude, single exposed rater (diagnosed before rating). Intake **0.25**.

- Closeout: retrospective scope assessment **0.25** (as estimated). Maintainer comfortable-fit judgment pending.

## Execution history

- 2026-12-18: branch `fix/owa-refresh-once` from `36eb512`; planning commit `de7b367`.
- Worker: `runReaderRefresh` keeps one refresh promise with `done`/`total`; `refresh-offline-reader` joins a running one (and skips the version check then); new `reader-refresh-status` message. `refreshResources` now runs six downloads at a time, saves each file as it arrives, skips content-hashed files already saved, and saves the pages last. `refreshOfflineReader` counts the snapshot as one more step. The install's update path calls `refreshOfflineReader` directly, unchanged.
- Offline Reading: when not ready and a save is running, SAVING with "Saving for offline: n of N files", rechecked every 2 s. If no save is running on a first check, it asks the worker to start one, once per page view.
- Correction during the browser check: the first version asked the worker for progress straight after asking it to start; the worker checks the reader version first, so the answer said "not running" and the page settled on PARTIAL. The page now treats a just-requested save as running and looks again in 2 s.

## Outcome

Delivered as planned. Page loads no longer start parallel saves; an interrupted save resumes without downloading saved files again; Offline Reading says SAVING with a count while one runs.

Limitations: not verified on the maintainer's iPhone or in WebKit (the change uses no engine-specific API beyond those #696 verified). If a save fails outright, Offline Reading still shows PARTIAL with the missing files, as before.

## Verification

- `./v3 test --smoke OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest LocalAppSmokeTest`: 577 run, 577 passed. New: two refresh requests at once share one refresh and fetch each file once, with progress reported while running and "not running" after; a failed required file keeps the files saved before it, the shell isn't saved, and the retry fetches only the missing file. Both fail against the old worker (it doesn't answer the status message).
- Browser (Chrome, `tests/browser/owa_launch_bound.mjs`): fresh install with the worker's snapshot download held 6 s; Offline Reading shows SAVING, never PARTIAL, then READY. `owa_instant_launch`, `instant_taps`, `owa_resume`, `nav_cached_copy` ok.
- The full suite was not run (AGENTS.md).

## Final review

Diff: `public/service_worker.js` (refresh), `public/assets/offline_health.js` (status), tests. No new flag, route, dependency or server storage. Storage changes: none. UI copy: one status word and one sentence, shown only while saving.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
