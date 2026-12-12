> **Feature plan:** [Step 1](./file_window_wrap_step1_solution_assessment.md) · [Step 2](./file_window_wrap_step2_feature_description.md) · [Step 3](./file_window_wrap_step3_development_plan.md) · [Step 4](./file_window_wrap_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/file_window_wrap`; host ledger [file_window_wrap.md](../effort_ledger/file_window_wrap.md). Standing P2 enrollment.

Extended estimates: enabled.

Cycle estimate: 0.25

# Step 2: Feature Description — keys and signatures in file windows on a phone

Approved direction: Step 1 Option E (commit `9733da692`). An armored file opens shrunk so its lines fit. Focusing the text switches it to full size with sideways scrolling.

## Problem

On an iPhone, a post's file window fits about 42 characters per line. The site's armor lines are 60 characters (GnuPG writes 64), so public keys and signatures wrap into a ragged zigzag.

## Concepts touched

- Post file windows (`public/assets/file_windows.js`, `.file-window` rules in `public/assets/site.css`): changed. No concept entry exists; none proposed for one display rule.
- Copy link in file windows: used unchanged.
- Raw link and `/source/` plain-text pages: used unchanged.

## User stories

- As a reader on a phone, I want a key or signature to keep its real line shape so that it looks like armor, not a zigzag.
- As a reader on a phone, I want to tap the text and read it at normal size so that I can check characters without zooming the page.
- As anyone copying a key, I want Copy and hand selection to give the exact file so that the copy still imports and verifies.

## Core requirements

- A file window whose text is OpenPGP armor (begins with `-----BEGIN PGP`) shows every line unwrapped.
- When the window is too narrow for the longest line, the text shrinks just enough to fit it. The text never grows past its usual size, so wide screens look as they do today.
- When the text area has focus, it shows at the usual size, unwrapped, and scrolls sideways. When focus leaves, it shrinks again.
- The shown text is exactly the fetched file. Copy, Raw and hand selection are unchanged.
- Windows that hold other files, such as a post's source, look as they do today.

## Delivery scope

- Work type: application change.
- Files: `public/assets/file_windows.js`, the `.file-window` rules in `public/assets/site.css`, and a browser test under `tests/browser/`.
- No server, template, theme-file or storage changes.

Storage changes: none.

## Completion boundary

- Normal entry: on a post's details page, tap the Signature or Public key link.
- End-to-end outcome: the window shows the armor as an even block, and a tap on it gives full-size text that scrolls sideways.
- Recovery: if the shrunk text is too small to read, a tap brings back full size; Raw still opens the plain file.
- Release: Ilya merges and deploys, then opens a signature and a key on zenmemes.com on his iPhone.

## Known environment

Ilya reported this on his iPhone at 375 px wide, in an iOS browser (all use WebKit). His ordinary entry is tapping Signature or Public key on a post's details page. Success means each armor line sits on one line in the window, and a tap on the text gives readable full-size lines. He verifies by opening the same post as in the screenshots. A Chromium test at 390 px is supporting evidence only; the iPhone check is the acceptance evidence.

## Risks

- **A tap may not focus the text on iPhone WebKit.** Then the full-size view is unreachable by touch. Earliest validation: Step 3 checks how WebKit treats a tap on a focusable block. Mitigation: a small "Fit / Full" link next to Copy, if Ilya allows it (see Open questions).
- **The shrunk text is too small to be useful.** About 8.5 px on a 375 px screen. Mitigation: it is a shape preview by design, and the tap gives full size.
- **Theme fonts have different character widths.** A fixed size could overflow in one theme. Mitigation: size from the measured width of the text in its own font, not a constant; test in Gloss and one pixel-font theme.
- **The tap that focuses also scrolls or selects.** The view could jump. Mitigation: keep the scroll position of the window when switching; check on the phone.

## Shared component inventory

- `public/assets/file_windows.js`: the only code that builds file windows, used by `templates/pages/post.php` and `templates/partials/post_records.php`. Extend it; no new component.
- `.file-window__text` in `public/assets/site.css`: the one rule set for the window's text. No theme file overrides it. Extend it with an armor state and a focused state.
- `tests/browser/file_window_copy.mjs` and `tests/browser/ochre_file_window.mjs`: existing browser tests at 390 px and desktop. Reuse their fixture setup for the new test; both must still pass.
- The text area already has `tabindex="0"`, so it can take focus with no new control.

## Simple user flow

1. Ilya opens a post's details page on his iPhone.
2. He taps Signature. The window opens with the signature as an even block of small lines.
3. He taps the text. It switches to full size and he scrolls sideways along a line.
4. He taps outside the text. It shrinks back to the block.
5. He taps Copy and pastes the exact signature elsewhere.

## Success criteria

- At 375 px and 390 px, every armor line in a key and a signature sits on one line in the window.
- At 1280 px, a key window looks as it does today.
- With focus, the text shows at the usual size and scrolls sideways; without it, it fits again.
- Copy gives text byte-identical to the Raw file.
- The post source window is unchanged.
- Both existing file window browser tests pass.

## Open questions

- **Post source window:** left unchanged by default. Its header values (`Author-Identity-ID:`, `Image-v1:`) still wrap to the left edge. Say so if you want a hanging indent added here.
- **Fallback toggle:** if a tap can't focus the text on iPhone, may Step 3 add a small "Fit / Full" link next to Copy? Default: yes, only in that case.

## Enhancement Requests

None yet.

*— Claude · 2026-12-11 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
