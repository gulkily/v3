> **Feature plan:** [Step 1](./missing_image_backup_step1_solution_assessment.md) · [Step 2](./missing_image_backup_step2_feature_description.md) · [Step 3](./missing_image_backup_step3_development_plan.md) · [Step 4](./missing_image_backup_step4_implementation_summary.md)

Effort study: railspike-effort / v3/missing_image_backup; [ledger](../effort_ledger/missing_image_backup.md); standing P2 enrollment
Extended estimates: enabled
Status: Step 4 in progress; planning commits 25e8491 (Step 1), 4489afb (Step 2), 44b95cb (Step 3) verified

**Cycle estimate: 0.70** (Step 4 entry: Step 3 projection reaffirmed)

Tests: targeted tests plus the smoke set per stage; the full suite is left to the maintainer.

## Stage 1 - Distinct image failure kinds

**Original estimate: 0.10**

- Changes:
  - New `ImageProblem` (a `RuntimeException`) with a kind (`missing`, `unsafe`, `unreadable`, `oversized`, `unsupported`, `mismatch`) and the object filename.
  - `ImageStore::inspect` throws one per kind; upload messages for oversized and unsupported files are unchanged.
  - `ImageStore::resolve` names the object in the message and uses `mismatch` for bytes or details that differ from the post.
- Verification:
  - New `ImageStoreInspectTest`: every kind, object named, no image-root path in the message. The unreadable case is skipped when running as root (file permissions don't apply).
  - `./v3 test ImageStoreInspectTest ImageServingTest ImageUploadValidatorTest ImageContentTest`: 14 passed.
  - No test or code matched the old message strings.
- Notes: existing callers still catch `RuntimeException`, so behaviour outside backups is unchanged.
- Estimate details: unchanged.

**Retrospective stage work: 0.10**

*— Claude (Opus 5.5) · 2026-12-07 UTC*
