> **Feature plan:** [Step 1](./about_template_readability_step1_solution_assessment.md) · [Step 2](./about_template_readability_step2_feature_description.md) · [Step 3](./about_template_readability_step3_development_plan.md) · [Step 4](./about_template_readability_step4_implementation_summary.md)

Debug mode: disabled

Step 1 approved 2026-12-10 (Option B), committed as `e27a51d` on `about-template-readability`.

**Cycle estimate: 0.25**

# About template readability: Step 2 feature description

## Problem

`templates/pages/about.php` mixes the short and full About variants in one file, so a reader must track which branch is open. Some decisions that belong to `ProfilePresentationContent::about()` happen inside the template instead.

## User stories

- As a developer editing the About page, I want one file per variant so that I can read the page in the order it renders.
- As a reviewer, I want unescaped paragraphs marked where they are printed so that I can check the trust rule without hunting for it.
- As a site operator, I want my About page to look exactly as before so that this cleanup costs me nothing.

## Core requirements

- `/about/` renders byte-identical HTML for all six site profiles: `plain`, `zenmemes`, `chouse`, `qdb`, `mitrapclub` and `jetlag`. This holds with layers, backups and the agent page each turned on and off.
- Each variant lives in its own partial, which lists its sections in page order.
- `about()` returns only the fields its variant uses.
- Link filtering by feature flag happens outside the template.
- The "Hackable by design" copy lives in the `chouse` editorial content, not in the template.

## Delivery scope

- Work type: application change, internal maintenance. Visitors see no change.
- Files in scope: `templates/pages/about.php`, new About partials under `templates/partials/`, `AboutPageController.php`, `ProfilePresentationContent.php`, and the tests that read `about()` fields.
- Out of scope: About copy, `about.css`, layer behavior and other pages.

## Completion boundary

- Normal entry: a visitor opens `/about/` on any site, including the static and offline copies built by `StaticArtifactBuilder`.
- End-to-end outcome: the same HTML as before, produced by simpler templates.
- Recovery: none needed, because no runtime behavior changes. A mismatch in the render comparison blocks release.
- Release condition: the render comparison passes, the focused tests pass and the maintainer merges.

## Risks

- **Whitespace changes the output.** Partials can shift indentation or newlines, which breaks byte identity. Validate first: write the render comparison and run it before any template change. Mitigation: match whitespace exactly, using the existing `$indent` helper where it fits.
- **Tests read the old data shape.** `ProfilePresentationContentTest` reads `showHackableSection` and other `about()` fields. Validate by listing every test that reads `about()` before Step 3. Mitigation: update those assertions in the same stage as the data change.
- **Trusted markup loses its guard.** Paragraphs from editorial content and `resources/about/` print without escaping. Moving them could leave a field unescaped that should be escaped. Mitigation: the render comparison catches any change in escaping. Each unescaped print gets a short trust note beside it.

## Shared component inventory

- `$partial` in `TemplateRenderer.php` renders a partial with the page's data merged in. The new partials reuse it, so layout flags such as `$agentPageEnabled` stay available without being passed.
- `partials/dialog_pi.php` stays in `about.php`, because both variants show it.
- `AboutFile` parses `resources/about/` files for the short variant. It is used unchanged.
- `PresentationSlotRegistry` picks the variant from each profile's `about` slot. It is used unchanged.
- `AboutPageController.php` already builds the page data. It gains the link filtering, so no new class is needed.
- No existing About partial exists, so the new partials are not duplicates.

## Simple user flow

1. A visitor opens `/about/`.
2. The site picks the short or full variant from its profile.
3. `about.php` draws the card and includes that variant's partial.
4. The visitor sees the same page as before.

## Success criteria

- The render comparison reports zero differences across all six profiles and every flag combination.
- `about.php` contains no variant branch.
- Each variant partial reads top to bottom with no check of the `short` field.
- The template contains no About copy and no `continue`.
- `ProfilePresentationContentTest`, `PresentationProfileMatrixTest`, `LayerSettingTest`, `AboutFileTest` and `tests/browser/dialog_pi.mjs` pass.

## Concepts touched

- [Presentation slots](../../concepts/presentation_slots.md): used unchanged.
- [Site profile](../../concepts/site_profile.md): changed. The `chouse` editorial content gains the Hackable copy; update the entry if it lists editorial fields.
- [Layer setting](../../concepts/layer_setting.md): used unchanged.

## Effort snapshots

- 2026-12-10 Step 2 handoff: **0.25**, scope v1, R1, P2. Unchanged from Step 1. Six profiles and three flags keep the render comparison small. Claude is the single exposed rater. No measured labor.

## Enhancement Requests

None so far.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*
