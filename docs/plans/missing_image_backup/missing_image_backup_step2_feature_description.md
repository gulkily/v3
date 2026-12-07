> **Feature plan:** [Step 1](./missing_image_backup_step1_solution_assessment.md) · [Step 2](./missing_image_backup_step2_feature_description.md) · [Step 3](./missing_image_backup_step3_development_plan.md) · [Step 4](./missing_image_backup_step4_implementation_summary.md)

Effort study: railspike-effort / v3/missing_image_backup; [ledger](../effort_ledger/missing_image_backup.md); standing P2 enrollment
Extended estimates: enabled
Status: Approved Step 2 (2026-12-07; image backup stays strict); Step 1 approved (Option A, commit 25e849127); implementation unapproved

**Cycle estimate: 0.65**

Storage changes: none

## Problem

A post whose image is missing from the image store makes every content backup fail with an HTTP 500 and a message that names neither the file nor the post. The content archive holds no image bytes; it only checks them, so the check alone keeps the signed text from being backed up.

## Concepts touched

Content and image backup (changed); image store inspection (changed: distinct failure kinds); `./v3 images` command (extended with `check`); Backup page error (changed); instance import of images (used unchanged; already reports partial images); *omitted-images manifest* (proposed, new archive file).

## User stories

- As an operator, I want the text backup to work when some images are gone so that the site's records are never without a current copy.
- As an operator, I want one command that lists every missing or damaged image and the posts using it so that I can fix them in one pass.
- As an operator, I want a failed backup to say what failed in plain words, with details one tap away, so that I don't have to search logs.
- As someone restoring or importing a backup, I want to know which images it lacks so that I don't mistake it for complete.

## Core requirements

- The content backup (tar.gz and ZIP) succeeds when referenced images are missing, and carries a manifest listing each missing object, why, and every post that references it. Its README says so in one sentence.
- Missing, unsafe entry, unreadable, oversized, wrong type and digest or metadata mismatch are distinct diagnoses; each names the object, and logs add the post IDs, phase, artifact and revision. Absolute paths stay in logs.
- `./v3 images check` is read-only, reports every problem in one pass (including several posts sharing an object) and exits non-zero when any exist.
- A backup that still fails shows a short message, a recovery action and a closed, copyable Details section in the browser; direct clients keep the status codes and text in the runbook. Busy (503) and stale revision (409) stay distinct.
- A failed build publishes no archive and leaves no staging; a retry after the bytes return succeeds at the same revision and drops the manifest.

## Delivery scope

Work type: application change. Includes the archive README text, the recovery runbook and llms.txt or Tools wording if they describe backups.

## Completion boundary

Entry: Tools → Backup → Content (.tar.gz or .zip). Outcome: a download whose manifest names the missing images. Recovery: run `./v3 images check`, restore the exact bytes or delete the posts, retry. Release: tests below pass and Ilya confirms a download on mitrapclub.com after deploy.

## Known user or environment

mitrapclub.com (DreamHost, `/home/dh_6rxpsv/v3`), five missing objects. Today Ilya gets a 500. After the change he downloads the text archive, opens its manifest to see the five, and can run `./v3 images check` over SSH for the same list. Evidence: a successful download in the access log and a manifest with five entries.

## Risks

- **Image backup scope.** The image archive still fails on any missing image, so `import-instance` from such a source reports all images missing, not just five (it already handles a partial result). Validate in Step 3: should the image archive include the images that exist and list the rest in its manifest, flagged incomplete? Mitigation: decide before Step 3; default is to keep it failing, with the clearer error.
- **Readers of the new file.** Importers or restore tools may reject an unknown file in the archive. Validate early with the existing import tests; keep the file under a reserved path.
- **Cache identity.** A cached archive built while images were missing must not be served after they return. Validate with a warm-cache retry test.

## Shared component inventory

- `src/ForumRewrite/Images/ImageBackup.php` — content and image branches; extend, no new exporter.
- `src/ForumRewrite/Images/ImageStore.php` (`inspect`, `resolve`, `inventory`) — split failure kinds here; reuse everywhere.
- `src/ForumRewrite/Images/RepositoryArchiveReadme.php`, `RepositorySnapshot.php` — reuse for the README line and manifest placement.
- `src/ForumRewrite/Http/InstancePageController.php` — reuse its 503/409/500 handling; improve the 500 body.
- `scripts/restore_images.php` (`./v3 images verify|restore`) — add `check` beside them.
- `src/ForumRewrite/Import/InstanceImageImport.php` — used unchanged; confirm it accepts the new archive.
- `docs/runbooks/archive_export_recovery.md` — update.

## User flow

1. Operator opens Tools → Backup and picks Content.
2. The download starts; the archive includes the omitted-images manifest.
3. The Backup page notes that some images are missing and points to `./v3 images check`.
4. Operator restores bytes or deletes posts, retries, and the next archive has no manifest.

## Success criteria

- With a missing-image fixture, tar.gz and ZIP content downloads succeed and list it with its post.
- Each failure kind has its own test and message.
- `./v3 images check` lists all problems in one run and exits non-zero.
- Retry after restoring bytes succeeds with no manifest; no partial archive or staging after a failure.
- Import of an archive with a manifest succeeds.

*— Claude (Opus 5.5) · 2026-12-07 UTC*
