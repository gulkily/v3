> **Feature plan:** [Step 1](./pack_fonts_step1_solution_assessment.md) · [Step 2](./pack_fonts_step2_feature_description.md) · [Step 3](./pack_fonts_step3_development_plan.md) · [Step 4](./pack_fonts_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./pack_fonts_debug_log.md)

Effort study: `railspike-effort` / `v3/pack_fonts`; [cycle ledger](../effort_ledger/pack_fonts.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.50**

Step 1 approved and committed in `ec5bb6475`.

Storage changes: none. Fonts are files in the pack, copied into `public/assets/` like pack stylesheets. No read-model table, column or index changes.

## Problem

A site pack can ship theme stylesheets and an icon, but no font files. A pack that wants its own typefaces must either load them from another host or give them up.

## Concepts touched

- [Site pack](../../concepts/site_pack.md): `Font` lines, font files and licence files join the pack format (changed).
- [Feature flags](../../concepts/feature_flags.md): one new site-mutable flag, "Pack fonts" (changed).
- [Page theme](../../concepts/page_theme.md): pack themes name font families in their own rules (used unchanged).

## User stories

- As a pack author, I want to list my fonts and their licences in `pack.txt`, so that my site uses its own typefaces with no outside host.
- As an operator, I want a flag that turns pack fonts on and off, so that I can fall back to the system fonts with no deploy.
- As a visitor, I want text that doesn't jump after the page appears, so that reading starts at once.
- As an operator, I want `./v3 pack check` to catch a missing font or licence, so that a typo shows up as a line number.

## Core requirements

1. A `Font:` line in `pack.txt` names the family, the `.woff2` file under `fonts/`, the weight (one number or a range), the style (normal or italic) and the licence file. `pack check` fails the pack, with file and line, when one of these is true: the font file is missing, it lacks the WOFF2 signature, it is over 512 KB, or its licence file is missing.
2. With the "Pack fonts" flag (`FORUM_PACK_FONTS_ENABLED`) on, every page links one v3-written font stylesheet. Each @font-face rule uses `font-display: optional`, and each font file gets a preload link. The flag is site-mutable, off by default, in the Forum experience group, with a `releasedOn` date.
3. With the flag off, pages carry no font stylesheet or preload link, so the browser requests no font. Pack themes then fall back to the system stack that their own `font-family` rules name.
4. Text never changes typeface after first paint. Licence files stay in the pack and are not copied to `public/assets/`.
5. A built-in site, or a pack with no `Font` lines, looks and behaves exactly as today with the flag on or off.

## Delivery scope

Application change: the pack reader, the asset copy, the font stylesheet, the layout links, the flag, `pack check` output, a test fixture font and docs. The docs cover the `Font` key in the site pack reference, the concept entry and the flag description. The fixture is a few bytes with the WOFF2 signature, not a real font. Third-party dependency delta in v3: none. The Study Hall pack's real fonts belong to item 3 of the Study Hall checklist, outside this cycle.

## Completion boundary

- **Normal entry:** add `Font` lines to a pack, run `./v3 pack check`, then turn the flag on in Tools → Feature flags.
- **End-to-end:** with the fixture pack and the flag on, pages link the font stylesheet and preload its file, and the file is served from `/assets/`. With the flag off, neither link appears.
- **Recovery:** a bad `Font` line makes `pack check` name the line; a server with that pack shows `plain` with the problem in Tools Details, as for any pack mistake. Turning the flag off removes the fonts on the next live page.
- **Release:** open PR, merged by the maintainer.

## Known user or environment

The first user is Ilya, adding Bricolage Grotesque and Inter to the Study Hall pack on a server not yet chosen. Failure to handle: a misnamed file or a forgotten licence. Next action: run `./v3 pack check` over SSH, fix the named line, and pull again. Evidence: `pack check` lists both fonts, and the page loads them with the flag on and skips them with it off. This cycle verifies on a local clone with the fixture pack and reports the real server as unverified.

## Risks

1. **`optional` can skip the font on a first visit.** Impact: on a slow first load, the page keeps the system font, which looks like a bug. Earliest validation: a local load with an empty cache, then a reload. Mitigation: preload links; the reference doc says so.
2. **Baked pages keep the flag state of their build.** Impact: turning the flag on or off reaches baked pages only at the next deploy. Validation: `./v3 build-static` with the flag both ways. Mitigation: the same rule as other flags; the flag description says so.
3. **Pack files in the web root.** Impact: a pack could serve an unexpected file. Mitigation: copy only listed `.woff2` files that pass the signature and size checks.
4. **A stale font stylesheet after `git pull`.** Impact: pages name a font file that changed. Mitigation: rewrite the stylesheet only when its content changes, and fingerprint its URLs like other assets.

## Shared component inventory

- `SitePack` (`src/ForumRewrite/SitePack.php`): extended with `Font` lines, checks and font assets.
- `ActiveSitePack::publishAssets`: reused to copy font files; extended to write the font stylesheet. No existing component generates CSS, so this is new.
- `AssetFingerprint` and `TemplateRenderer::assetPath`: reused for the stylesheet and font URLs.
- `templates/layout.php`: extended with the stylesheet link and preloads, decided on the server from the flag. This keeps server HTML static.
- `FeatureFlagRegistry`: one new definition; `FeatureFlagsBehaviorTest` covers order and date.
- `scripts/pack_check.php`: extended to list fonts and licences.
- `public/.htaccess` and `service_worker.js`: reused unchanged; both already handle `.woff2` under `/assets/`.

## User flow

1. Pack author adds `fonts/`, licence files and `Font` lines, then runs `./v3 pack check`.
2. Operator pulls the pack on the server and turns on "Pack fonts".
3. Visitors see the pack's typefaces; with the flag off they see system fonts.

## Success criteria

- `pack check` passes on the fixture pack and lists its font and licence. Broken copies fail with a line number for each of four faults: missing file, bad signature, over the cap, missing licence.
- Flag on: the board, a thread and About link the font stylesheet and preload; the font file answers 200. Flag off: no font link or request.
- Smoke set, `SitePackTest`, the feature flag tests and the theme tests pass. Full suite not run.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Enhancement Requests

None yet.

## Study Checkpoint

2026-12-12; scope v1; R1 (hashes not re-verified); Claude, single exposed rater.

- Step 2 handoff: **0.50 projected total**, up from 0.45. Reason: new understanding. Preload links and the baked-page check add work Step 1 didn't count. Not hours; no approval to advance.
