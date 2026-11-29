Cycle: `v3/basic_first_checklist_setup`; Mode: one-shot (documentation-only); Record/index: [plans index](../README.md). Epic: [basic-first checklist](../basic_first_checklist.md).

Debug mode: enabled (repository marker `.railspike_debug_on`); log [basic_first_checklist_setup_debug_log.md](basic_first_checklist_setup_debug_log.md).

Effort study: `railspike-effort` / `v3/basic_first_checklist_setup`; host ledger [basic_first_checklist_setup.md](../effort_ledger/basic_first_checklist_setup.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.10**

Status: complete; merged to `main` through the recovery PR (see execution history).

Original request: "i would like to have option b, please,, which i think means an epic?" After the Railspike upgrade: "yes please rewrite".

Authorization: the maintainer's message on 2026-11-29 UTC asks to rewrite the basic-first checklist to the Railspike `v0.7.0-beta.2` epic template. Railspike makes writing an epic checklist a documentation-only one-shot. Exclusions: no application, test or CI change; no item starts; the epic's Step 1 (`basic_welcome`) stays an uncommitted draft until approved.

Outcome and work type: documentation only. Authorized path: `docs/plans/basic_first_checklist.md`, plus this record, its index entry, ledger and debug log. Reader outcome: anyone resuming the epic sees the next item, its step and branch first, then every item with a stable number, mode lean, estimate and layered status.

Approach and risks:
- Follow `docs/railspike/docs/workflow/epic_checklist.md` and its template. Keep the item list and estimates from the earlier draft; add Resume here, Approver, MVP line, Decisions so far and Open questions.
- **Risk:** the checklist links the epic's Step 1, which is not committed yet. Impact: one link resolves only on the branch where Step 1 is approved. Recorded in the checklist.
- **Risk:** the maintainer did not name an approver or MVP line. Approver: the maintainer, with no delegation. The MVP line is recorded as proposed, items 1–5, and listed as an open question.

Reuse decisions: the epic template in `docs/railspike/docs/workflow/epic_checklist.md`; the house checklist style of `docs/plans/pledges_checklist.md`.

Completion conditions: the checklist follows the template's rules (Resume here first, stable IDs, mode leans, layered status, approver, MVP line, links both ways); every relative link resolves except the noted pending Step 1.

Concepts touched: none.

Verification and recovery plan: check file scope with `git diff --stat`; resolve local links with a script; runtime checks are inapplicable. Recovery: revert the commit.

Starting revisions and branch: `basic-first-checklist` from `railspike-v0.7.0-beta.2` at `5b434c101` (PR #466, unmerged), itself from `origin/main` `50b8821`.

Planning commit: `1cbb20379` (plan only, before the checklist was written).

Study history:
- 2026-11-29 UTC, intake and execution entry: **0.10**, before writing. Claude, single exposed rater (wrote the earlier draft). Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-11-29 UTC: rewrote `docs/plans/basic_first_checklist.md` to the epic template. Kept the seven items, their names and estimates from the earlier uncommitted draft. Added Resume here, Approver, mode leans, per-item status lines, the MVP line, Decisions so far, Open questions and Later, not planned.
- 2026-11-29 UTC: the Step 1 link points to its folder location after approval, `basic_welcome/`, as the approval commit gate requires; Resume here says so.

- 2026-11-29 UTC, new request within scope: "please assess which ones can be one-shot and not and record in checklist". Disposition: done in the same checklist, a documentation-only change within this cycle's authorized path; PR #467 was still open. Items 3 and 4 changed from staged to one-shot; each item now gives its reason.

- 2026-11-29 UTC, recovery: PR #467 was merged into its base branch `railspike-v0.7.0-beta.2` after that branch had already merged into `main` (#466), so this cycle's commits never reached `main`. The maintainer asked to "merge it into main and handoff". The four commits were cherry-picked onto `basic-first-checklist-main` from `origin/main` `e259fae4f`; the plans index conflict was resolved by keeping both new lines. Resume here now names branch `basic-welcome` for the Step 1 draft.

Outcome: delivered as planned. The epic's Step 1 and its ledger and debug log stay uncommitted on local branch `basic-welcome-plan` until "Approved Step 1".

Verification: `git diff --stat` shows only authorized paths. A link check found every local link resolves except the pending Step 1 link. Runtime and test checks are inapplicable to documentation-only work.

Final review: the checklist follows each rule in `docs/railspike/docs/workflow/epic_checklist.md`. No application, test or CI files changed.

Commit/merge/publication status: first written on branch `basic-first-checklist` (PR #467, merged into the Railspike branch only); recovered on `basic-first-checklist-main` and merged to `main`.

*Claude Opus 5.5, 2026-11-29 UTC*
