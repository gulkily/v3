# PDF support checklist

Coordination record for PDF files on v3: a member attaches a PDF to a post, and anyone who can read the post can open or download it. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by Ilya on 2026-12-24. Approver: Ilya.

Storage changes: none expected in any item. The file's details are a line in the signed post, and the file sits outside Git, as with images and audio.

## Resume here

Next: item 1 `attachment_kinds` (one-shot); waiting on Ilya's go-ahead and the MVP line (question 1). No feature branch yet. This checklist is on branch `plans/pdf-support`. Last session: 2026-12-24 UTC.

## What prompted it

"we need to add support for pdf files to v3, please write an epic" (Ilya, 2026-12-24)

No backlog item asked for this before. [Feature priorities](../product/v3_feature_priorities.md) lists PDFs beside images and recordings as a likely next attachment type.

## How it would work

1. An approved member opens the composer's ··· menu, picks "Attach PDF" and chooses a file.
2. The composer shows the file's name and size, with Remove.
3. The browser adds a line to the post naming the file's hash, size and name, then signs the post. The file uploads beside it.
4. The post shows a small card with the file's name and size, and two links: Open and Download. Both are plain links, so they work without JavaScript.
5. Deleting the post deletes the file, unless another post uses the same one.

## What is there today

Read at `8f66035`. Each item re-checks its own part before planning.

- **Audio is the closest model.** [Its cycle](./audio_files/audio_files_step4_implementation_summary.md) covered the signed line, content check, private store, permission, serving, composer and deletion. PDFs need no player and no length check.
- `src/ForumRewrite/Audio/`: `AudioReference.php`, `AudioInspector.php` and `AudioStore.php` are the three classes a PDF would mirror.
- `src/ForumRewrite/Http/AudioController.php`: serves a file by its hash, with partial downloads, a one-year browser cache and `?download=1`.
- `src/ForumRewrite/Write/LocalWriteService.php` (`createPreparedPost`): takes an optional image and an optional audio file as separate arguments.
- `src/ForumRewrite/Images/ImageBackup.php`, `ImageRestore.php` and `src/ForumRewrite/Import/InstanceImageImport.php`: backup, restore and import, for images only.
- `public/quill.py` and `public/quill.php`: `--image` only.

**Audio was never added everywhere images are handled.** These places recognize an `Image-v1:` line but not an `Audio-v1:` line. The first was confirmed by running the function; the rest are from reading the code. None was reproduced on a live site.

- `src/ForumRewrite/Support/ThreadLabels.php`: with `FORUM_HASHTAG_SELF_TAGS_ENABLED` on, "New verse #rapclub" tags the thread when an image is attached, but not when a recording is.
- `src/ForumRewrite/Http/AtomFeed.php`: no note that the file is missing from the feed.
- `src/ForumRewrite/Http/ApiTextController.php`: no note that the file needs a separate backup.
- `src/ForumRewrite/Write/SignedPostBundleValidator.php`: refuses image lines on the signed-bundle path, but not audio lines.
- `public/assets/offline_reader.js`: shows the raw `Audio-v1:` line offline.

A third type copied the same way would add a third set of gaps, so item 1 comes first.

## Items

- [ ] **1. `attachment_kinds`** (one-shot; estimate 0.40) — one server-side list of attachment types that the places above ask, with image and audio as its first two entries. Closes the audio gaps. Existing posts, links and addresses stay the same.
  - Done when: an audio post reads correctly in feeds, labels, the text API and offline, and a test fails if a listed type is missing from any of those places.
  - Status: not started.
- [ ] **2. `pdf_attach`** (staged; estimate 0.75) — attach, sign, store, open, download and delete a PDF, behind a feature flag that is off by default. Same permission as images: approved members.
  - Includes: a check of the file's contents, not its name; a refusal that says what to do next and keeps the draft; the file's name as the title of a post with no text; "PDF unavailable offline" in the offline reader.
  - Done when: Ilya attaches a PDF from his iPhone, opens it, gets back to the thread and downloads it.
  - Status: not started. Needs answers to questions 2–6.
- [ ] **3. `attachment_backup`** (staged; estimate 0.55) — PDFs and audio join the backup download, restore and import from another instance. Today only images do.
  - Why it's in the MVP: [PRINCIPLES.md](../../PRINCIPLES.md) rules out features whose data can't be exported.
  - Done when: a site restored from its own backups opens every PDF and plays every recording.
  - Status: not started.
- MVP line (proposed): items 1–3. The flag goes on for zenmemes.com after item 3.
- [ ] **4. `pdf_quill`** (one-shot; estimate 0.25) — `--pdf` in `quill.py` and `quill.php`, and `/llms.txt` tells agents how to attach and fetch a PDF.
  - Status: not started. Can run any time after item 2.
- [ ] **5. `pdf_outbox`** (one-shot; estimate 0.20) — a PDF post waits in the Outbox and sends later, like image and audio posts.
  - Status: blocked on `outbox_attachments` (Step 1 approved 2026-12-21, on branch `plans/outbox-attachments`; not built). Until then the Outbox refuses a PDF with a plain message, as it does audio.
- [ ] **6. `pdf_preview`** (staged; estimate 0.50) — a picture of the first page on the card and in lists.
  - The catch: neither PHP nor the browser can draw a PDF page by itself. It needs a program on the server (such as `pdftoppm`) or a large third-party script (such as PDF.js), and either needs Ilya's approval first. Another choice is to let the author attach an image as the cover.
  - Status: not started.
- [ ] **7. `pdf_text`** (staged; estimate 0.50) — the PDF's text can be searched on the site and read by agents without downloading the file. It has the same catch as item 6 (`pdftotext`, or a limited reader of our own), and scanned pages have no text to find.
  - Status: not started.

## Risks to settle early

- **iPhone home-screen app** (item 2). A PDF opened inside the installed app may leave no way back to the thread. Test on Ilya's iPhone before building the rest of the card. Fallback: open it outside the app, or offer only Download.
- **Upload limits on the server** (item 2). PHP has its own size limits, separate from v3's. Check what zenmemes.com allows before choosing a cap. The deploy runbook records needed values only for the Rap Club host.
- **Hidden details inside the file** (item 2). A PDF can carry its author's name and the software used. v3 re-encodes photos, but rewriting a PDF is not practical.
- **Unsafe files** (item 2). A PDF can contain links and scripts. Limit uploads to approved members, check the contents, and always send the file as `application/pdf` with `nosniff`. v3 will not scan for viruses.
- **`#members-only` posts** (item 2). That plan, still awaiting approval, hides the thread. File addresses are served by hash without looking up the post, so anyone holding the address could still open the PDF. Images and audio work the same way. Item 2 says so, or fixes it for all three.
- **Two lists of attachment types** (items 1 and 5). `outbox_attachments` plans a browser-side list with a handler per type. Item 1 covers only the server and uses the same type names.

## Decisions so far

- PDF support is wanted, planned as an epic. (Ilya, 2026-12-24)

Everything else here is a proposal.

## Open questions

1. Is items 1–3 the right MVP line, with the flag staying off on zenmemes.com until backups cover PDFs? (epic) Proposed: yes.
2. How large may a PDF be? (item 2) Proposed: 10 MiB each and 512 MiB for the whole site, if the server allows it. Images stop at 5 MiB, and audio at 8 MiB (18 MiB on Rap Club).
3. Should tapping the file open it or download it? (item 2) Proposed: open it in the browser's own viewer, with Download beside it.
4. How many per post? (item 2) Proposed: one PDF, which can sit beside an image or a recording.
5. Should the composer show the author name found inside the PDF before posting? (item 2) Proposed: yes, when there is one we can read.
6. Should the signed line be `Pdf-v1:` or a general `File-v1:` that names its type? (item 2) Proposed: `File-v1:`, accepting only PDF for now, so another document type later needs no new format.

## Later, not planned

- Other document types, such as text files, slides or spreadsheets.
- A page listing every PDF on the site, like the Gallery.
- Keeping chosen PDFs on the device for offline reading.
- PDFs in private messages.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
