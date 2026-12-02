# JetLAG HQ home-screen icon and name — one-shot

Cycle: `v3/jetlag_app_icon`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [App icons](../app_icons/app_icons_one_shot.md), [JetLAG HQ site](../jetlag_site/jetlag_site_one_shot.md).

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_app_icon.md)

**Cycle estimate: 0.08 (intake)**

Status: implemented and verified locally; PR pending; next action: maintainer review, merge, deploy, and re-adding JetLAG HQ to an iPhone home screen.

## Original request

2026-12-02, in chat: "When I add Jetlag HQ as a home screen app on my iPhone, it has just the letter B as the icon and the word board as the default app name. Can we improve on this, please?"

Feedback items: none match (searched `docs/feedback/items/` for jetlag, home screen, app icon; PF-20261118-F03 covered ZenMemes' icons only).

## Authorization

A clear, small request from the maintainer with an obvious fix following the App icons precedent; one-shot through an open PR. Excluded: merge, deployment, the manifest's `background_color` (shared by all sites), icons for other sites.

## Cause

- Icon: `FaviconRegistry::APP_ICONS` had art only for the `zenmemes` slot, so JetLAG HQ pages had no `apple-touch-icon` and iOS drew a letter tile from the name.
- Name: the maintainer uses Firefox on iPhone. The profile's app name ("JetLAG HQ") reaches the manifest and the `apple-mobile-web-app-title` meta, but the Add to Home Screen name Firefox offers comes from the page `<title>`, which on the board was "Board".

## Outcome and work type

Application change.

- JetLAG HQ gets 180/192/512 px app icons (the favicon's patchwork gem, drawn fresh at full size on the festival's cream paper, gem inside the maskable safe zone) and its own 11 iPhone launch images (the gem on the manifest background), instead of none.
- Launch images become per-slot (`launch` prefix in `APP_ICONS`), so a site with app icons never borrows ZenMemes' Z launch screens.
- The board's page `<title>` is the site's app name ("JetLAG HQ", "ZenMemes") instead of "Board", on every forum site; the nav label stays "Board". QDB titles unchanged.

## Verification

- `./v3 test --smoke LocalAppSmokeTest::testPublicLayoutRegistersTheNormalNavigationOfflineWorker LocalAppSmokeTest::testFrontControllerDerivesManifestAndWorkerFromTheActiveProfile FastNavigationLayoutTest SiteProfileRegistryTest`: 514 of 514. The manifest test now checks, per profile, that JetLAG HQ has its own touch icon, manifest PNGs and launch images at their stated sizes; the layout test checks the board title is the app name.
- Icons render-checked by eye (512 px icon, a launch screen preview).
- Not checkable here: a real iPhone install in Firefox and Safari (needs deployment). Full suite not run.

## Notes

- Icons come from a scratch script (gem vector from `--jl-gem` in `theme-jetlag.css`, 4x supersampled); the PNGs are committed, the script is not, as with the ZenMemes icons.
- iPhone keeps a home-screen icon's name and image from when it was added: remove and re-add JetLAG HQ after deploying.
