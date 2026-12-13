<?php

declare(strict_types=1);

// Seeds an isolated instance with many threads for tests/browser/forte_device_list.mjs
// (forte_device_list): qdb.us-sized boards without a write per thread. Served by
// image_browser_router.php, which reads flags.json.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';
$root = $argv[1];
$threads = (int) ($argv[2] ?? 15000);
file_put_contents($root . '/unused.php', '<?php return [];');
file_put_contents($root . '/flags.json', json_encode(['members' => false]));
foreach (['public', 'templates', 'docs', 'prompts'] as $name) { symlink(dirname(__DIR__, 2) . '/' . $name, $root . '/' . $name); }
mkdir($root . '/sessions', 0700);
\ForumRewrite\Support\LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__, 2), $root . '/repository');
$words = explode(' ', 'lol brb irc quote channel op kick ban server nick away topic modem ping pong reboot kernel linux windows dude seriously wait what okay fine coffee pizza boss');
mt_srand(7);
for ($n = 1; $n <= $threads; $n++) {
    $subject = sprintf('Quote %05d', $n);
    while (strlen($subject) < 60) {
        $subject .= ' ' . $words[mt_rand(0, count($words) - 1)];
    }
    $tags = 'general' . ($n % 7 === 0 ? ' irc' : '') . ($n % 50 === 0 ? ' best' : '');
    file_put_contents($root . '/repository/records/posts/' . sprintf('quote-%05d', $n) . '.txt', sprintf(
        "Post-ID: quote-%05d\nCreated-At: %s\nBoard-Tags: %s\nSubject: %s\n\nQuote body %d.\n",
        $n, gmdate('Y-m-d\TH:i:s\Z', 1700000000 + $n * 3600), $tags, $subject, $n,
    ));
}
$repo = new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repository');
(new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', $repo))->rebuild();
echo json_encode(['threads' => $threads], JSON_THROW_ON_ERROR);
