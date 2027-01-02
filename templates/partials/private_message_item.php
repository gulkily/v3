<?php $item = $message ?? []; ?>
<article class="private-message<?= ($item['delivery_state'] ?? '') === 'waiting' ? ' is-unsent' : '' ?>" data-private-message-id="<?= $e($item['message_id'] ?? '') ?>" data-sender="<?= $e($item['sender_username_token'] ?? '') ?>" data-created-at="<?= $e($item['created_at'] ?? '') ?>"<?php if (($item['delivery_state'] ?? '') !== ''): ?> data-delivery-state="<?= $e($item['delivery_state']) ?>"<?php endif; ?><?php if (($item['delivery_reencrypt'] ?? 0) === 1): ?> data-delivery-reencrypt="1"<?php endif; ?>>
  <header class="private-message-meta visually-hidden">
    <span data-role="message-sender"><?= $e($item['sender_username_token'] ?? '') ?></span>
    <span data-role="private-message-verification" title="Signature verified" aria-label="Signature verified" hidden>✓</span>
  </header>
  <p class="meta private-message-placeholder" data-role="private-message-reader-error">Decrypting…</p>
  <pre data-role="private-message-plaintext" hidden></pre>
  <time class="private-message-time" datetime="<?= $e($item['created_at'] ?? '') ?>"><?= $e($item['created_at'] ?? '') ?></time>
  <details data-role="private-message-unavailable-details" hidden>
    <summary>Details</summary>
    <p class="meta" data-role="private-message-unavailable-explanation"></p>
  </details>
  <button type="button" data-role="private-message-read-retry" aria-label="Retry reading message" hidden>Retry</button>
<?php if (($item['delivery_state'] ?? '') === 'waiting'): ?>
  <p data-role="send-status" class="private-message-send-status"><span>Not sent yet</span> · <button type="button" class="private-message-send-action" data-role="delivery-send-now">Send now</button></p>
<?php elseif (($item['delivery_state'] ?? '') === 'kept_local'): ?>
  <p data-role="send-status" class="private-message-send-status"><span>Kept here only</span> · <button type="button" class="private-message-send-action" data-role="delivery-send-now">Send now</button></p>
<?php endif; ?>
</article>
