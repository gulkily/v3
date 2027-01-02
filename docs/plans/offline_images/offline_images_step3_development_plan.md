> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.85**
Status: awaiting approval (written 2027-01-02)
Step 2: approved 2027-01-02, commit `530c837`.
Feedback item: PF-20261111-F14 (Better offline image presentation).

Storage changes: none in the read model. None in the saved archive. Two new private files beside the image store: the pack, and a small `Key: value` notes file for the pack.

# Step 3: Development Plan — Offline images

## Changes from Step 2, for approval

Planning found three places where a simpler design gives the same result. Approval of this plan approves them.

1. **The archive does not name the pack.** Step 2 added rows to the archive's `metadata` table. In this plan the device says which pack it has and how much of it, in the one request. The server answers with the part that the device needs. The archive does not change, so the ⚠ archive change in Step 2 is removed.
2. **A removal reaches a device inside the pack.** Step 2 said that a device deletes each image that the archive does not name. The service worker does not read the archive. In this plan, a removal also adds a short "removed" entry to the end of the pack. The device reads it in its next request and deletes the image.
3. **A blank entry stays until it is the oldest.** Step 1 said that the next shrink drops a blank entry. In this plan a shrink only cuts from the start of the pack, so that a device can keep its place. A blank entry leaves when it reaches the start.

One fact is new: the offline reader has no thumbnail code for Board rows. Stage 7 adds it. This raises the estimate from 0.80 to 0.85.

## Completion Contract

- Normal entry: a reader opens zenmemes.com online one time, or has the app on the home screen.
- End-to-end outcome: with no connection, a recent saved thread shows its image, and its Board row shows a thumbnail.
- Required recovery: a failed or partial download changes nothing on the device, and the next refresh tries again. A pack answer that the device cannot read makes the device drop its images and ask for the pack whole. Offline Reading names the last failure under Details.
- Deployment: no schema change and no rebuild. The first archive publish after the deploy makes the first pack.
- External verification: the maintainer's iPhone SE, app on the home screen, airplane mode. A desktop Chromium pass does not replace it.
- Release condition: PR merged behind `FORUM_OFFLINE_IMAGES_ENABLED`, deployed, iPhone check recorded.

## Key Risks

- **High risk: a removed image stays on the server or a device.** Impact: a removal is not complete. Early validation: Stage 3 test reads the pack bytes after a removal. Mitigation: `ImageStore::remove` blanks the entry under the lock that it already requires.
- **High risk: a device and the server disagree after a shrink.** Impact: wrong or missing images. Early validation: Stage 1 test for the place after one and two shrinks; Stage 8 browser test. Mitigation: each entry carries its name and length; on any failed check the device asks for the pack whole.
- Two writers. Impact: a damaged pack. Early validation: Stage 1. Mitigation: every write takes one `ExecutionLock`.
- iPhone storage. Impact: Safari clears the images after days with no visit. Early validation: Stage 8. Mitigation: the next online launch asks for the pack whole.
- Server without WebP. Impact: no tile. Mitigation: the pack step adds nothing and the reader keeps the text line.

## Stage 1

**Estimate: 0.20**

- Goal: a pack file that can grow, blank an entry and shrink.
- Dependencies: none.
- Expected changes: new `src/ForumRewrite/Offline/OfflineImagePack.php`. Constants `HIGH_MARK_BYTES` (2 MB) and `LOW_MARK_BYTES` (1.5 MB), read only through `marks(): array`. Planned functions: `add(array $reference, string $tilePath): bool`, `has(string $sha256): bool`, `blank(string $sha256): bool`, `shrinkIfPastHighMark(): bool`, `partFor(?string $packName, int $from): array` (the bytes to send, the current pack name, the new place), `remove(): void`. The notes file holds the pack name, the name before it, and where the current pack starts in that one. An entry is one text line (kind, name, type, length) and then the bytes.
- Verification approach: new `tests/OfflineImagePackTest.php`: add, duplicate add, blank (bytes are gone, length is the same), shrink to the low mark, `partFor` for a current device, a device one shrink behind, a device two shrinks behind, an unknown pack name, and two adds at once.
- Estimate details: driver: the place after a shrink; uncertainty: low.
- Risks or open questions:
  - Impact: an off-by-one in the place damages every later image on a device. Early warning: the `partFor` tests. Mitigation: the device also checks each entry.
- Canonical components/API contracts touched: `Support/ExecutionLock` (reuse). New class, because nothing existing holds many images in one file.

## Stage 2

**Estimate: 0.12**

- Goal: the flag, and a pack that follows the saved archive.
- Dependencies: Stage 1.
- Expected changes: `FeatureFlagRegistry.php`: `OFFLINE_IMAGES_ENABLED`, "Offline images", on by default, site-mutable, EXPERIENCE group, after `OFFLINE_RECENT_ENABLED`. `OfflineSnapshotPublisher::publish`: after the build, read the image lines of the archive's posts in post-date order and add each missing tile. The first pack takes the newest images that fit in the low mark. Then shrink if past the high mark. Flag off: `remove()`.
- Verification approach: extend `tests/OfflineSnapshotPublisherTest.php`: first pack order and size, a second publish adds only the new image, a publish past the high mark shrinks, flag off leaves no pack. Flag tests that list all flags.
- Estimate details: driver: reading image lines from the built archive; uncertainty: low.
- Risks or open questions:
  - Impact: making many tiles in one publish is slow on DreamHost. Early warning: time the first publish locally with 100 images. Mitigation: add at most 20 missing tiles for each publish; the next publish continues.
- Canonical components/API contracts touched: `ThumbnailStore::path($reference, 'tile')` (reuse), `PublicOfflineSnapshotBuilder` (read only), `FeatureFlagRegistry` (extend).

## Stage 3

**Estimate: 0.05**

- Goal: a removed image leaves the pack at once.
- Dependencies: Stage 1.
- Expected changes: `ImageStore::remove` calls `OfflineImagePack::blank`. `blank` zeroes the bytes in place and adds a "removed" entry with the image's name to the end.
- Verification approach: extend the image removal test: after `remove`, the tile's bytes are not in the pack file, the pack length grew only by the "removed" entry, and `partFor` gives that entry to a current device.
- Estimate details: driver: small; uncertainty: low.
- Risks or open questions:
  - Impact: `remove` runs with no pack present. Mitigation: `blank` returns false and does nothing.
- Canonical components/API contracts touched: `Images/ImageStore.php` (`remove`, extend).

## Stage 4

**Estimate: 0.08**

- Goal: one address that answers with the part of the pack a device needs.
- Dependencies: Stage 1.
- Expected changes: route `/offline/images.pack` in `Application.php`, with readable query values `pack` (the name the device has) and `from` (its place in bytes). The answer is the bytes from `partFor`, with the current pack name and the new place in response headers, and `Cache-Control: private, no-store`. A private site runs the members check that `sendMembersOfflineSnapshot` runs. Flag off or no pack: 404. Add the route to the API route catalog if the catalog lists `/offline/` routes.
- Verification approach: new `tests/OfflineImagePackRouteTest.php`: whole pack, part, empty part, unknown pack name, flag off, and a signed-out request on a private site (refused).
- Estimate details: driver: the private-site check; uncertainty: low.
- Risks or open questions:
  - Impact: the request starts PHP at each refresh. Early warning: `page_timing` on the route. Mitigation: the route reads two small files and sends bytes; no database.
- Canonical components/API contracts touched: `Application::sendMembersOfflineSnapshot` (pattern), `RouteServices::sendBinary` (reuse).

## Stage 5

**Estimate: 0.18**

- Goal: the device saves the images, in one request for each refresh.
- Dependencies: Stage 4.
- Expected changes: `public/service_worker.js`: a new owned cache `…images`, kept across reader updates like the `assets` cache. After `refreshSnapshot`, `refreshImages()` asks `/offline/images.pack` with the saved pack name and place. It reads whole entries only, saves each image under `/offline/image/<name>`, deletes an image for each "removed" entry, and deletes images that a shrink dropped. It saves the new pack name and place last. A fetch handler answers `/offline/image/<name>` from the cache. A failure is saved beside the snapshot error and leaves the images as they were. The shell pages tell the worker whether the flag is on.
- Verification approach: new `tests/browser/offline_images.mjs` (first part): first download, a second refresh with one new image (one request, small answer), a refresh with no new image (no image bytes), a removal, a shrink (no image downloaded again), a cut-off answer (nothing changes), a bad entry (whole download).
- Estimate details: driver: partial answers and the order of writes; uncertainty: medium (Safari's Cache Storage limits).
- Risks or open questions:
  - Impact: the worker is stopped in the middle of a download. Early warning: the cut-off test. Mitigation: the place is saved only after the entries before it are saved.
- Canonical components/API contracts touched: `service_worker.js` owned caches, `refreshSnapshot`, `SNAPSHOT_ERROR_KEY` pattern (extend).

## Stage 6

**Estimate: 0.10**

- Goal: a saved thread shows its image offline.
- Dependencies: Stage 5.
- Expected changes: `public/assets/offline_reader.js`: before it draws, the reader reads the list of saved image names from the images cache. In `nl2br`, an image line whose image is saved becomes an image with the stored width and height and the description as its text alternative. An image that is not saved keeps "Image unavailable offline". Photo details stay as they are. No tap action. CSS reuses the online thread image rule.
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
- Expected changes: Offline Reading (`offline_health.js`) gets one line with the saved image count and size, and the last image failure under the existing Details. `docs/concepts/image_serving.md`: replace "The offline web app keeps no images", and add the pack to what a removal clears. New `docs/concepts/offline_image_pack.md`. Update PF-20261111-F14. Write the Step 4 summary, open the PR, and give the checkout snippet.
- Verification approach: the smoke set plus the tests above; the full suite is not run. Replay on the iPhone SE after deploy: open online, wait, airplane mode, open a recent thread with an image, open the Board. Then the storage-cleared case: remove the site data, open online, and confirm that the images return. The result goes in the Step 4 summary; until then the item stays `blocked`.
- Estimate details: driver: the iPhone replay needs a deploy; uncertainty: medium.
- Risks or open questions:
  - Impact: the iPhone check fails after merge. Mitigation: the flag switches the feature off; a follow-up goes on a new branch.
- Canonical components/API contracts touched: `offline_health.js` (extend), concept files.

## Concepts touched

- [Image serving](../../concepts/image_serving.md): changed in Stage 8.
- [Feature flags](../../concepts/feature_flags.md): one flag, Stage 2.
- New: Offline image pack, Stage 8.

## Effort snapshot

`v3/offline_images` · Step 3 handoff · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.85** (was 0.80) · new understanding, not new scope: the offline reader has no Board thumbnail code · scope v5 · reference R1 · measured time unknown. Stage estimates are stage work. They are not summed.

## Enhancement Requests

None since Step 2 approval.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
