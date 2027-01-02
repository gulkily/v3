> **Feature plan:** [Step 1](./dm_timestamps_step1_solution_assessment.md) · [Step 2](./dm_timestamps_step2_feature_description.md) · [Step 3](./dm_timestamps_step3_development_plan.md) · [Step 4](./dm_timestamps_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: railspike-effort / `v3/dm_timestamps` ([ledger](../effort_ledger/dm_timestamps.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.25**
Status: Step 3 written 2027-01-02; awaiting approval. Step 2 approved 2027-01-02, commit `f47c15c`.
Feedback item: none found in `docs/feedback/items/`.

# Step 3: Development Plan — Message times in conversations

Storage changes: none. One new browser storage key; no read-model table, column or index.

Flag: `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED` ("Message times"), on by default, site-mutable, group Experience. It needs `FORUM_PRIVATE_MESSAGES_ENABLED`.

Branch: `feat/dm-timestamps`, from a freshly fetched `origin/main`.

## Completion Contract

- **Normal entry:** Messages, then a conversation; Tools, then Preferences.
- **End-to-end outcome:** a member taps two messages and sees both times, taps the clock and sees all times, then sets Message times to Off in Preferences and sees no times and no clock.
- **Recovery:** if the browser cannot save the setting, the controls work for the open page and the next page starts at On tap. No error shows.
- **Deployment check:** the flow above on zenmemes.com on a phone. This is the maintainer's check after merge; until then it stays pending in the summary.
- **Release condition:** PR merged and deployed, with that check done.

## Key Risks

- **High risk: a tap conflicts with text selection.** Impact: copying text toggles times. Early validation: Stage 3 starts with select, long-press and link taps in a browser test. Mitigation: a tap counts only with no selection and a target that is not a link or control.
- **High risk: the page changes after paint.** Impact: the conversation jumps. Early validation: Stage 1 sets the value on the root element before paint; Stages 2 and 4 show and hide by CSS from that value only.
- **Time placement.** Impact: short messages become two lines. Early validation: Stage 2 at 375 px. Mitigation: if the time cannot end the last line cleanly, it sits on its own short line, and the plan records the choice.
- **Themes.** Impact: the clock's on state is unclear in some themes. Validation: Stage 6 checks every permitted theme.

## Stage 1

**Estimate: 0.04**

- Goal: the flag and the saved value exist, and the page knows the value before paint. Nothing visible changes.
- Dependencies: none.
- Expected changes: one flag definition after Saved message copies. One storage key, `messageTimesStorageKey`, in `BrowserRuntimeProfile`. The pre-paint script in `layout.php` sets `data-message-times` on the root element to `tap`, `on` or `off` (a missing or unknown value gives `tap`), only when the flag is on. `TemplateRenderer` passes `privateMessageTimesEnabled` to pages.
- Verification approach: `./v3 test --smoke FeatureFlagEvaluatorTest PrivateMessageFeatureFlagTest PrivateMessageReleaseIsolationTest`, with new assertions: attribute script present with the flag on, absent with it off.
- Estimate details: driver: four small wiring points; uncertainty: flag presentation-order test.
- Risks or open questions:
  - Impact: a cached page keeps the old flag state. Early warning: check how Open links beside is handled for cached pages. Mitigation: follow it.
- Canonical components/API contracts touched: `FeatureFlagRegistry`, `BrowserRuntimeProfile`, the browser-setting script in `layout.php`.

## Stage 2

**Estimate: 0.06**

- Goal: with the value `on`, every message shows its time of day.
- Dependencies: Stage 1.
- Expected changes: `message_time.js` gains `clock(node, value)`: time of day as text, full date and time kept in `title` and `aria-label`. In `private_message_item.php` the existing `<time>` moves after the message text; the sender stays in the hidden header. The transcript pass in `private_message_conversation.js` calls `clock` for conversation messages; the Messages list keeps `render`. CSS shows the time when the root has `data-message-times="on"`.
- Verification approach: `tests/browser/private_message_redesign.mjs` extended (On shows a time per message; the list is unchanged); `PrivateMessagePageControllerTest`; a look at 375 px in Gloss.
- Estimate details: driver: placing the time at the end of the last line; uncertainty: long and multi-line messages.
- Risks or open questions:
  - Impact: moving `<time>` changes what a screen reader says first. Early warning: compare the reading order before and after. Mitigation: keep sender, then text, then time.
- Canonical components/API contracts touched: `message_time.js` (extended), `private_message_item.php`, the transcript pass, `private_message_conversation.css`. No second time element.

## Stage 3

**Estimate: 0.06**

- Goal: with the value `tap`, a tap on a message shows or hides that message's time only.
- Dependencies: Stage 2.
- Expected changes: one listener on the transcript. It ignores a tap when text is selected, or when the target is a link, a button, or a Details summary. It acts only when the value is `tap`. Shown messages are kept in memory by message id, so a transcript refresh or "Load older" keeps them; nothing is saved. In `tap`, each message can take focus, and Enter or Space toggles its time.
- Verification approach: browser test: three taps show three times; a tap on one hides only that one; select, link and Retry change nothing; with `off` and `on` a tap changes nothing; Enter toggles.
- Estimate details: driver: the exclusions; uncertainty: long-press on iPhone.
- Risks or open questions:
  - Impact: many focus stops in a long conversation. Mitigation: messages take focus only in `tap`.
- Canonical components/API contracts touched: the transcript in `private_message_conversation.js`. New: the message tap; none exists today.

## Stage 4

**Estimate: 0.05**

- Goal: the clock button in the header switches between On and On tap, and is hidden with Off.
- Dependencies: Stages 2 and 3.
- Expected changes: one button in `conversation-head`, rendered only with the flag on, label "Message times", with `aria-pressed`. CSS hides it when the value is `off` and fills it when `on`. A short inline script after the button sets `aria-pressed` before paint, as the Beside button does. A tap saves the value, updates the root attribute, and clears the tapped set when it changes to On. A `storage` listener applies a change made in another tab or in Preferences.
- Verification approach: browser test: the clock changes `tap` to `on` and back; `off` hides it; a second page follows a change; reload shows no change after paint.
- Estimate details: driver: pre-paint state and the second tab; uncertainty: themes that restyle buttons.
- Risks or open questions:
  - Impact: the header grid has two columns today. Mitigation: add a third column; the name keeps `minmax(0, 1fr)`.
- Canonical components/API contracts touched: `conversation-head` in `private_message_conversation.php` and its CSS; `aria-pressed` as in `reading_margins.php`. New: the clock button.

## Stage 5

**Estimate: 0.03**

- Goal: Preferences has the row "Message times" with On tap, On and Off.
- Dependencies: Stage 1.
- Expected changes: one `account-row` select in `preferences.php`, shown only with the flag on, after Open links beside. `preferences.js` saves the value (On tap removes the key) and includes the key in "Reset all". `ToolsPageController::preferences()` passes the flag.
- Verification approach: `./v3 test --smoke PreferencesPageTest` with the row present and, with the flag off, absent; browser check that the row and the clock show the same value.
- Estimate details: driver: copy of an existing row; uncertainty: none material.
- Risks or open questions: none beyond the Stage 1 cached-page check.
- Canonical components/API contracts touched: the `account-row` select, `preferences.js` keys, `ToolsPageController`.

## Stage 6

**Estimate: 0.04**

- Goal: the whole flow is checked, documented and in a PR.
- Dependencies: Stages 1 to 5.
- Expected changes: new concept entry `docs/concepts/message_times_setting.md`; one example line in `feature_flags.md`. The Step 4 summary lists each check as passed, failed, blocked, pending or inapplicable. PR opened, with the flag named and a checkout snippet.
- Verification approach: the Step 2 success criteria, one by one, in a browser test; On at 375 px in every permitted theme; flag off compared with `main`; `git diff --check`; smoke set plus the tests above. The full suite is not run.
- Estimate details: driver: the theme pass; uncertainty: themes with their own button styles.
- Risks or open questions:
  - Impact: the phone check on zenmemes.com cannot be done before merge. Mitigation: it is listed as pending for the maintainer.
- Canonical components/API contracts touched: concept inventory; `docs/plans/README.md`.

## Concepts touched

Extended: [feature flags](../../concepts/feature_flags.md). Read only: [private message history](../../concepts/private_message_history.md). New in Stage 6: message times setting.

## Study checkpoint

Step 3 handoff, 2027-01-02 UTC, single exposed Claude rater. Scope v3. Starting revision `f47c15c`; R1/P2. Six stages, stage work 0.04, 0.06, 0.06, 0.05, 0.03, 0.04 (not summed). Projected total **0.25 reaffirmed**.

## Enhancement Requests

None since Step 2 approval.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
