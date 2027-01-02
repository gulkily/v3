> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.80**
Status: built on branch `feat/offline-images` (from `main` at `139af93`); PR #820 open; next permitted action: maintainer review, deploy, and the iPhone check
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

## Stage 5 - The device saves the images

**Original estimate: 0.15**
**Retrospective: 0.18**

- Changes:
  - `public/service_worker.js`: new owned cache `<prefix>images`, kept across reader updates. `refreshImages()` runs after `refreshSnapshot()` in every reader refresh. It asks `/offline/images/<pack>.pack?from=<place>` for the part it does not have, reads whole entries only, saves each image at `/offline/image/<sha256>` with its pack number, deletes an image for each `Gone` entry, goes on to the next pack when the answer says the pack is closed, and deletes the images of packs older than the newest two. The pack number and place are saved last, as `Key: value` text. A fetch handler answers `/offline/image/<sha256>` from the cache, or 404.
  - First download: `newest.pack`, then the closed pack before it.
  - A failure is saved at `/__offline_images_error__` beside the archive's failure, and cleared on the next good refresh.
  - `OfflineReaderController` and `templates/pages/offline_reader.php`: the reader shell carries `data-offline-images`, which the worker reads (as it reads `data-offline-recent`). Flag off: the worker deletes the images cache.
  - New `tests/browser/offline_images.mjs` and `tests/Support/offline_images_browser_fixture.php`.
  - `tests/NextPagePrefetchTest.php`: two stale checks corrected (see Notes).
- Verification:
  - `CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/offline_images.mjs` (Chromium, 375 px): 10 ok. Passed. Covers: a first visit saves every image in the pack and serves it as `image/webp` at 480 px; a refresh with no new image is one request and changes nothing; one new image is one request for a part smaller than 100 KB; a removed image leaves the device; a cut-off entry changes nothing and completes at the next refresh; a line that is not an entry is named, that pack's images are dropped, and the pack is downloaded again; a closed pack takes two requests; a third pack removes the first pack's images; a new device downloads the newest two packs in two requests; flag off means no pack request and no saved image.
  - `./v3 test --smoke OfflineRecentTest OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest NextPagePrefetchTest`: passed. The full suite was not run.
  - `node tests/browser/offline_recent.mjs`: ok, twice. One earlier run failed at "online again, Recent is the live page" with `net::ERR_ABORTED`; it passed on `main` and on two more runs here. Not reproduced; recorded as a possible flake.
- Notes:
  - Baseline failures, fixed here under the project rule: `NextPagePrefetchTest::testShippedLimits` and `::testNoStorePagesAreNotKeptAndOnlyTheNewestFourStay` failed on `main` at `139af93`. `PREFETCH_LIMIT` in `service_worker.js` is 30 (raised when the Tools pages joined what is fetched ahead); the tests still expected 4. They now check 30.
  - The browser test counts pack requests through a small pass-through server, because the built-in PHP server does not log requests that its router answers.
  - The refresh runs when the reader's revision changes, as before. So images arrive with the archive that names them, not sooner.
  - Not verified: iPhone Safari (Stage 8). Safari's Cache Storage limits are the known uncertainty.
- Estimate details: original scope as Step 3 Stage 5; retrospective is higher because of the request counting in the test and the baseline fix.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 6 - A saved thread shows its image offline

**Original estimate: 0.10**
**Retrospective: 0.08**

- Changes:
  - `public/assets/offline_reader.js`: before the archive is drawn, `readSavedImages()` reads the names in the worker's images cache. `nl2br` turns the image line of a saved image into an image with the stored width and height, and the description as its text alternative and caption. An image that is not on the device keeps "Image unavailable offline". Photo details are unchanged. No link, so a tap does nothing.
  - `snapshotPresentation.setSavedImages()` for tests.
- Verification:
  - `node tests/browser/offline_images.mjs`: 12 ok. Passed. New: offline, `/threads/picture-1` shows the image from the device at 3:2, inside its column, with no link; a thread whose image is not on the device shows "Image unavailable offline — Picture 3".
  - Screenshots at 375 px in Gloss, Gloss Dark and Word 97: the image sits in the post between the text and the byline in each. Looked at; passed.
  - `./v3 test --smoke OfflineSnapshotPresentationTest OfflineSnapshotThreadPresentationTest`: passed. The full suite was not run.
- Notes:
  - Reuse: the markup mirrors `MediaEmbedRenderer`'s `post-image` span, so the online CSS applies. No new CSS.
  - The list of saved images is read before the first draw; the reader already waits for the archive at that point, so nothing is added after paint.
- Estimate details: original scope as Step 3 Stage 6; no revision.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 7 - Offline Board cards and Recent rows show a thumbnail

**Original estimate: 0.10**
**Retrospective: 0.09**

- Changes:
  - `public/assets/offline_reader.js`: `threadImages()` finds each thread's first image (the root post's, else the earliest reply's, as `ListThumbnails::forThreads`); `postImages()` finds a post's image (as `ListThumbnails::forPosts`). A Board card whose thread's first image is on the device gets the thumbnail, drawn by the compiled `row_thumbnail` render definition. A Recent row whose post has a saved image gets `item.thumbnail`, which the `recent_entry` definition already draws.
  - `public/assets/site.css`: three rules for `.thread-card--thumb` (the 4.5rem square beside the card's text).
- Verification:
  - `node tests/browser/offline_images.mjs`: 14 ok. Passed. New: offline, the Board card for a thread with a saved image shows a 72 px square thumbnail from the device, linked to the thread, out of the tab order; a thread whose image is not on the device, and a thread with no image, show none; the Recent row does the same.
  - Screenshots at 375 px in Gloss, Gloss Dark and Word 97 (Board), and Gloss (Recent): the thumbnail sits left of the title, and the text does not run under it. Looked at; passed.
  - `./v3 test --smoke` plus the 20 test classes that read `offline_reader.js` or `site.css`: 655 run, 655 passed. Passed. The full suite was not run.
- Notes:
  - Different from the plan: the offline Board draws cards with its own code in every view (it has no list view), so the thumbnail went on the card. The online `thread_card` definition has no thumbnail, so this is new for cards; the online rows and Recent are mirrored. No render definition was edited.
  - A card whose thread's first image is not on the device shows no thumbnail, even if a later image in the thread is saved. This matches the online rule (first image only).
  - Not checked: the other themes (Chicago, Midnight, Ochre, Bubblegum, Spearmint, Engagify, Underground). The rules use only layout properties, and `.thread-row__thumb` keeps each theme's own border.
- Estimate details: original scope as Step 3 Stage 7; no revision.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 8 - Status, documents, and acceptance

**Original estimate: 0.10**
**Retrospective: 0.12** (the iPhone replay is still pending)

- Changes:
  - `public/assets/offline_health.js`: Offline Reading lists "Saved images" (count and size) and, after a failure, "Last image download" with the reason, in the archive section.
  - `FeatureFlagRegistry.php`: the flag now needs **Image attachments** (`requiresEnabledFlag: IMAGE_CONTENT_ENABLED`), and sits in the AUTHORING group beside the other image flags.
  - New `docs/concepts/offline_image_packs.md`. Updated `image_serving.md` (the offline app now keeps images; a removal blanks the pack copy), `recent_conversation.md` (thumbnails offline), `feature_flags.md`.
  - `docs/feedback/items/PF-20261111-F14.txt`: `in-progress`, `locally-verified`; `docs/feedback/README.md` regenerated. `docs/plans/README.md`: one index line.
- Verification:
  - `node tests/browser/offline_images.mjs`: 14 ok, including the two Offline Reading lines (the failure named, then the count and size with no failure). Passed.
  - `./v3 test --smoke` plus `OfflineImagePacksTest OfflineImagePackSyncTest OfflineImagePacksRouteTest ImageContentTest ImageServingTest NextPagePrefetchTest OfflineSnapshotPresentationTest OfflineRecentTest FeatureFlagEvaluatorTest OfflineSnapshotPublisherTest PublicOfflineSnapshotBuilderTest MembersOfflineSnapshotTest MissingImageBackupTest OfflineNavigationWorkerTest`: 633 run, 633 passed. Passed.
  - The 34 test classes that read `FeatureFlagRegistry`, after the flag moved: 691 run, 691 passed. Passed.
  - `./v3 feedback check`: 0 problems. `git diff --check`: clean. Passed.
  - The full suite was not run (project rule).
  - **Pending: the maintainer's iPhone SE replay.** Not run; it needs a deploy. Steps: open zenmemes.com online with the app on the home screen, wait for the refresh, turn on airplane mode, open a recent thread with an image, open the Board. Then the storage-cleared case: remove the site's data, open online, and confirm that the images return. A Chromium pass does not replace this.
- Notes:
  - Different from the plan: the flag is in AUTHORING, not EXPERIENCE. `FeatureFlagsBehaviorTest` requires a flag that needs another flag to sit beside it. With Image attachments off the site shows no images, so the offline app must keep none; the dependency gives that without a second check.
  - Image attachments is off by default on a new instance, so Offline images does nothing there until attachments are on. zenmemes.com has attachments on.
  - Final diff review: 29 files. No read-model or archive schema change; no new dependency; no render definition edited; the only new CSS is three `.thread-card--thumb` rules.
- Estimate details: original scope as Step 3 Stage 8; retrospective is higher because of the flag dependency found in the final review.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Closeout

Unverified, first:

- **The maintainer's iPhone SE, app on the home screen, airplane mode.** Pending; needs a deploy. This is the release condition. It includes the case where Safari has cleared the site's data.
- The time of the first pack step on DreamHost (up to 20 tiles in one archive publish). Not measured.
- True parallel writes to a pack from two processes. The lock is tested in one process only.
- Themes other than Gloss, Gloss Dark and Word 97. Not looked at.
- The full test suite. Not run (project rule).

Completion Contract:

- Normal entry and end-to-end outcome: passed in Chromium (`tests/browser/offline_images.mjs`): a first visit, then no connection, a thread shows its image, and the Board and Recent show a thumbnail. Pending on the iPhone.
- Required recovery: passed in Chromium: a cut-off answer changes nothing; a bad entry is named on Offline Reading and the pack is downloaded again; packs made again are detected by their size.
- Deployment: no schema change and no rebuild. The first archive publish after the deploy makes the first pack.
- Release condition: not met until the iPhone check is recorded.

Changes from the approved Step 3, all recorded in the stages above:

- The hook is in `PublicOfflineSnapshotBuilder::build`, not `OfflineSnapshotPublisher::publish` (Stage 2).
- The first run takes the newest 96 images, not "the newest that fit in one pack" (Stage 2).
- The place is the query value `?from=`, not the `Range` header (Stage 4).
- The thumbnail is on the offline Board's cards; the offline Board has no list rows (Stage 7).
- The flag is in AUTHORING and needs Image attachments (Stage 8).

Baseline failures found on `main` at `139af93` and fixed in this cycle: `ImageContentTest::testBackupInventoriesAndRejectsMissingOrMismatchedPairs` (Stage 3); `NextPagePrefetchTest::testShippedLimits` and `::testNoStorePagesAreNotKeptAndOnlyTheNewestFourStay` (Stage 5).

Commits: planning `59bd19e` (Step 1 approved), `530c837` (Step 2 approved), `139af93` (Step 3 approved, revision 1). Stages: one commit each, `feat(offline_images stage N)`.

## Effort closeout

`v3/offline_images` · Step 4 closeout · 2027-01-02 UTC · Claude (single, exposed) · retrospective **0.90** for the delivered scope (Step 3 projection 0.80). The difference: three baseline test fixes, the skip list for older images, request counting in the browser test, and the flag dependency. Stage retrospectives are stage work and are not summed. Maintainer comfortable-fit judgment: pending. Measured time: unknown.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
