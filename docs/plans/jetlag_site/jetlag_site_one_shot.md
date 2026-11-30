# JetLAG HQ site: a `jetlag` site profile and JetLAG theme from jetlagfestival.com

Cycle: `v3/jetlag_site`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [Underground theme](../underground_theme/underground_theme_one_shot.md), [MIT Rap Club About and Underground Dark](../rapclub_about_dark/rapclub_about_dark_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_site_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_site.md)

Extended estimates: disabled

**Cycle estimate: 0.35 (intake)**

Status: implemented and verified locally; PR pending; next permitted action: maintainer review.

## Original request

2026-11-29, in chat: "we're making a new website called jetlaghq.com, affiliated with jetlagfestival.com. can you please make a new design and site id based on that website"

Feedback items: none match (searched `docs/feedback/items/` and `docs/plans/` for jetlag).

## Authorization

A request for a new design and a new site ID with a clear boundary, following the same path as the `mitrapclub` site and its Underground theme. This record authorizes building them on a branch through an open PR. Names (`jetlag` site ID, "JetLAG HQ", themes JetLAG and JetLAG Night) are Claude's choices and easy to change. Excluded: hosting jetlaghq.com (DNS, vhost, instance data), site copy beyond a short About, the festival's own fonts (Veld, Newake, Space Mono via Typekit/Webflow) or artwork in the repo, merge and deployment.

## Outcome and work type

Application change.

- Site profile `jetlag`: display and app name "JetLAG HQ", default theme JetLAG, short About (what JetLAG is, link to jetlagfestival.com, festival Instagram and Facebook), Eastern calendar days, own browser namespace, editorial copy (busy page) and favicon.
- Theme JetLAG (light), from the festival site: cream paper (`#f8f5ed`), navy hand-lettered ink (sampled from the wordmark, about `#2d3142`), faceted patchwork accents in the site's marigold `#eeb067`, coral `#db6b5d`, periwinkle `#849fd4`, sage `#597b6c` and lavender `#d1cfdf`; the site's thick black footer rule and arrow-bracket labels (↷ … ↶) as chrome motifs.
- Theme JetLAG Night (dark), sharing the stylesheet: the patchwork on black, as in the festival's night-stage art.

Allowed paths: `public/assets/theme-jetlag.css`, `public/assets/favicon-jetlag.ico`, `ThemeRegistry`, `SiteProfileRegistry`, `PresentationSlotRegistry`, `FaviconRegistry`, `ProfilePresentationContent`, their tests, `public/assets/theme-nav-icons.css` only if an icon set needs it, this folder, the plans index and the ledger.

## Approach and risks

- Type without new assets: the festival's faces are licensed webfonts. Display uses a hand-lettered-leaning stack ("Chalkboard SE", "Comic Neue", "Marker Felt", system rounded), body uses system sans, labels use `ui-monospace` to echo Space Mono. Risk: the stack differs by platform. Accepted; a self-hosted face needs dependency approval.
- Patchwork with CSS only: faceted quads drawn as inline SVG data URIs (no image files), in the page margins and as thin strips; cards stay solid cream so text reads calmly.
- Contrast: navy on cream and on the card, ink on marigold/coral buttons, and Night's light ink on black must pass AA; compute and record.
- Default theme wiring: a profile's default comes from its `brandedStylesheet` slot when that slot isn't `site` (Underground's discovery), so the slot gains a `jetlag` choice.
- Static artifacts: baked pages carry the theme allow-list; deploy needs `php scripts/build_static_artifacts.php`.

## Reuse decisions

Profile reuses existing fields only (`about: short`, `editorial`, `brandedStylesheet`, `favicon`, `calendarTimeZone`, `appName`). Theme follows `theme-underground.css`: one stylesheet, shared variable block, dark partner via `'stylesheet' => 'jetlag'` and `COUNTERPARTS`, scoped `:is()` selectors, mask-drawn margin art, Polaroid-style gallery pattern adapted. No script, no flag. No new slot types or templates.

## Completion conditions

`FORUM_SITE_ID=jetlag` serves JetLAG HQ in the JetLAG theme at first paint; Night selectable and paired in the menu; About shows the short copy and links; favicon served; readable at 380px and 1280px; focus visible; other profiles and themes unchanged. Release condition: an open PR.

Concepts touched: [page theme](../../concepts/page_theme.md), used unchanged.

## Verification and recovery plan

`./v3 test --smoke ThemeRegistryTest SiteProfileRegistryTest PresentationSlotRegistryTest ProfilePresentationContentTest ThemeCatalogPageTest PreferencesPageTest NavIconSetsTest LocalAppSmokeTest`; local server with `FORUM_SITE_ID=jetlag`, Chrome screenshots at 1280px and 380px (board, a thread, About), both themes. Full suite not run. Recovery: the profile, theme and favicon are additive; removing the `jetlag` profile entry returns everything else to today's state.

Starting revisions and branch: `origin/main` `62c882c7e`; branch `feat/jetlag-site`.

Planning commit: `e7e40fb86` (record, debug log and index only).

## Dated execution history

- 2026-11-29: record written; planning commit `e7e40fb86`.
- 2026-11-29: profile `jetlag` added (JetLAG HQ; `about: short`, `editorial: jetlag`, `brandedStylesheet: jetlag`, `favicon: jetlag`; Auto/System maps to JetLAG and JetLAG Night). Slot choices extended in `PresentationSlotRegistry`; favicon path in `FaviconRegistry`; editorial entry (busy copy, short About, festival site, Instagram, Facebook) in `ProfilePresentationContent`.
- 2026-11-29: `theme-jetlag.css` written: hand-lettered name with a faceted gem, patchwork wristband strip under the header, ink-outlined cards with hard offset shadows and a rotating patchwork tab on thread and post cards, typewriter-caps nav and buttons, marigold active patches and submits, coral focus ring, ↷ ↶ around card subheadings, faceted ground mosaics in the bottom margin corners (1180px and up). All art is generated SVG in data URIs (script outside the repo); no festival artwork or fonts are shipped.
- 2026-11-29: `favicon-jetlag.ico` drawn (original faceted gem in the festival palette, 16/32/48).
- 2026-11-29, discovery: the theme storage key for a profile is `forum-<namespace>-theme` (`forum-jetlag-theme`), not `zenmemes-theme` as the theme guide says.
- 2026-11-29, correction: first render missed the card tabs (board cards are `.thread-card`, not `.post-card`); widened the selector. Reaction buttons (Like, Flag) looked cramped inside the 2px outline; added padding on `.thread-reaction-button`. Rounded the right-hand mosaic's silhouette.
- 2026-11-29: three tests that list every profile or theme pair updated (`ThemeRegistryTest` menu pairs, `SiteProfileRegistryTest` app names, `ProfilePresentationContentTest` short About).

## Verification

- `./v3 test --smoke ThemeRegistryTest SiteProfileRegistryTest PresentationSlotRegistryTest ProfilePresentationContentTest ThemeCatalogPageTest PreferencesPageTest NavIconSetsTest LocalAppSmokeTest`: 526 run, 526 passed. Full suite not run.
- Local server `FORUM_SITE_ID=jetlag ./v3 start`, Chrome via playwright-core: `/threads/`, a thread page and `/about/` at 1280px, board and thread at 390px, in both JetLAG and JetLAG Night. `data-default-theme="jetlag"`, favicon link `/assets/favicon-jetlag.ico`, allow-list includes `jetlag` and `jetlagnight`.
- Contrast (WCAG): light ink on card 12.68, link 7.56, link hover 6.20, meta 6.43, ink on marigold 6.78; Night ink on card 14.36, link 8.98, hover 8.17, meta 7.92, dark text on marigold 9.91; coral focus ring on paper 3.07 (UI 3:1).
- Limitation: this box has none of the hand-lettered faces, so screenshots show the system sans fallback. Macs and iPhones get Chalkboard SE, Windows gets Segoe Print; Android and Linux fall back to the system face.
- Recovery: remove the `jetlag` profile entry; the stylesheet, favicon and registry lines are additive.

## Final review

Diff checked: only the allowed paths changed; no forked stylesheet or template; existing profiles, themes and the zenmemes allow-list unchanged. No nav icon change needed (no new destination).

## Outcome

Delivered: site ID `jetlag` (JetLAG HQ) with the JetLAG theme by default and JetLAG Night as its menu partner and dark Auto choice; short About with festival links; own favicon. To run it: `FORUM_SITE_ID=jetlag` on the jetlaghq.com instance, then `php scripts/build_static_artifacts.php`. Not done (outside this cycle): hosting jetlaghq.com, home-screen app icons, a self-hosted display face, JetLAG-specific site copy beyond the short About.

Commit/merge/publication status: completion commit pending at writing; PR to follow; not merged or deployed.

## Study history

- 2026-11-29 UTC, intake: **0.35**. Claude, single exposed rater.
- 2026-11-29 UTC, closeout: scope unchanged; assessment **0.35**. Maintainer judgment pending; measured time unknown.

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5
