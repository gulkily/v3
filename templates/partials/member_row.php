<?php
// One member in a directory list (Users, Agents): name, Agent chip (ReadModel\AgentAccount), counts, last active.
// $identities lists public key identifiers for the advanced layer, or is empty.
?>
<?php $threads = (int) $user['thread_count']; $posts = (int) $user['post_count']; ?>
    <article class="thread-row" data-user-name="<?= $e(strtolower((string) $user['username'])) ?>" data-user-active="<?= $e((string) ($user['active_at'] ?? '')) ?>">
      <h3 class="thread-row__title"><a href="/user/<?= $e($user['username_token']) ?>"><?= $e($user['username']) ?></a><?php if (!empty($user['is_agent'])): ?> <span class="chip agent-label">Agent</span><?php endif; ?></h3>
      <p class="meta thread-row__meta"><?= $e($threads) ?> <?= $threads === 1 ? 'thread' : 'threads' ?> · <?= $e($posts) ?> <?= $posts === 1 ? 'post' : 'posts' ?><?php if (($user['active_at'] ?? '') !== ''): ?> · Active <?= $shortDate((string) $user['active_at']) ?><?php endif; ?></p>
<?php if ($identities !== []): ?>
      <div class="crew-identities layer-advanced">
<?php foreach ($identities as $identity): ?>
        <p class="meta"><a class="account-key-fingerprint-value" href="/profiles/<?= $e($identity['profile_slug']) ?>"><?= $e($identity['profile_slug']) ?></a><?= !empty($identity['retired_at']) ? ' · Retired' : '' ?></p>
<?php endforeach; ?>
      </div>
<?php endif; ?>
    </article>
