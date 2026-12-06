<?php

declare(strict_types=1);

// Seeds a mitrapclub instance with one thread and one reply for tests/browser/layer_switch.mjs.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';

$root = $argv[1];
foreach (['public', 'templates', 'prompts'] as $name) {
    symlink(dirname(__DIR__, 2) . '/' . $name, $root . '/' . $name);
}
mkdir($root . '/docs', 0700);
copy(dirname(__DIR__, 2) . '/docs/contribute_with_an_agent.md', $root . '/docs/contribute_with_an_agent.md');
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
file_put_contents($root . '/repository/records/posts/event-layer-01.txt', "Post-ID: event-layer-01\nCreated-At: {$at}\nBoard-Tags: general\nSubject: Club cypher\nEvent-Date: " . gmdate('Y-m-d') . "\n\nSee you there.\n");
exec('cd ' . escapeshellarg($root . '/repository') . ' && git add -A && git -c user.name=t -c user.email=t@example.invalid commit -qm seed 2>&1');
(new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repository')))->rebuild();
// Seed derived public profiles, using the same approved-directory contract as UsersDirectorySortTest.
$pdo = new PDO('sqlite:' . $root . '/read.sqlite3');
$insert = $pdo->prepare('INSERT INTO profiles (identity_id, profile_slug, username, username_token, fallback_label, signer_fingerprint, bootstrap_post_id, bootstrap_thread_id, public_key, is_approved) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
foreach (['one', 'two', 'pending'] as $name) {
    $slug = 'openpgp-' . str_repeat($name === 'one' ? 'a' : ($name === 'two' ? 'b' : 'c'), 40);
    $insert->execute(['openpgp:' . $name, $slug, 'Club member', 'club-member', 'Club member', str_repeat('A', 40), 'identity-' . $name, 'identity-' . $name, '', $name === 'pending' ? 0 : 1]);
}
// Calendar selection requires an approved, counted author; model that derived fixture state.
$pdo->prepare('UPDATE posts SET author_identity_id = ?, attribution_counted = 1 WHERE post_id = ?')->execute(['openpgp:one', 'event-layer-01']);
echo json_encode(['thread' => 'thread-layer-01', 'reply' => 'reply-layer-01']), "\n";
