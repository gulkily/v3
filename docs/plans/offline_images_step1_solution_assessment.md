> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](./effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.55**
Status: awaiting approval (written 2027-01-02)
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

- [Image serving](../concepts/image_serving.md): one new copy size; the line "keeps no images" changes.
- [Feature flags](../concepts/feature_flags.md): one flag added.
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

Option A, with a copy of 480 px at quality 30.

- It is the only option where every image is on the device and each image is downloaded one time.
- 480 px fills a phone column. Quality 30 halves the tile's size, to about 8 KB each: 0.5 MB today and about 8 MB at the 1024 image limit.
- It is a complete vertical slice: install the app, go offline, open a saved thread, see its image.
- At 0.55 it fits one cycle. Option D can follow as a one-shot if a missing copy needs a better stand-in. Option B stays available if the request count is a problem on a real phone.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Open questions

1. "Is the offline copy 480 px at quality 30, or smaller?" Recommended: 480 px at quality 30. See the sample sheet.
2. "Does a device save every public image, or only the images of the newest threads?" Recommended: every image.
3. "Do offline Board rows and cards show a thumbnail from the same copy?" Recommended: yes, scaled by the browser.
4. "Does a tap on an offline image do anything?" Recommended: no. The full image needs a connection.
5. "Online on a weak connection, does a page show the offline copy while the full image loads?" Recommended: not in this cycle. A swap after first paint conflicts with the first-paint rule.

## Risks

- iPhone storage. Safari can clear Cache Storage after some days with no visit. The app then downloads the copies again. The images use a cache of their own, so a reader update does not delete them.
- Server load. Up to 1024 copies made at once would stall DreamHost. The copies are made in small batches when the archive is published.
- Removal. A device that stays offline keeps a removed image until its next refresh. The maintainer accepted this for browser caches in `image_loading` ("best effort to catch up").
- Private sites. A copy must go through the members check. Direct serving stays off there (PF-20261202-F03).
- No WebP on the server. Without GD WebP there is no compressed copy. The reader keeps the text line.

## Effort snapshot

`v3/offline_images` · Step 1 intake and handoff · 2027-01-02 UTC · rater: Claude (single, exposed; repository and production sizes inspected before rating) · **0.55** for Option A (B 0.70, C 0.30, D 0.30; alternatives, not summed) · scope v1 from `1c4cbb4` · reference R1, hashes not re-verified · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
