> **Feature plan:** [Step 1](./missing_image_backup_step1_solution_assessment.md) · [Step 2](./missing_image_backup_step2_feature_description.md) · [Step 3](./missing_image_backup_step3_development_plan.md) · [Step 4](./missing_image_backup_step4_implementation_summary.md)

Effort study: railspike-effort / v3/missing_image_backup; [ledger](../effort_ledger/missing_image_backup.md); standing P2 enrollment
Extended estimates: enabled
Status: Approved Step 3 (2026-12-07); Step 1 approved (commit 25e849127); Step 2 approved (commit 4489afbb2); implementation unapproved

**Cycle estimate: 0.70**

Storage changes: none. No read-model table, column or index. One new file inside content archives, `missing-images.txt`, at the archive root beside `fastmod-scores.txt`.

## Concepts touched

Content and image backup (changed); image store inspection (changed); `./v3 images` (extended with `check`); Backup page error (changed); instance import (used unchanged); *omitted-images manifest* (proposed). Inventory check in Stage 6.

## Completion Contract

- Entry: Tools → Backup → Content (.tar.gz or .zip), or a direct client fetching `/downloads/repository.*`.
- Outcome: the content archive downloads even when referenced images are missing, and `missing-images.txt` lists each missing object, its failure kind and every post that references it.
- Recovery: `./v3 images check` lists every problem at once; after restoring bytes or deleting posts, a retry at the same revision gives an archive with no manifest.
- Image backup: still fails on any problem, now naming every object and post, with an HTML error for browsers and plain text for clients.
- Release: targeted tests pass; Ilya deploys to mitrapclub.com and confirms Stage 7.

## Key Risks

- **High risk:** a cached archive built while images were missing is served after they return. Validation: warm-cache retry test in Stage 3. Mitigation: the export identity includes the missing set.
- **High risk:** the importer rejects or misreads the new file. Validation: `RepositoryArchive` already excludes unknown root files; confirm with an import test in Stage 6.
- Backup page notice cost: scanning every post on each page view is too slow on large boards. Mitigation: the notice reads the most recent build's manifest from the archive cache; no scan on page load.

## Stage 1

**Estimate: 0.10**

- Goal: tell image failures apart.
- Dependencies: none.
- Expected changes: `ImageStore::inspect` and `resolve` throw `ImageProblem` (a `RuntimeException`) carrying a kind (`missing`, `unsafe`, `unreadable`, `oversized`, `unsupported`, `mismatch`) and the object filename; messages stay short, paths stay out.
- Verification approach: unit tests per kind in a new `ImageStoreInspectTest`; existing `ImageServingTest`, `ImageUploadValidatorTest` unchanged.
- Estimate details: driver: keeping every current caller's behaviour; uncertainty: callers matching the old message text.
- Risks or open questions:
  - Impact: callers that match message strings break.
  - Early warning / validation: grep for the old message before changing it.
  - Mitigation: keep `RuntimeException` as the base class.
- Canonical components/API contracts touched: `src/ForumRewrite/Images/ImageStore.php` (extended).

## Stage 2

**Estimate: 0.10**

- Goal: one read-only pass that finds every problem.
- Dependencies: Stage 1.
- Expected changes: `ImageBackup::problems(root): list<{object, kind, posts}>`, grouping posts per object; `./v3 images check <repository_root>` prints one line per object and exits 1 when any exist.
- Verification approach: tests with two posts sharing a missing object, one oversized object and a clean store; extend `scripts/README.md` and usage text.
- Estimate details: driver: reuse of `references()`; uncertainty: low.
- Risks or open questions: none beyond Stage 1.
- Canonical components/API contracts touched: `ImageBackup::references` (reused), `scripts/restore_images.php` (extended), `v3` usage.

## Stage 3

**Estimate: 0.15**

- Goal: content backup succeeds and discloses omissions.
- Dependencies: Stage 2.
- Expected changes: content branch calls `problems()` instead of failing on the first `resolve`; writes `missing-images.txt` when non-empty; `RepositoryArchiveReadme` adds one sentence; export identity includes the problem list.
- Verification approach: `RepositoryContentExportTest` cases for tar.gz and ZIP with a missing fixture; warm-cache retry after restoring bytes returns a new archive without the file; failed build leaves no staging.
- Estimate details: driver: cache identity; uncertainty: `ExportIdentity` shape.
- Risks or open questions:
  - Impact: stale archive served (see Key Risks).
  - Early warning / validation: warm-cache test first.
  - Mitigation: identity includes the list.
- Canonical components/API contracts touched: `ImageBackup.php`, `ExportIdentity.php`, `RepositoryArchiveReadme.php`, `ArchiveCache.php` (reused).

## Stage 4

**Estimate: 0.10**

- Goal: image backup fails clearly.
- Dependencies: Stage 2.
- Expected changes: image branch collects all problems and throws one error naming the count and first objects; the log line adds phase, artifact, revision, objects and post IDs.
- Verification approach: `ImageZipBackupTest` case with two missing objects; log assertion.
- Estimate details: driver: log format; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `ImageBackup.php`, `InstancePageController.php` log line.

## Stage 5

**Estimate: 0.15**

- Goal: browser error and Backup page notice.
- Dependencies: Stages 3–4.
- Expected changes: on a 500, browsers (`Accept: text/html`) get a short page with a recovery action and a closed Details disclosure, following the annunciator Details pattern; clients keep plain text. 503 and 409 unchanged. Backup page shows a one-line notice when the last content build listed missing images.
- Verification approach: `BackupPageTest` and `ArchiveExportTest` cases; `tests/browser/archive_export_browser.mjs` on phone and desktop widths, default and dark themes.
- Estimate details: driver: theme and width checks; uncertainty: where the last manifest is kept.
- Risks or open questions:
  - Impact: notice reads a stale build.
  - Early warning / validation: test after restore.
  - Mitigation: notice shows the build's revision.
- Canonical components/API contracts touched: `InstancePageController.php`, `templates/pages/instance.php`, `templates/partials/annunciator.php` (pattern reused).

## Stage 6

**Estimate: 0.10**

- Goal: import works and docs match.
- Dependencies: Stage 3.
- Expected changes: import test of an archive with `missing-images.txt`; runbook gains a "missing images" section; concept inventory updated.
- Verification approach: `RepositoryArchiveImportCommandTest`, `InstanceImageImportTest`; runbook links checked.
- Estimate details: driver: import fixture; uncertainty: low.
- Risks or open questions: importer handling (see Key Risks).
- Canonical components/API contracts touched: `RepositoryArchive.php`, `InstanceImageImport.php` (used unchanged), `docs/runbooks/archive_export_recovery.md`.

## Stage 7

**Estimate: 0.05**

- Goal: replay the mitrapclub failure.
- Dependencies: Stages 1–6 merged and deployed by Ilya.
- Expected changes: none; evidence recorded in Step 4.
- Verification approach: on mitrapclub.com, `./v3 images check` lists five objects; Content (.tar.gz) and (.zip) download with five manifest entries; access log shows 200.
- Estimate details: driver: production access; uncertainty: deploy timing.
- Risks or open questions: none.
- Canonical components/API contracts touched: none.

## Study snapshots

2026-12-07: Step 3 projected total 0.70 (v1/A); stage estimates are not summed.

*— Claude (Opus 5.5) · 2026-12-07 UTC*
