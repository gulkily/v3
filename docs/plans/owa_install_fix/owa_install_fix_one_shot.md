# The installed app's service worker installs on iPhone — one-shot

Cycle: `v3/owa_install_fix`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](owa_install_fix_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/owa_install_fix`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/owa_install_fix.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.30**

Status: planned on `fix/owa-install`; next permitted action: implement.

Follows: [owa_never_blank](../owa_never_blank/owa_never_blank_step4_implementation_summary.md) (PR #695, merged and deployed 2026-12-18), whose work never ran on the maintainer's phone because of this bug.

## Request and authorization

The maintainer, 2026-12-18 00:02 ET: after reloading the installed app and switching to airplane mode, "it did not work after that." His Offline Reading report (iPhone, iOS 18.7, Safari 26.5): 0 service worker registrations, no caches, every tap since Dec 16 from the network, last registration error "TypeError: Cannot update a null/nonexistent service worker registration".

Claude found the cause and proposed a fix with four parts (below). The maintainer (00:14 ET): "Please go ahead with one shot through to a PR." Excluded: merging, deploying, dependency changes, read-model changes.

Feedback item: none matched (searched "service worker", "launch image", "startup image", "persist"). Related: PF-20261218-F01 (cold launch), which this does not close.

## Diagnosis

Reproduced in WebKit (Playwright 1.x, iPhone user agent) against zenmemes.com from a separate machine: the worker goes `installing` → `redundant`, and `registration.update()` then fails with "newestWorker is null".

1. **The page creates the kept-copy cache before any worker exists.** `nav_cached_copy.js` writes `zenmemes-offline-reader-nav-copy` on page load.
2. **Install takes the update path.** It checks for *any* owned cache, finds that one, and runs the full `refreshOfflineReader` instead of the shell-only first install.
3. **The full refresh saves every asset the offline pages link to,** including the 11 iPhone launch images (`/assets/launch/launch-*.png`). **They answer 404 on zenmemes.com.** Apache serves only files directly in `assets/` (`public/.htaccess`, `assets/[^/]+`), and PHP's fallback does the same (`FrontController::resolveRawPublicAssetPath`). The local dev server (`router.php`) serves subfolders, so every local check passed.
4. **One 404 fails the whole install** (`fetchOfflineResource` throws, `refreshResources` uses `Promise.all`).

The missing launch image is also why iOS shows black at launch.

## Outcome and work type

Application change:

- **Launch images served:** move the 33 launch images (ZenMemes, JetLAG, MIT Rap Club) from `public/assets/launch/` up to `public/assets/` and update `FaviconRegistry`. The access rules stay as they are.
- **An image can't stop the install:** in `refreshResources`, an image (png, jpg, gif, svg, webp, ico) that fails is skipped and named in the worker's console error; stylesheets, scripts, pages and the manifest stay required.
- **First install decided by the reader cache:** the install takes the full-refresh path only when an owned cache other than the kept-copy and asset stores exists.
- **Persistent storage:** in the installed app, once a worker is active, ask `navigator.storage.persist()` once; Offline Reading shows whether storage is persistent. Browser tabs don't ask (Firefox would prompt).

Storage changes: none (no read-model table, column or index).

## Reuse decisions

- Launch image list and paths: `FaviconRegistry::launchImages()`, prefix change only.
- Asset access: the existing Apache rule and `resolveRawPublicAssetPath` already serve top-level `assets/` files; moving the files reuses them, not a new rule.
- Worker refresh: `refreshResources` / `fetchOfflineResource`, extended with per-file tolerance for images.
- Offline Reading checks: `offline_health.js` `setCheck` in the Device section; `sign_in_readout.js` already reads `persisted()` and stays as is.

## Risks

- **High risk: other assets in subfolders.** Impact: the same 404. Validate first: list every `public/assets/` subfolder that pages link to.
- **Skipped images hide a real problem.** Mitigation: the console error names each skipped file; stylesheets and scripts still fail loudly.
- **WebKit replay needs the branch on a server.** Mitigation: replay on the cloud machine with the local dev server if PHP installs there; otherwise worker tests plus Chrome, and the iPhone after deploy.

## Concepts touched

[Kept page copies](../../concepts/kept_page_copies.md): changed (the install no longer mistakes the kept-copy cache for an installed reader).

## Completion conditions

- Worker test: with the kept-copy cache present and no reader cache, install takes the first-install path and activates; on the update path, a 404 image doesn't stop activation, a 404 stylesheet does.
- Layout test: launch images are linked at `/assets/launch-*.png`, and those files exist directly in `public/assets/`.
- WebKit against the branch: the worker reaches `activated`.
- Release: after deploy, the maintainer opens the app once on Wi-Fi, then Offline Reading shows an active worker and saved caches, and airplane mode works.

## Verification plan

`./v3 test --smoke OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest FastNavigationLayoutTest` plus any test touching `FaviconRegistry`; browser checks `owa_launch_bound`, `instant_taps`; WebKit replay on the cloud machine. The full suite is not run (AGENTS.md).

Starting revision: `1103e62` (`main`); branch `fix/owa-install`.
Planning commit: pending.

## Study history

2026-12-18T05:20Z; scope v1; starting revision `1103e62`; reference R1, hashes not re-verified. Claude, single exposed rater (diagnosed the bug before rating). Intake **0.30**.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
