# Rap Club poster typography

Cycle v3/rap_club_poster_type · One-shot · [Plans](../README.md)
Storage changes: none
Debug mode: disabled. Standing P2 enrollment with R1. Extended estimates disabled.

**Cycle estimate: 0.04**

Status: approved for implementation by the request to make the site's font match the image.

The [concert poster](https://mitrapclub.com/threads/thread-20261125185315-6b10c1af) uses a heavy sans serif with tight spacing. Approximate that lettering for the wordmark and headings in Underground and Underground Dark through their shared stylesheet and existing heading selectors. Use fonts already on the device and keep running text and controls on their existing stacks. Preserve each heading's original casing and the brand's existing lowercase style.

Concepts touched: Underground theme typography. The existing concepts and theme registry continue to apply. No matching feedback item found.

Check both theme variants at desktop and phone widths, including a narrow header, navigational controls, heading text and body text. Tight tracking and a subtle ink-colored stroke should keep the letters distinct and compensate when a heavy face is unavailable. Verify unrelated themes still use their own styles. Revert the stylesheet change if rendering regresses. Release via review and the site's usual deployment procedure.

Study history: P2 intake and execution entry both 0.04 against R1, single Codex estimate on 2026-12-05 UTC.

*— Codex · 2026-12-05 UTC*

## Implementation and verification

Planning commit on GitHub: `ce7a870aa5b199764b3c85539b73ae4b6d0e9e7f`.

The wordmark and headings use a shared Arial Black stack with system fallbacks and tighter tracking. The heading weight is 900. The existing ink treatment on the brand supplies its edge without adding a stroke that could thicken letters and affect nested controls.

Static selector, font-token and whitespace checks passed. PHP was unavailable for the smoke suite. Chromium's executable was missing, so the desktop and phone fixture did not run. The full test suite was not run. Live deployment and visual acceptance are pending.

Study closeout: retrospective 0.04, same rater, 2026-12-05 UTC.

*— Codex · 2026-12-05 UTC*
