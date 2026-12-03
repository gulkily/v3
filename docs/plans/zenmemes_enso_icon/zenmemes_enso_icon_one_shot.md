# ZenMemes ensō icon — one-shot

Cycle: `v3/zenmemes_enso_icon`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [App icons](../app_icons/app_icons_one_shot.md), [JetLAG HQ home-screen icon](../jetlag_app_icon/jetlag_app_icon_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/zenmemes_enso_icon.md)

**Cycle estimate: 0.08 (intake; scored after inspecting the icon paths and the JetLAG precedent, so not fully prospective)**

Status: planned; next permitted action: implementation.

## Original request

2026-12-03, in chat: "let's make a new icon for zenmemes, please, since the letter z currently carries loaded meaning, you can take it all the way to a PR unless you have questions"

Feedback items: none match (searched `docs/feedback/items/` for favicon, app icon, logo, letter Z; PF-20261111-B02 and PF-20261118-F03 covered earlier redraws of the Z).

## Authorization

The maintainer asked for a new ZenMemes icon carried through to an open PR. Excluded: merge, deployment, icons for other site profiles (plain, chouse, qdb, mitrapclub, jetlag), the manifest's shared `background_color`, fingerprinting or renaming icon paths.

## Outcome and work type

Application change (assets only). The ZenMemes mark becomes an ensō: one brush circle, cream on the existing slate tile, heavy where the brush lands at lower left, thinning into a gold tail that runs just inside its start so it reads closed (not a letter C or a loading spinner). The gold carries over from the old icon's glow.

Redrawn in place, same paths and sizes:

- `public/favicon.ico` (16, 32, 48 px, PNG entries as before; 16 and 32 px are a plain heavier ring so the shape survives tab size).
- `public/assets/app-icon-180.png`, `-192.png`, `-512.png` (full-bleed slate; mark inside the maskable safe zone).
- The 11 ZenMemes iPhone launch images in `public/assets/launch/launch-*.png` (120 pt icon centred on the cream manifest background, now with rounded corners like a home-screen icon).

## Approach and risks

- Same paths, so `FaviconRegistry`, layouts, the manifest, docs builds, static artifacts and the push notification icon need no code change. Only the registry comment ("ZenMemes' Z") and live docs that describe the mark change.
- Caching: assets are served `max-age=300`; the offline service worker serves `/favicon.ico` and `/assets/` cache-first and refetches them when its revision changes (any deploy that changes a fingerprinted asset). iPhone keeps a home-screen icon from when it was added: remove and re-add after deploying.
- Art comes from a scratch script (Pillow, 4x supersampled), not committed, as with the earlier ZenMemes and JetLAG icons.

## Reuse decisions

Reuse `FaviconRegistry::APP_ICONS['zenmemes']` paths and `LAUNCH_SCREENS` sizes unchanged; reuse the old icon's slate (#1f2937) and the manifest cream (#f4f1e8). No new component.

## Completion conditions

A ZenMemes page's tab icon, apple-touch-icon, manifest icons and launch images all show the ensō; no Z remains in ZenMemes icon assets; the tests that check the icon files and links still pass.

## Concepts touched

[Presentation slots](../../concepts/presentation_slots.md) and [site profile](../../concepts/site_profile.md): used unchanged (favicon slot choices and paths unchanged).

## Verification and recovery plan

- `./v3 test --smoke PresentationSlotRegistryTest LocalAppSmokeTest::testFrontControllerDerivesManifestAndWorkerFromTheActiveProfile FastNavigationLayoutTest` (favicon sizes, manifest PNG sizes, launch images).
- Check by eye: 512 px icon, favicon at 16/32/48 on light and dark tab strips, a launch image.
- Not checkable here: real iPhone install (needs deployment). Full suite not run.

Starting revision and branch: `4fb7af047` on `main`; branch `feat/zenmemes-new-icon`.

Planning commit: pending.

## Execution history

- 2026-12-03: Disclosed order: draft assets were generated in the working tree while settling the design, before this plan was written. They were stashed, this plan committed, then restored; nothing was committed before the plan.
- 2026-12-03: First draft (an open ring with a gap at upper right) read as a letter C / loading spinner; redrawn as a closed ensō whose tail overshoots inside its start. Dry-brush streaks tried and dropped (looked mechanical, grey at small sizes).
