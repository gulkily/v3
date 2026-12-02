# Busy page tests expect the backoff reload

Cycle: `v3/busy_page_test_backoff`; Mode: one-shot; Record: this file · [plans index](../README.md) · sibling cycles in the [full suite baseline](../full_suite_baseline_20261202.md) run
Debug mode: enabled (project marker `.railspike_debug_on` present; no explicit request)
Effort study: `railspike-effort` / `v3/busy_page_test_backoff`; [cycle ledger](../effort_ledger/busy_page_test_backoff.md). Standing P2 enrollment.
Extended estimates: disabled

**Cycle estimate: 0.02**

Status: complete on `fix/full_suite_baseline`; not pushed or merged. Next permitted action: maintainer review.

## Original request

"please clone the v3 repo, run all the tests, identify tests which fail, use one railspike one-shot process per test to fix broken tests, one commit per test" (Ilya, 2026-12-02)

This cycle covers one root cause from that run. The failing tests it fixes:

- `ReadModelBusyPageTest::testLockedReadModelShowsBusyPageWithinWaitLimit`
- `ReadModelBusyPageTest::testDeployScriptGetsJsonWhenTheSiteIsBusyOrFailing`

## Authorization

The request authorizes one bounded one-shot per broken test, committed. In scope: the change that makes these tests pass for the right reason, this record, its debug log, ledger file, index entry and a note on `PF-20261104-O08`. Excluded: push, PR, merge, and failures caused only by the agent's sandbox (listed in the [run summary](../full_suite_baseline_20261202.md)).

Commit count: the user asked for one commit per test. That explicit instruction replaces one-shot's separate planning commit, so plan and fix land in one commit. Where one change fixes several tests, they share the cycle and the commit; splitting a single change into per-test commits would invent stages.

## Diagnosis

fe26addcf (2026-11-11) replaced the busy page's fixed 10 s reload with a JavaScript backoff ("v3-wait-retry") and a 30 s `<noscript>` meta refresh, and the page's `Retry-After` became 30 (`FrontController::PAGE_RETRY_NOSCRIPT_SECONDS`). That commit updated LocalAppSmokeTest but not ReadModelBusyPageTest, which still expected `Retry-After: 10` and a bare 10 s meta refresh on the HTML page.

## Outcome and work type

Test-only fix. The HTML busy page assertions expect `Retry-After: 30`, the `<noscript>` 30 s refresh and the backoff script. The JSON busy response for the Deploy page script is unchanged and still checked for `Retry-After: 10` and `retry_after: 10`.

## Approach and risks

- None found: the assertions follow the documented behaviour in docs/concepts/busy_page.md.

## Reuse decisions

No new helpers.

## Completion conditions

The listed tests pass under `./v3 test`, the smoke set still passes, and the change matches the project's current, intended behavior rather than weakening the assertion. Feedback: `PF-20261104-O08` (clean test baseline) gets a dated note; it stays open until the whole suite is clean. Concepts touched: none.

Verification and recovery plan: run the listed tests and the smoke set (`./v3 test --smoke ...`). The full suite was run once before this work to find the failures; it is not rerun per cycle. Recovery: revert this commit.

Starting revision and branch: `ac0b76e7c` (`main`), `fix/full_suite_baseline`. Planning commit: none, by the user's one-commit-per-test instruction (see Authorization).

## Files changed

- `tests/ReadModelBusyPageTest.php`

## Verification

- Before: both tests fail on the HTML page's Retry-After and meta refresh. **Reproduced baseline failure.**
- After: `./v3 test --smoke ReadModelBusyPageTest`: 502 run, 502 passed; `./v3 test ReadModelBusyPageTest`: 3/3. **Passed.**
- Full suite not rerun.

## Study history

- 2026-12-02 UTC, intake and entry: **0.02**, written after diagnosing the failure (not prospective). Single exposed rater, Perplexity Computer (Claude Opus 5.5). R1 not reverified this session.
- 2026-12-02 UTC, closeout: retrospective **0.02**. Maintainer judgment pending.

## Outcome

The busy page tests match the backoff reload shipped in fe26addcf.

Commit/merge/publication status: committed on `fix/full_suite_baseline` together with this record (a record cannot name the hash of the commit that first contains it; see `git log -- docs/plans/busy_page_test_backoff`); not pushed.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
