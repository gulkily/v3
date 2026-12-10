<?php

declare(strict_types=1);

namespace ForumRewrite\Scoring;

/**
 * Where each derived-tag rubric takes its scores from: the LLM (`llm`) or the local model (`local`).
 * Kept in its own private `Key: value` file so the rubric selection and its revision never change with it.
 * A missing file or line means `llm`, so instances that never saved a source keep their behaviour.
 */
final class FastmodRubricSources
{
    public const LLM = 'llm';
    public const LOCAL = 'local';
    /** Rubrics that have a local model. */
    public const LOCAL_RUBRICS = ['meta'];

    public function __construct(private readonly string $projectRoot) {}

    public function path(): string
    {
        return $this->projectRoot . '/state/private/fastmod_rubric_sources.txt';
    }

    /** @return array<string,string> rubric => source, for every rubric that has a local model */
    public function sources(): array
    {
        $sources = array_fill_keys(self::LOCAL_RUBRICS, self::LLM);
        if (!is_file($this->path())) return $sources;
        $text = @file_get_contents($this->path());
        if ($text === false) throw new \RuntimeException('Cannot read Fastmod rubric sources.');
        return array_merge($sources, self::parse($text));
    }

    public function source(string $rubric): string
    {
        return $this->sources()[$rubric] ?? self::LLM;
    }

    /** @return array<string,string> */
    public static function parse(string $text): array
    {
        $sources = [];
        foreach (preg_split('/\R/', $text) ?: [] as $number => $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if ($line === '') continue;
            if (!preg_match('/^([A-Za-z0-9_]+)\s*:\s*(\S+)$/', $line, $match)) {
                throw new \RuntimeException(sprintf('Fastmod rubric sources line %d should look like "Meta: local".', $number + 1));
            }
            $sources[strtolower($match[1])] = self::validSource(strtolower($match[1]), strtolower($match[2]));
        }
        return $sources;
    }

    /**
     * @param array<string,mixed> $sources rubric => source; rubrics without a local model are rejected
     * @return array<string,string> the full saved map
     */
    public function save(array $sources): array
    {
        $merged = array_merge($this->sources(), self::normalize($sources));
        $text = '';
        foreach ($merged as $rubric => $source) $text .= ucfirst($rubric) . ': ' . $source . "\n";
        $directory = dirname($this->path());
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Cannot create private Fastmod settings directory.');
        }
        $temporary = tempnam($directory, '.fastmod-sources-');
        if ($temporary === false) throw new \RuntimeException('Cannot save Fastmod rubric sources.');
        try {
            chmod($temporary, 0600);
            if (file_put_contents($temporary, $text) === false || !rename($temporary, $this->path())) {
                throw new \RuntimeException('Cannot save Fastmod rubric sources.');
            }
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
        return $merged;
    }

    /**
     * Checks a submitted rubric => source map without saving it.
     *
     * @return array<string,string>
     */
    public static function normalize(mixed $sources): array
    {
        if (!is_array($sources)) throw new \RuntimeException('Fastmod rubric sources must map a rubric to a source.');
        $clean = [];
        foreach ($sources as $rubric => $source) {
            $clean[(string) $rubric] = self::validSource((string) $rubric, is_string($source) ? $source : '');
        }
        return $clean;
    }

    private static function validSource(string $rubric, string $source): string
    {
        if (!in_array($rubric, self::LOCAL_RUBRICS, true)) {
            throw new \RuntimeException('Only ' . implode(', ', self::LOCAL_RUBRICS) . ' can take scores from the local model.');
        }
        if ($source !== self::LLM && $source !== self::LOCAL) {
            throw new \RuntimeException('A Fastmod rubric source is "llm" or "local".');
        }
        return $source;
    }
}
