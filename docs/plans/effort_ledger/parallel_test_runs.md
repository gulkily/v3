# Cycle v3/parallel_test_runs

| Stable cycle ID | Status | Scope / reference / protocol | Projected total | Canonical checkpoints | Parent / acceptance |
| --- | --- | --- | --- | --- | --- |
| `v3/parallel_test_runs` | One-shot complete; review pending | v1 / R1 / P2 | 0.3 (intake and entry); retrospective 0.3 | [Record](../parallel_test_runs/parallel_test_runs_one_shot.md) | Parallel test runs fail where serial runs pass (PF-20261111-B30, duplicate PF-20261130-B06); maintainer judgment pending |

2026-12-11 — One-shot from the maintainer's backlog pick. Intake and entry **0.3** after reproducing the failures and reading the runner's worker launch. Single exposed Claude rater. Measured time unknown.

2026-12-11 — closeout: retrospective **0.3**; a second shared path (the temporary folder's lock files) turned up on a rerun and was fixed in the same place, within scope.
