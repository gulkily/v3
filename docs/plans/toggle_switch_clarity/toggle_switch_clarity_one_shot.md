# Toggle switch clarity

Cycle: v3/toggle_switch_clarity
Mode: one-shot
Record/index: [Feature plans](../README.md)
Storage changes: none
Debug mode: enabled by the project marker ([log](toggle_switch_clarity_debug_log.md))
Effort study: railspike-effort, R1/P2, [cycle ledger](../effort_ledger/toggle_switch_clarity.md)
Extended estimates: enabled

**Cycle estimate: 0.10**

Status: implemented locally, awaiting review and deployment
Starting revision: 5ffe2b0
Branch: fix/toggle-switch-clarity
Planning commit: pending

Feedback: [PF-20261209-B01](../../feedback/items/PF-20261209-B01.txt)
Original request: "bug: in some themes, it is not clear which position is on for toggle switches", with two crops of the composer's "Formatted text" switch in LCD (amber palette): [thread-20261209020957-a37a1e3c](https://zenmemes.com/threads/thread-20261209020957-a37a1e3c).
Authorization: "please take a look at this thread and see if you can take it all the way to a pr on github?" (Ilya G, 2026-12-08, session). The paste authorizes one-shot execution of this bounded outcome, pushing the branch, opening the pull request and replying in the thread. It does not authorize merging or deploying.

## Outcome and work type

Application change: the two toggle switches — the composer's "Formatted text" checkbox (`compose-switch`) and the feature-flag/operations button (`switch`) — show which position is on in every theme. Off stays an outlined pill with a muted knob; on is a filled pill whose knob carries a check mark. The button's on fill moves from the status green to a layer of the theme's text colour, so theme button rules can no longer hide it.

Excluded: behaviour, markup, labels, sizes and hit areas; the other checkbox-like controls (the usage log's plain checkbox, text toggles such as "Show titles"); new components or dependencies.

## Approach and risks

The composer switch already filled its track with the theme's text colour when on, but the LCD crops show why that is not enough: off (dark outline, dark knob) and on (dark fill) are both dark shapes, and the only cue is the knob's side. The feature-flag button had a worse problem: in Bubblegum, Spearmint, Sticker, Word 97 and Midnight the theme's button rule outranked `.switch[aria-checked="true"]`, so the "on" track kept the off colour and the state rested on the knob's side alone.

The fix gives both switches the same language, and a cue that does not rest on colour: a check mark in the knob when on, drawn in the theme's text colour on the page's background colour — the pair every theme keeps readable. The button's fill becomes an `::before` layer (not `background`) so theme button selectors cannot outrank it, the technique the Beside toggle already uses ([open-beside.css](../../../public/assets/open-beside.css)).

- Risk: a theme whose ink and page colours are close would make the mark or fill faint. Checked, not assumed: the browser test computes the contrast of the fill against the page and of the mark against the knob in every theme and palette and requires 3:1.
- Risk: the button's shape in themes that restyle buttons (Bubblegum's square corners, Sticker's shadow) differs from the pill. Pre-existing and left as the theme draws it; the fill and mark still read.

## Reuse decisions

- `public/assets/compose.css`: the existing `.compose-switch` rules; the check mark is added to the checked `::after` knob, no new class or markup.
- `public/assets/tool-details.css`: the existing `.switch` rules; the on fill becomes an `::before` layer as in `public/assets/open-beside.css`, and the knob's `::after` carries the mark.
- `templates/partials/composer.php`, `templates/pages/feature_flags.php`, `templates/pages/operations.php`: unchanged; both switches already expose their state through `:checked`/`aria-checked`.
- `tests/browser/toggle_switches.mjs`: new test following the per-theme style checks of `tests/browser/open_beside.mjs` and the routed fixture of `tests/browser/feature_flags_toolbar.mjs`.

Concepts touched: [shared composer](../../concepts/shared_composer.md) (used unchanged), [feature flags](../../concepts/feature_flags.md) (used unchanged). No concept describes the switches' visuals, so no inventory update.

## Completion and recovery plan

- Normal entry: open Options in a composer and the Feature Flags page; off is an outline, on is a filled pill with a check mark, in every theme.
- `node tests/browser/toggle_switches.mjs`: every theme and palette, both switches, fill, mark and contrast.
- Replay of the reported case: the composer switch in LCD/amber, off and on crops compared with the thread's.
- Smoke set plus the composer browser tests; the full suite is left to the maintainer.
- Recovery: a style-only change; the implementation commit reverts it.

## Study history

- 2026-12-09T02:23Z, intake and execution entry, scope v1. Projected whole cycle **0.10**, R1/P2, one exposed rater (this agent). Not pristine: the rating follows reading both CSS components and rendering them across the themes, before the plan was written. No scope revisions.

## Dated execution history

- 2026-12-09T02:11Z: thread read; both crops identified as the composer switch in LCD/amber (panel `#ded7c3`, ink `#332f24`).
- 2026-12-09T02:15Z: all themes rendered with both switches; the composer switch filled in every theme, but the feature-flag button's on fill matched its off fill in Bubblegum, Spearmint, Sticker, Word 97 and Midnight.
- 2026-12-09T02:20Z: check-mark and layer approach prototyped across the themes, then written into `compose.css` and `tool-details.css`. Correction to the draft: the button's fill was first planned as the status green; it is the theme's text colour instead, so both switches read the same and no theme's status colour (Arena's is grey) decides clarity.
- 2026-12-09T02:21Z: the browser test failed on the unchanged styles (no mark) and passes on the change across 40 theme/palette cases. The CSS edits existed before this plan's commit; the planning commit contains only the plan, item and ledger.

*— Manus · 2026-12-09 UTC*
