> **Feature plan:** [Step 1](./dialog_pi_step1_solution_assessment.md) · [Step 2](./dialog_pi_step2_feature_description.md) · [Step 3](./dialog_pi_step3_development_plan.md) · [Step 4](./dialog_pi_step4_implementation_summary.md)

Debug mode: enabled; inherited from Step 3.
Effort study: railspike-effort / v3/dialog_pi; standing P2 enrollment; [ledger](../effort_ledger/dialog_pi.md).
**Cycle estimate: 0.80**
Storage changes: none.
Status: Stages 1–5 built; PR #600 open, merge, deploy and iPhone check pending. Step 3 approved and committed as 69221ec on plans/dialog-pi; main merged in as 1610c25 (layer failure details).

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

## Stage 4: View query on every query-built list

- `src/ForumRewrite/Tools/ListingQuery.php`: `context()` builds the View query data for any list; `inline()` writes the list's parameters into its SQL as SQLite literals (named and `?`, quoted strings left alone; a missing value throws), because the browser's SQLite viewer runs the SQL as shown.
- One source of SQL per list, used by both the page and View query: `RecentPostRepository::listSql()` (Recent, Gallery), `ThreadKeysetPage::listSql()` + `TagPage::listSql()` (Music, tag pages), `CalendarQuery::eventsBetweenSql()` (Calendar, the months shown), `ProfileRepository::APPROVED_DIRECTORY_USERS_SQL` (Crew; the page then orders members by the chosen sort). The Board keeps `BoardListingQuery`.
- `templates/partials/listing_query_footer.php` renders the footer inside each list's π dialog; Recent and tag pages gained a π dialog for it. Shown only while the layered interface is on and the site allows View query (`listingQuery: false` on JetLAG keeps it off), so sites without π dialogs don't gain footers.
- Tests: new `ListingQueryTest` (inlining; each list's shown SQL returns the rows its page shows, on the layer fixture); `dialog_pi.mjs` checks View query is hidden off, shown on, written-in, on Gallery, Board, Music, Calendar, Crew, Recent and a tag page.
- Pre-existing failure fixed (it also failed on `origin/main`): `ProfileThemePresentationTest` expected a theme menu on every profile; JetLAG has `themeMenu: false`. The test now expects no menu (and no branded theme button) for such profiles.
- Feedback: PF-20261208-B01 (π covering the iPhone tab bar) addressed: the fixed corner π is gone and the new π has no circle and a transparent background. Workflow `blocked` until deployed and checked on an iPhone.

## Stage 5: Docs and theme check

- `docs/concepts/layer_setting.md` rewritten for per-dialog π, the remembered beginner setting, and View query; the layered-interface inventory marks header extras base and the corner π removed.
- Theme check (`PI_THEME_MATRIX=1 node tests/browser/dialog_pi.mjs`): 18 themes × 8 pages × 375 and 1280 px = 288 renders; every π has a 44 px target and its ink is at least 2:1 against the background behind it before its deliberate 0.55 opacity (it is meant to be faint while off).

## Checks and limitations

- Ran: smoke set plus every test for the touched areas (About, Board, Calendar, FeatureFlag, Gallery, Layer, ListingQuery, Music, Post, Profile, Recent, Tag, Thread, Users): 737/737. `tests/browser/dialog_pi.mjs` (with the theme matrix) and `tests/browser/layer_switch.mjs` pass in headless Chrome. Full suite not run.
- Not checked: a real iPhone (Safari's Back/Forward cache and tap feel), and View query actually running in the browser's SQLite viewer (`ListingQueryTest` runs the same SQL on the server's SQLite).

## Stage 6: Crew in one query; Zen memes View query (follow-up, Dec 8)

Asked for by Ilya after review, on the same open PR.
- Crew: `ProfileRepository::directoryUsersSql($sort)` lists and orders the members in one query (approved members left-joined to their latest visible post), replacing two queries plus a PHP sort. `active` keeps members with no activity last, by name. The page and its View query use the same SQL, now per sort. The Forte directory keeps its own query; both share the member and activity SQL.
- Zen memes view: `ZenStrip::listSql()` is the query `load()` pages through, and the view gets View query in its π layer (it was always one query; the earlier note saying otherwise was wrong).
- Tests: `ListingQueryTest` checks that the one-query Crew list matches the old two-query result in all three sorts and matches its View query, and that the Zen memes View query lists what `load()` shows. Smoke plus Crew, Zen, Forte, Profile, Gallery and Layer tests: 546/546; `dialog_pi.mjs` passes.
