Cycle: `v3/layer_board_base`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [layered_interface](../layered_interface/layered_interface_step4_implementation_summary.md) (merged)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/layer_board_base`; host ledger [layer_board_base.md](../effort_ledger/layer_board_base.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.1**
Status: implemented; PR pending

Storage changes: none.

## Original request

2026-12-04, on iPhone (mitrapclub.com, layered interface on): "I don't see the Pi button, and I don't know how to post a new item because the board page is not accessible. So please move board to the base layer."

## Authorization

The request authorizes a one-shot: Board nav item moves to base, and the π is fixed so it can be found on an iPhone. Excluded: the rest of the inventory (Recent stays advanced; the board's Tags/View/Sort cluster stays advanced), merging and deploying.

## Outcome and work type

Application change. Normal entry: the site nav on any page of a site with `FORUM_LAYERED_INTERFACE_ENABLED` on (mitrapclub.com).

- Board shows in the nav for every visitor, π or not, so the board composer is reachable. Inventory row 2 becomes base.
- The π is findable on a phone: it was fixed at 0.25 opacity in 0.85rem type, which on the Underground theme's blue-on-lavender texture read as nothing (checked at 375px on the live site: present, tappable, effectively invisible). It stays small and in the corner, but in the theme's link colour at 0.55 opacity and 1rem, and clears the iPhone safe areas when a page runs edge to edge.

## Approach and risks

- Board: drop `board` from `LayerSetting::NAV_LAYERS` (sections not listed are base). No template change.
- π: change only `LayerSetting::piStyles()`; pages stay identical for every visitor because the π's look comes from /layer.css.
- Risk: the π becomes obtrusive, against its "easy to miss" brief. Mitigation: half opacity, still a bare glyph; the maintainer can tune the one number.

## Reuse decisions

- Layer assignment: the existing `NAV_LAYERS` table and its inventory doc; no new mechanism.
- π styling: the existing `piStyles()` in `LayerSetting`; no site.css rule added.

## Completion conditions

- End to end: on an iPhone, mitrapclub.com with advanced off shows Board in the nav; tapping it opens /threads/ with the composer; the π is visible in the bottom-right corner and switches advanced on.
- Release: PR merged and deployed by the maintainer.

## Verification and recovery plan

`LayerSettingTest` updated (Board nav item base, π styles); smoke set; a 375px Playwright render of the built page before and after.

Starting revision and branch: `fix/layer-board-base-pi` from `d715029`.

## Dated execution history

- 2026-12-04: Board dropped from `NAV_LAYERS`; inventory row 2 set to base.
- 2026-12-04: First π pass (inherited colour, 0.5 opacity) still read as faint on the live Underground texture at 375px; switched to the link colour at 0.55 (correction). The lit state keeps full opacity and bold.

## Outcome

Delivered as planned. Limitations: not tried on a real iPhone; the 375px check used the live mitrapclub.com page with the new /layer.css substituted.

## Verification

- `./v3 test --smoke LayerSettingTest`: 511 run, 511 passed. Full suite not run.
- Playwright, 375px, live mitrapclub.com with the new /layer.css: Board shows in the nav with advanced off; the π reads as a small blue glyph in the corner.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
