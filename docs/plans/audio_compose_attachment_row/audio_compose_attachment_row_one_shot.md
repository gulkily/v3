# Compact audio attachment in the composer

Cycle `v3/audio_compose_attachment_row` · One-shot · [Plan index](../README.md)
Debug mode: enabled
Effort study: [railspike-effort](../effort_ledger/audio_compose_attachment_row.md), R1 / P2
Extended estimates: enabled

**Cycle estimate: 0.16**

Storage changes: none.
Status: Verified locally. Review and deployment are pending.

## Scope

Ilya approved the attachment mockup and asked, “great, can you one-shot this fix please?” The approved direction is a compact row with an audio-file icon, filename, duration and size, and a labeled Remove button. Work covers the shared composer and a review PR. This follows the [audio duration change](../mitrapclub_audio_duration/mitrapclub_audio_duration_one_shot.md). No matching backlog item was found. The separately staged upload-settings cycle is outside this scope.

## Approach and checks

Reuse the [audio fields](../../../templates/partials/audio_compose_fields.php) and [composer stylesheet](../../../public/assets/compose.css). The browser supplies all existing filename, metadata, eligibility, and status updates through [audio_upload.js](../../../public/assets/audio_upload.js). Share the image composer's visually hidden legend pattern. Set a local button width because [the base form style](../../../public/assets/site.css) assigns every button 100%.

An eligible member opens the compose menu, chooses audio, and sees a compact, readable row. Remove clears it from the current draft. A refused file keeps the existing message, and the member can replace or remove it without losing draft text. Long names must wrap within the row. Preserve the native hidden fields, existing script selectors, signing, upload and playback.

Verify at phone and desktop widths with Gloss Dark and a second theme. Check hidden first paint, a long name, keyboard focus, removal, error recovery, and an ordinary signed compose upload. Run the targeted browser tests and PHP smoke. Deployment and physical phone acceptance follow merge.

Concept touched: [Audio attachment](../../concepts/audio_attachment.md). Describe the attachment row in the existing entry. Track the copy/layout change in the UI audit checklist.

## Study checkpoint

2026-12-05 UTC. Intake was missed during the earlier mockup inspection. Execution entry 0.16. Single exposed Codex rating, baseline `8c6d89f23d53d0652ed5ed76bd1490db3cd43174`. Frozen R1 sources were not re-verified.

Planning commit: `c81418d4cce900e72fb5dcfec6080889e2b8ce3e` locally, `e852fd0f35a95d95306c83efd66e6efdff47f439` on GitHub (identical tree).

*— Codex · 2026-12-05 UTC*

## Closeout

The shared composer now shows a compact audio row with the file name, duration, size, and a labeled Remove button. The legend remains available to assistive technology. Checking and refusal messages appear beneath the row. Long filenames can wrap and Remove has a 44px minimum target.

- `node tests/browser/audio_upload_check.mjs` passed on Chromium. It checked first paint, a long name at 320px, Gloss Dark at 390px, the MIT Rap Club theme at 1280px, file errors, replacement, and keyboard removal with the draft intact. Inspected the Gloss Dark row in a Chromium screenshot.
- `node tests/browser/audio_end_to_end.mjs` passed on the default and MIT Rap Club profiles. It exercised the signed composer, post, player, byte ranges, and download.
- `./v3 test --smoke AudioAttachmentTest` passed 504 of 511 checks in a clean worktree. The same seven GnuPG-related failures reproduced on the base. The first smoke run alongside the browser tests also reported startup failures that disappeared on the isolated rerun. The full suite was not run. PHP syntax and `git diff --check` passed.
- Physical phone and production acceptance remain pending. After deployment, select a file from the phone composer and check that Remove fits beside the details and leaves the draft intact.

**Retrospective cycle scope: 0.16**

*— Codex · 2026-12-05 UTC*
