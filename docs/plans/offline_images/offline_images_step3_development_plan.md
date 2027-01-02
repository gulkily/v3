> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.80**
Status: Step 3 approved 2027-01-02 ("approved step 3"), as revision 1: numbered packs of 1,440,000 bytes; a full pack is closed and kept; a device keeps the newest two packs
Step 2: approved 2027-01-02, commit `530c837`.
Feedback item: PF-20261111-F14 (Better offline image presentation).

Storage changes: none in the read model. None in the saved archive. New private files beside the image store: the numbered packs, and one small `Key: value` index file.

# Step 3: Development Plan — Offline images

## Revision 1 (2027-01-02): numbered packs

The maintainer found the first draft's single pack, with pack names and a place that moves after a shrink, "complicated problem-prone". He set this design: "we should have a pack that grows until a certain size and then a new pack is created, while the old pack is kept", as mailing list digests do. His answers: a pack is 1,440,000 bytes; a first download of more than one request is acceptable; removal stays whole in this cycle. Stages 1 to 5 are written again for this design. Stages 6 to 8 are as before.

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Changes from Steps 1 and 2, for approval

Approval of this plan approves these changes.

1. **Numbered packs replace the soft edge.** Packs are numbered 1, 2, 3. Images are added to the newest pack. When the next image does not fit in 1,440,000 bytes, that pack is closed and the next number starts. A closed pack does not grow. There is no shrink. The high mark and low mark of Step 1 are replaced by two constants: `PACK_BYTES` (1,440,000) and `PACKS_ON_DEVICE` (2).
2. **A device keeps the newest two packs.** It holds between 1.44 MB and 2.88 MB, about 95 to 190 images. When it starts a new pack, it deletes the images of the oldest pack it has. "Keep after a shrink" (Step 1, question 6) is not needed.
3. **The server keeps every pack.** At the instance limit of 1024 images, all packs together are about 15 MB.
4. **The archive does not name a pack.** The ⚠ archive change in Step 2 is removed. Each pack answer says whether the pack is closed and which pack is the newest.
5. **A removal reaches a device inside the newest pack.** The server blanks the image in place, in the pack that holds it. That pack keeps its length. The server also adds a short "removed" entry to the end of the newest pack. The device reads it at its next refresh and deletes the image.
6. **Requests.** A refresh is one request, and two when a pack closed since the last refresh. A first download is two requests.

Open question: "Does a device keep the newest two packs?" Recommended: yes. One pack would leave a device with almost no images just after a pack closes.

One fact is new since Step 2: the offline reader has no thumbnail code for Board rows. Stage 7 adds it.

## Completion Contract

- Normal entry: a reader opens zenmemes.com online one time, or has the app on the home screen.
- End-to-end outcome: with no connection, a recent saved thread shows its image, and its Board row shows a thumbnail.
- Required recovery: a failed or partial download changes nothing on the device, and the next refresh tries again. A pack answer that the device cannot read makes the device drop that pack's images and ask for the pack from the start. Offline Reading names the last failure under Details.
- Deployment: no schema change and no rebuild. The first archive publish after the deploy makes the first pack.
- External verification: the maintainer's iPhone SE, app on the home screen, airplane mode. A desktop Chromium pass does not replace it.
- Release condition: PR merged behind `FORUM_OFFLINE_IMAGES_ENABLED`, deployed, iPhone check recorded.

## Key Risks

- **High risk: a removed image stays on the server or a device.** Impact: a removal is not complete. Early validation: Stage 3 test reads the pack bytes after a removal. Mitigation: `ImageStore::remove` blanks the entry under the lock that it already requires.
- **High risk: a device and the server disagree about a pack.** Impact: wrong or missing images. Early validation: Stage 5 tests for a cut-off answer and a bad entry. Mitigation: each entry carries its name and length; on any failed check the device drops that pack's images and asks for the pack from the start.
- Two writers. Impact: a damaged pack. Early validation: Stage 1. Mitigation: every write takes one `ExecutionLock`.
- iPhone storage. Impact: Safari clears the images after days with no visit. Early validation: Stage 8. Mitigation: the next online launch downloads the newest two packs.
- Server without WebP. Impact: no tile. Mitigation: the pack step adds nothing and the reader keeps the text line.

## Stage 1

**Estimate: 0.15**

- Goal: numbered pack files that grow, close, and blank an entry.
- Dependencies: none.
- Expected changes: new `src/ForumRewrite/Offline/OfflineImagePacks.php`. Constants `PACK_BYTES` (1,440,000) and `PACKS_ON_DEVICE` (2), read only through `limits(): array`. Planned functions: `add(array $reference, string $tilePath): bool` (closes the newest pack and starts the next when the tile does not fit), `has(string $sha256): bool`, `blank(string $sha256): bool`, `newest(): int`, `isClosed(int $pack): bool`, `read(int $pack, int $from): string`, `removeAll(): void`. An entry is one text line (kind, name, type, length) and then the bytes. The index file has one `Key: value` line for each image: its name and its pack.
- Verification approach: new `tests/OfflineImagePacksTest.php`: add, duplicate add, a pack is never larger than `PACK_BYTES`, the next pack starts when a tile does not fit, a closed pack does not change on a later add, blank (bytes are gone, length is the same), read from a place, and two adds at once.
- Estimate details: driver: the close rule and the lock; uncertainty: low.
- Risks or open questions:
  - Impact: two writers damage a pack. Early warning: the two-adds test. Mitigation: every write takes one `ExecutionLock`.
- Canonical components/API contracts touched: `Support/ExecutionLock` (reuse). New class, because nothing existing holds many images in one file.

## Stage 2

**Estimate: 0.12**

- Goal: the flag, and packs that follow the saved archive.
- Dependencies: Stage 1.
- Expected changes: `FeatureFlagRegistry.php`: `OFFLINE_IMAGES_ENABLED`, "Offline images", on by default, site-mutable, EXPERIENCE group, after `OFFLINE_RECENT_ENABLED`. `OfflineSnapshotPublisher::publish`: after the build, read the image lines of the archive's posts in post-date order and add each missing tile, oldest first. The first run starts with the newest images that fit in one pack. Flag off: `removeAll()`.
- Verification approach: extend `tests/OfflineSnapshotPublisherTest.php`: the first pack's order and size, a second publish adds only the new image, a publish that fills the pack starts pack 2 and leaves pack 1 as it was, flag off leaves no packs. Flag tests that list all flags.
- Estimate details: driver: reading image lines from the built archive; uncertainty: low.
- Risks or open questions:
  - Impact: making many tiles in one publish is slow on DreamHost. Early warning: time the first publish locally with 100 images. Mitigation: add at most 20 missing tiles for each publish, oldest first; the next publish continues.
- Canonical components/API contracts touched: `ThumbnailStore::path($reference, 'tile')` (reuse), `PublicOfflineSnapshotBuilder` (read only), `FeatureFlagRegistry` (extend).

## Stage 3

**Estimate: 0.05**

- Goal: a removed image leaves its pack at once.
- Dependencies: Stage 1.
- Expected changes: `ImageStore::remove` calls `OfflineImagePacks::blank`. `blank` zeroes the bytes in place, in the pack that holds the image, and adds a "removed" entry with the image's name to the end of the newest pack.
- Verification approach: extend the image removal test: after `remove`, the tile's bytes are in no pack file, the pack that held it has the same length, and the newest pack ends with the "removed" entry. The same test for an image in a closed pack.
- Estimate details: driver: small; uncertainty: low.
- Risks or open questions:
  - Impact: `remove` runs with no packs present. Mitigation: `blank` returns false and does nothing.
- Canonical components/API contracts touched: `Images/ImageStore.php` (`remove`, extend).

## Stage 4

**Estimate: 0.08**

- Goal: an address for each pack.
- Dependencies: Stage 1.
- Expected changes: routes in `Application.php`: `/offline/images/<number>.pack`, and `/offline/images/newest.pack` for a device that has no pack. A request can ask for the part after a place, with the standard `Range` header. Each answer has two headers: whether the pack is closed, and the number of the newest pack. `Cache-Control: private, no-store`, because a removal can change a closed pack. A private site runs the members check that `sendMembersOfflineSnapshot` runs. Flag off or no such pack: 404. Add the routes to the API route catalog if the catalog lists `/offline/` routes.
- Verification approach: new `tests/OfflineImagePacksRouteTest.php`: a whole pack, a part, an empty part, `newest.pack`, a pack number that does not exist, flag off, and a signed-out request on a private site (refused).
- Estimate details: driver: partial answers and the private-site check; uncertainty: low.
- Risks or open questions:
  - Impact: the request starts PHP at each refresh. Early warning: `page_timing` on the route. Mitigation: the route reads one file and sends bytes; no database. A closed pack can go to direct serving in a later cycle.
- Canonical components/API contracts touched: `Application::sendMembersOfflineSnapshot` (pattern), `RouteServices::sendBinary` (reuse).

## Stage 5

**Estimate: 0.15**

- Goal: the device saves the images.
- Dependencies: Stage 4.
- Expected changes: `public/service_worker.js`: a new owned cache `…images`, kept across reader updates like the `assets` cache. After `refreshSnapshot`, `refreshImages()` asks for the part of its newest pack that it does not have. If the answer says that the pack is closed, it asks for the next pack. A device with no pack asks for `newest.pack`, then the pack before it. It reads whole entries only, saves each image under `/offline/image/<name>` with its pack number, and deletes an image for each "removed" entry. When it starts a new pack, it deletes the images of packs older than the newest two. It saves its pack number and place last. A fetch handler answers `/offline/image/<name>` from the cache. A failure is saved beside the snapshot error and leaves the images as they were. The shell pages tell the worker whether the flag is on.
- Verification approach: new `tests/browser/offline_images.mjs` (first part): first download (two requests), a refresh with one new image (one request, small answer), a refresh with no new image (no image bytes), a removal in the open pack and in a closed pack, a pack that closes (two requests; the oldest pack's images leave), a cut-off answer (nothing changes), a bad entry (that pack is downloaded again).
- Estimate details: driver: partial answers and the order of writes; uncertainty: medium (Safari's Cache Storage limits).
- Risks or open questions:
  - Impact: the worker is stopped in the middle of a download. Early warning: the cut-off test. Mitigation: the place is saved only after the entries before it are saved.
- Canonical components/API contracts touched: `service_worker.js` owned caches, `refreshSnapshot`, `SNAPSHOT_ERROR_KEY` pattern (extend).

## Stage 6

**Estimate: 0.10**

- Goal: a saved thread shows its image offline.
- Dependencies: Stage 5.
- Expected changes: `public/assets/offline_reader.js`: before it draws, the reader reads the list of saved image names from the images cache. In `nl2br`, an image line whose image is saved becomes an image with the stored width and height and the description as its text alternative. An image that is not saved (older than the newest two packs) keeps "Image unavailable offline". Photo details stay as they are. No tap action. CSS reuses the online thread image rule.
- Verification approach: `offline_images.mjs` (second part): offline, a thread with a saved image shows it at the right shape; a thread with an older image shows the text line; nothing moves after first paint. Screenshots at 390 px in Gloss, Gloss Dark and Word 97.
- Estimate details: driver: deciding before paint; uncertainty: low.
- Risks or open questions:
  - Impact: the page draws before the list is read, then changes. Mitigation: the reader waits for the list, as it waits for the archive.
- Canonical components/API contracts touched: `ImageReference::photoDisplay` and `MediaEmbedRenderer` (mirrored, not changed), `offline_reader.js` `nl2br` (extend).

## Stage 7

**Estimate: 0.10**

- Goal: offline Board rows and cards show a thumbnail.
- Dependencies: Stage 6.
- Expected changes: `offline_reader.js`: a row or card whose thread has a saved image gets the thumbnail slot that the online row has, filled from the saved tile and scaled by the browser. The first saved image in the thread is used, as `ListThumbnails` does online. The markup follows the `row_thumbnail` render definition; if the reader can call the compiled definition in `public/assets/render/definitions.js`, it does.
- Verification approach: `offline_images.mjs` (third part): offline Board in list and card views shows thumbnails for threads with saved images and none for the others. Screenshots in the same three themes.
- Estimate details: driver: the reader draws rows with its own code today; uncertainty: medium.
- Risks or open questions:
  - Impact: offline rows differ from online rows. Early warning: screenshot pairs. Mitigation: reuse the definition and its CSS classes.
- Canonical components/API contracts touched: `templates/definitions/` `row_thumbnail` (reuse, not edited), `Images/ListThumbnails.php` (mirrored).

## Stage 8

**Estimate: 0.10**

- Goal: status, documents, and acceptance on the maintainer's iPhone.
- Dependencies: Stages 1 to 7.
- Expected changes: Offline Reading (`offline_health.js`) gets one line with the saved image count and size, and the last image failure under the existing Details. `docs/concepts/image_serving.md`: replace "The offline web app keeps no images", and add the pack to what a removal clears. New `docs/concepts/offline_image_packs.md`. Update PF-20261111-F14. Write the Step 4 summary, open the PR, and give the checkout snippet.
- Verification approach: the smoke set plus the tests above; the full suite is not run. Replay on the iPhone SE after deploy: open online, wait, airplane mode, open a recent thread with an image, open the Board. Then the storage-cleared case: remove the site data, open online, and confirm that the images return. The result goes in the Step 4 summary; until then the item stays `blocked`.
- Estimate details: driver: the iPhone replay needs a deploy; uncertainty: medium.
- Risks or open questions:
  - Impact: the iPhone check fails after merge. Mitigation: the flag switches the feature off; a follow-up goes on a new branch.
- Canonical components/API contracts touched: `offline_health.js` (extend), concept files.

## Concepts touched

- [Image serving](../../concepts/image_serving.md): changed in Stage 8.
- [Feature flags](../../concepts/feature_flags.md): one flag, Stage 2.
- New: Offline image packs, Stage 8.

## Effort snapshot

`v3/offline_images` · Step 3 handoff · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.85** (was 0.80) · new understanding, not new scope: the offline reader has no Board thumbnail code · scope v5 · reference R1 · measured time unknown. Stage estimates are stage work. They are not summed.

Revision 1 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.80** (was 0.85) · changed design at the maintainer's request: numbered packs, no shrink · scope v6 · reference R1.

## Enhancement Requests

- Request: "we should have a pack that grows until a certain size and then a new pack is created, while the old pack is kept. this is how a lot of mailing lists (like risks-digest) is handled." Then: "1,440,000 bytes"; a first download of more than one request is "acceptable"; removal whole in this cycle: "yes" (maintainer, 2027-01-02) / Disposition: in scope; Step 3 revised / Approval status: awaiting Approved Step 3 / Outcome: revision 1.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
