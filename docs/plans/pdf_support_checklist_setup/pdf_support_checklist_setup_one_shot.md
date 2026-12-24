Cycle: `v3/pdf_support_checklist_setup`; Mode: one-shot (documentation-only); Record/index: [plans index](../README.md). Epic: [PDF support checklist](../pdf_support_checklist.md).

Debug mode: enabled (repository marker `.railspike_debug_on`); log [pdf_support_checklist_setup_debug_log.md](pdf_support_checklist_setup_debug_log.md).

Effort study: `railspike-effort` / `v3/pdf_support_checklist_setup`; host ledger [pdf_support_checklist_setup.md](../effort_ledger/pdf_support_checklist_setup.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.05**

Storage changes: none.

Status: plan written; next: write the checklist.

Original request: "we need to add support for pdf files to v3, please write an epic" (Ilya, 2026-12-24)

Authorization: the request asks for an epic. Railspike makes writing an epic checklist a documentation-only one-shot. Exclusions: no application, test or CI change; no item starts; no push, PR or merge.

Outcome and work type: documentation only. Authorized paths: `docs/plans/pdf_support_checklist.md`, this record, its index entry, ledger and debug log. Reader outcome: anyone resuming sees the next item first, then each item's scope, mode lean, estimate and status, and what the maintainer still has to decide.

Approach and risks:
- Follow `docs/railspike/docs/workflow/epic_checklist.md` and the layout of `docs/plans/code_untangling_checklist.md`.
- **Risk:** the request names no size limit, audience or first use. The checklist proposes answers and marks them as proposals.
- **Risk:** the unbuilt Outbox work (branch `plans/outbox-attachments`) plans a browser-side list of attachment types. The checklist names the overlap so the two don't build it twice.

Reuse decisions: the epic template. The audio attachment cycle is the model for the PDF items.

Completion conditions: the checklist follows the template's rules; local links and named paths resolve.

Concepts touched: none. Item 1 proposes "attachment kind".

Verification and recovery plan: check file scope with `git diff --stat`; resolve links and paths with a script. Runtime checks are inapplicable. Recovery: revert the commit.

Starting revisions and branch: `plans/pdf-support` from `origin/main` at `8f66035`.

Planning commit: pending.

Study history:
- 2026-12-24 UTC, intake and execution entry: **0.05**, after reading the audio and image code. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
