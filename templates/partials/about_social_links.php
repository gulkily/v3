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
