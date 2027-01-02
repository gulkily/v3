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

## Stage 2 - On shows the time of day on every message

**Original estimate: 0.06**
**Retrospective stage work: 0.06**

- Changes:
  - `message_time.js`: `clock(node, value)` writes the time of day; the full date and time stay in `title` and `aria-label`.
  - `private_message_item.php`: the one `<time>` moved from the hidden header to after the message text. Reading order is sender, text, time.
  - `private_message_conversation.js`: the transcript pass calls `clock` when the root element has `data-message-times`, and `render` otherwise (flag off: as before).
  - `private_message_conversation.css`: the time is read out always and drawn only with `data-message-times="on"` (or on a tapped message, for Stage 3).
- Verification:
  - `CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/private_message_redesign.mjs /tmp/shots gloss`: passed at 390 px and 1280 px. New assertions: default value `tap` with no time drawn and four times read out; after saving `on` and reloading, the root value is `on` before scripts run, four times are drawn, each is a time of day, and the page does not overflow.
  - Screenshots looked at for both widths.
  - `./v3 test --smoke PrivateMessagePageControllerTest PrivateMessageListTest PrivateMessageReleaseIsolationTest PrivateMessageComposerTest`: 553 run, 553 passed.
- Notes:
  - Time placement (Step 3 risk): the time ends the message's line when the text and the time fit in the bubble (85% of the column). Otherwise it takes a short line of its own at the lower right. At 390 px most one-line messages over about 30 characters get the extra line.
  - On a message that cannot be read, the time sits under Details and Retry.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 3 - On tap: a tap shows or hides one message's time

**Original estimate: 0.06**
**Retrospective stage work: 0.05**

- Changes:
  - `private_message_conversation.js`: `bindMessageTimes(root)` adds one click listener and one keydown listener on the transcript. Both act only when the value is `tap`. Tapped message ids are kept in memory per conversation; `format()` reapplies them after a transcript refresh or "Load older".
  - A tap is ignored on a link, a button, Details, and when text is selected.
  - In `tap`, each message takes keyboard focus; Enter or Space toggles its time. In `on` and `off` no focus stop is added.
  - `private_message_conversation.css`: a focus ring for a focused message in `tap`.
- Verification:
  - `tests/browser/private_message_redesign.mjs` (Gloss, 390 px and 1280 px): passed. New assertions: one tap shows one time; taps on two more messages keep it; a second tap hides only that one; Details and a text selection change nothing; Enter and Space toggle; a reload shows none; with `off` a tap changes nothing and no message has `tabindex`.
  - `./v3 test --smoke PrivateMessagePageControllerTest PrivateMessageReleaseIsolationTest`: 547 run, 547 passed.
- Notes:
  - Not verified here: long-press and text selection on an iPhone. The browser test selects text by script. This stays pending for the phone check after merge.
  - No pointer cursor was added to messages, so the default conversation looks the same as before.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 4 - Clock button in the conversation header

**Original estimate: 0.05**
**Retrospective stage work: 0.05**

- Changes:
  - `private_message_conversation.php`: one button, "Message times", in `conversation-head`, rendered only with the flag on. An inline script after it sets `aria-pressed` before paint.
  - `private_message_conversation.css`: a third header column; the button is outlined for On tap, ringed with a tinted face for On, and hidden for Off. It uses `currentColor` only.
  - `private_message_conversation.js`: a tap switches `on` and `tap`, saves the value (On tap removes the key), and clears the tapped set when it changes to On. A `storage` listener applies a change from Preferences or another tab.
- Verification:
  - `tests/browser/private_message_redesign.mjs` (Gloss, 390 px and 1280 px): passed. New assertions: the clock is visible, not pressed and at least 44 px in On tap; a tap gives `on`, pressed, four times, and saves `on`; a second page starts at `on` with the clock pressed; a second tap gives `tap`, no times, no saved value, and the second page follows; `off` set in the second page hides the clock in the first, also after a reload.
  - Header screenshots looked at for both states.
  - `./v3 test --smoke PrivateMessagePageControllerTest PrivateMessageReleaseIsolationTest`: 547 run, 547 passed.
- Notes:
  - Recovery: a failed save is ignored; the choice holds for the open page.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 5 - Preferences row

**Original estimate: 0.03**
**Retrospective stage work: 0.03**

- Changes:
  - `preferences.php`: the row "Message times" with On tap, On and Off, after Open links beside, shown only with the flag on. The pre-paint script fills it from the saved value.
  - `preferences.js`: a change saves the value (On tap removes the key) and sets the root attribute; "Reset all preferences" removes the key; a `storage` listener redraws the row when the clock button changes the value in another tab.
- Verification:
  - `./v3 test --smoke PreferencesPageTest`: 545 run, 545 passed. The row and its three options are asserted with the flag on, and absent with it off.
  - `tests/browser/private_message_redesign.mjs` (Gloss, both widths): passed. New assertions: the row shows On tap by default with three options; Off and On chosen there reach the open conversation; the clock changes the row back to On tap.
- Notes:
  - Deviation from Step 3: `ToolsPageController` was not changed. `TemplateRenderer` already gives every page `privateMessageTimesEnabled` (Stage 1).

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
