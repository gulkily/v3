> **Feature plan:** [Step 1](./dialog_pi_step1_solution_assessment.md) · [Step 2](./dialog_pi_step2_feature_description.md) · [Step 3](./dialog_pi_step3_development_plan.md) · [Step 4](./dialog_pi_step4_implementation_summary.md)

Debug mode: enabled; inherited from Step 1.
**Cycle estimate: 0.65**
Storage changes: none.
Status: Step 2 approved; Step 1 approved and committed as 7734335 on plans/dialog-pi. Implementation remains unapproved.

# Per-dialog π: feature description

## Problem and user stories

The one π in the page corner switches advanced parts on across the whole site and remembers it. A visitor who wants one control gets everything, everywhere, until they find the π again.

- As a visitor, I want a π on the thing I'm looking at, so I can see its extra controls and details without changing every other page.
- As a first-time visitor, I want pages to look simple, with the π easy to miss unless I go looking.
- As a returning visitor, I want every page to start simple again, so nothing stays opened by accident.
- As a visitor without JavaScript, I want the π to work too.

## Core requirements

- **Where:** the main dialog of each page linked from the front page gets one π: Gallery (tile grid), Board (board card), Music (track list), Calendar (calendar card), Crew (people list), About (About card). Pages with nothing advanced in their main dialog (Account, Messages, Invite) get no π.
- **Also thread and item pages** (proposed answer to Step 1 question 2): their main card gets a π in this cycle. Without the global π, their advanced parts (per-post Reply, Activity, Records, the item page's source section) would otherwise have no way to be shown.
- **What it shows:** only the advanced parts inside its own dialog. Designated public-information disclosures in that dialog (`data-layer-expand`: Activity, Records, Calendar Subscribe and the like) open with it and close again when it is turned off, as the global π does today.
- **Board rows get one more line** while the Board's π is on: the thread's tags, when it was last active, and its like score. Only data the board already has; no new stored fields.
- **View query on every query-built list** (added by Ilya at approval): any list built from a database query (Gallery, Board, Music, Calendar, Crew, and the thread lists on tag and Recent pages) shows a View query link in its dialog's π layer, using the existing View query dialog. Today only the Board has one. Sites that turn View query off (`listingQuery: false`, JetLAG) keep it off.
- **Look:** a small π glyph in the dialog's top-right corner, no circle, border, title, tooltip or text label, in a faint muted ink so it is findable but not inviting. On: the glyph takes the theme's link colour, nothing else. Tap area stays at least 44 × 44 px. It must stay findable on every theme, including textured ones (the old faint glyph vanished on Underground).
- **Never remembered:** every page load starts with every π off, including Back/Forward from the browser's cache. Nothing is written to cookies, localStorage or the server.
- **Works without JavaScript:** the π is a real checkbox and CSS does the showing; a small script adds the disclosure opening and the Back/Forward reset.
- **Global π removed:** the corner π, its `/layer?toggle=advanced` switch and the advanced half of the layer setting go away. The beginner switch ("I already know this stuff"), its cookie and `/layer.css` keep working as before. An old cookie with advanced on is simply ignored.
- **Advanced parts outside any main dialog** (proposed answer to Step 1 question 1): header Reload, palette and theme menu, the Recent nav item and the new-version banner become base, shown to everyone, so nothing becomes unreachable. They can move behind a π again when the global one returns.
- **Feature flag:** same setting name (`FORUM_LAYERED_INTERFACE_ENABLED`), so sites that have it on stay on. Retitled **"π buttons on dialogs"** (proposed answer to Step 1 question 3) with the description: "Each page's main dialog starts simple; a small π in its corner shows that dialog's advanced parts. Nothing is remembered: every page load starts closed. Beginner parts hide once someone says they already know them."
- Pages stay identical for every visitor, so cached and static pages keep working.

## Shared component inventory

- `LayerSetting` and its `layer-advanced` / `layer-beginner` classes: reuse the classes as the markers; drop the advanced half of `stylesheet()`, `piStyles()` and the `toggle=advanced` path.
- `/layer.css` and `layer_switch.js`: keep for the beginner switch only.
- `data-layer-expand` disclosures and the head script that opens them: reuse, scoped to the dialog whose π is on.
- `inventory doc` (`layered_interface_base_inventory.md`): update the layer column for the items that become base and note the per-dialog π.
- Feature flag definition in `FeatureFlagRegistry`: retitle and redescribe only.

## Simple user flow

1. A visitor opens the Board. It looks simple; a faint π sits in the board card's corner.
2. They tap the π. The glyph turns the link colour, and the Tags / View / Sort row, the View query footer and an extra line on each thread appear. Nothing changes on any other page.
3. They open the Gallery. Its π is off; the tiles show captions only.
4. They come back to the Board. Its π is off again.

## Success criteria

- On each listed page, turning the π on shows that dialog's advanced parts and nothing outside it; turning it off hides them again.
- A reload, a new visit, and Back/Forward all show every π off.
- With JavaScript disabled, the π still shows and hides that dialog's advanced parts.
- The global corner π no longer appears; the beginner switch still works.
- Header Reload, theme menu, Recent and the version banner are visible without any π.
- The π is visible on all themes at phone and desktop widths and has a 44 px tap area.
- With its π on, each query-built list shows View query, and the SQL shown is the query that produced that list.
- The flag shows its new title; sites with it on stay on.

## Approval

Approved Step 2 on 2026-12-08 by Ilya, accepting the proposed answers to Step 1's three questions (thread and item pages included, header extras become base, title "π buttons on dialogs"), with one addition: every list built from a database query gets a View query link in its π layer.
