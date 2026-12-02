> **Feature plan:** [Step 1](./private_site_offline_step1_solution_assessment.md) · [Step 2](./private_site_offline_step2_feature_description.md) · [Step 3](./private_site_offline_step3_development_plan.md) · [Step 4](./private_site_offline_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/private_site_offline`; [host ledger](../effort_ledger/private_site_offline.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.85**

Step 2 approved 2026-12-02; commit `3037f8c`.

## Concepts touched

Service worker, offline reader, offline snapshot, private site (approved-members-only), member session, push subscription, sign-out. No inventory changes planned; "private site" already names the approved-members-only mode.

## Completion Contract

- **Normal entry:** installed private-site app → Preferences → Turn on notifications; `/offline/` → Refresh saved reader; signing out from the account page.
- **End-to-end outcome:** on JetLAG HQ, notifications turn on and a test arrives; offline, Board and saved threads open from the members' snapshot; after sign-out the device holds no saved private copy.
- **Recovery:** a failed install, refresh or Turn on shows a short message and Details naming the step, worker state, host and private-site setting; signing in again and tapping Refresh saved reader recovers. An expired session keeps the last saved copy.
- **Deployment / external verification:** deploy with Deploy now on jetlaghq.com; replay on the maintainer's iPhone (Stage 7). Public sites keep their static, cookie-free snapshot path.
- **Release condition:** Stages 1–2 can ship alone (push); offline reading ships after Stages 3–6 pass.

## Key Risks

- **High risk:** private snapshot served from a shared or static cache. Early validation in Stage 3: anonymous request gets 401, response carries `Cache-Control: private, no-store`, the file stays under `state/`. Mitigation: serve only through the members' gate in `Application.php`, never through `FrontController`'s static path.
- **High risk:** saved private copies outlive sign-out. Validation in Stage 5 test. Mitigation: clear on sign-out from the page and by worker message; existing iPhone eviction is a backstop only.
- Builder content: `PublicOfflineSnapshotBuilder` reads board posts only (hidden, unlisted and retracted posts excluded; DMs live elsewhere). Checked during planning: reuse unchanged.
- Real-device behaviour: browser tests can't replay iPhone; Stage 7 is the acceptance evidence.

## Stage 1 — Worker registers and installs on private sites

**Estimate: 0.12**

- Goal: a private site registers the shared worker, and its install succeeds even when the reader can't be fetched.
- Dependencies: none.
- Expected changes: `templates/layout.php` stops excluding `pwa_registration.js` on private sites; the served worker's runtime gains a private-site flag; on private sites the worker fetches with `credentials: "same-origin"` and first-install shell caching is best effort (logged, not thrown).
- Verification approach: unit test of the served worker runtime with the flag on and off; browser check that a private-site page registers one root-scope worker when the reader returns 401.
- Estimate details: driver: install path branching; uncertainty: low.
- Risks or open questions:
  - Impact: a worker on private sites could serve stale member pages to a signed-out visitor.
  - Early warning / validation: navigation stays network-first; check that a 401 page isn't cached.
  - Mitigation: cache only the offline pages listed in the worker, never arbitrary navigations.
- Canonical components/API contracts touched: `public/service_worker.js`, `public/assets/pwa_registration.js`, `BrowserRuntimeAssetRenderer::serviceWorker()`, `templates/layout.php`.

## Stage 2 — Turn on finds or registers the worker; Details says why

**Estimate: 0.10**

- Goal: Turn on never waits on a worker that doesn't exist; Details diagnoses the reported failure.
- Dependencies: Stage 1.
- Expected changes: `push_preferences.js` checks the registration first, registers it when missing, waits longer while one is installing; Details adds host, worker state (none, installing, waiting, active), page controller and private-site setting. `offline_health.js` fetches the reader with credentials on private sites.
- Verification approach: extend `tests/browser/push_preferences.mjs` with no-worker and installing cases.
- Estimate details: driver: stub extension; uncertainty: low.
- Risks or open questions:
  - Impact: a longer wait could look frozen.
  - Early warning / validation: the row shows Working… with a named step.
  - Mitigation: one bounded installing limit, named in Details.
- Canonical components/API contracts touched: `push_preferences.js` `within()`/`detailText()`, `offline_health.js` checks.

## Stage 3 — Members' snapshot and update behind the gate

**Estimate: 0.15**

- Goal: a signed-in approved member gets the snapshot and update; nobody else does.
- Dependencies: none (parallel with 1–2).
- Expected changes: `Application.php` handles `/offline/snapshot.sqlite3` and `/offline/update.sqlite3` on private sites after the existing members' check, reusing `OfflineSnapshotLocator`/`OfflineSnapshotPublisher` (bootstrap-on-first-request as today) and private, no-store headers. `FrontController` keeps skipping these on private sites.
- Verification approach: PHP test: anonymous 401, approved member 200 with private headers, public site unchanged.
- Estimate details: driver: routing into the gate; uncertainty: update-file publication on private sites.
- Risks or open questions:
  - Impact: see High risk above.
  - Early warning / validation: header and status assertions.
  - Mitigation: no static or high-traffic path for private sites.
- Canonical components/API contracts touched: `Application::membersOnlyRequestAllowed()`, `OfflineSnapshotLocator`, `OfflineSnapshotPublisher`, `PublicOfflineSnapshotBuilder` (unchanged).

## Stage 4 — Worker saves and refreshes with the session

**Estimate: 0.12**

- Goal: the full refresh works on private sites, and a lapsed session keeps the last copy.
- Dependencies: Stages 1 and 3.
- Expected changes: `refreshOfflineReader()`/`refreshSnapshot()` use the member's credentials on private sites; a 401 leaves the existing cache intact and is reported to `/offline/`.
- Verification approach: browser test with the worker enabled against a stub private site: refresh saves reader and snapshot; a 401 refresh keeps them.
- Estimate details: driver: worker test harness; uncertainty: Playwright worker support with credentials.
- Risks or open questions:
  - Impact: a failed refresh could wipe the saved copy.
  - Early warning / validation: test asserts cache survives 401.
  - Mitigation: write to the cache only after every fetch succeeds (existing pattern).
- Canonical components/API contracts touched: `service_worker.js` `fetchOfflineResource()`, `refreshOfflineReader()`, `refreshSnapshot()`.

## Stage 5 — Sign-out clears saved private copies

**Estimate: 0.10**

- Goal: signing out on a private site removes the device's offline copies.
- Dependencies: Stage 4.
- Expected changes: after a successful sign-out on a private site, the page deletes the site's offline caches (prefix from the runtime, as `nav_cached_copy.js` does) and tells the worker to drop its revision.
- Verification approach: browser test: saved cache present, sign out, cache gone; public site sign-out leaves its public copy.
- Estimate details: driver: finding every sign-out path; uncertainty: server-side session expiry isn't a sign-out and keeps the copy (by design).
- Risks or open questions:
  - Impact: a missed sign-out path leaves data.
  - Early warning / validation: list sign-out entry points before coding.
  - Mitigation: hook the shared `clearAuthenticatedIdentity()` in `browser_signing.js`.
- Canonical components/API contracts touched: `browser_signing.js`, runtime `offlineCachePrefix`.

## Stage 6 — Tests and smoke

**Estimate: 0.08**

- Goal: run the changed tests and the smoke set; fix any pre-existing failure they reveal.
- Dependencies: Stages 1–5.
- Expected changes: none beyond fixes.
- Verification approach: `./v3 test --smoke` plus the changed PHP tests; `push_preferences.mjs` and the offline browser tests. Full suite not run.
- Estimate details: driver: browser harness setup; uncertainty: low.
- Risks or open questions: none beyond harness availability.
- Canonical components/API contracts touched: test suites only.

## Stage 7 — Replay on the reported phone

**Estimate: 0.05**

- Goal: acceptance on the maintainer's iPhone with JetLAG HQ installed.
- Dependencies: merge and Deploy now on jetlaghq.com.
- Expected changes: record the `/offline/` output, Turn on result, airplane-mode Board and post-sign-out state in the Step 4 summary.
- Verification approach: maintainer pastes the `/offline/` page and Details; until then the report stays unverified.
- Estimate details: driver: depends on the maintainer's time; uncertainty: iPhone worker quirks.
- Risks or open questions: if iPhone still shows 0 registrations, Details from Stage 2 names the reason.
- Canonical components/API contracts touched: none.

## Study checkpoint

2026-12-02T21:05Z — Step 3 handoff. Scope v1/A, seven stages; stage work 0.12, 0.10, 0.15, 0.12, 0.10, 0.08, 0.05, non-additive. Projected total **0.85 reaffirmed**; builder risk resolved (reuse unchanged), worker test harness is the new uncertainty. Baseline `3037f8c`, R1/P2, single exposed Claude rater.

*— Claude Opus 5.5 · 2026-12-02 UTC*
