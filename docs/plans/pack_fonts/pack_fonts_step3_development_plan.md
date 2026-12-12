> **Feature plan:** [Step 1](./pack_fonts_step1_solution_assessment.md) · [Step 2](./pack_fonts_step2_feature_description.md) · [Step 3](./pack_fonts_step3_development_plan.md) · [Step 4](./pack_fonts_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./pack_fonts_debug_log.md)

Effort study: `railspike-effort` / `v3/pack_fonts`; [cycle ledger](../effort_ledger/pack_fonts.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.50**

Step 1 approved in `ec5bb6475`; Step 2 approved in `580e8ecee`.

Storage changes: none. Font files are copied from the pack into `public/assets/` like pack stylesheets; no read-model table, column or index.

Third-party dependency delta in v3: none. The fixture font is 64 bytes written for the test: the WOFF2 signature and padding, not a real typeface.

## Concepts touched

- [Site pack](../../concepts/site_pack.md): `Sources` and `Example` gain the `Font` key (Stage 4).
- [Feature flags](../../concepts/feature_flags.md): no entry change; the registry gains one flag (Stage 3).
- [Page theme](../../concepts/page_theme.md): used unchanged.

## Completion Contract

- **Normal entry:** add `fonts/`, licence files and `Font:` lines to a pack; run `./v3 pack check`; turn on "Pack fonts" in Tools → Feature flags.
- **End-to-end:** with the fixture pack and the flag on, the board, a thread and About link `pack-fonts.css` and preload the font. The font file answers 200 from `/assets/`. With the flag off, no font link or request.
- **Recovery:** each of four `Font` faults makes `pack check` name its line and exit 1. A server with that pack shows `plain` with the problem in Tools Details. Turning the flag off removes fonts on the next live page; baked pages follow at the next deploy.
- **Deployment / external:** no server exists yet for the first pack. Verification is on a local clone with `./v3 start` and `./v3 build-static`; the real server stays unverified.
- **Release:** an open PR, merged by the maintainer. Full suite not run; the maintainer runs it.

## Key Risks

- **`font-display: optional` can skip the font on a first visit.** Impact: a slow first load keeps the system font. Early validation: Stage 4 loads a page with an empty cache, then reloads. Mitigation: preload links; the reference doc explains it.
- **Baked pages keep the flag state of their build.** Impact: a flag change reaches baked thread pages only at the next deploy. Early validation: Stage 3 renders a thread with the flag on and off. Mitigation: the flag description says so, as other flags do.
- **Pack files in the web root.** Impact: a pack could serve an unexpected file. Early validation: Stage 1 tests. Mitigation: copy only listed `.woff2` files under `fonts/` that pass the signature and size checks; never copy licences.

## Stage 1

**Estimate: 0.15**

- Goal: `SitePack` reads and checks `Font:` lines, and `pack check` lists fonts and licences.
- Dependencies: none.
- Expected changes: `Font` joins the repeating keys. A line is `family | file | weight | style | licence`. The file is a name under `fonts/` ending `.woff2`. The weight is one number from 1 to 1000, or two separated by a space. The style is `normal` or `italic`. The licence is a file name in the pack's top folder or `fonts/`. Problems, each with its line: a bad shape, a missing font file, no `wOF2` signature, over 512 KB, a missing licence. New `SitePack::fonts(): list<array{family, file, weight, style, licence}>`. `assets()` adds `fonts/<file>` for each font. `scripts/pack_check.php` prints a `Font:` line for each, with its licence. The fixture pack gains `fonts/testsans.woff2`, `fonts/OFL.txt` and one `Font:` line.
- Verification approach: new `SitePackTest` cases cover a good font, the five faults (with line numbers), and the `pack check` output. Run `./v3 test --smoke SitePackTest`.
- Estimate details: driver: five checks with line-numbered messages; uncertainty: low.
- Risks or open questions:
  - Impact: a family name with a quote or brace breaks the CSS that Stage 2 writes.
  - Early warning / validation: a test with such a name.
  - Mitigation: the family must match letters, digits, spaces and hyphens; anything else is a problem.
- Canonical components/API contracts touched: `src/ForumRewrite/SitePack.php` (extended, same parsing loop and problem format); `scripts/pack_check.php` (extended); `tests/fixtures/site_pack/` (extended).

## Stage 2

**Estimate: 0.10**

- Goal: a loaded pack's fonts are served, and v3 writes their @font-face stylesheet.
- Dependencies: Stage 1.
- Expected changes: `ActiveSitePack::publishAssets` already copies everything `assets()` lists, so font files arrive as `pack-<file>.woff2` with no new copy code. It then writes `public/assets/pack-fonts.css`, with one @font-face rule per font: family, weight, style, `font-display: optional` and the fingerprinted font URL. It writes the file only when its content changed. New `ActiveSitePack::fontStylesheet(): ?string` returns `/assets/pack-fonts.css` when the active pack has fonts, else null. New `ActiveSitePack::fontFiles(): list<string>` returns the published font paths for preloading.
- Verification approach: a test loads the fixture pack and checks that the font copy matches the source. It also checks that `pack-fonts.css` names the family, `optional` and a fingerprinted URL, and that no licence file is copied. Run `./v3 test --smoke SitePackTest`.
- Estimate details: driver: writing CSS text safely; uncertainty: fingerprinting a file referenced from inside CSS.
- Risks or open questions:
  - Impact: CSS that names an unfingerprinted URL is cached for a year after a font changes.
  - Early warning / validation: the test checks the URL carries the 12-character hash.
  - Mitigation: build the URL with `AssetFingerprint::fingerprintedPath` after the copy.
- Canonical components/API contracts touched: `src/ForumRewrite/ActiveSitePack.php` (extended; the write follows `publishAssets`' temporary-file-and-rename pattern); `src/ForumRewrite/Host/AssetFingerprint.php` (reused). No existing component writes CSS, so the writer is new.

## Stage 3

**Estimate: 0.15**

- Goal: the "Pack fonts" flag decides whether pages link the fonts.
- Dependencies: Stage 2.
- Expected changes: `FeatureFlagRegistry` gains `PACK_FONTS_ENABLED` (`FORUM_PACK_FONTS_ENABLED`): label "Pack fonts", off, site-mutable, group `EXPERIENCE`, `releasedOn` the ship date. Per CONTRIBUTING, it goes at the end of the Forum experience list. The description says baked pages follow at the next deploy. `TemplateRenderer` passes the stylesheet path and preload paths to `layout.php` only when the flag is on and the pack has fonts. `layout.php` adds the preload links and the stylesheet link beside `theme-stylesheet`. The server decides, so the HTML stays the same for every viewer.
- Verification approach: a test renders `/threads/root-001`, the baked page source, with the flag on and off. On: one stylesheet link and one preload. Off: neither. A built-in site with the flag on: neither. Run `./v3 test --smoke SitePackTest FeatureFlagsBehaviorTest FeatureFlagEvaluatorTest ThemeRegistryTest`.
- Estimate details: driver: the layout change and the baked-page path; uncertainty: low.
- Risks or open questions:
  - Impact: a preload with no `crossorigin` downloads the font twice.
  - Early warning / validation: the test checks the attribute; Stage 4 checks the network.
  - Mitigation: emit `as="font" type="font/woff2" crossorigin`.
- Canonical components/API contracts touched: `FeatureFlagRegistry` (one definition, order list); `src/ForumRewrite/View/TemplateRenderer.php` (extended beside `themeStylesheetPaths`); `templates/layout.php` (extended).

## Stage 4

**Estimate: 0.10**

- Goal: docs, and the Completion Contract run through the ordinary entry points.
- Dependencies: Stage 3.
- Expected changes: `docs/reference/site_pack.md` gains the `Font` key, the folder layout, the four checks, the flag, and the first-visit note. `docs/concepts/site_pack.md` names the key. `docs/plans/README.md` and the ledger are updated.
- Verification approach: replay the known-user faults on copies of the fixture pack: missing file, bad signature, over 512 KB, missing licence. Each makes `./v3 pack check` name the line and exit 1. Start `FORUM_SITE_PACK=tests/fixtures/site_pack ./v3 start`. In headless Chromium, with the flag on and off, record font requests on the board, a thread and About. Also load once with an empty cache, then reload. Run `./v3 build-static` both ways. Run the smoke set and `git diff --check`, and review the whole diff for scope and duplication.
- Estimate details: driver: the browser checks; uncertainty: setting the flag for a local server.
- Risks or open questions:
  - Impact: the fixture font isn't a real typeface, so the browser rejects it and the screenshot proves nothing.
  - Early warning / validation: expected; the check is the request and its 200, not the rendered glyphs.
  - Mitigation: rendered type is checked with the real fonts in the Study Hall pack (Study Hall checklist item 3).
- Canonical components/API contracts touched: `docs/reference/site_pack.md`, `docs/concepts/site_pack.md` (extended).

## Study Checkpoint

2026-12-12; scope v1; R1 (hashes not re-verified); Claude, single exposed rater.

- Step 3 handoff: **0.50 projected total**, reaffirmed. Stage annotations S1 0.15, S2 0.10, S3 0.15, S4 0.10 are independent, not summed into the cycle projection. Not hours; no approval to advance.

## Enhancement Requests

None yet.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
