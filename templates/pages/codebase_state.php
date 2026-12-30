<?php
$repositoryRows = [
    ['label' => 'Repository', 'value' => $state['repository']['root_label']],
    ['label' => 'Repository head', 'value' => $state['repository']['head'], 'source' => 'git -C state/local_repository rev-parse HEAD'],
    ['label' => 'Short head', 'value' => $state['repository']['short_head'], 'source' => 'git -C state/local_repository rev-parse --short HEAD'],
    ['label' => 'Git checkout', 'value' => $state['repository']['git_exists'], 'source' => 'test -d state/local_repository/.git'],
    ['label' => 'Records directory', 'value' => $state['repository']['records_exists'], 'source' => 'test -d state/local_repository/records'],
];
if ($state['repository']['latest_commit'] !== null) {
    $repositoryRows[] = [
        'label' => 'Latest commit',
        'value' => $state['repository']['latest_commit']['short'] . ' ' . $state['repository']['latest_commit']['date'] . ' ' . $state['repository']['latest_commit']['subject'],
        'source' => 'git -C state/local_repository log -1 --format=%h%x09%cI%x09%s',
    ];
}

// A matching value says so once instead of printing it twice.
$againstExpected = static fn (string|int|null $value, string|int|null $expected): array => [
    'value' => (string) $value,
    'note' => (string) $value === (string) $expected ? '(expected)' : '(expected ' . $expected . ')',
];
$readModelRows = [
    ['label' => 'Database', 'value' => $state['read_model']['database_label']],
    ['label' => 'Database exists', 'value' => $state['read_model']['database_exists'], 'source' => 'test -f state/cache/post_index.sqlite3'],
    ['label' => 'Metadata', 'value' => $state['read_model']['metadata_status'], 'source' => 'SELECT key, value FROM metadata;'],
    ['label' => 'Schema version', ...$againstExpected($state['read_model']['schema_version'], $state['read_model']['expected_schema_version']), 'source' => "SELECT value FROM metadata WHERE key = 'schema_version';"],
    ['label' => 'Schema fingerprint', ...$againstExpected($state['read_model']['schema_fingerprint'], $state['read_model']['expected_schema_fingerprint']), 'source' => "SELECT value FROM metadata WHERE key = 'schema_fingerprint';"],
    ['label' => 'Repository head', 'value' => $state['read_model']['repository_head'], 'source' => "SELECT value FROM metadata WHERE key = 'repository_head';"],
    ['label' => 'Current repository head', 'value' => $state['read_model']['current_repository_head'], 'source' => 'git -C state/local_repository rev-parse HEAD'],
    ['label' => 'Rebuilt at', 'value' => $state['read_model']['rebuilt_at'], 'source' => "SELECT value FROM metadata WHERE key = 'rebuilt_at';"],
    ['label' => 'Rebuild reason', 'value' => $state['read_model']['rebuild_reason'], 'source' => "SELECT value FROM metadata WHERE key = 'rebuild_reason';"],
    ['label' => 'Lock status', 'value' => $state['read_model']['lock_status'], 'source' => 'flock -n state/cache/forum-rewrite.lock -c true && echo unlocked || echo locked'],
    ['label' => 'Stale marker', 'value' => $state['read_model']['stale_marker'], 'source' => 'test -f state/cache/read_model_stale.json'],
    ['label' => 'Stale reason', 'value' => $state['read_model']['stale_reason'], 'source' => "grep -o ' \"reason\": \"[^\"]*\"' state/cache/read_model_stale.json"],
    ['label' => 'Stale commit', 'value' => $state['read_model']['stale_commit_sha'], 'source' => "grep -o ' \"commit_sha\": \"[^\"]*\"' state/cache/read_model_stale.json"],
];

$rowCountSources = [
    'Posts' => 'SELECT COUNT(*) FROM posts;',
    'Threads' => 'SELECT COUNT(*) FROM threads;',
    'Profiles' => 'SELECT COUNT(*) FROM profiles;',
    'Username routes' => 'SELECT COUNT(*) FROM username_routes;',
    'Activity rows' => 'SELECT COUNT(*) FROM activity;',
    'Post analyses' => 'SELECT COUNT(*) FROM post_analyses;',
    'Unicode risk rows' => 'SELECT COUNT(*) FROM post_unicode_risks;',
    'Generated responses' => 'SELECT COUNT(*) FROM post_generated_responses;',
    'Approved profiles' => 'SELECT COUNT(*) FROM profiles WHERE is_approved = 1;',
];

$formatSize = static fn (?int $bytes, string $missing = 'unavailable'): string => $bytes === null
    ? $missing
    : \ForumRewrite\Support\ByteSize::format($bytes) . ($bytes >= 1024 ? ' (' . number_format($bytes) . ' bytes)' : '');
$sizeRows = $state['sizes'];
if ($textBackupEnabled ?? true) {
    foreach ($state['downloads'] as $download) {
        $sizeRows['Download: ' . $download['label']] = [
            'bytes' => $download['bytes'],
            'missing' => $download['on_request'] ? 'built on request' : 'unavailable',
            'source' => $download['source'],
        ];
    }
}
?>
<section class="stack">
  <article class="card codebase-status-card" data-role="codebase-state">
    <h1>System status</h1>
    <p class="codebase-status" data-status="<?= $e($state['overall_status']) ?>"><?= $e($state['overall_status']) ?></p>
    <p class="meta">App version <code><?= $e($state['app_version']) ?></code></p>

  </article>
  <article class="card" data-role="codebase-state">
    <h2>Instance</h2>
    <p><strong>Name:</strong> <?= $e($siteName) ?></p>
    <div class="codebase-source"><code><?= $e("grep '^Instance-Name:' state/local_repository/records/instance/public.txt") ?></code></div>
    <p><strong>Admin:</strong>
<?php if ($admins === []): ?>
      none
<?php else: ?>
      <?= implode(', ', array_map(static fn (array $admin): string => '<a href="/user/' . $e($admin['username_token']) . '">' . $e($admin['username']) . '</a>', $admins)) ?>

<?php endif; ?>
    </p>
<?php
// A closed, copyable block for diagnostics (CONTRIBUTING: error messages and diagnostics), as on Deploy.
// Line breaks go in as &#10; so the layout's indentation can't leak into the <pre>.
$packDetails = static fn (string $text): string => '<details class="site-pack-details"><summary>Details</summary><pre>' . str_replace("\n", '&#10;', $e($text)) . '</pre>'
    . '<button type="button" onclick="var t=this.previousElementSibling.textContent,b=this;navigator.clipboard&&navigator.clipboard.writeText(t).then(function(){b.textContent=\'Copied\';});">Copy</button></details>';
?>
<?php if (($sitePack ?? null) !== null): ?>
<?php if ($sitePack['error'] === null): ?>
    <p data-role="site-pack"><strong>Site pack:</strong> <?= $e((string) $sitePack['name']) ?> (<code><?= $e((string) $sitePack['siteId']) ?></code>)<?= $sitePack['commit'] !== null ? ' at <code>' . $e(substr($sitePack['commit'], 0, 12)) . '</code>' : '' ?><?= $sitePack['siteIdIgnored'] ? '; <code>FORUM_SITE_ID</code> is ignored while it is set' : '' ?></p>
<?php else: ?>
    <p data-role="site-pack"><strong>Site pack:</strong> didn't load, so the site shows plain. Run <code>./v3 pack check</code> on the server, fix what it names, and deploy again.</p>
    <?= $packDetails($sitePack['details']) ?>
<?php endif; ?>
<?php if ($sitePack['assetError'] !== null): ?>
    <p data-role="site-pack-files">The site pack's stylesheets or icon couldn't be copied, so its themes may look unstyled. Make <code>public/assets</code> writable, then reload.</p>
    <?= $packDetails("step: site pack files\nerror: " . $sitePack['assetError']) ?>
<?php endif; ?>
<?php endif; ?>
<?php if (($toyPacks ?? null) !== null): ?>
<?php foreach ($toyPacks['packs'] as $toyPack): ?>
    <p data-role="toy-pack"><strong>Toy pack:</strong> <?= $e($toyPack['name']) ?><?= $toyPack['commit'] !== null ? ' at <code>' . $e(substr($toyPack['commit'], 0, 12)) . '</code>' : '' ?></p>
<?php endforeach; ?>
<?php if ($toyPacks['details'] !== null): ?>
    <p data-role="toy-pack-problems"><strong>Toy pack:</strong> left out because of a mistake in it. Run <code>./v3 toys check</code> on the server and fix what it names.</p>
    <?= $packDetails($toyPacks['details']) ?>
<?php endif; ?>
<?php if ($toyPacks['assetError'] !== null): ?>
    <p data-role="toy-pack-files">The toys couldn't be copied, so they won't play. Make <code>public/assets</code> writable, then reload.</p>
    <?= $packDetails("step: toy files\nerror: " . $toyPacks['assetError']) ?>
<?php endif; ?>
<?php endif; ?>
<?= $partial('partials/query_action.php', ['queryCompact' => true, 'queryKey' => 'codebase-admins', 'queryLabel' => 'Instance admins', 'querySql' => "SELECT username_token, MIN(username) AS username FROM profiles WHERE approved_by_label = 'root' GROUP BY username_token ORDER BY username_token ASC;"]) ?>
  </article>
  <article class="card" data-role="codebase-state">
    <h2>Codebase</h2>
    <table class="codebase-facts codebase-facts--hashes">
      <tbody>
<?php foreach ($state['codebase'] as $label => $value): ?>
        <tr>
          <th scope="row"><?= $e($label) ?></th>
          <td><code><?= $e($value) ?></code></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </article>
  <article class="card" data-role="codebase-state">
    <h2>Repository</h2>
    <table class="codebase-facts codebase-facts--hashes">
      <tbody>
<?php foreach ($repositoryRows as $row): ?>
        <tr>
          <th scope="row"><?= $e($row['label']) ?></th>
          <td>
            <code><?= $e($row['value']) ?></code>
<?php if (isset($row['source'])): ?>
<?php if (str_starts_with($row['source'], 'SELECT')): ?>
<?= $partial('partials/query_action.php', ['queryCompact' => true, 'queryKey' => 'codebase-' . $row['label'], 'queryLabel' => $row['label'], 'querySql' => $row['source']]) ?>
<?php else: ?>
            <div class="codebase-source"><code><?= $e($row['source']) ?></code></div>
<?php endif; ?>
<?php endif; ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </article>
  <article class="card" data-role="codebase-state">
    <h2>Read model</h2>
    <table class="codebase-facts codebase-facts--hashes">
      <tbody>
<?php foreach ($readModelRows as $row): ?>
        <tr>
          <th scope="row"><?= $e($row['label']) ?></th>
          <td>
            <code><?php if (preg_match('/^[0-9a-f]{41,}$/', (string) $row['value']) === 1): ?><span class="codebase-long-hash"><?= $e($row['value']) ?></span><?php else: ?><?= $e($row['value']) ?><?php endif; ?><?php if (isset($row['note'])): ?> <?= $e($row['note']) ?><?php endif; ?></code>
<?php if (isset($row['source'])): ?>
<?php if (str_starts_with($row['source'], 'SELECT')): ?>
<?= $partial('partials/query_action.php', ['queryCompact' => true, 'queryKey' => 'codebase-' . $row['label'], 'queryLabel' => $row['label'], 'querySql' => $row['source']]) ?>
<?php else: ?>
            <div class="codebase-source"><code><?= $e($row['source']) ?></code></div>
<?php endif; ?>
<?php endif; ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </article>
  <article class="card" data-role="codebase-state">
    <h2>Read-model rows</h2>
    <table class="codebase-facts codebase-facts--hashes">
      <tbody>
<?php foreach ($state['read_model']['row_counts'] as $label => $value): ?>
        <tr>
          <th scope="row"><?= $e($label) ?></th>
          <td>
            <code><?= $e($value) ?></code>
<?php if (isset($rowCountSources[$label])): ?>
<?= $partial('partials/query_action.php', ['queryCompact' => true, 'queryKey' => 'codebase-count-' . $label, 'queryLabel' => $label, 'querySql' => $rowCountSources[$label]]) ?>
<?php endif; ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </article>
  <article class="card" data-role="codebase-host-check">
    <h2>Host</h2>
<?php if (($hostCheck ?? null) === null): ?>
    <p class="meta" data-role="host-check-none">Not checked.</p>
<?php else: ?>
    <table class="codebase-facts">
      <tbody>
        <tr><th scope="row">Work after the response</th><td><?= $e($hostCheck['After-Response'] ?? '-') ?><?php if (($hostCheck['After-Response'] ?? '') === 'yes'): ?> <code><?= $e($hostCheck['Method'] ?? '-') ?></code><?php endif; ?></td></tr>
        <tr><th scope="row">Detached worker</th><td><?= $e($hostCheck['Detached-Worker'] ?? '-') ?></td></tr>
        <tr><th scope="row">Cron</th><td><?= $e(str_replace('_', ' ', $hostCheck['Cron'] ?? '-')) ?><?php if (($hostCheck['Cron-Last-Run'] ?? 'none') !== 'none'): ?> <span class="meta"><?= $e($hostCheck['Cron-Last-Run']) ?></span><?php endif; ?></td></tr>
        <tr><th scope="row">Checked</th><td><?= $e($hostCheck['Checked'] ?? '-') ?></td></tr>
      </tbody>
    </table>
    <details><summary>Details</summary><pre><?= str_replace("\n", '&#10;', $e(rtrim(\ForumRewrite\Support\BlockLog::format($hostCheck)))) ?></pre></details>
<?php endif; ?>
    <p><button type="button" data-role="host-check-run">Check</button> <span class="meta" data-role="host-check-status" role="status"></span></p>
    <details data-role="host-check-error" hidden><summary>Details</summary><pre></pre></details>
    <script>
    (function () {
      var card = document.querySelector('[data-role="codebase-host-check"]');
      if (!card) { return; }
      var button = card.querySelector('[data-role="host-check-run"]');
      var status = card.querySelector('[data-role="host-check-status"]');
      var error = card.querySelector('[data-role="host-check-error"]');
      function fields(text) {
        var out = {};
        text.split('\n').forEach(function (line) { var i = line.indexOf(': '); if (i > 0) { out[line.slice(0, i)] = line.slice(i + 2); } });
        return out;
      }
      function fail(message, step, detail) {
        status.textContent = message;
        error.hidden = false;
        error.querySelector('pre').textContent = 'Step: ' + step + '\nError: ' + detail;
        button.disabled = false;
      }
      function get(url, step) {
        var timer = new Promise(function (resolve, reject) { setTimeout(function () { reject(new Error('no answer in 15 seconds')); }, 15000); });
        return Promise.race([fetch(url, { cache: 'no-store', credentials: 'omit' }), timer]).then(function (response) {
          if (!response.ok) { throw new Error('HTTP ' + response.status); }
          return response.text();
        }).catch(function (problem) { problem.step = step; throw problem; });
      }
      button.addEventListener('click', function () {
        button.disabled = true;
        error.hidden = true;
        status.textContent = 'Checking…';
        var started = performance.now();
        get('/api/host_check?run=1', 'start the check').then(function (text) {
          var elapsed = Math.round(performance.now() - started);
          var answer = fields(text);
          if (answer['Host-Check'] === 'wait') { status.textContent = 'Try again in ' + (answer['Retry-After'] || '30') + ' seconds.'; button.disabled = false; return null; }
          if (answer['Host-Check'] !== 'started') { var bad = new Error(text.trim()); bad.step = 'start the check'; throw bad; }
          var wait = Math.max(1000, (parseInt(answer['Wait-Seconds'], 10) || 4) * 1000 - elapsed);
          return new Promise(function (resolve) { setTimeout(resolve, wait); }).then(function () {
            return get('/api/host_check?token=' + encodeURIComponent(answer.Token) + '&elapsed=' + elapsed, 'read the result');
          }).then(function (result) {
            if (fields(result)['Host-Check'] !== 'done') { var notDone = new Error(result.trim()); notDone.step = 'read the result'; throw notDone; }
            location.reload();
          });
        }).catch(function (problem) { fail('Check failed.', problem.step || 'host check', problem.message); });
      });
    })();
    </script>
  </article>
  <article class="card" data-role="codebase-rebuild-counts">
    <h2>Full rebuilds, 7 days</h2>
<?php if (($rebuildCounts['builds'] ?? []) === [] && ($rebuildCounts['fallbacks'] ?? []) === []): ?>
    <p class="meta">None.</p>
<?php else: ?>
    <table class="codebase-facts">
      <tbody>
<?php foreach (($rebuildCounts['builds'] ?? []) as $reason => $count): ?>
        <tr><th scope="row"><code><?= $e((string) $reason) ?></code></th><td><?= $e((string) $count) ?></td></tr>
<?php endforeach; ?>
<?php foreach (($rebuildCounts['fallbacks'] ?? []) as $reason => $count): ?>
        <tr><th scope="row">Write: <?= $e((string) $reason) ?></th><td><?= $e((string) $count) ?></td></tr>
<?php endforeach; ?>
      </tbody>
    </table>
<?php endif; ?>
  </article>
  <article class="card" data-role="codebase-rebuilds">
    <h2>Recent rebuilds</h2>
<?php if (($recentRebuilds ?? []) === []): ?>
    <p class="meta">None recorded.</p>
<?php else: ?>
    <table class="codebase-facts">
      <tbody>
<?php foreach ($recentRebuilds as $line): ?>
        <tr>
          <th scope="row"><?= $e($line['at']) ?></th>
          <td><code><?= $e($line['summary']) ?></code><?php if ($line['unplanned']): ?> <strong>unplanned</strong><?php endif; ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
<?php endif; ?>
  </article>
  <article class="card" data-role="codebase-slow-pages">
    <h2>Slow page loads</h2>
<?php if (($slowPages ?? []) === []): ?>
    <p class="meta">None recorded.</p>
<?php else: ?>
    <table class="codebase-facts">
      <tbody>
<?php foreach ($slowPages as $line): ?>
        <tr>
          <th scope="row"><?= $e($line['at']) ?></th>
          <td><code><?= $e($line['summary']) ?></code></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
<?php endif; ?>
  </article>
  <article class="card" data-role="codebase-sizes">
    <h2>Sizes</h2>
    <table class="codebase-facts codebase-facts--hashes">
      <tbody>
<?php foreach ($sizeRows as $label => $row): ?>
        <tr>
          <th scope="row"><?= $e($label) ?></th>
          <td>
            <code><?= $e($formatSize($row['bytes'], $row['missing'] ?? 'unavailable')) ?></code>
            <div class="codebase-source"><code><?= $e($row['source']) ?></code></div>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </article>
  <article class="card" data-role="codebase-state">
<?php if ($textBackupEnabled ?? true): ?>
    <h2>Downloads</h2>
    <ul class="codebase-downloads">
<?php foreach ($state['downloads'] as $download): ?>
      <li><a href="<?= $e($download['href']) ?>"><?= $e($download['label']) ?></a><?php if ($download['bytes'] !== null): ?> <span class="meta"><?= $e(\ForumRewrite\Support\ByteSize::format($download['bytes'])) ?></span><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php else: ?>
    <p>Text backups are unavailable.</p>
<?php endif; ?>
  </article>
<?= $indent($partial('partials/tools_nav_card.php'), 2) ?>
</section>
