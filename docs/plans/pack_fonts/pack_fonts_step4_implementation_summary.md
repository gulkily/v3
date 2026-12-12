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
