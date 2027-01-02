<?php
// Theme hook (inert): a stable hue per person, from their name.
$personHue = hexdec(substr(hash('crc32b', $counterpartUsernameToken), 0, 4)) % 360;
?>
<section class="card stack private-conversation" data-approved-identity="<?= $e((string) ($viewerProfile['identity_id'] ?? '')) ?>" data-person="<?= $e($counterpartUsernameToken) ?>" style="--person: <?= (int) $personHue ?>" data-private-message-mailbox data-private-message-cache="<?= ($privateMessageCacheEnabled ?? false) ? '1' : '0' ?>" data-mailbox="conversation" data-counterpart-username-token="<?= $e($counterpartUsernameToken) ?>" data-viewer-username-token="<?= $e($viewerProfile['username_token']) ?>" data-history-page-cursor="<?= $e($historyPage['page_cursor'] ?? '') ?>" data-history-next-cursor="<?= $e($historyPage['next_cursor'] ?? '') ?>"<?php if (($localSend ?? null) !== null): ?> data-local-source="<?= $e($localSend['source']) ?>" data-local-token="<?= $e($localSend['token']) ?>"<?php endif; ?>>
  <input type="hidden" data-role="private-message-read-token" value="<?= $e($historyPage['read_token'] ?? '') ?>">
  <header class="conversation-head">
    <a class="conversation-head__back" href="/messages" aria-label="Back to Messages"><span aria-hidden="true">‹</span></a>
    <h1><a href="/user/<?= $e(rawurlencode($counterpartUsernameToken)) ?>"><?= $e($counterpartUsernameToken) ?></a></h1>
<?php if ($privateMessageTimesEnabled ?? false): ?>
    <?php // Message times (dm_timestamps): switches between On (pressed) and On tap. CSS hides it when the setting is Off. ?>
    <button type="button" class="conversation-head__times" data-role="message-times-toggle" aria-pressed="false" aria-label="Message times" title="Message times"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></button>
    <script>
      // Before paint: the button is drawn pressed when the saved setting is On.
      if (document.documentElement.getAttribute('data-message-times') === 'on') document.currentScript.previousElementSibling.setAttribute('aria-pressed', 'true');
    </script>
<?php endif; ?>
  </header>
  <div class="private-message-history-controls" data-role="history-controls">
    <button type="button" data-role="history-load"<?= empty($historyPage['next_cursor']) ? ' hidden' : '' ?>>Load older</button>
    <button type="button" data-role="history-restart" hidden>Restart history</button>
    <p class="meta visually-hidden" data-role="history-status" role="status" aria-live="polite"><?= empty($historyPage['next_cursor']) ? 'All history loaded.' : '' ?></p>
  </div>
  <div data-role="private-message-transcript" aria-label="Conversation messages">
  <div class="private-message-empty" data-role="private-message-empty"<?= $messages !== [] ? ' hidden' : '' ?>>
    <div class="private-message-empty__starfield" data-starfield-slot aria-hidden="true"></div>
    <p>No messages with <?= $e($counterpartUsernameToken) ?> yet.</p>
  </div>
<?php foreach ($messages as $message): ?>
<?= $indent($partial('partials/private_message_item.php', ['message' => $message]), 2) ?>
<?php endforeach; ?>
  </div>
  <template data-role="private-message-template"><?= $partial('partials/private_message_item.php', ['message' => []]) ?></template>
<?= $indent($partial('partials/private_message_composer.php', [
    'recipientUsernameToken' => $counterpartUsernameToken,
    'senderUsernameToken' => (string) $viewerProfile['username_token'],
    'recipientLabel' => $counterpartUsernameToken,
    'compact' => true,
    'successUrl' => '/messages/conversation/' . rawurlencode($counterpartUsernameToken),
]), 2) ?>
</section>
