# Debug log: v3/parallel_test_runs

## 2026-12-11 UTC — intake and closeout (one-shot)

*Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

Necessary/useful instructions:
- CONTRIBUTING.md Tests ("keep a test's read-model database in its own directory ... the rebuild lock sits beside the database"): named the class of collision that the second rerun hit (`forum-rewrite-task-queue.lock` beside a queue in the temp folder) and pointed at a harness-level fix rather than editing dozens of tests. Retain.
- The brief's "rerun once before concluding" for shared-state failures: the first fixed run passed and the second did not; rerunning and reading the failure found a second real cause instead of calling it noise. Retain.
- Maintainer preference to fix a test found failing on the base commit: `KnownInstancesTest` failed serially on main and was fixed. Retain.

Redundant/unnecessary instructions:
- No supported findings.

Inapplicable instructions:
- thread_to_pr.md step 7, backlog_to_pr.md claims, UI verification: no UI change; zenmemes.com unreachable and posting excluded by the brief.

Uncertain assessments:
- The usual "smoke plus changed tests" rule against an isolation bug: the brief allowed the named subset serially and in parallel; four parallel runs and two serial runs of about 1380 tests each were proportionate, but they only sample timing-dependent collisions. `./v3 fulltest` remains the maintainer's check.
