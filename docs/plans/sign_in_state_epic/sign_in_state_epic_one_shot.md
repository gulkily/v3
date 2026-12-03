Cycle: `v3/sign_in_state_epic`; Mode: one-shot (documentation only); Record/index: [this record](./sign_in_state_epic_one_shot.md) · [plans index](../README.md)
Debug mode: enabled ([log](./sign_in_state_epic_debug_log.md))
Effort study: `railspike-effort` / `v3/sign_in_state_epic`, protocol P2, reference R1 ([ledger](../effort_ledger/sign_in_state_epic.md))
Extended estimates: enabled

**Cycle estimate: 0.05**

Status: written; next permitted action: maintainer review.

Original request: "if i visit this page through /account/key, its results will probably change, right? please write the epic for this whole thing" (2026-12-03).

Authorization: the maintainer asked for the epic on 2026-12-03. Scope: `docs/plans/sign_in_state_checklist.md`, this record, its index line, ledger and debug log. Excluded: application source, tests, and approval of any item.

Outcome and work type: documentation. A reader opening a new chat finds what is next, what each cycle delivers, and what is still undecided about sign-in state.

Approach and risks: follow `docs/railspike/docs/workflow/epic_checklist.md`. Source: the [problem definition](../sign_in_readout/sign_in_state_problem_definition.md), the [readout record](../sign_in_readout/sign_in_readout_one_shot.md) and the unapproved draft Step 1 of `v3/sign_in_state`, whose option B this checklist lays out. Risk: the checklist reading as approval. It says it approves nothing, and every mode is a lean.

Reuse decisions: the template in `epic_checklist.md`; `docs/plans/agent_setup_checklist.md` as the house example.

Completion conditions: the checklist exists, links resolve, `git diff --check` is clean, and only documentation paths changed.

Concepts touched: none changed. Sign-in readout is referenced.

Verification plan: links and file scope. Runtime checks are inapplicable.

Starting revision and branch: `origin/main` after PR #537; branch `plans/sign-in-state-epic`.

Planning commit: `2e03f66e`.

Study history: 2026-12-03 intake **0.05**, single exposed Claude rater. Closeout: retrospective **0.05**.

Dated execution history:

- 2026-12-03: checked that Account signs a stored key in again on load (`data-auth-in-place`, `private_site_auth.js`), which is why item 2 exists.
- 2026-12-03: wrote [the checklist](../sign_in_state_checklist.md) with seven items.

Outcome: the checklist. It approves nothing.

Verification: links checked by script; `git diff --check` clean; only `docs/plans/` changed. Runtime checks inapplicable.

Commit/merge/publication status: completion commit pending at the time of writing; branch `plans/sign-in-state-epic`; no PR.

*— Claude · 2026-12-03 UTC · Model: claude-fable-5-2*
