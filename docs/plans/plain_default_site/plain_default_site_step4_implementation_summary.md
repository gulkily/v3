> **Feature plan:** [Step 1](./plain_default_site_step1_solution_assessment.md) · [Step 2](./plain_default_site_step2_feature_description.md) · [Step 3](./plain_default_site_step3_development_plan.md) · [Step 4](./plain_default_site_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/plain_default_site`; [cycle ledger](../effort_ledger/plain_default_site.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.85**

Branch `feature/plain_default_site` from `origin/main` `aa95b4cf`. Planning commits `dfda29e` (Step 1), `2e7e0be` (Step 2), `3a80131` (Step 3).

## Step 4 Entry

2026-11-30T06:35Z: Step 3 projection reaffirmed, **0.85 projected total**. Stage estimates copied from Step 3: 0.20, 0.30, 0.15, 0.10, 0.10, 0.10. Claude, single exposed rater.

Baseline: on `aa95b4cf`, the smoke set plus `SiteProfileRegistryTest` and `PresentationProfileMatrixTest` gave 518 run, 518 passed. No failures were pre-existing.

## Stage 1 - Plain profile as the default

**Original estimate: 0.20** (unchanged)

- Changes:
  - `SiteProfileRegistry`: new first entry `plain`, with Auto over Light/Dark, the general themes (Engagify, Gloss and Ochre included; no site themes), browser namespace `plain`, editorial `plain`, the same layout slots as zenmemes today (app navigation, list cards), and no page themes, strip tags, calendar zone or app name. `DEFAULT_SITE_ID` is `plain`, and validation requires it.
  - `PresentationSlotRegistry`: the editorial fallback and the first choice are `plain`.
  - `ProfilePresentationContent`: a `plain` editorial entry, a copy of the generic qdb entry with "Temporarily Busy" copy.
  - `zenmemes` is unchanged.
  - `SiteProfileRegistryTest`: the default is now plain, plus new tests that plain is unbranded and that validation requires the plain fallback; plain added to the manifest-name check (its manifest name is "Plain").
- Verification:
  - `./v3 test SiteProfileRegistryTest PresentationProfileMatrixTest`: 22 run, 22 passed.
  - Smoke set with the default flipped (before the test changes above): 15 failures. These are Stage 2's work: `BoardListTest` (2), `GalleryPageTest` (1) and `LocalAppSmokeTest` (11) assume zenmemes, plus `SiteProfileRegistryTest` (1), now fixed. Well under the split threshold of about 40 files, so Stage 2 stays one stage; the full-suite count is unknown.
- Notes:
  - Retrospective stage-work assessment: **0.15**.

*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*
