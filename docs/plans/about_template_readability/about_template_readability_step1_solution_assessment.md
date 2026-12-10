> **Feature plan:** [Step 1](./about_template_readability_step1_solution_assessment.md) · [Step 2](./about_template_readability_step2_feature_description.md) · [Step 3](./about_template_readability_step3_development_plan.md) · [Step 4](./about_template_readability_step4_implementation_summary.md)

Debug mode: disabled

# About template readability: Step 1 solution assessment

## Original Query

Great, I was initially thinking of `templates/pages/about.php` and it's on here. Can you please make a proposal for improving its readability?

## Understood Intent

The request follows a scan that ranked templates by embedded logic. `about.php` placed 72nd of 190 there, so the scan understates the problem. The page is short (96 lines), but it is hard to follow. The goal is a page a reader can follow top to bottom. Every site's About page must render exactly as before.

## Problem

`about.php` mixes two page variants in one file, so a reader must track which branch is open. Several decisions that belong to `ProfilePresentationContent::about()` happen inside the template instead.

What makes it hard to read today:

- The short variant and the full variant share one file. The file checks `short` once, then again 23 lines later. Between those checks sit two sections that only one variant ever fills.
- The "Explore the site" section sits outside both branches. Only the short variant can fill it, because the full variant always passes an empty link list.
- The full variant shows the same section shape three times: graph, participation and portable.
- Two comments explain the same trust rule for unescaped paragraphs, and the first one points to the second. Paragraphs printed without escaping are not marked at the point of output.
- The template filters "Explore the site" links by feature flag with two `continue` lines.
- The "Hackable by design" copy is written into the template. All other About copy comes from the profile's editorial content.
- `about()` returns 18 fields for both variants. The short variant fills 12 of them with empty values to satisfy the template.
- The page reads layers three ways: `$layeredInterfaceEnabled`, `$layerPublicInformationEnabled` and `LayerSetting::active()`.

## Option A: Tidy the file in place

Keep one template and one data shape. Merge the two trust comments into one note at the top. Print the three repeated sections from one loop. Move the link filtering into `AboutPageController.php`. Move the Hackable copy into the `chouse` editorial content.

- Pro: smallest change; the diff is easy to review.
- Pro: no new files.
- Con: the two variants stay interleaved, which is the main problem.
- Con: the 12 empty fields stay.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*

## Option B: One template per variant

`about.php` keeps the outer card and the π dialog. It then includes `partials/about_short.php` or `partials/about_full.php`. Each partial lists its sections in page order, so it reads top to bottom. A small `partials/about_social_links.php` serves both. `about()` returns only the fields each variant uses. Option A's tidy-ups also apply: one trust note, one loop for the repeated sections, link filtering in the controller and Hackable copy in the editorial content.

- Pro: each file describes one page, with no branch to track.
- Pro: the data shape matches what each page shows.
- Pro: the change stays within the About page, its controller and `ProfilePresentationContent.php`.
- Con: three new partials.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*

## Option C: An ordered section list

`about()` returns an ordered list of sections. Each section names its kind, heading, paragraphs and whether those paragraphs are trusted markup. The template becomes one loop that picks a small partial per kind.

- Pro: the shortest template, and a new section needs no template change.
- Pro: trusted markup gets an explicit flag on each section.
- Con: page order moves from HTML into PHP data, which is harder for someone who edits markup.
- Con: the intro section still needs its own partial for its data attributes and links.
- Con: the largest change to `ProfilePresentationContent.php` and its tests.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*

## Recommendation

Choose Option B. It removes the interleaved branches, which cause most of the difficulty. It keeps page order in markup, where an editor expects it. It is one vertical slice: the About page, its controller and its content builder.

Protect the result with a render comparison. Render `/about/` for every site profile before and after the change. Also render each profile with layers, backup and the agent page turned on and off. The HTML should match byte for byte. `about.css`, the existing tests and the π dialog browser test depend on every `data-about-section` attribute. These tests already cover the page: `ProfilePresentationContentTest`, `PresentationProfileMatrixTest`, `LayerSettingTest` and `AboutFileTest`. The browser test is `tests/browser/dialog_pi.mjs`.

Out of scope: changes to any About copy, styling or the page's layer behavior.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*

## Concepts touched

- [Presentation slots](../../concepts/presentation_slots.md): used unchanged. The About slot still picks the variant.
- [Site profile](../../concepts/site_profile.md): changed under Options B and C. The Hackable copy moves into editorial content.
- [Layer setting](../../concepts/layer_setting.md): used unchanged.

## Effort snapshots

- 2026-12-10 intake and Step 1: **0.25** projected whole-cycle total for Option B, scope v1, R1, P2. Option A: 0.10. Option C: 0.35. The main driver is proving identical output across profiles and flags. The uncertainty is how many test assertions read `about()` fields directly. Prior exposure: a scan of the template by complexity, then a full reading of `about.php`, `AboutPageController.php` and `about()`. Claude is the single exposed rater. The R1 reference set was not reread for this rating; the calibration point is `page_header_consistency` (0.40). No measured labor.

## Enhancement Requests

None so far.
