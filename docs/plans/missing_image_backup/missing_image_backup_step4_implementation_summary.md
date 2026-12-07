> **Feature plan:** [Step 1](./missing_image_backup_step1_solution_assessment.md) · [Step 2](./missing_image_backup_step2_feature_description.md) · [Step 3](./missing_image_backup_step3_development_plan.md) · [Step 4](./missing_image_backup_step4_implementation_summary.md)

Effort study: railspike-effort / v3/missing_image_backup; [ledger](../effort_ledger/missing_image_backup.md); standing P2 enrollment
Extended estimates: enabled
Status: Step 4 complete except Stage 7 (pending deploy); planning commits 25e8491 (Step 1), 4489afb (Step 2), 44b95cb (Step 3) verified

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

## Stage 5 - Browser error and Backup page notice

**Original estimate: 0.15**

- Changes:
  - A failed download answers browsers (`Accept: text/html`) with a message page: a short sentence, a "Back to Backup" link and a closed Details disclosure (step, artifact, revision, status, error). Other clients keep the plain-text 500. 503 and 409 are unchanged.
  - When the image backup is refused for missing images, the message says the content backup still works and points to `./v3 images check`.
  - `RouteServices::renderMessagePage` and `templates/pages/message.php` take optional details; `.message-details pre` wraps on phones.
  - After a content archive is published, `backup-missing-images.json` beside the database records its revision and count (removed when a later build has none). The Backup page shows one line from it; it never scans posts on page view.
- Verification:
  - `MissingImageBackupTest::testBrowsersGetAPageWithDetailsAndTheBackupPageWarns`: content download 200, Backup page notice, HTML 500 with closed Details and back link, plain text for `*/*`, log line with artifact, revision, objects and posts and no image-root path.
  - `tests/browser/archive_export_browser.mjs` extended: failure page at 390 and 1280 px in light and Midnight, Details closed until tapped, no horizontal overflow. Passed; phone and desktop screenshots inspected. The first run showed the layout indenting lines inside the Details text; fixed by starting `<pre>` on its own line, which the layout's indenter leaves alone.
  - `./v3 test BackupPageTest ImageZipBackupTest ArchiveExportTest BackupFeatureFlagTest`: all passed.
- Notes: Details show only public information (object hashes, post paths, error text); absolute paths stay in the server log.
- Estimate details: unchanged.

**Retrospective stage work: 0.15**

*— Claude (Opus 5.5) · 2026-12-07 UTC*

## Stage 6 - Import and documentation

**Original estimate: 0.10**

- Changes:
  - `MissingImageBackupTest::testAnArchiveWithTheListStillImports`: records import byte-for-byte; `missing-images.txt` is reported as an excluded archive category, not imported.
  - `ImportInstanceCommandTest`: the case that deleted a source image used to expect the import to fail with the source's 500; it now expects the import to continue and report the excluded list. This is the approved behaviour change, not a weakened check.
  - Docs: `docs/runbooks/archive_export_recovery.md` (new "Missing or damaged images" section, browser and log details for 500), `docs/runbooks/image_backup.md` (failure recovery), `docs/reference/v3_cli.md` (`./v3 images check`).
- Verification: `./v3 test MissingImageBackupTest RepositoryArchiveImportCommandTest InstanceImageImportTest ImportInstanceCommandTest PlatformDocsCatalogTest PlatformDocsStaticTest ScriptsIndexTest`: all passed.
- Notes: concept inventory has no backup entry (`docs/concepts/image_serving.md` covers serving only); the omitted-images list stays a documented file, not a new concept.
- Estimate details: unchanged.

**Retrospective stage work: 0.10**

*— Claude (Opus 5.5) · 2026-12-07 UTC*

## Stage 7 - mitrapclub.com replay

**Original estimate: 0.05**

- Status: pending. It needs the PR merged and deployed to mitrapclub.com, which is the maintainer's step.
- Acceptance to record here: on the host, `./v3 images check` lists the five objects from the incident report with their posts and exits 1; Tools → Backup → Content (.tar.gz) and (.zip) download with five entries in `repository/missing-images.txt`; the HTTPS access log shows 200 for both; the Backup page shows the notice; Images (.zip) shows the failure page naming the images.
- Estimate details: unchanged; no retrospective until evidence exists.

## Closeout

- Stages 1–6 complete, each with its own commit and summary entry; Stage 7 pending deployment.
- Planning history: Step 1 draft a49b402 and approval 25e8491; Step 2 draft 7988488 and approval 4489afb; Step 3 draft ff0a9fd and approval 44b95cb. The draft commits were made because a session hook required every change to be committed; each is labeled "draft, not approved" and the approval commits carry the approved state.
- Smoke set: `./v3 test` 507 run, 507 passed. Targeted tests per stage are listed above. The full suite was not run (left to the maintainer).
- Browser: `tests/browser/archive_export_browser.mjs` passed locally with Playwright's Chromium (playwright-core linked into an ignored `node_modules/`).
- Final diff review: 20 files outside plans; no dependency, schema, configuration or read-model change; one new file inside content archives and one small JSON notice beside the database.
- Unverified: production behaviour on mitrapclub.com (Stage 7); physical phones and assistive technology.
- Cycle retrospective: 0.70 reaffirmed for Stages 1–6; maintainer comfortable-fit judgment pending.

*— Claude (Opus 5.5) · 2026-12-07 UTC*
