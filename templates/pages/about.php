<section class="stack">
  <h1 class="visually-hidden"><?= $e($aboutContent['title']) ?></h1>
  <article class="card about-sections"<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
    <?= $partial('partials/dialog_pi.php', ['piId' => 'about']) ?>
<?= $partial('partials/about_' . $aboutContent['variant'] . '.php') ?>
  </article>
</section>
