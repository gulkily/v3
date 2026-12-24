# Beside stack — one-shot

Cycle: `v3/beside_stack`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](beside_stack_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/beside_stack`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/beside_stack.md))
Extended estimates: enabled (one approach, no separate work units, so no unit estimates)

**Cycle estimate: 0.40** (retrospective 0.45)

Storage changes: none.

Status: technically complete on `feat/beside_stack`; not merged or deployed. Next action: maintainer review.

## Request and authorization

Original request, 2026-12-24 (maintainer, [thread-20261224063024-d096ea7b](https://zenmemes.com/threads/thread-20261224063024-d096ea7b)): "for the beside view, it would be very impressive (and helpful) if both of the panes are additive, so you just stack (at the bottom) links from column 1 to column 2, back and forth?"

In the Claude chat, 2026-12-24, the maintainer answered the open questions: lists go in the left column and items in the right, "generally speaking, and later we can think about navigation"; no cap for now if 50–100 pages work, otherwise at least 12; Back's behaviour was a first instinct he called risky. He asked "is there a one-shot mvp version?", was given the outcome below, was asked "Want me to build this MVP as a one-shot, `beside_stack`, and open a PR on v3?", and answered "yes, please".

That authorizes this outcome through to a pushed branch and an open PR. Not authorized: merging, deploying, posting on the site.

Feedback items: [PF-20261224-F12](../../feedback/items/PF-20261224-F12.txt), filed by the same day's triage (this branch first used F09, which triage gave to another request). [PF-20261212-F07](../../feedback/items/PF-20261212-F07.txt) (which links open in which pane) is partly answered by the list and item rule.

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
Planning commit: `318caeb70`.

## Study history

- 2026-12-24T09:07Z intake: projection **0.40**, scope v1, R1, P2, single Claude rater; not pristine (the code was read and a stacking trial run before scoring).
- 2026-12-24 execution entry, after the planning commit: 0.40 reaffirmed.
- 2026-12-24 closeout: retrospective **0.45**; visit history needed per-frame state. Scope v1 delivered. Maintainer fit and acceptance pending.

## Outcome

Implementation commit: the one that contains this section. Delivered as planned, items 1 to 7.

Decisions made while building:

- What counts as a list is a short list of addresses (`LISTS`). Everything else goes right, so a new kind of page stacks by default.
- A page's own next and previous pages load in place, in either column.
- Files the browser saves (downloads, `.ics`) are left to the browser; a frame for them would stay empty.
- The last page in the stack always has room to reach the top, so a new page lands in the same spot however short it is.
- A page left in the single pane from before the flag was turned on becomes the first of the stack.

Limitations: the Beside toggle is the only way to clear the whole stack at once. Two tabs share one saved stack; the last change wins, as with the single pane. A dialog on a very long stacked page is centred on the page, not on the visible part, though the browser scrolls to it when it takes focus; the post menu opens in place.

## Verification

- `node tests/browser/beside_stack.mjs` (new): passed in Chromium and Firefox. Covers items 1 to 7, a reply and the post menu in a stacked page, visit history, the page cache event (simulated), bad saved values, frame heights in every theme, the mode off, and the flag off.
- `open_beside.mjs`: passed in Chromium, and in Firefox after two fixes to the test itself. Both failures also happened on `main` (checked in a clean worktree): it measured the column before Firefox had the stylesheets, and it pressed Like on the old page while the pane was still loading the one with the new reply. With the fixes it passed 5 of 6 Firefox runs; the sixth was stopped at a 75-second limit. A run that hangs in Firefox with no error was seen once on the branch and once on `main`; its cause was not found.
- `visit_history.mjs`, `open_beside_offline.mjs`, `preferences.mjs`: passed in Chromium.
- `./v3 test --smoke FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest PreferencesPageTest OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest PresentationProfileMatrixTest`: 601 run, 601 passed.
- Before the work, 100 copies of a short zenmemes.com thread stacked in Chrome added about 370 MB and scrolled at 60 fps.
- Not verified: Safari, the stack offline, long threads with many images, production, the full suite (the maintainer runs it).

## Final review

Diff limited to the pane script and its style, visit history's per-frame state, the flag, one storage key, their tests, two timing fixes in `open_beside.mjs`, the concept and this cycle's documents.

*Claude (claude-opus-5-6), 2026-12-24*
