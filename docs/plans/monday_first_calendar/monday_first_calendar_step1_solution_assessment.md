> **Feature plan:** [Step 1](./monday_first_calendar_step1_solution_assessment.md) · [Step 2](./monday_first_calendar_step2_feature_description.md) · [Step 3](./monday_first_calendar_step3_development_plan.md) · [Step 4](./monday_first_calendar_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./monday_first_calendar_debug_log.md))

Status: Approved Step 1 (revision 1, Option C), 2026-12-23 ("approved step 1")

Effort study: `railspike-effort` / `v3/monday_first_calendar`; [host ledger](../effort_ledger/monday_first_calendar.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.25** (revision 1; original 0.15 for Option A)

Feedback: no matching item in `docs/feedback/items/`.

# Step 1: Solution Assessment — Monday-first calendar

## Original Query

"For ZenMemes, can you please make a Monday-first calendar option, full Railspike." Follow-up: "I guess I meant for v3/ZenMemes."

## Problem

The month grids at `/calendar` and `/calendar/<tag>` always start the week on Sunday, and nobody can change that.

## What exists now

- `CalendarPageController::monthGrid()` lays out the weeks, and `templates/pages/calendar.php` holds the weekday names. No other page draws a month grid.
- Every viewer gets the same calendar HTML. A script in the page marks today and applies "Show titles" before first paint.
- `/tools/preferences/` holds settings saved in this browser, such as Theme and Thread view.
- Typed dates such as "next Friday" already count weeks from Monday. No option here changes that.

## Concepts touched

[Calendar](../../concepts/calendar.md) in every option. [Site profile](../../concepts/site_profile.md) and [site pack](../../concepts/site_pack.md) in Options B and C.

## Option A — Each person chooses, in Preferences

**Estimate: 0.15**

Storage changes: none

Preferences gets a "Week starts on" row with Sunday and Monday. The choice is saved in this browser. The calendar page's script moves the day squares into Monday-first weeks before first paint. Sunday stays the default.

- Pro: each person gets the week they are used to, and nobody else's calendar changes.
- Pro: the server HTML stays the same for everyone, so cached and offline copies follow the setting too.
- Con: without JavaScript the calendar stays Sunday-first.
- Con: the choice does not follow a person to their other devices.

Driver: rebuilding the weeks in the page, since a month can gain or lose a row. Uncertainty: low.

## Option B — The site chooses

**Estimate: 0.15**

Storage changes: none

The site profile and site pack get a week-start setting beside `Calendar-Time-Zone`. The server draws the weeks in that order for everyone on that site.

- Pro: works without JavaScript and in old browsers.
- Pro: suits a site whose whole community starts the week on Monday.
- Con: one person can't choose. Setting it for ZenMemes changes the calendar for everyone there.
- Con: the operator edits a profile or pack, not a page.

Driver: a new profile and pack field with its checks. Uncertainty: low.

## Option C — Site default plus personal choice

**Estimate: 0.25**

Storage changes: none

This combines A and B. The site sets the default order, and each person can override it in Preferences.

- Pro: covers every case, including sites without JavaScript.
- Con: two settings and more combinations to test, before any site has asked for its own default.

Driver: both paths and their combinations. Uncertainty: low.

## Recommendation

**Option C**, chosen by the maintainer on 2026-12-23 ("option c, please"). The first version of this step recommended Option A because no site had asked for its own default.

How the two settings work together:

- **The site default draws the page.** The server lays out the weeks in the site's order, so it works without JavaScript.
- **A personal choice wins in that browser.** It works in both directions: Monday on a Sunday site, or Sunday on a Monday site.
- **No personal choice means the site default.** Reset all preferences returns to it.
- **Every site keeps Sunday until its operator changes it.** That includes ZenMemes, so nobody's calendar changes when this ships.

Two smaller choices carry over from Option A:

- **The personal control is only in Preferences.** The calendar's link row is already full on a phone.
- **No guessing from the browser's language.** That would rearrange the calendar for people who never asked.

It is one cycle with two slices. The site default comes first and is useful alone. The Preferences row follows.

Left out: a `?week=monday` address. It would not be remembered, and `PRINCIPLES.md` keeps state out of URLs unless a page needs it.

*— Revised by Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

## Study checkpoint

2026-12-23 UTC — Intake and Step 1 handoff. Scope v1: Option A, with tests, reference docs and recovery through Reset all preferences. Starting revision `f9d7b10`; R1 / P2. Projected total **0.15**; options 0.15 / 0.15 / 0.25, not additive. Single Claude rater, exposed: the code was read before rating, so there is no blind intake. R1 hashes were not re-verified.

2026-12-23 UTC — Step 1 revision 1. Scope v2: Option C, chosen by the maintainer. Projected total 0.15 → **0.25** (changed scope). Option estimates reaffirmed. Same R1 / P2, single exposed Claude rater.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*
