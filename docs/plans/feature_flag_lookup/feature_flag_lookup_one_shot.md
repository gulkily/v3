Cycle: v3/feature_flag_lookup · one-shot · [plans](../README.md) · [page serving epic, item 6](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/feature_flag_lookup.md)
Extended estimates: enabled

**Cycle estimate: 0.13**

Storage changes: none
Status: Authorized for local implementation after the planning commit.
Branch: `perf/feature-flag-lookup` from `00a583e17`, the approved [Step 2 revision](../page_serving/page_serving_step2_feature_description.md).
Planning commit: pending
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
