<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
  <meta name="robots" content="noindex">
  <title>Browser check</title>
</head>
<body id="diagnostics" data-theme-key="<?= $e($themeStorageKey) ?>">
<p><a href="/"><?= $e($siteName) ?></a></p>
<h1>Browser check</h1>
<?php /* The one style: an unbroken version would widen a phone's page, and the viewport check with it. */ ?>
<table style="overflow-wrap: anywhere">
<tbody id="diagnostics-checks">
<?php foreach ($checks as $key => $value): ?>
<tr><td nowrap><?= $e($key) ?></td><td><?= $flagged($key, $value) ? '<strong>' . $e($value) . '</strong>' : $e($value) ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
<?php /* In a form because Netscape 4 and older draw no fields outside one. */ ?>
<form name="check" action="/diagnostics/">
<textarea id="diagnostics-report" name="report" rows="<?= (int) $rows ?>" cols="40" readonly aria-label="Browser check report"><?= $e($report) ?></textarea>
</form>
<script><?= $basicScript ?></script>
<script><?= $script ?></script>
<p>More checks: <a href="/offline/">Offline Reading</a></p>
</body>
</html>
