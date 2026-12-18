# A missing saved snapshot is retried and its failure named — one-shot

Cycle: `v3/snapshot_retry`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](snapshot_retry_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/snapshot_retry`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/snapshot_retry.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.15**

Status: implemented on `fix/snapshot-retry`; [PR #699](https://github.com/gulkily/v3/pull/699) open, not merged or deployed. Next action: after deploy, open Offline Reading on the iPhone; it should save the snapshot or name why it can't.

Follows: [owa_refresh_once](../owa_refresh_once/owa_refresh_once_one_shot.md) (PR #697, deployed).

## Request and authorization

The maintainer's Offline Reading report, 2026-12-18 06:46Z (iPhone, after deploying #697 and #698): PARTIAL, "saved public snapshot missing", with all 68 reader files saved. He added that the page showed SAVING first, then PARTIAL. The published snapshot answers 200 (1.7 MB in 0.5 s from a separate machine). Claude proposed this fix; the maintainer (01:48 ET): "Please go ahead with both" (this cycle and `reader_online_preview`). Excluded: merging, deploying, dependency changes, read-model changes.

Feedback item: none matched (searched "snapshot missing", "snapshot").

## Diagnosis

`refreshSnapshot` (`public/service_worker.js`) swallows a failed snapshot download ("a snapshot is optional"). `refreshOfflineReader` then stores the reader revision anyway. Every later request compares revisions, finds them equal and answers "unchanged", so nothing tries the snapshot again until a deploy changes the revision, Offline Reading's own request included. Nothing records why the download failed.

## Outcome and work type

Application change:

- **Retry until saved.** A refresh that ends without any saved snapshot doesn't store the revision. A non-forced refresh request also runs when the revision matches but no snapshot is saved.
- **Name the failure.** The last snapshot download error (time, HTTP status or error text) is kept beside the snapshot in the reader cache and cleared on success. Offline Reading shows it in Saved archive while the snapshot is missing, and the copyable report includes it.

Storage changes: none (no read-model table, column or index; one browser cache entry).

## Reuse decisions

`refreshSnapshot`, `refreshOfflineReader`, `storeRevision`, the `refresh-offline-reader` message, and Offline Reading's `setCheck` rows; the error record uses the reader cache like `REVISION_KEY`.

## Risks

- **A snapshot that never downloads on a device retries on every page load.** Impact: repeated 1.7 MB attempts. Mitigation: the single-flight refresh (#697) keeps it to one at a time, and the named error shows the cause.

## Concepts touched

None.

## Completion conditions

Worker test: a failed snapshot leaves the revision unstored and an error recorded; the next ordinary request refreshes instead of "unchanged"; a later success saves the snapshot, stores the revision and clears the error. Offline Reading shows the error row while the snapshot is missing.

## Verification plan

`./v3 test --smoke OfflineNavigationWorkerTest`; browser check `owa_launch_bound` (Offline Reading flow). Full suite not run.

Starting revision: `d1183a5` (`main`); branch `fix/snapshot-retry`.
Planning commit: `61931b2`.

## Study history

2026-12-18T06:55Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.15**.

- Closeout: retrospective scope assessment **0.15** (as estimated). Maintainer judgment pending.

## Execution history

- 2026-12-18: branch from `d1183a5`; planning commit `61931b2`.
- Worker: `refreshSnapshot` returns whether a snapshot is saved (new or kept), records a failure at `/__offline_snapshot_error__` (time and HTTP status or error), and clears it on success. `refreshOfflineReader` stores the revision only when a snapshot is saved. The `refresh-offline-reader` message answers "unchanged" only when a snapshot is saved and the revision matches.
- Offline Reading: a "Last snapshot download" row in Saved archive while no snapshot is saved; the copyable report includes it.
- Three existing revision tests used a 404 snapshot incidentally; they now serve a snapshot, since a save without one is no longer complete. Their assertions are unchanged.

## Outcome

Delivered as planned. A device without a saved snapshot tries again on its next page load or Offline Reading visit, and Offline Reading says why the last download failed.

Not known: why the maintainer's phone failed to download the snapshot. After deploying, his Offline Reading will name it if it happens again.

## Verification

- `./v3 test --smoke OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest`: 578 run, 578 passed. New `testAFailedSnapshotIsRetriedAndItsFailureNamed` (fails on the old worker).
- Browser (`owa_launch_bound.mjs`): saved snapshot removed and its download answering 500; Offline Reading shows PARTIAL with "HTTP 500" named; with the server answering again, the next visit reaches READY and the failure row is gone. `owa_instant_launch`, `instant_taps`, `owa_resume`, `nav_cached_copy` ok.
- Not checked on the iPhone. Full suite not run.

## Final review

Diff: `service_worker.js` (snapshot result, error record, revision gate), `offline_health.js` (one row), tests. Storage changes: none. UI copy: one diagnostic row, shown only when something is wrong.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
