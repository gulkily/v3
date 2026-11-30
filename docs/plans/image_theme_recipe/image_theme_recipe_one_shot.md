# Image to theme recipe

Cycle: `v3/image_theme_recipe`. Mode: one-shot. [Plans](../README.md)
Debug mode: enabled by the repository marker. [Debug log](image_theme_recipe_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/image_theme_recipe.md)

**Cycle estimate: unavailable. No verified R1 estimate was captured at intake.**

Status: written and checked. Review pending.

Original request: Ilya by voice, 2026-11-30, on letting users turn an image into a theme: "the shortest path is just to give you or chat an image, and the repo and ask you to make a new theme", then "let's write that recipe then." PF-20261130-F13.
Authorization: that request, 2026-11-30. It authorizes a documentation-only one-shot cycle through an open PR. Excluded: application changes, an upload or generator feature, merging and deploying.
Outcome and work type: documentation only. A person can hand an agent an image plus the repository and get a flagged theme in a PR; an agent has a step-by-step procedure. Allowed paths: `docs/agents/image_to_theme.md`, `docs/agents/README.md`, one pointer in `docs/runbooks/theme_development_guide.md`, this folder, the plans index, the ledger and the feedback item.

Approach and risks: an agent procedure in `docs/agents/`, built on the existing theme guide rather than repeating it. New themes go behind their own flag, as Zalgo and Vaporgeist do, so a personal theme reaches nobody until an operator turns it on. Risk: the source image may be someone else's work or show people, so the recipe keeps it out of the repository and the PR unless the person says it is theirs to share. Risk: a new web font is a dependency; the recipe points to the approval rule.
Reuse decisions: links to the theme development guide, the thread-to-PR description format, `AGENTS.md` Railspike and icon rules, and the flag pattern in `ThemeRegistry`. No new component.
Completion conditions: the procedure is linked from the agent index and the theme guide, and every file, test and command it names exists.
Concepts touched: [page theme](../../concepts/page_theme.md), used unchanged.
Verification and recovery plan: check links and named paths; runtime checks are inapplicable to documentation-only work.
Starting revision and branch: `3b241093816442fb200c5da8454d557f26353ea1`, `docs/image_theme_recipe`.
Planning commit: `bf3de45ef9c1e255c5460d895f70467969de63e3`.

## Dated history

- 2026-11-30: Ilya chose the shortest path (an agent, an image and the repo) over an in-site feature, and asked for the recipe. Found no matching feedback item; added PF-20261130-F13.

## Verification and closeout

- Checked that `ThemeRegistryTest`, `ThemeCatalogPageTest`, `PreferencesPageTest`, `FeatureFlagEvaluatorTest`, `LocalAppSmokeTest`, `tests/theme_contrast_audit.py` and `scripts/build_static_artifacts.php` exist, and that `ThemeRegistry` uses the `'flag'` key as described.
- `./v3 feedback check`, then `./v3 feedback index`.
- Runtime, UI and full-suite checks: inapplicable (documentation only).

Commit and publication: implementation commit reference pending in this record. Review pending.

*— Claude · 2026-11-30 UTC*
