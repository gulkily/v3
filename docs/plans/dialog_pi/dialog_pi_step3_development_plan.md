> **Feature plan:** [Step 1](./dialog_pi_step1_solution_assessment.md) · [Step 2](./dialog_pi_step2_feature_description.md) · [Step 3](./dialog_pi_step3_development_plan.md) · [Step 4](./dialog_pi_step4_implementation_summary.md)

Debug mode: enabled; inherited from Step 2.
**Cycle estimate: 0.80** (up from 0.65: View query on every query-built list, added at Step 2 approval)
Storage changes: none.
Status: Step 3 approved; Step 2 approved and committed as d725010 on plans/dialog-pi.

# Per-dialog π: development plan

## Mechanism

One partial, `templates/partials/dialog_pi.php`, renders the π as the **first child** of a dialog that carries `data-pi-scope`:

```html
<input type="checkbox" class="dialog-pi__box" id="pi-board" autocomplete="off">
<label class="dialog-pi" for="pi-board">π</label>
```

CSS in `site.css` (only while the layered interface is on, through a `data-layered` attribute on `<html>`):

- Hide advanced parts while their dialog's box is **unchecked**: `[data-pi-scope] > .dialog-pi__box:not(:checked) ~ * .layer-advanced, … ~ .layer-advanced { display: none }`. Hiding only in the unchecked state means a shown part keeps its own `display` (flex, grid) instead of being forced back to a default.
- The checkbox is visually hidden but focusable; the label is a bare π glyph, `--ink-soft` at reduced opacity, with a 44 × 44 px hit area, in the scope's top-right corner. Checked: `--link` colour, full opacity, slightly bolder. Focus ring on keyboard focus only.
- The advanced-only rules now in `LayerSetting::stylesheet()` (calendar titles, Music row meta, Gallery compact captions) move here, keyed on the checked box instead of the cookie.

A small script, `public/assets/dialog_pi.js`:
- on `pageshow` (including Back/Forward cache restores), unchecks every box, so every load starts off;
- on change, opens that scope's `details[data-layer-expand]` and closes the ones it opened when turned off, reusing the existing open/close bookkeeping from the head script, now per scope;
- toggles the calendar's `calendar--titles` class inside its scope.

Browsers without `:checked` (IE6) show the advanced parts, matching the basic-first rule that the plain level never hides content it can't reveal.

**Rule:** every `.layer-advanced` part must sit inside a π scope after the box. A test walks each listed page and fails on any advanced part outside one.

## Stages

### Stage 1: The π mechanism, global π removed, header extras base

- Add `dialog_pi.php`, the CSS above and `dialog_pi.js`; load the script and set `data-layered` from `layout.php` when the flag is on.
- Remove the corner π link, the failure panel and the advanced half of the head script from `layout.php`; drop `toggle=advanced` handling, `piStyles()` and the advanced rules from `LayerSetting`; trim `layer_switch.js` to the beginner switch. The cookie keeps its `beginner.advanced.time` format; the advanced digit is ignored.
- Header extras become base: remove the advanced class from the theme menu, the version banner and the Reload button, and drop `recent` from `NAV_LAYERS`.
- Retitle the flag "π buttons on dialogs" with the Step 2 description.
- Tests: update `LayerSettingTest` (no advanced rules, no π styles, switch keeps beginner only) and `tests/browser/layer_switch.mjs` (beginner only); new `tests/browser/dialog_pi.mjs` on a fixture page: off on load, on shows only its own scope, off hides, Back/Forward restore is off, works with JavaScript disabled.

*Stage work: 0.25*

### Stage 2: Main dialogs on the front-page lists

- Board: wrap the board card and its View query footer in one scope; the toolbar cluster and footer stay `layer-advanced`. Add the extra row line (tags from `thread_labels`/`board_tags`, last activity, score) to `thread_row.php` as `layer-advanced`.
- Gallery tile grid, Music track list, Calendar card, Crew list, About card: add the scope and π; their existing advanced parts move under it.
- Account, Messages, Invite: none.
- Tests: extend `dialog_pi.mjs` over these six pages on the mitrapclub profile; the advanced-outside-a-scope check.

*Stage work: 0.2*

### Stage 3: Thread and item pages

- Thread page: the thread card is the scope: per-post Reply, Activity drawer.
- Item page: the item card is the scope: the top source section and the Records drawer; the base "back to thread" link stays outside.
- Tests: Reply and Activity hidden off, shown on; Activity opens with the π.

*Stage work: 0.1*

### Stage 4: View query on every query-built list

- Follow the Board's pattern (`BoardListingQuery::context()` → `listingQuery` → `query_action.php` → the existing `data-view-query` dialog): Gallery, Music, Calendar, Crew, tag pages and Recent each get a `…ListingQuery` built from **the same SQL their repository runs**, by moving each query string into a static `…Sql()` method that both the repository and the listing query call (as `ThreadRepository::boardRowsSql()` already does).
- Each footer goes inside its dialog's scope as `layer-advanced`. `listingQuery: false` (JetLAG) keeps all of them off.
- Tests: per page, the shown SQL equals the SQL the repository executes, and it returns the listed rows' IDs in order on a fixture database.

*Stage work: 0.2*

### Stage 5: Docs and theme check

- Update `docs/concepts/layer_setting.md` and the inventory's layer column (header items base, per-dialog π, View query everywhere).
- Cross-theme browser check: the π is visible (contrast against its card) and 44 px on every theme at 375 px and desktop widths.

*Stage work: 0.05*

## Risks

- **Sibling rule placement:** a part rendered before the box, or outside the scope element, stays visible. The outside-a-scope test catches it.
- **Cached pages:** pages stay identical for every visitor; `/layer.css` still varies by the beginner digit only.
- **SQL drift:** shown and executed SQL come from one method, and the Stage 4 test compares them.

## Test plan

Smoke set plus `LayerSettingTest`, the new and changed browser tests, and the per-page listing-query tests. Full suite not run (Ilya runs it).

## Approval

Approved Step 3 on 2026-12-08 by Ilya.
