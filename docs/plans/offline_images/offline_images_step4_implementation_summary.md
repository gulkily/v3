> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.80**
Status: in progress on branch `feat/offline-images` (from `main` at `139af93`)
Step 3: approved 2027-01-02 as revision 1, commit `139af93`.
Feedback item: PF-20261111-F14 (Better offline image presentation).

Storage changes: none in the read model. None in the saved archive. New private files beside the image store (`<image root>-offline-packs/`): the numbered packs and one `Key: value` index file.

# Step 4: Implementation Summary — Offline images

Step 4 entry · 2027-01-02 UTC · Claude (single, exposed) · **0.80** reaffirmed from Step 3 revision 1 · scope v6 · reference R1.

## Stage 1 - Numbered pack files

**Original estimate: 0.15**
**Retrospective: 0.12**

- Changes:
  - New `src/ForumRewrite/Offline/OfflineImagePacks.php`: `add`, `has`, `blank`, `newest`, `isClosed`, `exists`, `size`, `read`, `entries`, `removeAll`, `limits`. Constants `PACK_BYTES` (1,440,000) and `PACKS_ON_DEVICE` (2), read through `limits()`.
  - Packs live in `<image root>-offline-packs/` as `1.pack`, `2.pack`, with `index.txt` (`Image: <sha256> <pack>`).
  - Entry: one line `<kind> <sha256> <type> <length>`, then the bytes. Kinds: `Image`, `Blank` (same length, zero bytes), `Gone` (no bytes; tells a device to delete).
- Verification:
  - `./v3 test OfflineImagePacksTest`: 6 run, 6 passed. Passed.
  - Covers: add, duplicate add, read from a place, a pack never larger than the limit, the next pack starts when a copy does not fit, a closed pack does not change, blank in a closed pack and in the newest pack (bytes gone, length the same, `Gone` entry at the end of the newest pack), no packs present, two writers, `removeAll`, limits.
- Notes:
  - The two-writers test uses two instances in one process. It shows the index and lock keep one copy of each image; it does not run two processes at the same moment. Not verified: true parallel writes.
  - `exists`, `size` and `entries` are additions to the planned list; the route and tests need them.
  - Reuse: `Support/ExecutionLock`. New class because nothing existing holds many images in one file.
- Estimate details: original scope as Step 3 Stage 1; no revision.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 2 - Flag, and packs that follow the saved archive

**Original estimate: 0.12**
**Retrospective: 0.14**

- Changes:
  - `FeatureFlagRegistry.php`: `FORUM_OFFLINE_IMAGES_ENABLED` ("Offline images"), on by default, site-mutable, EXPERIENCE group, after `FORUM_OFFLINE_RECENT_ENABLED`.
  - New `src/ForumRewrite/Offline/OfflineImagePackSync.php`: `afterArchive()` and `sync()`. It reads the image lines of the published archive's posts in post-date order and adds the tile (`ThumbnailStore::path($reference, 'tile')`) of each image that is not yet known. Flag off: `removeAll()`.
  - `PublicOfflineSnapshotBuilder::build` calls `afterArchive()` after the archive is in place and returns its answer as `image_packs`.
  - `OfflineImagePacks`: `known()`, `skip()`, `started()`, and `Skipped: <sha256>` lines in the index.
- Verification:
  - `./v3 test --smoke OfflineImagePackSyncTest OfflineImagePacksTest FeatureFlagEvaluatorTest OfflineSnapshotPublisherTest PublicOfflineSnapshotBuilderTest OfflineRecentTest PublicOfflineSnapshotManifestTest OfflineSnapshotBootstrapTest`: 571 run, 571 passed. Passed. The full suite was not run.
  - Covers: first run order and the images set aside, the copy in the pack is the tile's bytes, a second run changes no byte, a new image goes to the end, the per-run limit and continuation, a copy larger than a pack is refused, a removed image is not added again, the flag on and off through `afterArchive()`, a standalone source.
- Notes:
  - Different from the plan: the hook is in `PublicOfflineSnapshotBuilder::build`, not `OfflineSnapshotPublisher::publish`. `StaticArtifactBuilder` and the members' archive call the builder directly, so the publisher would miss them.
  - Different from the plan: the first run takes the newest 96 images (`FIRST_RUN_IMAGES`, about one pack of 15 KB tiles), not "the newest that fit in one pack". The fit is not known before the tiles exist. If they do not fit, the rest go to pack 2.
  - Older images are recorded as `Skipped` in the index, so a later run does not add them. An image posted later with an old date is still added.
  - A failure in the pack step does not stop the archive publish. The answer says `failed: …`, and the reason goes to the PHP error log.
  - Not measured: the time of a first run with 96 tiles on DreamHost. A run adds at most 20 (`ADD_LIMIT`).
- Estimate details: original scope as Step 3 Stage 2; retrospective is higher because of the skip list.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 3 - A removed image leaves its pack at once

**Original estimate: 0.05**
**Retrospective: 0.07**

- Changes:
  - `ImageStore::remove` calls `OfflineImagePacks::blank` after it clears the thumbnails and published copies.
  - `tests/ImageContentTest.php`: one stale check corrected (see Notes).
- Verification:
  - `./v3 test --smoke OfflineImagePackSyncTest ImageServingTest ImageContentTest`: the smoke set passed; `ImageContentTest::testBackupInventoriesAndRejectsMissingOrMismatchedPairs` failed. Failed, then fixed (see Notes).
  - `./v3 test OfflineImagePackSyncTest ImageServingTest ImageContentTest MissingImageBackupTest` after the fix: all passed. Passed. The full suite was not run.
  - Covers: after `ImageStore::remove`, the tile's bytes are in no pack, the pack that held it has the same length, its entry reads `Blank`, the newest pack ends with a `Gone` entry for the image; the same for an image in the newest pack; a removal with no pack copy is quiet.
- Notes:
  - Baseline failure, fixed here under the project rule: `ImageContentTest::testBackupInventoriesAndRejectsMissingOrMismatchedPairs` failed on `main` at `139af93`, before this cycle's changes. Its last check expected the content backup (`tar.gz`) to be refused when an original is missing. Since `missing_image_backup`, the content backup is made and lists the image in `missing-images.txt`; only the image backup refuses. The check now asserts that.
- Estimate details: original scope as Step 3 Stage 3; retrospective is higher because of the baseline test fix.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 4 - An address for each pack

**Original estimate: 0.08**
**Retrospective: 0.08**

- Changes:
  - `Application.php`: routes `/offline/images/<number>.pack` and `/offline/images/newest.pack`, sent by `sendOfflineImagePack()`. On a private site the existing members' gate runs first.
  - `OfflineImagePacks::answer($name, $from)`: the bytes from a place, and what the headers carry.
  - Headers: `X-Offline-Pack`, `X-Offline-Pack-Closed` (yes/no), `X-Offline-Pack-Newest`, `X-Offline-Pack-Size`, `X-Offline-Packs-On-Device`. `Cache-Control: private, no-store`.
  - Flag off, or no such pack: 404.
- Verification:
  - `./v3 test --smoke OfflineImagePacksRouteTest OfflineImagePacksTest MembersOfflineSnapshotTest`: 554 run, 554 passed. Passed. The full suite was not run.
  - Covers: no packs (404), a whole pack, `newest.pack`, a part, an empty part (200, no bytes), a place that is not a number, a pack that does not exist, flag off, a signed-out request on a private site (refused, no image bytes), a signed-in member (served), never marked shareable.
- Notes:
  - Different from the plan: the place is the readable query value `?from=<bytes>`, not the `Range` header. A web server in front of PHP can apply `Range` to PHP's output a second time; a query value has one meaning everywhere.
  - `X-Offline-Pack-Size` is new. A device whose place is past the size knows that the packs were made again (flag off, then on) and starts over.
  - Headers are not readable in CLI tests, so the test checks `answer()`, which the headers are written from. Not verified: the header lines on a real web server (checked in the Stage 5 browser test).
  - The API route catalog lists no `/offline/` routes, so no entry was added.
- Estimate details: original scope as Step 3 Stage 4; no revision.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
