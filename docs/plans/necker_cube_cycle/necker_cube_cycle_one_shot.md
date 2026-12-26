# Necker cube and Underground-only theme button (MIT Rap Club) — one-shot

Cycle: `v3/necker_cube_cycle`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Predecessors: [MIT Rap Club favicon](../mitrapclub_favicon/mitrapclub_favicon_one_shot.md), [chalkboard theme](../mitrapclub_chalkboard_theme/mitrapclub_chalkboard_theme_one_shot.md).
Debug mode: enabled ([log](necker_cube_cycle_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/necker_cube_cycle`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/necker_cube_cycle.md))

**Cycle estimate: 0.06**

Storage changes: none.

Status: implemented; next permitted action: maintainer review.

## Original request

2026-12-25, in chat (maintainer): "for the mit rap club themes, please make these 2 enhancements as 1-shot:
- for the cube element anywhere it's used, make it a necker cube, with all lines equal thickness and color
- for the themes, unless in clicking the down arrow, i want the main (round) theme selector button to only cycle between the underground light/dark themes"

Feedback items: none match (searched `docs/feedback/items/` for underground, cube, theme cycle/button).

## Authorization

Explicit one-shot authorization, through an open PR. Excluded: merge, deployment, other sites' theme button or icons.

## Outcome and work type

Application change (CSS art, image assets, one site-profile setting).

- Every cube is a Necker cube: two equal squares joined by four parallel edges, all twelve lines the same thickness and colour, no hidden-edge weight. Places: the wordmark mask and the margin notes in `theme-underground.css`; the MIT Rap Club favicon (16/32/48), three app icons and eleven launch images.
- On the `mitrapclub` site the round button goes between Underground and Underground Dark only. From any other theme (picked in the arrow menu) it goes to Underground first. The arrow menu still lists every theme. Other sites are unchanged.

## Approach and reuse

- A theme can already stay out of the round button: `'cycle' => false` renders `data-theme-cycle="skip"`, which `nextTheme()` honours. A new optional site-profile setting `cycleThemes` marks every other theme that way for one site. No new markup.
- `nextAppearance()` steps through LCD's palettes before leaving LCD; it must not when the site leaves LCD out of the cycle.
- `SiteProfileRegistry::validate()` checks the setting names permitted explicit themes, like `autoThemes`.
- Icons are redrawn from the same paper and ink; file names and `FaviconRegistry` stay the same.

Risks: at 16 px twelve lines may blur together, so that size is drawn on whole pixels and looked at. Cached server HTML keeps the old button until it is rendered again.

Concepts touched: Site profile (`docs/concepts/site_profile.md`), changed: `cycleThemes`.

## Completion conditions

- mitrapclub: round button Underground → Underground Dark → Underground, and Underground from any other theme including LCD; label names the right next theme; arrow menu unchanged.
- Another site's round button is unchanged.
- No cube art with two line weights remains.

## Verification plan

`theme_exit.cjs` and `SiteProfileRegistryTest` / `ProfileThemePresentationTest` cases; `./v3 test --smoke` with the theme test classes; a real-browser pass on a local mitrapclub server, desktop and phone width, both themes; icons viewed at real size. Full suite not run.

Starting revision and branch: `feature/rap-club-necker-cycle` from `origin/main` `c87696d`.
Planning commit: `5c8da2d`.

## Dated execution history

- 2026-12-25: cube art redrawn as two offset squares and four parallel edges in one stroke weight; margin notes keep the chalk filter. The favicon's 16 px version now keeps all twelve edges, on whole pixels.
- 2026-12-25: `cycleThemes` added; `theme_exit.cjs` covers the pair and LCD, and failed before the `theme_toggle.js` change.
- 2026-12-25: the maintainer sent a screenshot of the margin cube mid-task, with its two line weights; already in scope.

## Outcome and verification

- Smoke set plus `ThemeToggleScriptTest`, `SiteProfileRegistryTest`, `ProfileThemePresentationTest`, `ThemeRegistryTest`, `ThemeCatalogPageTest`, `SitePackTest`: 575 run, 575 passed. Full suite not run.
- Chromium, local `mitrapclub` site, 1300 and 375 wide: the round button goes Underground, Underground Dark, Underground; from LCD, Word 97, Bubblegum, Auto and MIT Rap Club it goes to Underground. The arrow menu lists all 18 themes. No page errors.
- Cubes looked at in both themes' margins, the wordmark, favicon sizes, the 512 px icon and a launch image.
- Not verified: mitrapclub.com itself and an installed iPhone icon. A home-screen icon added earlier keeps the old art until it is re-added.

Commit/merge/publication status: completion commit on `feature/rap-club-necker-cycle`; not merged or deployed.

## Study history

- 2026-12-25 UTC, intake: **0.06** whole cycle. Exposure: theme script, menu template, registries and icon files were read before the estimate. Claude, single exposed rater.
- 2026-12-25 UTC, execution entry: **0.06** reaffirmed.
- 2026-12-25 UTC, closeout: retrospective scope assessment **0.06**. Maintainer judgment pending; measured time unknown.

*Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
