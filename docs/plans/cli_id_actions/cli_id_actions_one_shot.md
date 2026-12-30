# `./v3 <post-id>` lists what you can do with it — one-shot

Cycle: `v3/cli_id_actions`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/cli_id_actions.md)

Extended estimates: disabled

**Cycle estimate: 0.10**

Status: built and verified on `feat/cli-id-actions`; next: the maintainer's word on merge and deploy.

Storage changes: none.

## Original request

2026-12-30, the maintainer, on the zenmemes.com server, holding a thread ID and looking for the command that removes the thread:

```
$ ./v3 retract thread-20261119204718-feb832b1
Unknown command: retract
```

He had the ID before he had the command name. Claude's fourth suggestion was that the ID alone could be the way in: `./v3 thread-20261119204718-feb832b1` lists what can be done with that thread. "please turn these into four one-shots": this is the fourth.

Feedback item: none matches in `docs/feedback/items/`.

## Authorization

"please turn these into four one-shots" (2026-12-30 18:25 ET): implement each to an open PR. Merge and deploy are the maintainer's.

## Outcome

A post ID typed where the command goes prints what the post is and the commands that take it, ready to copy. It changes nothing.

```
$ ./v3 thread-20261119204718-feb832b1
thread-20261119204718-feb832b1: thread "Subject of the thread"
File: records/posts/2026/11/19/thread-20261119204718-feb832b1.txt

  ./v3 thread-attributes thread-20261119204718-feb832b1
      show its attributes and labels
  ./v3 delete-thread thread-20261119204718-feb832b1 --inspect
      list what a delete removes; changes nothing
  ./v3 delete-thread thread-20261119204718-feb832b1
      delete the thread and its replies
  ./v3 archive-thread thread-20261119204718-feb832b1
      archive the thread out of the live repository
  ./v3 static-page-serving refresh /threads/thread-20261119204718-feb832b1
      rebuild its saved page
```

- A reply gets `delete-record` in place of `delete-thread`, no archive line, and the refresh line for its thread.
- An ID with no record in this checkout: a one-line message on stderr, exit 1.
- What counts as an ID here: a word with a 14-digit time in it, `name-YYYYMMDDHHMMSS-suffix`, the form every thread and reply ID has had since 2026. No command name has that form, so no command changes meaning.
- An optional second argument is the repository root, as for the other record commands.

Not included: addresses, file paths and the other pasted forms, and doing the delete itself. The open [`cli_delete`](https://github.com/gulkily/v3/tree/feat/cli-delete/docs/plans/cli_delete) plan (awaiting approval) covers those as `./v3 delete <anything>`; when it is built, its argument reader can serve this command too and its line joins the list. Older IDs without a time in them (`reply-001`) are not recognized; `thread-attributes` still takes them. The hint after an unknown command, `./v3 help <word>` and the `retraction-sweep` help (the other three one-shots).

## Approach and reuse

| File | Change |
| --- | --- |
| `scripts/id_actions.php` (new) | Finds the record, reads its headers, prints the list |
| `v3` | Before dispatch: a command word in ID form runs the script; one usage line |
| `scripts/README.md` | Row for the new script |
| `tests/IdActionsCommandTest.php` (new) | Through the `./v3` dispatcher, on a temporary repository |
| `docs/reference/v3_cli.md` | A short section |

Reuse: `existingPostPath` (`scripts/lib/record_files.php`) to find the record, the same repository root defaults as `delete-thread` (`DeploymentSettings`, `LocalRepositoryBootstrap`), `HighTrafficRoute::canonical` to print only a route the refresh accepts. The record's headers are read with the same first-block rule `delete_thread.php` uses; no record is parsed beyond `Thread-ID` and `Subject`. A new script is needed because nothing maps a post to the commands that take it.

## Risks

- **A typed ID starts something by accident.** The script only reads and prints.
- **A printed command that does not accept the ID.** Each line is a command whose usage takes a thread or post ID; the test runs `delete-thread --inspect` from the printed line.
- **The record was removed by hand** (the case behind `cli_delete`). The script says no record was found and does not guess; finishing such a removal is that plan's subject.

## Completion conditions

`./v3 <thread-id>` on a checkout that has the thread prints the block above and exits 0 with nothing changed (`git status` clean). `./v3 <reply-id>` prints the reply form. `./v3 thread-20990101000000-00000000` exits 1 with the message. `./v3 no-such-thing` still says "Unknown command".

Concepts touched: none.

## Verification plan

`./v3 test --smoke IdActionsCommandTest ScriptsIndexTest TaskQueueCommandTest`. The zenmemes.com server is not reachable from this session, so the thread in the report is not replayed there. Full suite not run.

Starting revision: `762395f` on `main`; branch `feat/cli-id-actions`. Planning commit: `4891444`.

## Execution history

- 2026-12-30: plan written, then built as planned.
- **Correction to the plan:** the Risks section said the test would run `delete-thread --inspect` from the printed line. It does not: that command needs a Git repository and a read model, and the test uses a plain folder of records. The test checks the printed lines against the command names and arguments; each command's own test covers that it takes the ID.
- **Chosen while building:** for a reply, `thread-attributes` is described as showing its thread's attributes, which is what that command prints for a post ID.

- **Found after the PR opened (2026-12-31):** a trial merge of the four one-shots conflicted in `scripts/README.md`, where this cycle and `cli_help_search` added a row at the same place. This cycle's row moved to sit under `archive_thread.php`. The four branches then merge cleanly in the order 795, 796, 798, 799.

## Verification

- `./v3 test --smoke IdActionsCommandTest ScriptsIndexTest TaskQueueCommandTest`: 557 run, 557 passed. `./v3 test PlatformDocsCatalogTest PlatformDocsPageTest MarkdownPipeTableTest` (they read `v3_cli.md`): passed. The full suite was not run.
- By hand, on a temporary folder of records: a thread ID, a reply ID, an ID with no record, the default repository root, `./v3 no-such-thing`.
- Not checked: the printed commands run end to end; the zenmemes.com server and the thread in the report.

## Final review

Diff read for duplication and scope: the script reads one record's headers and prints; record lookup, root defaults and route checking are the existing helpers. `scripts/README.md` has the row and the script names its command near the top (`ScriptsIndexTest`). No storage change. Completion commit: pending (recorded in the PR).

## Study history

2026-12-30: intake and plan handoff **0.10**, scope v1, starting revision `762395f`, R1/P2. Single exposed Claude rater: the launcher, `delete_thread.php` and the record helpers were read before rating, so a pristine intake is missing. Level with "suppress duplicate thread-card preview" (0.10): one read-only script and its test.

2026-12-30: closeout **0.10**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
