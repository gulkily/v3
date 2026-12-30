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

## 2026-12-30 UTC — Step 2

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step2_feature_description.md`, Shared component inventory: found that `post_card.php` already has an after-body byline place and that `browser_signing.js` copies the server's byline, so no second renderer is needed. Retain.
- `step2_feature_description.md`, Risks ("earliest validation, mitigation before Step 3"): surfaced the merged-run case, which the Step 1 discussion missed. Retain.
- `step2_feature_description.md`, Known user or environment: named the iPhone SE check. Retain.

### Redundant/unnecessary instructions

- `RAILSPIKE.md`, Approval commit gate ("host feature branch"): this project commits plans on main. Same finding as `pollyanna_messages`. Clarify.

### Uncertain assessments

- Step 1 was approved with its open questions unanswered. No instruction says whether Step 2 may carry them as stated assumptions. I did so and labeled them. Suggest a line in `step1_solution_assessment.md`, Next.

## 2026-12-30 UTC — Step 3

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step3_development_plan_do.md`, "Canonical components/API contracts touched" per stage: made each stage name the one place it changes (`$metaLine`, the continuation flags). Retain.
- `step3_development_plan_do.md`, known user or environment stage: produced Stage 5, the iPhone SE check after deploy. Retain.
- `step3_development_plan_before.md`, reconcile requests against Step 2: caught that the offline reader is outside the approved scope, so it went to Enhancement Requests and not into a stage. Retain.

### Redundant/unnecessary instructions

- `step3_development_plan_after.md` item 6 ("keep the Step 3 draft uncommitted") conflicts with this project's practice of committing drafts to main marked awaiting approval. Clarify for such hosts.

### Uncertain assessments

- Stage estimates of 0.05 to 0.10 for a 0.35 cycle: the stage values add to the cycle value by chance. The instructions say not to sum them; a reader may still read them as fractions.

## 2026-12-30 UTC — Step 4

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step4_implementation_do.md`, Stage Boundary Protocol (one commit per stage with its summary section): the Stage 3 record shows plainly that the stage needed no template change. Retain.
- `AGENTS.md`, Implementation standards ("inspect existing implementations"): at Stage 3 this found that the root card already prints its byline under the body. The same reading in Step 2 would have removed the stage. Suggest that the Step 2 inventory asks for the current output of each surface, not only its source path. Clarify.
- `AGENTS.md`, Tests (smoke set plus changed tests): the smoke set caught `testRegistryListsCurrentPublicFlags`. Retain.

### Redundant/unnecessary instructions

- `step4_implementation_do.md`, extended estimates per stage (original, revisions, retrospective): five stages of 0.02 to 0.09 each produced ten estimate lines for a 0.35 cycle. Suggest a threshold below which stage retrospectives are optional. Consolidate.

### Uncertain assessments

- Stage 5 cannot be completed by the agent (a check on the maintainer's phone after deploy). The instructions do not say whether the cycle closes with a pending stage. I marked the stage pending and the cycle "built, awaiting merge".
