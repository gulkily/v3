> **Feature plan:** [Step 1](../device_lists/device_lists_step1_solution_assessment.md) · [Step 2](./render_definitions_step2_feature_description.md) · [Step 3](./render_definitions_step3_development_plan.md) · [Step 4](./render_definitions_step4_implementation_summary.md)

Debug mode: enabled (inherited from Step 3)
Effort study: railspike-effort / v3/render_definitions; child of `v3/device_lists`; ledger `docs/plans/effort_ledger/render_definitions.md`; standing P2 enrollment
Extended estimates: enabled (inherited from Step 3)
Epic: [device-first reading](../device_first_checklist.md), item 2a
Branch: `plans/device-lists`; planning gate passed at `643c99d` (Step 3 approved), `main` merged at `9279460`
Status: Step 4 in progress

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
