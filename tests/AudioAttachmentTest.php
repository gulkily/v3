<?php

declare(strict_types=1);

use ForumRewrite\Audio\AudioInspector;
use ForumRewrite\Audio\AudioReference;
use ForumRewrite\Audio\AudioStore;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

require __DIR__ . '/../autoload.php';

/** Audio attachments, Stage 1: reference, inspection, storage and the flag (docs/plans/audio_files). */
final class AudioAttachmentTest
{
    private const FIXTURES = __DIR__ . '/fixtures/audio/';

    public function testReferenceLineRoundTripsAndRejectsBadValues(): void
    {
        $reference = ['sha256' => str_repeat('a', 64), 'type' => 'm4a', 'bytes' => 7261, 'milliseconds' => 2000, 'title' => 'Friday verse'];
        $line = AudioReference::line($reference);
        assertSame('Audio-v1: ' . str_repeat('a', 64) . ' m4a 7261 2000 Friday%20verse', $line);
        assertSame($reference, AudioReference::fromBody("Hear this\n" . $line . "\nmore"));
        assertSame("Hear this\nmore", AudioReference::withoutReference("Hear this\n" . $line . "\nmore"));
        assertSame(null, AudioReference::fromBody('no audio here'));
        assertSame('audio/mp4', AudioReference::contentType('m4a'));
        assertSame('audio/mpeg', AudioReference::contentType('mp3'));

        foreach ([
            ['type' => 'wav'],
            ['bytes' => AudioReference::MAX_BYTES + 1],
            ['milliseconds' => 420_001],
            ['milliseconds' => 0],
            ['title' => "line\nbreak"],
        ] as $bad) {
            $refused = false;
            try { AudioReference::validate($bad + $reference); } catch (RuntimeException) { $refused = true; }
            assertTrue($refused, 'refuses ' . json_encode($bad));
        }
        $sevenMinutes = array_replace($reference, ['bytes' => 18 * 1024 * 1024, 'milliseconds' => 420_000]);
        assertSame($sevenMinutes, AudioReference::fromBody(AudioReference::line($sevenMinutes)));
        foreach (["$line\n$line", 'Audio-v1: nonsense'] as $body) {
            $refused = false;
            try { AudioReference::fromBody($body); } catch (RuntimeException) { $refused = true; }
            assertTrue($refused, 'refuses body ' . $body);
        }
    }

    public function testUploadLimitFollowsTheSiteProfile(): void
    {
        $previous = getenv('FORUM_SITE_ID');
        try {
            foreach (['mitrapclub' => [420_000, 18], 'zenmemes' => [180_000, 8]] as $site => [$limit, $mebibytes]) {
                putenv('FORUM_SITE_ID=' . $site);
                AudioReference::assertUploadDuration($limit, 'm4a');
                $mp3Limit = $limit + ($site === 'mitrapclub' ? 75 : 0);
                AudioReference::assertUploadDuration($mp3Limit, 'mp3');
                foreach (['m4a' => $limit, 'mp3' => $mp3Limit] as $type => $maxDuration) {
                    $message = null;
                    try {
                        AudioReference::assertUploadDuration($maxDuration + 1, $type);
                    } catch (RuntimeException $exception) {
                        $message = $exception->getMessage();
                    }
                    assertSame(AudioReference::uploadRefusal(), $message, $site . ' ' . $type);
                }

                $bytes = $mebibytes * 1024 * 1024;
                AudioReference::assertUploadSize($bytes);
                $message = null;
                try {
                    AudioReference::assertUploadSize($bytes + 1);
                } catch (RuntimeException $exception) {
                    $message = $exception->getMessage();
                }
                assertSame(AudioReference::uploadRefusal(), $message, $site);
            }
        } finally {
            putenv($previous === false ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $previous);
        }
    }

    public function testInspectorReadsTypeAndLengthFromTheBytes(): void
    {
        foreach (['cbr.mp3' => 'mp3', 'vbr.mp3' => 'mp3', 'voice.m4a' => 'm4a'] as $file => $type) {
            $r = AudioInspector::inspect(self::FIXTURES . $file, 'x');
            assertSame($type, $r['type'], $file);
            assertTrue($r['milliseconds'] >= 1900 && $r['milliseconds'] <= 2200, $file . ' is about two seconds, got ' . $r['milliseconds']);
            assertSame(filesize(self::FIXTURES . $file), $r['bytes'], $file);
            assertSame(hash_file('sha256', self::FIXTURES . $file), $r['sha256'], $file);
        }

        // A renamed M4A is still an M4A: the name never decides.
        $root = $this->tempDir();
        try {
            copy(self::FIXTURES . 'voice.m4a', $root . '/song.mp3');
            assertSame('m4a', AudioInspector::inspect($root . '/song.mp3')['type']);
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testInspectorRefusesOtherFormatsAndLongOrLargeFiles(): void
    {
        $root = $this->tempDir();
        try {
            // A seven-minute-and-a-bit MP3 made of silent MPEG-2.5 frames (8 kbps, 8 kHz: 72 ms each).
            $frame = "\xff\xe3\x18\xc4" . str_repeat("\x00", 68);
            file_put_contents($root . '/long.mp3', str_repeat($frame, 5840));
            file_put_contents($root . '/short.mp3', str_repeat($frame, 5833));
            assertTrue(AudioInspector::inspect($root . '/short.mp3')['milliseconds'] === 419_976, 'just under seven minutes is accepted');

            // An M4A whose movie header says eight minutes.
            $m4a = (string) file_get_contents(self::FIXTURES . 'voice.m4a');
            $at = strpos($m4a, 'mvhd');
            $timescale = unpack('N', substr($m4a, $at + 4 + 12, 4))[1];
            file_put_contents($root . '/long.m4a', substr_replace($m4a, pack('N', $timescale * 480), $at + 4 + 16, 4));

            file_put_contents($root . '/big.mp3', str_repeat($frame, intdiv(AudioReference::MAX_BYTES, 72) + 1));
            file_put_contents($root . '/text.mp3', str_repeat("not audio\n", 100));

            foreach ([self::FIXTURES . 'tone.wav', self::FIXTURES . 'video.mp4', self::FIXTURES . 'alac.m4a', $root . '/long.mp3', $root . '/long.m4a', $root . '/big.mp3', $root . '/text.mp3'] as $path) {
                $message = null;
                try { AudioInspector::inspect($path); } catch (RuntimeException $e) { $message = $e->getMessage(); }
                assertSame(AudioReference::uploadRefusal(), $message, basename($path));
            }
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testStoreKeepsSignedBytesAndRespectsItsCap(): void
    {
        $root = $this->tempDir();
        try {
            $store = new AudioStore($root . '/repo', $root . '/audio');
            $reference = AudioInspector::inspect(self::FIXTURES . 'voice.m4a', 'Voice memo');
            $store->put(self::FIXTURES . 'voice.m4a', $reference);
            $path = $store->resolve($reference);
            assertSame(hash_file('sha256', self::FIXTURES . 'voice.m4a'), hash_file('sha256', $path));
            assertSame(0600, fileperms($path) & 0777);
            assertTrue($store->isPresent($reference));
            assertSame([AudioReference::filename($reference) => $reference['bytes']], $store->listing());

            // Bytes that don't match the signed reference are refused.
            $refused = false;
            try { $store->put(self::FIXTURES . 'cbr.mp3', $reference); } catch (RuntimeException) { $refused = true; }
            assertTrue($refused, 'mismatched bytes refused');

            assertTrue($store->remove($reference));
            assertTrue(!$store->isPresent($reference));
            assertSame([], $store->listing());

            // Not inside the repository or the web folder.
            $refused = false;
            try { new AudioStore($root . '/repo', $root . '/repo/audio'); } catch (RuntimeException) { $refused = true; }
            assertTrue($refused, 'store inside the repository refused');
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testFlagIsOffByDefaultInAuthoring(): void
    {
        $definition = (new FeatureFlagRegistry())->get(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED);
        assertSame(false, $definition->defaultValue);
        assertSame('AUTHORING', $definition->group);
        assertTrue($definition->siteMutable);
        assertSame(false, (new FeatureFlagEvaluator())->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED));
    }

    public function testPostRendersThePlayerOnlyWhileAudioIsOn(): void
    {
        $reference = ['sha256' => str_repeat('c', 64), 'type' => 'mp3', 'bytes' => 8482, 'milliseconds' => 125_400, 'title' => 'Friday verse'];
        $body = "New one\n" . AudioReference::line($reference) . "\nthoughts?";
        $saved = \ForumRewrite\View\MediaEmbedRenderer::$audioEnabled;
        try {
            \ForumRewrite\View\MediaEmbedRenderer::$audioEnabled = true;
            $html = (new \ForumRewrite\View\MediaEmbedRenderer())->render($body, true);
            assertStringContains('<audio class="post-audio__native" controls preload="none" src="/audio/' . str_repeat('c', 64) . '.mp3"></audio>', $html);
            assertStringContains('aria-label="Play Friday verse"', $html);
            assertStringContains('max="125400"', $html);
            assertStringContains('<span data-role="elapsed">0:00</span> / 2:05', $html);
            assertStringContains('href="/audio/' . str_repeat('c', 64) . '.mp3?download=1&amp;name=Friday%20verse" download>Download</a>', $html);
            assertStringContains('New one', $html);
            assertStringContains('thoughts?', $html);
            assertStringNotContains('Audio-v1:', $html);

            \ForumRewrite\View\MediaEmbedRenderer::$audioEnabled = false;
            $off = (new \ForumRewrite\View\MediaEmbedRenderer())->render($body, true);
            assertStringContains('Audio unavailable', $off);
            assertStringNotContains('<audio', $off);
        } finally {
            \ForumRewrite\View\MediaEmbedRenderer::$audioEnabled = $saved;
        }

        // A post that is only a recording is titled by it.
        assertSame('Friday verse', \ForumRewrite\Support\ThreadTitle::displayTitle('', AudioReference::line($reference), 'thread-1'));
    }

    private function tempDir(): string
    {
        $root = sys_get_temp_dir() . '/audio-test-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);

        return $root;
    }
}
