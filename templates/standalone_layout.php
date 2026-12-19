<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
  <meta name="color-scheme" content="light dark">
  <title><?= $e($title) ?></title>
  <meta name="apple-mobile-web-app-title" content="<?= $e($appName) ?>">
  <link rel="icon" href="<?= $e($faviconPath) ?>" sizes="32x32">
<?php if (($touchIconPath ?? null) !== null): ?>
  <link rel="apple-touch-icon" href="<?= $e($touchIconPath) ?>">
<?php endif; ?>
  <link rel="alternate" type="text/plain" href="/llms.txt" title="Agent guide">
<?php if (($feedPath ?? null) !== null): ?>
  <link rel="alternate" type="application/atom+xml" href="<?= $e($feedPath) ?>" title="<?= $e($title) ?>">
<?php endif; ?>
  <script>
    (function () {
      var modes = <?= json_encode($themeModes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR) ?>;
      var theme = null;
      try {
        theme = localStorage.getItem(<?= json_encode($themeStorageKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>);
      } catch (error) {}
      if (!Object.prototype.hasOwnProperty.call(modes, theme)) {
        theme = <?= json_encode($defaultTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
      }
      var scheme = Object.prototype.hasOwnProperty.call(modes, theme)
        ? modes[theme]
        : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      document.documentElement.setAttribute('data-forte-scheme', scheme === 'dark' ? 'dark' : 'light');
    })();
  </script>
  <script>
    // Phone text zoom chosen with the Forte toolbar's Smaller/Larger buttons (forte.css).
    (function () {
      var zoom = NaN;
      try { zoom = parseFloat(localStorage.getItem('forte-zoom')); } catch (error) {}
      if (zoom >= 0.6 && zoom <= 2.5) {
        document.documentElement.style.setProperty('--forte-zoom', String(zoom));
      }
    })();
  </script>
  <script>
    window.__forumAssetPaths = <?= json_encode($browserRuntimeAssetPaths, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?>;
  </script>
  <link rel="stylesheet" href="<?= $e($siteCssPath) ?>">
<?php foreach ($additionalCssPaths as $additionalCssPath): ?>
  <link rel="stylesheet" href="<?= $e($additionalCssPath) ?>">
<?php endforeach; ?>
<?php foreach ($scriptPaths as $scriptPath): ?>
  <script src="<?= $e($scriptPath) ?>" defer></script>
<?php endforeach; ?>
</head>
<body data-backup-state="<?= ($textBackupEnabled ?? true) ? '1' : '0' ?><?= ($imageBackupEnabled ?? true) ? '1' : '0' ?>" data-image-content-state="<?= ($imageContentEnabled ?? false) ? '1' : '0' ?>" data-audio-content-state="<?= ($audioContentEnabled ?? false) ? '1' : '0' ?>" data-compose-choose-name-state="<?= ($composeChooseNameEnabled ?? true) ? '1' : '0' ?>" class="<?= $e($bodyClass) ?>">
<?= $content ?>
</body>
</html>
