# Retire the test-file registration check

Cycle: `v3/retire_test_file_registration`; Mode: one-shot; Record: this file · [plans index](../README.md) · sibling cycles in the [full suite baseline](../full_suite_baseline_20261202.md) run
Debug mode: enabled (project marker `.railspike_debug_on` present; no explicit request)
Effort study: `railspike-effort` / `v3/retire_test_file_registration`; [cycle ledger](../effort_ledger/retire_test_file_registration.md). Standing P2 enrollment.
Extended estimates: disabled

**Cycle estimate: 0.02**

Status: complete on `fix/full_suite_baseline`; not pushed or merged. Next permitted action: maintainer review.

## Original request

"please clone the v3 repo, run all the tests, identify tests which fail, use one railspike one-shot process per test to fix broken tests, one commit per test" (Ilya, 2026-12-02)

This cycle covers one root cause from that run. The failing tests it fixes:

- `TestFileRegistrationTest::testEveryTestFileIsListedInTheRunner`

## Authorization

The request authorizes one bounded one-shot per broken test, committed. In scope: the change that makes these tests pass for the right reason, this record, its debug log, ledger file, index entry and a note on `PF-20261104-O08`. Excluded: push, PR, merge, and failures caused only by the agent's sandbox (listed in the [run summary](../full_suite_baseline_20261202.md)).

Commit count: the user asked for one commit per test. That explicit instruction replaces one-shot's separate planning commit, so plan and fix land in one commit. Where one change fixes several tests, they share the cycle and the commit; splitting a single change into per-test commits would invent stages.

## Diagnosis

`TestFileRegistrationTest` required every `tests/*Test.php` to be listed in `tests/run.php`, because unlisted files once never ran. Since 478e5a4e7 (2026-11-22) the runner discovers every `*Test.php` itself and the list only fixes order; CONTRIBUTING says "A new tests/FooTest.php runs without being added anywhere". New files have been added without listing (26 unlisted), so the check fails against the documented rule.

## Outcome and work type

The test and its `tests/run.php` entry are removed. Runner discovery stays covered by TestRunnerBehaviorTest. The code quality review checklist line that cited the old test now describes discovery. Historical plan docs are unchanged.

## Approach and risks

- Removing a test reduces coverage only of a rule that no longer exists; discovery itself is still tested.

## Reuse decisions

Relies on the existing discovery in tests/run.php and its TestRunnerBehaviorTest coverage.

## Completion conditions

The listed tests pass under `./v3 test`, the smoke set still passes, and the change matches the project's current, intended behavior rather than weakening the assertion. Feedback: `PF-20261104-O08` (clean test baseline) gets a dated note; it stays open until the whole suite is clean. Concepts touched: none.

Verification and recovery plan: run the listed tests and the smoke set (`./v3 test --smoke ...`). The full suite was run once before this work to find the failures; it is not rerun per cycle. Recovery: revert this commit.

Starting revision and branch: `ac0b76e7c` (`main`), `fix/full_suite_baseline`. Planning commit: none, by the user's one-commit-per-test instruction (see Authorization).

## Files changed

- `tests/TestFileRegistrationTest.php (deleted)`
- `tests/run.php`
- `docs/plans/code_quality_review_checklist.md`

## Verification

- Before: the test fails listing 26 unlisted test files, all of which ran in the full suite. **Reproduced baseline failure.**
- After: `./v3 test --smoke TestRunnerBehaviorTest`: 499 run, 499 passed. **Passed.**
- Full suite not rerun.

## Study history

- 2026-12-02 UTC, intake and entry: **0.02**, written after diagnosing the failure (not prospective). Single exposed rater, Perplexity Computer (Claude Opus 5.5). R1 not reverified this session.
- 2026-12-02 UTC, closeout: retrospective **0.02**. Maintainer judgment pending.

## Outcome

The suite no longer fails on a registration rule the runner retired.

Commit/merge/publication status: committed on `fix/full_suite_baseline` together with this record (a record cannot name the hash of the commit that first contains it; see `git log -- docs/plans/retire_test_file_registration`); not pushed.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
