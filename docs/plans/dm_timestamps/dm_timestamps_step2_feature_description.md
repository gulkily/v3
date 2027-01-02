> **Feature plan:** [Step 1](./dm_timestamps_step1_solution_assessment.md) · [Step 2](./dm_timestamps_step2_feature_description.md) · [Step 3](./dm_timestamps_step3_development_plan.md) · [Step 4](./dm_timestamps_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: railspike-effort / `v3/dm_timestamps` ([ledger](../effort_ledger/dm_timestamps.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.25**
Status: Step 2 approved 2027-01-02, as written; the two questions stand as stated (tapped times are not saved; no times with JavaScript off). Step 1 approved 2027-01-02 (revision 2), commit `a8d29e5`.
Feedback item: none found in `docs/feedback/items/`.

# Step 2: Feature Description — Message times in conversations

Storage changes: none. The setting is saved in the browser only.

Mockup: design canvas "DM timestamps mockup" (On, On tap, Off, Preferences).

## Problem

A reader cannot see when a message in a conversation was sent. The time is in the page but hidden.

## User stories

- As a reader, I want to tap a message and see its time, so that I can check one message without filling the conversation with times.
- As a reader, I want one button that shows every time, so that I can follow when a long exchange happened.
- As a reader who wants a clean conversation, I want to turn times off, so that a tap does nothing and the button is gone.
- As an operator, I want a flag, so that I can turn the feature off if it has a fault or my site does not want it.

## Core requirements

1. **One setting, "Message times", with three values: On tap, On, Off.** On tap is the default.
2. **On tap:** no times show. A tap on a message shows that message's time. The time stays until the same message is tapped again. A tap on another message does not hide it.
3. **On:** every message shows its time.
4. **Off:** no times show, a tap does nothing, and the clock button is hidden.
5. **Two controls, one value.** The clock button in the conversation header switches between On and On tap. The Preferences row has all three values. A change in one place shows in the other, also in a conversation open in another tab.

Also required:

- The time is the time of day, in the reader's local format. The day stays on the day divider. The full date and time stay on hover and for screen readers.
- The page looks final on first paint. The setting is applied before paint.
- With `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED` off, there is no clock button, no Preferences row, no tap and no times. The conversation looks as it does today.
- A tap that selects text, follows a link, or presses a button in a message (Retry, Send now, Details) does not show or hide a time.
- A message can be reached and toggled with the keyboard.

## Delivery scope

Work type: application change, in v3 only.

Not included: the Messages list (it already shows a time per row), saving which messages were tapped, times on thread posts, a setting shared between devices.

## Completion boundary

- **Normal entry:** Messages, then a conversation.
- **End-to-end outcome:** on zenmemes.com a member opens a conversation, taps two messages and sees both times, taps the clock and sees all times, then sets Message times to Off in Preferences and sees no times and no clock.
- **Recovery:** if the browser cannot save the setting, the controls still work for the page that is open, and the next page starts at On tap. No error shows.
- **Release condition:** merged and deployed, with the flow above checked on zenmemes.com on a phone.

## Risks

1. **A tap conflicts with text selection.** Impact: a reader who copies text toggles times by accident. Check first in Step 3: try select, long-press and link taps on a phone and on a desktop. Mitigation: a tap counts only when no text is selected and the target is not a link or a control.
2. **Times appear after paint.** Impact: the conversation jumps. Mitigation: read the setting in the page's pre-paint script, as Open links beside does.
3. **Density.** Impact: a time makes a short message two lines. Mitigation: the time sits at the end of the last line when it fits; checked at 375 px.
4. **Themes.** The clock is a new icon button with an on state. Check it in every permitted theme.

## Shared component inventory

- **Message and its time:** reuse the hidden `<time>` in [`private_message_item.php`](../../../templates/partials/private_message_item.php). No second time element.
- **Time format:** extend [`message_time.js`](../../../public/assets/message_time.js) with a time-of-day form. Its current form gives "Yesterday" or a date, which repeats the day divider.
- **Transcript pass:** extend the pass in [`private_message_conversation.js`](../../../public/assets/private_message_conversation.js) that already renders each time and the day dividers. It also covers messages that arrive or load later.
- **Header:** extend `conversation-head` in [`private_message_conversation.php`](../../../templates/pages/private_message_conversation.php) and [`private_message_conversation.css`](../../../public/assets/private_message_conversation.css).
- **Preferences row:** reuse the `account-row` select in [`preferences.php`](../../../templates/pages/preferences.php) and the save and reset code in [`preferences.js`](../../../public/assets/preferences.js), as Open links beside and Week starts on do.
- **Pre-paint:** reuse the browser-setting script in [`layout.php`](../../../templates/layout.php).
- **Toggle state:** `aria-pressed`, as the Beside button in [`reading_margins.php`](../../../templates/partials/reading_margins.php).
- **Flag:** one entry in [`FeatureFlagRegistry`](../../../src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php), group Experience, site-mutable, as Saved message copies.
- **New:** the clock button and the tap on a message. No conversation control or message tap exists today.

## Concepts touched

Extended: [feature flags](../../concepts/feature_flags.md) (one flag). Read only: [private message history](../../concepts/private_message_history.md). Candidate concept: message times setting.

## User flow

1. A member opens a conversation. No times show. The clock button is outlined.
2. They tap a message. Its time shows.
3. They tap a second message. Both times show.
4. They tap the first message again. Its time hides; the second stays.
5. They tap the clock. Every message shows its time, and the clock is filled.
6. They tap the clock again. The conversation returns to On tap.
7. In Preferences they set Message times to Off. The conversation shows no times and no clock.

## Success criteria

- A new browser opens a conversation with no times and an outlined clock.
- After taps on three messages, three times show. A tap on one of them hides only that one.
- The clock changes On to On tap and back. The Preferences row shows the same value after each change.
- With Off, the header has no clock, and a tap on a message changes nothing.
- A second tab with the same conversation follows a change made in the first.
- Selecting text in a message, and following a link in a message, change no times.
- With the flag off, the conversation page and Preferences are the same as before this cycle.
- No time appears or disappears after first paint on a reload, in each of the three values.
- The conversation does not scroll sideways at 375 px with On, in any permitted theme.

## Questions

1. "The times shown by taps are not saved. A reload, or a switch to On and back, starts with no times shown." Is this correct?
2. "With JavaScript off, the conversation shows no times, as today." Messages already need JavaScript to be read. Is this acceptable?

## Study checkpoint

Step 2 handoff, 2027-01-02 UTC, single exposed Claude rater. Scope v3 (Step 1 revision 2). Starting revision `a8d29e5`; R1/P2. Projected total **0.25 reaffirmed**.

## Enhancement Requests

None since Step 1 approval.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
