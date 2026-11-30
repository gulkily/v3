# JetLAG HQ site: a `jetlag` site profile and JetLAG theme from jetlagfestival.com

Cycle: `v3/jetlag_site`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [Underground theme](../underground_theme/underground_theme_one_shot.md), [MIT Rap Club About and Underground Dark](../rapclub_about_dark/rapclub_about_dark_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_site_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_site.md)

Extended estimates: disabled

**Cycle estimate: 0.35 (intake)**

Status: planned; next permitted action: implementation on `feat/jetlag-site`.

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

Planning commit: pending.

## Dated execution history

- 2026-11-29: record written.

## Study history

- 2026-11-29 UTC, intake: **0.35**. Claude, single exposed rater.

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5
