# Offline image packs

Purpose: Let the offline web app show recent images with no connection, in one small request for each refresh, without filling the server or a phone.
Scenario: a member posts an image. The next time the saved archive is published, the image's tile (the 480px WebP copy the gallery already uses) is added to the end of the newest pack. A reader's app refreshes, asks for the part of that pack it does not have, and saves the image. Offline, the thread shows the image, its Board card and its Recent row show a thumbnail. An image that is not on the device keeps the line "Image unavailable offline".

Packs: numbered files, `1.pack`, `2.pack`, beside the image root (`<image root>-offline-packs/`), as a mailing list keeps digest volumes. Images are added to the newest pack. When the next image does not fit in 1,440,000 bytes (`PACK_BYTES`), that pack is closed and the next number starts. A closed pack never grows, and every pack is kept. An entry is one text line, `<kind> <sha256> <type> <length>`, then the bytes: `Image` (a copy), `Blank` (a removed copy), `Gone` (tells a device to delete that image). `index.txt` lists each image's pack as `Key: value` lines. Both limits, `PACK_BYTES` and `PACKS_ON_DEVICE` (2), are constants read through `OfflineImagePacks::limits()`, so they can become settings later.

What goes in: only images that the saved archive names, so only public images. The first run takes the newest 96 and sets older ones aside; a run adds at most 20, and the next publish continues. At the instance limit of 1024 images, all packs together are about 15 MB.

Device: the service worker remembers its newest pack and its place in it. A refresh asks `/offline/images/<pack>.pack?from=<place>` and gets only the new part: one request, and two when a pack closed. A new device asks for `newest.pack` and then the pack before it. The device keeps the images of the newest two packs (1.44 to 2.88 MB) and deletes older ones. A cut-off answer changes nothing. A line that is not an entry drops that pack's images, and the pack is downloaded again at the next refresh. Offline Reading lists "Saved images" and, after a failure, "Last image download". Safari can clear the images after days with no visit; the next online launch downloads them again.

Removal: `ImageStore::remove` blanks the copy in its pack at once, in place: the entry becomes `Blank` with zero bytes, and the pack keeps its length, so no device downloads anything again. A `Gone` entry goes on the end of the newest pack, and a device deletes the image at its next refresh. A device that stays offline keeps the image until then.

Access: the packs are sent by the application, never straight by the web server, with `Cache-Control: private, no-store`. On a members-only site the members' check runs first.

Flag: **Offline images** (`FORUM_OFFLINE_IMAGES_ENABLED`, on by default; it needs **Image attachments** on). Off: the next archive publish deletes the packs, the address answers 404, and a device deletes its images at its next refresh.

Sources: [packs](../../src/ForumRewrite/Offline/OfflineImagePacks.php), [pack step](../../src/ForumRewrite/Offline/OfflineImagePackSync.php), [route](../../src/ForumRewrite/Application.php), [device](../../public/service_worker.js), [reader](../../public/assets/offline_reader.js), [tests](../../tests/OfflineImagePacksTest.php), [pack step tests](../../tests/OfflineImagePackSyncTest.php), [route tests](../../tests/OfflineImagePacksRouteTest.php), [browser acceptance](../../tests/browser/offline_images.mjs), [plan](../plans/offline_images/offline_images_step3_development_plan.md).

Related: [image serving](image_serving.md) makes the tile and owns removal. [Recent conversation](recent_conversation.md) rows show the thumbnail offline.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
