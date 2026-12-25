# ZenMemes calendar starts on Monday — one-shot

Cycle: `v3/zenmemes_monday_first`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](zenmemes_monday_first_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/zenmemes_monday_first`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/zenmemes_monday_first.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.02**

Status: planned on `feat/zenmemes-monday-first`.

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
Planning commit: pending.

## Study history

2026-12-25T21:54Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.02**.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
