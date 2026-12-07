> **Feature plan:** [Step 1](./wait_page_design_step1_solution_assessment.md) · [Step 2](./wait_page_design_step2_feature_description.md) · [Step 3](./wait_page_design_step3_development_plan.md) · [Step 4](./wait_page_design_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/wait_page_design`; host ledger [wait_page_design.md](../effort_ledger/wait_page_design.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.85**

Approved planning history: Step 1 `752ae5379` (checklist `1b39b1a40`), Step 2 `53959b14d`, Step 3 `9d025a19a`. Branch `feat/wait-page-design` from `main` at `905350355`. Step 4 entry projection: **0.85**, Step 3 reaffirmed (2026-12-07, single exposed Claude rater).

# Step 4: Implementation Summary — Wait page design

Storage changes: none so far. No read-model table, column or index; task-queue tables unchanged.

## Stage 1 - Progress data and image spike

**Original estimate: 0.2**
**Retrospective: 0.2**

- Changes:
  - `src/ForumRewrite/Host/WaitProgress.php`: current step and count, elapsed time and time left for the running rebuild, from the task queue only. Texts: "Index posts: 12,400 of 30,000", "Started 4 minutes ago", "About 3 minutes left"; never seconds.
  - `SqliteTaskQueueStore::previousCompletedDuration(string $type, int $beforeId): ?int`, read-only.
  - `tests/WaitProgressTest.php`.
- Verification:
  - `./v3 test --smoke WaitProgressTest TaskQueueStoreTest`: 531 run, 531 passed.
  - Spike (code reading, confirmed by Stage 4's test): `/images/` goes through `Application::handle()`, which calls `ensureReadModel()` before the image route, so images answer 503 during a schema rebuild unless direct image serving already published a copy. Stage 4 copies the meme's image.
- Notes:
  - Deviation from Step 3: the plan named `previousCompletedPhaseTimes()`. Phase-time lines don't record phase order, so a per-phase estimate can't tell which phases remain; the estimate uses the previous rebuild's total (queued to done, restarts included) instead. Same "about", same hiding once overrun.
- Estimate details: original scope as Step 3; no revisions; uncertainty (the spike) resolved.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - Improved fallback page

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - `src/ForumRewrite/Host/WaitPageContent.php`: one place for each state's title, heading, message, progress block, Details and "While you wait" links; the saved page (Stage 3) uses it too.
  - `FrontController::renderWaitPage(WaitPageContent)`, `renderReadModelRecovery()` (progress from the task queue, only for updating), `renderBusyError()`. Updating now reads "Updating the site" / "The site got an update and is re-reading its history."; failed names the next automatic try. Busy keeps the profile's short words and no links.
  - Wait answers (503) carry `X-V3-Wait: 1` for the service worker (Stage 6); previews (200) don't. JSON busy answers unchanged.
  - The `/preview/site-update` preview shows sample progress (Index posts 12,400 of 30,000, about 3 minutes left).
  - `site.css`: a filling bar for a known count, the facts list and the links row.
  - `AppUpdate` hint and `LocalAppSmokeTest` updated to the new heading.
- Verification:
  - `./v3 test ReadModelBusyPageTest ReadModelRequestRebuildTest WaitProgressTest`: 17 passed (new: previews' words, progress and links per state; `X-V3-Wait` on the 503).
  - The four touched `LocalAppSmokeTest` front-controller tests: 4 passed.
  - `./v3 test --smoke ReadModelBusyPageTest`: 510 run, 510 passed.
- Notes: the failed page still shows no worker log lines (cycle 1 decision).
- Estimate details: original scope as Step 3; no revisions.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
