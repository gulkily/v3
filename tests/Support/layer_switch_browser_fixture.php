<?php

declare(strict_types=1);

// Seeds a mitrapclub instance with one thread and one reply for tests/browser/layer_switch.mjs.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';

$root = $argv[1];
foreach (['public', 'templates', 'docs', 'prompts'] as $name) {
    symlink(dirname(__DIR__, 2) . '/' . $name, $root . '/' . $name);
}
file_put_contents($root . '/unused.php', '<?php return [];');
mkdir($root . '/sessions', 0700);
\ForumRewrite\Support\LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__, 2), $root . '/repository');
$at = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
file_put_contents($root . '/repository/records/posts/thread-layer-01.txt', "Post-ID: thread-layer-01\nCreated-At: {$at}\nBoard-Tags: general\nSubject: Friday queue\n\nWhat are we playing?\n");
file_put_contents($root . '/repository/records/posts/reply-layer-01.txt', "Post-ID: reply-layer-01\nCreated-At: {$at}\nBoard-Tags: general\nThread-ID: thread-layer-01\nParent-ID: thread-layer-01\n\nSomething new.\n");
$image = imagecreatetruecolor(960, 480);
imagefill($image, 0, 0, imagecolorallocate($image, 180, 160, 210));
imagepng($image, $root . '/poster.png');
$poster = \ForumRewrite\Images\ImageStore::inspect($root . '/poster.png', 'Club poster');
(new \ForumRewrite\Images\ImageStore($root . '/repository'))->put($root . '/poster.png', $poster);
file_put_contents($root . '/repository/records/posts/gallery-layer-01.txt', "Post-ID: gallery-layer-01\nCreated-At: {$at}\nBoard-Tags: general\nSubject: Club poster\n\n" . \ForumRewrite\Images\ImageReference::line($poster) . "\n");
file_put_contents($root . '/repository/records/posts/music-layer-01.txt', "Post-ID: music-layer-01\nCreated-At: {$at}\nBoard-Tags: music\nSubject: Club track\n\nhttps://www.youtube.com/watch?v=GQLciY_ityU\n");
file_put_contents($root . '/repository/records/posts/event-layer-01.txt', "Post-ID: event-layer-01\nCreated-At: {$at}\nBoard-Tags: general\nSubject: Club cypher\n\nSee you there.\nevent: " . gmdate('Y-m-d') . "\n");
exec('cd ' . escapeshellarg($root . '/repository') . ' && git add -A && git -c user.name=t -c user.email=t@example.invalid commit -qm seed 2>&1');
(new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repository')))->rebuild();
echo json_encode(['thread' => 'thread-layer-01', 'reply' => 'reply-layer-01']), "\n";
