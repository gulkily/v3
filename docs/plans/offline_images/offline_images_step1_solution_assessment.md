> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.80**
Status: Step 1 approved 2027-01-02 ("approved step 1"), as revision 4: Option E, one growing pack of existing tile copies, limited by file size with a soft edge; a removal blanks the image in place; a device keeps its images after a shrink
Feedback item: PF-20261111-F14 (Better offline image presentation, untriaged) is the closest item. No item asks for saved images by name.

# Step 1: Solution Assessment — Offline images

## Original Query

Please write step 1 of offline images (highly compressed).

## Understood Intent

The offline web app saves post text but no images. Offline, a post with an image shows the line "Image unavailable offline". The request is for the app to save a small, highly compressed copy of each image, so that posts show their images with no connection.

## What exists now

- `public/assets/offline_reader.js` replaces each image line with "Image unavailable offline". The concept file `image_serving.md` says: "The offline web app keeps no images."
- `ThumbnailStore.php` already makes WebP copies on the server: 72 px and 144 px squares, a 480 px tile at quality 80, and 960 px and 1600 px display sizes. A copy is named by the hash of the original, so its address never changes.
- `public/service_worker.js` downloads the saved archive (`/offline/snapshot.sqlite3`) and keeps it in Cache Storage. Each post body in the archive names its images.
- An instance holds at most 1024 images (`ImageStore::MAX_OBJECTS`).

Measured on zenmemes.com on 2027-01-02 (saved archive: 1.9 MB, 201 threads, 69 images):

| Copy | Each (average) | All 69 |
| --- | --- | --- |
| Originals | 110 KB | 7.6 MB |
| Tile today, 480 px, quality 80 | 15 KB | 1.0 MB |
| 480 px, quality 30 | 8 KB | 0.5 MB |
| 320 px, quality 40 | 4 KB | 0.3 MB |
| 240 px, quality 30 | 2 KB | 0.16 MB |
| 32 px preview | 0.1 KB | 8 KB |

A sample sheet with two site images at each size was shared in chat. Small text in a wide screenshot is not readable at any of these sizes.

## Problem Statement

A reader with no connection cannot see the images in saved posts.

## All options

- Offline, a saved thread shows the image in the place of the "Image unavailable offline" line.
- The original is not changed. Online pages are not changed.
- An image that was removed on the server is removed from the device at the next archive refresh.
- A private site sends the copies only to members, as it does for the saved archive.
- New feature flag `FORUM_OFFLINE_IMAGES_ENABLED` ("Offline images"), on by default, site-mutable. With the flag off, the app saves no images.

## Concepts touched

- [Image serving](../../concepts/image_serving.md): one new copy size; the line "keeps no images" changes.
- [Feature flags](../../concepts/feature_flags.md): one flag added.
- Saved archive (offline snapshot): read for the image list. Changed only in Option D.

## Option A — Every image, one small file each

**Estimate: 0.55**

Storage changes: none in the read model. `ThumbnailStore.php` gets one new size, "offline", in its copies folder.

The server makes one highly compressed WebP copy of each image. After each archive refresh, the service worker downloads the copies that the device does not have and deletes the copies that the archive no longer names. The offline reader shows the copy.

- Pro: every public image is on the device with no earlier visit to its thread.
- Pro: a copy never changes, so a device downloads each image one time. A new image costs one small request.
- Pro: reuses `ThumbnailStore.php`, the image addresses, direct serving and Cache Storage.
- Con: the first download is one request for each image (69 today, 1024 at most). It must run after the archive is saved, a few requests at a time.
- Con: the server makes each copy on first request. The copies must be made when the archive is published, not by the first phone.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option B — Every image in one pack file

**Estimate: 0.70**

Storage changes: none in the read model. One new published file beside the saved archive.

The server puts all compressed copies into one file. The service worker downloads that file after the archive, and the offline reader cuts each image out of it.

- Pro: one request. All images arrive, or none.
- Con: one new image makes every device download the whole pack again (0.5 MB today, about 8 MB at 1024 images).
- Con: a new file format, a new builder and a new reader path. Nothing existing serves it.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option C — Keep the images this device has shown

**Estimate: 0.30**

Storage changes: none.

No new copy. When a page shows an image online, the service worker keeps the tile copy. Offline, the reader shows a kept image and keeps the text line for the others.

- Pro: the smallest change. No server work.
- Con: only images that the reader saw online are there. A fresh install has none.
- Con: not highly compressed: the tile is 15 KB, twice the proposed copy.
- Con: the device cannot tell when to delete an image, except by its own limit.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Option D — Tiny previews inside the saved archive

**Estimate: 0.30**

Storage changes: none in the read model. ⚠ The saved archive gains a preview for each image and goes to a new version.

Each image gets a 32 px preview of about 0.1 KB, stored in the archive. Offline, the reader shows the preview, blurred, at the image's real shape.

- Pro: costs almost nothing (8 KB for 69 images) and arrives with the text.
- Pro: can combine with Option A or C as the stand-in while a copy is missing.
- Con: shows colour and shape only. It does not show the image.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Recommendation

Original (2027-01-02), replaced by the revised direction below: Option A, with a copy of 480 px at quality 30.

- It is the only option where every image is on the device and each image is downloaded one time.
- 480 px fills a phone column. Quality 30 halves the tile's size, to about 8 KB each: 0.5 MB today and about 8 MB at the 1024 image limit.
- It is a complete vertical slice: install the app, go offline, open a saved thread, see its image.
- At 0.55 it fits one cycle. Option D can follow as a one-shot if a missing copy needs a better stand-in. Option B stays available if the request count is a problem on a real phone.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Revised direction (revision 1, 2027-01-02): Option E — one growing pack

**Estimate: 0.75**

Storage changes: none in the read model. One new published pack file. ⚠ The saved archive's `metadata` table gains one row that names the current pack.

The maintainer asked for Option A's result with Option B's single request. He also set the copy and the count. This revision replaces the recommendation above, and the 480 px at quality 30 copy.

- **Copy.** The existing tile from `ThumbnailStore.php` (480 px, quality 80, about 15 KB). No new size.
- **Count.** The newest 100 public images. That is about 1.5 MB on a device.
- **Pack.** One file holds the tiles, one after another. Each entry starts with its own name and length, so the file needs no separate list.
- **New image.** The server adds the tile to the end of the pack. It does not make the pack again.
- **Device.** The service worker remembers how much of the pack it has. At each refresh it asks for the part after that, in one request. It gets only the new images. With no new image, the answer is empty.
- **Device limit.** The device keeps the newest 100 images and deletes older ones.
- **Rebuild.** The pack is made again, with a new name, in two cases: an image in it is removed on the server, or it holds 200 images. The new pack holds the newest 100. The saved archive names the current pack, so a device sees the new name at its next refresh and downloads that pack whole, one time.
- **Reader.** The offline reader shows a saved tile in the place of "Image unavailable offline". A post whose image is older than the newest 100 keeps the text line.

This is a complete vertical slice: install the app, go offline, open a recent thread, see its image. At 0.75 it fits one cycle.

What it adds over Option A: a pack format, a step that adds to the pack when an image is published, a rebuild step, and a device path that reads a partial answer. What it removes: the new copy size, and the one request for each image.

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Revised direction (revision 2, 2027-01-02): size limit with a soft edge

**Estimate: 0.75**

Storage changes: none in the read model. One new published pack file. ⚠ The saved archive's `metadata` table gains one row that names the current pack.

The maintainer asked for the limit to be a file size, with a soft edge. This revision replaces the **Count**, **Device limit** and **Rebuild** lines of revision 1. The other lines stay.

- **Limit.** The pack has two sizes: a high mark and a low mark. Proposed: 2 MB and 1.5 MB (open question 9).
- **Growth.** A new image is added to the end, as in revision 1. The pack can grow to the high mark.
- **Shrink.** When the pack is past the high mark, the server makes it again with a new name. The new pack keeps the newest images that fit in the low mark and drops the oldest. At about 15 KB for each image, a shrink occurs after about 33 new images.
- **Removal.** Replaced by revision 3 below. Was: an image that is removed on the server also makes a new pack, at once.
- **First build.** The first pack is filled with the newest images, by post date, up to the low mark. That is about 100 images.
- **Device.** The device holds what the current pack holds, so it holds 2 MB at most. It has no count of its own. When the archive names a new pack, the device changes to it.
- **Reader.** A post whose image is not in the pack keeps the "Image unavailable offline" line.

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Revised direction (revision 3, 2027-01-02): a removal does not make a new pack

**Estimate: 0.75**

Storage changes: as revision 2.

The maintainer saw that a new pack for each removal is a way to overload the server and every device: "this sounds like a DoS opportunity, we can also just remove them?" This revision replaces the **Removal** line of revision 2.

- **Removal on the server.** The server blanks the image's bytes in the pack, in place, at once. The pack keeps its name and its length, so no device downloads anything again. The next shrink drops the blank entry.
- **Removal on a device.** The saved archive no longer names the image. At its next refresh, the device deletes each saved image that the archive does not name.
- **Result.** Only a shrink makes a new pack. A shrink needs about 0.5 MB of new images, so removals cannot cause one.

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Revised direction (revision 4, 2027-01-02): answers to questions 6, 9 and 10

**Estimate: 0.80**

Storage changes: none in the read model. One new published pack file. ⚠ The saved archive's `metadata` table gains the current pack's name and the place where it starts in the pack before it.

- **After a shrink.** A device keeps the images it has. The saved archive says where the new pack starts in the old pack. The device drops the part before that and continues with the new pack. A device that missed more than one shrink downloads the pack whole.
- **Marks.** 2 MB and 1.5 MB are the defaults. Each is one named constant in the code, so a later change is one line.
- **Later.** The marks are fixed in this cycle. The code reads them in one place, so a later cycle can make them site settings, or calculate them, and change nothing else.

The cycle now is: Option E, with the size limit and soft edge (revision 2), removal in place (revision 3) and these answers. At 0.80 it fits one cycle.

*— Revised by Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Open questions

1. "Is the offline copy 480 px at quality 30, or smaller?" Answered 2027-01-02: "The existing thumbnails are OK." The tile is used.
2. "Does a device save every public image, or only the images of the newest threads?" Answered 2027-01-02: "the most recent 100 images".
3. "Do offline Board rows and cards show a thumbnail from the same copy?" Recommended: yes, scaled by the browser.
4. "Does a tap on an offline image do anything?" Recommended: no. The full image needs a connection.
5. "Online on a weak connection, does a page show the offline copy while the full image loads?" Recommended: not in this cycle. A swap after first paint conflicts with the first-paint rule.
6. "After a shrink, does a device download the new pack whole (about 1.5 MB), or keep the images it has?" Answered 2027-01-02: "keep the images it has". The archive then also says where the new pack starts in the old pack, and the device drops the part before that. This adds 0.05 to the estimate. A device that missed more than one shrink downloads the pack whole. (Revision 3: a removal no longer causes a download.)
7. "Is 100 a fixed number, or a site setting?" Replaced 2027-01-02 by the size limit: "let's determine the limit by file size and have a soft edge".
8. "Is 'most recent' the date of the post that holds the image?" Recommended: yes, for the first build. After that, the order is the order in which images are published.
9. "Is the high mark 2 MB and the low mark 1.5 MB?" Answered 2027-01-02: "these are the defaults, make them as constants so that we can iterate on this later."
10. "Are the two marks fixed numbers, or site settings?" Answered 2027-01-02: "fixed in this cycle, anticipate dynamic in the future."

## Risks

- iPhone storage. Safari can clear Cache Storage after some days with no visit. The app then downloads the copies again. The images use a cache of their own, so a reader update does not delete them.
- Server load. Up to 1024 copies made at once would stall DreamHost. The copies are made in small batches when the archive is published.
- Removal. A device that stays offline keeps a removed image until its next refresh. The maintainer accepted this for browser caches in `image_loading` ("best effort to catch up").
- Private sites. A copy must go through the members check. Direct serving stays off there (PF-20261202-F03).
- Partial answers (revision 1). On a public site the web server answers a request for part of a file by itself. On a private site the pack goes through the members check, so the application must answer a partial request too.
- Two writers (revision 1). Two images published at the same moment must not damage the pack. The add step takes a lock, and the device checks each entry's name and length before it saves the entry.
- Removal (revision 1, replaced by revision 3). A removed image must leave the pack at once. The server blanks it in place. A test must show that the removed bytes are gone from the published file.
- No WebP on the server. Without GD WebP there is no compressed copy. The reader keeps the text line.

## Effort snapshot

`v3/offline_images` · Step 1 intake and handoff · 2027-01-02 UTC · rater: Claude (single, exposed; repository and production sizes inspected before rating) · **0.55** for Option A (B 0.70, C 0.30, D 0.30; alternatives, not summed) · scope v1 from `1c4cbb4` · reference R1, hashes not re-verified · measured time unknown.

Revision 1 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.75** for Option E (was 0.55 for Option A) · scope v2: changed scope at the maintainer's request (one growing pack, newest 100, existing tile), not new understanding · reference R1.

Revision 2 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.75** reaffirmed for Option E with a size limit and soft edge (0.80 if open question 6 is answered "keep") · scope v3: changed scope at the maintainer's request · reference R1.

Revision 3 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.75** reaffirmed · scope v4: a removal blanks the image in place (maintainer's review comment) · reference R1.

Revision 4 · 2027-01-02 UTC · rater: Claude (single, exposed) · **0.80** (was 0.75) · scope v5: a device keeps its images after a shrink (maintainer's answer to question 6); marks as constants · reference R1.

## Enhancement Requests

- Request: "The existing thumbnails are OK, keep it to the most recent 100 images for the offline store. It would be ideal to have Option A with the addition of it only being 1 request [...] adding to the pack dynamically (and occasionally removing older or rebuilding)" (maintainer, 2027-01-02) / Disposition: in scope; Step 1 revised as Option E / Approval status: awaiting Approved Step 1 / Outcome: revision 1 above.
- Request: "let's determine the limit by file size and have a soft edge (so that we shrink it once it's past a certain size to a size that's n smaller)" (maintainer, 2027-01-02) / Disposition: in scope; Step 1 revised / Approval status: awaiting Approved Step 1 / Outcome: revision 2 above.
- Request: on the Removal line, "this sounds like a DoS opportunity, we can also just remove them?" (maintainer, review comment, 2027-01-02) / Disposition: in scope; Step 1 revised / Approval status: awaiting Approved Step 1 / Outcome: revision 3 above.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
