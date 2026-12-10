# Empty reply box no longer swallows the next click — one-shot

Cycle: `v3/reply_blur_drawer_click`; Mode: one-shot; Record/index: this file, [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/reply_blur_drawer_click.md)

Extended estimates: disabled (single small fix; no alternatives worth estimating)

**Cycle estimate: 0.05 (intake; scored after reading `public/assets/inline_reply_form.js` and the reported steps, so not fully prospective)**

Status: implemented and verified locally and against the live page; PR pending; next action: maintainer review, merge and deploy.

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
Planning commit: `79122d9`.

## Dated execution history

- 2026-12-10: cause identified from the code and the report; plan written and committed (`79122d9`).
- 2026-12-10: new test replays the report on unchanged code: the drawer summary moved 141px while the button was held (fixture) and the drawer did not open.
- 2026-12-10: implemented in `inline_reply_form.js`. Addition beyond the plan's wording, same outcome: at the end of the page the scroll position cannot be moved to compensate (the document is too short), so a spacer the size of the collapsed height stays after the composer until it scrolls out of view or the editor is focused again. Without it the drawer still opened but the page still jumped.
- 2026-12-10: pre-existing failures found on `main`: `inline_reply_link.mjs` (fixture rendered the Reply link from `thread_root_card.php`, which moved to `post_menu_items.php`; composer now needs `$themeFlags` and the autoloader) and `composers.mjs` (menu gained "Add location"). Both test fixtures fixed here. Also failing on `main`, unrelated to this change and not fixed here: `reply_compose_focus.mjs` (expects one `<summary>` in the inline composer; the composer now has Options, Tags and Event disclosures), `reply_continuation.mjs` and `reply_viewport_flow.mjs` (failed-reply card `[data-reply-operation]` / `[data-reply-state="failed"]` never appears). Proposed as a separate follow-up cycle for the stale reply-flow browser tests.

## Outcome

Delivered: after focusing an empty inline reply (or inline thread) composer, a pointer click elsewhere completes on the element that was pressed, then the composer collapses without moving that element. Keyboard focus changes collapse immediately as before; drafts keep the composer open as before. Limitation: the spacer leaves blank space under the collapsed composer at the end of the page until the reader scrolls up.

## Verification

- `node tests/browser/reply_blur_drawer_click.mjs`: fails on `main` (replay), passes on the branch at 390px and 1280px.
- `node tests/browser/inline_reply_link.mjs` (repaired), `composers.mjs` (repaired), `board_compose_focus.mjs`, `compose_layout_stability.mjs`: pass.
- Live replay: headless Chromium on https://zenmemes.com/threads/thread-20261210032359-cc30178d, logged out, 1280x800. As served: drawer not open, summary moved 273px. With the branch's `inline_reply_form.js` substituted: drawer open, 0px.
- `./v3 test` (smoke set): 507 run, 507 passed. Full suite not run.
- Not verified: iPhone Safari, Firefox, signed-in pages, themes other than the live default.

## Final review

Diff limited to `inline_reply_form.js`, three browser tests, this record, the index, the feedback item and the ledger. No CSS, template, dependency or storage change. `reply_viewport.js` (phone keyboard docking) left unchanged; its panel is a different element.

## Commit/merge/publication status

Planning commit `79122d9`; completion commit `24d470c`; pushed to `fix/reply_blur_drawer_click`; PR https://github.com/gulkily/v3/pull/617 open; thread reply reply-20261210033813-f7836f93 posted. Not merged or deployed.

## Attribution

Claude Opus 5.5 (claude-opus-5-5), 2026-12-10 UTC.
