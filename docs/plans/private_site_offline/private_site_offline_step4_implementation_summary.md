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
