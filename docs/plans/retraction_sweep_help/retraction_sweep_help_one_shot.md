# `retraction-sweep` help says what it does not do — one-shot

Cycle: `v3/retraction_sweep_help`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/retraction_sweep_help.md)

Extended estimates: disabled

**Cycle estimate: 0.05**

Status: built and verified on `fix/retraction-sweep-help`; next: the maintainer's word on merge and deploy.

Storage changes: none.

## Original request

2026-12-30, the maintainer, on the zenmemes.com server, wanting to remove a thread from the shell:

```
$ ./v3 | grep retract
  ./v3 retraction-sweep preview|status|run [--limit=250] [--repository-root=/path/repository]
  ./v3 task-queue enqueue-retraction-sweep
```

`retraction-sweep` was the only command with the word in its name, and it is not the command for that job: it cleans saved copies of posts that are already removed. Nothing in its help says so or names the command he wanted. "please turn these into four one-shots": this is the third of the four.

Feedback item: none matches in `docs/feedback/items/`.

## Authorization

"please turn these into four one-shots" (2026-12-30 18:25 ET): implement each to an open PR. Merge and deploy are the maintainer's.

[The retraction handoff](../retraction_simplification_handoff.md) was read first, as `AGENTS.md` requires. This cycle changes help text and one reference paragraph only: no retraction behavior, protection, record format or sweep logic.

## Outcome

`./v3 retraction-sweep --help` (also `-h`, `help`) prints, after its usage line:

```
Cleans saved copies (pages, offline files, stored LLM exchanges) of posts that are already removed.
It does not remove a post. To remove one now:
  ./v3 delete-thread <thread-id>    a thread and its replies
  ./v3 delete-record <post-id>      one post
```

The root usage line gains a short note in the style other lines already use: `(cleans saved copies of removed posts; to remove a post: delete-thread, delete-record)`. The "Sweep retracted local content" section of the CLI reference gets the same two sentences.

Not included: any change to what the sweep does; the hint after an unknown command, `./v3 help <word>` and `./v3 <id>` (the other three one-shots).

## Approach and reuse

| File | Change |
| --- | --- |
| `scripts/retraction_sweep.php` | The help branch prints the lines above after the existing usage line |
| `v3` | Note on the `retraction-sweep` usage line |
| `docs/reference/v3_cli.md` | Two sentences in "Sweep retracted local content" |
| `tests/RetractionSweepTest.php` | A help case through the `./v3` dispatcher |

Reuse: the script's existing help branch; the wording follows [local retraction cleanup](../../reference/retraction_sweep.md), which says "Canonical content deletion belongs to acceptance".

## Risks

- **Saying something untrue about the sweep.** The text names only what the reference lists as covered (generated pages, offline artifacts, saved LLM exchanges) and what it says is outside (canonical content).
- **Scripts that read the help output.** The usage line stays first and unchanged; lines are only added after it.

## Completion conditions

`./v3 retraction-sweep --help` exits 0 and prints the usage line first, then the lines above. `./v3 | grep retract` shows a line that names `delete-thread`.

Concepts touched: none.

## Verification plan

`./v3 test --smoke RetractionSweepTest TaskQueueCommandTest`, and the report's `./v3 | grep retract` replayed by hand. Full suite not run.

Starting revision: `762395f` on `main`; branch `fix/retraction-sweep-help`. Planning commit: `4dc4330`.

## Execution history

- 2026-12-30: plan written, then built as planned. No change to sweep behavior.

## Verification

- `./v3 test --smoke RetractionSweepTest TaskQueueCommandTest`: 562 run, 562 passed. The full suite was not run.
- By hand: `./v3 retraction-sweep --help`, and the report's `./v3 | grep retract`, which now shows the note naming `delete-thread` and `delete-record`.
- Not checked: the zenmemes.com server.

## Final review

Diff read for scope: three added help lines, one usage note, one reference paragraph, one test. The retraction handoff's boundaries are untouched. No storage change. Completion commit: pending (recorded in the PR).

## Study history

2026-12-30: intake and plan handoff **0.05**, scope v1, starting revision `762395f`, R1/P2. Single exposed Claude rater: the script and its reference were read before rating, so a pristine intake is missing. Below "suppress duplicate thread-card preview" (0.10): help text, one test.

2026-12-30: closeout **0.05**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
