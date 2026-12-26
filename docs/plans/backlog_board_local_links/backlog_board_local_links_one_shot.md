# Local links on the Backlog board

Cycle: `v3/backlog_board_local_links`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows [backlog_board](../backlog_board/backlog_board_one_shot.md).

Debug mode: disabled

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/backlog_board_local_links.md)

Storage changes: none

**Cycle estimate: 0.02**

Status: implemented and verified; next permitted action: maintainer review and merge.

## Original request

2026-12-25, in chat, from the maintainer: "please replace github links with equivalent local links where available on this page: https://zenmemes.com/backlog/board"

Authorization: that request, as a one-shot under `AGENTS.md`, up to an open PR. Not merging or deploying. Feedback items: none match.

## Outcome and approach

Application work. The only GitHub links on the board are the names of Railspike cycles. Each opens its latest step in Platform Docs (`/docs/plans/...`) instead. Item cards and "more" links are already local.

Out of scope: the Plans view, where the name opens GitHub so the file can be edited and View opens the site's copy, and the GitHub link on an item's page.

Reuse: `PlatformDocsCatalog::routeForPath()`, which the Plans view's View link already uses. No new component.

Risk: low. A cycle's file is read from the same checkout Platform Docs serves, so each link has a page. Recovery: revert the commit.

Concepts touched: [backlog view](../../concepts/backlog_view.md), one sentence.

## Completion conditions and verification

No `github.com` link in the board's columns, and every cycle card links to a page that opens. Checks: `./v3 test --smoke BacklogPageTest`. No layout change, so no theme or browser pass.

Starting revision and branch: `fix/backlog-board-local-links` from `origin/main` `59de1a3`. Planning commit: `6331dd9`.

Study history: 2026-12-26 UTC, intake and execution entry **0.02**, written after reading the board's code. Claude, single exposed rater. Closeout: retrospective **0.02**; maintainer judgment pending, measured time unknown.

## Execution and verification

- 2026-12-26: `BacklogPageController::board()` uses the Platform Docs route. The board test checks each cycle's link, that Platform Docs has the file, and that no board link goes to GitHub. Concept entry updated.
- `./v3 test --smoke BacklogPageTest`: 554 run, 554 passed, 0 failed. Full suite not run.
- On zenmemes.com, the site's copy of all ten plans the board linked to that day returned 200.
- A first version of the test looked for a heading on each rendered plan page and failed in the test site; replaced by the catalog check. The rendered pages were checked on the live site only.

*— Claude · 2026-12-26 UTC · Model: Claude Opus 5.6 (claude-opus-5-6)*
