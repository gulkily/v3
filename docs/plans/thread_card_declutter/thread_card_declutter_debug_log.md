# thread_card_declutter debug log

## 2026-12-02T22:05Z — one-shot closeout

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

- Instructions were clear for a one-shot from an approved mockup. The friction was finding canonical surfaces: the "…" menu lives in `retract_post_control.php`, whose name hides that it is the card's general menu; worth renaming in a later cycle.
- The completion conditions named a browser check; `tests/browser/post_signals.mjs` already covered the touched surfaces, so updating it beat writing a new harness. It needs `playwright-core` outside the repo (`PLAYWRIGHT_MODULE`).
- The environment restarted mid-run; the working tree survived and the test run was repeated.
