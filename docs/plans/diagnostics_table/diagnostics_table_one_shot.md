Cycle: `v3/diagnostics_table`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Effort study: `railspike-effort`, protocol P2; ledger [diagnostics_table](../effort_ledger/diagnostics_table.md)

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261214-F01](../../feedback/items/PF-20261214-F01.txt), thread https://zenmemes.com/threads/thread-20261213172636-ecf70d8a. The maintainer: "For the browser check page can we please make it look like the Pollyanna one so that it's easier to skim". Claude proposed a two-column table above the textarea, with "off" and "no" values in bold, the textarea kept as the copy block (reply-20261213182023-7641e0ed). The maintainer: "this sounds amazing, approve to pr" (reply-20261214132536-4bc71182, 2026-12-14).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-15): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." This item is the one the maintainer approved to PR in its thread. Claimed in reply-20261215080346-34f1b944. Excluded: merge, deploy.

Outcome and work type: application. /diagnostics/ shows every check as a row of a two-column table (key, value) above the copy box; values that say something is off, missing or failed are bold. The textarea and Copy button stay as they were.

Approach and risks:
- The server draws the table from its own lines, so a browser without scripts gets the table too (with "javascript: off" in bold); diagnostics.js, already inlined right after the box, redraws it with every line before first paint. No post-paint change.
- Bold rule (`DiagnosticsPage::flagged()` and its twin in diagnostics.js): values starting with off, no, missing, blocked, not supported, not available, or error:, plus "missing features" whenever it names one. The approved proposal named "off" and "no"; the other words are the same kind of answer from this page's own checks. "touch: no" on a desktop is bold too, as the proposal's rule implies.
- Old engines: the script builds rows with DOM calls only (old IE can't set a table's innerHTML), and a failure there leaves the report box intact.
- Considered putting the value column first, as Pollyanna's jstest1 does; kept key first so the table reads in the same order as the copy block.

Reuse decisions: `.post-records-table` (site.css, the post records table) for the table's layout, since the page loads only site.css (basic-first; `.codebase-facts` lives in tool-details.css). One added rule, `.diagnostics-checks th`, sets the key column to plain weight so bold values stand out. The report lines come from the existing `DiagnosticsPage::serverLines()` and the script's existing `keys`/`values`.

Completion conditions: opening /diagnostics/ shows the table above the copy box with flagged values in bold, with and without scripts; Copy still copies the whole report.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke DiagnosticsPageTest` (server table, script redraw through the existing Node harness, bold rule). Screenshots of desktop, phone (375 px) and no-script renders in headless Chromium. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `feat/diagnostics-table` from `origin/main` `6bb173d`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-15: picked by the daily scheduled task; claim posted (the first try got HTTP 429, the retry went through); implemented as planned.

Outcome: the browser check page has a skimmable table with flagged values in bold above the copy box.

Verification: smoke set plus DiagnosticsPageTest, 527 passed. Screenshots checked at 1100 px, 375 px and with scripts off. Not checked: old Internet Explorer and real phones; the page uses site.css only, so themes don't apply.

Final review: diff limited to the page template, DiagnosticsPage, diagnostics.js, one site.css rule, the test, this record and the item.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

Attribution: Claude (Opus 5.5), 2026-12-15 UTC.
