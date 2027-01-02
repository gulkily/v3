Name: Feature flags
Purpose: Keep operator-visible feature choices in one canonical registry.
Scenario: The Feature Flags page presents each registered flag once in its assigned group. Site-mutable flags accept signed site settings; environment overrides retain their existing precedence.
Lookup: Each registry builds its ordered list of immutable definitions once and indexes it by key on first lookup. The evaluator still checks current overrides and dependencies on every evaluation.
Sources: src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php; src/ForumRewrite/Support/FeatureFlags/FeatureFlagEvaluator.php; templates/pages/feature_flags.php; CONTRIBUTING.md#feature-flag-presentation-order
Verification: tests/FeatureFlagEvaluatorTest.php; tests/FeatureFlagsBehaviorTest.php; tests/FeatureFlagChangePageTest.php
Example: `FORUM_PUSH_ENABLED` (Notifications, off by default) shows the Preferences row and opens the `/api/push/` routes; with it off they answer 404 and nothing is sent, while stored subscriptions stay until members turn them off.
A flag that also needs something installed: `FORUM_TOYS_ENABLED` (Toys, on by default) shows nothing until a [toy pack](toy_pack.md) loads. `FORUM_TOY_DATA_ENABLED` (Toys read a thread, off by default) needs Toys on, and does nothing for a toy whose pack has no `Data:` line.
A flag that waits for the saved archive: `FORUM_OFFLINE_RECENT_ENABLED` (Recent opens offline, on by default) takes effect when the offline archive is next published and a device next refreshes its reader; until then a device keeps its earlier behavior.
Rendered state on cached pages: a flag that changes server HTML marks the body (`data-image-content-state`, `data-audio-content-state`, `data-compose-choose-name-state`, `data-loading-indicator-state`); `FrontController` re-renders a static page whose state disagrees with the flag, since `invalidateFeatureFlags()` clears only list and tool pages.
