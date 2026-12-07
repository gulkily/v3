Cycle: v3/wait_page_design
Debug mode: enabled (project marker)

## 2026-12-07 UTC — Step 1

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: AGENTS.md "Read-model schema changes are loud".
Observation: The checklist asks for the top Zen meme without a database. The rule kept the plan on a plain file written at the end of a rebuild, and made the Storage changes line say so explicitly.
Suggestion: Retain.

Source: AGENTS.md "Implementation standards", reuse of canonical components.
Observation: Separated Option A (a second, hand-built header) from B and C (the real `layout.php`), and is the main reason A is not recommended.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step1_solution_assessment.md "Next", /new reminder and Step 1 link.
Observation: This chat opened with the Step 1 request; no earlier discussion, so both were omitted.
Suggestion: None.

### Uncertain assessments

Source: RAILSPIKE.md "Plan length" and step1_solution_assessment.md (about 600 words, about 100 per option).
Observation: Three options share most of the scope (progress, meme, saved-copy browsing, states). A "Shared by every option" section kept each option near 100 words; the artifact still runs past 600 words because of the code-reading section.
Suggestion: Mention a shared-scope section as an accepted pattern when options differ in one dimension.

Source: Agent attribution, verified model metadata.
Observation: The session states a configured model and says the serving model may differ; recorded as configured, not verified.
Suggestion: Clarify whether a configured model counts as verified.

## 2026-12-07 UTC — Step 2

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: step2_feature_description.md, Known user or environment.
Observation: Forced the plan to name Ilya's iPhone SE and the installed app, and to say the app's fallback may only be replayed locally if no real deploy comes during the cycle.
Suggestion: Retain.

Source: implementation_standards.md, inspect existing surfaces before new markup.
Observation: Found the existing render-after-rebuild hook and `SharedRenderWorker`, so the saved page reuses them instead of a new renderer.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step2_feature_description.md, documentation-only fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: RAILSPIKE.md approval commit gate.
Observation: As in `rebuild_resume`, the epic checklist update went in a separate commit right after the Step 1 approval commit.
Suggestion: Same as before: name epic checklist updates as allowed alongside an approval commit.

## 2026-12-07 UTC — Step 3

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: step3_development_plan_do.md, known user or environment replay.
Observation: Kept the installed-app fallback and the iPhone SE previews as their own acceptance items, and marked production evidence as pending rather than passed.
Suggestion: Retain.

Source: memory of cycle 1 decisions via the checklist's decision list.
Observation: The failed page keeps no worker log lines; carried into the Completion Contract so Stage 2 doesn't add them back.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step3_development_plan_do.md, documentation-only fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: step3_development_plan_do.md, about 200 words per stage.
Observation: Stages 3 and 5 sit near the budget because they carry contracts (slot format, cookie rule). Not split: each is one vertical piece.
Suggestion: None.

## 2026-12-07 UTC — Step 4

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: implementation_standards.md, "Complete the recorded outcome through its ordinary entry".
Observation: The end-to-end replay (signed in, schema bumped, Playwright at iPhone SE) found a defect no unit test had: the saved copy's pictures were broken because `/images/` waited for the read model. Fixing it at the root removed Stage 4's image copies.
Suggestion: Retain.

Source: step4_implementation_do.md, one stage-scoped commit per stage with its summary.
Observation: Kept each stage reviewable; the Stage 7 commit records the Stage 4 removal with its reason instead of rewriting history.
Suggestion: Retain.

Source: AGENTS.md "Read-model schema changes are loud".
Observation: Every stage kept "Storage changes: none"; the new state lives in plain files and one read-only queue query.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step4_implementation_after.md, documentation-only checks.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: step3_development_plan_do.md, "Resolve each material risk before dependent work begins".
Observation: Stage 1's spike was resolved by reading code (images go through `ensureReadModel()`); the cheaper fix (serve images first on public boards) only became visible in the Stage 7 replay. A runtime spike in Stage 1 would have found it four stages earlier.
Suggestion: Suggest that spikes about runtime behavior run the request, not only read the code.

Source: Step 3 Stage 7, "previews render live through the same template".
Observation: Conflicted with an existing tested promise (previews never touch the read model). Resolved by starting a throttled refresh instead; recorded as a deviation rather than asking, since it keeps an existing guarantee.
Suggestion: Ask Step 3 plans to check new behavior against existing tests' promises for the same route.
