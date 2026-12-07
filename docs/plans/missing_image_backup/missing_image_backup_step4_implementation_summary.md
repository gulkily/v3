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

## Stage 2 - One-pass check

**Original estimate: 0.10**

- Changes:
  - `ImageBackup::problems(root, store)` lists every unusable referenced image once, with kind, message and all referencing posts; `references()` can now report each object's posts.
  - `./v3 images check [repository_root] [--image-root=…]`: read-only, one line per object and its posts, exits 1 when any exist. Repository defaults to the configured one.
  - `v3` usage and `scripts/README.md` updated.
- Verification:
  - New `MissingImageBackupTest::testCheckListsEveryProblemOnceWithAllItsPosts`: two posts sharing a missing object, one damaged object, one present; library and CLI output and exit codes; clean board exits 0.
  - `./v3 test MissingImageBackupTest ImageStoreInspectTest RepositoryContentExportTest ScriptsIndexTest`: all passed.
- Notes: a malformed post still stops the check with that post's path, as it stops backups today.
- Estimate details: unchanged.

**Retrospective stage work: 0.10**

*— Claude (Opus 5.5) · 2026-12-07 UTC*

## Stage 3 - Content backup lists omissions

**Original estimate: 0.15**

- Changes:
  - The content branch of `ImageBackup::build` calls `problems()` instead of stopping at the first `resolve` failure, and writes `repository/missing-images.txt` (kind, object, referencing posts, revision) when any exist.
  - Content builds use `ImageStore::identityListing()` (names and sizes) rather than the hashing `inventory()`, so a damaged stored object is listed instead of failing the build. Image builds still use `inventory()`.
  - `resources/repository-archive/README.md` gains one paragraph explaining `missing-images.txt`.
- Verification:
  - `MissingImageBackupTest::testContentBackupListsUnusableImagesInsteadOfFailing`: tar.gz and ZIP both download; the list names the missing (two posts) and damaged objects and the revision, not the present one; README mentions the file; records are intact.
  - `MissingImageBackupTest::testRestoringTheImageGivesAFreshArchiveWithoutTheList`: cold build lists the image, warm cache hit still lists it, restoring the file gives a new archive at the same revision without the list.
  - `./v3 test MissingImageBackupTest RepositoryContentExportTest ImageZipBackupTest ArchiveExportTest RepositoryArchiveImportCommandTest`: 22 passed.
- Notes:
  - Deviation from Step 3: the export identity does not include the problem list. It already includes each stored object's name and size, so restoring a missing file changes it (tested). A damaged object repaired with a same-size file would keep serving the cached list until the next content change; computing the list for identity would hash every image on every download, which the archive cache was built to avoid.
  - Failed-build cleanup is unchanged and covered by `RepositoryContentExportTest::testGuidePreparationFailureReturns500AndCanBeRetried`.
- Estimate details: unchanged.

**Retrospective stage work: 0.15**

*— Claude (Opus 5.5) · 2026-12-07 UTC*

## Stage 4 - Image backup refuses clearly

**Original estimate: 0.10**

- Changes:
  - Image builds run `problems()` before staging anything and throw `ImageBackupIncomplete`, whose message gives the count, the first three objects with their posts and a pointer to `./v3 images check`. The old first-failure `resolve` loop is gone.
  - `ImageStore::inventory()` names the object when a stored file fails inspection.
  - `InstancePageController` logs one line: artifact, revision, error, and every unusable object with its posts.
- Verification:
  - `MissingImageBackupTest::testImageBackupStillRefusesAndNamesTheObject`: both problems and both sharing posts named; no work directory left behind.
  - `./v3 test MissingImageBackupTest ImageZipBackupTest RepositoryContentExportTest`: 10 passed.
- Notes: the log line is asserted over HTTP in Stage 5. No separate "phase" field: the only failing phase for these errors is the build, and the error text names it.
- Estimate details: unchanged.

**Retrospective stage work: 0.10**

*— Claude (Opus 5.5) · 2026-12-07 UTC*
