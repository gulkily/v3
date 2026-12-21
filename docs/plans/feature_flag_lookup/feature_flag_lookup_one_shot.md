Cycle: v3/feature_flag_lookup · one-shot · [plans](../README.md) · [page serving epic, item 6](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/feature_flag_lookup.md)
Extended estimates: enabled

**Cycle estimate: 0.13**

Storage changes: none
Status: [PR #717](https://github.com/gulkily/v3/pull/717) open. Production and iPhone checks pending.
Branch: `perf/feature-flag-lookup` from `00a583e17`, the approved [Step 2 revision](../page_serving/page_serving_step2_feature_description.md).
Planning commit: `7a114e896`
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt) covers the broader first-visit problem. Keep production acceptance open.

# Reuse feature flag definitions

Original request: “go ahead with first one-shot, please make an epic checklist so that we can keep track of this whole thing”

Follow-up: “have we documented all our findings in-repo already? if not, let us please do that.”

Authorization: 2026-12-21 UTC. Implement the first optimization and expand the existing page-serving checklist with the findings, order, dependencies and acceptance status. Leave the staged draft uncommitted. No timing instrumentation, Fastmod changes, publishing changes, push or deployment.

## Outcome and approach

Open Recent, standard Gallery, Tags and Calendar with the same visible output and less work per render. `Support/FeatureFlags/FeatureFlagRegistry::get()` calls `all()` and scans a fresh list of 88 definitions every time. Recent called it 2,500 times in the local experiment.

Reuse the ordered list of immutable `FeatureFlagDefinition` objects and index them by key within each registry. Keep `FeatureFlagEvaluator` and `View/TemplateRenderer` as the existing callers. Retain ordering and null on missing keys. No new component, UI, API or dependency.

Concepts touched: Update [feature flags](../../concepts/feature_flags.md) to distinguish definitions from evaluated values. Reuse the existing [checklist](../page_serving_checklist.md) as the single coordination record. Keep prior IDs, findings and approvals.

## Verification and recovery

- Stale settings could change access or visibility. Check identity reuse across list and key reads. Change environment and site settings on the same registry and verify dependency resolution. Keep each caller’s array independent.
- Run smoke and focused flag, page, role and theme tests. Compare identical controller inputs and HTML before and after, reporting medians separately from production timing. Check the ordinary request path through application tests.
- Check the checklist, evidence links and release status. Review the final diff and exclude unrelated draft edits. If behavior changes, restore the original registry and repeat affected checks.
- Handoff requires verified local behavior and a committed record. Zenmemes.com cold opens and warm taps on Ilya’s iPhone need a later authorized production replay. Compare π and first-byte samples by route and role. A local result cannot close the feedback item.

## Study history

2026-12-21 UTC · v1 · baseline `00a583e17` · R1 / P2. Single exposed Codex rater after the exploratory benchmarks and parent plan. All three R1 hashes verified. Intake **0.13**, reaffirmed at execution entry for implementation, shared consumer checks, documentation and recovery. No blind estimate. This child tracks the first rendering fix separately from the staged epic.

*— Codex · 2026-12-21 UTC*

## Implementation, 2026-12-21 UTC

The planning commit preceded the code change. `FeatureFlagRegistry::all()` now builds the list lazily once per registry. `get()` indexes those same objects on first use. PHP array copies keep callers’ edits local. No evaluated flag value is retained. The evaluator, templates, API responses and storage contracts are unchanged.

The [epic checklist](../page_serving_checklist.md) now tracks the proposed order, mode and release status independently. It retains the production baseline, synthetic and local score experiments, isolation checks, label-free route comparisons and exploratory template benchmarks. This completes the requested findings update. Item 6 is the only implementation authorized here.

## Local render comparison

| Signed-out page | OPcache off, before → after (ms) | OPcache on, before → after (ms) |
| --- | ---: | ---: |
| Recent | 91.74 → 47.45 | 77.46 → 40.02 |
| Gallery | 32.44 → 27.19 | 27.49 → 22.12 |
| Tags | 53.98 → 43.81 | 45.52 → 38.14 |
| Calendar | 28.58 → 20.14 | 23.76 → 22.96 |

Method: PHP CLI, registry from `7a114e896` and the implementation file in separate processes. Confirmed OPcache mode, omitted two warm-ups, then took the median of 11 runs per cell. All 104 paired HTML comparisons matched, including warm-ups. A preliminary run also matched all HTML. Its OPcache-on medians were 77.43 → 40.51, 27.01 → 24.96, 44.37 → 38.53 and 23.81 → 19.67 ms respectively. The Calendar gain varied between runs.

For each sample reset `AssetFingerprint` and create the feature evaluator, renderer and route services. Supply a read-only local model with `FastmodMetaRead::decorate()` explicitly applied to exercise the same labels in both versions. Render `RecentPageController::board()`, `gallery()`, `TagsPageController::index()` and `CalendarPageController::grid(null, null)`. Compare HTML digests within each pair. No raw scores, HTML or private identifiers are recorded here.

These timings cover the controller harness, including decoration. They omit HTTP dispatch, network, authentication and browser paint. Host load affects the numbers. An authorized deployment and signed-in and signed-out replay on Ilya’s iPhone remain pending. No production speedup is established.

## Verification

- Passed: The new object-identity test failed before implementation, then passed. The second test verified that switching an environment override, clearing it and replacing site settings still affect a dependent flag.
- Passed: PHP lint and the local render comparison. No markup, style, theme mapping, migration or deployment configuration changed.
- Mixed: `./v3 test --smoke FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest BackupFeatureFlagTest PrivateMessageFeatureFlagTest RecentPostTest GalleryPageTest CalendarPageTest TagPaginationTest ThemeRegistryTest PlansOpenTest` passed 587 of 592. The five failures also occurred before implementation. The full suite was not run.
- Existing failures: `AgentPostingApiTest::testSignedControlDiagnosticsBeforeGenericParserFailure`, `AgentPostingApiTest::testRulesErrorsAndLegacyCompatibility`, `SingleRequestHttpTest::testUnicodeRoundTripAndSymbolRejection`, `SignedPostBundleValidatorTest::testStrictSubsetAndExactBytes`, `RenderDefinitionsParityTest::testHelperTwinsMatchTheirPhpOriginals`.
- Passed: Isolated `./v3 feedback check --dir` on PF-20261111-B26. Repository-wide check failed before and after the edit because PF-20261111-B07 has an invalid Evidence value. `./v3 feedback index` declined to write. Leave the unrelated item for triage and regenerate the index after correction.
- Passed: Reviewed the staged diff, source paths, stable IDs and 34 links and anchors. `git diff --cached --check` passed. Mutating a returned list left all 88 registry entries intact. The unapproved page-serving draft, its log and ledger remain outside this commit.

## Closeout

2026-12-21 UTC · v1 / R1 / P2 · same rater and exposure. Retrospective scope assessment **0.13** covers local delivery and the requested checklist update. No additional implementation or change to the approved boundary. Maintainer fit and acceptance remain pending.

Implementation commit: `bd04b7047` on `perf/feature-flag-lookup`. Verified the feedback trailer, document scope and planning parent `7a114e896`.

2026-12-21 UTC: Ilya requested “let’s do the pr, please”. Pushed the combined branch `perf/page-serving-timing` and opened [PR #717](https://github.com/gulkily/v3/pull/717) against `main` for items 6 and 1. Merge, deployment and acceptance remain pending.

*— Codex · 2026-12-21 UTC*
