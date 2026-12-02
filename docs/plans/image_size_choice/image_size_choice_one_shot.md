Cycle: `v3/image_size_choice`; Mode: one-shot; Record/index: [plans index](../README.md).
Debug mode: enabled (project marker)
Effort study: `railspike-effort` / `v3/image_size_choice`; host ledger [image_size_choice.md](../effort_ledger/image_size_choice.md). Standing P2 enrollment.
Extended estimates: enabled; no separate alternatives or stages.

**Cycle estimate: 0.2**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: thread https://zenmemes.com/threads/thread-20261128194601-14b7ded1 (feedback item PF-20261129-F11). The maintainer: attaching an image "should encourage user to be aware of the space they use and give them options to reduce", "Like there could immediately be three different quality thumbnails with a preselected default? Or under an expando?" Claude suggested a preselected smaller JPEG with each choice showing its resulting size; the maintainer: "this sounds great, do you think this can be a one-shot, or needs a railspike?" Claude answered one-shot; the maintainer (2026-12-01, reply-20261201183241-d428097f): "please make PR, thank you for your thorough review."

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-02 07:41Z): pick an unclaimed one-shot-eligible backlog item, claim it, implement it and open the PR; plus his own "please make PR" in the item's thread. Claim: https://zenmemes.com/threads/thread-20261128194601-14b7ded1#post-reply-20261202074601-48caad02. Not merging or deploying.

Outcome and work type: application change (browser JavaScript, one template partial, CSS). When an image is attached in the composer, a small row of size choices appears under the preview: Full, Smaller and Smallest, each with its size in KiB. Smaller is preselected when it is actually smaller than Full; the chosen version is the one uploaded.

- Full: today's preparation (format kept as JPEG or PNG, at most 2048 px per side, at most 5 MiB).
- Smaller: JPEG at quality 0.85, at most 2048 px. Offered only when it saves at least 10% over Full (a JPEG source already is this).
- Smallest: JPEG at quality 0.7, at most 1024 px. Offered only when it saves at least 10% over the smallest choice before it.
- When only one choice is left, no row is shown.

Excluded: WebP output (Safari can fall back to PNG when asked to encode WebP from a canvas, so it would need its own fallback); server changes (the server already takes JPEG); Quill's `--image` path (Python, Pillow; a separate client).

Approach and risks:
- `public/assets/image_prepare.js`: decode once, then encode each choice from the same bitmap. A new `prepareChoices(file)` returns the choices and the preselected key; `prepare(file)` keeps its current contract (Full), because the reply continuation path re-prepares an already prepared file with it and must not change its format.
- Transparency: a PNG, WebP or GIF with transparency comes out black as JPEG unless the canvas is filled white first; the JPEG encodes fill white.
- `public/assets/image_upload.js`: `select()` uses `prepareChoices()`; the state keeps the choices, and picking a choice swaps `file`, `width`, `height` and the preview. Everything downstream already reads `state.file`, `state.width` and `state.height` (`imageSignedFields()` in `browser_signing.js`), so the thread composer, the reply composer and the reply continuation path all upload the chosen file.
- Cost: up to three canvas encodes instead of one. They happen once per attach, on the device; a phone screenshot is about 1170 × 2532, scaled to 2048 px.
- Risk: low to medium. One shared component used by every composer with images; no server, route, flag or schema change.

Reuse decisions: extend `ForumImagePrepare` and `ForumImageUpload` rather than add a new module; the choices live in the existing `templates/partials/image_compose_fields.php` fieldset next to the status line and Photo details, styled in `public/assets/compose.css` like the Photo details rows. The status line keeps showing the chosen version's size.

Concepts touched: none.

Completion conditions: in the composer (thread and reply), attaching a phone-screenshot-like PNG shows Full / Smaller / Smallest with sizes, Smaller is selected, posting uploads a JPEG of that size, and switching to Full uploads the PNG as before. A JPEG source shows only Full and Smallest. A transparent PNG's Smaller version has a white background.

Verification and recovery plan: the smoke set plus the PHP tests that cover the composer template; `tests/browser/image_prepare.mjs` extended for the choices (run with the preinstalled Chromium), and a headless look at the composer row in Gloss, Gloss Dark and a pixel theme at phone width. Recovery: revert the commit.

Starting revisions and branch: `feat/image_size_choice` from `origin/main` `ee6e0fa`.

Planning commit: `c188694` (this file and the index line, before any implementation).

Study history:
- 2026-12-02 UTC, intake and execution entry: **0.2**, after reading the thread, `image_prepare.js`, `image_upload.js` and the `browser_signing.js` callers (not pristine). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified. Matches the 2026-11-29 batch rating of the item.

Dated execution history:
- 2026-12-02: claim posted in the item's thread (zenmemes.com has no backlog claims thread).
- 2026-12-02: `image_prepare.js` split into `load()` (decode once) and `encode()` (one canvas encode, white fill for JPEG); `prepare()` keeps its Full-only contract and `prepareChoices()` builds the list. A choice that fails (for example Full over 5 MiB) is skipped as long as another succeeds, so a huge PNG that used to fail can now go up as Smaller.
- 2026-12-02: `image_upload.js` uses `prepareChoices()` when present, adds `choose(form, key)` and a radio row rebuilt once per prepared image; radios are disabled while posting. With a row shown, the status line drops its KiB figure (each choice shows its own) and keeps the dimensions.
- 2026-12-02: correction to the plan's sketch: no new copy, legend or help text; the row is `role="radiogroup"` with `aria-label="Image size"`.
- 2026-12-02: noticed, not changed: in the reply continuation path, a reply posted before preparation finishes re-prepares the source file with `prepare()` (Full), so the choice applies only once the preview has appeared. Posting is normally gated on the preview, so this is an edge case.

- 2026-12-02 UTC, closeout: retrospective **0.2**. Delivered as planned. Maintainer judgment pending; measured time unknown.

Outcome: delivered. Attaching an image in a composer offers Full, Smaller and Smallest with their sizes, Smaller preselected when it saves space; the chosen version is uploaded. Exclusions (WebP, server, Quill) unchanged.

Verification:
- `BROWSER_PATH=<preinstalled Chromium> node tests/browser/image_prepare.mjs`: all three PASS lines, including the new size-choices check (a 1170 × 2532 PNG gives Full PNG, Smaller and Smallest JPEG at 946 and 473 px wide, Smaller preselected; a JPEG source has no Smaller; transparent areas come out white; choosing Full swaps the file and preview; the row is locked while posting; a tiny PNG shows no row). Run with the pre-installed Playwright linked into an untracked `node_modules/playwright-core`; no dependency change.
- `./v3 test --smoke ImageUploadValidatorTest`: 501 run, 501 passed. `./v3 test --smoke MediaEmbedRendererTest`: 520 run, 520 passed. The full suite was not run.
- Looked at the row in headless Chromium at 390 px, injected into the real `/compose/thread` page of a local server, in Gloss, Gloss Dark, Word 97, Ochre and Dark: labels and sizes legible, radios themed. On narrow composers the third choice wraps to a second line.
- Not checked: iPhone Safari, a real signed upload end to end (needs an approved key on an HTTPS instance), the live site after deploy.

Final review: the diff touches `image_prepare.js`, `image_upload.js`, `compose.css`, the image fields partial, one browser test, the feedback item and index, this record, its debug log and ledger, and the plans index. No server, route, flag, schema or dependency change. Deploy now is enough.

Commit/merge/publication status: completion commit pending at the time of writing (see the PR); not merged.

Follow-ups: none new; WebP output stays out until Safari's canvas encoding can be checked.

Attribution: Claude · 2026-12-02 UTC · Model: claude-opus-5-5
