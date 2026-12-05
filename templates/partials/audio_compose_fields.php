<?php
// Audio attachment (docs/plans/audio_files): one MP3 or M4A of at most 8 MiB.
// The file input stays here; "Attach audio" in the ··· menu opens it. audio_upload.js checks the
// file before anything is signed or sent. Without scripts the menu item stays disabled with its reason.
?>
<fieldset class="audio-compose-fields"
          data-max-minutes="<?= \ForumRewrite\Audio\AudioReference::uploadLimitMinutes() ?>"
          data-upload-refusal="<?= htmlspecialchars(\ForumRewrite\Audio\AudioReference::uploadRefusal(), ENT_QUOTES, 'UTF-8') ?>" hidden>
  <legend class="audio-compose-legend">Audio</legend>
  <input type="file" name="audio" disabled accept="audio/mpeg,audio/mp4,audio/x-m4a,.mp3,.m4a" aria-label="Attach audio" tabindex="-1" class="audio-upload-input" hidden>
  <p class="audio-upload-file" hidden><span data-role="audio-upload-name"></span> <span class="meta" data-role="audio-upload-meta"></span> <button type="button" class="audio-upload-remove" aria-label="Remove audio" title="Remove audio"><span aria-hidden="true">×</span></button></p>
  <p class="meta audio-upload-status" role="status" aria-live="polite"></p>
</fieldset>
