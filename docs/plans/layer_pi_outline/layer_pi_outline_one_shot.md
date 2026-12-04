Cycle: `v3/layer_pi_outline`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [layer_board_base](../layer_board_base/layer_board_base_one_shot.md) (PR #562, merged)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/layer_pi_outline`; host ledger [layer_pi_outline.md](../effort_ledger/layer_pi_outline.md); standing P2 enrollment
**Cycle estimate: 0.05**
Status: implemented; PR pending

Storage changes: none.

## Original request

2026-12-04, after #562 was deployed: "the pi symbol is barely visible, can you please make it bigger and outline it"

## Outcome

Application change in `LayerSetting::piStyles()` only; the markup is unchanged, so pages stay the same for every visitor.

- Off: a 44px circle, 2px outline in the link colour on the panel background, π at 1.5rem, 0.85 opacity, 6px in from the corner and the iPhone safe areas.
- Lit (advanced on): filled like the active nav tab (`--active-bg` / `--active-ink`).

## Execution history

- 2026-12-04: First lit render showed an empty blue disc: Underground's `:root:is([data-theme=…]) a` link colour out-ranked the rule, so the glyph took the fill colour. The lit selector is now `:root a.layer-pi[data-layer-switch]` (correction).

## Verification

- `./v3 test --smoke LayerSettingTest`: passed (full suite not run).
- Playwright, 375px, live mitrapclub.com with the new /layer.css: outlined π visible off; white π on a blue disc lit. Not tried on a real iPhone.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
