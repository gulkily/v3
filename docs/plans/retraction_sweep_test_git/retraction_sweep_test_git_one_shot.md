# Retraction cron test gives the instance a repository

Cycle: `v3/retraction_sweep_test_git`; Mode: one-shot; Record: this file · [plans index](../README.md) · sibling cycles in the [full suite baseline](../full_suite_baseline_20261202.md) run
Debug mode: enabled (project marker `.railspike_debug_on` present; no explicit request)
Effort study: `railspike-effort` / `v3/retraction_sweep_test_git`; [cycle ledger](../effort_ledger/retraction_sweep_test_git.md). Standing P2 enrollment.
Extended estimates: disabled

**Cycle estimate: 0.02**

Status: complete on `fix/full_suite_baseline`; not pushed or merged. Next permitted action: maintainer review.

## Original request

"please clone the v3 repo, run all the tests, identify tests which fail, use one railspike one-shot process per test to fix broken tests, one commit per test" (Ilya, 2026-12-02)

This cycle covers one root cause from that run. The failing tests it fixes:

- `RetractionSweepTest::testCronCommandDiscoversAndExecutesMissedRetractionCleanup`

## Authorization

The request authorizes one bounded one-shot per broken test, committed. In scope: the change that makes these tests pass for the right reason, this record, its debug log, ledger file, index entry and a note on `PF-20261104-O08`. Excluded: push, PR, merge, and failures caused only by the agent's sandbox (listed in the [run summary](../full_suite_baseline_20261202.md)).

Commit count: the user asked for one commit per test. That explicit instruction replaces one-shot's separate planning commit, so plan and fix land in one commit. Where one change fixes several tests, they share the cycle and the commit; splitting a single change into per-test commits would invent stages.

## Diagnosis

Since 3c481a34d (2026-11-17) `scripts/task_queue.php` skips retraction discovery until `$repositoryRoot/.git` exists, so a fresh instance does not log errors. The test's fixture root has no `.git`, so the cron command discovered nothing and the three exchanges stayed unretracted.

## Outcome and work type

Test-only fix. The test runs `git init -q` on its fixture root before invoking the cron command, so it models an instance that exists. An empty repository is enough; no commit is needed.

## Approach and risks

- None found: the skip for fresh instances stays covered by the task queue's own tests.

## Reuse decisions

Uses the guard's existing contract; no new helper.

## Completion conditions

The listed tests pass under `./v3 test`, the smoke set still passes, and the change matches the project's current, intended behavior rather than weakening the assertion. Feedback: `PF-20261104-O08` (clean test baseline) gets a dated note; it stays open until the whole suite is clean. Concepts touched: none.

Verification and recovery plan: run the listed tests and the smoke set (`./v3 test --smoke ...`). The full suite was run once before this work to find the failures; it is not rerun per cycle. Recovery: revert this commit.

Starting revision and branch: `ac0b76e7c` (`main`), `fix/full_suite_baseline`. Planning commit: none, by the user's one-commit-per-test instruction (see Authorization).

## Files changed

- `tests/RetractionSweepTest.php`

## Verification

- Before: the test fails with 0 of 3 exchanges retracted. **Reproduced baseline failure.**
- After: `./v3 test --smoke RetractionSweepTest`: 509 run, 509 passed; `./v3 test RetractionSweepTest` with real Git and no author env vars: 10/10. **Passed.**
- Full suite not rerun.

## Study history

- 2026-12-02 UTC, intake and entry: **0.02**, written after diagnosing the failure (not prospective). Single exposed rater, Perplexity Computer (Claude Opus 5.5). R1 not reverified this session.
- 2026-12-02 UTC, closeout: retrospective **0.02**. Maintainer judgment pending.

## Outcome

The cron retraction test exercises discovery again.

Commit/merge/publication status: committed on `fix/full_suite_baseline` together with this record (a record cannot name the hash of the commit that first contains it; see `git log -- docs/plans/retraction_sweep_test_git`); not pushed.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
