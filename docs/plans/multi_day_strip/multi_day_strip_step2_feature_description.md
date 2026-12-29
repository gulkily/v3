> **Feature plan:** [Step 1](./multi_day_strip_step1_solution_assessment.md) · [Step 2](./multi_day_strip_step2_feature_description.md) · [Step 3](./multi_day_strip_step3_development_plan.md) · [Step 4](./multi_day_strip_step4_implementation_summary.md)

# Step 2: Feature Description — A multi-day event is one strip

Cycle: `v3/multi_day_strip`; Mode: staged.
Debug mode: enabled — [debug log](./multi_day_strip_debug_log.md)
Effort study: `railspike-effort` / `v3/multi_day_strip`; host ledger [multi_day_strip.md](../effort_ledger/multi_day_strip.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.35**
Storage changes: none
Feedback: [PF-20261227-F07](../../feedback/items/PF-20261227-F07.txt)
Status: Approved Step 2, 2026-12-29 ("Approve step 2.")

Approved direction: Step 1 Option B, strip pieces in each square with a title that uses the strip's width in each week (maintainer, 2026-12-29: "I agree with your assessment for option B. Approved. Step 1."; approval commit `b22504b`).

## Problem

The month calendar lists a multi-day event again in every day it covers. A long event fills the squares, and the one-day events are hard to find.

## User stories

- As a reader, I want a multi-day event to show as one strip so that I see how long it is.
- As a reader, I want one-day events on one line each so that I can find them fast.
- As a person who chose the other week order, I want the strips to be correct in my order.
- As a phone user, I want to see that a day is in a multi-day event without more text in the square.

## Core requirements

- **One strip.** An event with a last day after its first day shows as a strip from its first day to its last day. The strip keeps one height through the month.
- **One title per week.** The title shows at the event's first day and at the start of each later week. It can use the width of the strip in that week, and it is cut at the end of the strip.
- **Correct in both week orders.** The strips and titles are correct on first paint in the site's order and in a person's own order. Without JavaScript, the site's order is correct.
- **At most two strips in a week.** Other multi-day events in the same days count in `+N more`.
- **One-day events.** One line each, the time first when the event has a time, no underline. Up to three show, then `+N more`, as now.
- **Clicks stay the same.** A strip opens its thread. The rest of the square opens the day.

## Delivery scope

Work type: application change.

- Where: the month grids at `/calendar` and `/calendar/<tag>`.
- Phone, count view: a thin colour strip with no text. The count stays as it is.
- Phone, Show titles: the strip with its tiny title, the same as on a wide screen.
- Colour: each strip gets one of four theme colours by its lane. The colour has no meaning. A confirmed event keeps its ✓.
- No new feature flag, setting or interface text.
- Documentation: the calendar reference and the [calendar](../../concepts/calendar.md) concept.

Carried from Step 1's open questions, each with the proposed answer yes; the maintainer approved Step 1 without changing them: the thin strip in the phone count view, four colours by lane, one-line one-day events in this cycle, and the limit of two strips.

Not included: day pages, the `.ics` feed, day names (`DayLabel`), recurring events ([PF-20261226-F13](../../feedback/items/PF-20261226-F13.txt)), `#hide` on the calendar, a week view, and the day name display issues ([PF-20261225-B08](../../feedback/items/PF-20261225-B08.txt)).

## Completion boundary

- Normal entry: open the calendar in a month that has a multi-day event.
- End-to-end outcome: the event is one strip per week with its title, and one-day events are one line each.
- Recovery: if the wide title fails on a phone, the title is limited to one day's width (Step 1 Option A). This is a style change only, with no change to the page's data.
- Release condition: merged, deployed, and checked on zenmemes.com from an iPhone in both week orders.

## Known user or environment

The maintainer uses ZenMemes on an iPhone, sometimes from the installed app, with Monday first. He opens the calendar on January 2027 and checks the Standup Comedy Crash Course (Jan 4 to 29) and the Aletheia prayer nights (Jan 12 to 15). A calendar page saved on the phone before this ships keeps the old lists until it loads again online. Evidence: his check after deploy. A desktop browser at phone size does not replace it.

## Risks

- **Title across squares.** Impact: a title is hidden by the next square or goes past the end of its strip, most probably in Safari. Check first: a real WebKit run in Step 3's first stage, before the other stages. Mitigation: the Option A title.
- **Two counts of strip width.** The server counts for the site's order and the page script counts for the other order. Impact: a title too long or too short in one order. Check first: one browser test that compares both orders for every start weekday.
- **Themes.** Impact: a strip colour with low contrast in one of the themes. Check first: use colours each theme already defines, and view the strips in Gloss, Gloss Dark, Word97 and Bubblegum.
- **Month edges.** An event that starts in one month and ends in the next shows in two grids. Impact: a wrong first or last piece. Check first: a test event across a month end.

## Shared component inventory

- Month grid (`CalendarPageController::monthGrid()`, `templates/pages/calendar.php`): extended. It is the only month grid.
- Day data (`CalendarDays::derive()`): extended with each entry's place in its event (first, middle, last) and its lane. The day page uses the same data and must not change.
- Week script in `calendar.php` (`forumCalendarWeeks`): extended to count strip widths after it moves the squares.
- Calendar styles (`public/assets/calendar.css`), the titles toggle and text size (`ZoomTable`): reused, with new strip rules.
- Event time text (`EventTimes`): reused for the time on one-day events.
- Browser tests `tests/browser/calendar.mjs` and `calendar_weeks.mjs`, and `CalendarPageTest`: extended.

No new component is needed.

## Concepts touched

[Calendar](../../concepts/calendar.md): changed. No new concept.

## Simple user flow

1. Open the calendar.
2. See a multi-day event as one strip in each week, with its title at the start.
3. Read the one-day events under the strips, one line each.
4. Click a strip to open its thread, or a square to open the day.

## Success criteria

- A 26-day event shows its title 4 or 5 times in a month, not 26 times.
- For every start weekday, the strips and titles are the same in a Sunday-first page changed to Monday as in a Monday-first page from the server.
- With JavaScript off, strips and titles are correct in the site's order.
- The first painted frame already shows the strips in the chosen order.
- The day page and the `.ics` feed give the same output as before.
- No sideways scroll at 390 px with strips shown.

## Study checkpoint

2026-12-29 UTC — Step 2 handoff. Scope v1 (Option B) unchanged. Projected total **0.35** reaffirmed. R1 / P2, single exposed Claude rater.

2026-12-29 UTC — Approved Step 2 at **0.35**; no score change.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
