<?php // The short About variant: the profile's own paragraphs, the π extras and its links. ?>
    <section class="about-section" data-about-section="intro">
<?php foreach ($aboutContent['shortParagraphs'] as $paragraph): ?>
      <p><?= $paragraph /* trusted markup: EDITORIAL or resources/about/, no runtime write path */ ?></p>
<?php endforeach; ?>
<?php if (!empty($layeredInterfaceEnabled) && ($aboutContent['layerHelp'] ?? null) !== null): ?>
      <p data-layer-help><?= $aboutContent['layerHelp'] /* trusted markup: EDITORIAL */ ?></p>
<?php endif; ?>
    </section>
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
<?= $partial('partials/about_social_links.php') ?>
