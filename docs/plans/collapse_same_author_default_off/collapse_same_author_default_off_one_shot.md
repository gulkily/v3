Cycle: `v3/collapse_same_author_default_off`; Mode: one-shot; Record: this file · [plans index](../README.md) · earlier cycle [same_author_collapse_toggle](../same_author_collapse_toggle/same_author_collapse_toggle_step4_implementation_summary.md)
Debug mode: enabled
Effort study: `railspike-effort` / `v3/collapse_same_author_default_off`; [cycle ledger](../effort_ledger/collapse_same_author_default_off.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.15**

Status: planned; next permitted action: implement after the planning commit.

## Original request

Ilya, 2026-11-30: "also please make `FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED` off by default, and add a task to improve this feature."

## Authorization

Direct request for a bounded change. A new branch from `origin/main` (`dda786e`) keeps it out of the unrelated PR #494.

- In scope: the flag's default becomes off, and a backlog item for improving the feature.
- Excluded: the improvement itself, and any change to how collapsing works when the flag is on.

## Outcome and work type

Application change. With no environment value and no site setting, thread views show every post with its own byline. An operator can still turn the flag on from Tools → Feature flags or with the environment variable, as before.

## Reuse

- `FeatureFlagDefinition` default in `FeatureFlagRegistry`; no other code changes.
- Tests that exercise collapsing turn the flag on explicitly, the way tests already pass other flags (environment or site values).

## Concepts touched

None in the inventory.

## Risks

- **Production:** a server that never set the flag (zenmemes.com, unless it has a site setting) stops collapsing after deploy. That is the intended effect.
- **Tests that assume the old default fail.** Early check: run the smoke set and the collapse tests right after the change. Each test either turns the flag on or expects the new default; no assertion is deleted to make a test pass.

## Verification and completion

- `FeatureFlagEvaluatorTest` (default off, still site-mutable); the tests that render collapsed runs; `tests/browser/same_author_collapse.mjs` (the switch starts off); and the smoke set. Not the full suite.
- Normal entry: a thread with consecutive same-author posts on `./v3 start` shows separate bylines; turning the flag on in Tools collapses them.
- Backlog item filed and `./v3 feedback check` passes.

## Study checkpoint

2026-11-30T17:05Z; scope v1; R1; Claude, single exposed rater; intake written after reading the flag definition and its tests. **0.15**. Not hours.

*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*
