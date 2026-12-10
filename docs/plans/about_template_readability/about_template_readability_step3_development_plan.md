> **Feature plan:** [Step 1](./about_template_readability_step1_solution_assessment.md) · [Step 2](./about_template_readability_step2_feature_description.md) · [Step 3](./about_template_readability_step3_development_plan.md) · [Step 4](./about_template_readability_step4_implementation_summary.md)

Debug mode: disabled

Effort study: `railspike-effort` / `v3/about_template_readability`; [cycle ledger](../effort_ledger/about_template_readability.md). Standing P2 enrollment.

Extended estimates: enabled. This is the default for a new enrolled cycle. Steps 1 and 2 omitted this field by mistake; their option and cycle estimates stand as recorded.

**Cycle estimate: 0.25**

Approved Step 2 commit: `5b6f575`. Branch: `about-template-readability`.

## Completion Contract

- Entry: a visitor opens `/about/` on any of the six sites, served live or from the static and offline copies.
- Outcome: the page's HTML is byte-identical to `main` at `e99985c`. It now comes from `about.php` plus one partial per variant.
- Recovery: none at runtime, because behavior does not change. A render difference blocks the stage that caused it.
- Deployment: after merge and deploy, `/about/` on zenmemes.com and mitrapclub.com looks unchanged.
- Release: Ilya merges the PR. Claude may deploy if asked.

## Key Risks

- **High risk:** whitespace drift. Impact: the HTML stops matching byte for byte, and any page cache or test that compares text can change. Early validation: Stage 1 renders the baseline twice and proves it repeats. Mitigation: every later stage reruns the comparison before its commit.
- Non-repeating output. Impact: a version hash, nonce or timestamp makes renders differ even without a code change. Early validation: Stage 1. Mitigation: mask only the named varying values, and record each mask in the Step 4 summary.
- Tests read the old data shape. Impact: failing assertions in `ProfilePresentationContentTest`. Mitigation: Stage 4 changes the shape and those assertions together.
- Escaping changes. Impact: a trusted paragraph prints escaped, or an untrusted one prints raw. Mitigation: the comparison catches any change in output, and each raw print gets a trust note beside it.

## Stage 1

**Estimate: 0.05**

- Goal: a repeatable render comparison and a baseline from `main`.
- Dependencies: none.
- Expected changes:
  - A scratch script outside the repository, built like the `render()` helper in `PresentationProfileMatrixTest`. It renders `/about/` for each of the six profiles under each combination of these switches:
    - the layered interface flag
    - the layer cookie
    - text backups and image backups
    - the agent page
    - the guestbook
  - The script saves each render under a name made from the profile and the switch values. It then compares two folders and lists any file that differs.
  - No repository changes beyond the Step 4 summary.
- Verification approach: render the baseline twice at `e99985c` and get zero differences. Check that the renders include short, full and `chouse` pages, and the "Explore the site" section for `mitrapclub`.
- Estimate details: driver: finding the environment variable behind each switch; uncertainty: low.
- Risks or open questions: non-repeating output, as above.
- Canonical components/API contracts touched: none. The script reuses `Application::handle()` and the `FORUM_SITE_ID` switch from the existing tests.

## Stage 2

**Estimate: 0.06**

- Goal: move decisions out of `about.php` without changing its structure yet.
- Dependencies: Stage 1.
- Expected changes:
  - `AboutPageController.php` drops "Explore the site" links whose `requires` value names a feature that is off. The template's two `continue` lines go.
  - The "Hackable by design" heading and paragraphs move into `ProfilePresentationContent.php` as data. `about()` still fills them only for the `chouse` variant.
  - The two trust comments become one short note at each raw print.
- Verification approach: zero differences against the baseline. Run `./v3 test --smoke ProfilePresentationContentTest PresentationProfileMatrixTest LayerSettingTest`.
- Estimate details: driver: the controller needs the backup and agent flags; uncertainty: low.
- Risks or open questions: escaping changes, as above. The Hackable copy is plain text, so escaping it prints the same bytes.
- Canonical components/API contracts touched:
  - `src/ForumRewrite/Http/AboutPageController.php`, extended.
  - `src/ForumRewrite/ProfilePresentationContent.php`, extended.

## Stage 3

**Estimate: 0.08**

- Goal: one partial per variant.
- Dependencies: Stage 2.
- Expected changes:
  - `about.php` keeps the outer section, the hidden heading, the card and `dialog_pi.php`. It includes `partials/about_short.php` or `partials/about_full.php`.
  - Each partial lists its sections in page order. `about_short.php` has the intro, "Explore the site" and the social links. `about_full.php` has the intro, community, Hackable, social links, graph, participation and portable sections.
  - `partials/about_social_links.php` serves both variants.
  - In `about_full.php`, one loop prints graph, participation and portable.
- Verification approach: zero differences against the baseline after each file moves. Run the same focused tests and `node tests/browser/dialog_pi.mjs`.
- Estimate details: driver: matching indentation exactly across partial boundaries; uncertainty: medium.
- Risks or open questions: **High risk:** whitespace drift. If the `$partial` output cannot keep indentation, the `$indent` helper in `TemplateRenderer.php` is the fallback.
- Canonical components/API contracts touched: the `$partial` helper and `$indent` in `src/ForumRewrite/View/TemplateRenderer.php`, both used unchanged. The new partials have no existing equivalent.

## Stage 4

**Estimate: 0.06**

- Goal: a data shape that matches each variant, and closeout.
- Dependencies: Stage 3.
- Expected changes:
  - `about()` returns only the fields each variant uses. A `variant` field replaces `short`. The 12 empty fields of the short variant go, and so does `showHackableSection`.
  - Update the PHPDoc return shape and the assertions in `ProfilePresentationContentTest` that read the removed fields.
  - Update `docs/concepts/site_profile.md` only if it describes the About fields.
  - Review the whole diff for duplication and scope.
- Verification approach:
  - Zero differences against the baseline.
  - Run `./v3 test --smoke ProfilePresentationContentTest PresentationProfileMatrixTest LayerSettingTest AboutFileTest PlainSiteTest` and `node tests/browser/dialog_pi.mjs`. Report that the full suite was not run.
  - Open the PR with a checkout snippet.
- Estimate details: driver: other callers of `about()`, and only the controller calls it today; uncertainty: low.
- Risks or open questions: tests read the old data shape, as above.
- Canonical components/API contracts touched:
  - `ProfilePresentationContent::about(array $profile): array`, with a changed return shape.
  - `docs/concepts/site_profile.md`, possibly changed.

## Concepts touched

- [Presentation slots](../../concepts/presentation_slots.md): used unchanged.
- [Site profile](../../concepts/site_profile.md): possibly changed in Stage 4.
- [Layer setting](../../concepts/layer_setting.md): used unchanged.

## Effort snapshots

- 2026-12-10 Step 3 handoff: **0.25** whole cycle, scope v1, R1, P2. Stage work: 0.05, 0.06, 0.08 and 0.06; Stage 4 owns the final review. Claude is the single exposed rater. No measured labor.

## Enhancement Requests

- 2026-12-10, with Step 3 approval: save the complexity scan findings in the docs. This is outside this cycle's scope. It runs as a separate one-shot cycle, `v3/code_complexity_scan`, on its own branch.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*
