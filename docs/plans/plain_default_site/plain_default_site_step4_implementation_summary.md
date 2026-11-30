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

## Stage 2 - Tests follow the new default

**Original estimate: 0.30** (unchanged)

- Changes:
  - `tests/run.php`: a test class may declare `const SITE_ID = '<profile>'`, and each of its tests then runs under that profile; the runner restores the setting afterwards. Before this, seven test files each carried their own `withSite()` helper, and tests that clear `FORUM_SITE_ID` in `finally` change it for whatever runs next in the same process. The constant is set once per class and reset per test, so a class can't leak its profile into the next one.
  - `SITE_ID = 'zenmemes'` added to `LocalAppSmokeTest`, `BoardListTest` and `GalleryPageTest`, which check ZenMemes behavior (the Zen strip, page themes, Gloss, the busy copy and its storage keys).
  - Tests about the default now expect plain: `LocalAppSmokeTest::testBoardPageRendersActiveSiteProfilePerFormSiteId` (unset is plain; zenmemes is checked by name), `DeploymentSettingsTest` (`FORUM_SITE_ID: plain (default)`), `PlatformDocsPageTest`, `ProfilePresentationContentTest` (the fallback is plain, "Temporarily Busy"), and `ThreadThemeTest` (page theme set on plain).
  - Found by the tests: the Agents page needs the profile's agent prompts, so plain would have lost `/agent/`. The three prompts are generic (origin and display name only), so they moved into one shared `AGENT_PROMPTS` constant used by both plain and zenmemes. `PresentationProfileMatrixTest` now expects the agent entry points on plain too, except the home-page link, which lives in the first-visit intro that only ZenMemes has. Giving plain an intro is new copy, so it stays out of scope.
  - Pre-existing failure fixed: `ProfileThemePresentationTest` failed on `aa95b4cf` (it expected flag-gated Zalgo and Vaporgeist in the theme menu while their flags are off). It now computes the expected list with `ThemeRegistry::permitted()`.
- Verification:
  - Serial run of the smoke set plus every test file that mentions zenmemes, Gloss, the Zen strip, the busy copy, `FORUM_SITE_ID` or `SiteProfileRegistry` (69 files): 1251 run, 1251 passed. The full suite was not run.
  - Browser tests that mention zenmemes but start a server without a site ID: `browser_keychain`, `compose_layout_stability`, `visit_history`, `image_content_browser` and `offline_card_extra_line` all passed (`npm install` of the existing `playwright-core` dev dependency, not committed). The other 50 browser tests that mention zenmemes set `FORUM_SITE_ID` themselves; not run.
  - Python tests that mention the site set it explicitly (`zenmemes` or `qdb`); not run.
- Notes:
  - **Pre-existing, not fixed here:** the same 69-file run with `--jobs=4` fails 20–36 tests with "Read model unavailable (schema_identity_mismatch / metadata_unreadable)" and signing errors, on `aa95b4cf` and on this branch alike; serially they all pass. Parallel workers seem to share read-model or queue state. `./v3 fulltest` uses every core, so it may hit this too. Recorded for Ilya as a separate item; the fix is in the test harness, not in this cycle's files.
  - Retrospective stage-work assessment: **0.35** (the agent-prompt discovery and the pre-existing fix).

*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*
