> **Feature plan:** [Step 1](./choose_name_inline_step1_solution_assessment.md) · [Step 2](./choose_name_inline_step2_feature_description.md) · [Step 3](./choose_name_inline_step3_development_plan.md) · [Step 4](./choose_name_inline_step4_implementation_summary.md)

# Step 4: Implementation Summary — choose a name without leaving the composer

Cycle: `v3/choose_name_inline`. Planning commits: Step 1 `5a7db95`, Step 2 `3f9135c`, Step 3 `41494b4`. Branch `feat/choose-name-inline` from `origin/main` at `bf99393`.

Debug mode: enabled
Effort study: `v3/choose_name_inline` ([ledger](../effort_ledger/choose_name_inline.md)); standing P2 enrollment.
Extended estimates: enabled. Stage figures are stage work only; they are not summed.

**Cycle estimate: 0.30** (Step 4 entry, reaffirmed from Step 3; single exposed Claude rater, R1, P2, scope v2)

Storage changes: none.

Original stage estimates (Step 3): S1 0.05, S2 0.10, S3 0.04, S4 0.04, S5 0.02.

## Stage 1 - The flag and the server markup

**Original estimate: 0.05**
**Retrospective stage work: 0.06**

- Changes:
  - `FeatureFlagRegistry`: `COMPOSE_CHOOSE_NAME_ENABLED` (`FORUM_COMPOSE_CHOOSE_NAME_ENABLED`), "Choose a name in the composer", on by default, site-mutable, ACCESS after Username changes, released 2026-12-19.
  - `TemplateRenderer::renderFile` defaults: `composeChooseNameEnabled`, so every template and partial sees it.
  - `templates/partials/composer.php`: the link (now `data-action="compose-choose-name"`) only when on; plain "Posting as guest" when off.
  - `layout.php`, `standalone_layout.php`: `data-compose-choose-name-state` on body.
  - `FrontController`: a cached static page is re-rendered when its state says off while the flag is on, or when it lacks "off" while the flag is off. Pages from before the flag carry no state and show the link, so they stay valid while it is on (no site-wide re-render on deploy).
- Verification:
  - `./v3 test --smoke FeatureFlagsBehaviorTest FeatureFlagEvaluatorTest LocalAppSmokeTest`: 532 run, 532 passed.
  - New: `LocalAppSmokeTest::testComposeChooseNameFlagMismatchBypassesStaleStaticArtifact` (old page, flag on/off, off page, flag on) and `testComposerGuestLineDropsTheLinkWhenTheFlagIsOff`. Updated the composer markup assertion and `FeatureFlagEvaluatorTest`'s flag list.
- Notes:
  - The first edit put the variable in the layout data only, so the composer never saw it; the flag-off test caught it.
  - The stale-page rule differs from images/audio ("missing attribute counts as on") on purpose; an exact-match rule would have re-rendered every cached page after deploy and broke two existing static-page tests.
- Estimate details: original scope as Step 3; uncertainty low; no revision. Retrospective 0.06: the stale-page rule needed one more thought than planned.

*— Claude · 2026-12-19 UTC · Model: claude-opus-5-5*
