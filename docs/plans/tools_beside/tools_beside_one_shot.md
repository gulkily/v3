# Tools open beside — one-shot

Cycle: `v3/tools_beside`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](tools_beside_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/tools_beside`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/tools_beside.md))

**Cycle estimate: 0.04**

Storage changes: none.

Status: planned; next action: implementation.

## Request and authorization

Original request, 2026-12-24 (maintainer, Claude chat): "on the tools page, most of the things if not all of the things should definitely open in beside rather than same column. can we please quickfix this if possible? #meta. commit directly to main on v3 repo"

Authorized as a one-shot. The maintainer asked for commits directly on `main`, which overrides the feature branch and PR.

Feedback item: none matched (searched `docs/feedback/items/` for "beside" and "tools page").

## Outcome

With `FORUM_OPEN_BESIDE_ENABLED` on, a plain click on any link in the Tools page's content opens it in the pane when there is room, whether or not the reader turned the Beside mode on. No room, a phone, no JavaScript or the flag off: the link navigates as before.

Excluded: other pages; turning the mode itself on; narrowing the column to make room.

## Approach and risk

Reproduced first: with the mode on, Tools links already open beside; with it off, they replace the page. `templates/pages/tools.php` marks its section `data-open-beside-default`, and `take()` in `open_beside.js` accepts a link inside that mark with the mode off.

- Risk: a pane opened with the mode off is saved, then surprises the reader on another page when they later turn the mode on. The pane's address and scroll are saved only while the mode is on; turning it on with a pane open saves that pane.
- Risk: a tool does not fit the pane. All 22 destinations were opened in a 578px pane first: none scrolls sideways, Forte included, so there are no exceptions.

## Reuse

`open_beside.js` pane, `take()` and `room()`; the existing browser test. No new component, CSS or copy.

Concepts touched: [open beside](../../concepts/open_beside.md), corrected to describe the default.

## Verification plan

- `tests/browser/open_beside.mjs`: mode off, Tools launcher and status links open beside; nothing is saved; a narrow window navigates; other pages still navigate with the mode off.
- Smoke set plus tests that render Tools. The full suite is left to the maintainer.

Starting revision and branch: `ec2b0ce5` on `main`.

## Study history

- 2026-12-24T07:19Z intake: projection **0.04**, scope v1, R1, P2, single Claude rater; not pristine (code read before scoring).

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
