> **Feature plan:** [Step 1](./front_page_discoveries_step1_solution_assessment.md) · [Step 2](./front_page_discoveries_step2_feature_description.md) · [Step 3](./front_page_discoveries_step3_development_plan.md) · [Step 4](./front_page_discoveries_step4_implementation_summary.md)

# Step 4: Implementation Summary — Front page discoveries

Cycle: `v3/front_page_discoveries`. Step 3 approved 2026-12-14, commit `94e396f` (planning history verified: Step 1 `84c3419`, Step 2 `3a93a07`; earlier draft commits labeled "not approved" are disclosed in each step). Feature branch `feat/front-page-discoveries` from `plans/front-page-discoveries` at `94e396f`. Epic: [Discoveries checklist](../discoveries_checklist.md), item 1.

Debug mode: enabled

Effort study: `railspike-effort` / `v3/front_page_discoveries`; host ledger [front_page_discoveries.md](../effort_ledger/front_page_discoveries.md). Standing P2 enrollment.

Extended estimates: enabled. Original stage estimates copied from Step 3; copying is not a new rating.

**Cycle estimate: 0.45** (Step 4 entry: Step 3 projection reaffirmed, same rater, 2026-12-14)

Storage changes: none.

Baseline: `./v3 test --smoke ZenStripTest` before any change: 529 run, 529 passed.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 1 - Shared tag rule

**Original estimate: 0.05**
**Retrospective stage work: 0.05**

- Changes:
  - New `src/ForumRewrite/ReadModel/ApprovedThreadTags.php`: `condition(array $tags, string $paramPrefix = 'tag'): array` returns the approved-member tag condition and its parameters.
  - `src/ForumRewrite/ReadModel/ZenStrip.php`: `listSql()` calls it; ordering and output unchanged.
- Verification:
  - `./v3 test --smoke ZenStripTest GalleryPageTest`: 533 run, 533 passed (baseline 529 smoke plus the named tests).
- Notes:
  - `PromptLibrary.php` writes the same rule for one tag inside a CASE expression; left as is, since it needs the result as a column rather than a filter. Not in this cycle's scope.
- Estimate details: original scope unchanged; uncertainty low; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Setting and flag

**Original estimate: 0.08**
**Retrospective stage work: 0.07**

- Changes:
  - `src/ForumRewrite/SiteProfileRegistry.php`: `homePage` accepts `discoveries`; a profile choosing it must name `discoveryTags`; new `discoveryTags()`. The `zenmemes` profile sets `homePage => discoveries` and `discoveryTags => ['discovery']`.
  - `src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php`: `FORUM_DISCOVERIES_HOME_ENABLED` ("Discoveries home page"), site-mutable, default off, group EXPERIENCE.
  - Tests: `SiteProfileRegistryTest` (only zenmemes chooses discoveries; validation names the three choices and the missing tags); `FeatureFlagEvaluatorTest` lists the new flag.
- Verification:
  - `./v3 test --smoke SiteProfileRegistryTest FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest`: 551 run, 550 passed, 1 failed (`testRegistryListsCurrentPublicFlags`, the expected-flag list); fixed by listing the new flag.
  - Rerun `./v3 test FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest SiteProfileRegistryTest`: 51 run, 51 passed.
- Notes:
  - Until Stage 4, `homePage => discoveries` changes nothing: `/` only special-cases `gallery`.
- Estimate details: original scope unchanged; uncertainty low; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 3 - Selection

**Original estimate: 0.08**
**Retrospective stage work: 0.06**

- Changes:
  - New `src/ForumRewrite/ReadModel/Discoveries.php`: `load(PDO $pdo, array $tags, DateTimeImmutable $now, int $limit = 6): array` returns `lead` (the newest discovery, only while under 24 hours old) and `earlier`, newest first. `isLeading()` holds the 24-hour rule. Selection uses Stage 1's `ApprovedThreadTags` and `ThreadKeysetPage::listedRootsSql()`.
  - New `tests/DiscoveriesTest.php`: newest leads and the rest follow; pending authors, pending labelers, unsigned posts, removed labels and retracted threads never count, though newer; the lead at 23:59:59 and gone at exactly 24 hours; empty tags and no matches; the row fields; tags match case-insensitively.
- Verification:
  - `./v3 test DiscoveriesTest ZenStripTest`: 10 run, 10 passed.
- Notes:
  - The lead's age is measured from the root post's `created_at`, the time the author's post says, as Step 2 states ("24 hours from its posting").
- Estimate details: original scope unchanged; uncertainty low; no revisions.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
