# ZenMemes calendar starts on Monday — one-shot

Cycle: `v3/zenmemes_monday_first`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](zenmemes_monday_first_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/zenmemes_monday_first`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/zenmemes_monday_first.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.02**

Status: implemented; PR open. Next: merge and deploy, on the maintainer's word.

## Request and authorization

The maintainer, 2026-12-25 16:53 ET: "can you please make zenmemes.com monday-first". Authorizes a one-shot to a PR. Merging and deploying wait for his word. Follows [monday_first_calendar](../monday_first_calendar/monday_first_calendar_step4_implementation_summary.md) (PR #727), which left ZenMemes on Sunday on purpose.

Feedback item: none matches.

## Outcome and work type

Application change: on zenmemes.com, calendar weeks run Monday to Sunday for everyone who has not chosen a day in Preferences. Other sites stay as they are.

Storage changes: none.

## Reuse decisions

The existing `calendarWeekStart` profile field in `SiteProfileRegistry.php`, set to `monday` for `zenmemes`. No new code path.

## Risks

- Everyone on ZenMemes sees the calendar change at once. That is the request; choosing Sunday in Preferences undoes it for one browser.
- `tests/browser/calendar_weeks.mjs` uses `zenmemes` as its Sunday site. It moves to `plain`, which sets no day and permits the same themes.
- A phone's saved calendar page still shows Sunday on the first opening after deploy.

## Concepts touched

[Calendar](../../concepts/calendar.md) and [site profile](../../concepts/site_profile.md): used unchanged.

## Completion conditions

`/calendar` on the `zenmemes` profile starts on Monday with and without JavaScript, Preferences shows Monday, and choosing Sunday still wins. After merge and deploy, zenmemes.com shows Monday first.

## Verification plan

Smoke set plus the calendar, Preferences and site profile tests; `calendar_weeks.mjs`, `calendar.mjs` and `preferences.mjs` in Chrome. Full suite not run.

Starting revision: `7b77eb1` (`main`); branch `feat/zenmemes-monday-first`.
Planning commit: `d1766b2`.

## Study history

2026-12-25T21:54Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.02**.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

- Closeout: retrospective scope assessment **0.02**. Maintainer judgment pending.

## Execution history

- `SiteProfileRegistry.php`: `'calendarWeekStart' => 'monday'` in the `zenmemes` profile.
- `CalendarPageTest`: a test that ZenMemes weeks start on Monday and every date sits under its weekday.
- `calendar_weeks.mjs`: its Sunday site is now `plain`.
- `calendar.mjs`: scrolls to a day before clicking its corner. November 25 moved down a row, so the test clicked at 858 px in an 844 px window. Test correction only.

## Verification

- `./v3 test --smoke CalendarPageTest PreferencesPageTest SitePackTest SiteProfileRegistryTest PlainSiteTest`: 586 run, 586 passed.
- Chrome: `calendar_weeks.mjs`, `calendar.mjs`, `preferences.mjs` and `dialog_pi.mjs` pass.
- zenmemes.com before this change: its calendar starts on Sunday (checked 2026-12-25).
- Not checked: production after deploy, a physical phone, Safari, Firefox. Full suite not run.

## Outcome

Delivered to a PR: ZenMemes calendar weeks start on Monday, and a choice in Preferences still wins. Storage changes: none. Final diff reviewed; only the files above and this record changed.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
