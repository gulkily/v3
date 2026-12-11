> **Feature plan:** [Step 1](../device_lists/device_lists_step1_solution_assessment.md) · [Step 2](./render_definitions_step2_feature_description.md) · [Step 3](./render_definitions_step3_development_plan.md) · [Step 4](./render_definitions_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/render_definitions; child of `v3/device_lists`; ledger `docs/plans/effort_ledger/render_definitions.md`; standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), item 2a
Branch: `plans/device-lists` (Step 2 approved at `cf36b25`)
Status: Step 3 approved 2026-12-10

**Cycle estimate: 0.95**

# Step 3: Development Plan — render definitions

## Completion Contract

- Entry: any board or tag page on the five site profiles that use the list row or the card row.
- Outcome: pages render from compiled PHP with today's HTML, byte for byte. The compiled JavaScript gives the same HTML for the same row data and context.
- Recovery: a stale compiled file, a hand edit, or a PHP/JavaScript mismatch fails the smoke set.
- Deployment: after merge and deploy, board and tag HTML on zenmemes.com and the Rap Club match copies saved before deploy.
- Release: Stages 1–8 committed, one PR, production comparison recorded (pending until Ilya merges and deploys).

## Key Risks

- **High risk:** theme markup drift. Impact: a theme shifts on every site. Early validation: Stage 1 saves today's HTML; Stage 2 compares against it before any row is converted. Mitigation: the comparison stays in the smoke set.
- Helpers differ by language (dates, titles, Unicode). Impact: rows differ on the device in 2b. Early validation: Stage 3 fixtures with non-English titles, other-year dates and edge times. Mitigation: values that depend on the server's clock or flags come in a context (`now`, flags, π on/off), never read inside a helper.
- Card previews use the media-embed renderer (`$br`), which is too large to twin. Impact: 2b's snapshot must carry each card's preview HTML. Mitigation: the preview is a slot here; 2b inherits that requirement, noted in the checklist.
- The language grows. Mitigation: each feature must be used by a converted row in this cycle.

## Stage 1 — Save today's HTML

**Estimate: 0.10**

- Goal: a fixed record of what the current templates produce.
- Dependencies: none.
- Expected changes: row fixtures covering every branch of both rows (pledge with each status, event with and without link, thumbnail, retracted, ported author, unsigned, pending author with and without the chip flag, π on and off, player and action slots, full text, labels); expected HTML files under `tests/fixtures/render_definitions/`; `RenderDefinitionsGoldenTest` rendering fixtures through today's templates with a fixed `now`.
- Verification approach: the test passes on `main`'s templates; a one-character template edit fails it.
- Estimate details: driver: fixture breadth; uncertainty: low.
- Risks or open questions: rendering a partial outside a page needs the renderer's helpers; reuse `TemplateRenderer`'s partial path rather than a copy.
- Canonical components/API contracts touched: `templates/partials/thread_row.php`, `thread_card.php`, `row_thumbnail.php`, `event_block.php`, `thread_more_line.php` (read only).

## Stage 2 — Language and PHP output, on the thumbnail

**Estimate: 0.20**

- Goal: the smallest working compiler, proven byte-identical on one piece.
- Dependencies: Stage 1.
- Expected changes: definition files under `templates/definitions/` (`*.row.html`); `RenderDefinitionCompiler::compile(string $name, string $source): CompiledDefinition` (PHP text, JavaScript text); `./v3 render-definitions` writes outputs, `--check` reports stale ones. Language: field output (escaped), raw slot, `if`/`else`, `each`, named helper calls, include. `row_thumbnail.php` becomes compiled output.
- Verification approach: golden test unchanged; compiler unit tests for each feature, including whitespace kept exactly.
- Estimate details: driver: whitespace fidelity; uncertainty: medium.
- Risks or open questions:
  - Impact: PHP's newline after `?>` is eaten; a naive emitter changes bytes. Early warning: golden test. Mitigation: emit output by string, not by `?>` blocks.
- Canonical components/API contracts touched: new `src/ForumRewrite/View/RenderDefinitions/`; `v3` command table.

## Stage 3 — JavaScript output and helper twins

**Estimate: 0.15**

- Goal: compiled JavaScript and the helpers it calls, checked against PHP.
- Dependencies: Stage 2.
- Expected changes: JavaScript emitter; `public/assets/render/helpers.js` (escape, short date, heat, title, author line, row meta, pending chip); compiled `public/assets/render/*.js`; `RenderDefinitionsParityTest` runs fixtures through node as `OfflineSnapshotPresentationTest` does.
- Verification approach: parity on the thumbnail and every helper fixture, including other-year dates and non-English titles.
- Estimate details: driver: title and author rules; uncertainty: medium.
- Risks or open questions: `ThreadTitle::displayTitle` and `PostText::plainPreview` may already have twins in `offline_reader.js`; reuse them by moving, not copying.
- Canonical components/API contracts touched: `ThreadTitle`, `PostText`, `TemplateRenderer` helpers; `offline_reader.js` `threadTitle`.

## Stage 4 — Event block and the π line

**Estimate: 0.10**

- Goal: the two included pieces compiled, everywhere they render.
- Dependencies: Stage 3.
- Expected changes: definitions for `event_block` and `thread_more_line`; `EventTimes::display` and the tag filter as helpers.
- Verification approach: golden and parity tests; thread page tests that render `event_block` pass unchanged.
- Estimate details: driver: thread-page reuse; uncertainty: low.
- Risks or open questions: `thread_more_line` reads `LayerSetting::active()` itself; it moves to the context.
- Canonical components/API contracts touched: `templates/partials/event_block.php`, `thread_more_line.php`, `EventTimes`, `LayerSetting`.

## Stage 5 — The list row

**Estimate: 0.15**

- Goal: ZenMemes' board row from its definition.
- Dependencies: Stage 4.
- Expected changes: `thread_row` definition; an excerpt helper (image references and photo details stripped, pledge goal line hidden, played link removed); slots for player, action, warm beacon.
- Verification approach: golden and parity on all list fixtures; Music page tests unchanged.
- Estimate details: driver: excerpt rules; uncertainty: medium.
- Risks or open questions: `PledgeLines::hide` gets a JavaScript twin; its parity fixtures include quoted lines.
- Canonical components/API contracts touched: `thread_row.php`, `ImageReference`, `PledgeLines`, `music.php` (caller).

## Stage 6 — The card row

**Estimate: 0.15**

- Goal: the Rap Club, JetLAG and chouse cards from one definition.
- Dependencies: Stage 4.
- Expected changes: `thread_card` definition; slots for preview, full text and warm beacon; labels helper (`PostHashtags::renderLabels`); pinned marker.
- Verification approach: golden and parity on all card fixtures; tag page tests unchanged.
- Estimate details: driver: three call sites; uncertainty: low.
- Risks or open questions: the preview slot moves `$br` into the caller's data; the callers must pass it.
- Canonical components/API contracts touched: `thread_card.php`, `board.php`, `tag.php`, `PostHashtags`.

## Stage 7 — Guard, rule and concept

**Estimate: 0.07**

- Goal: drift fails before merge, and the rule is written down.
- Dependencies: Stages 5–6.
- Expected changes: smoke set gains the golden, parity and `--check` tests; compiled files carry a "generated from" header; `AGENTS.md` and `CONTRIBUTING.md` say to edit definitions; `docs/concepts/render_definitions.md`.
- Verification approach: hand-editing a compiled file fails `--check`; smoke set time stays near one minute.
- Estimate details: driver: smoke budget; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `tests/smoke.txt`, `AGENTS.md`, concept inventory.

## Stage 8 — Release check

**Estimate: 0.08**

- Goal: show nothing changed for readers.
- Dependencies: Stage 7.
- Expected changes: none to code. Local: board, tag and Music HTML for all five profiles, saved at `cf36b25` and at the branch head, compared. Production: zenmemes.com and Rap Club boards saved before deploy, compared after.
- Verification approach: zero differences; any difference is a defect fixed in its stage.
- Estimate details: driver: five local profiles; uncertainty: production deploy timing.
- Risks or open questions: production comparison waits on Ilya's merge and deploy; recorded as pending until then.
- Canonical components/API contracts touched: none.

## Concepts touched

[Presentation slots](../../concepts/presentation_slots.md) (used unchanged); *render definitions* (created in Stage 7).

## Approval

Ilya, 2026-12-10 18:52 Eastern: "approved step 3".

## Study snapshots

Step 3 handoff, 2026-12-09: **0.95**, reaffirmed. Stage originals 0.10/0.20/0.15/0.10/0.15/0.15/0.07/0.08, not summed. The card preview stays a slot, which adds a snapshot requirement to 2b, not work here. Same baseline `c0b1fef`, R1/P2, single exposed rater.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
