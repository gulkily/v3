# Saving for offline runs once and keeps what arrives — one-shot

Cycle: `v3/owa_refresh_once`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](owa_refresh_once_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/owa_refresh_once`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/owa_refresh_once.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.25**

Status: planned on `fix/owa-refresh-once`; next permitted action: implement.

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
Planning commit: pending.

## Study history

2026-12-18T05:35Z; scope v1; starting revision `36eb512`; reference R1, hashes not re-verified. Claude, single exposed rater (diagnosed before rating). Intake **0.25**.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
