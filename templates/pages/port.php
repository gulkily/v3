<?php
/**
 * Port preview: what the bookmarklet sent, and Port for an approved member.
 *
 * @var string $heldId
 * @var \ForumRewrite\Port\PortFile $port
 * @var ?string $existingThreadId
 * @var int $newCount items the existing thread doesn't hold yet
 * @var bool $canPort
 * @var bool $signedIn
 * @var bool $guestsMayPort
 * @var string $error
 */
$root = $port->root();
$count = $port->commentCount();
$isComment = $port->rootIsComment();
$site = $port->siteName();
?>
<section class="stack port-preview">
  <article class="card">
    <h1><?= $e($port->threadTitle !== '' ? $port->threadTitle : $root->title) ?></h1>
    <p class="meta">
      <?= $e($root->author) ?> · <time datetime="<?= $e($root->createdAt) ?>"><?= $e(str_replace(['T', 'Z'], [' ', ' UTC'], $root->createdAt)) ?></time>
<?php if ($isComment): ?>
      · <a href="<?= $e($port->itemAddress($root->id)) ?>" rel="nofollow noopener">Original comment</a>
<?php endif; ?>
    </p>
    <p class="meta">
      <a href="<?= $e($port->threadLink) ?>" rel="nofollow noopener"><?= $e($site) ?> discussion</a>
<?php if ($port->points !== null): ?>
      · <?= $e($port->points . ($port->points === 1 ? ' point' : ' points')) ?>
<?php endif; ?>
<?php if ($port->sourceCommentCount !== null): ?>
      · <?= $e($port->sourceCommentCount . ($port->sourceCommentCount === 1 ? ' comment on ' : ' comments on ') . $site) ?>
<?php endif; ?>
    </p>
<?php if ($existingThreadId === null): ?>
    <p class="meta"><?= $e($count . ($count === 1 ? ' comment to port' : ' comments to port')) ?></p>
<?php else: ?>
    <p class="meta"><a href="/threads/<?= $e(rawurlencode($existingThreadId)) ?>">Ported before</a> · <?= $e($newCount === 0 ? 'no new comments' : $newCount . ($newCount === 1 ? ' new comment to add' : ' new comments to add')) ?></p>
<?php endif; ?>
<?php if ($root->link !== ''): ?>
    <p style="overflow-wrap: anywhere"><a href="<?= $e($root->link) ?>" rel="nofollow noopener"><?= $e($root->link) ?></a></p>
<?php endif; ?>
<?php if ($root->text !== ''): ?>
    <div style="white-space: pre-wrap; overflow-wrap: anywhere"><?= $e($root->text) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <p role="alert"><?= $e($error) ?></p>
<?php endif; ?>
<?php if ($existingThreadId !== null && $newCount === 0): ?>
    <p><a href="/threads/<?= $e(rawurlencode($existingThreadId)) ?>">Open the thread</a></p>
<?php elseif ($canPort): ?>
    <form method="post" action="/port/<?= $e($heldId) ?>">
      <button type="submit"><?= $error !== '' ? 'Try again' : ($existingThreadId !== null ? 'Add new comments' : 'Port') ?></button>
    </form>
<?php elseif ($guestsMayPort): ?>
    <p>Waiting for a member to port it.</p>
<?php elseif ($signedIn): ?>
    <p>Only approved members can port.</p>
<?php else: ?>
    <p><a href="/account/key/">Sign in</a> as an approved member to port.</p>
<?php endif; ?>
  </article>
</section>
