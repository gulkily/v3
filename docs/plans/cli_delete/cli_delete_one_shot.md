# `./v3 delete` takes anything pasted — one-shot

Cycle: `v3/cli_delete`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project `.railspike_debug_on` marker present; log written at closeout)
Effort study: `railspike-effort` / `v3/cli_delete`, standing enrollment under protocol P2, reference R1 (ledger `../effort_ledger/cli_delete.md`, added with the completion commit)
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.15**

Status: plan written, awaiting approval. Next permitted action: none until the maintainer approves; then implement to a PR.

## Request and authorization

The maintainer, 2026-12-30 01:23 ET, after a confusion report (he removed `records/posts/2026/11/19/thread-20261119204718-feb832b1.txt` with `rm`, ran `./v3 rebuild`, and `/threads/thread-20261119204718-feb832b1` was still served):

> can we add a v3 command for this, please? it should take as arguments all the things i could reasonably paste to identify a thread or post. please write one-shot plan and stop for approval.

This authorizes the plan only. Implementation waits for his approval (one-shot with approval). Merging and deploying wait for his word after that.

Related: on 2026-12-29 he typed `./v3 retract <thread-id>` on the server and got "Unknown command".

Feedback item: none matches in `docs/feedback/items/`.

## Outcome and work type

Application change, command line only. One new command:

```
./v3 delete <anything>... [--yes] [--inspect] [--json] [-q]
```

Each argument names one thread or post. The command finds the record, shows what it will delete, asks once, then deletes it the way `delete-thread` and `delete-record` already do: record removed and committed with a removal receipt, read model updated, saved pages cleared (thread page, post page, board and listing pages, tag pages, author profile, offline snapshot, high-traffic copies). No rebuild is needed afterwards.

### What an argument can be

| Pasted | Example |
|---|---|
| Thread or post ID | `thread-20261119204718-feb832b1` |
| Record file name | `thread-20261119204718-feb832b1.txt` |
| Record path, relative or absolute | `records/posts/2026/11/19/thread-20261119204718-feb832b1.txt` |
| Thread or post address | `https://zenmemes.com/threads/thread-20261119204718-feb832b1` |
| The same without scheme or host | `zenmemes.com/posts/…`, `/posts/…` |
| Address with `.txt`, `.html`, a trailing slash or a query | `https://zenmemes.com/threads/….txt` |
| Reply permalink | `https://zenmemes.com/threads/<thread>#post-<reply>` (names the reply) |
| Two-pane permalink | `/forte?selected=<thread>&created_post_id=<post>#post-<post>` |
| QDB quote address | `https://qdb.us/1234` or `/qdb/quotes/1234` |
| Saved page path | `state/static_html/threads/<id>/index.html`, `public/threads/<id>.html` |

Several arguments can be given at once. The host in an address is not checked; the ID is looked up in this checkout.

### What it does with each one

- A thread root: the whole thread, replies first, in one commit (as `delete-thread`).
- A reply: that post only (as `delete-record`).
- A record already removed from disk by hand, the reported case: the deletion is finished and committed and the saved pages are cleared. The first argument he would paste after his `rm` is one of the two addresses in his report.
- Nothing found: a short message naming the argument and the forms accepted; nothing is changed. Other arguments still run.
- Before any change it prints one line per target (ID, title, author, reply count) and asks `Delete? [y/N]`. `--yes` skips the question; without a terminal and without `--yes` it stops. `--inspect` prints the list and changes nothing.

`delete-thread` and `delete-record` stay as they are, for scripts and for non-post records.

Storage changes: none.

### Not in this cycle

- `./v3 rebuild` still leaves saved pages for threads that are no longer in the read model. That is the cause of the report and needs its own fix; this cycle gives the command that avoids it.
- Purging Git history (`./v3 purge-history` does that).
- Likes, labels and other non-post records by address.
- Any browser change.

## Approach and risks

A small class turns one argument into a post ID (pure string work, no I/O), so it can be tested as a table. A new script `scripts/delete.php` resolves each ID to its record, sorts the targets into thread roots and replies, prints the list, asks, then calls the existing removal code.

- **Wrong target from a loose match.** The ID is always taken from one fixed place in the argument (fragment, then query, then last path part); it is never searched for in free text. The list and the question come before any change.
- **The hand-removed case.** From reading `SourceLabelRemoval`, a record missing from disk but present in `HEAD` is handled, and `LabelRemoval::source` finds the bytes in history. This is checked first, in a scratch repository, before the rest is built. If it does not hold, the fix stays inside the new script (stage the deletion, then clear pages with `invalidateRemovedPost`); a change to `SourceLabelRemoval` itself would stop the cycle for renewed approval.
- **A thread root pasted as a `/posts/` address** deletes the whole thread. The list shows the reply count so this is visible.
- **Removal withdraws high-traffic mode,** as every removal does today. Unchanged.

## Reuse decisions

- `SourceLabelRemoval::runMany` (`src/ForumRewrite/Write/SourceLabelRemoval.php`) for all deletion, receipts, commits and page clearing. No new removal path.
- `LabelRemoval::source` and `CanonicalPathResolver::postCandidates` to find a record from an ID.
- Reply lookup and the root-or-reply check from `scripts/delete_thread.php`, moved into a shared helper that both scripts call, not copied.
- `QdbQuoteNumbers` for quote numbers.
- `CommandProgress` for step lines, and the same `--inspect`, `--json`, `-q` flags and path arguments' environment defaults as `delete-thread`.
- New: the argument-to-ID class. Nothing existing accepts an address or a saved page path.

## Concepts touched

[Incremental source removal](../../concepts/incremental_source_removal.md) and [static publication](../../concepts/static_publication.md): used unchanged. [Operator command progress](../../concepts/operator_command_progress.md): used unchanged. Proposed inventory addition: one line under incremental source removal naming `./v3 delete` as the ordinary entry.

## Completion conditions

On a checkout with a thread that has replies and saved pages:

1. `./v3 delete <address>` lists the thread, asks, and after `y` the thread page, post page and board no longer show it, without `./v3 rebuild`.
2. Every form in the table resolves to the same post.
3. A reply permalink deletes only the reply.
4. After `rm <record>` by hand, `./v3 delete <address>` ends with the pages gone and a clean `git status` in the records repository.
5. An unknown argument changes nothing and says what was not found.
6. Rerunning after a stop finishes the job (inherited from the existing commands).

`./v3 help` lists the command, `scripts/README.md` has its row, and the operator documentation that names `delete-thread` names `delete` first. Release condition: PR open; after merge the maintainer runs condition 4 on zenmemes.com for the thread in the report, which this session cannot do.

## Verification plan

Smoke set plus `DeleteThreadCommandTest`, `DeleteRecordCommandTest`, `RemovalReceiptTest` and two new tests: a table test for the argument forms, and a command test covering conditions 1 and 3 to 5. The reported failure is replayed in a scratch repository (condition 4); the zenmemes.com replay is reported unverified until the maintainer runs it. Full suite not run. No browser checks: nothing a browser sees changes except pages going away.

Starting revision: `a6035f9` (`main`); branch `feat/cli-delete`.
Planning commit: pending.

## Open questions

Each is written so it can be quoted with an answer.

1. "The command is named `./v3 delete`." It matches `delete-thread` and `delete-record`.
2. "`./v3 retract` is a second name for the same command." It is what he typed on 2026-12-29. Left out unless he says yes, because Retract in the browser has its own meaning.
3. "A pasted thread root deletes the whole thread, also when pasted as a `/posts/` address."
4. "The command asks `Delete? [y/N]` once, and `--yes` skips it."

## Study history

2026-12-30T06:30Z; scope v1; reference R1. Claude, single exposed rater. Prior exposure: read `delete_thread.php`, `delete_record.php`, `StaticArtifactInvalidator`, the high-traffic cache and the rebuild script while answering the confusion report, before this intake. Intake **0.15**: above "suppress duplicate thread-card preview" (0.10) for a new command with its own tests and documentation, below "profile-specific about-page copy" (0.20) because all deletion is reused. Main uncertainty: the hand-removed case.

## Execution history

- 2026-12-30: plan written. No implementation.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
