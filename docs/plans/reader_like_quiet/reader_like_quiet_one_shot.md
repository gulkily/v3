# Offline reader Like says nothing — one-shot

Cycle: `v3/reader_like_quiet`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](reader_like_quiet_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/reader_like_quiet`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/reader_like_quiet.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.03**

Status: implemented on `fix/reader-like-quiet`; [PR #698](https://github.com/gulkily/v3/pull/698) open, not merged or deployed.

## Request and authorization

The maintainer, 2026-12-18 00:56 ET, with a screenshot of "Like queued. Open Tools → Outbox to review it." after tapping Like in the offline reader on his iPhone: "Please get rid of this message. It's not necessary and also makes the page jump. Period. Please log this in our efforts against over-verbalization so that we have another data point for that." Authorizes a one-shot to a PR. Excluded: merging, deploying, changing when a Like is sent.

Feedback item: none matched (searched "Like queued", "Outbox to review").

## Outcome and work type

Application change: a Like in the offline reader shows no status message when it is queued. The button already turns to "Liked" (pressed), which is the feedback. A failure still shows its message. Logged as a data point in [ui_copy_audit_checklist.md](../ui_copy_audit_checklist.md).

Storage changes: none.

## Reuse decisions

The reader's Like button (`offline_reader.js`, `queue-offline-like`) keeps its "Liked" state; the error path through `setStatus` is unchanged.

## Risks

- A member may not know a Like made offline waits in the Outbox. Accepted by the maintainer ("not necessary"); the Outbox still lists it.

## Concepts touched

None.

## Completion conditions

Tapping Like in the reader turns the button to "Liked" with no status line and no page movement; a failed queue still shows its error.

## Verification plan

Search for the removed text in tests; `./v3 test --smoke`; browser check that drives the reader's Like if one exists, otherwise a focused check of the status element. Full suite not run.

Starting revision: `c706551` (`main`); branch `fix/reader-like-quiet`.
Planning commit: `3e5dda0`.

## Study history

2026-12-18T06:00Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.03**.

- Closeout: retrospective scope assessment **0.05** (the pre-existing browser-test fix). Maintainer judgment pending.

## Execution history

- 2026-12-18 00:57 ET: the maintainer added that he was offline when he tapped Like, so queuing was correct; only the message goes. Claude's earlier idea of sending immediately when online is dropped.
- `public/assets/offline_reader.js`: the reader's `onQueueReaction` no longer calls `setStatus` on success; failures still do.
- Pre-existing failure fixed (AGENTS.md / maintainer rule): `tests/browser/absent_retraction_snapshot.cjs` timed out on `main` at its snapshot-failure step. Its stub page didn't load `failure_details.js`, so the reader's error handler threw on `window.ForumFailureDetails` and the status stayed on "Loading". The real reader page loads it. The stub page now loads it too.
- Logged as an over-verbalization data point in [ui_copy_audit_checklist.md](../ui_copy_audit_checklist.md).

## Verification

- `./v3 test --smoke OfflineSnapshotThreadPresentationTest`: 527 run, 527 passed.
- `node tests/browser/absent_retraction_snapshot.cjs`: 16 passed (failed on `main` before the stub fix). It clicks the reader's Like through a stubbed queue, so it doesn't drive the real Outbox.
- Not checked on the maintainer's iPhone. Full suite not run.

## Outcome

Delivered: tapping Like in the offline reader changes only the button. Storage changes: none.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
