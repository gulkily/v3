# `./v3 cron`

Cycle: `v3/cli_cron_command`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/cli_cron_command.md). Standing P2 enrollment.

Extended estimates: disabled (one approach, no stages)

**Cycle estimate: 0.05 (execution entry; intake missing, see Study history)**

Status: planning; next permitted action: implement after the planning commit.

## Original request

Maintainer, 2026-12-04, pasting a terminal session on the production host:

```
$ ./v3 cron
Unknown command: cron
Run ./v3 with no arguments to see available commands.
```

"let's make a better outcome for this", then: "should probably alias task-queue cron unless you have a better idea".

## Authorization

The request covers making `./v3 cron` do something useful, with tests and docs, pushed as an open PR. It does not cover changing what either existing `cron` subcommand prints, installing crontab lines, or touching the server.

## Outcome and work type

Application change (CLI only).

1. `./v3 cron [--log=...]` prints the task-queue cron reference, as the maintainer suggested (`task-queue cron` is the one every instance needs), followed by one line pointing at `./v3 high-traffic cron /path/to/access.log`, the only other cron job v3 has. Both subcommands only print instructions; nothing is installed.
2. The "better idea" part: an unknown top-level command that is a subcommand of a group gets "Did you mean:" with the matching usage lines (for example `./v3 run` lists `./v3 task-queue run` and `./v3 high-traffic ... run`). Still exits 1. This turns the next miss of this kind into a pointer instead of a dead end.

## Approach and risks

- Alias in the `case` of the `./v3` dispatcher, delegating to `scripts/task_queue.php cron "$@"`, so `--log`, `--help` and option errors behave exactly as `./v3 task-queue cron`.
- Suggestions come from the root usage text itself: the heredoc moves into a `print_usage` function and the unknown-command branch filters its lines. One source; no second list to drift.
- Risk: the high-traffic pointer prints on stdout and breaks a caller that pipes `./v3 cron` into something expecting one crontab line. Low (new command, no callers); the pointer goes to stderr anyway so stdout stays the task-queue reference.
- Risk: a short unknown word matches many lines. Matching is on whole subcommand words only (split on `|`), so `cron` matches two lines, not every line containing "cron".

## Reuse decisions

- `scripts/task_queue.php cron`: reused unchanged for the alias.
- Root usage heredoc in `./v3`: reused as the suggestion source (moved into a function, text unchanged except the new `./v3 cron` line).
- Tests: `TaskQueueCommandTest::runCommand` pattern through the dispatcher, as the CLI error-handling contract asks.
- New: nothing beyond the case branch and a small awk filter.

## Completion conditions

- `./v3 cron` exits 0, stdout matches `./v3 task-queue cron`, stderr names `./v3 high-traffic cron`.
- `./v3 cron --log=/x` bakes `/x` into the line; `./v3 cron --bogus` exits nonzero with usage.
- `./v3 run` exits 1 with "Unknown command: run" and "Did you mean:" listing the task-queue and high-traffic run lines; `./v3 nonsense` exits 1 without a "Did you mean" block.
- Recovery: none needed; nothing changes state.
- Release: PR open; the maintainer merges and deploys.

## Concepts touched

None (CLI dispatch only; no concept entry exists for the dispatcher).

## Verification and recovery plan

- Regression tests in `TaskQueueCommandTest` through `./v3`.
- `./v3 test --smoke TaskQueueCommandTest`. Full suite not run.
- Replay of the reported failure: `./v3 cron` in this clone. Not replayed on vps22365.
- Not applicable: themes, nav icons, read-model schema, UI.

## Starting revisions and branch

Branch `cli/cron-command` from `origin/main` at `04cf854`.

Planning commit: pending.

## Dated execution history

- 2026-12-04: record written. No matching item in `docs/feedback/items/`.

## Study history

- Intake: missing. The dispatcher and both cron subcommands were read before any estimate was written; not reconstructed.
- 2026-12-04 execution entry **0.05**, scope v1, R1, P2. Single exposed Claude rater. Not hours.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
