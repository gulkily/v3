Cycle: `v3/backlog_sort_order`; Mode: one-shot; Record/index: [plans index](../README.md). Follows [backlog_view](../backlog_view/backlog_view_step3_development_plan.md); checklist [backlog_checklist.md](../backlog_checklist.md).

Effort study: `railspike-effort` / `v3/backlog_sort_order`; host ledger [backlog_sort_order.md](../effort_ledger/backlog_sort_order.md). Standing P2 enrollment.

**Cycle estimate: 0.10**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: thread https://zenmemes.com/threads/thread-20261129222733-1d5a79c6, "on the backlog page, the sort order buttons seem to be wrong": a second click on Effort gives `?sort=effort&order=oldest` and nothing visibly changes. Feedback item PF-20261130-B04.

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-11-30 07:41Z): pick an unclaimed one-shot-eligible backlog item, claim it, implement it and open the PR. Claim: https://zenmemes.com/threads/thread-20261129222733-1d5a79c6#post-reply-20261130074458-4e01a90e. Not merging or deploying.

Outcome and work type: application change. Clicking the active sort reverses the whole list for every sort, not only the date sorts.

Approach and risks:
- Cause: `FeedbackBacklog::sort` used `order` only in the touched/created tie-break, so effort, impact and salient always ran in one direction. This matched the [concept doc](../../concepts/backlog_view.md) ("the order word decides ties"), but people expect a second click to reverse the list.
- Fix: the direction now also applies to the number comparisons. `order=newest` stays each sort's first direction (effort lowest, impact and salient highest, dates newest), and `order=oldest` reverses it. Items with no value stay last either way.
- The address words stay `newest`/`oldest`, so existing links, `/backlog.txt`, `./v3 feedback list --order` and saved prompts keep working. The screen-reader label on the active sort now says "lowest first" or "highest first" for the number sorts. The visible ↓/↑ arrow is unchanged.
- Risk: low. One comparison function, one label, the concept doc and tests. No schema, flag or route change.

Reuse decisions: the page, `/backlog.txt` and the CLI already share `FeedbackBacklog::sort`, so one change covers all three. The label wording moves into `FeedbackBacklog::orderLabel` next to the sort it describes; `templates/pages/backlog.php` calls it in place of its inline ternary.

Completion conditions: see the item's `Done when`.

Verification and recovery plan: unit cases for each flipped sort and for the labels; a page assertion for the flipped Effort label; the existing browser check for the page; the smoke set. Recovery: revert the commit.

Starting revisions and branch: `fix/backlog_sort_order` from `origin/main` `dda786e`.

Planning commit: none separate; plan and change land in one completion commit.

Study history:
- 2026-11-30 UTC, intake and execution entry: **0.10**, after reading `FeedbackBacklog::sort` and the thread (not pristine). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.
- 2026-11-30 UTC, closeout: retrospective **0.10**. Delivered as planned. Maintainer judgment pending; measured time unknown.

Dated execution history:
- 2026-11-30: claim posted in the request thread (zenmemes.com has no backlog claims thread).
- 2026-11-30: direction applied to effort, impact and salience; `orderLabel` added; tests and concept doc updated.
- 2026-11-30: noticed, not changed: `order=oldest` reads oddly for the number sorts in the address (`?sort=effort&order=oldest` means highest first). Changing the words would break existing links and the CLI flag, so that's left for a later choice.

Outcome: delivered.

Verification:
- `./v3 test --smoke FeedbackBacklogTest BacklogPageTest`: 530 run, 530 passed. The full suite was not run.
- `node tests/browser/backlog.mjs`: pass (including the 368 theme and width cases). Run with the repo's pinned `playwright-core` pointed at the workspace's installed Playwright, since `npm install` hadn't been run.
- `./v3 feedback list --sort=effort --order=oldest` over the real items starts with the 0.8 estimates.
- Not checked: the live page after deploy.

Final review: the diff touches `FeedbackBacklog.php`, `backlog.php`, a controller comment, the concept doc, two test files, the feedback item and this record. No dependency, schema or flag change. Deploy now is enough.

Commit/merge/publication status: completion commit on `fix/backlog_sort_order`; not merged.

Attribution: Claude · 2026-11-30 UTC · Model: claude-opus-5-5
