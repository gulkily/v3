> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.80**
Status: Step 2 approved 2027-01-02 ("approved step 2")
Step 1: approved 2027-01-02 as revision 4, commit `59bd19e`.
Feedback item: PF-20261111-F14 (Better offline image presentation) is the closest item.

# Step 2: Feature Description — Offline images

## Problem

The offline web app saves post text but no images. Offline, a post with an image shows "Image unavailable offline".

## User stories

- As a reader with no connection, I want to see the images in recent posts so that a saved thread reads as it does online.
- As a reader on a weak connection, I want the app to get new images in one small request so that a refresh is quick.
- As an operator, I want the image store to stay under a fixed size so that it does not fill the server or a phone.
- As an operator, I want a removed image to leave the store at once so that a removal is complete.
- As an operator, I want a flag so that I can switch the feature off.

## Core requirements

1. **One pack.** The server keeps one pack file of tile copies (480 px, from `ThumbnailStore.php`). A new public image is added to the end. The pack is not made again for a new image.
2. **One request.** At each refresh, a device asks for the part of the pack that it does not have. The answer holds only the new images, or nothing.
3. **Soft edge.** The pack has a high mark (default 2 MB) and a low mark (default 1.5 MB). Past the high mark, the server makes a new pack with the newest images that fit in the low mark. Each mark is one named constant, read in one place.
4. **Keep after a shrink.** After a shrink, a device keeps the images it has and drops only the images that left the pack. A device that missed more than one shrink downloads the pack whole.
5. **Removal.** The server blanks a removed image in the pack, in place, at once. A device deletes each saved image that the saved archive no longer names.
6. **Reader.** Offline, a saved thread shows the saved image in the place of "Image unavailable offline". Board rows and cards show a thumbnail from the same copy. An image that is not saved keeps the text line.
7. **Flag.** `FORUM_OFFLINE_IMAGES_ENABLED` ("Offline images"), on by default, site-mutable. Off: the server keeps no pack and the app saves no images.

## Decisions carried from Step 1

- Questions 1, 2, 6, 7, 9 and 10 were answered by the maintainer.
- Questions 3, 4, 5 and 8 were not answered. This plan uses their recommendations:
  - Board rows and cards show a thumbnail from the same copy (requirement 6).
  - A tap on an offline image does nothing.
  - Online pages are not changed. An online page does not show the saved copy first.
  - The first pack is filled with the newest images by post date. After that, the order is the order in which images are published.

## Delivery scope

Work type: application change.

In scope: the pack on the server (add, blank, shrink), the pack's name in the saved archive, the service worker's download and store, the offline reader's image display, the flag, tests, and the `image_serving.md` concept file.

Out of scope: a new copy size; online pages; images in private messages; a tap action; site settings for the marks; a better stand-in for an image that is not saved (Option D).

Storage changes: none in the read model. One new published pack file. ⚠ The saved archive's `metadata` table gains the current pack's name and the place where it starts in the pack before it.

## Completion boundary

- Normal entry: a reader installs the app from zenmemes.com, or opens it online one time.
- End-to-end outcome: with no connection, the reader opens a recent saved thread and sees its image. On the Board, its row shows a thumbnail.
- Recovery: a failed or partial download leaves the saved images as they were, and the next refresh tries again. A pack that the device cannot read is dropped and downloaded whole. Offline Reading names the last failure under Details, as it does for the archive.
- Release condition: merged behind the flag, deployed, and checked on the maintainer's iPhone in airplane mode.

## Known user and environment

The maintainer, on an iPhone SE (3rd generation), with the app on the home screen, and zenmemes.com on DreamHost.

- Entry: open the app online, wait for the refresh, turn on airplane mode, open a recent thread with an image.
- Failure to handle: Safari clears the app's storage after days with no visit. The next online launch downloads the pack whole.
- Unaided action: open the app online again. Offline Reading shows whether images are saved.
- Evidence: a check on that iPhone. A pass in desktop Chromium does not satisfy this condition.

## Risks

- **Partial answers on private sites.** Impact: a private site cannot use one small request. Earliest validation: before Step 3, check how `Application::sendMembersOfflineSnapshot` sends a file. Mitigation: the application answers a partial request for the pack itself.
- **Two writers.** Impact: two images published at the same moment damage the pack. Earliest validation: a test with two adds at once. Mitigation: the add step takes a lock, and the device checks each entry before it saves the entry.
- **Removed bytes stay.** Impact: a removed image can still be fetched. Earliest validation: a test that reads the published file after a removal. Mitigation: removal goes through `ImageStore::remove`, which already clears the other copies.
- **Shrink and a device disagree.** Impact: a device shows a wrong image or loses all images. Earliest validation: a browser test that runs add, shrink and refresh in order. Mitigation: each entry carries its own name and length, and the device downloads the pack whole when a check fails.

## Shared component inventory

- `src/ForumRewrite/Images/ThumbnailStore.php`: reuse the `tile` copy. No new size.
- `src/ForumRewrite/Images/ImageStore.php` (`remove`): extend, so a removal also blanks the pack entry.
- `src/ForumRewrite/Images/PublishedImages.php`: the pattern for a published file and its members check. The pack is a new file, because nothing existing holds many images in one file.
- `src/ForumRewrite/Offline/PublicOfflineSnapshotBuilder.php` (`writeMetadata`) and `OfflineSnapshotPublisher.php`: extend, to name the pack and to publish it beside the archive.
- `src/ForumRewrite/Application.php` (`sendMembersOfflineSnapshot`): extend, for the pack on private sites.
- `public/service_worker.js` (`refreshSnapshot`, the owned caches): extend. Images get a cache of their own, which a reader update keeps.
- `public/assets/offline_reader.js` (the "Image unavailable offline" line, board rows): extend. Mirror `ImageReference::photoDisplay` and the `row_thumbnail` render definition.
- `src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php`: one flag, in the EXPERIENCE group, after `FORUM_OFFLINE_RECENT_ENABLED`.
- Tests: extend `tests/browser/offline_recent.mjs` patterns for a new browser test; new PHP tests for the pack.

## Concepts touched

- [Image serving](../../concepts/image_serving.md): the line "The offline web app keeps no images" changes. The pack joins the list of copies that a removal clears.
- [Feature flags](../../concepts/feature_flags.md): one flag added.
- Proposed addition: "Offline image pack" (purpose, size marks, add, blank, shrink). To write in Step 4.

## Simple user flow

1. A member posts an image. The server adds its tile to the pack.
2. A reader's app refreshes. It asks for the new part of the pack and saves the image.
3. The reader loses the connection and opens the thread. The image shows.
4. An operator removes the image. The server blanks it in the pack.
5. The reader's app refreshes. The image leaves the device, and the thread shows the text line.

## Success criteria

- Offline, every image in the current pack shows in its saved thread, on a device that never opened the thread.
- A refresh with one new image makes one pack request, and the answer is smaller than 100 KB.
- A refresh with no new image downloads no image bytes.
- The published pack is never larger than the high mark plus one image.
- After a shrink, a device that was up to date downloads no image again.
- After a removal, the image's bytes are not in the published pack, and no device shows it after its next refresh.
- With the flag off, there is no pack and no image request.

## Effort snapshot

`v3/offline_images` · Step 2 handoff · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.80** reaffirmed for the approved Step 1 scope (revision 4) · scope v5 · reference R1 · measured time unknown.

## Enhancement Requests

None since Step 1 approval.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
