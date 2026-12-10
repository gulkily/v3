> **Feature plan:** [Step 1](./about_template_readability_step1_solution_assessment.md) · [Step 2](./about_template_readability_step2_feature_description.md) · [Step 3](./about_template_readability_step3_development_plan.md) · [Step 4](./about_template_readability_step4_implementation_summary.md)

Debug mode: disabled

Effort study: `railspike-effort` / `v3/about_template_readability`; [cycle ledger](../effort_ledger/about_template_readability.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.25**

Planning commits: Step 1 `e27a51d`, Step 2 `5b6f575`, Step 3 `e509993`. Branch: `about-template-readability`. Baseline: `main` at `e99985c`.

## Step 4 entry

- 2026-12-10 entry: **0.25** whole cycle, Step 3 reaffirmed. Original stage work: Stage 1 0.05, Stage 2 0.06, Stage 3 0.08, Stage 4 0.06. Copied from Step 3, not newly rated. Claude is the single exposed rater.
- Enhancement request: save the scan findings in the docs. It runs as the separate one-shot cycle `v3/code_complexity_scan`.

## Stage 1 - Render comparison baseline

- Changes:
  - A scratch harness outside the repository. It uses three files: `setup.php`, `render.php` and `run.sh`.
    - `setup.php` copies `tests/fixtures/parity_minimal_v1` into a Git repository and builds its read model.
    - `render.php` renders `/about/` in a fresh PHP process, using that code root's `Application`.
    - `run.sh` loops over the six profiles and 64 switch combinations, which gives 384 renders.
  - The switches are `FORUM_LAYERED_INTERFACE_ENABLED`, the `layer-hint` cookie, `FORUM_TEXT_BACKUP_ENABLED`, `FORUM_IMAGE_BACKUP_ENABLED`, `FORUM_AGENT_PROMPT_ENABLED` and `FORUM_GUESTBOOK_ENABLED`.
  - The baseline renders from a Git worktree at `e99985c`.
  - No repository files changed except this summary.
- Verification:
  - Passed: two baseline runs at `e99985c` gave 384 files each, with zero differences. Output repeats exactly, so no masking is needed.
  - Passed: the renders cover every variant.
    - The short variant: `plain`, `mitrapclub` and `jetlag`.
    - The full variant: `zenmemes` and `qdb`.
    - The `chouse` variant, with the Hackable section.
    - "Explore the site" for `mitrapclub` in 32 renders. It includes the agent link in 16 and leaves it out in the rest.
    - The π help line in 32 renders.
    - "Connect your agent" in the full intro.
  - Gap: no profile sets a guestbook thread, so "Sign the guestbook" never renders. Stage 3 moves that line unchanged and records it.
- Notes:
  - Retrospective stage work: 0.05, matching the original estimate.
  - Each run takes about 25 seconds.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*

## Stage 2 - Move decisions out of the template

- Changes:
  - `AboutPageController.php` takes a map of the features a link can require, which are `backup` and `agent`. It drops "Explore the site" links whose feature is off.
  - `Application::renderAbout()` builds that map:
    - `backup` is on when text or image backups are on.
    - `agent` matches `agentPageEnabled()`.
  - `about.php` lost its two `continue` lines.
  - The Hackable heading and paragraphs moved into a `HACKABLE_SECTION` constant in `ProfilePresentationContent.php`. `about()` fills new `hackableHeading` and `hackableParagraphs` fields only for the `chouse` variant. `showHackableSection` stays until Stage 4.
  - The two trust comments became a short note inside each raw print.
- Verification:
  - Passed: the render comparison found zero differences in 384 of 384 files.
  - The comparison masks one value: the app version, which is the code root's Git `HEAD` hash. It appears in the `app-version` and `page-version` meta tags and in `data-app-version`. `compare.sh` replaces each side's `HEAD` hash before the diff. No other value differs.
  - Passed: `./v3 test --smoke ProfilePresentationContentTest PresentationProfileMatrixTest LayerSettingTest` ran 525 tests, all passing. The full suite was not run.
- Notes:
  - A `<?php … ?>` line followed by a newline prints nothing, so removing the comment lines leaves the output unchanged.
  - Retrospective stage work: 0.06, matching the original estimate.

## Stage 3 - One partial per variant

- Changes:
  - `templates/pages/about.php` is now 7 lines. It keeps the outer section, the hidden heading, the card and `dialog_pi.php`, then includes `partials/about_short.php` or `partials/about_full.php`.
  - `partials/about_short.php` holds the intro with the π help line, then "Explore the site", then the social links.
  - `partials/about_full.php` holds these sections in page order:
    - the intro, with the description, the build example and the agent and guestbook links
    - community
    - Hackable
    - the social links
    - graph, participation and portable, printed by one loop
  - `partials/about_social_links.php` serves both variants.
  - Each partial opens with a one-line comment that names its variant.
- Verification:
  - Passed: the render comparison found zero differences in 384 of 384 files, with the app version masked.
  - Passed: `./v3 test --smoke ProfilePresentationContentTest PresentationProfileMatrixTest LayerSettingTest AboutFileTest PlainSiteTest` ran 530 tests, all passing. The full suite was not run.
  - Passed: `node tests/browser/dialog_pi.mjs`, with the workspace Chromium and a local `playwright-core` link that Git ignores. All eight checks pass, including "Gallery/Board/Music/Calendar/Crew/About reveal their own parts".
  - Not covered: the "Sign the guestbook" line. No profile sets a guestbook thread, so it never renders. The line moved into `about_full.php` unchanged.
- Notes:
  - The `$partial` helper kept the indentation as written, so the `$indent` fallback was not needed.
  - Retrospective stage work: 0.06, under the original 0.08, because the whitespace risk did not appear.

## Stage 4 - Variant-specific data shape and closeout

- Changes:
  - `about()` returns a `variant` field, either `short` or `full`, in place of `short`. Each variant returns only the fields it shows.
    - The short variant dropped 14 empty fields.
    - The full variant dropped `shortParagraphs`, `layerHelp` and `advancedLinks`, which its template never reads.
    - `showHackableSection` is gone.
  - The PHPDoc return type is now a union of the two shapes.
  - `about.php` includes `partials/about_<variant>.php`, with no branch.
  - `AboutPageController.php` filters links only for the short variant, which is the only variant that carries them.
  - `ProfilePresentationContentTest` checks `variant` and the Hackable fields in place of `short` and `showHackableSection`.
  - Concept source links now point to the new partials. `presentation_slots.md` links both variants. `site_description.md` links `about_full.php`, which prints the description.
- Verification:
  - Passed: the render comparison found zero differences in 384 of 384 files, with the app version masked.
  - Passed: the same focused test command ran 530 tests, all passing. The full suite was not run.
  - Passed: `node tests/browser/dialog_pi.mjs`, all eight checks.
  - Passed: `git diff --check`.
  - Final diff review against `e99985c`: 10 files changed, 126 lines added and 121 removed. The review found no duplication. All changes are in scope. The only reader of `about()` outside its class is the controller.
  - Inapplicable: database and read-model changes, because there are none. Migration checks, for the same reason.
  - Pending: checking `/about/` on zenmemes.com and mitrapclub.com after Ilya merges and deploys.
- Notes:
  - Retrospective stage work: 0.05, under the original 0.06.

## Closeout

- Outcome: `templates/pages/about.php` went from 96 lines with two interleaved variants to 7 lines with no branch. Each variant reads top to bottom in its own partial. `/about/` output is byte-identical on all six profiles under 64 switch combinations.
- Not verified:
  - The "Sign the guestbook" line, because no profile sets a guestbook thread.
  - The pages after deploy.
  - The full test suite.
- Commits: planning `e27a51d`, `5b6f575` and `e509993`. Stages `ee2230d`, `5df1d7f` and `7149fca`. This closeout commit's hash is reported in the handoff.
- Retrospective cycle scope assessment: 0.25, matching the projection. Maintainer comfortable fit and acceptance are pending.
- Enhancement request: the scan findings go to the docs in the separate one-shot cycle `v3/code_complexity_scan`.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured)*
