# Calendar time zone tests run on the ZenMemes profile

Cycle: `v3/calendar_test_zenmemes_zone`; Mode: one-shot; Record: this file · [plans index](../README.md) · sibling cycles in the [full suite baseline](../full_suite_baseline_20261202.md) run
Debug mode: enabled (project marker `.railspike_debug_on` present; no explicit request)
Effort study: `railspike-effort` / `v3/calendar_test_zenmemes_zone`; [cycle ledger](../effort_ledger/calendar_test_zenmemes_zone.md). Standing P2 enrollment.
Extended estimates: disabled

**Cycle estimate: 0.03**

Status: complete on `fix/full_suite_baseline`; not pushed or merged. Next permitted action: maintainer review.

## Original request

"please clone the v3 repo, run all the tests, identify tests which fail, use one railspike one-shot process per test to fix broken tests, one commit per test" (Ilya, 2026-12-02)

This cycle covers one root cause from that run. The failing tests it fixes:

- `CalendarPageTest::testTimedEventExportsUseTheZenmemesTimeZone`
- `CalendarPageTest::testVerifiedReplyCorrectsTheReportedThreeHourLectureAcrossExports`

## Authorization

The request authorizes one bounded one-shot per broken test, committed. In scope: the change that makes these tests pass for the right reason, this record, its debug log, ledger file, index entry and a note on `PF-20261104-O08`. Excluded: push, PR, merge, and failures caused only by the agent's sandbox (listed in the [run summary](../full_suite_baseline_20261202.md)).

Commit count: the user asked for one commit per test. That explicit instruction replaces one-shot's separate planning commit, so plan and fix land in one commit. Where one change fixes several tests, they share the cycle and the commit; splitting a single change into per-test commits would invent stages.

## Diagnosis

Both tests expect ICS times converted from America/New_York to UTC (`DTSTART:...Z`). The time zone comes from the ZenMemes profile's `calendarTimeZone`. Since commit 139c3d1e1 (2026-11-30) the test default is the plain profile, which has no calendar time zone, so the exports use floating local times and the assertions fail. Confirmed: both pass with `FORUM_SITE_ID=zenmemes`.

## Outcome and work type

Test-only fix. A private `onZenMemes()` helper in `CalendarPageTest` sets `FORUM_SITE_ID=zenmemes` around the two test bodies and restores the previous value in `finally`. The other 16 calendar tests stay on the default profile.

## Approach and risks

- A class-wide `SITE_ID` constant would have moved all 18 calendar tests to ZenMemes; avoided by scoping to the two methods.
- The two method bodies are re-indented inside a closure; `git diff -w` shows the real change.

## Reuse decisions

Follows the runner's own save-and-restore of `FORUM_SITE_ID` (tests/run.php, `SITE_ID` handling) at method scope.

## Completion conditions

The listed tests pass under `./v3 test`, the smoke set still passes, and the change matches the project's current, intended behavior rather than weakening the assertion. Feedback: `PF-20261104-O08` (clean test baseline) gets a dated note; it stays open until the whole suite is clean. Concepts touched: none.

Verification and recovery plan: run the listed tests and the smoke set (`./v3 test --smoke ...`). The full suite was run once before this work to find the failures; it is not rerun per cycle. Recovery: revert this commit.

Starting revision and branch: `ac0b76e7c` (`main`), `fix/full_suite_baseline`. Planning commit: none, by the user's one-commit-per-test instruction (see Authorization).

## Files changed

- `tests/CalendarPageTest.php`

## Verification

- Before: both tests fail on the plain default; pass with `FORUM_SITE_ID=zenmemes`. **Reproduced baseline failure.**
- After: `./v3 test --smoke CalendarPageTest`: 517 run, 517 passed. **Passed.**
- `FORUM_SITE_ID=plain ./v3 test CalendarPageTest`: 18 run, 18 passed, so the helper overrides an outer setting. **Passed.**
- Full suite not rerun.

## Study history

- 2026-12-02 UTC, intake and entry: **0.03**, written after diagnosing the failure (not prospective). Single exposed rater, Perplexity Computer (Claude Opus 5.5). R1 not reverified this session.
- 2026-12-02 UTC, closeout: retrospective **0.03**. Maintainer judgment pending.

## Outcome

The two calendar time zone tests pass under the plain default profile.

Commit/merge/publication status: committed on `fix/full_suite_baseline` together with this record (a record cannot name the hash of the commit that first contains it; see `git log -- docs/plans/calendar_test_zenmemes_zone`); not pushed.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
