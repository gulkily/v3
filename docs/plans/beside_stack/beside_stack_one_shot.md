# Beside stack — one-shot

Cycle: `v3/beside_stack`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](beside_stack_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/beside_stack`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/beside_stack.md))
Extended estimates: enabled (one approach, no separate work units, so no unit estimates)

**Cycle estimate: 0.40**

Storage changes: none.

Status: planned; next permitted action: implement after the planning commit.

## Request and authorization

Original request, 2026-12-24 (maintainer, [thread-20261224063024-d096ea7b](https://zenmemes.com/threads/thread-20261224063024-d096ea7b)): "for the beside view, it would be very impressive (and helpful) if both of the panes are additive, so you just stack (at the bottom) links from column 1 to column 2, back and forth?"

In the Claude chat, 2026-12-24, the maintainer answered the open questions: lists go in the left column and items in the right, "generally speaking, and later we can think about navigation"; no cap for now if 50–100 pages work, otherwise at least 12; Back's behaviour was a first instinct he called risky. He asked "is there a one-shot mvp version?", was given the outcome below, was asked "Want me to build this MVP as a one-shot, `beside_stack`, and open a PR on v3?", and answered "yes, please".

That authorizes this outcome through to a pushed branch and an open PR. Not authorized: merging, deploying, posting on the site.

Feedback items: [PF-20261224-F09](../../feedback/items/PF-20261224-F09.txt), created for this request. [PF-20261212-F07](../../feedback/items/PF-20261212-F07.txt) (which links open in which pane) is partly answered by the list and item rule.

## Outcome

With a new flag, `FORUM_BESIDE_STACK_ENABLED` (off by default, needs Open beside), and a reader's Beside mode on:

1. A page that is not a list opens at the bottom of the right column, below the pages already there, and scrolls into view. This holds for links in the left column and in any stacked page, wherever in the stack the link was.
2. A page already in the stack is scrolled to, not opened twice.
3. A list (board, Recent, tags, search, Users, Gallery, Calendar and similar) opens on the left as a normal page load. The stack comes back on the new page.
4. The right column scrolls by itself. Threads, posts and profiles show at full height, so there is one scrollbar; other pages are as tall as the column.
5. Every stacked page has its own bar with Open alone and Close. Close removes that page only. Open alone makes it the left page and keeps the others.
6. Opening a page in the stack adds no Back step.
7. A restored stack loads only the pages near the visible part, and the rest as the reader scrolls to them.

With the flag off, or the mode off (the Tools page's links), Open beside works as it does today.

Excluded, left for a full cycle: stacking on the left, Back scrolling through the stack, a cap, folding pages, reordering, a list of what is open.

## Approach and risks

`open_beside.js` keeps one set of variables for one pane. They become one object per page, held in a list. Without the flag the list never holds more than one, and that page is handled as before.

- Risk: a page sized to its content never shrinks, or grows forever, because the page itself has `min-height: 100vh`. Checked in every theme.
- Risk: visit history keeps one "current visit" for the pane. Several pages loading together would mix up their visits. Each stacked frame gets its own.
- Risk: the page cache can bring back an older page with an older stack, and the next save would drop pages opened since. The stack is compared with the saved one when a page returns from the cache.
- Risk: a dialog or menu inside a tall frame opens out of sight. Checked with the post menu.
- A list inside the stack is not possible by a click, but a form (a search box) can still load one in its own frame. Accepted.

## Reuse

- `public/assets/open_beside.js`, `open-beside.css`: extended. A second script would repeat the bar, the title watching, the failure note and the link rules.
- `public/assets/visit_history.js`: per-frame current visit.
- `templates/layout.php`: the flag as an attribute on `<html>`; the framed-page mark is used unchanged.
- `BrowserRuntimeProfile`: one storage key. `preferences.js`: Reset all removes it.

Concepts touched: [open beside](../../concepts/open_beside.md) (extended).

## Verification and recovery plan

- New `tests/browser/beside_stack.mjs` covering 1 to 7, both settings of the flag, a restore, the page cache, and frame heights in every theme.
- Unchanged behaviour: `open_beside.mjs`, `open_beside_offline.mjs`, `visit_history.mjs`, `preferences.mjs`.
- Chromium, and Firefox if one can be installed (the maintainer's main browser).
- Smoke set plus the feature flag, Preferences and service worker tests. The full suite is left to the maintainer.
- Recovery: the flag turns the stack off; the reader's Beside toggle clears it.

Starting revision and branch: `8f66035a2` on `main`; branch `feat/beside_stack`.
Planning commit: pending.

## Study history

- 2026-12-24T09:10Z intake: projection **0.40**, scope v1, R1, P2, single Claude rater; not pristine (the code was read and a stacking trial run before scoring).
