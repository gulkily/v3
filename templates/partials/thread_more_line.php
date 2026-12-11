<?php /* Generated from templates/definitions/thread_more_line.html by ./v3 render-definitions. Edit the definition, not this file. */ use ForumRewrite\View\RenderDefinitions\Runtime as RD; ?>
<?php if (RD::truthy(\ForumRewrite\View\LayerSetting::active())): ?>
<?php $tags = RD::moreTags(($thread ?? null)); ?>
  <p class="meta thread-row__more layer-advanced"><?php foreach ((array) $tags as $tag): ?><a href="/tags/<?= $e(rawurlencode(RD::s($tag))) ?>">#<?= $e($tag) ?></a> <?php endforeach; ?><?php if (RD::truthy($tags)): ?>· <?php endif; ?>last active <?= $shortDate(RD::s((($thread['last_activity_at'] ?? null) ?? ($thread['root_post_created_at'] ?? null)))) ?> · score <?= ((int) ($thread['score_total'] ?? null)) ?></p>
<?php endif; ?>
