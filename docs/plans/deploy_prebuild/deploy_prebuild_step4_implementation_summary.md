> **Feature plan:** [Step 1](./deploy_prebuild_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_step2_feature_description.md) · [Step 3](./deploy_prebuild_step3_development_plan.md) · [Step 4](./deploy_prebuild_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild`; host ledger [deploy_prebuild.md](../effort_ledger/deploy_prebuild.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 1.0**

Epic: cycle 4 (4a) of the [schema rebuild checklist](../schema_rebuild_checklist.md). Branch `feat/deploy-prebuild` from `main` at `387c7e456`.

# Step 4: Implementation Summary — Deploy prebuild

Storage changes: none. No read-model table, column or index; task-queue database unchanged.

## Planning history

- Step 1 approved (Option A as cycle 4a): `43be0da72`. Checklist split into 4 and 4b: `d11bb6704`.
- Step 2 approved: `c7c73d264`. Step 3 approved: `debf87bf7`.
- Verified: each commit holds its approved artifact, and the folder, navigation and plans index resolve.

## Study entry

2026-12-09 — Step 4 entry: projected total **1.0** reaffirmed from Step 3. Stage originals are copied below; copying is not a new rating.

## Stage 1 - Spike: switch window, promotion and the export

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - None to the repository. The spike ran on a local copy (a bare "origin" of this branch, a live clone with its read model, and a commit bumping the schema to 60 with one extra index).
  - The two-commit fixture moves to Stage 3, where `AppUpdateTest` first uses it; an unused helper here would be dead code.
- Verification (findings):
  - **Schema version read:** `git show <commit>:src/ForumRewrite/ReadModel/ReadModelMetadata.php` takes 3 ms. Ordinary deploys need no export.
  - **Export:** `git archive <commit> | tar -x` into `state/prebuild/<commit>/` takes 0.3 s and 77 MB. No change to the live checkout's Git state.
  - **Build with the new code:** the exported code built a resumable candidate against the live content and database paths, given as arguments. Confirmed: the copy needs no settings of its own.
  - **Promotion by the old code fails:** the old promoter rejects the new candidate ("metadata does not match the current repository"). Confirmed: promotion must run in the new code.
  - **Switch window:** 60 page requests looped while the code moved, then the new code promoted 1 s later. All answered 200, but a request in that second saw the old file and rebuilt it in the request (local server). The final file came from that rebuild (`rebuild_reason=schema_identity_mismatch`), not from the prebuild. On FastCGI the same request would queue a worker rebuild and show the wait page. Confirmed: the switch marker is needed.
  - **Orphan cleanup:** after the build, the candidate's lock is released, so the old code's `removeOrphans()` would delete it on any rebuild. Confirmed: prebuild candidates need their own prefix.
- Notes:
  - No finding changes the approved plan.
  - Baseline: `./v3 test --smoke` passed (507 run, 507 passed) on `debf87bf7` before any change.
- Estimate details: original scope as planned; uncertainty low; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
