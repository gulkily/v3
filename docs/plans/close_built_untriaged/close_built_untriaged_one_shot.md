# Close untriaged backlog items that are already built

Cycle: `v3/close_built_untriaged`. Mode: one-shot. [Plans](../README.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/close_built_untriaged.md)

**Cycle estimate: 0.15** (single exposed Claude rater, after the sweep report; no pristine intake score).

Status: locally verified. Review pending.

Original request: Ilya, 2026-11-24, on the Backlog page: the backlog seems to hold a lot of things that are already done, and he didn't know what to do about it. On 2026-12-10 he picked "Sweep for already-done items" from a ranked backlog list ("check each untriaged item against the code and close the built ones in one PR").
Authorization: that pick, 2026-12-10. It authorizes this status sweep through an open PR. Excluded: merging, deploying, code changes, items created on or after 2026-12-01 (the daily triage reads those fresh), and changing PARTLY or OPEN items beyond a note.
Claim: not posted; zenmemes.com was unreachable from this session.
Outcome and work type: records only. Every untriaged item created before 2026-12-01 (271) was checked against main; 11 that are fully built move to `done`, 5 get a dated note and stay open, and the 45 partly built ones are listed in the completion record with what exists.
Storage changes: none.

Approach and risks: a Claude sweep read each item's Request, Done when and Notes, then searched src/, public/, templates/, resources/, scripts/, tests/, docs/plans/ and git history (Feedback trailers, PR merges, pickaxe) for the implementation. Verdicts: BUILT only when the code meets the request as written; otherwise PARTLY or OPEN. Closed items keep `Evidence: deployed` (each was merged before 2026-12-01; no production look recorded). Three built items sit behind site flags that are off by default (F40, F60, F61); they stay open with a note, because whether the feature is on where the maintainer wants it is his call. Risk: an item closed on a wrong verdict; each note names the evidence and says to reopen it.
Reuse decisions: the existing item format, `./v3 feedback check`/`index`, and the completion-record format of docs/feedback/triage/2026-12-09_completion_applied.txt.
Completion conditions: the 11 items read `done` with a dated note; `./v3 feedback check` reports 0 problems; the index is regenerated.
Starting revision and branch: `756ed5a8252ee9196346200436a317d386b30412`, `chore/close-built-untriaged`.

## Verification and closeout

- Sweep: 271 untriaged items created before 2026-12-01 checked; 14 built, 45 partly built, 212 open. Full list in [the completion record](../../feedback/triage/2026-12-11_built_sweep_applied.txt).
- 11 items moved to `done` (Evidence deployed) with a dated note naming the evidence; 5 got a note and stay open (3 built behind off-by-default flags, 2 partly built whose main ask may be met).
- `./v3 feedback check`: 493 items, 0 problems (45 pre-existing review notices). `./v3 feedback index` regenerated `docs/feedback/README.md`.
- `./v3 test --smoke FeedbackItemCheckTest FeedbackBacklogTest`: 529 of 529 passed. The full suite was not run.
- Counts after: 11 blocked, 142 done, 328 untriaged.

*— Claude · 2026-12-11 UTC*
