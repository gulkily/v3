# Choosing a name keeps the quick composer open — one-shot

Cycle: `v3/choose_name_keep_focus`; Mode: one-shot with approval (plan first, build after the maintainer approves); Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/choose_name_keep_focus`, standing enrollment under protocol P2, reference R1
Extended estimates: enabled (cycle estimate only)

**Cycle estimate: 0.10**

Status: approved 2026-12-19 18:17 ET ("approved, go ahead"); implemented on `fix/choose-name-keep-focus`; PR open, not merged or deployed. Next action: after deploy, on the iPhone: board quick composer with an empty body, Choose a name, type, tap Save once.

Follows: [choose_name_inline](../choose_name_inline/choose_name_inline_step4_implementation_summary.md) (PR #706, merged).

## Request

The maintainer, 2026-12-19, trying #706: "if I am using a compose form on the feed page, the one that expands, once I choose a name, the form loses focus and collapses. That is if the text area is empty. So it needs to focus the text area after I'm done choosing the name, I guess? What do you think? Let's make a plan, but confirm it before implementing it."

Then a 66 s screen recording (iPhone, Brave, Gloss Dark, board quick composer), "there seem to be 2 or 3 separate issues here".

Feedback item: none matched (searched "choose a name", "collapses", "focus").

## Diagnosis

The board's quick composer (and the inline reply box) stays open only while focus is inside it or its body has text (`public/assets/inline_reply_form.js` `sync()`, and the `:not(:focus-within)` rules in `public/assets/compose.css`, which hide every form child but the body). From the recording:

1. **Collapse after the field closes** (0:17–0:24, and the original report). `compose_choose_name.js` removes the Name field, which held focus, so focus falls to the page and an empty composer collapses. Saved name, empty Save and Escape all do this.
2. **Collapse while the field is open, which also swallows the Save tap** (0:52–1:00). The maintainer: "when I type in my name and I click save, the form actually closes because the focus is lost and the save button is not clicked or registered as a click." iOS doesn't focus a button on tap, so touching Save takes focus out of the composer; `inline_reply_form.js` re-syncs right away for a press inside the composer, the empty composer collapses and Save moves before the tap ends, so the click lands elsewhere and the field (with the typed name) is hidden. Each tap on the body brought it back; Save registered on the third try. The keyboard going away does the same. `sync()` doesn't know the field is open.
3. **"Posting as ilyag" on a collapsed composer** (0:24–0:30). The rule that keeps the confirmed line visible for a named browser (`:root[data-viewer-named] .compose-guest-note.compose-guest-note--named`) outranks the collapse rule, so the line shows under a folded composer, where the guest line never does.

Seen in the recording, outside this cycle: the first save showed "Saving…" for about 5 s (0:11–0:16; a new key is made and published first), and a Board tap at 0:42 took about 3 s to leave New post.

## Outcome and work type

Application change:

- **Focus returns to the body** when the Name field closes for any reason (saved, empty Save, Escape), cursor at the end of any draft, without scrolling (`preventScroll`). The composer stays open.
- **An open Name field keeps the composer open**, as an attached image already does: `sync()` treats an open field as engaged, so tapping Save (which takes focus away on iOS) or the keyboard going away doesn't fold the composer, move Save or hide a half-typed name.
- **The confirmed line folds with the composer**: after saving, the line gets its own class instead of overriding the guest-line rule, so the collapse rule hides it like the other form rows; it shows whenever the composer is open.
- Same for every composer with the field: board quick composer, inline reply box, New post page, and opening from the image or audio note.

Storage changes: none.

## Reuse decisions

`close()` and `showNamed()` in `public/assets/compose_choose_name.js` gain the focus step and the confirmed line's own class; `inline_reply_form.js` `sync()` gains one condition (an open `[data-compose-choose-name]` in the composer), next to its existing attached-image check; the MutationObserver it already has sees the guest line's `hidden` change when the field opens and closes. `site.css` drops the override rule. No new expanded state.

## Risks

- **iPhone keyboard after an asynchronous save.** iOS may not raise the keyboard for focus given after the save finishes (outside the tap). Impact: the form stays open but the keyboard may need one more tap. Mitigation: none needed for the reported bug (the collapse is what hurts); recorded for the maintainer's device check.
- **Page jump.** Focusing the body could scroll. Mitigation: `preventScroll`, and the body is already just above the field.

## Verification plan

- `tests/browser/compose_choose_name.mjs`, on the board (`/threads/`) with an empty body:
  - after a saved name, an empty Save and Escape, the body has focus and `data-inline-thread-expanded` is `1`;
  - with the field open and a name typed, blurring it (as the keyboard going away does) leaves the composer expanded and the field visible with the name;
  - the iOS Save tap: with an empty body, blur the field on pointerdown on Save (as iOS does), then release on Save: the save starts and Save didn't move between press and release;
  - after saving, blurring the body folds the composer and hides "Posting as <name>"; focusing it shows the line again;
  - the same first check for a thread's inline reply box; New post page body focused after saving.
- Smoke set. Full suite not run.
- Device: the maintainer on his iPhone after deploy (keyboard behaviour).

## Decisions and changes

- 2026-12-19: plan written; awaiting approval.
- 2026-12-19: revised after the maintainer's screen recording: added issues 2 and 3; estimate 0.06 → 0.10 (scope change). Slow first save and slow Board tap noted, out of scope.
- 2026-12-19: the maintainer confirmed the Save tap itself is lost (focus leaves, the form closes, the click doesn't register); folded into issue 2 (same cause and fix) with its own test. Estimate unchanged.
- 2026-12-19 18:17 ET: the maintainer: "approved, go ahead".

## Implementation

- `public/assets/compose_choose_name.js`: `close()` ends with `focusBody()` (focus with `preventScroll`, cursor at the end), so a saved name, an empty Save and Escape all return to the body. `showNamed()` swaps the line's class to `compose-named-note` instead of adding a modifier; `noteOf()` finds either class.
- `public/assets/inline_reply_form.js`: `sync()` counts an open `[data-compose-choose-name]` like an attached image, so the quick composer and reply box stay open while the field is open (focus leaving on a Save tap or the keyboard going away no longer folds them).
- `public/assets/site.css`: the override rule (`:root[data-viewer-named] .compose-guest-note.compose-guest-note--named`) is gone; `.compose-named-note` gets the guest line's margin and no display rule, so the collapse rule folds it.

## Verification

- `tests/browser/compose_choose_name.mjs` (new cases): board quick composer with an empty body: Escape and empty Save leave the body focused and `data-inline-thread-expanded="1"`; with "kept-name" typed, blurring the field keeps the composer open and the name shown; the iOS Save tap (mousedown that blurs and doesn't focus the button, then release) keeps Save visible and in place and saves; after saving the body is focused and open; blurring the empty body folds the composer and hides "Posting as kept-name", focusing shows it; a thread's inline reply box: Escape leaves its body focused and open; New post body focused after saving. PASS.
- Reproduction check: with `inline_reply_form.js` from main, the test fails at "an open field keeps the composer open", and with that check skipped, Save disappears during the press (now asserted as "Save still shown during the press"). With the fix both pass.
- Also passing: `guest_name_visibility.mjs`, `inline_reply_link.mjs`, `composers.mjs`; `./v3 test` smoke set 526/526. Full suite not run.
- Not verified: iOS itself (Chromium simulates the tap); whether iOS raises the keyboard after focus is given once an asynchronous save finishes.

**Retrospective cycle assessment: 0.10** (scope as revised). Maintainer comfortable-fit judgment: pending.
