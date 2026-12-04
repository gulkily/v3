> **Feature plan:** [Step 1](./audio_files_step1_solution_assessment.md) · [Step 2](./audio_files_step2_feature_description.md) · [Step 3](./audio_files_step3_development_plan.md) · [Step 4](./audio_files_step4_implementation_summary.md)

# Audio files: Step 4 implementation summary

Planning commits verified on `plans/audio-files`: Step 1 (`61cdba4`), Step 2 (`a8bb6cd`), Step 3 (`bca05f1`), all pushed.

Storage changes: none.

## Stage 1 - reference, inspection, storage and the flag

- Changes:
  - New `src/ForumRewrite/Audio/AudioReference.php`: the `Audio-v1:` line (hash, `mp3`/`m4a`, bytes, milliseconds, optional title), at most 8 MiB and three minutes, one per post, canonical encoding, and the shared refusal message "Export as MP3 or M4A, three minutes or less."
  - New `AudioInspector.php`: reads type and length from the bytes, never the name. MP3: walks every Layer III frame after an optional ID3 tag and skips the encoder's info frame, so constant and variable bitrate measure the same. M4A: the movie header's length, with an AAC sound track required and video refused. A length it can't read is refused, not guessed.
  - New `AudioStore.php`: hash-named files outside Git and the web folder (`FORUM_AUDIO_ROOT`, default `<repo>-audio`), `0600`, verified against the signed reference, with its own cap of 512 MiB and 512 files.
  - New flag `FORUM_AUDIO_CONTENT_ENABLED` ("Audio attachments", Authoring group, off by default, site-mutable).
  - Small fixtures in `tests/fixtures/audio/` (two-second tones; the largest is 8 KB). Over-length and oversize files are built inside the test.
- Deviation: the upload permission is reused in Stage 2, where the write path checks it, rather than wrapped in a new class here.
- Verification:
  - Passed: new `AudioAttachmentTest` (5 tests). It covers the reference round trip and bad values; type and length for CBR MP3, VBR MP3 and M4A; a renamed M4A detected by content; refusal of WAV, MP4 video, ALAC M4A, a 3:01 MP3, an M4A whose header says four minutes, a 9 MB file and plain text; store put, verify, permissions, mismatch refusal, removal and the path check; and the flag's defaults.
  - Passed: `FeatureFlagEvaluatorTest` (new flag added to its expected list), `FeatureFlagChangePageTest`, `FeatureFlagsBehaviorTest` and `LocalAppSmokeTest`. `FeatureFlagsBehaviorTest` first failed because the new flag sat between Image attachments and the flags that depend on it; it now follows them in the Authoring list.
  - Not run: the full suite.

*— Claude · 2026-12-04 UTC*
