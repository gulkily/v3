> **Feature plan:** [Step 1](./multi_day_strip_step1_solution_assessment.md) · [Step 2](./multi_day_strip_step2_feature_description.md) · [Step 3](./multi_day_strip_step3_development_plan.md) · [Step 4](./multi_day_strip_step4_implementation_summary.md)

# Step 1: Solution Assessment — A multi-day event is one strip

Cycle: `v3/multi_day_strip`; Mode: staged.
Debug mode: enabled — [debug log](./multi_day_strip_debug_log.md)
Effort study: `railspike-effort` / `v3/multi_day_strip`; host ledger [multi_day_strip.md](../effort_ledger/multi_day_strip.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.35**
Storage changes: none in any option.
Feedback: [PF-20261227-F07](../../feedback/items/PF-20261227-F07.txt)
Status: Approved Step 1 (Option B), 2026-12-29 ("I agree with your assessment for option B. Approved. Step 1.")

## Original Query

In the thread (2026-12-27), with a screenshot of the month calendar: "all the items blend together, mockup to fix?" On the mockup (2026-12-28): "that looks very nice, please one-shot if you think it's eligible."

In chat (2026-12-28), asking for unfinished calendar work: "such as having a multi-day event be one strip rather than multiple listings". Then, to the offer of Railspike Step 1 for the strip: "Please go ahead."

## Problem

A multi-day event is listed again in every day it covers. The Standup Comedy Crash Course (Jan 4 to 29) was drawn in 26 squares. The repeats fill the squares, and the one-day events are hard to find between them.

## What exists now

- `CalendarDays::derive()` puts an event into every day from its first day to its last day. `templates/pages/calendar.php` then draws each day's list. Nothing marks an entry as part of a longer event.
- Each square shows up to three titles, then `+N more`. A title wraps to several lines and is underlined like any link.
- One-word lowercase all-day events are day names (`DayLabel`). They are drawn beside the date and are not in this change.
- The server draws the weeks in the site's order. When a person chose the other order in Preferences, a script in the page moves the day squares into new week rows before paint ([monday_first_calendar](../monday_first_calendar/monday_first_calendar_step4_implementation_summary.md)). **A strip that is drawn per week must stay correct after that move.** This is why the change was not a one-shot.
- On a phone, a square shows a count. With Show titles on, it shows tiny titles.
- The calendar query already reads each event's time (`event_time`).

## Concepts touched

[Calendar](../../concepts/calendar.md) in every option.

## Shared by every option

- **A strip, not a list entry.** A multi-day event shows as a coloured strip that continues from square to square. Its title shows one time at the event's first day and one time at the start of each later week.
- **Lanes.** Each multi-day event in a month gets a fixed row (a lane) in the squares, so its strip stays at one height. Lanes are counted per month, not per week, so they do not change when the week order changes.
- **One-day entries.** One line each, time first when there is a time, no underline. This is from the same mockup.
- **Links.** A click on a strip opens the event's thread. A click on the rest of the square opens the day, as now.
- **Day pages, the `.ics` feed and the tag calendars' data do not change.** Tag calendars get the strips because they use the same template.

## Option A — Strip pieces in each square, CSS only

**Estimate: 0.25**

Storage changes: none

The server keeps one entry per day, as now, and marks it as first, middle or last. CSS joins the pieces into a strip. The title shows in the first day, and in the first square of each week row (`td:first-child`), so it is still correct after the script moves the squares.

- Pro: no change to the week script, and it works without JavaScript in both week orders.
- Pro: smallest change.
- Con: the title is cut at the width of one day. "Standup Comedy Crash Course" shows as about "Standup Comedy…".

Driver: lane assignment in PHP and the strip CSS in every theme. Uncertainty: low.

## Option B — A, and the title uses the full width of the strip

**Estimate: 0.35**

Storage changes: none

As Option A, plus each title is told how many days its strip continues in that week, and it can use that width. The server writes the number for the site's week order. The week script, which already moves the squares, counts again for the other order.

- Pro: matches the mockup. A long title is readable.
- Pro: without JavaScript the site's order is fully correct.
- Con: the count is in two places (PHP and the page script). A browser test must hold them equal.
- Con: a title that crosses square borders needs care in Safari and in the themes.

Driver: the title across squares, and the second count in the script. Uncertainty: medium, from the cross-square title on phones.

## Option C — The server draws both week orders

**Estimate: 0.45**

Storage changes: none

The server writes each month two times, Sunday-first and Monday-first, with full-width titles in both. The page shows one of them. The script only chooses, and the code that moves squares is removed.

- Pro: one renderer. No layout work in the browser.
- Pro: full-width titles in both orders without JavaScript on the site's order.
- Con: the calendar's HTML is two times as large, on a page that phones keep as a saved copy.
- Con: it rebuilds the Monday-first work that shipped on 2026-12-23, before its iPhone check is done. Today, the day's link and the tests expect one square per date.

Driver: a second grid, and the changes to today, the titles toggle and the week tests. Uncertainty: medium.

## Recommendation

**Option B.** It gives the result in the mockup. The risk is in one known place, the title across squares. If that fails on a phone, Option A is the same build without the wide title, so the work is not lost.

Proposed limits for Step 2:

- Up to two strips show in a week. More multi-day events in the same days go to `+N more`.
- Strips take the top rows of a square. One-day entries follow them.

Left out:

- Recurring events ([PF-20261226-F13](../../feedback/items/PF-20261226-F13.txt)). A weekly series is a different record question.
- `#hide` on a thread does not remove its event from the calendar. That is a separate item.
- A week view, and the day name display issues ([PF-20261225-B08](../../feedback/items/PF-20261225-B08.txt)).

## Open questions

1. "On a phone in the count view, a multi-day event shows as a thin colour strip with no text."
2. "Each strip gets one of four theme colours by its lane. The colour has no meaning."
3. "One-day entries change to one line, time first, no underline, in this cycle."
4. "At most two strips show in a week; more go to +N more."

Proposed answer to each: yes.

2026-12-29: the maintainer approved Step 1 and did not change these. Step 2 carries the four proposed answers and lists them again for review.

## Mockup

The mockup of 2026-12-27 (reply-20261227001331-04d93541) shows the target for Options B and C. Option A differs only in the short title.

## Study snapshots

- 2026-12-29 UTC, Step 1 handoff: **0.35** for Option B (A 0.25, C 0.45; alternatives, not summed). Rated after reading the calendar template, styles and `CalendarDays`; no pristine intake. Scope v1, reference R1, protocol P2, starting revision `db41dec19`. Single exposed rater: Claude. R1 hashes not re-verified. Anchor: `v3/monday_first_calendar` 0.30 at close.

- 2026-12-29 UTC, Approved Step 1 at **0.35** (Option B); no score change.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
