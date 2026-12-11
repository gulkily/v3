> **Feature plan:** [Step 1](../device_lists/device_lists_step1_solution_assessment.md) · [Step 2](./render_definitions_step2_feature_description.md) · [Step 3](./render_definitions_step3_development_plan.md) · [Step 4](./render_definitions_step4_implementation_summary.md)

Debug mode: enabled (inherited from Step 3)
Effort study: railspike-effort / v3/render_definitions; child of `v3/device_lists`; ledger `docs/plans/effort_ledger/render_definitions.md`; standing P2 enrollment
Extended estimates: enabled (inherited from Step 3)
Epic: [device-first reading](../device_first_checklist.md), item 2a
Branch: `plans/device-lists`; planning gate passed at `643c99d` (Step 3 approved), `main` merged at `9279460`
Status: Step 4 complete 2026-12-10; production comparison pending deploy

**Cycle estimate: 0.95** (Step 4 entry: Step 3 reaffirmed, 2026-12-10)

# Step 4: Implementation Summary — render definitions

## Stage 1 - Save today's HTML

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - `tests/Support/RenderDefinitionFixtures.php`: 56 cases across both rows and the three included pieces (pledge in three states, event with time range, non-http link and Event phrases, thumbnail with and without `srcset`, retracted, ported, unsigned, no profile, pending author with the chip flag on and off, π on and off, Music player/action/source, full text, labels and pinned marker, escaping, non-English text).
  - `tests/RenderDefinitionsGoldenTest.php`: renders each case through today's `TemplateRenderer::renderFragment` and compares it with `tests/fixtures/render_definitions/*.html`; `V3_UPDATE_RENDER_GOLDEN=1` rewrites them.
  - 56 saved HTML files, generated from the templates at `9279460`.
- Verification:
  - `./v3 test RenderDefinitionsGoldenTest`: 2 run, 2 passed.
  - A one-character edit to `thread_row.php` failed the test; reverting restored the pass.
- Notes:
  - Fixture dates are years old, so the short date always shows the year and heat is always 1. The "this year" date and the heat buckets are covered by the helper parity test (Stage 3), with a shared `now`.
  - Media embeds are off in a bare renderer, so card previews are covered as plain text here; the preview itself becomes a server piece (Stage 6).
- Estimate details: original scope: fixtures plus saved HTML; uncertainty low; no revision.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Language and PHP output, on the thumbnail

**Original estimate: 0.20**
**Retrospective: 0.20**

- Changes:
  - `src/ForumRewrite/View/RenderDefinitions/`: `DefinitionParser` (tags `{{ }}`, `{{{ }}}`, `{% if/elseif/else/endif %}`, `{% for %}`, `{% set %}`, `{% include name with { } %}`, `{# #}`), `ExpressionParser` (paths, literals, helper calls, `not`/`and`/`or`, comparisons, `~`, maps), `PhpEmitter`, `HelperRegistry`, `Locals`, `Runtime`, `RenderDefinitionCompiler`, `DefinitionError`.
  - `./v3 render-definitions [--check]` (`scripts/render_definitions.php`).
  - `templates/definitions/row_thumbnail.html`; `templates/partials/row_thumbnail.php` is now its compiled output, with a "generated from" header.
  - `tests/RenderDefinitionCompilerTest.php`: newline rule, escaping and PHP's string cast, PHP truthiness, loops and paths, include data, errors that name the line, and a stale-file check.
- Verification:
  - `./v3 test RenderDefinitionCompilerTest RenderDefinitionsGoldenTest`: 9 run, 9 passed (thumbnail cases and every row with a thumbnail unchanged byte for byte).
  - `./v3 render-definitions --check`: exit 0.
- Notes:
  - Newline rule: the PHP output keeps each tag's following newline and lets PHP drop it; text nodes carry `afterTag` for the JavaScript output. The first draft dropped it in the parser too, which lost a second newline; the compiler test caught it.
  - Comparisons are strict (`===`) in both languages, and `if` uses PHP's truthiness (`'0'` and `[]` are false), which the JavaScript twin must copy.
  - Helpers are either twinned or server-only. Server-only helpers (title, excerpt, media embeds, Markdown, partials the definitions do not cover) are read through `server('key', ...)`: PHP evaluates the expression, the browser reads the row's piece. This decision is recorded under Stage 3.
- Estimate details: original scope: smallest working compiler on the thumbnail; uncertainty medium (whitespace); no revision.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 3 - JavaScript output and helper twins

**Original estimate: 0.15**
**Revised: 0.15** (scope changed within the stage, same size; see Notes)
**Retrospective: 0.15**

- Changes:
  - `JsEmitter`: each definition becomes an ES5 `function (v, h)`; `./v3 render-definitions` also writes `public/assets/render/definitions.js` with every definition.
  - `public/assets/render/helpers.js`: the runtime `rd` (PHP truthiness and string cast, escaping, `(int)`, `trim`, `rawurlencode`, null-safe paths, `(array)`, include merge, server pieces) and twins bound to a context (`now`, `layerActive`, `pendingChipApproval`): `heat`, `shortDate`, `rowMeta`, `contentMeta` (author line, ported author, unsigned, Pending chip), `renderLabels`, `layerActive`.
  - `server('key', expr)` compiles to `RD::piece('key', ...)` in PHP, which keeps the value while `Runtime::recordPieces()` is on, and to `rd.piece(v, 'key')` in JavaScript. A server-only helper outside `server()` fails to compile; `server()` inside a loop fails too.
  - `tests/RenderDefinitionsParityTest.php` with `tests/browser/render_definitions_parity.cjs`: fixture rows through both outputs; helper probes (heat across every bucket and reply step, dates this year and other years, offsets, bad input, every fixture author, labels with non-ASCII and escaping, truthiness, casts, `rawurlencode`, `contains`, the π layer).
  - Fix to Stage 1's fixtures: `TemplateRenderer`'s constructor sets the π layer from its flag, so the cases' layer now goes on after it. The two π-on saved files gained their π line; they were regenerated from the unchanged original templates (`git diff` of `thread_row.php`, `thread_card.php`, `thread_more_line.php` empty).
- Verification:
  - `./v3 test RenderDefinitionsParityTest RenderDefinitionsGoldenTest RenderDefinitionCompilerTest`: 12 run, 12 passed.
  - The parity test found the π layer mismatch before any row used it.
- Notes:
  - **New understanding, recorded before dependent work:** titles, row excerpts, card previews and full text stay server pieces rather than twins. `ThreadTitle::displayTitle` depends on the media-embed detector, image, audio and location parsers, and the excerpt on the pledge directive parsers; twinning them would roughly double this cycle. The `offline_reader.js` title twin is not reused, since it is not exact. Consequence for 2b `device_lists`: the snapshot carries each row's recorded pieces, which `Runtime::recordPieces()` already produces.
  - Dates: the twin reads the ISO 8601 times the read model stores. PHP's parser accepts more (such as "now"); the twin treats those as unreadable. Fixtures and the read model only hold ISO times.
- Estimate details: original scope: emitter, helper twins incl. title, parity harness; revised scope: title and excerpt as server pieces, piece recording added; uncertainty was medium, resolved.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 4 - Event block and the π line

**Original estimate: 0.10**
**Retrospective: 0.08**

- Changes:
  - `templates/definitions/event_block.html` and `thread_more_line.html`; their partials are now compiled output. The thread page's event block (`thread_root_card.php`, with `showEventTimeRange`) uses the same compiled partial.
  - New helpers, twinned: `str` (PHP's string cast), `coalesce` (`??`), `eventTime` (`EventTimes::display` on the thread page), `isHttp`, `moreTags`. The π line reads `layerActive()` instead of calling `LayerSetting::active()` inside the template.
- Verification:
  - `./v3 test RenderDefinitionsParityTest RenderDefinitionsGoldenTest RenderDefinitionCompilerTest`: 12 run, 12 passed (the two event cases now run through both outputs; every row with an event or a π line is unchanged).
  - `./v3 test CalendarPageTest EventWhenRecordTest BoardListTest`: 50 run, 50 passed.
- Notes:
  - The compiled event block reads `eventSupportEnabled` as `?? null`, so a caller that leaves it out now gets no block silently instead of a PHP warning and no block. Output is the same.
- Estimate details: original scope: two pieces and the thread page's reuse; uncertainty low; no revision.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 5 - The list row

**Original estimate: 0.15**
**Retrospective: 0.10**

- Changes:
  - `templates/definitions/thread_row.html`; `templates/partials/thread_row.php` is now compiled output (board list, search, profile, Music).
  - Server pieces: `title`, `excerpt` (`Runtime::rowExcerpt`, moved unchanged from the template: image reference and photo details stripped, pledge goal line hidden, played link removed) and `warm_beacon` (the media embed warm beacon partial).
  - Twinned helper: `pledgeStatusLabel`.
- Verification:
  - `./v3 test RenderDefinitionsParityTest RenderDefinitionsGoldenTest RenderDefinitionCompilerTest`: 12 run, 12 passed (every `row_*` case, including Music bare/player/action/source, pledge in three states, π line, image excerpt and pending chips, identical in PHP and JavaScript).
  - `./v3 test BoardSearchTest MusicPageTest MusicQueueTest MusicMediaEmbedTest PledgeCampaignTest BoardListTest`: 79 run, 79 passed.
- Notes:
  - `rowPlayer` and `rowAction` are compared through `str()`, matching the template's `(string) ($x ?? '')`; a bare `!= ''` would treat a missing value as present.
  - The `PledgeLines::hide` twin planned for this stage is not needed: the excerpt is a server piece (Stage 3 decision).
- Estimate details: original scope: definition, excerpt rules, slots; smaller than estimated because the excerpt stayed on the server; no revision recorded before the work.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 6 - The card row

**Original estimate: 0.15**
**Retrospective: 0.12**

- Changes:
  - `templates/definitions/thread_card.html`; `templates/partials/thread_card.php` is now compiled output (card boards and tag pages).
  - Server pieces: `title`, `preview_has_embed`, `warm_beacon`, `preview` (`$br($plainText(...))`), `full_text`, `full_text_markdown`. Callers are unchanged: the preview stays inside the definition as a piece, so no caller passes it.
  - Two more saved cases with media embeds on (`card_media_embeds_on`, `row_media_embeds_on`), generated from the templates as of Stage 1 (`e81d6cc`), covering the `<div>` preview branch and the warm beacon.
- Verification:
  - `./v3 test RenderDefinitionsParityTest RenderDefinitionsGoldenTest`: 5 run, 5 passed (58 saved cases).
  - Old templates (Stage 1) against compiled ones, 12 extra renders with media embeds on and off: 0 differ.
  - `./v3 test PresentationProfileMatrixTest BoardListTest TagOnlyLeafFilterTest TagPaginationTest TagScoreTest TagUnlocksTest TagsIndexMemoryTest TagsetsTest`: 74 run, 74 passed.
- Notes:
  - The data flag `fullText` and the local `showFullText` have different names: a local that shares a data name compiles to a bare `$name` in PHP and would warn when the caller leaves it out.
  - Step 3 expected callers to pass the preview; keeping it a piece needed no caller change.
- Estimate details: original scope: definition with slots, labels and pinned marker, three call sites; uncertainty low; no revision.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 7 - Guard, rule and concept

**Original estimate: 0.07**
**Retrospective: 0.05**

- Changes:
  - `tests/smoke.txt`: `RenderDefinitionCompilerTest`, `RenderDefinitionsGoldenTest`, `RenderDefinitionsParityTest` (under 1 s together).
  - `AGENTS.md` and `CONTRIBUTING.md` (new "Render definitions" sections): edit the definition, run `./v3 render-definitions`, commit all three files; deliberate HTML changes go through `V3_UPDATE_RENDER_GOLDEN=1`; helper twins change together.
  - `docs/concepts/render_definitions.md` (created; the concept Step 2 proposed).
  - Compiled files already carry a "generated from" header (Stages 2–3).
- Verification:
  - `./v3 test` (smoke set): 519 run, 519 passed, 72 s wall time (76 s before; the set stays near one minute on this workspace).
  - Appending a comment to `templates/partials/thread_card.php` made `./v3 render-definitions --check` exit 1 with `stale: templates/partials/thread_card.php`; reverting made it exit 0.
  - Concept entry paths checked against the files in this branch.
- Notes: none.
- Estimate details: original scope: smoke entries, rules, concept; uncertainty low; no revision.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 8 - Release check

**Original estimate: 0.08**
**Retrospective: 0.06** (local part; the production part is pending)

- Changes: none to code.
- Verification:
  - Local: a throwaway site (the `parity_minimal_v1` fixture plus 31 posts with tags, untitled YouTube links, escaping, non-English text, a reply, two pages of threads) rendered under each of the five profiles that use these rows (`plain`, `zenmemes`, `chouse`, `mitrapclub`, `jetlag`), at `9279460` (before Stage 1) and at `4486d64` (Stage 7). Paths: `/`, `/threads/`, `/threads/?view=all`, `/threads/?page=2&view=all`, `/tags/music`, `/tags/zines`, `/music/`, `/search/?q=verse`. With only the version metadata normalized (`app-version`, `page-version`), **40 pages, 0 differ**. The pages hold 45 to 82 rows each.
  - Production (zenmemes.com and the Rap Club, saved before deploy and compared after): **pending** Ilya's merge and deploy.
  - Final diff review (`git diff 9279460..HEAD`): 91 files, no debugging leftovers, `git diff --check` clean.
- Notes:
  - Events, pledges and thumbnails are not in the throwaway site; the 58 saved fixture cases cover them byte for byte.
- Estimate details: original scope: local five-profile comparison plus production comparison; uncertainty: deploy timing; no revision.

## Cycle closeout

**Cycle estimate: 0.95** (projection, unchanged since Step 2)
**Cycle retrospective: 0.80**

- Retrospective scope assessment: all eight stages delivered. Smaller than projected because titles, excerpts and previews stayed server pieces (Stage 3 decision) instead of JavaScript twins of `ThreadTitle`, `PostText` and `PledgeLines`; that work is not dropped, it moves to whoever needs those values on the device (2b reads them from the recorded pieces).
- Verification omissions: the production before/after comparison (pending deploy); the full suite was not run (Ilya runs it).
- Maintainer comfortable-fit judgment: **pending**.
- Ledger: `docs/plans/effort_ledger/render_definitions.md` updated with the Step 4 entry, the retrospective and the pending judgment.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
