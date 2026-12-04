<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Audio\AudioInspector;
use ForumRewrite\Audio\AudioReference;
use ForumRewrite\Audio\AudioStore;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use RuntimeException;

/**
 * Serves an attached audio file by its hash: GET /audio/<sha256>.<mp3|m4a>.
 * Dispatched only after the application's instance access gate.
 *
 * Answers byte ranges, because iPhone Safari will not play or seek audio without them.
 * `?download=1` sends it as a download, named by `?name=` when given.
 * Kept by the browser for a year like images: the name is the hash of the bytes.
 */
final class AudioController
{
    public const PATH_PREFIX = '/audio/';

    public function __construct(private readonly RouteServices $services, private readonly string $repositoryRoot, private readonly FeatureFlagEvaluator $flags) {}

    /** @param array<string, mixed> $query */
    public function serve(string $method, string $name, array $query): void
    {
        $headers = ['Cache-Control: private, no-store', 'X-Content-Type-Options: nosniff'];
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            $this->services->sendText("Method not allowed\n", 405, $headers);
            return;
        }
        if (!$this->flags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED) || preg_match('/^([a-f0-9]{64})\.(mp3|m4a)$/D', $name, $m) !== 1) {
            $this->services->sendText("Audio unavailable\n", 404, $headers);
            return;
        }
        try {
            $store = new AudioStore($this->repositoryRoot);
            $ref = AudioInspector::inspect($store->root . '/' . $name);
            if ($ref['sha256'] !== $m[1] || $ref['type'] !== $m[2]) {
                throw new RuntimeException('Audio checksum mismatch.');
            }
            $path = $store->root . '/' . $name;
        } catch (RuntimeException) {
            $this->services->sendText("Audio unavailable\n", 404, $headers);
            return;
        }

        $size = $ref['bytes'];
        $range = self::range((string) ($_SERVER['HTTP_RANGE'] ?? ''), $size);
        if ($range === false) {
            $this->services->sendText("Range not satisfiable\n", 416, array_merge($headers, ['Content-Range: bytes */' . $size]));
            return;
        }
        [$start, $end] = $range ?? [0, $size - 1];
        $download = ($query['download'] ?? '') === '1';
        if (!headers_sent()) {
            http_response_code($range === null ? 200 : 206);
            header(ImageController::KEEP);
            header($headers[1]);
            header('Accept-Ranges: bytes');
            header('Content-Type: ' . AudioReference::contentType($ref['type']));
            header('Content-Length: ' . ($end - $start + 1));
            if ($range !== null) {
                header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
            }
            header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . self::downloadName((string) ($query['name'] ?? ''), $ref['type'], $ref['sha256']) . '"');
        }
        if ($method === 'GET') {
            $handle = fopen($path, 'rb');
            if ($handle === false) { return; }
            fseek($handle, $start);
            echo fread($handle, $end - $start + 1);
            fclose($handle);
        }
    }

    /**
     * One byte range from a Range header: null when there is none (or several, answered whole),
     * false when it can't be satisfied, else [start, end] inclusive.
     *
     * @return array{0:int, 1:int}|false|null
     */
    public static function range(string $header, int $size): array|false|null
    {
        if ($header === '' || preg_match('/^bytes=(\d*)-(\d*)$/D', trim($header), $m) !== 1) {
            return null;
        }
        if ($m[1] === '' && $m[2] === '') {
            return null;
        }
        if ($m[1] === '') {
            $length = (int) $m[2];
            return $length < 1 ? false : [max(0, $size - $length), $size - 1];
        }
        $start = (int) $m[1];
        $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);

        return $start >= $size || $start > $end ? false : [$start, $end];
    }

    /**
     * A plain, safe download name: the given name's letters, digits, spaces, dots, dashes and
     * underscores; without one, the stored name (hash and type), as images are named.
     */
    public static function downloadName(string $name, string $type, string $sha256 = ''): string
    {
        $clean = trim((string) preg_replace('/[^A-Za-z0-9 ._-]+/', '', $name), ' .');
        $clean = substr($clean === '' ? ($sha256 !== '' ? $sha256 : 'audio') : $clean, 0, 80);

        return str_ends_with(strtolower($clean), '.' . $type) ? $clean : $clean . '.' . $type;
    }
}
