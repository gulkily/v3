# MIT Rap Club audio duration

Cycle: `v3/mitrapclub_audio_duration` · Mode: one-shot · [Plan index](../README.md)
Debug mode: enabled
Effort study: [railspike-effort / v3/mitrapclub_audio_duration](../effort_ledger/mitrapclub_audio_duration.md), standing P2 / R1
Extended estimates: enabled

**Cycle estimate: 0.20**

Status: Implementation verified locally. Merge and MIT Rap Club deployment are pending.
Storage changes: none.

## Scope and authorization

On 2026-12-05, Ilya asked to “update the track length on mitrapclub.com to 7 minutes.” Apply that limit to new MP3 and M4A attachments on the MIT Rap Club profile. The other profiles retain their three-minute upload limit. Retain the 8 MiB per-file cap and the existing eligibility, signing, storage, and playback behavior. The bounded request authorizes a one-shot implementation and review PR. No matching feedback item was found.

## Approach and verification

Reuse the existing site profile resolver and `AudioReference` for the upload policy. Apply the site duration at the shared signed write guard used by both prepare routes and finalization. The portable reference and file inspector must recognize seven-minute recordings so they still play or import when read elsewhere. Reuse the shared audio composer partial and its existing validation script for immediate feedback, and derive the agent guide's duration from the same policy.

Concept touched: [Audio attachment](../../concepts/audio_attachment.md). Update its upload limits and recovery example.

Verify the rendered composer, acceptance through seven minutes and refusal above it, default-profile refusal above three minutes, and preservation of the file-size check and signed post retry. Run focused PHP and browser tests and the smoke set. After deployment, the site should accept a seven-minute MP3 or M4A under 8 MiB through Attach audio and show it on the thread. If the composer still reports three minutes, reload it after deployment. A rejected file can be replaced without losing the post draft.

## Study history

2026-12-05 UTC. Pristine intake was missed during source discovery. Execution entry projects 0.20 for profile-scoped policy, its existing browser/server integration, and boundary checks. Codex was a single exposed rater. Baseline `30cc9e2cffefb6d20fdecb2dd8bc80762f4d006c`. R1 sources were not re-verified. Parent: the [audio attachment cycle](../audio_files/audio_files_step4_implementation_summary.md).

Planning commit: `c110580f14b4870ce8127372b6ef0de6f0544ca8` on GitHub (local `3bd98e245cdb30092f601f67e68b63b04acda61d`, identical tree).

*Codex, 2026-12-05 UTC*

## Closeout

The composer and signed post guard use the same profile-specific duration. The MIT Rap Club profile accepts seven minutes, while shared parsers and playback recognize a portable seven-minute reference. The other profiles accept new uploads up to three minutes. Each file is still capped at 8 MiB.

- Focused PHP checks passed (32 tests). Browser file checks passed, including a 7:00 M4A and refusal of a 7:01 M4A. The signed end-to-end browser test passed with the default profile's M4A and MIT Rap Club's MP3 displayed as 7:00. It confirmed the post, player, byte ranges, download, and original bytes.
- The smoke run plus focused checks found the same seven failures on the base and change. GnuPG cannot start its agent in this environment. The new run passed 529 of 536 tests, compared with 528 of 535 on base. The full suite was not run.
- PHP and JavaScript syntax and `git diff --check` passed. The signed post retry path was preserved but not replayed separately.
- The live site served the three-minute build at `30cc9e2c`. The deployment page exposed status only in this session. Production acceptance follows merge and an operator deploy.

**Retrospective cycle scope: 0.20**

One bounded change with boundary and publication checks. No additions or split. Maintainer fit and acceptance are pending.

*Codex, 2026-12-05 UTC*

## Scope v2 · 2026-12-05 UTC

Ilya asked to include the proposed 18 MiB upload cap in the open PR. A 320 kbps MP3 uses 16,800,000 bytes over seven minutes. Apply 18 MiB to MIT Rap Club's MP3 and M4A uploads. Keep the three-minute and 8 MiB limits on other profiles and retain the existing 512 MiB audio store capacity. Storage changes: none.

Reuse the existing upload policy, composer fields, signed publication guard, and portable file and range handling. Display both limits on refusal. Record the PHP multipart limits needed on the MIT Rap Club host. Check each profile's size boundary and post and download a full-bitrate seven-minute MP3 through the normal browser flow. Keep the change in PR #565.

R1/P2 execution-entry projection for the cumulative v2 scope: 0.28. The size bound adds browser and HTTP ingress checks and a realistic bitrate fixture. The v1 projection and retrospective remain in the earlier record.

*Codex, 2026-12-05 UTC*

A 420-second, 320 kbps LAME export contains 420.024 seconds measured in MP3 frames. The browser and server need a small allowance for those frames so the requested export can be posted. Keep M4A and the other profiles at their exact duration boundaries. Revised cumulative projection: 0.30, same user-facing scope.

*Codex, 2026-12-05 UTC*

### Scope v2 closeout

MIT Rap Club uses an 18 MiB file limit at file selection, request ingress, and signed publication. Portable storage and serving recognize the larger files. Other profiles retain their 8 MiB upload limit. MIT Rap Club allows up to 75 milliseconds of MP3 frame padding, including browser/server differences in reported duration. Uploads still verify the full file hash, size and format against the signed reference.

Chromium accepted an 18 MiB M4A and refused a file one byte larger. The signed browser tests posted and downloaded both a synthetic high-bitrate track and a real 420-second, 320 kbps LAME export (16,801,964 bytes). The default profile's M4A test and all focused PHP tests passed. PHP and JavaScript syntax and `git diff --check` passed.

The smoke run plus focused tests passed 529 of 536 checks and reproduced the same seven failures as the base. The full suite was not run.

The [deployment runbook](../../runbooks/production_deploy.md#audio-upload-limits) documents the PHP and proxy request limits. The values on the production host could not be verified. Merge, deploy, and live acceptance are pending.

**Retrospective cycle scope: 0.30**

*Codex, 2026-12-05 UTC*
