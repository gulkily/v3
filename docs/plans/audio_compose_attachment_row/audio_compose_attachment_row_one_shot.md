# Compact audio attachment in the composer

Cycle `v3/audio_compose_attachment_row` · One-shot · [Plan index](../README.md)
Debug mode: enabled
Effort study: [railspike-effort](../effort_ledger/audio_compose_attachment_row.md), R1 / P2
Extended estimates: enabled

**Cycle estimate: 0.16**

Storage changes: none.
Status: Plan ready for implementation.

## Scope

Ilya approved the attachment mockup and asked, “great, can you one-shot this fix please?” The approved direction is a compact row with an audio-file icon, filename, duration and size, and a labeled Remove button. Work covers the shared composer and a review PR. This follows the [audio duration change](../mitrapclub_audio_duration/mitrapclub_audio_duration_one_shot.md). No matching backlog item was found. The separately staged upload-settings cycle is outside this scope.

## Approach and checks

Reuse the [audio fields](../../../templates/partials/audio_compose_fields.php) and [composer stylesheet](../../../public/assets/compose.css). The browser supplies all existing filename, metadata, eligibility, and status updates through [audio_upload.js](../../../public/assets/audio_upload.js). Share the image composer's visually hidden legend pattern. Set a local button width because [the base form style](../../../public/assets/site.css) assigns every button 100%.

An eligible member opens the compose menu, chooses audio, and sees a compact, readable row. Remove clears it from the current draft. A refused file keeps the existing message, and the member can replace or remove it without losing draft text. Long names must wrap within the row. Preserve the native hidden fields, existing script selectors, signing, upload and playback.

Verify at phone and desktop widths with Gloss Dark and a second theme. Check hidden first paint, a long name, keyboard focus, removal, error recovery, and an ordinary signed compose upload. Run the targeted browser tests and PHP smoke. Deployment and physical phone acceptance follow merge.

Concept touched: [Audio attachment](../../concepts/audio_attachment.md). Describe the attachment row in the existing entry. Track the copy/layout change in the UI audit checklist.

## Study checkpoint

2026-12-05 UTC. Intake was missed during the earlier mockup inspection. Execution entry 0.16. Single exposed Codex rating, baseline `8c6d89f23d53d0652ed5ed76bd1490db3cd43174`. Frozen R1 sources were not re-verified.

Planning commit: pending.

*— Codex · 2026-12-05 UTC*
