> **Feature plan:** [Step 1](./dialog_pi_step1_solution_assessment.md) · [Step 2](./dialog_pi_step2_feature_description.md) · [Step 3](./dialog_pi_step3_development_plan.md) · [Step 4](./dialog_pi_step4_implementation_summary.md)

Debug mode: enabled; inherited from Step 3.
Effort study: railspike-effort / v3/dialog_pi; standing P2 enrollment; [ledger](../effort_ledger/dialog_pi.md).
**Cycle estimate: 0.80**
Storage changes: none.
Status: Step 4 in progress. Step 3 approved and committed as 69221ec on plans/dialog-pi; main merged in as 1610c25 (layer failure details).

# Per-dialog π: implementation summary

## Stage 1: The π mechanism, global π removed, header extras base

- `templates/partials/dialog_pi.php`: the π, a checkbox plus a bare π label (no title, aria-label or circle), rendered only while the layered interface is on (`LayerSetting::active()`). Renders as the first child of a `[data-pi-scope]` dialog.
- `public/assets/site.css`: hides a scope's `.layer-advanced` / `.layer-advanced-beginner` parts while its box is unchecked (so shown parts keep their own display); quiet glyph in `--ink-soft` at 0.55 opacity, `--link` and bolder when on, 44 px hit area, keyboard focus ring, forced-colours fallback.
- `public/assets/dialog_pi.js`: every π off on each `pageshow` (Back/Forward cache included); opens the scope's `details[data-layer-expand]` when on and closes those it opened when off unless the visitor toggled them; `forum:pi-change` event on the scope.
- Removed: the corner π link, the head script's advanced bootstrap (`window.forumLayer`), `LayerSetting::piStyles()` and the advanced rules in `stylesheet()`. `/layer?toggle=advanced` still answers (old links) and leaves advanced off. `layer_switch.js` keeps the beginner switch, cookie/localStorage reconciliation and the failure panel; it reads its storage key from the failure panel and always writes advanced `0`.
- Header extras base: theme menu, new-version banner (and its Reload), Recent nav item.
- Flag retitled "π buttons on dialogs" with the Step 2 description; setting name unchanged.
- Calendar titles no longer follow a global switch; Stage 2 ties them to the Calendar's π.
- Tests: `LayerSettingTest` (beginner-only stylesheet, old advanced links, header extras base, no corner π); `tests/browser/layer_switch.mjs` rewritten for the beginner switch (✕ with and without scripts, other tab, newer copy wins, old advanced cookie ignored, stylesheet error / 404 / timeout / initial failure, copy fallback, blocked storage); new `tests/browser/dialog_pi.mjs` mechanism check.
- Checks: `./v3 test --smoke LayerSettingTest` 513/513; both browser tests pass. Full suite not run.
