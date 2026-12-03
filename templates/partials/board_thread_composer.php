<?php
// The board's Start a thread composer, shared by the card board (board.php) and the list board (board_list.php).
// $pendingThreadPosition: 'after' puts a pending thread just below the composer; 'top' puts it above the
// first thread, for a composer that sits after the list (the composerPosition site setting).
?>
  <article class="card inline-reply-composer compact-thread-compose" data-compose-root data-pending-thread-position="<?= $e($pendingThreadPosition) ?>" data-unicode-authored-text="<?= $unicodeAuthoredTextEnabled ? '1' : '0' ?>" data-emoji-authored-text="<?= $emojiAuthoredTextEnabled ? '1' : '0' ?>">
    <div class="inline-reply-expanded" data-inline-thread-compose data-inline-thread-expanded="0">
        <p class="meta inline-reply-identity-status" data-role="compose-identity-status" hidden></p>
<?= $indent($partial('partials/thread_compose_form.php', [
    'boardTags' => 'general',
    'subject' => '',
    'body' => '',
    'notice' => null,
    'error' => null,
    'compact' => true,
    'bodyPlaceholder' => $composerPrompt,
]), 4) ?>
    </div>
  </article>
