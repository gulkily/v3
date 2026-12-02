Cycle: `v3/private_site_app_parity`; Mode: one-shot; Record/index: this file, [debug log](./private_site_app_parity_debug_log.md), [ledger](../effort_ledger/private_site_app_parity.md). Predecessor: [private_site_offline](../private_site_offline/private_site_offline_step4_implementation_summary.md) (PR #529, merged).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/private_site_app_parity`; [host ledger](../effort_ledger/private_site_app_parity.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.20**

Status: implementation complete, PR open; phone check pending deploy. Planning commit `f0a8d63`.

## Original request

The maintainer, 2026-12-02 16:35 ET, on JetLAG HQ installed from Safari: "for some reason when i'm using it on ios homescreen app installed from safari, every link i click opens in an in-app browser which has an x button and a safari button and two other buttons" / "this was the case before too". Claude traced it to the layout not linking the manifest on private sites, then listed the other features private sites turn off. The maintainer, 16:40 ET: "yes, let us do that please. we already merged 529. please also log a task for optimizing the off on purpose features"

## Authorization

One-shot through an open PR for: the manifest and launch images, reopening where you left off (`OWA_RESUME`) and instant launch (`OWA_INSTANT_LAUNCH`) on approved-members-only sites; plus a backlog item for the deliberately disabled ones (high-traffic mode, static pages, tour snapshots, static docs, direct image serving). Excludes implementing those, merge, deploy and the phone check.

## Outcome and work type

Application change. On a private site the installed app covers the whole site (links stay in the app), and resume and instant launch follow their flags as on public sites.

## Approach and risks

- Remove the three `APPROVED_MEMBERS_ONLY` exclusions: manifest + launch images in `templates/layout.php`, `owaResumeEnabled` and `owaInstantLaunchEnabled` in `TemplateRenderer`. Both features were excluded only because the manifest was ("rendered only where the manifest is linked", `owa_resume_one_shot.md`).
- Risk: instant launch keeps member pages on the device. The worker keeps only `ok`, unredirected, same-origin responses (so never the Lobby or a 401), and sign-out already deletes the site's caches, nav copies included (private_site_offline Stage 5). An expired session keeps them, as agreed for offline reading.
- Risk: `/manifest.webmanifest` must load for a signed-out visitor, since iOS fetches it when adding to the home screen. Checked: jetlaghq.com answers 200 today (served by `FrontController` before the members' gate). The manifest holds only the name, icons and start page.
- iPhone reads the manifest only when the app is added: the maintainer must remove and re-add JetLAG HQ.

## Concepts touched

Private site (approved-members-only), installed app (owa), app manifest. No inventory changes.

## Reuse

`BrowserRuntimeAssetRenderer::manifest()`, `FaviconRegistry::launchImages()`, `owa_resume` inline script, `nav_cached_copy.js` and the worker's nav-copy path, all unchanged.

## Verification plan

Update `LocalAppSmokeTest::testPrivateLayoutRegistersTheWorkerWithoutOfflineLinks` to expect the manifest, launch images and both features with their flags on; a signed-out request for the manifest on a private site returns it. `./v3 test --smoke` with the changed tests; `owa_instant_launch.mjs`, `owa_resume.mjs`. Full suite not run. Phone replay pending deploy.

## Study checkpoint

2026-12-02T21:42Z — Intake and projected total **0.20**, single exposed Claude rater (diagnosis preceded the cycle). Baseline `f9c559c`, R1/P2.

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Execution record

- 2026-12-02: planning committed as `f0a8d63` (it also carried the ledger file, which the one-shot rule keeps for the completion commit; disclosed, not amended).
- Changes:
  - `templates/layout.php`: manifest and launch images linked on private sites.
  - `src/ForumRewrite/View/TemplateRenderer.php`: `owaResumeEnabled` and `owaInstantLaunchEnabled` follow their flags alone.
  - `tests/LocalAppSmokeTest.php`: `testPrivateLayoutRegistersTheWorkerWithoutOfflineLinks` became `testPrivateLayoutIsAnInstallableAppWithoutOfflineLinks`: with the private flag and both feature flags on, the Lobby links the manifest and launch images, renders the resume script and `data-owa-instant-launch="1"`, still has no `/offline/` link; a cookie-free `FrontController` request for the manifest returns it with `"scope": "/"`.
  - Backlog: [PF-20261202-F03](../../feedback/items/PF-20261202-F03.txt) for members-checked fast paths (high-traffic, static pages, tour snapshots, static docs, direct images); feedback index regenerated.
- Discovery: `Application` alone gates the manifest on a private site; it is served by `FrontController` before the gate, which is what production does (jetlaghq.com answered 200 signed out).

## Verification

- `./v3 test --smoke LocalAppSmokeTest::testPrivateLayoutIsAnInstallableAppWithoutOfflineLinks FastNavigationLayoutTest FeatureFlagEvaluatorTest OfflineNavigationWorkerTest`: 522 passed, 0 failed.
- Browser (Chrome headless): `owa_instant_launch`, `owa_resume`, `push_preferences` pass.
- `./v3 feedback check`: 0 problems.
- Full suite not run.
- Final diff review: three exclusions removed, no other behaviour; no dependency or nav-icon changes; no UI copy added.

## Outcome and limitations

- **Pending (unverified):** the reported iPhone behaviour. After Deploy now on jetlaghq.com, delete the JetLAG HQ home-screen icon and add it again from Safari (iPhone reads the manifest only when adding), then check that links stay in the app.
- Instant launch on a private site keeps member pages on the device until sign-out, as offline reading does.

## Closeout checkpoint

2026-12-02T21:50Z — Retrospective scope assessment **0.15**, single exposed Claude rater. Maintainer judgment pending; measured time unknown.

*— Claude Opus 5.5 · 2026-12-02 UTC*
