# The browser's note decides whether a name may attach images

Cycle: `v3/image_allowed_note`; Mode: one-shot; Record/index: this file, [plans index](../README.md); follows [toy_picture](../toy_picture/toy_picture_one_shot.md) and [image_eligibility_cache](../image_eligibility_cache/image_eligibility_cache_one_shot.md)

Debug mode: enabled (project marker `.railspike_debug_on`); [report](image_allowed_note_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/image_allowed_note.md)

Extended estimates: disabled

**Cycle estimate: 0.15** (closeout: 0.15)

Status: built and verified; PR open; not merged, not deployed.

Storage changes: none

## Original request

Ilya, 2026-12-29, after a picture from a toy's panel failed on zenmemes.com with "Image uploading is unavailable for this identity or connection…" and the thumbnail gave way to "Your attachment is retained, but uploading is unavailable":

> my localstorage should remember if i can upload images or not and should not recheck the server. it will rarely change once it's allowed.

Feedback items: none matches.

## Authorization

The request above, taken as a one-shot (the project default for a committed change). Build, verify, open a PR. Merge and deploy are the maintainer's.

Order note: the change and its checks were written before this record was committed. The record and the work are in one commit.

## Outcome

- A browser that holds the note of a name allowed to attach images (`forum_image_eligible_identity`) no longer asks the server about it: not when a composer opens, not on return to the page, not before an upload.
- A name without the note is asked about once, as before, and a yes is noted.
- The server still checks every upload. When it refuses one for want of permission, the browser drops the note and asks the server, so the composer shows the real reason.
- This is every composer with image attachments, not only a toy's panel.

Not changed: audio (`audio_upload.js` keeps its own check; it has no note). The offline, insecure-page and images-off answers come before the note, as before.

## What was wrong

Before an upload the composer asked `GET /api/get_profile` again. That check could say no for reasons that have nothing to do with permission: the request failed or timed out, or another check started while it was in flight (return to the window, an identity update from signing) and the interrupted one counted as no. A check that begins by showing "not allowed" also flashed the recovery prompt over an attachment in mid-send. Which of these happened on zenmemes.com is not known: it was not reproduced here, and the panel showed no detail.

## Approach and reuse

`public/assets/image_upload.js`, in `refreshEligibility`: when the browser's key is the noted one, answer yes without a request, whatever other check has started since; and don't reset the display to "checking" first while a note stands. New `refused(form)`: drop the note and ask the server. `public/assets/browser_signing.js`, in `submitImageCompose`: a server error that begins "Image attachments require " calls `refused`.

No new storage key: the note is the one `image_eligibility_cache` introduced.

## Risks

- **A permission taken away.** The person keeps seeing Attach image until their next upload, which the server refuses; then the note ends and the reason shows. The server was always the gate, so nothing can be posted that could not be before.
- **A key changed in this browser.** The note names one identity; another key is asked about as before.
- **Server wording.** The refusal is recognised by its opening words (three messages in `LocalWriteService`). If they change, the note outlives a refusal until it is cleared by hand. The toy check posts against the real server and would fail.

## Verification

- `./v3 test --smoke`: 534 passed. The full suite was not run.
- `tests/browser/image_upload_eligibility.mjs` (Chrome): with the note, no request on open, on focus, on an identity update, or before an upload, also when the server would say no, and an upload's check passes with another check started in the same moment; `refused` drops the note and asks.
- `tests/browser/toys.mjs`: all 26 checks. New step in the screenshot check, against the real server: a wrong note shows the box, the upload is refused with the server's words, the text and picture stay, the note ends, and only then is the server asked. The failed-network step now ends with "Couldn't reach the server…" because the post itself is the first request.
- `tests/browser/image_content_browser.mjs`: passed, default and `IMAGE_PICKER_ONLY=1`. Three steps that pinned the re-check were rewritten to the note.
- Found failing on `main`, unrelated, fixed here as the project rule asks: the `IMAGE_PICKER_ONLY=1` part compared the ··· button's outline with `--line`, but Gloss, now the fixture's theme, gives controls `--gloss-control-edge`. The assertion now expects the theme's control edge where it has one.
- Not checked: production, the service worker, WebKit, Firefox, a real phone. The original failure on zenmemes.com was not reproduced, so this removes its likely causes without proof that it was one of them.

## Final review

Diff read for scope: two scripts and three browser checks. `assertEligible`'s message is unchanged and now appears only when the browser has no note and the server says no or can't be reached.

## Study history

2026-12-29 UTC: intake **0.15**, closeout **0.15**, scope v1, starting revision `004e5de0e`, R1/P2. Single exposed Claude rater; pristine intake missing. Includes about 0.03 for the stale outline assertion.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
