> **Feature plan:** [Step 1](./private_site_offline_step1_solution_assessment.md) · [Step 2](./private_site_offline_step2_feature_description.md) · [Step 3](./private_site_offline_step3_development_plan.md) · [Step 4](./private_site_offline_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/private_site_offline`; [host ledger](../effort_ledger/private_site_offline.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.85**

Step 3 approved 2026-12-02; commit `9f33e3e`. Planning commits: `f207d5b` (Step 1), `3037f8c` (Step 2), `9f33e3e` (Step 3), on `plans/private-site-offline` (the cycle's branch since Step 1).

## Step 4 entry checkpoint

2026-12-02T21:10Z — Step 4 entry. Projected total **0.85 reaffirmed** (Step 3 unchanged). Single exposed Claude rater, R1/P2.

## Stage 1 - Worker registers and installs on private sites

**Original estimate: 0.12**

- Changes:
  - `templates/layout.php`: `pwa_registration.js` loads on private sites too (manifest and `/offline/` link stay off there, unchanged).
  - `public/service_worker.js`: `fetchOfflineResource()` asks cookie-free first and, on 401/403, again with the session; errors carry `status`. A first install on a refused shell still activates.
  - Reuse decision: no runtime flag. A public site never answers 401/403 for these pages, so public fetches stay cookie-free; this avoids threading a flag through the three `BrowserRuntimeAssetRenderer::serviceWorker()` callers.
- Verification:
  - `./v3 test --smoke OfflineNavigationWorkerTest LocalAppSmokeTest::testPrivateLayoutRegistersTheWorkerWithoutOfflineLinks`: 517 passed, 0 failed. New: member first install fetches with the session; signed-out first install activates; public install never sends the session. Renamed the private-layout test to its new expectation.
  - Full suite not run.
- Notes:
  - Navigation stays network-first and only the listed offline pages are cached, so a 401 page is never saved as a copy.
  - An update install on a signed-out private device still fails as before, which keeps the old worker active (push keeps working).
- Estimate details: original scope as planned; uncertainty low; no revision.

**Retrospective stage work: 0.10**

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Stage 2 - Turn on finds or registers the worker; Details says why

**Original estimate: 0.10**

- Changes:
  - `public/assets/push_preferences.js`: `registration()` looks up the root registration, registers `/service_worker.js` when none exists, and waits up to 60 s (`service worker install`) while one installs. Details adds `Host`, `Worker` (none, installing, waiting, active), `Page controller` and `Private site`.
  - `public/assets/offline_health.js`: on a private site (`data-approved-members-only="1"`, already on `<html>`), the reader and snapshot checks send the session, so a member no longer sees 401 for the reader.
  - Reuse: extended the existing `within()` and `detailText()`; no new diagnostics surface.
- Verification:
  - `node tests/browser/push_preferences.mjs`: ok. New cases: no worker and no registration script (the reported condition) → Turn on registers the worker and ends On; a worker stuck installing → Details names `service worker install` and `Worker: installing`. Existing Details assertions updated for the new lines.
  - Against the previous `push_preferences.js` the updated test fails, as expected.
  - `./v3 test --smoke LocalAppSmokeTest::testOfflineHealthRouteReportsDeviceReadiness`: 499 passed, 0 failed.
  - `playwright-core` linked from `/opt/node-tools` into `/home/claude/node_modules`, outside the repository.
- Notes:
  - Before the first check the Details line reads `Worker: unknown` (a permission stall happens before any lookup).
- Estimate details: original scope as planned; no revision.

**Retrospective stage work: 0.10**

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Stage 3 - Members' snapshot and update behind the gate

**Original estimate: 0.15**

- Changes:
  - `src/ForumRewrite/Application.php`: on private sites, `GET`/`HEAD` `/offline/snapshot.sqlite3` and `/offline/update.sqlite3` are served by `sendMembersOfflineSnapshot()`, after the existing members' gate. The snapshot is published on the first member's request under the same lock and builder `FrontController` uses (`OfflineSnapshotLocator`, `OfflineSnapshotPublisher`, `PublicOfflineSnapshotBuilder` unchanged). Headers: `Cache-Control: private, no-store`, `Vary: Cookie`; sent with `RouteServices::sendBinary()`.
  - `FrontController` keeps skipping both paths on private sites, so no static or high-traffic copy exists.
- Verification:
  - New `tests/MembersOfflineSnapshotTest.php`: signed-out visitor gets no snapshot and nothing is published; approved member gets SQLite bytes, published under the static root (outside `public/`); missing update → 404. Header check is a source assertion; the in-process harness can't read headers (Stage 7 checks them on the site).
  - `./v3 test --smoke MembersOfflineSnapshotTest`: 501 passed, 0 failed. Full suite not run.
- Notes:
  - Freshness follows the existing task-queue publication and write invalidation; nothing private-specific added.
- Estimate details: original scope as planned; no revision.

**Retrospective stage work: 0.12**

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Stage 4 - Worker saves and refreshes with the session

**Original estimate: 0.12**

- Changes:
  - No further worker code: Stage 1's session retry in `fetchOfflineResource()` already covers `refreshOfflineReader()`, `currentRevision()` and `refreshSnapshot()`, and `refreshResources()` already fetches everything before writing, so a refusal leaves the saved copy untouched.
  - Tests added for both outcomes.
- Verification:
  - `OfflineNavigationWorkerTest::testPrivateSiteRefreshSavesTheMembersSnapshot`: a member's forced refresh saves the reader, health, compose pages, assets and snapshot.
  - `OfflineNavigationWorkerTest::testPrivateSiteRefreshWithoutASessionKeepsTheSavedCopy`: without a session the refresh reports `error` with `HTTP 401` to the page and writes nothing.
  - `./v3 test --smoke` with both: 501 passed, 0 failed. Full suite not run.
- Notes:
  - The refusal reaches `/offline/` through the existing `offline-reader-refreshed` error message.
- Estimate details: original scope as planned; the work shrank because Stage 1's retry covered it (new understanding, not changed scope).

**Retrospective stage work: 0.05**

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Stage 5 - Sign-out clears saved private copies

**Original estimate: 0.10**

- Changes:
  - `public/assets/pwa_registration.js`: `window.forumDropPrivateOfflineCopies()` deletes every cache with the site's `offlineCachePrefix` (reader, snapshot, revision, nav copies) when `<html data-approved-members-only="1">`; on a public site it does nothing.
  - `public/assets/browser_signing.js`: the shared `clearAuthenticatedIdentity()` calls it after the server confirms sign-out. Sign-out entry points found: removing the active key, and switching to a different key (both go through this function). A failure to delete is logged, not shown; the sign-out itself already succeeded.
  - Reuse: same prefix-based cache deletion as `nav_cached_copy.js`; the revision lives in the same cache, so no worker message was needed (plan said "tell the worker to drop its revision").
- Verification:
  - `OfflineNavigationWorkerTest::testSignOutOnAPrivateSiteRemovesTheSavedCopies` (private: only another site's cache is left; source check that sign-out calls the helper) and `testSignOutOnAPublicSiteKeepsThePublicCopy`.
  - `./v3 test --smoke OfflineNavigationWorkerTest`: 521 passed, 0 failed. The "no such table: threads" log line comes from `testFrontControllerSanitizesUnexpectedApplicationFailure` and shows on the base smoke set too. Full suite not run.
- Notes:
  - A session that just expires on the server is not a sign-out and keeps the copy, as Step 2 specified.
  - Not covered: clearing site data from iOS Settings, which removes everything anyway.
- Estimate details: original scope as planned; no revision.

**Retrospective stage work: 0.08**

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Stage 6 - Tests and smoke

**Original estimate: 0.08**

- Changes:
  - `tests/browser/background_sign_in.mjs`: fixed a failure that also happens on the base commit (`0d7ba5f`). After Send, the page now opens the new post, so reading the response body afterwards failed ("Response body is not available for a response that was navigated away from"), and the layout check then ran mid-navigation. The test now captures the body in a route and waits for the page to load before checking layout.
- Verification:
  - `./v3 test --smoke OfflineNavigationWorkerTest MembersOfflineSnapshotTest LocalAppSmokeTest::testPrivateLayoutRegistersTheWorkerWithoutOfflineLinks LocalAppSmokeTest::testOfflineHealthRouteReportsDeviceReadiness BrowserSigningNormalizationTest`: 618 passed, 0 failed.
  - Browser (Chrome 146 headless): `push_preferences`, `browser_keychain`, `offline_compose`, `owa_instant_launch`, `owa_resume`, `open_beside_offline`, `visit_history_offline`, `offline_board_toolbar`, `offline_card_extra_line` pass; `background_sign_in` failed twice on base and here, passes twice after the fix.
  - Full suite not run.
- Notes:
  - Final diff review: changes stay within the Step 3 stages; no dependency, schema or nav-icon changes.
- Estimate details: original scope as planned plus the pre-existing test fix (maintainer rule: fix tests found failing on base).

**Retrospective stage work: 0.08**

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Stage 7 - Replay on the reported phone

**Original estimate: 0.05**

- Changes: none yet.
- Verification: **pending.** Needs merge and Deploy now on jetlaghq.com, then on the maintainer's iPhone (JetLAG HQ installed, signed in):
  1. `/offline/`: one worker registration, an active worker, page controller set; Check again after Refresh saved reader shows a saved snapshot.
  2. Preferences → Turn on notifications ends in On; Send a test arrives.
  3. Airplane mode: Board and a saved thread open.
  4. Sign out: `/offline/` shows no saved copy.
  The reported failure stays unverified until this is done.
- Notes: if Turn on still fails, Details now names the worker state, host and private-site setting.

**Retrospective stage work: pending**

## Cycle retrospective

2026-12-02T21:40Z — Stages 1–6 committed; Stage 7 pending deploy. Retrospective scope assessment **0.70**, single exposed Claude rater (Stage 1's session retry made Stage 4 nearly free). Maintainer comfortable-fit judgment pending; measured time unknown.

*— Claude Opus 5.5 · 2026-12-02 UTC*

## Rebase onto main

2026-12-02 — Rebased onto `origin/main` `5c65813` before the PR; no conflicts. Pushed as `feat/private-site-offline` (the earlier `plans/private-site-offline` branch holds the pre-rebase planning commits). New hashes: Step 1 `7a923e4`, Step 2 `4d5048c`, Step 3 `6a99b0d`, Stages 1–7 `1cfd5a3`, `04dfbad`, `0563f5b`, `9dd3057`, `abb1551`, `9340ea1`, `8403761`. Earlier hashes in the plans refer to the pre-rebase commits. After the rebase, the same smoke selection (618 passed, 0 failed) and `push_preferences`, `background_sign_in`, `browser_keychain` pass again.
