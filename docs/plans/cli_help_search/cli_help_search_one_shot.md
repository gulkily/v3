# `./v3 help <word>` finds a command — one-shot

Cycle: `v3/cli_help_search`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/cli_help_search.md)

Extended estimates: disabled

**Cycle estimate: 0.10**

Status: plan written; next: implement to a PR.

Storage changes: none.

## Original request

2026-12-30, the maintainer, on the zenmemes.com server, looking for the command that removes a thread:

```
$ ./v3 | grep retract
  ./v3 retraction-sweep preview|status|run [--limit=250] [--repository-root=/path/repository]
  ./v3 task-queue enqueue-retraction-sweep
```

The search found the two lines with the word in a command name and not `./v3 delete-thread`, which he wanted. The usage text is syntax only; what each command does is written in `scripts/README.md`, which the search did not reach. "please turn these into four one-shots": this is the second of the four.

Feedback item: none matches in `docs/feedback/items/`.

## Authorization

"please turn these into four one-shots" (2026-12-30 18:25 ET): implement each to an open PR. Merge and deploy are the maintainer's.

## Outcome

`./v3 help <word>...` lists the commands that match every word, case ignored. A command matches on its usage line or on its description in `scripts/README.md`. Each usage line is followed by its description:

```
$ ./v3 help retract
  ./v3 delete-record <record_path_or_id> [repository_root] ...
      Delete (remove, retract) one record quickly
  ./v3 delete-thread <thread-id> [repository_root] ...
      Delete (remove, retract) a thread root and all its replies in one commit, with their images
  ./v3 retraction-sweep preview|status|run ...
      Apply pending retractions in batches
  ./v3 task-queue enqueue-retraction-sweep
```

- Matches: stdout, exit 0. No match: "No command matches: <words>" and the pointer to `./v3 help` on stderr, exit 1.
- `./v3 help`, `--help` and `-h` with no word print the full list as before, byte for byte except one new usage line for `help`.
- The two delete rows in `scripts/README.md` get the words people type for them: "Delete (remove, retract) ...".

Not included: a description on every root usage line (the README stays the one place they are written); the hint after an unknown command, the `retraction-sweep` help text and `./v3 <id>` (the other three one-shots).

## Approach and reuse

| File | Change |
| --- | --- |
| `scripts/help_search.php` (new) | Reads the root usage text on stdin and the README tables from disk; prints matching usage lines with descriptions |
| `v3` | `help` followed by words pipes `print_usage` into the script; one usage line |
| `scripts/README.md` | Row for the new script; the two delete rows gain "Delete (remove, retract)" |
| `tests/HelpSearchCommandTest.php` (new) | Through the `./v3` dispatcher |
| `docs/reference/v3_cli.md` | One sentence beside the `./v3 help` line |

Reuse: the root usage text stays the one list of commands (`print_usage`), and `scripts/README.md` stays the one list of descriptions, already kept complete by `ScriptsIndexTest`. A new script is needed because nothing joins the two today. It is PHP, like every other command, since the join is awkward in awk.

## Risks

- **Descriptions attached to the wrong line of a group.** A README row names its command as `./v3 approval audit`; the script attaches it to the usage lines of that group whose subcommand word matches, and a row naming only `./v3 name` attaches to all lines of that name.
- **README wording drift.** If a row is reworded, the search still works on whatever is there; the test checks the delete case from the report and one group case.
- **No PHP on the path.** Only `help <word>` needs it; plain `./v3 help` stays shell only.

## Completion conditions

`./v3 help retract` lists `delete-thread` and `delete-record` with their descriptions, exit 0. `./v3 help thread delete` (two words) lists `delete-thread` and not `delete-record`. `./v3 help zzzz` exits 1 with the message. `./v3 help` is unchanged apart from its own new line.

Concepts touched: none.

## Verification plan

`./v3 test --smoke HelpSearchCommandTest ScriptsIndexTest TaskQueueCommandTest`, plus the report's search replayed by hand. The zenmemes.com server is not reachable from this session. Full suite not run.

Starting revision: `762395f` on `main`; branch `feat/cli-help-search`. Planning commit: pending.

## Execution history

- 2026-12-30: plan written.

## Study history

2026-12-30: intake and plan handoff **0.10**, scope v1, starting revision `762395f`, R1/P2. Single exposed Claude rater: the launcher and the scripts index were read before rating, so a pristine intake is missing. Level with "suppress duplicate thread-card preview" (0.10): one small script, its test and two documentation lines.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
