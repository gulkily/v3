<?php
/**
 * The wait page, rendered through the real layout at the end of each read-model rebuild and saved
 * (see \ForumRewrite\Host\SavedWaitPage). The marked slots are filled in at request time, while the
 * read model is unavailable, so nothing here may depend on the state being shown.
 */
?>
<section class="stack wait-page" role="status" data-v3-wait-format="<?= \ForumRewrite\Host\SavedWaitPage::FORMAT ?>">
  <h1><!--v3-wait:heading--></h1>
  <p class="wait-page__message"><!--v3-wait:message--></p>
  <!--v3-wait:progress-->
  <!--v3-wait:details-->
  <!--v3-wait:links-->
</section>
