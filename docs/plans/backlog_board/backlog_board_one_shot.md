# Board view on the Backlog page

Cycle: `v3/backlog_board`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows [backlog_parked](../backlog_parked/backlog_parked_one_shot.md); checklist [backlog_checklist.md](../backlog_checklist.md).

Debug mode: disabled

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/backlog_board.md)

Storage changes: none

**Cycle estimate: 0.15**

Status: implemented and verified; next permitted action: maintainer review and merge.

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

Out of scope: moving cards. An item's `Workflow` is a line in a file in the repository, and the deployed site reads its own checkout, so dragging would need the site to commit. Railspike cycles stay on Plans (changed the same day, see Scope 2).

## Approach and risks

- Six columns do not fit the 760 px reading column. The board widens to the window, as the guestbook does. It stays in the column when the reader has chosen reading margins, which Open beside also uses. The number of columns follows the board's own width; a phone gets one column, stacked, with no sideways scrolling.
- 367 items are untriaged, so an uncapped column would be unreadable. Hence 12 and a link.

Reuse: `FeedbackBacklog` words and sorts, `BacklogClaims`, the item loader, option links and count line of `BacklogPageController`; the board-filter, card, chip and meta styles. The view switch, now in three templates, moves to one partial. New: the board template and its layout rules, since no existing component lays out columns.

Concepts touched: [backlog view](../../concepts/backlog_view.md), extended.

## Completion conditions and verification

Every open or done item is counted in exactly one column; links use readable words; the page is hidden with the flag off; it fits 375 px and 1280 px in every permitted theme with scripts on and off. Checks: `./v3 test --smoke BacklogPageTest FeedbackBacklogTest`, `tests/browser/backlog.mjs`, screenshots. Recovery: revert the commit.

Starting revision and branch: `feat/backlog_board` from `origin/main` `fe83559`. Planning commit: `341b0f4`.

Study history: 2026-12-24 UTC, intake and execution entry **0.15**, written after reading the Backlog page's code. Claude, single exposed rater. Closeout: retrospective **0.15**, delivered as planned; maintainer judgment pending, measured time unknown.

## Execution and verification

- 2026-12-24: board, view-switch and link-row partials, route, tests and concept entry added. The list page uses the same partials, with the same HTML.
- `./v3 test --smoke BacklogPageTest FeedbackBacklogTest PlansOpenTest`: 568 run, 568 passed after scope 2. Full suite not run.
- `tests/browser/backlog.mjs` passes, with the board added to its theme matrix: every permitted theme at 375 px and 1280 px, scripts on and off, no sideways overflow.
- Screenshots of the real items at 1440, 1024 and 375 px in Gloss, and at 1440 px in Word97 and Midnight. After them, the numbers on a card stopped breaking from their labels and the sort and kind rows moved onto one line.
- Scope 2, 2026-12-24, addition: asked "Do you want the unparked cycles added as cards too?", the maintainer answered "yes, please". Cycles awaiting approval go in Waiting on you; approved, unfinished ones and any with no Status line go in In progress. They come first in the column, oldest first, outside the 12-card limit, and link where the Plans view does. A kind filter hides them. Reuse: `OpenCycles` and its cache. That day: 7 waiting, 3 approved. Storage changes: none. Estimate unchanged at 0.15.
- Not checked: a real iPhone, and the board with Open beside or chosen reading margins.
- Seen, no change made: on a phone the stacked columns make a long page, about 5,900 px, with Untriaged first.

*— Claude · 2026-12-24 UTC · Model: Claude Opus 5.6 (claude-opus-5-6)*
