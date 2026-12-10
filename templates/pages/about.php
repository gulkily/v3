<section class="stack">
  <h1 class="visually-hidden"><?= $e($aboutContent['title']) ?></h1>
  <article class="card about-sections"<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
    <?= $partial('partials/dialog_pi.php', ['piId' => 'about']) ?>
<?php if ($aboutContent['short']): ?>
<?php // Trusted inline markup from ProfilePresentationContent::EDITORIAL or a resources/about/ file (repository only, no runtime write path); see the note below. ?>
    <section class="about-section" data-about-section="intro">
<?php foreach ($aboutContent['shortParagraphs'] as $paragraph): ?>
      <p><?= $paragraph ?></p>
<?php endforeach; ?>
<?php if (!empty($layeredInterfaceEnabled) && ($aboutContent['layerHelp'] ?? null) !== null): ?>
      <p data-layer-help><?= $aboutContent['layerHelp'] ?></p>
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
<?php if ($aboutContent['showHackableSection']): ?>
    <section class="about-section" data-about-section="hackable">
      <h2>Hackable by design</h2>
      <p>chouse is built to be changed. Its open code and legible data make it easy to build tools, experiments, and new ways of participating on top of the forum.</p>
      <p>Bring an idea, make a fork, or add a small feature: the site is a shared foundation, not a finished product.</p>
    </section>
<?php endif; ?>
<?php endif; ?>
<?php if (!empty($layerPublicInformationEnabled) && !empty($aboutContent['advancedLinks'])): ?>
    <section class="about-section layer-advanced" data-about-section="advanced">
      <h2>Explore the site</h2>
      <ul>
<?php foreach ($aboutContent['advancedLinks'] as $link): ?>
<?php if (($link['requires'] ?? '') === 'backup' && !$textBackupEnabled && !$imageBackupEnabled) continue; ?>
<?php if (($link['requires'] ?? '') === 'agent' && !$agentPageEnabled) continue; ?>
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
<?php
// graph/participation/portable paragraphs below are rendered without $e()
// because they carry trusted inline <a> markup (links to /users/,
// /activity/, /tools/backup/, /api/, /llms.txt). This is safe only
// because ProfilePresentationContent::EDITORIAL is a private PHP const
// with no runtime/user write path - never feed user input through these
// fields.
?>
    <section class="about-section" data-about-section="graph">
      <h2><?= $e($aboutContent['graphHeading']) ?></h2>
<?php foreach ($aboutContent['graphParagraphs'] as $paragraph): ?>
      <p><?= $paragraph ?></p>
<?php endforeach; ?>
    </section>
    <section class="about-section" data-about-section="participation">
      <h2><?= $e($aboutContent['participationHeading']) ?></h2>
<?php foreach ($aboutContent['participationParagraphs'] as $paragraph): ?>
      <p><?= $paragraph ?></p>
<?php endforeach; ?>
    </section>
    <section class="about-section" data-about-section="portable">
      <h2><?= $e($aboutContent['portableHeading']) ?></h2>
<?php foreach ($aboutContent['portableParagraphs'] as $paragraph): ?>
      <p><?= $paragraph ?></p>
<?php endforeach; ?>
    </section>
<?php endif; ?>
  </article>
</section>
