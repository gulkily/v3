# Choosing a name keeps the quick composer open — one-shot

Cycle: `v3/choose_name_keep_focus`; Mode: one-shot with approval (plan first, build after the maintainer approves); Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/choose_name_keep_focus`, standing enrollment under protocol P2, reference R1
Extended estimates: enabled (cycle estimate only)

**Cycle estimate: 0.10**

Status: plan revised 2026-12-19 after the maintainer's screen recording (three issues); awaiting approval. Nothing built.

Follows: [choose_name_inline](../choose_name_inline/choose_name_inline_step4_implementation_summary.md) (PR #706, merged).

## Request

The maintainer, 2026-12-19, trying #706: "if I am using a compose form on the feed page, the one that expands, once I choose a name, the form loses focus and collapses. That is if the text area is empty. So it needs to focus the text area after I'm done choosing the name, I guess? What do you think? Let's make a plan, but confirm it before implementing it."

Then a 66 s screen recording (iPhone, Brave, Gloss Dark, board quick composer), "there seem to be 2 or 3 separate issues here".

Feedback item: none matched (searched "choose a name", "collapses", "focus").

## Diagnosis

The board's quick composer (and the inline reply box) stays open only while focus is inside it or its body has text (`public/assets/inline_reply_form.js` `sync()`, and the `:not(:focus-within)` rules in `public/assets/compose.css`, which hide every form child but the body). From the recording:

1. **Collapse after the field closes** (0:17–0:24, and the original report). `compose_choose_name.js` removes the Name field, which held focus, so focus falls to the page and an empty composer collapses. Saved name, empty Save and Escape all do this.
2. **Collapse while the field is open** (0:52–1:00). The keyboard went away with "ilyag" typed (Go or the ✓ above the keyboard; the recording doesn't show which). Focus left the field, the empty composer collapsed and hid the field with the typed name; each tap on the body brought it back, and Save was reached on the third try. `sync()` doesn't know the field is open.
3. **"Posting as ilyag" on a collapsed composer** (0:24–0:30). The rule that keeps the confirmed line visible for a named browser (`:root[data-viewer-named] .compose-guest-note.compose-guest-note--named`) outranks the collapse rule, so the line shows under a folded composer, where the guest line never does.

Seen in the recording, outside this cycle: the first save showed "Saving…" for about 5 s (0:11–0:16; a new key is made and published first), and a Board tap at 0:42 took about 3 s to leave New post.

## Outcome and work type

Application change:

- **Focus returns to the body** when the Name field closes for any reason (saved, empty Save, Escape), cursor at the end of any draft, without scrolling (`preventScroll`). The composer stays open.
- **An open Name field keeps the composer open**, as an attached image already does: `sync()` treats an open field as engaged, so the keyboard going away doesn't fold the composer or hide a half-typed name.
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
  - after saving, blurring the body folds the composer and hides "Posting as <name>"; focusing it shows the line again;
  - the same first check for a thread's inline reply box; New post page body focused after saving.
- Smoke set. Full suite not run.
- Device: the maintainer on his iPhone after deploy (keyboard behaviour).

## Decisions and changes

- 2026-12-19: plan written; awaiting approval.
- 2026-12-19: revised after the maintainer's screen recording: added issues 2 and 3; estimate 0.06 → 0.10 (scope change). Slow first save and slow Board tap noted, out of scope.
