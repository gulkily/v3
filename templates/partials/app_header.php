<?php
/**
 * Header for the `app` navigation slot: main destinations in one nav (top
 * bar on desktop, tab bar on phones), one New post, and an account menu that
 * holds the remaining destinations and the theme controls. The account menu
 * is a native disclosure, so it opens without JavaScript. With the deploy prompt
 * flag on, a hidden Deploy now sits by the site name, outside the phone tab bar;
 * deploy_prompt.js reveals it for an operator's browser when updates are waiting.
 * With the operator cockpit flag on, the most serious annunciator level sits there
 * too, for an operator's browser only (its saved key is in data-operators), filled
 * before paint from this browser's last check and refreshed by operator_status.js
 * from /tools/status.txt. Without JavaScript it stays hidden.
 *
 * @var list<array<string, mixed>> $navItems
 */
$menuItems = array_values(array_filter($navItems, static fn (array $item): bool => ($item['placement'] ?? 'main') === 'menu'));
// Phones: bar destinations that do not fit the tab bar are listed in the same
// panel, which is labelled More there. Desktop hides this list; the links are in the bar.
$moreItems = array_values(array_filter($navItems, static fn (array $item): bool => ($item['placement'] ?? 'main') === 'main' && ($item['phone'] ?? 'bar') === 'more'));
// Phones: on a page listed in the panel, the More tab takes that page's name.
$hiddenCurrent = array_values(array_filter([...$moreItems, ...$menuItems], static fn (array $item): bool => $item['section'] === $activeSection))[0] ?? null;
// Desktop: on a page that lives in the account menu (Account, Invite, own Profile),
// the You button is the selected destination.
$menuCurrent = array_values(array_filter($menuItems, static fn (array $item): bool => $item['section'] === $activeSection))[0] ?? null;
$canPost = array_filter($navItems, static fn (array $item): bool => $item['section'] === 'board') !== [];
?>
<header class="site-header site-header--app">
  <p class="eyebrow"><a class="site-brand" href="/"><span class="site-brand__mark" aria-hidden="true"></span><?= $e($siteName) ?></a><?php if ($deployPromptEnabled ?? false): ?><span class="deploy-prompt" data-deploy-prompt hidden><button type="button" class="deploy-prompt__button" data-deploy-prompt-button>Deploy now</button><span class="deploy-prompt__status" data-deploy-prompt-status role="status" aria-live="polite"></span></span><?php endif; ?><?php if (($operatorStatusEnabled ?? false) && ($operatorStatusFingerprints ?? []) !== []): ?><details class="operator-status" data-operator-status data-operators="<?= $e(implode(' ', $operatorStatusFingerprints)) ?>" hidden><summary class="operator-status__summary"><span class="operator-status__pill"><span class="operator-status__count" data-operator-status-count></span> <span data-operator-status-word></span></span><span class="operator-status__dot" aria-hidden="true"></span></summary><div class="operator-status__panel"><ul class="operator-status__list" data-operator-status-list></ul><p class="operator-status__actions"><a href="/tools/">Open Tools</a><button type="button" data-operator-status-seen>Mark seen</button></p></div></details><script>
    // Operator status (operator_status.js) from this browser's last check, filled before paint.
    // Operators only: a saved key listed in data-operators (same test as User Access).
    (function () { try { var s = JSON.parse(localStorage.getItem('forum_operator_status') || 'null'), d = document.currentScript.previousElementSibling,
        f = (localStorage.getItem('forum_pki_fingerprint') || '').trim().toLowerCase();
      if (!f || d.dataset.operators.split(' ').indexOf(f) === -1 || !localStorage.getItem('forum_pki_private_key')) return;
      d.dataset.operator = '';
      if (!s || !s.top || s.top === 'none') return; d.hidden = false; d.dataset.level = s.top;
      d.querySelector('[data-operator-status-count]').textContent = s.count;
      d.querySelector('[data-operator-status-word]').textContent = ({ warning: 'Warning', caution: 'Caution', todo: 'Advisory' })[s.top];
      if (localStorage.getItem('forum_operator_status_seen') === s.sig) d.dataset.seen = ''; } catch (error) {} })();
  </script><?php endif; ?></p>
  <div class="site-header-actions">
<?= $indent($partial('partials/nav.php'), 2) ?>
<?php if ($canPost): ?>
    <a class="new-post-button<?= $activeSection === 'compose' ? ' is-active' : '' ?>" href="/compose/thread" data-tab="compose"><span class="new-post-button__icon" aria-hidden="true">+</span><span class="new-post-button__label">New post</span></a>
<?php endif; ?>
    <details class="account-menu" data-role="account-menu" data-tab="account"<?= $hiddenCurrent !== null ? ' data-current="' . $e($hiddenCurrent['section']) . '"' : '' ?><?= $menuCurrent !== null ? ' data-current-menu="' . $e($menuCurrent['section']) . '"' : '' ?>>
      <?php $hasInbox = in_array('inbox', array_column($navItems, 'section'), true); ?>
      <?php $hasMessages = in_array('messages', array_column($navItems, 'section'), true); ?>
      <summary class="account-menu__trigger" aria-label="Menu"<?= $menuCurrent !== null ? ' aria-current="page"' : '' ?><?= $hasInbox ? ' data-inbox-unread-mirror' : ($hasMessages ? ' data-private-message-unread-mirror' : '') ?>><span class="account-menu__icon" aria-hidden="true"></span><span class="account-menu__label account-menu__label--you">You</span><span class="account-menu__label account-menu__label--more">More</span><?php if ($hiddenCurrent !== null): ?><span class="account-menu__label account-menu__label--current"><?= $e($hiddenCurrent['label']) ?></span><?php endif; ?></summary>
      <div class="account-menu__panel">
<?php if ($moreItems !== []): ?>
        <nav class="account-menu__links account-menu__more" aria-label="More destinations">
<?php foreach ($moreItems as $item): ?>
<?php $class = $item['section'] === $activeSection ? 'nav-link is-active' : 'nav-link'; ?>
          <a data-more="<?= $e($item['section']) ?>" class="<?= $e($class) ?>" href="<?= $e($item['href']) ?>"<?= !empty($item['member_only']) ? ' data-member-only' : '' ?><?= !empty($item['key_only']) ? ' data-key-only' : '' ?><?= $item['section'] === 'messages' ? ' data-private-message-unread-mirror' : '' ?><?= $item['section'] === 'inbox' ? ' data-inbox-unread-mirror' : '' ?>><?= $e($item['label']) ?></a>
<?php endforeach; ?>
        </nav>
<?php endif; ?>
        <nav class="account-menu__links" aria-label="Account">
<?php foreach ($menuItems as $item): ?>
<?php $class = $item['section'] === $activeSection ? 'nav-link is-active' : 'nav-link'; ?>
          <a data-tab="<?= $e($item['section']) ?>" class="<?= $e($class) ?>" href="<?= $e($item['href']) ?>"<?= !empty($item['member_only']) ? ' data-member-only' : '' ?><?= !empty($item['key_only']) ? ' data-key-only' : '' ?><?= !empty($item['invite_action']) ? ' data-invite-navigation' : '' ?><?= $item['section'] === 'messages' ? ' data-private-message-unread-mirror' : '' ?>><?= $e($item['label']) ?></a>
<?php endforeach; ?>
        </nav>
        <div class="account-menu__controls">
<?php if ($showThreadDensityToggle): ?>
<?= $indent($partial('partials/thread_density_toggle.php'), 5) ?>
<?php endif; ?>
<?php if ($themeMenuEnabled ?? true): ?>
<?= $indent($partial('partials/theme_menu.php'), 5) ?>
<?php endif; ?>
        </div>
      </div>
    </details>
  </div>
</header>
