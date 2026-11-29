<?php
/**
 * Music: tracks people shared, the threads tagged #music, newest first (the
 * same list as /tags/music). Same HTML for every viewer; works without script.
 *
 * @var list<array<string, mixed>> $threads
 * @var ?array{href:string, count:int, since:string} $listen the Friday listen link (Music slides), when on and not empty
 */
?>
<section class="stack board-list music-page">
  <article class="card inline-reply-composer compact-thread-compose music-share" data-compose-root data-pending-thread-position="after" data-unicode-authored-text="<?= $unicodeAuthoredTextEnabled ? '1' : '0' ?>" data-emoji-authored-text="<?= $emojiAuthoredTextEnabled ? '1' : '0' ?>">
    <div class="inline-reply-expanded" data-inline-thread-compose data-inline-thread-expanded="0">
        <p class="meta inline-reply-identity-status" data-role="compose-identity-status" hidden></p>
<?= $indent($partial('partials/thread_compose_form.php', [
    'compact' => true,
    'returnTo' => '/music/',
    'composeDraftScope' => 'music',
    'bodyPlaceholder' => 'Paste a link to a track',
]), 4) ?>
    </div>
  </article>
<?php if (($listen ?? null) !== null): ?>
  <a class="music-listen" href="<?= $e($listen['href']) ?>"><span class="music-listen__play" aria-hidden="true"></span><span class="music-listen__text"><strong>Friday listen</strong> <span class="meta"><?= $listen['count'] ?> <?= $listen['count'] === 1 ? 'track' : 'tracks' ?> since <?= $e($listen['since']) ?></span></span></a>
<?php endif; ?>
<?php if ($paginationError !== null): ?>
  <p class="board-list__error" role="alert"><?= $e($paginationError) ?></p>
<?php elseif ($threads === []): ?>
  <div class="board-empty">
    <h2>No tracks<?= $pagination['previous_href'] !== null ? ' on this page' : ' yet' ?></h2>
  </div>
<?php else: ?>
  <div class="thread-rows music-tracks">
<?php foreach ($threads as $thread): ?>
<?= $indent($partial('partials/thread_row.php', [
    'thread' => $thread,
    'rowPlayer' => $thread['music_link'] === null ? '' : $br($thread['music_link']),
    'rowPlayerLink' => $thread['music_link'],
    'rowBare' => true,
]), 2) ?>
<?php endforeach; ?>
  </div>
<?php endif; ?>
<?= $indent($partial('partials/page_navigation.php', ['pagination' => $pagination, 'paginationLabel' => 'Music pages', 'previousLabel' => 'Newer tracks', 'nextLabel' => 'Older tracks']), 1) ?>
</section>
