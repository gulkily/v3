<?php

declare(strict_types=1);

// Seeds a mitrapclub instance with nine playable #music tracks, listed in queue order (newest
// shared first: YouTube, Spotify, SoundCloud, then YouTube), one text-only #music post that
// must not get a slide, and a stored poster for each YouTube video.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';

$root = $argv[1];
foreach (['public', 'templates', 'docs', 'prompts'] as $name) {
    symlink(dirname(__DIR__, 2) . '/' . $name, $root . '/' . $name);
}
file_put_contents($root . '/unused.php', '<?php return [];');
mkdir($root . '/sessions', 0700);
\ForumRewrite\Support\LocalRepositoryBootstrap::initializeLocalRepository(dirname(__DIR__, 2), $root . '/repository');
$tracks = [
    ['Lil Wayne - Diamonds Dancing (No Ceilings 2)', 'https://www.youtube.com/watch?v=XBXSJDrbDTw'],
    ["Deante' Hitchcock - I Done Changed A Lot", 'https://open.spotify.com/album/3LVR5at2HIWpbqFfV7Zzdj'],
    ['Forss - Flickermood', 'https://soundcloud.com/forss/flickermood'],
    ['Dark Time Sunshine - Take My Hand (feat. Swamburger & Aesop Rock)', 'https://www.youtube.com/watch?v=0_rnDXq9XOU'],
    ['Lupe Fiasco - Sailing Flavor', 'https://www.youtube.com/watch?v=mVslaF2r0Zk'],
    ['DC3 - SEEK', 'https://www.youtube.com/watch?v=GQLciY_ityU'],
    ['KOAD - dirty', 'https://www.youtube.com/watch?v=B7Gj3YodcWU'],
    ['Jay Electronica, Ronald Reagan - Real Magic', 'https://www.youtube.com/watch?v=CGeaFnDZPNY'],
    ["John Glacier - Don't Cover Me", 'https://www.youtube.com/watch?v=p5ozjrh4e2E'],
];
$ids = [];
foreach ($tracks as $n => [$subject, $url]) {
    $id = sprintf('thread-music-%02d', $n + 1);
    $ids[] = $id;
    $at = gmdate('Y-m-d\TH:i:s\Z', time() - 3600 - $n * 3600 * 12);
    file_put_contents($root . '/repository/records/posts/' . $id . '.txt', "Post-ID: {$id}\nCreated-At: {$at}\nBoard-Tags: music\nSubject: {$subject}\n\n{$url}\n");
}
file_put_contents($root . '/repository/records/posts/thread-music-text.txt', "Post-ID: thread-music-text\nCreated-At: " . gmdate('Y-m-d\TH:i:s\Z', time() - 60) . "\nBoard-Tags: music\nSubject: What are you listening to?\n\nTell us.\n");
exec('cd ' . escapeshellarg($root . '/repository') . ' && git add -A && git -c user.name=t -c user.email=t@example.invalid commit -qm tracks 2>&1');
$repository = new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repository');
(new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repository', $root . '/read.sqlite3', $repository))->rebuild();
$posters = dirname(\ForumRewrite\View\MediaEmbedPreviewDatabaseConfig::path($root)) . '/posters';
@mkdir($posters, 0777, true);
foreach ($tracks as [$subject, $url]) {
    if (preg_match('/[?&]v=([\w-]{11})/', $url, $m) !== 1) continue;
    $image = imagecreatetruecolor(480, 360);
    imagefill($image, 0, 0, imagecolorallocate($image, 43, 47, 214));
    imagejpeg($image, $posters . '/' . $m[1] . '.jpg', 80);
}
$sites = \ForumRewrite\SiteProfileRegistry::all();
echo json_encode(['ids' => $ids, 'textOnly' => 'thread-music-text', 'themes' => $sites['mitrapclub']['permittedThemes']], JSON_THROW_ON_ERROR);
