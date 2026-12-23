> **Feature plan:** [Step 1](./monday_first_calendar_step1_solution_assessment.md) · [Step 2](./monday_first_calendar_step2_feature_description.md) · [Step 3](./monday_first_calendar_step3_development_plan.md) · [Step 4](./monday_first_calendar_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./monday_first_calendar_debug_log.md))

Status: Built (Steps 1–4), 2026-12-23; merge, deploy and iPhone check pending

Effort study: `railspike-effort` / `v3/monday_first_calendar`; [host ledger](../effort_ledger/monday_first_calendar.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.30**

Storage changes: none

# Step 4: Implementation Summary — Monday-first calendar

Planning commits: Step 1 `5583294`, Step 2 `9b83998`, Step 3 `522578f`. Branch: `feat/monday-first-calendar` from `522578f`.

Entry projection, 2026-12-23 UTC: **0.30** reaffirmed for scope v2 (R1 / P2, single exposed Claude rater). Original stage work: 0.02 / 0.08 / 0.14 / 0.06.

## Stage 1 - Calendar tests pass on main

**Original estimate: 0.02**

**Retrospective stage work: 0.02**

- Changes: `CalendarPageTest::testNavLinksToTheCalendarWhileEventSupportIsOn` expects Calendar as a fixed phone tab, as PR #715 delivers. No product change.
- Verification:
  - Before: the smoke set plus `CalendarPageTest`, `PreferencesPageTest` and `SitePackTest` ran 561 tests; this one failed (reproduced on `main`).
  - After: `./v3 test CalendarPageTest` passes.
- Notes: the full suite was not run.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

## Stage 2 - Site default

**Original estimate: 0.08**

**Retrospective stage work: 0.08**

- Changes:
  - `SiteProfileRegistry.php`: optional `calendarWeekStart` (`sunday` or `monday`), its validation, and `calendarWeekStart()`.
  - `SitePack.php`: `Calendar-Week-Start` in `pack.txt`, with a named problem for any other value.
  - `CalendarPageController::monthGrid()` and `templates/pages/calendar.php`: weeks and weekday names in the site's order. A Monday site's calendar section carries `data-calendar-week-start="monday"`.
  - Site pack and calendar references, and the calendar, site profile and site pack concepts. The calendar reference now says Calendar is a navigation destination.
- Verification:
  - Passed: `./v3 test CalendarPageTest SitePackTest SiteProfileRegistryTest PlainSiteTest`, 53 of 53. The new test checks 24 months on Sunday and Monday sites.
  - Passed: the calendar section for February, August and November 2026 is byte-for-byte the same before and after, with no setting.
  - Passed: `./v3 pack check` accepts the good test pack and names line 13 of the broken one.
- Notes: no built-in site sets the value, so every site stays Sunday-first.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

## Stage 3 - Personal choice

**Original estimate: 0.14**

**Retrospective stage work: 0.14**

- Changes:
  - `BrowserRuntimeProfile.php`: `weekStartStorageKey`.
  - `preferences.php`, `preferences.js`, `ToolsPageController.php`: the "Week starts on" row while event support is on. Reset all removes the choice.
  - `calendar.php`, `calendar.css`: the page's script moves the day squares and weekday names, before paint and when Back restores the page from memory.
  - Calendar reference and concept.
- Verification:
  - Passed: `./v3 test CalendarPageTest PreferencesPageTest`, 22 of 22.
  - Passed: `tests/browser/preferences.mjs` (save, reload, Reset all) and the existing `tests/browser/calendar.mjs`.
  - Passed: the new `tests/browser/calendar_weeks.mjs`, on a Sunday site and a Monday site. It covers 24 months, unchanged squares, the today ring, a tag calendar, Reset all, JavaScript off, blocked storage, Back from memory, and a page stalled at four points.
- Notes:
  - The checks have their own script instead of extending `calendar.mjs`, because they need a second site with a Monday default.
  - The plan's fallback for a slow page was to reorder after each month's table. A page can also stall halfway through a table, so the grids stay hidden while the page loads, only when the choice differs from the site's day. Someone with no choice sees no difference.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

## Stage 4 - Whole-path checks and handoff

**Original estimate: 0.06**

**Retrospective stage work: 0.07**

- Changes: `StatusCommandTest` expects ten problems in the broken test pack, because Stage 2 added one. No product change.
- Verification:
  - Passed: smoke set plus `CalendarPageTest`, `PreferencesPageTest`, `SitePackTest`, `SiteProfileRegistryTest`, `PlainSiteTest`, `NavDefinitionTest` and `StatusCommandTest`: 587 run, 587 passed.
  - Passed: `calendar_weeks.mjs`, `calendar.mjs`, `preferences.mjs` and `dialog_pi.mjs` in Chrome. `dialog_pi.mjs` covers the calendar's π in the site's order.
  - Passed: Calendar at 390 and 1280 px in Gloss, Gloss Dark, Word97 and Bubblegum, in both orders, with titles and Larger on the phone, and no sideways overflow. Preferences was screenshotted with Monday chosen at both widths. A selection of the screenshots was viewed.
  - Passed: a replay of a deploy with a phone's saved copy, `main` then this branch on one address. First opening Sunday, second Monday, then Monday offline.
  - Pending: deploy, and the maintainer's iPhone check. Desktop Chrome at phone size does not replace it.
  - Not run: the full suite, and Safari or Firefox.
  - Not applicable: migration and read-model rebuild, because storage does not change.
- Notes: in Word97 at 390 px the word "Theme" wraps in its Preferences row. That row was not changed here, so it was left alone.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

## Closeout

- Delivered: Step 2's scope. One addition to the plan: the grids stay hidden while a page loads when the choice differs from the site's day (Stage 3 notes).
- Final diff reviewed: no new dependency, no schema change, no unrelated file.
- Retrospective scope assessment, 2026-12-23 UTC: **0.30** against the 0.30 projection. Maintainer comfortable-fit judgment pending.
- Next action, maintainer: merge, deploy, then on the iPhone set Tools → Preferences → Week starts on → Monday and open the calendar twice.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*
