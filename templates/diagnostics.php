<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
  <meta name="robots" content="noindex">
  <title>Browser check</title>
  <link rel="stylesheet" href="/assets/site.css">
</head>
<body>
<div class="shell">
  <header class="site-header"><p class="eyebrow"><a href="/"><?= $e($siteName) ?></a></p></header>
  <main class="main">
    <section class="stack" id="diagnostics" data-theme-key="<?= $e($themeStorageKey) ?>">
      <h1>Browser check</h1>
      <article class="card">
        <table class="post-records-table diagnostics-checks">
          <tbody id="diagnostics-checks">
<?php foreach ($checks as $key => $value): ?>
            <tr><th scope="row"><?= $e($key) ?></th><td><?= $flagged($key, $value) ? '<strong>' . $e($value) . '</strong>' : $e($value) ?></td></tr>
<?php endforeach; ?>
          </tbody>
        </table>
        <p>Paste this with your report.</p>
        <textarea id="diagnostics-report" rows="<?= (int) $rows ?>" cols="60" readonly aria-label="Browser check report"><?= $e($report) ?></textarea>
        <script><?= $script ?></script>
      </article>
      <p class="meta">More checks: <a href="/offline/">Offline Reading</a></p>
    </section>
  </main>
</div>
</body>
</html>
