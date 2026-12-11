Cycle: `v3/parallel_test_runs`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/parallel_test_runs`; host ledger [parallel_test_runs.md](../effort_ledger/parallel_test_runs.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.3**

Storage changes: none

Status: planned; next permitted action: implement in the test harness.

Original request: feedback item [PF-20261111-B30](../../feedback/items/PF-20261111-B30.txt), "Test fails only in parallel runs", with its duplicate [PF-20261130-B06](../../feedback/items/PF-20261130-B06.txt). Done when: "A parallel run of the same tests (for example the 69 profile and branding test files) passes whenever the serial run passes, and ./v3 fulltest is not affected." Notes: `--jobs=4` on unchanged main fails 20 to 36 tests that pass alone, with "Read model unavailable (schema_identity_mismatch / metadata_unreadable)" plus signing errors (`plain_default_site` Step 4 summary, Stage 2 notes).

Authorization: Maintainer Ilya, 2026-12-11: picked this item from a ranked backlog list ("These all sound good to me."), asking for one PR per item. Authorizes one-shot work through an open PR; not merging or deploying. The lead session's brief bounds it to the test harness and fixtures: give each parallel worker isolated state; no tests marked serial, skipped or disabled; no production change (a production bug found to cause it stops the cycle for a report); no `./v3 fulltest` or `./v3 test --all`.

Claim: not posted; zenmemes.com unreachable from this container.

Outcome and work type: test infrastructure. `./v3 test --jobs=N` over a selection gives the same results as the serial run of that selection, because each worker process works on its own state rather than state the coordinator or another worker also uses.

Approach and risks:
- Reproduced first on unchanged main (`0229a6c`): the smoke set plus the 81 test files that mention zenmemes, Gloss, the Zen strip, `FORUM_SITE_ID` or `SiteProfileRegistry` (today's equivalent of the 69-file set), `--jobs=4`: 1379 run, 37 failed, the same messages as the item.
- Leading cause found while reading `tests/run.php`: the coordinator sets `FORUM_TASK_QUEUE_DATABASE_PATH` to its own `v3-test-queue-<pid>` directory, and each worker inherits it, so every worker shares one task queue. `Application::ensureReadModel()` hands a rebuild to the queue instead of rebuilding in the request when `AutomaticReadModelRebuild::workerAvailable()` sees a fresh executor heartbeat in that queue. A test in one worker that runs the queue executor makes the heartbeat fresh for tests in the other workers, which then get `ReadModelUnavailable` (unreadable or old-schema files) or stale data (a newly seeded operator approval not yet in the read model, hence the signing and approval errors).
- Fix: each worker gets its own queue directory, created and removed by that worker. Then rerun the subset in parallel and look at whatever still fails for other shared state (files directly in the system temp folder, the project root's `state/`, environment variables), fixing each in the harness or the test's fixture.
- Risk: other workers in this container run tests at the same time in other worktrees; per-process paths keep this change from adding any shared path. A test that relies on sharing the coordinator's queue would show up as a new parallel failure.

Reuse decisions: the existing per-process queue directory and its shutdown cleanup in `tests/run.php`, and the existing parallel coverage in `TestRunnerBehaviorTest` with its fixture runner (`tests/fixtures/test_runner_timing.php`), extended for a regression check that two workers see different queue paths. No new support classes unless a second shared path needs one.

Completion conditions: the subset above passes with `--jobs=4` as it does serially (same run count, 0 failed in both), on this branch; `TestRunnerBehaviorTest` passes; serial behaviour and `./v3 fulltest`'s command line are unchanged. Recovery: revert the commit.

Concepts touched: none.

Verification and recovery plan: the subset serially and with `--jobs=4` before and after (counts recorded below); `./v3 test --smoke TestRunnerBehaviorTest` plus any test file changed; `php -l` on changed files; `git diff --check`; `./v3 feedback check` and `./v3 feedback index`. `./v3 fulltest` and `./v3 test --all` are not run (brief); `fulltest` is `--all --jobs=<cores>` through the same worker code, so it gets the same isolation. Other worktrees' concurrent test runs may add load; a failure that looks like a cross-worktree collision is rerun once before concluding.

Starting revisions and branch: `fix/parallel-test-runs` from `origin/main` `0229a6c`.

Planning commit: pending.

Dated execution history:
- 2026-12-11: intake; reproduced on unchanged main (37 of 1379 failed with `--jobs=4`); read `tests/run.php`'s worker launch and `Application::ensureReadModel()`; record written before implementation.

Study history:
- 2026-12-11 UTC, intake and execution entry, scope v1. Projected whole cycle 0.3, R1/P2, single exposed Claude rater, after reproducing the failures and reading the runner's worker launch (inspection preceded the score).

Outcome: pending.

Verification: pending.

Final review: pending.

Commit/merge/publication status: planning commit pending; not pushed, merged or deployed.

Attribution: Claude, 2026-12-11 UTC.
