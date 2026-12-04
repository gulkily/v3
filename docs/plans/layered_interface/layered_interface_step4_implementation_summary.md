> **Feature plan:** [Step 1](./layered_interface_step1_solution_assessment.md) · [Step 2](./layered_interface_step2_feature_description.md) · [Step 3](./layered_interface_step3_development_plan.md) · [Step 4](./layered_interface_step4_implementation_summary.md)

# Layered interface: Step 4 implementation summary

Planning commits verified on `plans/layered-interface`: Step 1 (`314490a`), Step 2 (`994a7e4`), Step 3 (`a01f140`). The branch is not pushed yet: repository access for this session is pending.

## Stage 1 - settings, flag and `/layer.css`

- Changes:
  - New `src/ForumRewrite/View/LayerSetting.php`. It holds the cookie format (`<beginner>.<advanced>.<set-at ms>`), the defaults (beginner on, advanced off), the hiding rules, and the comment explaining why the setting lives in a cookie and in localStorage.
  - New site profile setting `layeredInterface`, validated as a boolean, read through `SiteProfileRegistry::layeredInterface()`, and on only for `mitrapclub`.
  - New flag `FORUM_LAYERED_INTERFACE_ENABLED` in the Experience group. It is on by default but only acts where the profile offers it, following the Music slides pattern.
  - New storage key `layerStorageKey` (`forum-<namespace>-layer`) in `BrowserRuntimeProfile.php`.
  - New `/layer.css` route in `Application.php`, sent as `text/css`, `Cache-Control: private, no-store` and `Vary: Cookie`. It sits next to `/llms.txt`, before content routing.
  - `templates/layout.php` links `/layer.css` right after the theme stylesheet when the feature is on.
- Deviation from Step 3: the class names carry a `layer-` prefix (`layer-beginner`, `layer-advanced`, `layer-advanced-beginner`) so they cannot collide with existing names such as `account-key-advanced`. No elements use them yet, so nothing visible changes.
- Verification:
  - Passed: new `LayerSettingTest` (5 tests). It covers the cookie round trip and bad values, the hiding rules for all four switch combinations, mitrapclub as the only offering profile, the per-site storage key, and the route and page link on mitrapclub with the flag on and off and on ZenMemes.
  - Passed: smoke set plus `SiteProfileRegistryTest`, `FeatureFlagEvaluatorTest`, `FeatureFlagsBehaviorTest`, `FeatureFlagChangePageTest`, `FastNavigationLayoutTest` and `LocalAppSmokeTest`. `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags` needed the new flag added to its expected list.
  - Checked by reading `public/.htaccess`: no static or high-traffic rule matches `/layer.css`, so it always reaches PHP.
  - Not run: the full suite, which is left to Ilya.
  - Not testable in CLI: response headers. They were checked by reading the route.
- Notes: the page HTML is the same for every cookie. The test asserts this on `/about/`.

*— Claude · 2026-12-04 UTC*

### Stage 1 revision (Ilya, by voice)

- The flag is now available to every site and off by default, instead of being tied to the mitrapclub profile. The `layeredInterface` profile setting was removed. mitrapclub turns the flag on through its Feature Flags page.
- The layer assignments in `layered_interface_base_inventory.md` are the default for every site. Per-site assignments come later. Copy changes such as Users → "Crew" stay mitrapclub only.
- Verification: `LayerSettingTest` now checks mitrapclub and ZenMemes the same way: off by default, on with the flag, and page HTML identical across cookies. It passes together with `FeatureFlagEvaluatorTest` and `SiteProfileRegistryTest` (44 tests).

*— Revised by Claude · 2026-12-04 UTC*
