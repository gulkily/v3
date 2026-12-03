<section class="stack">
  <article class="card">
    <h1>Visitor Statistics</h1>
    <p class="meta">Page requests, excluding known bots. No browsing history is retained.</p>
<?php if ($dashboard['status'] === 'unavailable'): ?>
    <div class="feedback feedback-error">Visitor statistics are currently unavailable. Check the private statistics-state path and try again.</div>
<?php elseif ($dashboard['status'] === 'initializing'): ?>
    <p>Visitor statistics are initializing.</p>
<?php else: ?>
<?php $totals = $dashboard['totals']; ?>
<?php $buckets = $dashboard['buckets']; ?>
    <form class="visitor-statistics-period" action="/tools/visitor-statistics/" method="get">
      <label for="visitor-statistics-period">Period</label>
      <select id="visitor-statistics-period" name="period" onchange="this.form.submit()">
<?php foreach ($periodOptions as $key => $option): ?>
        <option value="<?= $e($key) ?>"<?= $key === $periodKey ? ' selected' : '' ?>><?= $e($option['label']) ?></option>
<?php endforeach; ?>
      </select>
    </form>
<?php if ($dashboard['status'] === 'partial'): ?>
    <p class="feedback feedback-warning">Hourly collection began <?= $e($dashboard['collection_started_at']) ?>, so this period is incomplete.</p>
<?php endif; ?>
    <dl class="visitor-statistics-tiles">
      <div><dt>Eligible</dt><dd><?= $e(number_format($totals['visits'])) ?></dd></div>
      <div><dt>Anonymous</dt><dd><?= $e(number_format($totals['anonymous_visits'])) ?></dd></div>
      <div><dt>Authenticated</dt><dd><?= $e(number_format($totals['authenticated_visits'])) ?></dd></div>
      <div><dt>Estimated clients</dt><dd><?= $e(number_format($totals['clients'])) ?></dd></div>
      <div><dt>Authenticated users</dt><dd><?= $e(number_format($totals['authenticated_users'])) ?></dd></div>
    </dl>
<?php $maxVisits = $buckets === [] ? 0 : max(array_map(static fn (array $bucket): int => $bucket['visits'], $buckets)); ?>
<?php $plotWidth = 700; $plotHeight = 160; $barWidth = max(2, min(18, (int) floor($plotWidth / max(1, count($buckets))))); ?>
<?php $periodStartTimestamp = (new \DateTimeImmutable($dashboard['period_start']))->getTimestamp(); ?>
<?php $periodEndTimestamp = (new \DateTimeImmutable($dashboard['period_end']))->getTimestamp(); ?>
<?php $periodDuration = max(1, $periodEndTimestamp - $periodStartTimestamp); ?>
<?php $maxUsers = $buckets === [] ? 0 : max(array_map(static fn (array $bucket): int => $bucket['authenticated_users'], $buckets)); ?>
<?php $requestPoints = []; ?>
    <figure class="visitor-statistics-trend">
      <figcaption>Authenticated users over time (<?= $e($periodOptions[$periodKey]['label']) ?>)</figcaption>
      <svg viewBox="0 0 740 210" role="img" aria-labelledby="visitor-statistics-trend-title visitor-statistics-trend-description">
        <title id="visitor-statistics-trend-title">Authenticated users and eligible requests over time</title>
        <desc id="visitor-statistics-trend-description">Bars show estimated authenticated users. The line shows total eligible requests. Each point and bar represents an observed <?= $periodKey === '24h' ? 'UTC hour' : 'UTC day' ?>. The two series use separate scales, each with its own peak at the top.</desc>
        <line x1="20" y1="180" x2="720" y2="180" class="visitor-statistics-axis" />
<?php foreach ($buckets as $bucket): ?>
<?php $userHeight = $maxUsers === 0 ? 0 : (int) round($plotHeight * $bucket['authenticated_users'] / $maxUsers); ?>
<?php $requestHeight = $maxVisits === 0 ? 0 : (int) round($plotHeight * $bucket['visits'] / $maxVisits); ?>
<?php $bucketTimestamp = (new \DateTimeImmutable($bucket['bucket_start']))->getTimestamp(); ?>
<?php $x = 20 + (int) round(($plotWidth - $barWidth) * max(0, min(1, ($bucketTimestamp - $periodStartTimestamp) / $periodDuration))); ?>
        <rect class="visitor-statistics-users-bar" x="<?= $x ?>" y="<?= 180 - $userHeight ?>" width="<?= $barWidth ?>" height="<?= $userHeight ?>"><title><?= $e($bucket['bucket_start'] . ': ' . $bucket['authenticated_users'] . ' authenticated users') ?></title></rect>
<?php $requestPoints[] = ['x' => $x + $barWidth / 2, 'y' => 180 - $requestHeight, 'bucket' => $bucket]; ?>
<?php endforeach; ?>
<?php if ($requestPoints !== []): ?>
        <polyline class="visitor-statistics-requests-line" points="<?= $e(implode(' ', array_map(static fn (array $point): string => $point['x'] . ',' . $point['y'], $requestPoints))) ?>" />
<?php foreach ($requestPoints as $point): ?>
        <circle class="visitor-statistics-requests-point" cx="<?= $point['x'] ?>" cy="<?= $point['y'] ?>" r="2.5"><title><?= $e($point['bucket']['bucket_start'] . ': ' . $point['bucket']['visits'] . ' eligible requests') ?></title></circle>
<?php endforeach; ?>
        <text class="visitor-statistics-users-label" x="20" y="13"><?= $e('Authenticated users · peak ' . number_format($maxUsers)) ?></text>
        <text class="visitor-statistics-requests-label" x="720" y="13" text-anchor="end"><?= $e('Eligible requests · peak ' . number_format($maxVisits)) ?></text>
<?php endif; ?>
        <text x="20" y="202"><?= $e($dashboard['period_start']) ?></text>
        <text x="720" y="202" text-anchor="end"><?= $e($dashboard['period_end']) ?></text>
      </svg>
    </figure>
<?php
$tableRows = [[$periodKey === '24h' ? 'UTC hour' : 'UTC day', 'Eligible', 'Anonymous', 'Authenticated', 'Estimated clients', 'Authenticated users']];
foreach ($buckets as $bucket) {
    $tableRows[] = [
        $periodKey === '24h' ? $bucket['bucket_start'] : substr($bucket['bucket_start'], 0, 10),
        number_format($bucket['visits']),
        number_format($bucket['anonymous_visits']),
        number_format($bucket['authenticated_visits']),
        number_format($bucket['clients']),
        number_format($bucket['authenticated_users']),
    ];
}
?>
    <?= \ForumRewrite\View\ZoomTable::open('tools', \ForumRewrite\View\ZoomTable::minimumEm($tableRows, 1, 1), 'Visitor statistics table') ?>
    <table class="visitor-statistics-table">
      <thead><tr><?php foreach ($tableRows[0] as $label): ?><th><?= $e($label) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
<?php foreach (array_slice($tableRows, 1) as $row): ?>
        <tr><th scope="row"><?= $e($row[0]) ?></th><?php foreach (array_slice($row, 1) as $value): ?><td><?= $e($value) ?></td><?php endforeach; ?></tr>
<?php endforeach; ?>
      </tbody>
    </table>
    <?= \ForumRewrite\View\ZoomTable::close() ?>
    <details class="visitor-statistics-counting">
      <summary>How this is counted</summary>
      <p>Assets, APIs, known bots, and traffic outside this application are excluded. Authenticated requests have a verified session. Client estimates may overlap before and after sign-in.</p>
      <p>No IP addresses, user agents, sessions, public keys, paths, or referrers are retained. UTC hourly totals are kept for up to 90 days.</p>
    </details>
<?php endif; ?>
  </article>
<?= $indent($partial('partials/tools_nav_card.php'), 2) ?>
</section>
