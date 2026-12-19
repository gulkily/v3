# Choosing a name keeps the quick composer open — one-shot

Cycle: `v3/choose_name_keep_focus`; Mode: one-shot with approval (plan first, build after the maintainer approves); Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/choose_name_keep_focus`, standing enrollment under protocol P2, reference R1
Extended estimates: enabled (cycle estimate only)

**Cycle estimate: 0.06**

Status: plan written 2026-12-19; awaiting the maintainer's approval. Nothing built.

Follows: [choose_name_inline](../choose_name_inline/choose_name_inline_step4_implementation_summary.md) (PR #706, merged).

## Request

The maintainer, 2026-12-19, trying #706: "if I am using a compose form on the feed page, the one that expands, once I choose a name, the form loses focus and collapses. That is if the text area is empty. So it needs to focus the text area after I'm done choosing the name, I guess? What do you think? Let's make a plan, but confirm it before implementing it."

Feedback item: none matched (searched "choose a name", "collapses", "focus").

## Diagnosis

The board's quick composer (and the inline reply box) stays open only while focus is inside it or its body has text (`public/assets/inline_reply_form.js` `sync()`, and the `:not(:focus-within)` rules in `public/assets/compose.css`). `compose_choose_name.js` removes the Name field when it closes, and that field held focus, so focus falls to the page and an empty composer collapses. Every way of closing the field does this: a saved name, an empty Save and Escape.

## Outcome and work type

Application change:

- When the Name field closes for any reason (saved, empty Save, Escape), focus moves to that composer's body, with the cursor at the end of any draft, without scrolling the page (`preventScroll`). The composer stays open and the person can keep typing.
- Same for every composer that has the field: board quick composer, inline reply box, New post page, and opening from the image or audio note.

Storage changes: none.

## Reuse decisions

`close()` and `showNamed()` in `public/assets/compose_choose_name.js` gain the focus step; `inline_reply_form.js` and `compose.css` stay as they are (focus-within already keeps the form open, so no new expanded state is needed).

## Risks

- **iPhone keyboard after an asynchronous save.** iOS may not raise the keyboard for focus given after the save finishes (outside the tap). Impact: the form stays open but the keyboard may need one more tap. Mitigation: none needed for the reported bug (the collapse is what hurts); recorded for the maintainer's device check.
- **Page jump.** Focusing the body could scroll. Mitigation: `preventScroll`, and the body is already just above the field.

## Verification plan

- `tests/browser/compose_choose_name.mjs`: on the board (`/threads/`) with an empty body: after a saved name, after an empty Save and after Escape, the body has focus and the composer's `data-inline-thread-expanded` is `1`; the same for a thread's inline reply box after a saved name; New post page body focused after saving.
- Smoke set. Full suite not run.
- Device: the maintainer on his iPhone after deploy (keyboard behaviour).

## Decisions and changes

- 2026-12-19: plan written; awaiting approval.
