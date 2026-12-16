> **Feature plan:** [Step 1](./registration_speed_step1_solution_assessment.md) · [Step 2](./registration_speed_step2_feature_description.md) · [Step 3](./registration_speed_step3_development_plan.md) · [Step 4](./registration_speed_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./registration_speed_debug_log.md))
Effort study: `v3/registration_speed` ([ledger](../effort_ledger/registration_speed.md))
Extended estimates: enabled

Status: Step 4 in progress. Planning commits verified: Step 1 `4ad0c99` (written) and `cd5bf83` (approved), Step 2 `dec0cd4` / `60728ac`, Step 3 `f93ee4a` / `e1398da`, all on `feat/registration-speed`.

**Cycle estimate: 0.50** (Step 4 entry, Step 3 projection reaffirmed)

# Step 4: Implementation Summary — save a name in place

Storage changes: none.

## Stage 1 - Equality tests and one route rule

**Original estimate: 0.10**
**Retrospective: 0.08**

- Changes:
  - `src/ForumRewrite/ReadModel/UsernameRoutes.php` (new): the shared-name route rule, `rebuildAll(PDO)` and `refresh(PDO, token)`. Owner is the lowest identity ID among holders of the token. Identity files must sit at a path built from their ID (`CanonicalRecordRepository::loadIdentity()`), so this equals "first identity file in sorted path order", the rebuild's old loop.
  - `ReadModelBuilder::indexProfiles()` calls `UsernameRoutes::rebuildAll()` after inserting profiles instead of claiming routes inside the loop. Same result, one rule.
  - `tests/ProfileNameInPlaceTest.php` (new, registered in `tests/run.php`): a four-step scenario (first name for a new key, rename of a member with a thread and an approvee, taking a held name, freeing a name), each compared with a fresh full rebuild via `ReadModelSnapshot::differences`. The first test pins the rebuild's route rule. Later stages reuse the scenario with other save paths.
- Verification:
  - `./v3 test --smoke ProfileNameInPlaceTest SingleRequestPostingTest PrebuildSwitchTest ReadModelCatchUpTest` plus the four `WriteApiSmokeTest` name tests: 568 run, 568 passed. Baseline smoke before the change: 524 passed.
  - Full suite not run (the maintainer runs it).
- Notes:
  - Reuse: `ReadModelSnapshot`, `SignedPostIdentityTest::helper` (the `WriteApiSmokeTest` key/sign/env helpers), `SignedPostTransaction` for committing a name without a refresh.
  - The plan said Stage 1's tests would fail until Stage 2. They pass, because today's save rebuilds; the failing assertions arrive with the in-place modes in Stages 2 and 3.
- Estimate details: original scope as planned; uncertainty low; no revisions.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*
