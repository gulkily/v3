Cycle: `v3/collapse_same_author_default_off`; Mode: one-shot; Record: this file · [plans index](../README.md) · earlier cycle [same_author_collapse_toggle](../same_author_collapse_toggle/same_author_collapse_toggle_step4_implementation_summary.md)
Debug mode: enabled
Effort study: `railspike-effort` / `v3/collapse_same_author_default_off`; [cycle ledger](../effort_ledger/collapse_same_author_default_off.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.15**

Status: complete on `feature/collapse_same_author_default_off`; planning commit `83a50fb`; completion commit pending at writing.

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

## Development record (2026-11-30)

- **Change:** `FeatureFlagRegistry` sets the `FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED` default to `false`. It can still be changed from the site, and the environment still locks it.
- **Tests that exercised collapsing now turn it on themselves:**
  - `LocalAppSmokeTest::testThreadMergesSameAuthorQuickRepliesIntoContinuations` uses the site flag file, as operators do. It turns the flag on, then off, then removes the file, and checks that the thread goes back to separate posts by default.
  - Three `WriteApiSmokeTest` layout tests set the environment flag on around their bodies.
  - `testApplicationRendersCoreRoutes` and `FeatureFlagEvaluatorTest` expect the new default: the root card keeps its own byline, which links to `/user/guest`.
- **Browser test:** `same_author_collapse.mjs` now starts from off. It saves on (including the failed-save retry), checks the collapsed layouts, resets to the default off, checks the separate layouts, and keeps the environment lock check.
- **Pre-existing failures found and fixed (both failed on `dda786e`):**
  - `same_author_collapse.mjs` timed out on its first Tools page, where the resumed sign-in never cleared. It now signs in and reloads, as `fastmod.mjs` does.
  - `FeatureFlagsBehaviorTest::testPresentationOrderCoversEveryFlagOnceInItsAssignedGroup`: the Rendering group listed "first-line titles" between "inline player" and "posters", which needs the inline player. The fix moves it ahead of the inline player.
- **Backlog:** PF-20261130-F11, "Improve same-author post collapsing", untriaged. What to improve wasn't specified, so the item records that the next step is to ask.
- **Verification:**
  - Smoke set plus `FeatureFlagEvaluatorTest`, `LocalAppSmokeTest`, `WriteApiSmokeTest` and the other tests that mention same-author or bylines (9 files): 799 run, 799 passed.
  - `FeatureFlagsBehaviorTest`, `FeatureFlagChangePageTest` and `FeatureFlagEvaluatorTest`: 32 passed.
  - `node tests/browser/same_author_collapse.mjs`: PASS, including 36 theme/viewport/state combinations.
  - `./v3 feedback check`: 0 problems.
  - The full suite was not run.
- **Production:** servers that never set the flag stop collapsing after deploy (intended). Turning it back on is one switch under Tools → Feature flags.
- **Retrospective scope assessment:** 0.25 (the two pre-existing fixes). Maintainer judgment pending.

*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

2026-11-30 (before merge): main took PF-20261130-F06 first, so the backlog item is now PF-20261130-F11.
