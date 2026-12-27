<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $e($siteName) ?></title>
</head>
<body>
<h1>Welcome to <?= $e($siteName) ?></h1>
<ul id="welcome-checks">
<li>Connection works</li>
</ul>
<p id="welcome-links"><span id="welcome-full"><a href="/home/">Full site</a> &middot; </span><a href="/diagnostics/">Browser check</a> &middot; <a href="/llms.txt">For agents</a></p>
<script type="text/javascript"><?= $script ?></script>
</body>
</html>
