# Empty reply box no longer swallows the next click — one-shot

Cycle: `v3/reply_blur_drawer_click`; Mode: one-shot; Record/index: this file, [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/reply_blur_drawer_click.md)

Extended estimates: disabled (single small fix; no alternatives worth estimating)

**Cycle estimate: 0.05 (intake; scored after reading `public/assets/inline_reply_form.js` and the reported steps, so not fully prospective)**

Status: planned; next permitted action: implementation on `fix/reply_blur_drawer_click`.

## Original request

Thread https://zenmemes.com/threads/thread-20261210032359-cc30178d (ilyag, 2026-12-10T03:23Z, tagged #meta): on a thread page tall enough to scroll, with at least one activity drawer item, click into the empty reply textarea so it expands, then click the activity drawer expando. Expected: the drawer opens and the page doesn't jump. Actual: the page jumps because the reply form is at the bottom, and the drawer doesn't open because the click misses it. Suggested workarounds (more content below the form, pre-filled text, avoiding the click) and "more intelligent solutions welcome".

Feedback item: none matched (searched `docs/feedback/items/` for the thread ID, "activity drawer", "page jumps", reply textarea). New item PF-20261210-B01 is created in the completion commit.

## Authorization

2026-12-09 (ET), in chat, the maintainer: "can you please show me what you would do with this post if you came across it in a daily sweep? ... give yourself repo, push, and pr permissions just in case you need them." Read with `docs/agents/thread_to_pr.md`: a one-shot fix carried to an open PR and a reply in the thread. Excluded: merge, deployment, changing the drawer itself or the reply form layout.

## Outcome and work type

Application change (one browser script plus a browser test). After focusing the empty inline reply box, a click anywhere else on the page lands where the pointer was pressed: the drawer opens on the first click, and the clicked control stays where it was on screen when the reply box collapses.

Storage changes: none.

## Approach and risks

Cause: `inline_reply_form.js` re-checks the composer on `focusout` via `setTimeout(sync, 0)`. Focus leaves on pointer *down*, so the box collapses (from the expanded editor to the 4.75rem resting height) while the button is still held. With the form at the bottom of a page scrolled to the end, the document gets shorter, the browser clamps the scroll position, the content moves down under the pointer, and the pointer is released over a different element, so no `click` reaches the drawer's `<summary>`.

Options considered:

- A. The thread's workarounds (content below the form, pre-filled text, user avoids the click): change the page or put the cost on the user. Rejected.
- B. Never collapse an empty composer after it was focused: changes a deliberate resting state on every page. Rejected.
- C. (chosen) Hold the collapse while a pointer is pressed, and apply it after the click completes. Then keep the pressed element at the same viewport position by scrolling by the distance it moved. Keyboard focus changes are unaffected (no pointer held). Touch is unaffected in practice (focus moves after the touch ends), but goes through the same path if a pointer is still held.

Risks: a pointer press that never releases inside the page (drag out of the window) must not leave the box expanded forever: `pointercancel`, window `blur` and the next `focusin` also release the hold. Scroll compensation only runs when the composer actually collapsed and the anchor is still connected.

## Reuse decisions

- Extend `public/assets/inline_reply_form.js` (`bindInlineComposer`) in place; it owns the expanded state for both the inline thread and inline reply composers, so both get the fix.
- No CSS change: `compose.css` collapse rules key off `data-inline-*-expanded="0"` plus `:not(:focus-within)`, and the dataset is what gets deferred.
- `reply_viewport.js` (phone keyboard docking) already defers on `pointerdown`/`pointerup` for its own panel and is left alone.
- Test follows `tests/browser/inline_reply_link.mjs` (PHP-rendered `reply_form.php` fixture, Playwright Chromium).

## Completion conditions

On a fixture page with a `<details>` drawer above a bottom reply composer, scrolled to the end, at phone and desktop widths: focus the empty textarea, click the drawer summary with a real mouse press/release; the drawer is open after one click, the composer has collapsed, and the summary's viewport position moved by at most a pixel or two. Existing inline reply behaviour (`inline_reply_link.mjs`) still passes.

Concepts touched: none.

## Verification and recovery plan

- New browser test `tests/browser/reply_blur_drawer_click.mjs`; fails on `main` (replays the report), passes on the branch.
- Rerun `tests/browser/inline_reply_link.mjs` and `tests/browser/composers.mjs` if runnable here; smoke set via `./v3 test`.
- Not checkable here: real iPhone Safari, production thread pages with all themes. Recovery: revert the single script change.

Starting revision and branch: `4da8ad7` on `main`; branch `fix/reply_blur_drawer_click`.
Planning commit: pending.

## Dated execution history

- 2026-12-10: cause identified from the code and the report; plan written.

## Outcome

Pending.

## Verification

Pending.

## Final review

Pending.

## Commit/merge/publication status

Planning commit pending; not pushed.

## Attribution

Claude Opus 5.5 (claude-opus-5-5), 2026-12-10 UTC.
