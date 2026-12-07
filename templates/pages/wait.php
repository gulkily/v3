<?php
/**
 * The wait page, rendered through the real layout at the end of each read-model rebuild and saved
 * (see \ForumRewrite\Host\SavedWaitPage). The marked slots are filled in at request time, while the
 * read model is unavailable, so nothing here may depend on the state being shown. The top Zen meme
 * is saved with it; its image addresses are rewritten to copies served without the read model.
 *
 * @var array<string, mixed>|null $meme the featured Zen meme, as partials/zen_meme_card.php takes it
 */
?>
<section class="stack wait-page" role="status" data-v3-wait-format="<?= \ForumRewrite\Host\SavedWaitPage::FORMAT ?>">
  <h1><!--v3-wait:heading--></h1>
  <p class="wait-page__message"><!--v3-wait:message--></p>
  <!--v3-wait:progress-->
<?php if (($meme ?? null) !== null): ?>
  <!--v3-wait-meme--><div class="zen-strip wait-page__meme" aria-label="Zen meme">
<?= $indent($partial('partials/zen_meme_card.php', ['thread' => $meme, 'featured' => true]), 2) ?>
  </div><!--/v3-wait-meme-->
<?php endif; ?>
  <!--v3-wait:details-->
  <!--v3-wait:links-->
</section>
