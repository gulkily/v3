> **Feature plan:** [Step 1](./outbox_attachments_step1_solution_assessment.md) · [Step 2](./outbox_attachments_step2_feature_description.md) · [Step 3](./outbox_attachments_step3_development_plan.md) · [Step 4](./outbox_attachments_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/outbox_attachments`; host ledger [outbox_attachments.md](../effort_ledger/outbox_attachments.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.70 (this cycle, item 3 of the proposed split; the whole outcome is 1.95)

# Step 1: Solution Assessment — Every post through the Outbox, attachments included

## Original Query

are we set up to have image posts in the outbox or not yet?

estimate for putting images in outbox? estimate for putting images and audio in outbox?

do we need extra accommodations for the embeds for outbox?

please write step 1 for both images and audio, and keeping in mind that we'll probably add other attachment types in the future.

## Understood Intent

A post with an image or audio file should survive a lost connection the way a text post does. The member writes it offline or on a bad connection, and the Outbox sends it later, once. The design should let a third attachment type join later without another round of special cases.

## Revised Direction

2026-12-21, the maintainer: "option c, plus every post goes through the outbox, even without attachments."

So pressing Post on any post saves it to the Outbox first and sends it from there, online or offline. Attachment posts use Option C's attachment list. Options A–C stay below as the original comparison; Option D is the revised direction.

### Maintainer answers, 2026-12-21

1. Guest and anonymous posts: yes, include them. Item 4 is no longer optional.
2. Post still opens a new thread's page, once the server has accepted it.
3. A refused attachment post goes back to the composer ("i'm 0.8 sure on this").
4. The unsent-reply preview shows a thumbnail for images.
5. No warning about iPhone Safari clearing site storage, for now.
6. The maintainer asked for a fallback for browsers that lack what the Outbox needs. See "Fallback" under Option D.

## Problem

The Outbox refuses attachments (`outbox_compose.js` `itemFromForm`), and offline Post leaves them in the composer (`browser_signing.js` `keepComposeWhileOffline`). The composer also disables Attach image and Attach audio while offline, because both scripts require a live profile check (`image_upload.js`, `audio_upload.js` `refreshEligibility`).

Related feedback: PF-20261203-B01 (post-time check shows "uploading unavailable") and PF-20261203-B02 (failed image post loses the image). No item asks for this feature yet.

## Shared by every option

- **Storage changes:** none in the read model. The browser's Outbox store (`outbox_storage.js`, IndexedDB) keeps the file inside the queued item. That needs no new store or version.
- **No server change.** `/api/create_prepared_post` already takes an image or audio file beside the signed record. The server already checks approval, type and size there (`LocalWriteService.php`).
- **Attach while offline.** Offer Attach image and Attach audio offline when this browser's key was last confirmed allowed. `image_upload.js` already remembers that key. The server decides when the item is sent.
- **No eligibility check before sending.** A refused upload turns the item into "rejected" with Details, and the member can return it to the composer. This is the B01 fix applied to the Outbox.
- **Exact bytes.** The signed `Image-v1:` or `Audio-v1:` line names the file's hash. The Outbox stores the prepared file, not the original pick, so the hash still matches at send time.
- Embeds need nothing; they are links in the body.

## Option A — Teach the Outbox images and audio separately

**Estimate: 0.80**

The Outbox item gains an image field and an audio field. Queueing, sending, the Outbox list and the unsent-reply preview each check both fields. This mirrors how `submitImageCompose` handles them today.

- Pro: smallest change; follows existing code closely.
- Pro: easy to review one type at a time.
- Con: a third type touches every one of those places again.
- Con: the online path and the Outbox path still build the attachment line in two places.

## Option B — One attachment list with a handler per type

**Estimate: 0.85**

The Outbox item carries a list of attachments. Each entry names its kind and holds the prepared file and its line details. A small handler per kind says four things: how to write its signed line, its upload field name, whether this browser may attach it, and how the Outbox shows it. Image and audio are the first two handlers. Both the online composer and the Outbox sender build the post from the same list.

- Pro: a new type adds one handler plus its server checks.
- Pro: one place builds signed attachment lines, so online and queued posts cannot drift apart.
- Pro: a post with several attachments later is a list change, not a redesign.
- Con: refactors the working online image and audio path; needs careful regression checks.

## Option C — Option B, and every attachment post goes through the Outbox

**Estimate: 1.05**

As in B, but pressing Post with an attachment always saves the item first, then sends it at once. The composer never holds the only copy, so a failure or a closed tab loses nothing. That would also close PF-20261203-B02.

- Pro: one send path for attachment posts, online or not.
- Pro: fixes B02 by design.
- Con: changes how online posting feels; status and error text in the composer need rework.
- Con: above 1.0, so it would need a split.

## Option D — Every post goes through the Outbox (revised direction)

**Estimate: 1.95**

Every post the composer makes is an Outbox item. Post saves it, then sends it at once through the existing prepare, sign and finalize steps. While the request runs, the page shows the post as it does today. The Outbox only becomes visible when sending fails or takes longer than about two seconds. `slow_reaction` already works this way for likes: it holds an in-flight lock, goes quiet after two seconds and never sends twice (`outbox_sender.js`, `thread_reactions.js`). Option D applies that pattern to posts.

Posting paths it would cover, all in `browser_signing.js`:

- signed threads and replies (`submitSignedThreadFormToApi`, `submitSignedReplyFormToApi`);
- quote posts (`/api/prepare_quote`); the Outbox has no quote action yet;
- inline replies with a pending card (`submitOptimisticReply`);
- image and audio posts (`submitImageCompose`), through Option C's attachment list;
- guest and anonymous posts (`submitUnsigned*FormToApi`, the anonymous attempt id); the Outbox refuses these today.

### Fallback

The Outbox needs JavaScript and IndexedDB, and IndexedDB must be able to hold a file for attachment posts. Signed posts also need `crypto.subtle`, as they do today. Web Locks are optional; the sender already waits out a two-minute window without them.

Rule: try to save the post to the Outbox first. If the Outbox is missing, or saving fails (no IndexedDB, a `SecurityError`, a full disk, a file the store refuses), send the post directly, as today. Likes already follow this rule (`thread_reactions.js` `enqueueReaction` returns nothing when the Outbox is unavailable). Without JavaScript the form posts to the server as it does now, because v3 never blocks browsers without JavaScript. So the direct path stays and is not removed; it becomes the fallback.

Today no fallback is needed for posts, because online posting never touches the Outbox. Option D adds the dependency, so it must add this rule and test it with IndexedDB turned off.

- Pro: one send path for every post; nothing a member writes lives only in the composer.
- Pro: B02 and the offline/online split disappear by design.
- Pro: the reaction pattern is already built and in production.
- Con: it touches the most-used action on the site; any regression is felt at once.
- Con: each path has its own after-post behavior (open the new thread, pending card, quote target). Each needs its own check.
- Con: 1.95 is well above 1.0. It needs to be split into several cycles.

### Proposed split

Each is its own cycle with its own estimate; the figures are not summed.

1. `image_eligibility_post` (one-shot): the B01 fix. Drop the profile check before an attachment post and let the server decide. **Estimate: 0.15**
2. `outbox_post_path` (staged): signed threads, replies, quotes and inline replies go through the Outbox, with the reaction pattern's quiet status and the direct-send fallback. A new thread's page opens once the server accepts it. **Estimate: 0.95**
3. `outbox_attachments` (this cycle, staged): the attachment list with image and audio handlers, on top of item 2. Attach offline. A refused attachment post returns to the composer. Images show a thumbnail in the unsent-reply preview. **Estimate: 0.70**
4. `outbox_guest_posts` (staged): guest and anonymous posts through the Outbox. **Estimate: 0.45**

## Recommendation

**Revised:** Option D, split into the four cycles above and tracked in an epic checklist (`docs/plans/outbox_everything_checklist.md`, written only if you ask). Run them in order 1, 2, 3, 4. This cycle, `outbox_attachments`, becomes item 3. Its scope is Option C's attachment list on top of the post path from item 2.

Each item is a vertical slice that ships alone. After item 2, every text post is safe. After item 3, attachment posts are too.

*Original recommendation, kept for history:* Option B, with the B01 fix first and C as a follow-up.

## Open questions for the maintainer

All five earlier questions are answered above. One remains:

1. Item 3's refusal rule ("back to the composer") is at 0.8 confidence. Step 2 will treat it as settled unless you say otherwise. Proposed: if the composer was closed by then, the post waits in Tools → Outbox with an "Edit" action that reopens it in the composer.

## Concepts touched

- Outbox (`docs/concepts/outbox.md`): changed in every option; its "images stay in the composer" limit goes away.
- Audio attachment (`docs/concepts/audio_attachment.md`): its "Outbox refuses it" limit goes away.
- Image serving (`docs/concepts/image_serving.md`): read only.
- Attachment kind (new candidate, Options B, C and D): the handler that lets a file type join posts and the Outbox.
- Compose and post (Option D): changed; every post becomes an Outbox item. No concept entry yet.

## Enhancement requests

None yet.

## Study snapshots

- 2026-12-21 UTC, intake after code inspection (`outbox_*.js`, `image_upload.js`, `audio_upload.js`, `browser_signing.js`, `LocalWriteService.php`): 0.60 for images only and 0.80 for images and audio, given in chat before this artifact. No pristine intake. Claude, single exposed rater; R1 hashes not re-verified this session; baseline `origin/main` `f7421e1`.
- Step 1 handoff (original): **0.85** projected total for Option B. Revised from 0.80: the maintainer asked for room for future types, which adds the shared handler. This is a change of scope, not new understanding. Alternatives A 0.80, C 1.05; not summed. No implementation.

*— Claude · 2026-12-21 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

- 2026-12-21 UTC revision: the maintainer chose Option C plus every post through the Outbox (Option D). Projected total **1.90** for the whole outcome, a change of scope. Split proposed; this cycle becomes item 3 (`outbox_attachments`, **0.70**), on top of `outbox_post_path` (0.90). Item estimates are not summed. Baseline now `origin/main` `47cd780`, which adds the `slow_reaction` in-flight lock that Option D reuses. Awaiting `Approved Step 1`.
- 2026-12-21 UTC: **Approved Step 1** by the maintainer, with Option D and the four-cycle split. Projected total for this cycle **0.70** reaffirmed; whole outcome 1.95.

*— Revised by Claude · 2026-12-21 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

- 2026-12-21 UTC revision: the maintainer answered the open questions. Guest and anonymous posts are in scope, and a direct-send fallback is required. Projected total **1.95** for the whole outcome (was 1.90); `outbox_post_path` 0.95 (was 0.90) for the fallback and its test. This cycle stays **0.70**. Scope change, not new understanding. Awaiting `Approved Step 1`.
- 2026-12-21 UTC: **Approved Step 1** by the maintainer, with Option D and the four-cycle split. Projected total for this cycle **0.70** reaffirmed; whole outcome 1.95.

*— Revised by Claude · 2026-12-21 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
