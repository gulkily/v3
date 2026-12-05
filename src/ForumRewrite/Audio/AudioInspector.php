<?php

declare(strict_types=1);

namespace ForumRewrite\Audio;

use RuntimeException;

/**
 * Reads an audio file's real type and length from its bytes, never from its name.
 *
 * MP3: MPEG Layer III frames, after an optional ID3v2 tag. Every frame is walked and its
 * samples summed, so constant and variable bitrate files are measured the same way.
 * M4A: an ISO media file whose movie header gives the length, with an AAC (`mp4a`)
 * sound track and no video track. Anything else is refused; a length that cannot be read
 * is refused rather than guessed.
 */
final class AudioInspector
{
    private const MPEG1_BITRATES = [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320];
    private const MPEG2_BITRATES = [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
    private const SAMPLE_RATES = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]];
    private const MIN_MP3_FRAMES = 4;

    /** @return array{sha256:string, type:string, bytes:int, milliseconds:int, title:string} */
    public static function inspect(string $path, string $title = ''): array
    {
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > AudioReference::MAX_BYTES) {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read audio upload.');
        }
        if (substr($bytes, 4, 4) === 'ftyp') {
            $type = 'm4a';
            $milliseconds = self::m4aMilliseconds($bytes);
        } else {
            $type = 'mp3';
            $milliseconds = self::mp3Milliseconds($bytes);
        }

        return AudioReference::validate([
            'sha256' => hash('sha256', $bytes),
            'type' => $type,
            'bytes' => $size,
            'milliseconds' => $milliseconds,
            'title' => $title,
        ]);
    }

    private static function mp3Milliseconds(string $bytes): int
    {
        $length = strlen($bytes);
        $offset = 0;
        if (substr($bytes, 0, 3) === 'ID3' && $length >= 10) {
            $tagSize = ((ord($bytes[6]) & 0x7f) << 21) | ((ord($bytes[7]) & 0x7f) << 14) | ((ord($bytes[8]) & 0x7f) << 7) | (ord($bytes[9]) & 0x7f);
            $offset = 10 + $tagSize + ((ord($bytes[5]) & 0x10) !== 0 ? 10 : 0);
        }
        $end = $length;
        if ($length >= 128 && substr($bytes, $length - 128, 3) === 'TAG') {
            $end -= 128;
        }

        $frames = 0;
        $samples = 0;
        $rate = 0;
        while ($offset + 4 <= $end) {
            $header = self::mp3Frame($bytes, $offset);
            if ($header === null) {
                break;
            }
            if ($rate === 0) {
                $rate = $header['rate'];
            } elseif ($header['rate'] !== $rate) {
                break;
            }
            $frames++;
            // A leading Xing/Info/VBRI frame carries the encoder's notes, not sound.
            $info = $frames === 1 && preg_match('/Xing|Info|VBRI/', substr($bytes, $offset + 4, min(40, $header['length'] - 4))) === 1;
            $samples += $info ? 0 : $header['samples'];
            $offset += $header['length'];
        }
        // Real MP3s are frames from the first to the last byte; allow a short tail (padding, a tag).
        if ($frames < self::MIN_MP3_FRAMES || $rate === 0 || $end - $offset > 4096) {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }

        return (int) round($samples * 1000 / $rate);
    }

    /** @return array{length:int, samples:int, rate:int}|null */
    private static function mp3Frame(string $bytes, int $offset): ?array
    {
        $b1 = ord($bytes[$offset]);
        $b2 = ord($bytes[$offset + 1]);
        $b3 = ord($bytes[$offset + 2]);
        if ($b1 !== 0xff || ($b2 & 0xe0) !== 0xe0) {
            return null;
        }
        $version = ($b2 >> 3) & 0x03; // 3 MPEG1, 2 MPEG2, 0 MPEG2.5, 1 reserved
        $layer = ($b2 >> 1) & 0x03;   // 1 = Layer III
        $bitrateIndex = ($b3 >> 4) & 0x0f;
        $rateIndex = ($b3 >> 2) & 0x03;
        if ($version === 1 || $layer !== 1 || $bitrateIndex === 0 || $bitrateIndex === 15 || $rateIndex === 3) {
            return null;
        }
        $mpeg1 = $version === 3;
        $bitrate = ($mpeg1 ? self::MPEG1_BITRATES : self::MPEG2_BITRATES)[$bitrateIndex] * 1000;
        $rate = self::SAMPLE_RATES[$version][$rateIndex];
        $padding = ($b3 >> 1) & 0x01;
        $length = intdiv(($mpeg1 ? 144 : 72) * $bitrate, $rate) + $padding;

        return $length < 4 ? null : ['length' => $length, 'samples' => $mpeg1 ? 1152 : 576, 'rate' => $rate];
    }

    private static function m4aMilliseconds(string $bytes): int
    {
        $boxes = self::boxes($bytes, 0, strlen($bytes));
        $ftyp = $boxes[0] ?? null;
        if ($ftyp === null || $ftyp['type'] !== 'ftyp') {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }
        $moov = self::first($boxes, 'moov');
        $mvhd = $moov === null ? null : self::first(self::boxes($bytes, $moov['start'], $moov['end']), 'mvhd');
        if ($mvhd === null) {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }
        $body = substr($bytes, $mvhd['start'], $mvhd['end'] - $mvhd['start']);
        if (ord($body[0] ?? "\xff") === 1 && strlen($body) >= 32) {
            $timescale = unpack('N', substr($body, 20, 4))[1];
            $duration = unpack('J', substr($body, 24, 8))[1];
        } elseif (ord($body[0] ?? "\xff") === 0 && strlen($body) >= 20) {
            $timescale = unpack('N', substr($body, 12, 4))[1];
            $duration = unpack('N', substr($body, 16, 4))[1];
        } else {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }
        if ($timescale < 1 || $duration < 1) {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }

        // One or more sound tracks coded as AAC, and no video: an audio file browsers can all play.
        $sound = false;
        foreach (self::boxes($bytes, $moov['start'], $moov['end']) as $trak) {
            if ($trak['type'] !== 'trak') {
                continue;
            }
            $handler = self::trackHandler($bytes, $trak);
            if ($handler === 'vide') {
                throw new RuntimeException(AudioReference::uploadRefusal());
            }
            if ($handler === 'soun') {
                if (!str_contains(substr($bytes, $trak['start'], $trak['end'] - $trak['start']), 'mp4a')) {
                    throw new RuntimeException(AudioReference::uploadRefusal());
                }
                $sound = true;
            }
        }
        if (!$sound) {
            throw new RuntimeException(AudioReference::uploadRefusal());
        }

        return (int) round($duration * 1000 / $timescale);
    }

    /** @param array{start:int, end:int} $trak */
    private static function trackHandler(string $bytes, array $trak): ?string
    {
        $mdia = self::first(self::boxes($bytes, $trak['start'], $trak['end']), 'mdia');
        $hdlr = $mdia === null ? null : self::first(self::boxes($bytes, $mdia['start'], $mdia['end']), 'hdlr');
        if ($hdlr === null || $hdlr['end'] - $hdlr['start'] < 12) {
            return null;
        }

        return substr($bytes, $hdlr['start'] + 8, 4);
    }

    /**
     * The boxes directly inside [$start, $end): type plus the byte range of each box's contents.
     *
     * @return list<array{type:string, start:int, end:int}>
     */
    private static function boxes(string $bytes, int $start, int $end): array
    {
        $boxes = [];
        $offset = $start;
        while ($offset + 8 <= $end && count($boxes) < 4096) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            $type = substr($bytes, $offset + 4, 4);
            $header = 8;
            if ($size === 1) {
                if ($offset + 16 > $end) {
                    break;
                }
                $size = unpack('J', substr($bytes, $offset + 8, 8))[1];
                $header = 16;
            } elseif ($size === 0) {
                $size = $end - $offset;
            }
            if ($size < $header || $offset + $size > $end) {
                throw new RuntimeException(AudioReference::uploadRefusal());
            }
            $boxes[] = ['type' => $type, 'start' => $offset + $header, 'end' => $offset + $size];
            $offset += $size;
        }

        return $boxes;
    }

    /**
     * @param list<array{type:string, start:int, end:int}> $boxes
     * @return array{type:string, start:int, end:int}|null
     */
    private static function first(array $boxes, string $type): ?array
    {
        foreach ($boxes as $box) {
            if ($box['type'] === $type) {
                return $box;
            }
        }

        return null;
    }
}
