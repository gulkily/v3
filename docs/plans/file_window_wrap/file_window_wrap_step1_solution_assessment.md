> **Feature plan:** [Step 1](./file_window_wrap_step1_solution_assessment.md) · [Step 2](./file_window_wrap_step2_feature_description.md) · [Step 3](./file_window_wrap_step3_development_plan.md) · [Step 4](./file_window_wrap_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/file_window_wrap`; host ledger [file_window_wrap.md](../effort_ledger/file_window_wrap.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.25

Intake: 0.30, recorded after a short look at `public/assets/file_windows.js` and its CSS (not a clean intake).

## Original Query

On an iPhone, the formatting of keys and signatures could be better because it wraps all weird. Let's do a full Railspike on this, please.

(Sent with three iPhone screenshots of post file windows: a public key, a post's source and a signature.)

## Understood Intent

On a post's details page, the Source, Signature and Public key links open small file windows. On an iPhone the window holds about 42 characters per line. OpenPGP armor lines are 64 characters, so each one breaks into a long piece and a short piece. The key and signature show as a jagged zigzag instead of a clean block. Header lines such as `Author-Identity-ID:` and `Image-v1:` wrap back to the left edge, so the value looks like a new line. The goal is that keys, signatures and post headers read cleanly at phone width.

## Revised Direction

Ilya asked to combine Options C and D: "let us please combine option c with option d. (switch to d when focused?)". That combination is Option E below and is now the recommendation.

## Problem Statement

The file window wraps 64-character armor lines and long header values at about 42 characters, which turns keys and signatures into a ragged zigzag on a phone.

## Concepts touched

- Post file windows (`file_windows.js`, `.file-window` in `site.css`): changed in every option.
- Copy link: used unchanged; it must still copy the file's exact text in every option.
- Raw link and `/source/` plain-text pages: used unchanged.

## Option A — Fill the width, keep Copy exact

**Estimate: 0.30**

Driver: the display change plus a Copy change and a phone-width browser test. Uncertainty: theme fonts with odd character widths.

The window shows armor bodies as one continuous run of characters that wraps edge to edge. A key becomes an even rectangle at any width. The BEGIN, END and checksum lines stay on their own lines. Header lines get a hanging indent, so a wrapped value sits under its own label. Copy copies the file as fetched, not the shown text.

- Pro: clean at every width, including landscape and desktop.
- Pro: no fixed line length to pick or measure.
- Con: hand-selected text loses the original line breaks (Copy and Raw keep them).
- Con: Copy must keep its own copy of the text.

## Option B — Reflow to even lines that fit

**Estimate: 0.35**

Driver: measuring the window's character width and redrawing on resize. Uncertainty: theme fonts and rotation.

The window measures how many characters fit and re-breaks armor bodies at that length, for example 40. Every line ends at a real line break, so the block looks like normal armor, only narrower. Header lines get the same hanging indent as Option A.

- Pro: hand-selected text still has line breaks.
- Con: needs a measurement and a redraw on resize or rotation.
- Con: more script than Option A for the same look.

## Option C — Shrink armor to fit 64 characters

**Estimate: 0.15**

Driver: one sizing rule. Uncertainty: legibility on an iPhone SE.

Armored files get a smaller font, sized so one 64-character line fits the window. The shape matches the real file exactly.

- Pro: smallest change; text is untouched.
- Con: about 8.5 px on an iPhone SE, hard to read.
- Con: header lines still wrap to the left edge.

## Option D — No wrapping, scroll sideways

**Estimate: 0.15**

Driver: a style switch for armored files. Uncertainty: none of note.

Armored files keep their 64-character lines and the window scrolls sideways.

- Pro: exact shape at a readable size.
- Con: most of each line is hidden on a phone; sideways scrolling inside a small window is awkward.

## Option E — Shrink to fit, readable size when focused (C + D)

**Estimate: 0.25**

Driver: two display states, the switch between them, and a browser test of both at 390 px. Uncertainty: how reliably a tap focuses the text on iPhone Safari.

An armored file first shows shrunk, as in Option C, so each 64-character line fits and the whole key reads as its true shape. When the text area gets focus, it switches to Option D: the normal font size with no wrapping, scrolling sideways. Leaving the text area returns it to the shrunk view. The text area can already take focus, so a tap or Tab reaches it. The text itself never changes, so Copy, Raw and hand selection stay exact.

- Pro: the overview shows the real armor shape; a tap gives readable text.
- Pro: no rewrapping, so nothing about the file is ever misrepresented.
- Con: the shrunk view is about 8.5 px on an iPhone SE, so it is a shape preview, not reading text.
- Con: a tap that also scrolls or selects may feel jumpy; Step 2 must test this on the phone.
- Con: header values in the post source window still wrap to the left edge, since that file is not armored.

*— Claude · 2026-12-11 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Recommendation

Option E, as Ilya chose. It keeps the file's text exactly as stored and gives both an overview and a readable view. It is one vertical slice: one script change, a few style rules and one browser test at 390 px.

Two questions for Step 2:

- Should the post source window get the same treatment? Its lines are prose of any length, so shrinking to fit does not apply. A hanging indent for header lines could be a small add-on, or left out.
- If tap-to-focus proves unreliable on iPhone, is a small "Fit / Full" toggle next to Copy an acceptable fallback?

Long file paths on the details page itself also break mid-word; that table is out of scope here and can be a follow-up.

*Original recommendation (Option A) superseded by the revised direction above.*

## Enhancement Requests

None yet.

*— Claude · 2026-12-11 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
*— Revised by Claude · 2026-12-11 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
