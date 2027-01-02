> **Feature plan:** [Step 1](./dm_timestamps_step1_solution_assessment.md) · [Step 2](./dm_timestamps_step2_feature_description.md) · [Step 3](./dm_timestamps_step3_development_plan.md) · [Step 4](./dm_timestamps_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/dm_timestamps` ([ledger](./effort_ledger/dm_timestamps.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.25**
Status: awaiting approval (revision 2, 2027-01-02: one setting with three values, Off / On / On tap; mockup made)
Feedback item: none found for this request in `docs/feedback/items/`. Related: PF-20261111-F57 (Keep and show all of a post's times, untriaged; about posts, not messages).

# Step 1: Solution Assessment — DM timestamps

## Original Query

Please add an option for timestamps in DM (just make it a toggle), full Railspike. Commenting on v3/ZenMemes.

## What exists now

- Every message in a conversation already carries its time (`templates/partials/private_message_item.php`). The `ui_messages` cycle hid it from view; screen readers still read it.
- A conversation shows day dividers (Today, Yesterday, a date). It shows no time of day.
- `public/assets/message_time.js` formats message times. For a message older than today it gives "Yesterday" or a date, which repeats the divider.
- Preferences (`/tools/preferences/`) holds per-browser settings as rows. Each is read before first paint.

## Problem Statement

A reader cannot see when a message in a conversation was sent.

## All options

- Off by default. The conversation looks as it does now until the toggle is on.
- With the toggle on, each message shows its time of day (for example 14:05) in small text. The full date and time stay on hover and for screen readers.
- The choice is saved in this browser only, and is applied before first paint.
- New feature flag `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED` ("Message times"), on by default, site-mutable. With the flag off there is no toggle and no times.
- The Messages list is not changed. It already shows a time per row.

## Concepts touched

- [Feature flags](../concepts/feature_flags.md): one flag added.
- [Private message history](../concepts/private_message_history.md): read; not changed.
- [Layer setting](../concepts/layer_setting.md): only if the toggle should follow the π button (open question 3).

## Option A — Row in Preferences

**Estimate: 0.12**

Storage changes: none.

Preferences gets one row, "Message times", with Off and On, like "Open links beside". The conversation page reads the setting before paint and shows or hides the times.

- Pro: the smallest change. Reuses the Preferences row, its storage pattern and the existing time element.
- Pro: adds no control to the conversation.
- Con: the toggle is two taps away from the conversation (Tools, Preferences).

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option B — Toggle in the conversation header

**Estimate: 0.18**

Storage changes: none.

The conversation header gets one small clock button beside the name. A tap shows or hides the times at once and saves the choice. Preferences gets the same row as Option A, so the setting is listed with the others.

- Pro: one tap, in the place where the times are wanted.
- Con: one more control in a header that was cleaned in `ui_messages`.
- Con: a new icon button to draw and check in every theme.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option C — Tap a message to show its time

**Estimate: 0.15**

Storage changes: none.

No setting. A tap on a message shows its time under it; a second tap hides it.

- Pro: nothing to find or configure.
- Con: not a toggle, so not what was asked. Shows one time, not all.
- Con: a tap on a message competes with selecting text.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Recommendation

Original (2027-01-02): Option A, with Option B's header button as a later one-shot.

## Revised direction (revision 1, 2027-01-02)

**Estimate: 0.18**

Storage changes: none.

The maintainer asked for "A+B, connected together". The cycle builds both controls on one setting:

- The Preferences row "Message times" (Off, On).
- The clock button in the conversation header.
- Both read and write the same saved value. A change in one place shows in the other, including in a conversation that is open in another tab.
- One flag, `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED`, covers both controls and the times.

This is a complete vertical slice: tap the clock in a conversation, see a time on each message, and find Message times set to On in Preferences.

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Revised direction (revision 2, 2027-01-02)

**Estimate: 0.25**

Storage changes: none.

This revision replaces revision 1 and the "Off by default" line in "All options". The maintainer asked for "on/off/click individual" and answered the questions that followed. The setting "Message times" has three values:

- **On tap** (default). No times show. A tap on a message shows that message's time. The time stays until the same message is tapped again. A tap on another message does not hide it, so several times can show together.
- **On.** Every message shows its time.
- **Off.** No times show, and a tap does nothing. The clock button is hidden.

Controls:

- The clock button in the conversation header switches between On and On tap.
- The Preferences row "Message times" has all three values. It is the only place to select Off, and the only place to leave Off.
- Both controls read and write the same saved value. A change in one place shows in the other.
- One flag, `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED`, covers the setting, both controls and the tap.

Assumption to confirm in Step 2: the times shown by taps are not saved. A reload, or a switch to On and back, starts with no times shown.

Mockup: design canvas "DM timestamps mockup" (On, On tap, Off, Preferences).

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Open questions

1. "Is the toggle a row in Preferences, or a button in the conversation?" Answered 2027-01-02: both, on one setting.
2. "Does a run of messages from one sender show a time on each message, or one time for the run?" Answered 2027-01-02: each message.
3. "Does the toggle show for everyone, or only in the advanced layer?" Answered 2027-01-02: everyone.
4. "What does the clock button in the header do with three values?" Answered 2027-01-02: it switches between On and On tap. Off hides the clock button. Preferences are mainly for power users, so three values there are acceptable.
5. "Which value is the default?" Answered 2027-01-02: On tap.

## Risks

- First paint. The times must not appear after the page has painted. The setting is read by the same pre-paint script pattern as the other Preferences rows.
- Header button (revision 1). The clock is a new icon button. It needs a visible on state, a 44px tap target, and a check in every theme.
- Tap (revision 2). A tap must not act when the reader selects text or follows a link in a message. A message must also be reachable by keyboard.
- Density. `ui_messages` aimed for many short messages per screen. The time sits on the message's last line where it fits, so a short message stays one line.

## Effort snapshot

`v3/dm_timestamps` · Step 1 intake and handoff · 2027-01-02 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.12** for Option A (B 0.18, C 0.15; alternatives, not summed) · scope v1 from `304cb36` · reference R1 · measured time unknown.

Revision 1 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.18** for A+B on one setting (was 0.12 for A) · scope v2: changed scope at the maintainer's request, not new understanding · reference R1.

Revision 2 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.25** for three values with tap (was 0.18) · scope v3: changed scope at the maintainer's request · reference R1.

## Enhancement Requests

- Request: "A+B, connected together?" (maintainer, 2027-01-02) / Disposition: in scope; Step 1 revised to build both controls on one setting / Approval status: awaiting Approved Step 1 / Outcome: revision 1 above.
- Request: "What if it is on/off/click individual?", then: tapped times stay until tapped again; the clock switches On and On tap; Off hides the clock; On tap is the default (maintainer, 2027-01-02) / Disposition: in scope; Step 1 revised / Approval status: awaiting Approved Step 1 / Outcome: revision 2 above.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
