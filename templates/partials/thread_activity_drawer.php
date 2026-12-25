<?php
/** @var list<array<string, mixed>> $entries from ForumRewrite\View\ThreadActivity::build() */
$entries ??= [];
$activityActor = static function (array $actor) use ($e): string {
    $name = $e((string) $actor['username']);

    return isset($actor['profile_slug']) && $actor['profile_slug'] !== ''
        ? '<a href="/profiles/' . $e((string) $actor['profile_slug']) . '">' . $name . '</a>'
        : $name;
};
// A reactor reads like a tagged row: the name opens the profile, the date opens the record that added the reaction.
$activityReactor = static function (array $actor) use ($e, $activityActor, $shortDate): string {
    if (!isset($actor['record_id'])) return $activityActor($actor);
    $when = (string) ($actor['record_created_at'] ?? '');

    return $activityActor($actor) . ' · <a href="/records/' . $e(rawurlencode((string) $actor['record_id'])) . '">'
        . ($when !== '' ? $shortDate($when) : 'record') . '</a>';
};
$activityActors = static fn (array $actors): string => implode(', ', array_map($activityReactor, $actors));
// "posted title: X and tagged #a and posted #b": only hashtags the thread carries are tags with a page to open.
$activityTagged = static function (array $entry) use ($e): string {
    $parts = [];
    if (($entry['title'] ?? null) !== null) $parts[] = 'posted title: ' . $e((string) $entry['title']);
    if ($entry['labels'] !== []) {
        $parts[] = 'tagged ' . implode(' ', array_map(static fn (string $label): string => '<a href="/tags/' . $e(rawurlencode($label)) . '">#' . $e($label) . '</a>', $entry['labels']));
    }
    if (($entry['other_hashtags'] ?? []) !== []) {
        $parts[] = 'posted ' . implode(' ', array_map(static fn (string $label): string => '#' . $e($label), $entry['other_hashtags']));
    }

    return ' ' . implode(' and ', $parts);
};
?>
<details class="card thread-activity<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>" id="activity"<?= \ForumRewrite\View\LayerSetting::expandAttribute() ?>>
  <summary>Activity (<?= count($entries) ?>)</summary>
  <ul class="thread-activity-list">
<?php foreach ($entries as $entry): ?>
<?php if ($entry['kind'] === 'tagged'): ?>
    <li data-activity-kind="tagged" data-post-id="<?= $e($entry['post_id']) ?>"><?= $activityActor($entry['author']) ?><?= $activityTagged($entry) ?> · <a href="<?= $e($entry['href']) ?>"><?= $shortDate($entry['created_at']) ?></a></li>
<?php else: ?>
    <li data-activity-kind="reactions" data-post-id="<?= $e($entry['post_id']) ?>"><a href="<?= $e($entry['href']) ?>"><?= $e($entry['label']) ?></a> — <?php if ($entry['like'] !== []): ?>Liked by <?= $activityActors($entry['like']) ?><?php endif; ?><?= $entry['like'] !== [] && $entry['flag'] !== [] ? '; ' : '' ?><?php if ($entry['flag'] !== []): ?>Flagged by <?= $activityActors($entry['flag']) ?><?php endif; ?></li>
<?php endif; ?>
<?php endforeach; ?>
  </ul>
</details>
