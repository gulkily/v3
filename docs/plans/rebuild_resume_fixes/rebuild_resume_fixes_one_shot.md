# Rebuild resume fixes

Cycle: v3/rebuild_resume_fixes · Mode: one-shot · [Plans index](../README.md)
Debug mode: enabled (project marker)
Effort study: `railspike-effort` / `v3/rebuild_resume_fixes`; host ledger [rebuild_resume_fixes.md](../effort_ledger/rebuild_resume_fixes.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.2**

Status: planned; next permitted action: implement the three fixes.
Storage changes: none. No read-model table, column or index; one more `resume_` metadata row in a candidate only (deleted before validation). Task-queue database: none.

Original request: "can you please check the branch for commentary" → my summary of the three findings in the [review handoff](../rebuild_resume_review/rebuild_resume_review_one_shot.md), ending "Should I fix all three as a follow-up one-shot on `feat/rebuild-resume`, with a test for each?" → Ilya: "yes please" (2026-12-06).
Authorization: fix findings 1–3 of the review handoff as a one-shot, with a regression test each, on `feat/rebuild-resume` (open PR #576), and push. Excluded: other changes; the four signed-post test failures Codex saw at base (they pass here, 14/14, so there is nothing to reproduce).
Predecessors: [rebuild_resume Step 4](../rebuild_resume/rebuild_resume_step4_implementation_summary.md); [review handoff](../rebuild_resume_review/rebuild_resume_review_one_shot.md).
Branch: reuse `feat/rebuild-resume` (unmerged, PR #576 open) at `dc840d6d4`, as asked.
Feedback: no matching item.

## Approach and risks

1. **Wrong HEAD stamped.** The builder reads HEAD once when it starts (for a resumable build, the first attempt's HEAD, kept as a `resume_head` metadata row) and stamps that, not the HEAD at the end. A build that HEAD passed then fails the existing check (`ReadModelCandidateBehindHead`) and is built again by the existing paths. Also applies to one-off builds, where the bug started.
   - Risk: a no-Git repository stamps `no-git` either way; unchanged.
2. **Scratch lost or damaged.** On resume, every finished corpus phase must have a scratch entry. If one is missing, the builder starts the file over (drops the schema, forgets finished phases, deletes the scratch) under the lock it already holds, and says so in a progress line. The append checks the byte count and fails on a short write.
   - Risk: starting over loses work. Only when the scratch is missing or damaged, which is already a broken state.
3. **Late requeue.** `requeueClaimed(int $id, ?string $claimedAt = null)` matches the claim when given, like `markCompleted()`; the page slice passes its claim.

Reuse: `ReadModelCandidateBehindHead` and the handler's rebuild-again path; `ReadModelResumeScratch`; the `claimed_at` guard pattern of `markCompleted()` and `markFailed()`.
Concepts touched: read-model rebuild (stamp, recovery from a lost scratch), internal task queue (requeue guard); entries updated if their text changes.

## Completion and verification plan

- Finding 1: a commit landing just before the metadata write (the review's reproduction) is rejected, and the published file includes the new commit and matches a clean build. Also through a resumed attempt.
- Finding 2: missing scratch, and a truncated entry for a finished phase: the next attempt starts over and matches a clean build. The existing torn-tail test still passes. A short write throws.
- Finding 3: original and replacement claims with distinct times; a late requeue from the original leaves the replacement running with its claim and attempts, and it can finish.
- Smoke set plus touched tests; full suite not run. Push to `feat/rebuild-resume`.

## Study checkpoints

2026-12-06 — intake and execution entry, scope v1, R1/P2. Projection **0.2**. Exposed: the review's findings and reproductions were read before rating. Single Claude rater.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
