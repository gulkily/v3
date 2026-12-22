<?php
// The discoveries home page (DiscoveriesPageController): the welcome card, the newest
// discovery while it leads, earlier ones as board rows, and the way to the board.
// Same HTML for every viewer; no script needed.
?>
<section class="stack discoveries">
<?= $indent($partial('partials/visitor_intro.php', []), 1) ?>
<?php if ($lead !== null): ?>
  <article class="card discovery-lead">
    <p class="discovery-lead__kicker">Newest discovery</p>
    <h2 class="discovery-lead__title"><a href="/threads/<?= $e($lead['root_post_id']) ?>"><?= $e($threadTitle($lead)) ?></a></h2>
<?php foreach ($lead['opening_text'] as $paragraph): ?>
    <p class="discovery-lead__text"><?= $e($paragraph) ?></p>
<?php endforeach; ?>
    <p class="meta discovery-lead__meta"><?= $rowMeta($lead, 'discovered_at') ?></p>
    <p class="discovery-lead__actions"><a class="nav-link" href="/threads/<?= $e($lead['root_post_id']) ?>">Read the thread<?php if ((int) ($lead['reply_count'] ?? 0) > 0): ?> · <?= (int) $lead['reply_count'] ?> <?= (int) $lead['reply_count'] === 1 ? 'reply' : 'replies' ?><?php endif; ?></a></p>
  </article>
<?php else: ?>
  <p class="discoveries__quiet">No new discovery yet today.</p>
<?php endif; ?>
<?php if ($earlier !== []): ?>
  <h2 class="section-label">Earlier discoveries</h2>
  <div class="thread-rows">
<?php foreach ($earlier as $thread): ?>
<?= $indent($partial('partials/thread_row.php', ['thread' => $thread]), 2) ?>
<?php endforeach; ?>
  </div>
<?php endif; ?>
  <p class="discoveries__links"><a href="<?= $e($allHref) ?>">All discoveries</a><?php if ($zenHref !== null): ?> · <a href="<?= $e($zenHref) ?>">Zen memes</a><?php endif; ?> · <a href="/threads/">Board</a></p>
  <p class="discoveries__links discoveries__suggest"><a href="<?= $e($suggestHref) ?>">Suggest a question</a> <span class="meta">Useful, surprising, hard to find elsewhere, likely to get people talking.</span></p>
</section>
