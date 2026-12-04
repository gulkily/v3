<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\Audio\AudioInspector;
use ForumRewrite\Audio\AudioReference;
use ForumRewrite\Audio\AudioStore;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Http\AudioController;
use ForumRewrite\ReadModel\ReadModelBuilder;

require __DIR__ . '/../autoload.php';

/** Audio attachments, Stage 3: serving by hash, byte ranges for iPhone Safari, and downloads. */
final class AudioServingTest
{
    public function testRangeHeaderParsing(): void
    {
        assertSame(null, AudioController::range('', 100));
        assertSame([0, 99], AudioController::range('bytes=0-', 100));
        assertSame([0, 1], AudioController::range('bytes=0-1', 100)); // Safari's first probe
        assertSame([90, 99], AudioController::range('bytes=-10', 100));
        assertSame([50, 99], AudioController::range('bytes=50-500', 100));
        assertSame(false, AudioController::range('bytes=100-', 100));
        assertSame(false, AudioController::range('bytes=60-50', 100));
        assertSame(false, AudioController::range('bytes=-0', 100));
        assertSame(null, AudioController::range('bytes=0-1,5-6', 100)); // several ranges: whole file
        assertSame(null, AudioController::range('items=0-1', 100));
    }

    public function testDownloadNamesStayPlain(): void
    {
        assertSame('Friday verse.m4a', AudioController::downloadName('Friday verse', 'm4a'));
        assertSame('beat.mp3', AudioController::downloadName('beat.mp3', 'mp3'));
        assertSame('audio.mp3', AudioController::downloadName('../"', 'mp3'));
        assertSame(str_repeat('d', 64) . '.m4a', AudioController::downloadName('', 'm4a', str_repeat('d', 64)), 'no title: named by its hash, like images');
        assertSame('evilname.m4a', AudioController::downloadName("evil\"\r\nname", 'm4a'));
    }

    public function testServesWholeFileRangesAndRefusesWhenOffOrMissing(): void
    {
        $root = sys_get_temp_dir() . '/audio-serving-' . bin2hex(random_bytes(6));
        $repo = $root . '/repo';
        $db = $root . '/read.sqlite3';
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($repo));
        $fixture = __DIR__ . '/fixtures/audio/voice.m4a';
        $old = getenv('FORUM_AUDIO_CONTENT_ENABLED');
        try {
            (new ReadModelBuilder($repo, $db, new CanonicalRecordRepository($repo)))->rebuild();
            $ref = AudioInspector::inspect($fixture);
            (new AudioStore($repo))->put($fixture, $ref);
            $url = '/audio/' . AudioReference::filename($ref);
            $get = static function (string $path, string $range = '') use ($repo, $db): string {
                $_SERVER['HTTP_RANGE'] = $range;
                ob_start();
                (new Application(dirname(__DIR__), $repo, $db))->handle('GET', $path);
                unset($_SERVER['HTTP_RANGE']);
                return (string) ob_get_clean();
            };

            putenv('FORUM_AUDIO_CONTENT_ENABLED=true');
            $bytes = (string) file_get_contents($fixture);
            assertSame($bytes, $get($url));
            assertSame(substr($bytes, 0, 2), $get($url, 'bytes=0-1'));
            assertSame(substr($bytes, 100, 50), $get($url, 'bytes=100-149'));
            assertSame(substr($bytes, -10), $get($url, 'bytes=-10'));
            assertStringContains('Range not satisfiable', $get($url, 'bytes=999999-'));
            assertSame($bytes, $get($url . '?download=1&name=Voice%20memo'));
            assertStringContains('Audio unavailable', $get('/audio/' . str_repeat('b', 64) . '.m4a'));
            assertStringContains('Audio unavailable', $get('/audio/notahash.mp3'));
            // The extension must match the bytes.
            assertStringContains('Audio unavailable', $get('/audio/' . $ref['sha256'] . '.mp3'));

            putenv('FORUM_AUDIO_CONTENT_ENABLED=false');
            assertStringContains('Audio unavailable', $get($url));
        } finally {
            putenv($old === false ? 'FORUM_AUDIO_CONTENT_ENABLED' : 'FORUM_AUDIO_CONTENT_ENABLED=' . $old);
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
