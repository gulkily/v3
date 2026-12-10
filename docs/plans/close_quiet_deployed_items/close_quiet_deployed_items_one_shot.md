# Close quiet deployed backlog items

Cycle: `v3/close_quiet_deployed_items`. Mode: one-shot. [Plans](../README.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/close_quiet_deployed_items.md)

**Cycle estimate: unavailable. No verified R1 estimate was captured at intake.**

Status: locally verified. Review pending.

Original request: Ilya by voice, 2026-12-09, while getting a handle on stalled work: "I don't want the stuff that's already completed. Like, if it's been merged and nothing's happened on it for like a day, then it's probably done." Then: make that the first PR, updating the items marked blocked that were merged more than a day ago.
Authorization: that request. It authorizes this status sweep through an open PR. Excluded: merging, deploying, code changes, untriaged items.
Outcome and work type: records only. 69 backlog items move from `blocked` to `done`; the backlog stops listing built work as stalled.
Storage changes: none.

Approach and risks: close items with `Workflow: blocked`, `Evidence: deployed` and no item-file change since before 2026-12-08. Keep `Evidence: deployed` (no production look was recorded). Hold back `locally-verified` items, items touched 2026-12-08 or later, and PF-20261111-B17, whose last live recheck recorded its Done when as unmet. Risk: an item that needed the maintainer's look is closed unlooked; each note says to reopen it if it misbehaves.
Reuse decisions: the existing item format, `./v3 feedback check`/`index`, and the completion-record format of `docs/feedback/triage/2026-11-24_completion_applied.txt`.
Completion conditions: the 69 items read `done` with a dated note; `./v3 feedback check` reports 0 problems; the index is regenerated.
Starting revision and branch: `4da8ad7a854299666bf99ba38690fb560e035057`, `chore/close-quiet-deployed-items`.

## Verification and closeout

- `./v3 feedback check`: 481 items, 0 problems (45 pre-existing review notices).
- `./v3 feedback index` regenerated `docs/feedback/README.md`.
- `./v3 test --smoke FeedbackItemCheckTest FeedbackBacklogTest`: 529 of 529 passed. The full suite was not run.
- Counts after: 9 blocked, 131 done. Full list in [the completion record](../../feedback/triage/2026-12-09_completion_applied.txt).

*— Claude · 2026-12-10 UTC*
