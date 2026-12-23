> **Feature plan:** [Step 1](./monday_first_calendar_step1_solution_assessment.md) · [Step 2](./monday_first_calendar_step2_feature_description.md) · [Step 3](./monday_first_calendar_step3_development_plan.md) · [Step 4](./monday_first_calendar_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./monday_first_calendar_debug_log.md))

Status: Approved Step 3, 2026-12-23 ("approved step 3")

Effort study: `railspike-effort` / `v3/monday_first_calendar`; [host ledger](../effort_ledger/monday_first_calendar.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.30**

Storage changes: none

Approved scope: [Step 2](./monday_first_calendar_step2_feature_description.md) (maintainer, 2026-12-23: "approved step 2"; approval commit `9b83998`).

# Step 3: Development Plan — Monday-first calendar

## Completion Contract

- **Normal entry, person:** Tools → Preferences → "Week starts on" → Monday, then open the calendar and see Monday first.
- **Normal entry, operator:** set `Calendar-Week-Start: monday` in a site pack, or `calendarWeekStart` in a built-in profile. The calendar starts on Monday with JavaScript off.
- **Recovery:** choose the other day, or Reset all preferences for the site default. If storage is blocked, the site default shows.
- **External check:** the maintainer sets Monday on zenmemes.com from his iPhone after deploy.
- **Release condition:** PR merged and deployed, and that check passed.

## Checked before planning

- **The weeks come out right.** A throwaway script laid out 4,800 months (years 2000–2399) in every pairing of site default and choice. No date landed under the wrong weekday. About 1 month in 6 gains or loses a row when the order changes.
- **No server copy goes stale.** High-traffic mode keeps only `/`, `/threads/`, `/about/` and thread pages (`HighTrafficRoute.php`). The calendar is always rendered live.
- **The phone does keep a copy.** `service_worker.js` answers navbar pages from the last copy and fetches a fresh one for the next visit. After deploy, the first opening may still show the old page. The second shows the new one.
- **One calendar test already fails on `main`.** `CalendarPageTest::testNavLinksToTheCalendarWhileEventSupportIsOn` expects Calendar in the phone's More list. `phone_tab_removal` (PR #715) made it a fixed phone tab on purpose, so the test is out of date. The other 560 smoke and affected tests passed.

## Key Risks

- **High risk: visible jump.** Impact: the calendar shows one order, then the other. Early validation: a slow, streamed page load in Stage 3. Mitigation: reorder before paint; if a jump shows, run the reorder right after each month's table.
- **High risk: Back shows the old order.** Impact: someone sets Monday, presses Back, and the browser restores the old page from memory. Early validation: that exact path in the browser test. Mitigation: apply the choice again when a page is restored.
- **Lost marks or links.** Impact: a rebuilt week drops an event or the today ring. Early validation: compare every day square before and after. Mitigation: move the existing squares; never recreate them.

## Stage 1

**Estimate: 0.02**

- Goal: start from passing calendar tests.
- Dependencies: Approved Step 3; branch `feat/monday-first-calendar` brought up to date with `main`.
- Expected changes: `CalendarPageTest` expects Calendar as a phone tab, as PR #715 delivers. No product change.
- Verification approach: the smoke set plus `CalendarPageTest`; all pass.
- Estimate details: driver: one outdated assertion; uncertainty: very low.
- Risks or open questions:
  - Impact: the new expectation could hide a real nav fault.
  - Early warning / validation: `nav.txt` puts Calendar third, and the phone bar takes the first three shown.
  - Mitigation: keep the check on both the ordinary and the active link.
- Canonical components/API contracts touched: `resources/nav.txt` phone tab rule, used unchanged.

## Stage 2

**Estimate: 0.08**

- Goal: a site can start its calendar weeks on Monday.
- Dependencies: Stage 1.
- Expected changes:
  - An optional `calendarWeekStart` profile field, `sunday` or `monday`. Absent means Sunday. Profile validation rejects anything else.
  - `SiteProfileRegistry::calendarWeekStart(): string`.
  - An optional `Calendar-Week-Start` key in `pack.txt`. A wrong value is a pack problem that names its line.
  - `CalendarPageController::monthGrid(DateTimeImmutable $first, array $days, string $weekStart)`, with weekday names in the same order.
  - The calendar section carries the site's order for Stage 3's script.
  - `docs/reference/site_pack.md`, `docs/reference/calendar.md` (including the outdated line about navigation), and the calendar, site profile and site pack concepts.
- Verification approach: `CalendarPageTest` checks 24 months on Sunday and Monday sites, and that the Sunday grid's HTML is unchanged. `SitePackTest` covers a valid and an invalid value. `./v3 pack check` runs on both test packs.
- Estimate details: driver: a field that passes through profile, pack and grid; uncertainty: low.
- Risks or open questions:
  - Impact: a pack with the new key on an older v3.
  - Early warning / validation: older versions report an unknown key as a warning and carry on.
  - Mitigation: none needed; the calendar stays Sunday-first there.
- Canonical components/API contracts touched: `SiteProfileRegistry.php`, `SitePack.php`, `CalendarPageController.php` and `templates/pages/calendar.php`, all extended beside the time zone setting.

## Stage 3

**Estimate: 0.14**

- Goal: a person's own choice wins, in either direction.
- Dependencies: Stage 2.
- Expected changes:
  - `weekStartStorageKey` in `BrowserRuntimeProfile.php`.
  - A "Week starts on" row in `preferences.php`, shown while event support is on. With nothing saved it shows the site's day.
  - `preferences.js` saves the chosen day, even when it matches the site default. Reset all removes it.
  - The before-paint script in `calendar.php` moves the day squares and weekday names into the chosen order. It runs again when the browser restores the page.
  - The Preferences part of `docs/reference/calendar.md` and the calendar concept.
- Verification approach:
  - `PreferencesPageTest`: the row with events on, no row with events off.
  - `tests/browser/preferences.mjs`: save, reload and Reset all.
  - `tests/browser/calendar.mjs`: 24 months from both site defaults; same links, marks and today ring; Back after changing the choice; blocked storage; a slow streamed load.
- Estimate details: driver: browser tests for paint and restored pages; uncertainty: moderate, in the streamed-load case.
- Risks or open questions:
  - Impact: visible jump, Back showing the old order, or lost marks (see Key Risks).
  - Early warning / validation: write those three browser checks first.
  - Mitigation: as in Key Risks.
- Canonical components/API contracts touched: the Thread view row pattern in `preferences.php` and `preferences.js`, reused; the calendar page's before-paint script, extended.

## Stage 4

**Estimate: 0.06**

- Goal: confirm the whole path and hand it over.
- Dependencies: Stages 1–3.
- Expected changes: the Step 4 summary, ledger and plan index. No product change unless a check fails.
- Verification approach:
  - Calendar and Preferences at phone and desktop widths, in Gloss, Gloss Dark, Word97 and Bubblegum, with no sideways overflow.
  - The calendar with Show titles, π and text size changes, in both orders.
  - The saved phone copy: old page on the first opening, new page on the second.
  - Smoke set plus `CalendarPageTest`, `PreferencesPageTest`, `SitePackTest` and the site profile tests. The full suite is not run.
  - PR opened with checkout commands. After deploy, the maintainer checks his iPhone: set Monday, open the calendar twice, see Monday first.
- Estimate details: driver: visual checks across themes; uncertainty: low.
- Risks or open questions:
  - Impact: a desktop browser at phone size can miss an iPhone fault.
  - Early warning / validation: the iPhone check above.
  - Mitigation: the cycle stays open until it passes.
- Canonical components/API contracts touched: none new.

## Concepts touched

[Calendar](../../concepts/calendar.md), [site profile](../../concepts/site_profile.md) and [site pack](../../concepts/site_pack.md): changed in Stages 2 and 3. [Kept page copies](../../concepts/kept_page_copies.md): used unchanged.

## Study checkpoint

2026-12-23 UTC — Step 3 handoff. Scope v2 unchanged. Projected total 0.25 → **0.30** (new understanding: the outdated test, restored pages and the streamed-load check). Stage work 0.02 / 0.08 / 0.14 / 0.06, not additive. R1 / P2, single exposed Claude rater.

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*
