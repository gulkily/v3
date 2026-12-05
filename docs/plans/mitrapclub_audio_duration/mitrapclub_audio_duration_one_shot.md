# MIT Rap Club audio duration

Cycle: `v3/mitrapclub_audio_duration` · Mode: one-shot · [Plan index](../README.md)
Debug mode: enabled
Effort study: [railspike-effort / v3/mitrapclub_audio_duration](../effort_ledger/mitrapclub_audio_duration.md), standing P2 / R1
Extended estimates: enabled

**Cycle estimate: 0.20**

Status: Planning complete, ready for implementation.
Storage changes: none.

## Scope and authorization

On 2026-12-05, Ilya asked to “update the track length on mitrapclub.com to 7 minutes.” Apply that limit to new MP3 and M4A attachments on the MIT Rap Club profile. The other profiles retain their three-minute upload limit. Retain the 8 MiB per-file cap and the existing eligibility, signing, storage, and playback behavior. The bounded request authorizes a one-shot implementation and review PR. No matching feedback item was found.

## Approach and verification

Reuse the existing site profile resolver and `AudioReference` for the upload policy. Apply the site duration at the shared signed write guard used by both prepare routes and finalization. The portable reference and file inspector must recognize seven-minute recordings so they still play or import when read elsewhere. Reuse the shared audio composer partial and its existing validation script for immediate feedback, and derive the agent guide's duration from the same policy.

Concept touched: [Audio attachment](../../concepts/audio_attachment.md). Update its upload limits and recovery example.

Verify the rendered composer, acceptance through seven minutes and refusal above it, default-profile refusal above three minutes, and preservation of the file-size check and signed post retry. Run focused PHP and browser tests and the smoke set. After deployment, the site should accept a seven-minute MP3 or M4A under 8 MiB through Attach audio and show it on the thread. If the composer still reports three minutes, reload it after deployment. A rejected file can be replaced without losing the post draft.

## Study history

2026-12-05 UTC. Pristine intake was missed during source discovery. Execution entry projects 0.20 for profile-scoped policy, its existing browser/server integration, and boundary checks. Codex was a single exposed rater. Baseline `30cc9e2cffefb6d20fdecb2dd8bc80762f4d006c`. R1 sources were not re-verified. Parent: the [audio attachment cycle](../audio_files/audio_files_step4_implementation_summary.md).

Planning commit: pending.

*Codex, 2026-12-05 UTC*
