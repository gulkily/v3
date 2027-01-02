> **Feature plan:** [Step 1](./time_format_step1_solution_assessment.md) · [Step 2](./time_format_step2_feature_description.md) · [Step 3](./time_format_step3_development_plan.md) · [Step 4](./time_format_step4_implementation_summary.md)

Debug mode: enabled (`.railspike_debug_on`)
Effort study: railspike-effort / `v3/time_format` ([ledger](../effort_ledger/time_format.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.40**
Status: Step 1 approved 2027-01-02. The approval named no option; Option B (recommended) assumed, with the recommended answers to questions 1, 3 and 4. Question 2: zenmemes.com defaults to 24-hour.
Feedback item: none found in `docs/feedback/items/`. Follows `v3/dm_timestamps` (PR #819, merged).

# Step 1: Solution Assessment — Time format (12-hour or 24-hour)

## Original Query

"Does the browser know about my 24/12-hour preferences?" Then, on the offer of a site-wide "Time format" row in Preferences (Browser default, 12-hour, 24-hour) that every time on the site reads: "Yes, plan 1, please. Should probably be per site default and per user preference?"

## What exists now

Clock times are drawn in three different ways:

| Where | Drawn by | Format today |
| --- | --- | --- |
| Private messages (conversation, Messages list, hover text) | Browser, `message_time.js` | The browser's locale. Chrome and desktop Firefox ignore the system 12/24-hour switch. |
| Event times (board rows, cards, thread, calendar) | Server, `EventTimes::display` | Always 24-hour, as stored ("19:00") |
| Post time on hover (`post_card.php`, `thread_root_card.php`) | Server | Always 24-hour |
| Photo taken time (`ImageReference`) | Server | Always 12-hour ("7:05 PM") |

The calendar's week start is the model for a site default with a personal choice: `calendarWeekStart` in the site profile, `Calendar-Week-Start` in a site pack, and a Preferences row saved in the browser.

## Problem Statement

A reader cannot choose 12-hour or 24-hour times, and the site shows both kinds today.

## All options

- **Site default:** `timeFormat` in the site profile and `Time-Format` in a site pack. Values: `browser`, `12`, `24`. A site that sets nothing gets `browser`.
- **Personal choice:** a Preferences row "Time format" with Browser default, 12-hour and 24-hour. It starts at the site's default and is saved in this browser only.
- **Before paint:** the layout sets the resolved value (12 or 24) on the root element. `browser` is resolved from the browser's own answer.
- **Flag:** `FORUM_TIME_FORMAT_ENABLED` ("Time format"), on by default. With it off, every time is drawn as today.
- **Not changed:** stored records, the event time field in the composer (24-hour `HH:MM`), `.txt` and API output, calendar feeds.

## Concepts touched

- [Site profile](../../concepts/site_profile.md): one key added.
- [Message times setting](../../concepts/message_times_setting.md): reads the new value.
- [Feature flags](../../concepts/feature_flags.md): one flag added.
- Candidate concept: time format setting.

## Option A — Private messages only

**Estimate: 0.15**

Storage changes: none.

The setting applies to the times the browser already draws: message times, the Messages list and their hover text.

- Pro: small. One script, `message_time.js`, draws all of them.
- Con: events stay 24-hour and photo times stay 12-hour. A reader who chooses 12-hour still sees "19:00" on an event.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option B — Every clock time a reader sees

**Estimate: 0.40**

Storage changes: none.

As Option A, and the server-drawn times follow the setting too: event times, post hover times and photo taken times. The server writes both forms of each time; CSS shows one from the root value. The page HTML stays the same for every reader, and a browser without scripts shows the site default.

- Pro: one choice, honoured everywhere. Removes today's mix.
- Pro: works on cached and pre-built pages, and without JavaScript.
- Con: touches the shared row definitions (`event_block` and its browser twin), so more to check in every theme.
- Con: with `browser` as the default, event times change from "19:00" to "7:00 PM" for readers whose browser prefers 12-hour.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option C — Option A now, the rest later

**Estimate: 0.15** (this cycle; the later cycle is about 0.30)

Storage changes: none.

Build Option A with the site default and the Preferences row in their final shape. A second cycle brings events, posts and photos under the same setting.

- Pro: the setting exists soon, and message times are where the question came from.
- Con: the mix of formats stays visible until the second cycle, and the row promises more than it does.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Recommendation

Option B, as a complete vertical slice: choose 24-hour in Preferences and see "19:00" on an event, "19:05" on a message and on a photo. At 0.40 it fits one cycle. A setting named "Time format" that changes only messages would read as a fault.

## Open questions

1. "Is `browser` a permitted site default, and the default for a site that sets nothing?" Recommended: yes.
2. "What is zenmemes.com's default: browser, 12-hour or 24-hour?" Answered 2027-01-02: 24-hour. On zenmemes.com a reader who has chosen nothing then sees 24-hour times: messages change from the browser's format, and in Option B photo times change from 12-hour. Event and post hover times stay as they are.
3. "With a 12-hour result, do event times change from '19:00' to '7:00 PM'?" Recommended: yes; that is the purpose of Option B.
4. "Does the post time on hover follow the setting?" Recommended: yes. It stays in the server's time zone as today; local time zone is a separate matter.

## Risks

- Two forms in the HTML. A screen reader or a copy of the page text must get one time, not both. Step 2 names the rule (the hidden form is not read and not copied).
- `browser` resolution differs by browser. The pre-paint script asks the browser which hour cycle it uses; Step 3 checks Chrome, Firefox and Safari.
- Shared row definitions change. `./v3 render-definitions` and its parity test cover the PHP and browser twins.

## Effort snapshot

`v3/time_format` · Step 1 intake and handoff · 2027-01-02 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.40** for Option B (A 0.15, C 0.15 for its first cycle; alternatives, not summed) · scope v1 from `139af93` · reference R1 · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
