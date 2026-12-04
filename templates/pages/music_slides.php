<?php
/**
 * Music slides (/tracks/slides/): every playable #music track, newest shared
 * first, one at a time, with no end; the room stops when it wants. Same HTML
 * for every viewer; Previous and Next are plain links.
 *
 * @var ?string $queueOpenedAt server time the page was rendered, when the Music queue is on: the slides insert additions made after it
 * @var ?array{thread:array<string, mixed>, position:int, total:int, previous_href:?string, next_href:?string, tiles:list<array<string, mixed>>} $slide
 */
?>
<section class="music-slides" data-music-slides<?php if (($queueOpenedAt ?? null) !== null): ?> data-music-queue-opened-at="<?= $e($queueOpenedAt) ?>" data-music-queue-src="/tracks/slides/added.txt"<?php endif; ?>>
  <header class="music-slides__bar">
<?php if ($slide !== null): ?>
    <p class="music-slides__position"><?= $slide['position'] ?> / <?= $slide['total'] ?></p>
<?php endif; ?>
    <a class="music-slides__list" href="/tracks/">List</a>
  </header>
<?php if ($slide === null): ?>
  <div class="music-slides__empty">
    <h2>No tracks yet</h2>
  </div>
<?php else: ?>
<?php $thread = $slide['thread']; ?>
  <article class="music-slide" id="post-<?= $e($thread['root_post_id']) ?>">
    <div class="music-slide__media">
      <?= ($thread['music_audio'] ?? null) !== null ? $thread['music_audio'] : $br((string) $thread['music_link']) ?>
      <?= $partial('partials/media_embed_warm_beacon.php', ['thread' => $thread, 'beaconBody' => (string) $thread['body_preview']]) ?>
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
    <span class="music-slides__step" aria-disabled="true" data-music-slides-step="previous">← Previous</span>
<?php endif; ?>
<?php if ($slide['next_href'] !== null): ?>
    <a class="music-slides__step music-slides__step--next" rel="next" href="<?= $e($slide['next_href']) ?>" data-music-slides-step="next">Next →</a>
<?php else: ?>
    <span class="music-slides__step music-slides__step--next" aria-disabled="true" data-music-slides-step="next">Next →</span>
<?php endif; ?>
  </nav>
  <ol class="music-slides__tiles" aria-label="Queue">
<?php foreach ($slide['tiles'] as $tile): ?>
    <li class="music-slides__tile<?= $tile['current'] ? ' music-slides__tile--current' : '' ?>"><a href="<?= $e($tile['href']) ?>"<?= $tile['current'] ? ' aria-current="true"' : '' ?>><span class="music-slides__tile-number"><?= $tile['number'] ?></span> <span class="music-slides__tile-title"><?= $e($threadTitle($tile['thread'])) ?></span></a></li>
<?php endforeach; ?>
  </ol>
<?php endif; ?>
</section>
