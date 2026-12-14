Cycle: `v3/discoveries_checklist_setup`; Mode: one-shot (documentation-only); Record/index: [plans index](../README.md). Epic: [Discoveries checklist](../discoveries_checklist.md).

Debug mode: enabled (repository marker `.railspike_debug_on`); log [discoveries_checklist_setup_debug_log.md](discoveries_checklist_setup_debug_log.md).

Effort study: `railspike-effort` / `v3/discoveries_checklist_setup`; host ledger [discoveries_checklist_setup.md](../effort_ledger/discoveries_checklist_setup.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.05**

Status: complete; committed locally on `discoveries-checklist`, not pushed.

Original request: "let's make an epic, please" (2026-12-14), after the front_page_discoveries Step 1, the "Call it" mockup (predict, reveal, steer) and the question of which discovery kinds to run.

Authorization: the maintainer's message on 2026-12-14 asks for an epic. Railspike makes writing an epic checklist a documentation-only one-shot. Exclusions: no application, test or CI change; no item starts; the front_page_discoveries Step 1 and its mockups stay uncommitted drafts until approved.

Outcome and work type: documentation only. Authorized paths: `docs/plans/discoveries_checklist.md`, this record, its index entry, ledger and debug log. Reader outcome: anyone resuming sees the next item and its step first, then every item with a stable number, mode lean, estimate and status, plus the decisions and open questions from the 2026-12-14 conversation.

Approach and risks:
- Follow `docs/railspike/docs/workflow/epic_checklist.md` and its template, in the house style of `docs/plans/three_taps_checklist.md`.
- **Risk:** item 1's Step 1 and the mockups are uncommitted on local branch `plans/front-page-discoveries`. Impact: those links resolve only once Step 1 is approved and committed. Recorded in Resume here.
- **Risk:** the maintainer named no MVP line or approver. Approver: the maintainer, no delegation. The MVP line is proposed and listed as an open question.

Reuse decisions: the epic template; the three_taps checklist's layout.

Completion conditions: the checklist follows the template's rules; every local link resolves except the noted pending Step 1 and mockups.

Concepts touched: none.

Verification and recovery plan: check file scope with `git diff --stat`; resolve local links with a script; runtime checks are inapplicable. Recovery: revert the commit.

Starting revisions and branch: `discoveries-checklist` from `origin/main` at `1eb56a7`.

Planning commit: `420361d` (record only, before the checklist was written).

Study history:
- 2026-12-14 UTC, intake and execution entry: **0.05**, before writing. Claude, single exposed rater (wrote item 1's Step 1). Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-14 UTC: wrote `docs/plans/discoveries_checklist.md` from the template: Resume here, reuse inventory, seven items with mode leans and estimates, a proposed MVP line (items 1–5), the maintainer's decisions from the conversation, six open questions and three later candidates.
- 2026-12-14 UTC: added a back-link to the checklist in item 1's uncommitted Step 1 draft (outside this commit).

- 2026-12-14 UTC, new request within scope: the maintainer liked the 24-hour front page and "your agent runs tonight", and liked Fork it's concept but not its execution. Disposition: recorded in the same checklist, a documentation-only change within this cycle's authorized path: items 8 and 9, three decisions, two open questions, and the unpicked brainstorm under Later.
- 2026-12-14 UTC, new request within scope: "please save forking as the last step, subject to refining". Disposition: item 9 marked last, with the starting design recorded as subject to refining. Item numbers unchanged (stable IDs).
- 2026-12-14 UTC, new request within scope: "let's add this to our epic" (offline discoveries page). Item 10 added between items 5 and 8 in the list, numbered next free; item 1's status and Resume here updated after its Step 1 and Step 2 approvals.

Outcome: delivered as planned.

Verification: `git diff --stat` shows only authorized paths. A link check resolves every local link in the working tree; the Step 1 and mockup links resolve in this commit only after item 1's Step 1 is approved and committed, as Resume here says. Every reuse-inventory path exists at `1eb56a7`. Runtime and test checks are inapplicable to documentation-only work.

Final review: the checklist follows each rule in `docs/railspike/docs/workflow/epic_checklist.md`. No application, test or CI files changed.

Commit/merge/publication status: completion commit on local branch `discoveries-checklist`; not pushed, no PR.

*Claude Opus 5.5 (claude-opus-5-5), 2026-12-14 UTC*
