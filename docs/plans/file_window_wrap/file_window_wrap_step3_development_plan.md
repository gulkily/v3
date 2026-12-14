> **Feature plan:** [Step 1](./file_window_wrap_step1_solution_assessment.md) · [Step 2](./file_window_wrap_step2_feature_description.md) · [Step 3](./file_window_wrap_step3_development_plan.md) · [Step 4](./file_window_wrap_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/file_window_wrap`; host ledger [file_window_wrap.md](../effort_ledger/file_window_wrap.md). Standing P2 enrollment.

Extended estimates: enabled.

Cycle estimate: 0.25

# Step 3: Development Plan — keys and signatures in file windows on a phone

Approved: Step 1 Option E (`9733da692`), Step 2 (`ed178dda0`). Branch `feat/file-window-wrap`. Mockup: the "File window on a phone" design canvas.

Storage changes: none.

## Concepts touched

- Post file windows (`public/assets/file_windows.js`, `.file-window` rules in `public/assets/site.css`): changed. No concept entry exists; none added for one display rule.
- Copy link and Raw link: used unchanged.

## Completion Contract

- Normal entry: on a post's details page, tap Signature or Public key.
- End-to-end outcome: the window shows every armor line on one line, shrunk only as far as needed. Focusing the text shows it at the usual size, unwrapped, scrolling sideways. Leaving it shrinks it again.
- Recovery: a tap on the text gives full size when the shrunk text is too small; Raw still opens the plain file.
- Exactness: the shown text, Copy and hand selection all match the file byte for byte.
- Unchanged: windows for other files, such as a post's source, and every window on a wide screen.
- Deployment and acceptance: Ilya merges, deploys with Deploy now, and opens the screenshot post's signature and key on his iPhone. Until then, iPhone acceptance stays pending.
- Release: Ilya's iPhone check passes.

## Key Risks

- **High risk:** a tap may not focus the text in iPhone WebKit, which would make full size unreachable by touch. This environment has no WebKit, so only Ilya's phone can test it. Early validation: Stage 2 makes focus reachable by click and by Tab, and the PR asks Ilya to try the tap first. Mitigation: the approved fallback, a small "Fit / Full" link next to Copy, added as a follow-up commit if the tap fails.
- Theme fonts differ in character width. A fixed size could overflow in one theme. Mitigation: size from the measured width of the text in its own font; test in Gloss and Word97 (pixel font).
- The window size changes (rotation, desktop resize). Mitigation: measure again when the window is resized.
- The switch to full size could make the window jump. Mitigation: keep the window's position; call the existing `keepInView` after each switch.

## Stage 1

**Estimate: 0.10**

- Goal: an armored file opens unwrapped and shrunk just enough to fit.
- Dependencies: none.
- Expected changes: in `file_windows.js`, after the text loads, mark the text as armor when it begins with `-----BEGIN PGP`. Measure its widest line at the usual size and set a fit size, never larger than the usual size. Measure again on window resize. In `site.css`, an armor rule that turns off wrapping and uses the fit size.
- Verification approach: a new browser test, `tests/browser/file_window_armor.mjs`, built on the setup of `file_window_copy.mjs`. At 390 px, each signature and key line stays on one line, with no sideways overflow. At 1280 px, the font size equals today's. A post source window keeps today's wrapping. Copy gives text identical to the fixture. Run `file_window_copy.mjs`, `ochre_file_window.mjs` and the smoke set.
- Estimate details: driver: measuring text width reliably across fonts. Uncertainty: low.
- Risks or open questions:
  - Impact: a wrong measurement clips line ends.
  - Early warning / validation: the test checks that no line overflows in two themes.
  - Mitigation: measure the rendered text, not a guess from the character count.
- Canonical components/API contracts touched: extend `file_windows.js` (the only file window builder) and `.file-window__text`; no new component.

## Stage 2

**Estimate: 0.08**

- Goal: focusing the text shows it at full size, scrolling sideways; leaving it shrinks it back.
- Dependencies: Stage 1.
- Expected changes: in `site.css`, a focused armor state at the usual size with sideways scrolling. The text area already has `tabindex="0"`, so no script is needed for focus itself. After each switch, keep the window in view with `keepInView`.
- Verification approach: extend the new test. Clicking the text and pressing Tab both give the usual font size and sideways scrolling. Clicking elsewhere returns the fit size. Hand selection after focus still copies the exact text. Rerun Stage 1's checks.
- Estimate details: driver: focus behavior in a non-modal dialog. Uncertainty: iPhone WebKit, untestable here.
- Risks or open questions:
  - Impact: full size unreachable by touch on iPhone.
  - Early warning / validation: Ilya's first check after deploy (Stage 3).
  - Mitigation: the approved "Fit / Full" fallback link.
- Canonical components/API contracts touched: `.file-window__text` and `keepInView` in `file_windows.js`.

## Stage 3

**Estimate: 0.05**

- Goal: hand off for the iPhone check and record the result.
- Dependencies: Stages 1 and 2.
- Expected changes: the Step 4 summary; the plans index entry; the ledger closeout. A PR with a checkout snippet, the iPhone check steps, and the post from the screenshots as the test case.
- Verification approach: review the full diff for scope and duplication; `git diff --check`. The iPhone check replays the reported zigzag on the same post: signature and key as even blocks; a tap gives full size; a tap outside shrinks back. Record it as pending until Ilya reports.
- Estimate details: driver: handoff only. Uncertainty: none.
- Risks or open questions:
  - Impact: release blocked if the tap fails.
  - Early warning / validation: Ilya's report.
  - Mitigation: fallback link as a follow-up on a new branch.
- Canonical components/API contracts touched: none beyond Stages 1–2.

## Effort snapshot

2026-12-11, Step 3 handoff: projected total **0.25**, reaffirmed. Stage estimates are separate annotations and are not summed. Single exposed Claude rater.

*— Claude · 2026-12-11 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
