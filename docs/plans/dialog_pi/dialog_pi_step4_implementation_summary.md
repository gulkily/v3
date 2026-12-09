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

## Stage 2: Main dialogs on the front-page lists

- Scopes and π: Board (both the card board `board.php` and the list board `board_list.php`; the View query footer moved inside the scope), Gallery, Music, Calendar, Crew (`users.php`), About (the About card). Account, Messages and Invite have no advanced parts and no π.
- Board rows: new `templates/partials/thread_more_line.php`, used by `thread_row.php` and `thread_card.php` on the board only (`rowMoreLine`): tags, last active date and score, as `layer-advanced`. Only fields the board row already has (`board_tags`, `thread_labels`, `last_activity_at`, `score_total`).
- The advanced-only rules that lived in `/layer.css` (calendar titles in month cells, Music row meta, Gallery compact captions) moved to `site.css`, keyed on the dialog's checked π. The Calendar's titles script follows its π through `forum:pi-change` and still never writes the remembered titles preference.
- Placement: the π sits in its dialog's top-right corner; where the first row already has right-hand controls (Gallery zoom, Board shortcuts and ✕, Crew toolbar, Music share box) that row leaves 44 px for it. Checked by screenshot at 390 px on Underground.
- Tests: `tests/browser/dialog_pi.mjs` now walks the six pages with and without scripts (one π each, nothing advanced on load, π shows parts, no sideways scroll, no advanced part outside a π dialog), checks what each page's π reveals, Calendar Subscribe/titles and the preference, never-remembered (reload, next page, Back), and flag off. Smoke plus the About, Board, Calendar, Gallery, Music, Users and LayerSetting tests: 578/578. Full suite not run.

## Stage 3: Thread and item pages

- Thread page: its main section is the scope (`thread-<root id>` π): per-post Reply and the Activity drawer follow it; Activity opens with the π.
- Item page: its main section is the scope (`post-<id>` π): the top source section and the Records drawer follow it; "Back to thread" stays base. Without scripts, Records stays a native disclosure.
- π ids include the thread or post ID, so a second pane showing another thread doesn't collide.
- Tests: `dialog_pi.mjs` covers both pages with and without scripts (one π, nothing outside a π dialog, nothing advanced on load, parts shown on), Records opening, and a reply draft surviving the π; flag-off now also covers both pages. Checked by screenshot at 390 px.
