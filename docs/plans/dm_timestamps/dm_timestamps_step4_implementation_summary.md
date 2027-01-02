> **Feature plan:** [Step 1](./dm_timestamps_step1_solution_assessment.md) · [Step 2](./dm_timestamps_step2_feature_description.md) · [Step 3](./dm_timestamps_step3_development_plan.md) · [Step 4](./dm_timestamps_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: railspike-effort / `v3/dm_timestamps` ([ledger](../effort_ledger/dm_timestamps.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.25** (Step 4 entry, 2027-01-02 UTC: Step 3 projection reaffirmed)
Status: Step 4 in progress. Step 3 approved 2027-01-02, commit `cde0109`.
Feedback item: none found in `docs/feedback/items/`.

# Step 4: Implementation Summary — Message times in conversations

Storage changes: none. One browser storage key, `forum-<namespace>-message-times`.

Flag: `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED` ("Message times"), on by default, site-mutable, group Experience.

Branch: `feat/dm-timestamps`, from `origin/main` at `cde0109`. Planning commits on main: Step 1 `a8d29e5`, Step 2 `f47c15c`, Step 3 `cde0109`.

## Stage 1 - Flag, storage key and pre-paint value

**Original estimate: 0.04**
**Retrospective stage work: 0.04**

- Changes:
  - `FeatureFlagRegistry`: `PRIVATE_MESSAGE_TIMES_ENABLED`, listed after Saved message copies.
  - `BrowserRuntimeProfile`: `messageTimesStorageKey`.
  - `layout.php`: the pre-paint script sets `data-message-times` on the root element to `tap`, `on` or `off`. A missing or unknown value, or storage that cannot be read, gives `tap`.
  - `TemplateRenderer`: `privateMessageTimesEnabled` for the layout and for page templates. It is true only when Private messages is on too.
- Verification:
  - `./v3 test --smoke FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest PreferencesPageTest PrivateMessageFeatureFlagTest PrivateMessageReleaseIsolationTest`: 558 run, 558 passed.
  - `PreferencesPageTest` now asserts the script is in the page with the flag on and absent with it off.
- Notes:
  - Deviation from Step 3: the flag does not declare `requiresEnabledFlag: FORUM_PRIVATE_MESSAGES_ENABLED`. The registry requires a dependent flag to sit beside its parent in the same group (`FeatureFlagsBehaviorTest`), and Private messages is in Access. Saved message copies has the same shape. The dependency is applied in `TemplateRenderer` instead.
  - Cached pages: the flag changes only a script in the layout and rows drawn per request on Preferences and the conversation page; neither is a pre-built static page.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
