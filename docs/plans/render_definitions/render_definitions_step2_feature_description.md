> **Feature plan:** [Step 1](../device_lists/device_lists_step1_solution_assessment.md) · [Step 2](./render_definitions_step2_feature_description.md) · [Step 3](./render_definitions_step3_development_plan.md) · [Step 4](./render_definitions_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/render_definitions; child of `v3/device_lists` (D1 of its split); ledger `docs/plans/effort_ledger/render_definitions.md` (written at approval); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), item 2a
Status: Step 2 approved 2026-12-09

**Cycle estimate: 0.95**

# Step 2: Feature Description — render definitions

Step 1 is shared with `device_lists`: [Option D](../device_lists/device_lists_step1_solution_assessment.md#option-d--one-render-definition-compiled-into-both-renderers), approved 2026-12-09 and split into three cycles. This is the first.

## Problem

The browser cannot draw a board row the way the server does without a second copy of each template, and second copies drift. Items 2b, 2c and 4 of the epic all need rows drawn on the device.

## Work type

Application change, **internal maintenance**: no reader sees a difference. It ships the means that 2b uses to draw lists from the device.

## User stories

- As a developer, I want to change a board row in one place so that the server and the browser show the same row.
- As a reader, I want the board to look exactly as it does today after this lands.
- As an operator, I want a failing test, not a broken page, when a compiled file is stale.

## Core requirements

1. One definition per row: the list row (ZenMemes and one other profile) and the card row (the Rap Club, JetLAG and chouse), with the parts they include (thumbnail, event block, the π line).
2. The compiler turns each definition into a PHP template and a JavaScript function. Both are committed and readable.
3. The server renders boards with the compiled PHP. Its HTML matches today's, byte for byte, on every site.
4. The JavaScript gives the same HTML as the PHP for the same row data, checked by a test.
5. No new dependencies. The template language holds only what these rows need: fields, conditions, loops, named helpers, included pieces and slots for HTML the server made (the Music player, JetLAG's full text).

## Completion boundary

- Entry: a visit to any board or tag page on any site.
- Outcome: the page is unchanged; the compiled JavaScript draws matching rows in a test.
- Recovery: a stale compiled file or a PHP/JavaScript mismatch fails the smoke set before merge.
- Release: deployed, with board HTML on zenmemes.com and the Rap Club identical before and after.

## Known environments

zenmemes.com and the Rap Club site. A mismatch would be any visible change in a board row. The check: save each site's board and a tag page before deploy, compare after. Ilya can spot a change by eye; the byte comparison is the evidence.

## Risks

1. **The themes rely on exact markup.** Impact: a stray space or attribute order shifts a theme. Validate first: compile the list row and compare against today's template over fixtures for both sites. Mitigation: the byte comparison is a test, not a one-off.
2. **Helpers behave differently in JavaScript.** Titles, dates, the author line with its pending chip, heat, excerpt trimming. Impact: rows differ by device. Validate: shared fixtures with non-English text and edge dates. Mitigation: where a helper depends on the server's settings, the server computes it into the row data.
3. **The language grows into an engine.** Impact: we maintain a framework. Mitigation: every feature must be used by a row in this cycle.
4. **Per-viewer state** (the π layer, pending chips) lives outside the row. Mitigation: definitions take it as input; the server passes today's values.

## Shared components

- `templates/partials/thread_row.php`, `thread_card.php`: replaced by compiled output.
- `row_thumbnail.php`, `event_block.php`, `thread_more_line.php`: converted with them. `event_block.php` also appears on thread pages, which must stay unchanged.
- `src/ForumRewrite/View/TemplateRenderer.php`: helpers (`threadTitle`, `heat`, `rowMeta`, `contentMeta`, `shortDate`, `plainText`, `br`) are reused as the PHP half; JavaScript twins are new.
- `media_embed_warm_beacon.php`, the Music player, full text: stay PHP and enter as slots.
- `tests/browser/*.cjs` with a PHP test: the existing way to run JavaScript from the test suite (`AbsentRetractionSnapshotTest`), reused for the parity test.

## Concepts touched

[Presentation slots](../../concepts/presentation_slots.md) (used unchanged); *render definitions* (created: one definition per row, compiled to PHP and JavaScript, with the edit rule).

## User flow

1. A developer edits a row's definition.
2. They run the compiler; it rewrites the PHP and JavaScript files.
3. The smoke set compares compiled PHP with the saved HTML and compiled JavaScript with the PHP.
4. They commit all three; readers see the row change on every site.

## Success criteria

- Board and tag pages on the five site profiles that use these rows render identical HTML before and after. QDB's quote row is out of scope.
- The parity test covers every branch of both rows: pledge, event, thumbnail, retracted, π on and off, Music player slot, full text.
- Editing a compiled file by hand fails a test.
- `AGENTS.md` says to edit the definition, not the compiled files.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Approval

Ilya, 2026-12-09 21:39 Eastern: "approved step 2". Branch: `plans/device-lists`, as proposed in the handoff (no objection raised); one PR after Step 4.

## Study snapshots

Step 2 handoff, 2026-12-09: **0.95** (D1 candidate was 0.90 in the parent's Step 1). Reason: the three included pieces and JetLAG's full-text slot are in scope; new understanding, not changed scope. Baseline `c0b1fef`; R1/P2; single exposed rater, the parent's rater. Counts with the parent, not as an independent observation.

*— Claude (Opus 5.5) · 2026-12-09 UTC*
