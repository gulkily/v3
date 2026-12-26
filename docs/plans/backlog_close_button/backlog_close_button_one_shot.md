# Close button on backlog items — one-shot

Cycle: `v3/backlog_close_button`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](backlog_close_button_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/backlog_close_button`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/backlog_close_button.md))

**Cycle estimate: 0.1** (retrospective 0.1)

Storage changes: none.

Status: technically complete on its branch. Next action: maintainer merges; the button shows on zenmemes.com once its profile names a claims thread.

## Request and authorization

Original request, 2026-12-25 (maintainer, Claude chat), after closing PF-20261224-F03 by hand in its file and being offered an operator guide: "i think i just want (smallest scope i can think of) a close button on in progress items"

Read as authorization for a one-shot of that button, up to an open pull request. No feedback item asks for it.

## Outcome

An operator opens an item from the board's In progress or Waiting on you column and presses Close. The item reads done at once, on its page, the list, the board and the text routes. The next triage run writes it into the item file.

"In progress" is read as: workflow `in-progress` or `blocked` (Waiting on you, where PF-20261224-F03 sat), or an open item somebody holds a claim on, which the board puts in In progress.

Excluded: buttons on the list rows and board cards; Decline and Reopen buttons; closing from `./v3 feedback`; writing item files from the site.

## Approach and reuse

A reply in the site's claims thread whose first line is `close: <ID>`, as `claim:` and `release:` work.

- `Support/ClaimDirective::ids()` parses the line; a new `CloseDirective` beside `ReleaseDirective`.
- `Feedback/BacklogClaims` gains the reader. It counts under the rule an operator's release has: unretracted, approved key, counted attribution, operator now.
- `BacklogPageController::items()` returns a closed item with workflow `done`, so every page and text route follows without its own case. The file itself, `/backlog/<ID>.txt` and `./v3 feedback list` are unchanged.
- `backlog_claim.js` signs and sends the form as it does Release.
- `PushNotices` and `InboxFeed` already pass over bare claim lines; the close line joins them.

Undo: retract the reply, and the item is open again.

Risks: a site with no claims thread has nowhere to post, so no button is drawn. zenmemes.com names none today (`/backlog/claims.txt` answers 404), so the button needs that thread before it shows there. A stranger's close line must do nothing; covered by a reader test.

Concepts touched: [work claim](../../concepts/work_claim.md), [backlog view](../../concepts/backlog_view.md), updated.

## Verification plan

- Reader and page tests: who counts, retraction reopens, which items offer the button and to whom, every route agrees.
- `tests/browser/backlog.mjs`: press Close with a real signed post, a failed send first, at 375 px.
- Smoke set. The full suite is left to the maintainer.

Starting revision and branch: `c87696d`, `feat/backlog_close_button`.
Planning commit: `85b1172`.

## Study history

- 2026-12-25T11:52Z intake: projection **0.1**, scope v1, R1, P2, single Claude rater; not pristine (code read before scoring).

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

- 2026-12-25T11:55Z closeout: retrospective **0.1**, scope unchanged. Maintainer fit and acceptance pending.

## Result

Implementation commit: the one that contains this section. Delivered as planned.

- `./v3 test --smoke BacklogClaimsTest BacklogPageTest InboxFeedTest FeedbackBacklogTest`: 580 run, 580 passed.
- `node tests/browser/backlog.mjs` in Chromium: passed. New: Close with the send failing first ("Not closed." and the button stays), then closing with a real signed post; retracting it opens the item again. 460 theme and width cases of the backlog pages still fit; they are drawn for a visitor, so Close itself was looked at only in Gloss at 375 px.
- Not run: the full suite, Firefox, an iPhone, production. The push notice filter gained the close line without a test of its own.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
