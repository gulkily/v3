<?php // The full About variant, section by section in page order. ?>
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
<?= $partial('partials/about_social_links.php') ?>
<?php foreach (['graph', 'participation', 'portable'] as $section): ?>
    <section class="about-section" data-about-section="<?= $section ?>">
      <h2><?= $e($aboutContent[$section . 'Heading']) ?></h2>
<?php foreach ($aboutContent[$section . 'Paragraphs'] as $paragraph): ?>
      <p><?= $paragraph /* trusted markup: EDITORIAL, no runtime write path */ ?></p>
<?php endforeach; ?>
    </section>
<?php endforeach; ?>
