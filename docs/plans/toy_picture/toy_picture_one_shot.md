# Attach a screenshot when writing about a toy

Cycle: `v3/toy_picture`; Mode: one-shot with approval; Record/index: this file, [plans index](../README.md); follows [toy_discuss](../toy_discuss/toy_discuss_step4_implementation_summary.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); cycle ledger `docs/plans/effort_ledger/toy_picture.md` is written at closeout

Extended estimates: disabled

**Cycle estimate: 0.35**

Status: plan approved by Ilya, 2026-12-29 UTC ("Approve."), with the paired one-shot in gulkily/v3-toy-trains; building on `feat/toy-picture`. Next permitted action: implement, verify, open a PR.

Storage changes: none

## Original request

Ilya, 2026-12-28:

> it would be nice if the send feedback button on the train set would have a one-click [ ] attach screenshot button, and if the screenshot from the time of the click is primed for being attached (thumbnail should expand under the checkbox when selected).

Then, asked whether to write the v3 one-shot plan: "with approval please".

Feedback items: none matches.

## Authorization

Write this plan and wait. Building starts only after an explicit approval of it. Merge and deploy are the maintainer's.

2026-12-29 UTC, asked "Do you approve this plan, including the paired one-shot in v3-toy-trains?": "Approve." This authorizes building both and opening a PR in each repository.

## Outcome

- The write panel on a toy's page has one checkbox under the text box: **Attach screenshot**.
- Pressing the write button takes a picture of the toy at that moment. The picture is ready before the box is ticked.
- Ticking the box shows the picture as a thumbnail under it. Unticking removes it.
- Post sends the text with the picture as an ordinary image on the reply.
- This works for any toy that can give a picture. A toy that can't shows no checkbox.

## Limits to approve

- "People who can't attach images don't see the checkbox." Images on this site need an approved name with image uploads allowed, and a connection. A guest's panel stays as it is today.
- "A new screenshot is taken each time the panel opens, unless the box is ticked." A ticked picture is never replaced without the person seeing it.
- "The screenshot shows the scene, not the toy's own control strips." The train set draws its controls outside the 3D picture.
- "The train set's side is a second, small one-shot in gulkily/v3-toy-trains." Until it is merged and the toy is updated on a site, that site shows no checkbox.

Not included: drawing on the picture, choosing a size, more than one picture, a picture from a guest.

## Approach

The site can't read a toy's picture itself: the toy runs in a sandboxed frame on an origin of its own. So the toy gives the picture, by the same road it already gives its kept text (`toy-state`).

1. When it starts, a toy that can give pictures tells the page so: `{type: "toy-can", picture: true}`.
2. When the write button opens the panel, the page asks the frame: `{type: "toy-picture", id}`.
3. The toy draws one frame and answers with the picture's bytes and the same `id`.
4. The page takes an answer only from that toy's frame, only for the `id` it asked, only within 2 seconds, and only up to 4 MB.
5. Ticking the box hands the bytes to the site's own image attachment (`ForumImageUpload.select`). That code decodes and redraws every image before upload, so what is posted is the site's own drawing of it, not the toy's file.

This changes one rule from toy_discuss, on purpose. Today nothing a toy sends reaches the panel. After this, one thing does: a picture, shown to the person as a thumbnail, attached only when they tick the box. A toy still can't open the panel, read the text, tick the box or post.

## Reuse decisions

| File | Change |
| --- | --- |
| `templates/pages/toy.php` | The checkbox, hidden until the toy and the viewer both qualify. Comment on the changed rule |
| `templates/partials/composer.php` | A body-only composer may keep the image fields, without the ··· menu |
| `templates/partials/image_compose_fields.php` | Used unchanged: its preview is the thumbnail |
| `public/assets/image_upload.js` | `bind` must not need an Attach image button when there is none. `select`, `clear`, eligibility and upload are used unchanged |
| `public/assets/image_prepare.js` | Used unchanged |
| `public/assets/toys.js` | The ask, the checks on the answer, the checkbox |
| `public/assets/toy.css` | Checkbox and thumbnail in the panel, every theme |
| `src/ForumRewrite/Http/ToysPageController.php` | The image scripts join the files the panel loads and the worker keeps |
| `docs/reference/toy_pack.md`, `docs/concepts/toy_pack.md` | The two messages a toy may answer |

No new component: the picture goes through the existing image attachment from the first byte the site accepts.

## Risks

- **The image attachment expects its menu button.** `image_upload.js` binds to `.image-upload-choose`, which a body-only composer doesn't have. Checked first, before anything depends on it. If it needs more than a guard, stop and report.
- **A toy sends a picture nobody asked for, or a huge one.** Source, `id`, time and size checks; the site redraws it; the person sees it before it is attached.
- **Late interface change** (`CONTRIBUTING.md`). The page knows from `toy-can` whether to show the checkbox before the panel opens, so the panel is final when it appears. Only the thumbnail arrives later, and only under a ticked box.
- **The picture is black.** A WebGL canvas is empty outside its own draw. That is the toy's side: it draws and reads in one step. The browser check uses a real toy.
- **Sizes and Photo details rows in a small panel.** A screenshot has no photo details. If the size choice shows, hide it in this placement.
- **Offline.** No checkbox, as for any image today. Text still goes through the Outbox.

## Completion conditions

On a toy's page, as an approved member: press the write button, tick Attach screenshot, see the thumbnail, press Post, and the reply in the toy's thread carries that picture. Untick, and the reply is text only. As a guest, and with a toy that gives no pictures, the panel is as it is today. A failed upload keeps the text and the picture and says what to do, as the composer does elsewhere.

## Verification plan

`ToysPageTest`, `ToyThreadTest`, the composer and image tests that cover the changed partial, the smoke set. `tests/browser/toy_write.mjs` (or the existing toy_discuss browser check, extended) at 375 and 1280 px: member with a picture-giving test toy; guest; toy that never answers; answer with a wrong `id`; answer over 4 MB; tick, untick, reopen. The panel in every theme. Pending after merge: production, and an iPhone with the real train set.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed), [shared composer](../../concepts/shared_composer.md) (changed: body-only with an image).

## Starting revisions and branch

`main` at `e008f16`. Branch `feat/toy-picture`, created at approval. This plan is committed to `main` while it waits, as unapproved plans are in this project.

Planning commit: `bfaa634e5` (on `main`, before approval). Branch `feat/toy-picture` started from `main` at `ae3458fc7`.

## Execution history

- 2026-12-29 UTC: plan written. Read before writing: `toy.php`, `toys.js`, `composer.php`, `image_compose_fields.php`, `image_upload.js`, the toy pack concept, and the train set's `index.html` (it draws with `THREE.WebGLRenderer` and already posts `toy-state` to the page).

## Study history

2026-12-29 UTC: intake and plan handoff **0.35**, scope v1, starting revision `e008f16`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing. Said to the maintainer before this plan: 0.35 for v3 and 0.10 for the train set's side, range 0.35 to 0.60 for both. Driver: an image inside the body-only composer.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
