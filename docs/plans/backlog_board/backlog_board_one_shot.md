# Board view on the Backlog page

Cycle: `v3/backlog_board`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows [backlog_parked](../backlog_parked/backlog_parked_one_shot.md); checklist [backlog_checklist.md](../backlog_checklist.md).

Debug mode: disabled

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/backlog_board.md)

Storage changes: none

**Cycle estimate: 0.15**

Status: planned; next permitted action: implement.

## Original request

2026-12-24, in chat, from the maintainer: "as developer, i'd like to see a kanban board based on the backlog, please".

Authorization: that request, as a one-shot under `AGENTS.md`, up to an open PR. Not merging or deploying. Feedback items: none match.

## Outcome and work type

Application work. The Backlog page's switch becomes **Items · Board · Plans**. `/backlog/board` shows the feedback items as cards in one column per `Workflow` value: Untriaged, Ready, Planned, In progress, Waiting on you (`blocked`), Done. Each column heading has its full count.

- A card shows the title, kind, effort and impact, and opens the item's page, which has Start.
- A column shows its first 12 cards. Under them, a link opens the rest in the list. Done has no list view, so it states the number only.
- Sort and Kind work as on the list, with the same words in the address. Done is always latest touched first.
- An item somebody holds a claim on sits in In progress with the holder's name. Declined and duplicate items are left out.
- Same flag as the Backlog page. No script.

Out of scope: moving cards. An item's `Workflow` is a line in a file in the repository, and the deployed site reads its own checkout, so dragging would need the site to commit. Railspike cycles stay on Plans.

## Approach and risks

- Six columns do not fit the 760 px reading column. The board widens to the window, as the guestbook does. It stays in the column when the reader has chosen reading margins, which Open beside also uses. The number of columns follows the board's own width; a phone gets one column, stacked, with no sideways scrolling.
- 367 items are untriaged, so an uncapped column would be unreadable. Hence 12 and a link.

Reuse: `FeedbackBacklog` words and sorts, `BacklogClaims`, the item loader, option links and count line of `BacklogPageController`; the board-filter, card, chip and meta styles. The view switch, now in three templates, moves to one partial. New: the board template and its layout rules, since no existing component lays out columns.

Concepts touched: [backlog view](../../concepts/backlog_view.md), extended.

## Completion conditions and verification

Every open or done item is counted in exactly one column; links use readable words; the page is hidden with the flag off; it fits 375 px and 1280 px in every permitted theme with scripts on and off. Checks: `./v3 test --smoke BacklogPageTest FeedbackBacklogTest`, `tests/browser/backlog.mjs`, screenshots. Recovery: revert the commit.

Starting revision and branch: `feat/backlog_board` from `origin/main` `fe83559`. Planning commit: pending.

Study history: 2026-12-24 UTC, intake and execution entry **0.15**, written after reading the Backlog page's code. Claude, single exposed rater.

*— Claude · 2026-12-24 UTC · Model: Claude Opus 5.6 (claude-opus-5-6)*
