> **Feature plan:** [Step 1](./multi_day_strip_step1_solution_assessment.md) · [Step 2](./multi_day_strip_step2_feature_description.md) · [Step 3](./multi_day_strip_step3_development_plan.md) · [Step 4](./multi_day_strip_step4_implementation_summary.md)

# Step 3: Development Plan — A multi-day event is one strip

Cycle: `v3/multi_day_strip`; Mode: staged.
Debug mode: enabled — [debug log](./multi_day_strip_debug_log.md)
Effort study: `railspike-effort` / `v3/multi_day_strip`; host ledger [multi_day_strip.md](../effort_ledger/multi_day_strip.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.35**
Storage changes: none
Feedback: [PF-20261227-F07](../../feedback/items/PF-20261227-F07.txt)
Status: Step 3 written 2026-12-29; awaiting approval

Approved scope: [Step 2](./multi_day_strip_step2_feature_description.md) (maintainer, 2026-12-29: "Approve step 2."; approval commit `4dd8f6e`).

## Completion Contract

- **Normal entry:** open `/calendar` or `/calendar/<tag>` in a month that has a multi-day event.
- **End-to-end outcome:** the event is one strip in each week with its title at the start, and one-day events are one line each. This is true in both week orders on first paint.
- **Recovery:** if the wide title fails on a phone, one style rule limits the title to one day's width (Stage 3 keeps that rule ready). No data changes, so going back to an older release needs nothing more.
- **External check:** the maintainer opens January 2027 on zenmemes.com from his iPhone after deploy, in Monday-first and Sunday-first.
- **Release condition:** PR merged and deployed, and that check passed.

## Checked before planning

- **The calendar tests pass on `main`.** Smoke set plus `CalendarPageTest` at `ae3458f`: 555 run, 555 passed. No test needs repair first.
- **A title can cross squares.** A throwaway page with the calendar's table rules was run in Chromium. A title in the first square showed across four squares and was cut at the end of the strip. It needed two things: squares that hold a strip do not clip, and the first piece sits above the later pieces.
- **WebKit was not run.** The workspace has only Chromium. Safari is checked in Stage 3 if WebKit can be installed there, and in all cases by the iPhone check.
- **The day page shares the day data.** `CalendarPageController` calls `CalendarDays::derive()` for the grid and for `/calendar/<date>`. New fields on an entry must not change the day page.
- **Themes have enough colours.** All 25 themes define `--active-line`, `--status-ok`, `--status-warning` and `--ink-soft`. The four strip colours can be made from these, so no theme file changes.

## Key Risks

- **High risk: the wide title in Safari.** Impact: a title is hidden by the next square or goes past its strip on the maintainer's phone. Early validation: WebKit in Stage 3 before the script work; the iPhone check at the end. Mitigation: the one-day-width title, which Stage 2 delivers first and Stage 3 keeps as one rule.
- **Two counts of strip width.** Impact: a title too long or too short in the person's own week order. Early validation: a browser test that compares a Sunday page changed to Monday with a Monday page from the server, for every start weekday. Mitigation: both counts read the same marks on the squares.
- **Day page or feed changes by accident.** Impact: different output outside the grid. Early validation: Stage 1 compares the day page and `.ics` output before and after. Mitigation: only add fields; do not change entry order.

## Stage 1

**Estimate: 0.06**

- Goal: each grid entry knows its place in its event and its lane.
- Dependencies: Approved Step 3; branch `feat/multi-day-strip` from `main`.
- Expected changes:
  - New `CalendarStrips::forMonth(array $days, string $firstDay, string $lastDay): array`. For one month it gives each multi-day event a lane (0, 1, 2…), lowest free lane first, in the order the days already list events. It marks each of the event's entries as `first`, `middle` or `last` in that month, and records if the event continues before or after the month.
  - `CalendarPageController::monthGrid()` calls it. `CalendarDays::derive()` is not changed.
  - No page output changes in this stage.
- Verification approach: a new `CalendarStripsTest`: two overlapping events, three overlapping events, an event across a month end, a one-day event (no lane), and a declined event (absent). `CalendarPageTest` confirms the grid, day page and `.ics` output are the same as before.
- Estimate details: driver: lane rules at month edges; uncertainty: low.
- Risks or open questions:
  - Impact: a lane that changes in the middle of an event.
  - Early warning / validation: the overlap tests check one lane for every day of each event.
  - Mitigation: lanes are given per event, not per day.
- Canonical components/API contracts touched: `CalendarPageController.php` month grid, extended; `CalendarDays.php`, reused unchanged.

## Stage 2

**Estimate: 0.10**

- Goal: a multi-day event shows as one strip, with a title one day wide. This stage can ship without Stage 3.
- Dependencies: Stage 1.
- Expected changes:
  - `templates/pages/calendar.php`: strips come first in a square, in lane order, with an empty row for a free lane below a used one. Lanes 0 and 1 show. Other multi-day events and one-day events past three count in `+N more`.
  - The title shows on the event's first day and in the first square of each week row. The rule uses the row's first square, so it stays correct when the week script moves squares.
  - `public/assets/calendar.css`: strip pieces join across squares; four lane colours from existing theme variables; a confirmed event keeps its ✓.
  - Phone count view: a thin strip with no text. Show titles: the strip with a tiny title.
  - A strip opens its thread. The rest of the square opens the day.
- Verification approach: `CalendarPageTest` for the markup and the two-strip limit. `tests/browser/calendar.mjs`: one title per week, strip at one height in every square, clicks, 390 px with no sideways scroll. `calendar_weeks.mjs`: titles at each row start after a change of week order, with JavaScript off for the site's order.
- Estimate details: driver: strip styles on phone and wide screens; uncertainty: low.
- Risks or open questions:
  - Impact: strips push one-day events out of a phone square.
  - Early warning / validation: screenshots at 390 px with two strips and three one-day events.
  - Mitigation: the two-strip limit; strip rows are thin on a phone.
- Canonical components/API contracts touched: the month grid template and `calendar.css`, extended; `ZoomTable` text size and the titles toggle, reused.

## Stage 3

**Estimate: 0.10**

- Goal: the title uses the width of its strip in each week, in both week orders.
- Dependencies: Stage 2.
- Expected changes:
  - The server writes, on each shown title, the number of days its strip continues in that week, for the site's order. For a later week the title is in the row's first square.
  - `forumCalendarWeeks` in `calendar.php`: after it moves the squares, it counts the same number again from the marks on the squares and places the week-start titles.
  - `calendar.css`: the title's width follows that number. One rule, kept and tested, returns the title to one day's width.
- Verification approach: first, the title across squares in WebKit, if it can be installed. Then `calendar_weeks.mjs`: for every start weekday, a Sunday page changed to Monday equals a Monday page from the server, and the reverse; Back after a change in Preferences; a slow streamed load shows no jump.
- Estimate details: driver: the second count in the page script; uncertainty: medium, from Safari.
- Risks or open questions:
  - Impact: the wide title fails in Safari (see Key Risks).
  - Early warning / validation: the WebKit run comes before the script work.
  - Mitigation: turn on the one-day-width rule and record the reason; the cycle still delivers the strip.
- Canonical components/API contracts touched: the calendar page's before-paint week script, extended.

## Stage 4

**Estimate: 0.04**

- Goal: one-day events are easy to read.
- Dependencies: Stage 2.
- Expected changes: in the grid, a one-day event is one line, cut with an ellipsis, with its start time first when it has one, and no underline until hover or focus. The time uses the event's stored time text. Phone Show titles keeps its two-line tiny titles.
- Verification approach: `CalendarPageTest` for the time and its absence on all-day events. `calendar.mjs` for one line per entry and a visible focus mark.
- Estimate details: driver: small template and style change; uncertainty: low.
- Risks or open questions:
  - Impact: links are harder to see without an underline.
  - Early warning / validation: view in Gloss, Gloss Dark and Word97.
  - Mitigation: keep the link colour; underline on hover and focus.
- Canonical components/API contracts touched: `EventTimes` time text, reused; the month grid template, extended.

## Stage 5

**Estimate: 0.06**

- Goal: confirm the whole path and hand it over.
- Dependencies: Stages 1 to 4.
- Expected changes: `docs/reference/calendar.md` and the calendar concept; the Step 4 summary, ledger, plan index and feedback item. No product change unless a check fails.
- Verification approach:
  - The calendar at 390 px and 1280 px in Gloss, Gloss Dark, Word97 and Bubblegum, in both week orders, with Show titles, π and text size changes.
  - A local copy of the January 2027 events: the 26-day course and the four prayer nights.
  - Smoke set plus `CalendarPageTest`, `CalendarStripsTest` and the calendar browser tests. The full suite is not run.
  - PR opened with checkout commands. After deploy, the maintainer's iPhone check: open the calendar two times, because the first opening can show the saved copy.
- Estimate details: driver: visual checks across themes; uncertainty: low.
- Risks or open questions:
  - Impact: a desktop browser at phone size can miss an iPhone fault.
  - Early warning / validation: the iPhone check.
  - Mitigation: the cycle stays open until it passes.
- Canonical components/API contracts touched: none new.

## Concepts touched

[Calendar](../../concepts/calendar.md): changed in Stage 5. [Kept page copies](../../concepts/kept_page_copies.md): used unchanged.

## Study checkpoint

2026-12-29 UTC — Step 3 handoff. Scope v1 unchanged. Projected total **0.35** reaffirmed. Stage work 0.06 / 0.10 / 0.10 / 0.04 / 0.06, not additive. R1 / P2, single exposed Claude rater.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
