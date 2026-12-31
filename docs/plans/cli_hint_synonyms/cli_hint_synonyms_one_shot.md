# "Did you mean" knows other words for a command — one-shot

Cycle: `v3/cli_hint_synonyms`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/cli_hint_synonyms.md)

Extended estimates: disabled

**Cycle estimate: 0.05**

Status: built and verified on `fix/cli-hint-synonyms`; next: the maintainer's word on merge and deploy.

Storage changes: none.

## Original request

2026-12-30, the maintainer, on the zenmemes.com server:

```
$ ./v3 retract thread-20261119204718-feb832b1
Unknown command: retract
Run ./v3 with no arguments to see available commands.
$ ./v3 | grep retract
  ./v3 retraction-sweep preview|status|run [--limit=250] [--repository-root=/path/repository]
  ./v3 task-queue enqueue-retraction-sweep
```

He wanted `./v3 delete-thread` and did not find it. After Claude listed four ways it could have been easier to find: "please turn these into four one-shots". This is the first of the four: the hint after an unknown command.

Feedback item: none matches in `docs/feedback/items/`.

## Authorization

"please turn these into four one-shots" (2026-12-30 18:25 ET): implement each to an open PR. Merge and deploy are the maintainer's.

## Outcome

An unknown command gets a "Did you mean:" list in two more cases:

- **Another word for a command.** `retract`, `remove`, `rm`, `erase`, `unpublish` and `delete` list the `delete-thread` and `delete-record` usage lines. `serve` and `server` list `start`. `update`, `upgrade` and `pull` list `deploy`.
- **Part of a command name.** `./v3 delete` lists `delete-record` and `delete-thread`; `./v3 import` lists both import commands; `./v3 retract` also lists `retraction-sweep`, after the delete lines.

The existing case (a subcommand typed without its group, `./v3 run`) is unchanged. Nothing is run for the user: the command still exits 1 and only prints. A word with no match prints what it prints today.

Not included: making `retract` or `delete` a real command (the open [`cli_delete`](https://github.com/gulkily/v3/tree/feat/cli-delete/docs/plans/cli_delete) plan asks that question); `./v3 help <word>`, the `retraction-sweep` help text and `./v3 <id>` (the other three one-shots).

## Approach and reuse

| File | Change |
| --- | --- |
| `v3` | Beside `usage_lines_for_subcommand`: a word table (`commands_for_other_word`) and `usage_lines_for_command_name`, which prints root usage lines by command name. The fallback branch prints other-word lines, then name matches, then subcommand matches, each line once |
| `tests/TaskQueueCommandTest.php` | A case next to `testUnknownCommandSuggestsTheGroupsThatHaveItAsASubcommand`, through the `./v3` dispatcher |
| `docs/reference/v3_cli.md` | The "Did you mean" paragraph names the two new cases and where the word table lives |

Reuse: the existing hint (`usage_lines_for_subcommand`, root usage text as the one source of command lines) is extended, not replaced. No new script.

## Risks

- **A wrong suggestion reads as advice.** The list is only usage lines from the root usage text, and the words are few and close in meaning.
- **`retract` is not the same act as delete.** In the browser Retract is signed by the author; `delete-thread` is an operator removal. The hint only lists the commands; it does not call one an alias of the other.
- **Existing hint tests.** `./v3 run` must still list only the three group lines; `./v3 no-such-thing` must still print no list.

## Completion conditions

`./v3 retract` prints "Did you mean:" with the `delete-thread` and `delete-record` lines first, exit 1, nothing on stdout. `./v3 delete` lists the same two. `./v3 run` and `./v3 no-such-thing` behave as before.

Concepts touched: none.

## Verification plan

`./v3 test --smoke TaskQueueCommandTest`, plus the report replayed by hand (`./v3 retract thread-20261119204718-feb832b1`). The zenmemes.com server is not reachable from this session. Full suite not run.

Starting revision: `762395f` on `main`; branch `fix/cli-hint-synonyms`. Planning commit: `709300d`.

## Execution history

- 2026-12-30: plan written.
- **Found while building:** `./v3 import` also listed the two example lines under the command list (`./v3 import-instance https://forum.example`). The name match now stops at the first blank line of the usage text, where the command list ends.
- **Chosen while building:** the name match needs a word of three or more characters (letters, digits, hyphen), so `./v3 x` lists nothing.
- **Side effect, kept:** `./v3 run` now lists every usage line that has `run` as a subcommand word, as before; no command name contains `run`, so its list is unchanged.

## Verification

- `./v3 test --smoke TaskQueueCommandTest`: 552 run, 552 passed. The full suite was not run.
- By hand: `./v3 retract thread-20261119204718-feb832b1` (the report) lists `delete-record`, `delete-thread`, then `retraction-sweep`, exit 1; `./v3 delete`, `./v3 import`, `./v3 serve`, `./v3 run`, `./v3 no-such-thing`, `./v3 x`.
- Not checked: the zenmemes.com server (DreamHost shell, its `awk`). The script uses only `split`, `index` and an array, which every POSIX awk has.

## Final review

Diff read for duplication and scope: one word table and one name-match function beside the existing hint function; the fallback branch joins the three lists and drops repeats. No new script, no storage change. Completion commit: pending (recorded in the PR).

## Study history

2026-12-30: intake and plan handoff **0.05**, scope v1, starting revision `762395f`, R1/P2. Single exposed Claude rater: the launcher was read before rating, so a pristine intake is missing. Below "suppress duplicate thread-card preview" (0.10): one shell function, one test, one paragraph.

2026-12-30: closeout **0.05**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
