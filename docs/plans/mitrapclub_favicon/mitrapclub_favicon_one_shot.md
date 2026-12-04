# MIT Rap Club favicon and home-screen icon — one-shot

Cycle: `v3/mitrapclub_favicon`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [JetLAG HQ home-screen icon](../jetlag_app_icon/jetlag_app_icon_one_shot.md), [Site favicons](../site_favicons/site_favicons_step4_implementation_summary.md).

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/mitrapclub_favicon.md)

**Cycle estimate: 0.06 (intake)**

Status: implemented and verified locally; PR #551 open; next action: maintainer review, merge, deploy.

## Original request

2026-12-04, in chat: "mitrapclub.com needs a favicon for the site, please take it to pr"

Feedback items: none match (searched `docs/feedback/items/` for favicon, icon, mitrapclub; PF-20261111-B02 is ZenMemes' favicon).

## Authorization

A clear, small request from the maintainer with an obvious approach following the JetLAG HQ precedent; one-shot through an open PR. Excluded: merge, deployment, the manifest's shared `background_color`, other sites' icons.

## Cause

`favicon-mitrapclub.ico` was a placeholder from the site_favicons stage-3 test (commit 759bc7dbc): a cream "Z" on navy, ZenMemes' letter, not the club's. The `mitrapclub` slot had no `APP_ICONS` entry, so a home-screen install got a letter tile and no launch images.

## Outcome and work type

Application change (assets plus registry entry).

- The favicon is the cypherposium cube from the Underground wordmark (the same hand-drawn path as the `.site-brand .eyebrow::before` mask in `theme-underground.css`), in the flyer's ultramarine `#2b2fd6` on a lavender paper `#d9d6ec` tile. The ICO holds 16, 32 and 48 px, each rendered at its own size; 16 px drops the hidden back edges so it stays a clean cube.
- MIT Rap Club gets 180/192/512 px app icons (the cube on lavender paper, inside the maskable safe zone) and its own 11 iPhone launch images (the icon on the manifest background), registered in `FaviconRegistry::APP_ICONS`.
- Reuse: no new component; the existing favicon slot, `APP_ICONS` and per-slot launch prefix carry it.

## Verification

- `./v3 test --smoke` (includes `LocalAppSmokeTest::testFrontControllerDerivesManifestAndWorkerFromTheActiveProfile`, now also checking MIT Rap Club's touch icon, manifest PNGs and launch images at their stated sizes): 502 of 502.
- Icons render-checked by eye at 16/32/48 px on dark and light tab strips, the 512 px icon, and a launch screen.
- Not checkable here: a real browser tab on mitrapclub.com and an iPhone install (need deployment). Full suite not run.

## Notes

- Icons come from a scratch script (cube path from `theme-underground.css`, rendered with rsvg-convert); the files are committed, the script is not, as with the ZenMemes and JetLAG icons.
- Assets revalidate after 5 minutes, so open tabs pick up the new favicon soon after deploy; an iPhone home-screen icon added before keeps the old art until removed and re-added.
