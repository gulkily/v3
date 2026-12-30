# Railspike debug log — speaker_byline

## 2026-12-30 UTC — Step 1

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `docs/workflow/step1_solution_assessment.md`, Structure ("Original Query first"): the request arrived as three messages and a screenshot; keeping them in order shows how the exception list entered the scope. Retain.
- `AGENTS.md`, Read-model schema changes ("Storage changes: line"): made Option C's possible first-line field visible as a stop-and-ask. Retain.
- `AGENTS.md`, Implementation standards ("inspect existing implementations"): found that `post_card.php` already draws a byline under the body for a merged run. Retain.

### Redundant/unnecessary instructions

- `step1_solution_assessment.md`, Guardrails ("no implementation details") against a request that asks for a word catalog in Step 1: the list is in the artifact as a draft appendix. Clarify whether requested reference data counts as implementation detail.
- `step1_solution_assessment.md`, about 600 words: not met, because of the requested catalog and the host fields. Same finding as `pollyanna_messages`. Clarify.

### Inapplicable instructions

- `step1_solution_assessment.md`, Next ("/new or /clear" reminder): this project commits drafts to main and continues in the same chat. Not used.
