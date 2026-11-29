<?php
/**
 * Music slides (/music/slides/): the tracks shared since a day, oldest first,
 * one at a time, for playing them in order at a meeting. Same HTML for every
 * viewer; Previous, Next and the date form are plain links and a GET form.
 *
 * @var ?array{message:string, details:string} $error
 * @var string $since the set's first day, YYYY-MM-DD
 * @var ?array{thread:array<string, mixed>, position:int, total:int, previous_href:?string, next_href:?string, tiles:list<array<string, mixed>>} $slide
 */
$sinceLabel = (new DateTimeImmutable($since))->format('M j');
?>
<section class="music-slides" data-music-slides>
  <header class="music-slides__bar">
    <form class="music-slides__since" method="get" action="/music/slides/">
      <label for="music-slides-since">Since</label>
      <input id="music-slides-since" type="date" name="since" value="<?= $e($since) ?>" required>
      <button type="submit">Show</button>
    </form>
<?php if ($slide !== null): ?>
    <p class="music-slides__position"><?= $slide['position'] ?> / <?= $slide['total'] ?></p>
<?php endif; ?>
    <a class="music-slides__list" href="/music/">List</a>
  </header>
<?php if ($error !== null): ?>
  <div class="music-slides__empty" role="alert">
    <p><?= $e($error['message']) ?> <a href="/music/slides/">Show the last week</a></p>
    <details><summary>Details</summary><pre><?= $e($error['details']) ?></pre></details>
  </div>
<?php elseif ($slide === null): ?>
  <div class="music-slides__empty">
    <h2>No tracks since <?= $e($sinceLabel) ?></h2>
  </div>
<?php else: ?>
<?php $thread = $slide['thread']; ?>
  <article class="music-slide" id="post-<?= $e($thread['root_post_id']) ?>">
    <div class="music-slide__media">
<?php if ($thread['music_link'] !== null): ?>
      <?= $br($thread['music_link']) ?>
      <?= $partial('partials/media_embed_warm_beacon.php', ['thread' => $thread, 'beaconBody' => (string) $thread['body_preview']]) ?>
<?php else: ?>
      <p class="music-slide__note"><?= $e((string) $thread['body_preview']) ?></p>
<?php endif; ?>
    </div>
    <div class="music-slide__text">
      <h1 class="music-slide__title"><a href="/threads/<?= $e($thread['root_post_id']) ?>"><?= $e($threadTitle($thread)) ?></a></h1>
      <p class="meta music-slide__meta"><?= $rowMeta($thread, 'root_post_created_at') ?></p>
    </div>
  </article>
  <nav class="music-slides__steps" aria-label="Tracks">
<?php if ($slide['previous_href'] !== null): ?>
    <a class="music-slides__step" rel="prev" href="<?= $e($slide['previous_href']) ?>" data-music-slides-step="previous">← Previous</a>
<?php else: ?>
    <span class="music-slides__step" aria-disabled="true">← Previous</span>
<?php endif; ?>
<?php if ($slide['next_href'] !== null): ?>
    <a class="music-slides__step music-slides__step--next" rel="next" href="<?= $e($slide['next_href']) ?>" data-music-slides-step="next">Next →</a>
<?php else: ?>
    <span class="music-slides__step music-slides__step--next" aria-disabled="true">Next →</span>
<?php endif; ?>
  </nav>
  <ol class="music-slides__tiles" aria-label="This set">
<?php foreach ($slide['tiles'] as $tile): ?>
    <li class="music-slides__tile<?= $tile['current'] ? ' music-slides__tile--current' : '' ?>"><a href="<?= $e($tile['href']) ?>"<?= $tile['current'] ? ' aria-current="true"' : '' ?>><span class="music-slides__tile-number"><?= $tile['number'] ?></span> <span class="music-slides__tile-title"><?= $e($threadTitle($tile['thread'])) ?></span></a></li>
<?php endforeach; ?>
  </ol>
<?php endif; ?>
</section>
