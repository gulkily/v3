> **Feature plan:** [Step 1](./pack_fonts_step1_solution_assessment.md) · [Step 2](./pack_fonts_step2_feature_description.md) · [Step 3](./pack_fonts_step3_development_plan.md) · [Step 4](./pack_fonts_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./pack_fonts_debug_log.md)

Effort study: `railspike-effort` / `v3/pack_fonts`; [cycle ledger](../effort_ledger/pack_fonts.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.50**

Storage changes: none.

Third-party dependency delta: none. The fixture font is 64 bytes written for the test.

## Planning history

Branch `pack_fonts`, from `origin/main` at `cd70586d2`. Step 1 approved in `ec5bb6475`, Step 2 in `580e8ecee`, Step 3 in `069e1c17a`; each was checked to contain only its approved plan, index line and ledger lines.

Baseline before any change: `./v3 test --smoke SitePackTest FeatureFlagsBehaviorTest FeatureFlagEvaluatorTest ThemeRegistryTest`, 538 run, 538 passed. No pre-existing failures to fix.

## Study Checkpoint

- Step 4 entry, 2026-12-12: **0.50 projected total**, reaffirmed from Step 3. Same scope v1, R1 (hashes not re-verified), Claude single exposed rater. Stage originals S1 0.15, S2 0.10, S3 0.15, S4 0.10, copied from Step 3.

## Stage 1 - Font lines and pack check

**Original estimate: 0.15**
**Retrospective stage work: 0.15**

- Changes:
  - `src/ForumRewrite/SitePack.php`: `Font` joins the repeating keys. New private `readFonts()` checks each line in the existing problem format: shape, family characters, `.woff2` file name, weight (1–1000, one number or low and high), style, file present, `wOF2` signature, 512 KB cap (`FONT_MAX_BYTES`), licence name and presence, and a file listed twice. New `fonts()`. `assets()` adds `fonts/<file>`; licences are never listed.
  - `scripts/pack_check.php`: one `Font:` line per font with its licence, or `Fonts: none (the site uses the system font stack)`.
  - `tests/fixtures/site_pack/`: `fonts/testsans.woff2` (64 bytes: `wOF2` and padding), `fonts/OFL.txt` (a stand-in licence note) and one `Font:` line.
  - `tests/SitePackTest.php`: the good pack's fonts and assets; new `testFontLinesAreCheckedWithTheirLine` covers nine faulty lines plus a duplicate; `pack check` prints the font.
- Verification:
  - Passed: `./v3 test SitePackTest`, 9 run, 9 passed.
  - Passed: `./v3 pack check tests/fixtures/site_pack` lists the font and licence, exit 0.
  - Passed: `php -l` on both changed PHP files; `git diff --check`.
- Notes:
  - The duplicate-file check runs after the other checks, so each faulty line reports its own fault first.
  - Family names allow only letters, digits, spaces and hyphens. This closes the Stage 1 risk: Stage 2 can write the name into CSS unescaped.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 2 - Fonts served with their @font-face stylesheet

**Original estimate: 0.10**
**Retrospective stage work: 0.10**

- Changes:
  - `src/ForumRewrite/ActiveSitePack.php`: `publishAssets` already copies everything `assets()` lists, so font files arrive as `pack-<file>.woff2` with no new copy code. It then writes `pack-fonts.css` (`FONT_STYLESHEET`) with the same temporary-file-and-rename pattern, only when the text changed. New `fontFaceStylesheet()` writes one rule per font, with `font-display: optional` and the font's fingerprinted URL. New `fontStylesheet()` and `fontFiles()` give Stage 3 the paths, or null and an empty list without fonts.
  - `src/ForumRewrite/Host/FrontController.php`: `contentTypeForAsset` answers `.woff2` with `font/woff2` instead of `application/octet-stream`. Found while checking how the fingerprinted URL is served: on a local server and on Apache's PHP fallback, the fingerprinted path goes through this method. In scope: Stage 2's goal is that fonts are served.
  - `tests/SitePackTest.php`: new `testPackFontsAreServedWithTheirFontFaceStylesheet`.
- Verification:
  - Passed: `./v3 test SitePackTest`, 10 run, 10 passed. The new test checks the copy, that no licence is copied, the rule's family, weight, `optional` and hashed URL, that an unchanged stylesheet keeps its file time, and that the hashed URL answers with the font through `FrontController`.
  - Passed: `php -l` on changed files; `git diff --check`.
- Notes:
  - Static and high-traffic builds copy only assets named in HTML. The Stage 3 preload link names the same hashed font URL as the stylesheet, so builds ship the font file. Stage 3 checks this on a baked thread page.
- Estimate details: original scope as planned, plus the one-line content type; no revision.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 3 - Pack fonts flag

**Original estimate: 0.15**
**Retrospective stage work: 0.15**

- Changes:
  - `FeatureFlagRegistry`: `PACK_FONTS_ENABLED` (`FORUM_PACK_FONTS_ENABLED`), "Pack fonts", off, site-mutable, group `EXPERIENCE`, `releasedOn: 2026-12-12`. Appended to the end of the Forum experience list, as CONTRIBUTING asks, and defined after Three Taps. The description says live pages follow at once and baked pages at the next deploy.
  - `TemplateRenderer`: when the flag is on and `ActiveSitePack::fontStylesheet()` isn't null, passes the fingerprinted stylesheet path and preload paths to the layout. Otherwise it passes null and an empty list.
  - `templates/layout.php`: right after `theme-stylesheet`, one preload per font (`as="font" type="font/woff2" crossorigin`) and the `pack-fonts` stylesheet link. The server decides from the flag, so every viewer gets the same HTML. `layout.php` is the only page shell that links themes.
  - `tests/SitePackTest.php`: new `testPackFontsLoadOnlyWhileTheFlagIsOn`. `tests/FeatureFlagEvaluatorTest.php`: the new flag joins the expected registry list.
- Verification:
  - Passed: the new test renders the board, `/threads/root-001` (the source of its baked copy) and About. Flag on: exactly one stylesheet link and one preload, both hashed, and the preload names the same file as the stylesheet. Flag off: no `pack-fonts` and no `.woff2` anywhere on the page. No pack, flag on: neither.
  - Failed, then fixed: `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags` failed because its expected list lacked the new flag. Caused by this stage; the list was updated.
  - Passed: `./v3 test --smoke SitePackTest FeatureFlagsBehaviorTest FeatureFlagEvaluatorTest FeatureFlagChangePageTest ThemeRegistryTest ProfileThemePresentationTest`, 547 run, 546 passed before the fix. Then `./v3 test FeatureFlagEvaluatorTest FeatureFlagsBehaviorTest FeatureFlagChangePageTest`, 32 run, 32 passed. A PHP warning printed during a passing smoke test (`file_get_contents … 404`) is existing output, not a failure.
- Notes:
  - Stage 4 runs `./v3 build-static` to check baked thread pages ship the font file.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
