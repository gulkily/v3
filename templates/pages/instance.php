<section class="stack">
  <article class="card">
    <h1>Backup</h1>
    <p><strong>Instance:</strong> <?= $e($siteName) ?></p>
    <p><strong>Admins:</strong>
<?php if ($admins === []): ?>
      None
<?php else: ?>
<?php foreach ($admins as $index => $admin): ?>
<?php if ($index > 0): ?>, <?php endif; ?><a href="/user/<?= $e($admin['username_token']) ?>"><?= $e($admin['username']) ?></a>
<?php endforeach; ?>
<?php endif; ?>
    </p>
    <p><strong>Index generated:</strong> <?= ($backupSnapshot['generated_at'] ?? '') !== '' ? $timestamp($backupSnapshot['generated_at']) : 'Unavailable' ?></p>
    <p><strong>Snapshot:</strong> <?= ($backupSnapshot['repository_head'] ?? '') !== '' ? $e(substr((string) $backupSnapshot['repository_head'], 0, 12)) : 'Unavailable' ?></p>
  </article>
  <article class="card">
    <h2>Downloads</h2>
<?php if (($missingImages ?? null) !== null): ?>
    <p class="meta">The latest content backup (<?= $e(substr($missingImages['revision'], 0, 12)) ?>) lists <?= $e((string) $missingImages['count']) ?> missing or damaged image(s) in <code>missing-images.txt</code>. The image backup is unavailable until they are restored or their posts are deleted; the operator can run <code>./v3 images check</code>.</p>
<?php endif; ?>
<?php if ($downloads === [] && !($imageBackupAvailable ?? false)): ?>
    <p>Backups are unavailable.</p>
<?php else: ?>
    <ul>
<?php foreach ($downloads as $download): ?>
      <li><a href="<?= $e($download['href']) ?>"><?= $e($download['label']) ?></a><?php if (($download['note'] ?? '') !== ''): ?> <span class="meta"><?= $e($download['note']) ?></span><?php endif; ?></li>
<?php endforeach; ?>
<?php if ($imageBackupAvailable ?? false): ?>
      <li><a href="<?= $e($imageBackupHref) ?>">Images (.zip)</a> <span class="meta"><?php if ($textBackupEnabled ?? true): ?>Match the content revision.<?php else: ?>Restoring images requires a matching content backup. Text downloads are disabled here.<?php endif; ?></span></li>
<?php endif; ?>
    </ul>
    <p class="meta">Public content only; not a full site backup. Git history, application code and private settings are not included.</p>
<?php endif; ?>
  </article>
  <article class="card">
    <h2>Recent included items</h2>
<?php if (($backupSnapshot['items'] ?? []) === []): ?>
    <p>No recent items.</p>
<?php else: ?>
    <ul class="backup-preview">
<?php foreach ($backupSnapshot['items'] as $item): ?>
      <li><a href="<?= $e($item['link']['href']) ?>"><?= $e($item['link']['label']) ?></a> - <?= $e($item['label'] ?? '') ?> <span class="meta"><?= $e($item['kind'] ?? '') ?></span></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <p><a href="/activity/">All activity</a></p>
  </article>
<?php if (isset($toolNavOptions)): ?>
<?= $indent($partial('partials/tools_nav_card.php'), 2) ?>
<?php endif; ?>
</section>
