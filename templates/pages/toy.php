<?php
/**
 * One toy, in the only frame that runs toys. `allow-scripts` alone keeps it on an origin of its own:
 * no site storage, cookies, parent page or worker. Never add allow-same-origin (ToysPageTest pins this).
 * toys.js fetches the document and puts it in; the frame can't fetch it itself offline.
 *
 * @var string $name
 * @var string $document
 * With a thread, a second button opens the panel for writing in it. The panel is the site's, outside the
 * frame, and nothing a toy sends opens, reads or fills it.
 *
 * @var string $siteIcon the site's icon as a data: address, so it is there offline too
 * @var array{id: string, replies: int}|null $thread the toy's thread (ToyThread)
 * @var list<string> $writingFiles what the panel loads when it opens
 */
?>
<section class="toy-stage">
  <h1 class="visually-hidden"><?= $e($name) ?></h1>
  <article class="card toy-page" data-toy-page data-toy-document="<?= $e($document) ?>">
    <a class="toy-back" href="/toys/" aria-label="Back"><span aria-hidden="true">&#8249;</span><img src="<?= $e($siteIcon) ?>" alt="" width="28" height="28"></a>
<?php if ($thread !== null): ?>
    <button type="button" class="toy-write" data-toy-write aria-label="Write about it" aria-expanded="false" aria-controls="toy-panel"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M4 5h16v11H11l-5 4v-4H4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg></button>
<?php endif; ?>
    <noscript><p>Needs JavaScript.</p></noscript>
    <iframe class="toy-frame" title="<?= $e($name) ?>" sandbox="allow-scripts" referrerpolicy="no-referrer" data-toy-frame></iframe>
    <div class="toy-problem" data-toy-problem hidden>
      <p role="status" data-toy-message></p>
      <p><button type="button" data-toy-retry>Try again</button></p>
    </div>
  </article>
<?php if ($thread !== null): ?>
<?php $threadAddress = '/threads/' . rawurlencode($thread['id']); ?>
  <section class="card toy-panel" id="toy-panel" aria-label="<?= $e($name) ?>" data-toy-panel data-compose-root data-unicode-authored-text="<?= $unicodeAuthoredTextEnabled ? '1' : '0' ?>" data-emoji-authored-text="<?= $emojiAuthoredTextEnabled ? '1' : '0' ?>" hidden>
    <p class="toy-panel-head"><strong><?= $e($name) ?></strong> <button type="button" class="toy-panel-close" data-toy-panel-close aria-label="Close">&times;</button></p>
    <p class="meta" data-role="compose-identity-status" hidden></p>
<?= $partial('partials/reply_form.php', [
    'threadId' => $thread['id'],
    'parentId' => $thread['id'],
    'boardTags' => 'general',
    'body' => '',
    'bodyRows' => 4,
    'bodyPlaceholder' => 'What would you like more of?',
    'submitLabel' => 'Post',
    'composerShowAnonymous' => false,
    'composerShowOptions' => false,
]) ?>
    <p class="toy-posted" role="status" data-toy-posted></p>
    <p class="toy-panel-thread"><a href="<?= $e($threadAddress) ?>">Read the thread<span data-toy-replies="<?= $thread['replies'] ?>"><?= $thread['replies'] > 0 ? ' (' . $thread['replies'] . ')' : '' ?></span></a></p>
  </section>
<?php foreach ($writingFiles as $writingFile): // fetched when the panel opens; named here so the worker keeps them with a saved toy ?>
  <link itemprop="toy-writing" href="<?= $e($writingFile) ?>">
<?php endforeach; ?>
<?php endif; ?>
</section>
