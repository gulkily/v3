> **Feature plan:** [Step 1](./monday_first_calendar_step1_solution_assessment.md) · [Step 2](./monday_first_calendar_step2_feature_description.md) · [Step 3](./monday_first_calendar_step3_development_plan.md) · [Step 4](./monday_first_calendar_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./monday_first_calendar_debug_log.md))

Status: Approved Step 2, 2026-12-23 ("approved step 2")

Effort study: `railspike-effort` / `v3/monday_first_calendar`; [host ledger](../effort_ledger/monday_first_calendar.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.25**

Storage changes: none

Approved direction: Step 1 Option C, a site default plus a personal choice (maintainer, 2026-12-23: "approved step 1"; approval commit `5583294`).

# Step 2: Feature Description — Monday-first calendar

## Problem

The month grids at `/calendar` and `/calendar/<tag>` always start the week on Sunday. Neither a site nor a person can change that.

## User stories

- As someone used to Monday-first weeks, I want the calendar to start on Monday so that I read dates correctly at a glance.
- As an operator, I want to set the first day for my site so that members see the usual order without setting anything.
- As a member who disagrees with the site's order, I want my own choice to win so that I don't depend on the operator.
- As someone who sets nothing, I want the calendar to stay as it is.

## Core requirements

- **Site default.** A site can start weeks on Sunday or Monday. A site that sets nothing uses Sunday. The server draws this order, so it works without JavaScript.
- **Personal choice.** Preferences has a "Week starts on" row with Sunday and Monday. The choice is saved in this browser and applies to every calendar on the site.
- **The choice wins, both ways.** Monday works on a Sunday site, and Sunday works on a Monday site. A saved choice stays even if the site's default changes later.
- **Final on first paint.** The calendar never shows one order and then switches to the other.
- **Only the order changes.** Day links, event marks, the today ring, titles, text size and event counts work the same in both orders.

## Delivery scope

Work type: application change.

- The site setting is available to built-in site profiles and to site packs. `./v3 pack check` reports a wrong value.
- No built-in site changes its default in this cycle. ZenMemes stays Sunday-first.
- The Preferences row appears only while event support is on, because the calendar is off without it.
- No new feature flag. The default already leaves the calendar as it is.
- Documentation: the calendar and site pack references. The calendar reference also says the calendar has no navigation entry, which is out of date; this cycle corrects that line.

Not included: week starts other than Sunday or Monday, week numbers, syncing the choice between devices, and a control on the calendar page. Typed dates ("next Friday"), the calendar feed and the browser's own date picker don't change.

## Completion boundary

- Normal entry, person: open Tools → Preferences, choose Monday, open the calendar and see Monday first.
- Normal entry, operator: set the value in the site pack or profile, deploy, and see Monday first with JavaScript off.
- Recovery: choose the other day in Preferences, or use Reset all preferences to return to the site default. If the browser blocks storage, the calendar shows the site default.
- Release condition: merged, deployed, and the personal choice checked on zenmemes.com from an iPhone.

## Known user or environment

The maintainer uses ZenMemes on an iPhone, sometimes from the installed app and offline. He sets Monday in Preferences, opens the calendar, and checks that the first column is Monday. A calendar page saved on the phone before this ships keeps the old order until it is loaded again online. Evidence: his own check after deploy; a desktop browser at phone size does not replace it.

## Risks

- **Weeks rebuilt wrongly.** A month can gain or lose a row when the order changes. Impact: a date under the wrong weekday. Check first: every start weekday and month length, in both directions, against real dates.
- **Visible jump.** Impact: the calendar flickers on load. Check first: the page's existing before-paint script, on a slow phone profile. Mitigation: reuse that script's position on the page.
- **Old saved copies.** Some calendar pages are kept as files for visitors. Impact: an operator's new default does not show at once. Check first: which kept copies hold `/calendar`, and whether a deploy refreshes them.

## Shared component inventory

- Month grid (`CalendarPageController::monthGrid()`, `templates/pages/calendar.php`): extended. It is the only month grid on the site.
- Before-paint script in `calendar.php` (today ring, Show titles): extended with the reordering.
- Preferences row, its saved value and Reset all (`templates/pages/preferences.php`, `public/assets/preferences.js`): reused as they are for Thread view.
- Site-specific browser storage names (`BrowserRuntimeProfile.php`): reused for the new choice.
- Site profile and pack fields (`SiteProfileRegistry.php`, `SitePack.php`): extended beside `Calendar-Time-Zone`.

No new component is needed.

## Concepts touched

[Calendar](../../concepts/calendar.md), [site profile](../../concepts/site_profile.md) and [site pack](../../concepts/site_pack.md): changed. No new concept.

## Simple user flow

1. Open Tools → Preferences.
2. Set "Week starts on" to Monday.
3. Open the calendar. Weeks run Monday to Sunday.
4. Move to other months or a tag calendar. The order stays.

## Success criteria

- With Monday chosen, every date in 24 consecutive months sits under its correct weekday, starting from either site default.
- With nothing chosen on a Sunday site, the server's calendar grid is the same as before this change.
- On a Monday site with JavaScript off, weeks start on Monday.
- The first painted frame already shows the chosen order.
- Reset all preferences returns the calendar to the site default.

## Study checkpoint

2026-12-23 UTC — Step 2 handoff. Scope v2 (Option C) unchanged. Projected total **0.25** reaffirmed. R1 / P2, single exposed Claude rater.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*
