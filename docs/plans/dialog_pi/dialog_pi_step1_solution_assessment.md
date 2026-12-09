> **Feature plan:** [Step 1](./dialog_pi_step1_solution_assessment.md) · [Step 2](./dialog_pi_step2_feature_description.md) · [Step 3](./dialog_pi_step3_development_plan.md) · [Step 4](./dialog_pi_step4_implementation_summary.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

# Per-dialog π: Step 1 solution assessment

## Original Query

So I think the pie button should be on each dialog instead of being global, at least for now. I think it can be global after it's on the local dialog.

Answers to follow-up questions (same conversation, Dec 8, 2026):
- Which dialogs first: the main dialog on each of the pages that are accessible from the front page.
- Does each π remember its state: no, never for now. It resets on each page load.
- Also: get rid of the global π for now, and retitle this feature in the feature flags.

## Understood Intent

Today one π in the page corner turns the advanced layer on for the whole site and remembers it. Ilya wants the smaller version first, the "local expand" he noted from Pollyanna on Dec 4 ([inventory notes](../layered_interface/layered_interface_base_inventory.md#notes)): each page's main dialog gets its own π that reveals only that dialog's advanced parts, and every page load starts closed. A site-wide π can come back later, built on top of the local ones.

## Problem

The global π is all-or-nothing and sticky. A visitor who wants the Sort controls on the board also gets theme pickers, reload buttons and record drawers on every page, until they find the π again.

Storage changes: none.

## What exists

- `LayerSetting` (`src/ForumRewrite/View/LayerSetting.php`) marks parts with `layer-advanced` / `layer-beginner` classes. `/layer.css`, answered from the `layer-hint` cookie, hides them. The π (`templates/layout.php`) is a link to `/layer?toggle=advanced`; `public/assets/layer_switch.js` makes it instant and syncs tabs through localStorage.
- The beginner switch ("I already know this stuff") shares that cookie and stylesheet. Nothing in this request changes it.
- The [pi_button_expansion](../pi_button_expansion/pi_button_expansion_step4_implementation_summary.md) cycle made the global π also open public-information disclosures marked `data-layer-expand` (Activity, Records, Calendar subscribe, and others).

Main dialogs on the pages the mitrapclub front page links to (nav from the [inventory](../layered_interface/layered_interface_base_inventory.md)), and what each hides today:

| Page | Main dialog | Advanced parts inside it today |
|---|---|---|
| Gallery (front page) | the tile grid | dimensions, author, date, post ID under each tile |
| Board | the board card | Tags / View / Sort cluster, View query footer |
| Music | the track list | author and source link per track |
| Calendar | the calendar card | event titles in month cells, Subscribe details |
| Crew | the people list | approved profile identifiers, evidence links |
| About | the About card | record, backup, contribution and agent links |
| Account, Messages, Invite | — | nothing advanced, so no π |

## Concepts touched

[Feature flags](../../concepts/feature_flags.md), [no-script presentation](../../concepts/no_script_presentation.md), layer setting (`LayerSetting`).

## Option A: A π toggle inside each main dialog, CSS only (recommended)

Each main dialog starts with a small π: a real checkbox styled as the π, sitting in the dialog's top-right corner. It carries no title, tooltip or label text beyond the π glyph itself (Ilya, Dec 8), so a screen reader announces it as "pi, checkbox". A rule like `.pi-toggle:checked ~ * .layer-advanced { display: revert }` shows only that dialog's advanced parts. A tiny script also opens that dialog's `data-layer-expand` disclosures when its π is checked. `autocomplete="off"` keeps browsers from restoring the check on Back, so every load starts closed.

The global π, `/layer?toggle=advanced` and the advanced bit's use in `/layer.css` and `layer_switch.js` go away; the cookie keeps its format so the beginner switch is untouched. Advanced parts outside any main dialog (see open question 1) get decided one by one.

- Pro: works without JavaScript in every browser that supports `:checked` (all current ones), so no-script visitors are never locked out.
- Pro: no stored state at all, which is exactly "resets on each page load"; pages stay identical for every visitor, so caching is unaffected.
- Pro: the later global π can simply check every dialog's box.
- Con: the toggle must come before the dialog's content in the same parent, which each template has to respect.
- Con: IE6 has no `:checked`; under the basic-first plan that level would show the advanced parts or none of them (Step 2 picks).

*Estimate: 0.55 (six templates, shared CSS and a small script, removal of the global switch, flag text, browser tests).*

*— Claude · 2026-12-09 UTC*

## Option B: A π button per dialog, JavaScript only

Each main dialog gets a `<button>` π that toggles a `data-pi-open` attribute on the dialog; CSS shows `[data-pi-open] .layer-advanced`.

- Pro: simplest markup; the button can sit anywhere in the dialog.
- Con: without JavaScript there's no way to reveal anything, which goes against v3's rule that no-script browsers can't be blocked. A no-script fallback (always showing advanced parts) would undo the point for those visitors.

*Estimate: 0.45.*

*— Claude · 2026-12-09 UTC*

## Option C: Wrap each dialog's advanced parts in a `<details>` π

Each dialog's advanced parts move into one native `<details>` whose summary is the π.

- Pro: native, works everywhere including old browsers, closed on every load.
- Con: the advanced parts are scattered through each dialog (a line under every gallery tile, the toolbar above the board and the footer below it), so one `<details>` can't hold them without rearranging the pages.

*Estimate: 0.7 (layout changes on every page).*

*— Claude · 2026-12-09 UTC*

## Recommendation

Option A. It gives each dialog a π that works with or without scripts and forgets itself on every load, without moving anything on the pages.

Feature flag: keep the env name `FORUM_LAYERED_INTERFACE_ENABLED` so existing sites stay on, and retitle it. Proposed title: **"π buttons on dialogs"**, description: "Each page's main dialog starts in a base view; a small π in its corner shows that dialog's advanced parts. Nothing is remembered: every page load starts closed. Beginner parts hide once someone says they already know them."

Open questions for Step 2:
1. **Advanced parts outside the main dialogs**: header Reload, palette and theme menu, the Recent nav item, the new-version banner. Make them base for now, or leave them hidden until the global π returns?
2. **Thread and item pages** are one tap from the front page (any tile). Include their main card now (Reply links, Activity, Records, item-page source section), or next cycle?
3. Is "π buttons on dialogs" the title you want?

*— Claude · 2026-12-09 UTC*

## Approval

Approved Step 1 (Option A) on 2026-12-08 by Ilya, after reviewing mockups of the Gallery and Board with the π closed and open. Decisions from that review, carried into Step 2:
- The π has no title, tooltip or text label, and no circle: a small, faint π glyph in the dialog's corner, findable if you look for it and otherwise unobtrusive. Its on-state is quiet: the glyph takes the link colour, with no fill or badge.
- On the Board, the π also adds one more line of useful data to each thread row.
- Open questions 1–3 above are still open; Step 2 proposes answers for review.
