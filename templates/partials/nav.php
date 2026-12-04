<nav class="nav">
<?php foreach ($navItems as $item): ?>
<?php if (($item['placement'] ?? 'main') !== 'main') continue; ?>
<?php $class = ($item['section'] === $activeSection ? 'nav-link is-active' : 'nav-link') . \ForumRewrite\View\LayerSetting::navLayerClass((string) $item['section']); ?>
  <a <?= isset($item['placement']) ? 'data-tab="' . $e($item['section']) . '" ' : '' ?><?= isset($item['phone']) ? 'data-phone="' . $e($item['phone']) . '" ' : '' ?>class="<?= $e($class) ?>" href="<?= $e($item['href']) ?>"<?= !empty($item['member_only']) ? ' data-member-only' : '' ?><?= !empty($item['key_only']) ? ' data-key-only' : '' ?><?= !empty($item['invite_action']) ? ' data-invite-navigation' : '' ?><?= $item['section'] === 'messages' ? ' data-private-message-unread aria-label="Messages" aria-describedby="private-message-unread-status"' : '' ?><?= $item['section'] === 'inbox' ? ' data-inbox-unread aria-label="Unread" aria-describedby="inbox-unread-status"' : '' ?>><?= $e($item['label']) ?><?php if ($item['section'] === 'messages'): ?><span id="private-message-unread-status" hidden>Unread status loading</span><?php endif; ?><?php if ($item['section'] === 'inbox'): ?><span id="inbox-unread-status" hidden>Unread status loading</span><?php endif; ?></a>
<?php endforeach; ?>
</nav>
