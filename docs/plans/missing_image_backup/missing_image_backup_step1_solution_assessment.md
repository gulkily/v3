> **Feature plan:** [Step 1](./missing_image_backup_step1_solution_assessment.md) · [Step 2](./missing_image_backup_step2_feature_description.md) · [Step 3](./missing_image_backup_step3_development_plan.md) · [Step 4](./missing_image_backup_step4_implementation_summary.md)

Effort study: railspike-effort / v3/missing_image_backup; [ledger](../effort_ledger/missing_image_backup.md); standing P2 enrollment
Extended estimates: enabled
Status: Approved Step 1 (2026-12-07, Option A); implementation unapproved

**Cycle estimate: 0.60**

## Original Query

Please write Step 1. (Context from the conversation: Content (.tar.gz) backups on mitrapclub.com have failed with HTTP 500 since at least Dec 5 because five images referenced by committed posts are missing from the image store. The error says "regular JPEG/PNG of at most 5 MiB" and names neither file nor post. Goal: recover backup capability and fix the report's proposed fixes 1–5 in one cycle; early warning, a supported image takedown, prevention and off-host copies are left for later cycles.)

## Understood Intent

Make a missing image a named, explainable condition instead of an opaque 500, and decide whether the committed text stays downloadable when image bytes are gone.

Problem: one missing image blocks the whole content backup, even though the content archive never contains image bytes; it only checks them ([ImageBackup](../../src/ForumRewrite/Images/ImageBackup.php)).

## Concepts touched

Content and image backup (changed in every option); image store inspection (changed in every option: distinct failure kinds); `./v3 images` operator command (extended in every option with a read-only `check`); Backup page error (changed in every option, following the "say what failed simply" principle); *omitted-images manifest* (proposed, Options A and C).

## Option A — Text survives, missing images are disclosed

**Estimate: 0.60**

Storage changes: none

The content backup skips images it cannot resolve and adds a manifest listing each missing object and the post that references it. The archive's README and the Backup page say plainly that images are missing. The image backup still refuses to present itself as complete. Every option shares the base: distinct failure kinds (missing, unsafe entry, unreadable, oversized, wrong type, mismatch), logs naming the object and posts, a one-pass `./v3 images check`, a short browser error with Details, and no partial archive left behind.

- Pros: Backups work again at once; the signed text, the most valuable part, is never held hostage by image bytes. Matches the "keep it rather than reject it" principle.
- Cons: A content archive becomes "complete text, possibly incomplete images", which importers and the restore runbook must understand. Driver: archive contract and import verification; uncertainty: how the importer treats a manifest of omissions (range 0.45–0.80).

## Option B — Strict, but clear

**Estimate: 0.40**

Storage changes: none

Backups still fail on any missing image, but with the shared base: the error names each missing file and post, and `./v3 images check` lists everything in one pass. Recovery stays "restore the bytes or delete the post".

- Pros: Smallest change; no new archive contract; a backup is always complete or absent.
- Cons: The text stays unavailable until someone acts on the server; unrecoverable images force deleting posts to get a backup. Driver: diagnostics and tests; uncertainty: low (range 0.30–0.50).

## Option C — Operator's choice

**Estimate: 0.75**

Storage changes: none

A's behaviour behind a feature flag (default on), with B when off. When off, the error offers a "Download text without missing images" action.

- Pros: Fits the principle of letting each instance choose its trade-off.
- Cons: Two behaviours to test and document; the flag's default carries the real decision anyway. Driver: double verification; uncertainty: Backup page flow (range 0.60–0.95).

## Recommendation and approval

Choose A. It restores mitrapclub's backups and turns the failure into a disclosed gap. One vertical slice: a missing-image fixture goes from Backup click to a working content archive with the omissions manifest, a clear image-backup error, and a `check` listing that names every gap at once, as mitrapclub's five would be. Verify a retry succeeds after the bytes return, no partial archive is published, and import of an archive with omissions works. A flag can be added later if an instance wants strict mode. No new dependencies or deployment proposed.

## Study snapshots

Scope: v1/A; baseline e4fd7c51db3bea9b09dfee99ccab69133a049236. Intake recorded after source exposure (ImageBackup, ImageStore, InstancePageController, ImageController, SourceLabelRemoval); pristine pre-inspection intake missing, not reconstructed. Single exposed rater; R1 hashes not re-verified in this session. Step 1 handoff: 0.60. Await Approved Step 1.

*— Claude (Opus 5.5) · 2026-12-07 UTC*
