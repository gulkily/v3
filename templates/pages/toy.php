<?php
/**
 * One toy, in the only frame that runs toys. `allow-scripts` alone keeps it on an origin of its own:
 * no site storage, cookies, parent page or worker. Never add allow-same-origin (ToysPageTest pins this).
 * toys.js fetches the document and puts it in; the frame can't fetch it itself offline.
 *
 * @var string $name
 * @var string $document
 * @var string $siteIcon the site's icon as a data: address, so it is there offline too
 */
?>
<section class="toy-stage">
  <h1 class="visually-hidden"><?= $e($name) ?></h1>
  <article class="card toy-page" data-toy-page data-toy-document="<?= $e($document) ?>">
    <a class="toy-back" href="/toys/" aria-label="Back"><span aria-hidden="true">&#8249;</span><img src="<?= $e($siteIcon) ?>" alt="" width="28" height="28"></a>
    <noscript><p>Needs JavaScript.</p></noscript>
    <iframe class="toy-frame" title="<?= $e($name) ?>" sandbox="allow-scripts" referrerpolicy="no-referrer" data-toy-frame></iframe>
    <div class="toy-problem" data-toy-problem hidden>
      <p role="status" data-toy-message></p>
      <p><button type="button" data-toy-retry>Try again</button></p>
    </div>
  </article>
</section>
