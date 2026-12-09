<?php
/**
 * Music: tracks people shared, the threads tagged #music, newest first (the
 * same list as /tags/music). Same HTML for every viewer; works without script.
 *
 * @var list<array<string, mixed>> $threads
 * @var bool $playNext the Music queue's Play next button on playable rows
 * @var ?string $queuedId the row just given Play next, shown as Queued
 * @var ?array{href:string, count:int} $listen the Play all link (Music slides), when on and a track is playable
 */
?>
<section class="stack board-list music-page"<?= !empty($layerPublicInformationEnabled) ? ' data-layer-information' : '' ?><?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
  <?= $partial('partials/dialog_pi.php', ['piId' => 'music']) ?>
  <article class="card inline-reply-composer compact-thread-compose music-share" data-compose-root data-pending-thread-position="after" data-unicode-authored-text="<?= $unicodeAuthoredTextEnabled ? '1' : '0' ?>" data-emoji-authored-text="<?= $emojiAuthoredTextEnabled ? '1' : '0' ?>">
    <div class="inline-reply-expanded" data-inline-thread-compose data-inline-thread-expanded="0">
        <p class="meta inline-reply-identity-status" data-role="compose-identity-status" hidden></p>
<?= $indent($partial('partials/thread_compose_form.php', [
    'compact' => true,
    'returnTo' => '/tracks/',
    'composeDraftScope' => 'music',
    'bodyPlaceholder' => 'Paste a link to a track',
]), 4) ?>
    </div>
  </article>
<?php if (($listen ?? null) !== null): ?>
  <a class="music-listen" href="<?= $e($listen['href']) ?>"><span class="music-listen__play" aria-hidden="true"></span><span class="music-listen__text"><strong>Play all</strong> <span class="meta"><?= $listen['count'] ?> <?= $listen['count'] === 1 ? 'track' : 'tracks' ?></span></span></a>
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
<?php
$trackPlayer = ($thread['music_audio'] ?? null) !== null ? $thread['music_audio'] : ($thread['music_link'] === null ? '' : $br($thread['music_link']));
// With cards off the existing source is plain text. Reuse that line as a link, rather than repeating it.
if (!empty($layerPublicInformationEnabled) && !$mediaEmbedsEnabled && $thread['music_audio'] === null && $thread['music_link'] !== null) {
    $trackPlayer = '<a href="' . $e($thread['music_link']) . '" rel="noopener noreferrer">' . $e($thread['music_link']) . '</a>';
}
?>
<?= $indent($partial('partials/thread_row.php', [
    'thread' => $thread,
    'rowPlayer' => $trackPlayer,
    'rowPlayerLink' => ($thread['music_audio'] ?? null) !== null ? null : $thread['music_link'],
    'rowBare' => true,
    // Plain cards already show their full URL; only inline/audio players need another source line.
    'rowAdvancedSource' => !empty($layerPublicInformationEnabled)
        ? (($thread['music_audio'] !== null || ($mediaEmbedsEnabled && $mediaEmbedsInlinePlayerEnabled)) ? (string) ($thread['music_link'] ?? '') : '')
        : null,
    // Play next: a reply holding only #playnext, posted like the share box; the slides on the room's screen pick it up.
    'rowAction' => !$playNext || ($thread['music_link'] === null && ($thread['music_audio'] ?? null) === null) ? '' : ($queuedId === $thread['root_post_id']
        ? '<p class="music-queued">Queued</p>'
        : '<form class="music-play-next" method="post" action="/compose/reply">'
            . '<input type="hidden" name="thread_id" value="' . $e($thread['root_post_id']) . '">'
            . '<input type="hidden" name="parent_id" value="' . $e($thread['root_post_id']) . '">'
            . '<input type="hidden" name="body" value="#playnext">'
            . '<input type="hidden" name="body_format" value="plain">'
            . '<input type="hidden" name="return_to" value="' . $e('/tracks/?queued=' . $thread['root_post_id']) . '">'
            . '<button type="submit">Play next</button></form>'),
]), 2) ?>
<?php endforeach; ?>
  </div>
<?php endif; ?>
<?= $indent($partial('partials/page_navigation.php', ['pagination' => $pagination, 'paginationLabel' => 'Music pages', 'previousLabel' => 'Newer tracks', 'nextLabel' => 'Older tracks']), 1) ?>
<?= $partial('partials/listing_query_footer.php', ['listingQuery' => $listingQuery ?? null]) ?>
</section>
