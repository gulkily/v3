> **Feature plan:** [Step 1](./pack_fonts_step1_solution_assessment.md) · [Step 2](./pack_fonts_step2_feature_description.md) · [Step 3](./pack_fonts_step3_development_plan.md) · [Step 4](./pack_fonts_step4_implementation_summary.md)

# Pack fonts: a site pack ships its own web fonts behind a feature flag

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/pack_fonts`; standing P2 enrollment ([ledger](../effort_ledger/pack_fonts.md)).

Extended estimates: enabled

**Cycle estimate: 0.45**

Storage changes: none (every option). Fonts live in the pack folder and are copied into `public/assets/` like pack stylesheets; no read-model table, column or index.

## Original Query

From the handoff prompt, 2026-12-12: "v3 Railspike cycle `pack_fonts` (staged unless I say one-shot): a pack may ship .woff2 font files plus their licence files, declared in pack.txt; a feature flag (operator-toggleable, default off) decides whether pages load the pack's @font-face stylesheet; flag off = system font stack, with no font requests. Respect v3 rules: Key: value format, no first-paint change after load, error messages with Details, `./v3 pack check` validates fonts and licences, Storage changes: none expected. The fonts live in the pack, not in v3 (no new v3 dependency); still name this in the plan per the dependency policy."

## Understood Intent

The first user is a private pack for a fan-run study club. It wants two self-hosted fonts, a display face and a body face, with the system font stack as the default. v3 must keep its names neutral and gain no font of its own.

## Problem Statement

`SitePack` copies only theme `.css` files and one `.ico`/`.png` icon into `public/assets/`, so a pack has no way to serve a font file.

## Concepts touched

- All options: [site pack](../../concepts/site_pack.md) (changed: fonts and licences join the pack format); [page theme](../../concepts/page_theme.md) (used: pack themes name the font families).
- Options A and B: [feature flags](../../concepts/feature_flags.md) (changed: one new site-mutable flag).

## Option A — pack.txt declares fonts; v3 writes the @font-face stylesheet

**Estimate: 0.45**
Driver: a new `Font` line type in `SitePack`, a generated stylesheet and the flag. Uncertainty: font loading rules on baked pages.

The pack lists each font file on a `Font:` line in `pack.txt`. Each line names the family, the file under `fonts/`, the weight range, the style and the licence file. `pack check` validates each line: the file exists, starts with the WOFF2 signature, stays under a size cap, and its licence file exists. `ActiveSitePack` copies the font files and writes one `pack-fonts.css` with the @font-face rules. The layout links that stylesheet only while the flag is on. Pack themes name the families in their own `font-family` rules, with the system stack as the fallback.

- Pro: one `Key: value` record, checked line by line with file and line numbers, like every other pack key.
- Pro: v3 controls every @font-face rule, so `font-display` and the asset URLs stay right.
- Con: the pack can't add @font-face features v3 doesn't model, such as unicode ranges.

## Option B — the pack ships its own fonts.css; v3 copies and rewrites it

**Estimate: 0.55**
Driver: reading and rewriting `url()` references in pack CSS. Uncertainty: how much CSS `pack check` must understand.

The pack writes its own @font-face stylesheet and names it in `pack.txt`. v3 copies the stylesheet and the files it references. It rewrites each `url()` to the published name, then links the stylesheet while the flag is on.

- Pro: full CSS freedom for the pack author.
- Con: `pack check` must parse CSS to find files and licences, and errors lose their line meaning.
- Con: a wrong `font-display` can make text change after first paint.

## Option C — fonts as data URIs inside the theme CSS (no v3 change)

**Estimate: 0.05**
Driver: none in v3. Uncertainty: none.

The pack embeds the fonts in `themes/studyhall.css` as base64 data.

- Pro: works today.
- Con: no flag. Every theme load downloads the fonts, which breaks "flag off, no font requests".
- Con: a theme stylesheet of several hundred kilobytes blocks first paint.

## Recommendation

Option A. It keeps the pack format a plain `Key: value` record and gives `pack check` exact line numbers. It also lets v3 choose a `font-display` that obeys the first-paint rule.

**Decisions for you:**
1. `font-display: optional` with a preload link (my suggestion). A first visit on a slow network keeps the system font for that page, and text never shifts after paint. `swap` always shows the font, but text reflows when it arrives.
2. Flag: "Pack fonts" (`FORUM_PACK_FONTS_ENABLED`), site-mutable, off by default, in the Forum experience group next to the theme flags. With no pack, or a pack with no fonts, it does nothing.
3. Licence files: required by `pack check`, kept in the pack, not served (my suggestion). OFL fonts carry their copyright in the file itself.
4. Size cap per font file: 512 KB (my suggestion), as a `pack check` problem rather than a warning.

**Third-party dependencies:** none in v3. The test fixture uses a few bytes with the WOFF2 signature, not a real font. Real fonts live only in the private pack and are approved in that pack's own item. They are Bricolage Grotesque and Inter, both SIL OFL 1.1, from their upstream releases.

**Vertical-slice viability:** with the test pack and the flag on, `./v3 start` serves pages that link `pack-fonts.css`, and the fixture font loads from `/assets/`. With the flag off, pages carry no font link and make no font request. `./v3 pack check` fails with a line number for a missing file, a missing licence or a non-WOFF2 file.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Revised Direction

From Ilya, 2026-12-12: "approved step 1" (Option A). The four decisions got no separate answers, so the suggestions stand and Step 2 states them as requirements, open to change there: `font-display: optional` with a preload link; the "Pack fonts" flag (`FORUM_PACK_FONTS_ENABLED`), site-mutable, off by default, in the Forum experience group; licence files required in the pack and not served; a 512 KB cap per font file. Third-party dependency delta in v3: none.

*— Revised by Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Enhancement Requests

None yet.

## Study Checkpoint

2026-12-12; scope v1; starting revision `cd70586d2`; R1 (hashes not re-verified); P2 standing enrollment. Claude, single exposed rater. Intake written after inspecting `SitePack`, `ActiveSitePack`, `ThemeRegistry::stylesheetPaths`, `layout.php` and `FeatureFlagRegistry`, so it is not pristine.

- Intake and Step 1 handoff: **0.45 projected total**, Option A (Option B 0.55, Option C 0.05; not additive). These are not hours or measured labor, and they give no approval to advance.
- Ledger entry added with the Step 1 approval commit.
