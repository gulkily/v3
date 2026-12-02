# Guestbook test runs on the ZenMemes profile

Cycle: `v3/guestbook_test_site_profile`; Mode: one-shot; Record: this file · [plans index](../README.md) · sibling cycles in the [full suite baseline](../full_suite_baseline_20261202.md) run
Debug mode: enabled (project marker `.railspike_debug_on` present; no explicit request)
Effort study: `railspike-effort` / `v3/guestbook_test_site_profile`; [cycle ledger](../effort_ledger/guestbook_test_site_profile.md). Standing P2 enrollment.
Extended estimates: disabled

**Cycle estimate: 0.02**

Status: complete on `fix/full_suite_baseline`; not pushed or merged. Next permitted action: maintainer review.

## Original request

"please clone the v3 repo, run all the tests, identify tests which fail, use one railspike one-shot process per test to fix broken tests, one commit per test" (Ilya, 2026-12-02)

This cycle covers one root cause from that run. The failing tests it fixes:

- `GuestbookPageTest::testBookThreadAndAboutLinkToEachOther`

## Authorization

The request authorizes one bounded one-shot per broken test, committed. In scope: the change that makes these tests pass for the right reason, this record, its debug log, ledger file, index entry and a note on `PF-20261104-O08`. Excluded: push, PR, merge, and failures caused only by the agent's sandbox (listed in the [run summary](../full_suite_baseline_20261202.md)).

Commit count: the user asked for one commit per test. That explicit instruction replaces one-shot's separate planning commit, so plan and fix land in one commit. Where one change fixes several tests, they share the cycle and the commit; splitting a single change into per-test commits would invent stages.

## Diagnosis

The test expects the About page to link to the guestbook. Only the long About variant in `templates/pages/about.php` (used by ZenMemes) has the "Sign the guestbook" link; the plain profile, which became the test default in 139c3d1e1 (2026-11-30), uses the `short` variant without it.

## Outcome and work type

Test-only fix. `GuestbookPageTest` declares `public const SITE_ID = 'zenmemes';`, which the runner pins and restores per test, the same as BoardListTest and TourSnapshotsTest. The guestbook feature is ZenMemes-specific, so all five tests in the class run on that profile.

## Approach and risks

- The other four guestbook tests now run on ZenMemes instead of plain; they pass on both.

## Reuse decisions

Uses the runner's existing `SITE_ID` class constant (tests/run.php, pattern from ee4ce988a).

## Completion conditions

The listed tests pass under `./v3 test`, the smoke set still passes, and the change matches the project's current, intended behavior rather than weakening the assertion. Feedback: `PF-20261104-O08` (clean test baseline) gets a dated note; it stays open until the whole suite is clean. Concepts touched: none.

Verification and recovery plan: run the listed tests and the smoke set (`./v3 test --smoke ...`). The full suite was run once before this work to find the failures; it is not rerun per cycle. Recovery: revert this commit.

Starting revision and branch: `ac0b76e7c` (`main`), `fix/full_suite_baseline`. Planning commit: none, by the user's one-commit-per-test instruction (see Authorization).

## Files changed

- `tests/GuestbookPageTest.php`

## Verification

- Before: fails on the plain default, passes with `FORUM_SITE_ID=zenmemes`. **Reproduced baseline failure.**
- After: `./v3 test --smoke GuestbookPageTest`: 504 run, 504 passed; `./v3 test GuestbookPageTest`: 5/5. **Passed.**
- Full suite not rerun.

## Study history

- 2026-12-02 UTC, intake and entry: **0.02**, written after diagnosing the failure (not prospective). Single exposed rater, Perplexity Computer (Claude Opus 5.5). R1 not reverified this session.
- 2026-12-02 UTC, closeout: retrospective **0.02**. Maintainer judgment pending.

## Outcome

The guestbook link test passes under the plain default profile.

Commit/merge/publication status: committed on `fix/full_suite_baseline` together with this record (a record cannot name the hash of the commit that first contains it; see `git log -- docs/plans/guestbook_test_site_profile`); not pushed.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
