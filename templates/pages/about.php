<section class="stack">
  <h1 class="visually-hidden"><?= $e($aboutContent['title']) ?></h1>
  <article class="card about-sections"<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
    <?= $partial('partials/dialog_pi.php', ['piId' => 'about']) ?>
<?php if ($aboutContent['short']): ?>
    <section class="about-section" data-about-section="intro">
<?php foreach ($aboutContent['shortParagraphs'] as $paragraph): ?>
      <p><?= $paragraph /* trusted markup: EDITORIAL or resources/about/, no runtime write path */ ?></p>
<?php endforeach; ?>
<?php if (!empty($layeredInterfaceEnabled) && ($aboutContent['layerHelp'] ?? null) !== null): ?>
      <p data-layer-help><?= $aboutContent['layerHelp'] /* trusted markup: EDITORIAL */ ?></p>
<?php endif; ?>
    </section>
<?php else: ?>
    <section class="about-section" data-about-section="intro">
<?php if ($aboutContent['description'] !== ''): ?>
      <p data-site-description><?= $e($aboutContent['description']) ?></p>
<?php endif; ?>
<?php if ($aboutContent['buildExample'] !== null): ?>
      <p data-build-example><?= $e($aboutContent['buildExample']['text']) ?> <a href="<?= $e($aboutContent['buildExample']['threadHref']) ?>">Read the thread</a> · <a href="<?= $e($aboutContent['buildExample']['changeHref']) ?>">See the change</a></p>
<?php endif; ?>
      <p><?= $e($aboutContent['introduction']) ?></p>
<?php if ($agentPageEnabled): ?>
      <p><a href="/agent/start/">Connect your agent</a></p>
<?php endif; ?>
<?php if ($siteGuestbookThreadId !== null): ?>
      <p><a href="/guestbook/">Sign the guestbook</a></p>
<?php endif; ?>
    </section>
    <section class="about-section" data-about-section="community">
      <h2><?= $e($aboutContent['communityHeading']) ?></h2>
<?php foreach ($aboutContent['communityParagraphs'] as $paragraph): ?>
      <p><?= $e($paragraph) ?></p>
<?php endforeach; ?>
    </section>
<?php if ($aboutContent['hackableParagraphs'] !== []): ?>
    <section class="about-section" data-about-section="hackable">
      <h2><?= $e($aboutContent['hackableHeading']) ?></h2>
<?php foreach ($aboutContent['hackableParagraphs'] as $paragraph): ?>
      <p><?= $e($paragraph) ?></p>
<?php endforeach; ?>
    </section>
<?php endif; ?>
<?php endif; ?>
<?php if (!empty($layerPublicInformationEnabled) && !empty($aboutContent['advancedLinks'])): ?>
    <section class="about-section layer-advanced" data-about-section="advanced">
      <h2>Explore the site</h2>
      <ul>
<?php foreach ($aboutContent['advancedLinks'] as $link): ?>
        <li><a href="<?= $e($link['href']) ?>"><?= $e($link['label']) ?></a></li>
<?php endforeach; ?>
      </ul>
    </section>
<?php endif; ?>
<?php if ($aboutContent['socialLinks'] !== []): ?>
    <section class="about-section" data-about-section="social-links">
      <h2>Find us</h2>
      <ul class="about-social-links">
<?php foreach ($aboutContent['socialLinks'] as $socialLink): ?>
        <li><a href="<?= $e($socialLink['url']) ?>"><?= $e($socialLink['label']) ?></a></li>
<?php endforeach; ?>
      </ul>
    </section>
<?php endif; ?>
<?php if (!$aboutContent['short']): ?>
    <section class="about-section" data-about-section="graph">
      <h2><?= $e($aboutContent['graphHeading']) ?></h2>
<?php foreach ($aboutContent['graphParagraphs'] as $paragraph): ?>
      <p><?= $paragraph /* trusted markup: EDITORIAL, no runtime write path */ ?></p>
<?php endforeach; ?>
    </section>
    <section class="about-section" data-about-section="participation">
      <h2><?= $e($aboutContent['participationHeading']) ?></h2>
<?php foreach ($aboutContent['participationParagraphs'] as $paragraph): ?>
      <p><?= $paragraph /* trusted markup: EDITORIAL, no runtime write path */ ?></p>
<?php endforeach; ?>
    </section>
    <section class="about-section" data-about-section="portable">
      <h2><?= $e($aboutContent['portableHeading']) ?></h2>
<?php foreach ($aboutContent['portableParagraphs'] as $paragraph): ?>
      <p><?= $paragraph /* trusted markup: EDITORIAL, no runtime write path */ ?></p>
<?php endforeach; ?>
    </section>
<?php endif; ?>
  </article>
</section>
