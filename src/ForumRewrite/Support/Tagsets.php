<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * Tags that a thread tag unlocks on the thread's replies (Pollyanna's tagsets, plus
 * exclusive groups). The shipped rules are `resources/tagsets.txt`; an operator's site
 * record (`records/instance/tagsets.txt` in the content repository) replaces them when it
 * passes check(). A missing or unreadable file, or a malformed block, unlocks nothing.
 *
 * Schema tagsets-v2 adds an optional `Labels: tag=word, ...` line per block (the word a
 * tag's button shows) and turns unknown keys into warnings, so a later key doesn't break it.
 */
final class Tagsets
{
    public const TARGET_REPLY = 'reply';
    public const TARGET_ROOT = 'root';
    public const SOURCE_DEFAULT = 'default';
    public const SOURCE_SITE = 'site';
    public const SITE_RECORD_PATH = 'records/instance/tagsets.txt';
    public const SCHEMA_V1 = 'tagsets-v1';
    public const SCHEMA_V2 = 'tagsets-v2';
    private const KEYS = ['schema', 'parent', 'target', 'unlocks', 'exclusive', 'labels'];

    private static ?string $repositoryRoot = null;
    /** @var array<string, array{key:string,state:array{tagsets:self,source:string,error:?string,text:string}}> */
    private static array $states = [];

    /** @param list<array{parent:string,targets:list<string>,unlocks:list<string>,exclusive:bool,labels:array<string,string>}> $sets */
    private function __construct(private readonly array $sets)
    {
    }

    /** The content repository whose site record forApplication() reads; set by Application and the write service. */
    public static function useRepository(?string $repositoryRoot): void
    {
        self::$repositoryRoot = $repositoryRoot;
    }

    /** Drop cached rules, after a write in the same second could leave the file time unchanged. */
    public static function forget(): void
    {
        self::$states = [];
    }

    /** The rules in force for the active repository, or the shipped file when none is set. */
    public static function forApplication(): self
    {
        return self::active()['tagsets'];
    }

    public static function forRepository(string $repositoryRoot): self
    {
        return self::stateFor($repositoryRoot)['tagsets'];
    }

    /**
     * Where the rules in force came from: the shipped default or the site record, plus the
     * text in force and, when a site record exists but fails check(), its first error.
     * @return array{tagsets:self,source:string,error:?string,text:string}
     */
    public static function active(): array
    {
        return self::stateFor(self::$repositoryRoot);
    }

    /** @return array{tagsets:self,source:string,error:?string,text:string} */
    public static function stateFor(?string $repositoryRoot): array
    {
        $shippedPath = self::shippedPath();
        $sitePath = $repositoryRoot === null ? null : rtrim($repositoryRoot, '/') . '/' . self::SITE_RECORD_PATH;
        clearstatcache(true, $shippedPath);
        if ($sitePath !== null) {
            clearstatcache(true, $sitePath);
        }
        $siteExists = $sitePath !== null && is_file($sitePath);
        $key = implode('|', [$shippedPath, (string) @filemtime($shippedPath), (string) @filesize($shippedPath),
            $siteExists ? $sitePath . '|' . @filemtime($sitePath) . '|' . @filesize($sitePath) : '-']);
        $cacheKey = $repositoryRoot ?? '';
        if ((self::$states[$cacheKey]['key'] ?? null) === $key) {
            return self::$states[$cacheKey]['state'];
        }
        $shippedText = self::readText($shippedPath);
        $state = ['tagsets' => self::parse($shippedText), 'source' => self::SOURCE_DEFAULT, 'error' => null, 'text' => $shippedText];
        if ($siteExists) {
            $siteText = self::readText((string) $sitePath);
            $errors = self::check($siteText);
            if ($errors === []) {
                $state = ['tagsets' => self::parse($siteText), 'source' => self::SOURCE_SITE, 'error' => null, 'text' => $siteText];
            } else {
                $state['error'] = $errors[0];
            }
        }
        self::$states[$cacheKey] = ['key' => $key, 'state' => $state];

        return $state;
    }

    public static function shippedPath(): string
    {
        return dirname(__DIR__, 3) . '/resources/tagsets.txt';
    }

    public static function fromFile(string $path): self
    {
        return self::parse(self::readText($path));
    }

    /**
     * Problems that stop a text from being saved as the site record, one per line, each
     * starting "Line N:". An empty list means the text is valid; empty text is valid and
     * unlocks nothing.
     * @return list<string>
     */
    public static function check(string $text): array
    {
        return self::inspect($text)['errors'];
    }

    /**
     * Lines a tagsets-v2 text has that this version doesn't understand and skips, each
     * starting "Line N:". They don't stop a save.
     * @return list<string>
     */
    public static function warnings(string $text): array
    {
        return self::inspect($text)['warnings'];
    }

    /** @return array{errors:list<string>,warnings:list<string>} */
    private static function inspect(string $text): array
    {
        $errors = [];
        $warnings = [];
        $v2 = self::schemaOf($text) === self::SCHEMA_V2;
        $groups = [];
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $block = null;
        $finish = static function (?array $block) use (&$errors, &$groups): void {
            if ($block === null) {
                return;
            }
            $at = 'Line ' . $block['line'] . ': ';
            if (!isset($block['fields']['parent'])) {
                if (array_diff(array_keys($block['fields']), ['schema']) !== []) {
                    $errors[] = $at . 'this block has no Parent.';
                }
                return;
            }
            if (($block['fields']['unlocks'] ?? '') === '') {
                $errors[] = $at . 'this block has no Unlocks.';
                return;
            }
            if (!$block['valid']) {
                return;
            }
            foreach ($block['labels'] as $tag => $labelLine) {
                if (!in_array($tag, $block['unlocks'], true)) {
                    $errors[] = 'Line ' . $labelLine . ': Labels names ' . $tag . ', which this block does not unlock.';
                }
            }
            $exclusive = strtolower($block['fields']['exclusive'] ?? 'no') === 'yes';
            foreach ($block['unlocks'] as $tag) {
                if (isset($groups[$tag]) && ($groups[$tag]['exclusive'] || $exclusive) && $groups[$tag]['parent'] !== $block['parent']) {
                    $errors[] = $at . 'tag ' . $tag . ' is also unlocked by #' . $groups[$tag]['parent']
                        . ' (line ' . $groups[$tag]['line'] . '); a state tag can belong to only one tagset.';
                    continue;
                }
                $groups[$tag] ??= ['parent' => $block['parent'], 'exclusive' => $exclusive, 'line' => $block['line']];
            }
        };
        foreach ($lines as $index => $raw) {
            $number = $index + 1;
            $line = trim($raw);
            if ($line === '') {
                $finish($block);
                $block = null;
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            $block ??= ['line' => $number, 'fields' => [], 'valid' => true, 'parent' => null, 'unlocks' => [], 'labels' => []];
            $pos = strpos($line, ':');
            if ($pos === false) {
                $errors[] = 'Line ' . $number . ': expected "Key: value".';
                $block['valid'] = false;
                continue;
            }
            $key = strtolower(trim(substr($line, 0, $pos)));
            $value = trim(substr($line, $pos + 1));
            if (!in_array($key, self::KEYS, true)) {
                if ($v2) {
                    $warnings[] = 'Line ' . $number . ': unknown key "' . trim(substr($line, 0, $pos)) . '" is skipped.';
                    continue;
                }
                $errors[] = 'Line ' . $number . ': unknown key "' . trim(substr($line, 0, $pos)) . '" (use Parent, Target, Unlocks or Exclusive).';
                $block['valid'] = false;
                continue;
            }
            if (isset($block['fields'][$key])) {
                $errors[] = 'Line ' . $number . ': ' . ucfirst($key) . ' appears twice in this block.';
                $block['valid'] = false;
                continue;
            }
            $block['fields'][$key] = $value;
            if ($key === 'schema' && !in_array($value, [self::SCHEMA_V1, self::SCHEMA_V2], true)) {
                $errors[] = 'Line ' . $number . ': unsupported schema "' . $value . '" (expected tagsets-v1 or tagsets-v2).';
            } elseif ($key === 'labels') {
                if (!$v2) {
                    $errors[] = 'Line ' . $number . ': Labels needs "Schema: tagsets-v2" at the top.';
                    $block['valid'] = false;
                    continue;
                }
                foreach (explode(',', $value) as $pair) {
                    if (trim($pair) === '') {
                        continue;
                    }
                    $label = self::labelPair($pair);
                    if ($label === null) {
                        $errors[] = 'Line ' . $number . ': "' . trim($pair) . '" is not tag=word (a word of up to 40 characters, without , or =).';
                        $block['valid'] = false;
                    } else {
                        $block['labels'][$label[0]] = $number;
                    }
                }
            } elseif ($key === 'parent') {
                $block['parent'] = self::tag($value);
                if ($block['parent'] === null) {
                    $errors[] = 'Line ' . $number . ': "' . $value . '" is not a tag name (letters, digits, - and _).';
                    $block['valid'] = false;
                }
            } elseif ($key === 'target') {
                foreach (explode(',', $value) as $target) {
                    if (!in_array(strtolower(trim($target)), [self::TARGET_REPLY, self::TARGET_ROOT], true)) {
                        $errors[] = 'Line ' . $number . ': Target must be reply, root, or both.';
                        $block['valid'] = false;
                        break;
                    }
                }
            } elseif ($key === 'exclusive' && !in_array(strtolower($value), ['yes', 'no'], true)) {
                $errors[] = 'Line ' . $number . ': Exclusive must be yes or no.';
                $block['valid'] = false;
            } elseif ($key === 'unlocks') {
                foreach (explode(',', $value) as $raw) {
                    if (trim($raw) === '') {
                        continue;
                    }
                    $tag = self::tag($raw);
                    if ($tag === null) {
                        $errors[] = 'Line ' . $number . ': "' . trim($raw) . '" is not a tag name (letters, digits, - and _).';
                        $block['valid'] = false;
                    } elseif (\ForumRewrite\TagScore::isScoredTag($tag)) {
                        $errors[] = 'Line ' . $number . ': ' . $tag . ' is a built-in tag and cannot be unlocked.';
                        $block['valid'] = false;
                    } elseif (!in_array($tag, $block['unlocks'], true)) {
                        $block['unlocks'][] = $tag;
                    }
                }
            }
        }
        $finish($block);

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    public static function parse(string $text): self
    {
        $sets = [];
        $blocks = preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", $text)) ?: [];
        foreach ($blocks as $block) {
            $fields = [];
            foreach (explode("\n", $block) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $pos = strpos($line, ':');
                if ($pos === false) {
                    $fields = null;
                    break;
                }
                $fields[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
            if ($fields === null || !isset($fields['parent'])) {
                continue;
            }
            $parent = self::tag($fields['parent']);
            $targets = [];
            foreach (explode(',', strtolower($fields['target'] ?? self::TARGET_REPLY)) as $rawTarget) {
                $rawTarget = trim($rawTarget);
                if (in_array($rawTarget, [self::TARGET_REPLY, self::TARGET_ROOT], true) && !in_array($rawTarget, $targets, true)) {
                    $targets[] = $rawTarget;
                }
            }
            $unlocks = [];
            foreach (explode(',', $fields['unlocks'] ?? '') as $raw) {
                $tag = self::tag($raw);
                if ($tag !== null && $tag !== $parent && !in_array($tag, $unlocks, true)) {
                    $unlocks[] = $tag;
                }
            }
            if ($parent === null || $targets === [] || $unlocks === []) {
                continue;
            }
            $labels = [];
            foreach (explode(',', $fields['labels'] ?? '') as $pair) {
                $label = trim($pair) === '' ? null : self::labelPair($pair);
                if ($label !== null && in_array($label[0], $unlocks, true)) {
                    $labels[$label[0]] = $label[1];
                }
            }
            $sets[] = [
                'parent' => $parent,
                'targets' => $targets,
                'unlocks' => $unlocks,
                'exclusive' => strtolower($fields['exclusive'] ?? 'no') === 'yes',
                'labels' => $labels,
            ];
        }

        return new self($sets);
    }

    /**
     * Tags offered on a reply whose thread carries $threadTags.
     * @param list<string> $threadTags
     * @return list<string>
     */
    public function unlockedFor(array $threadTags, string $target = self::TARGET_REPLY): array
    {
        $threadTags = array_map('strtolower', $threadTags);
        $out = [];
        foreach ($this->sets as $set) {
            if (in_array($target, $set['targets'], true) && in_array($set['parent'], $threadTags, true)) {
                foreach ($set['unlocks'] as $tag) {
                    if (!in_array($tag, $out, true)) {
                        $out[] = $tag;
                    }
                }
            }
        }

        return $out;
    }

    /** @return list<array{parent:string,targets:list<string>,unlocks:list<string>,exclusive:bool,labels:array<string,string>}> every tagset, in file order */
    public function all(): array
    {
        return $this->sets;
    }

    /** The word $tag's button shows, from the first tagset that labels it; null means the tag as written. */
    public function labelFor(string $tag): ?string
    {
        foreach ($this->setsContaining($tag) as $set) {
            if (isset($set['labels'][strtolower(trim($tag))])) {
                return $set['labels'][strtolower(trim($tag))];
            }
        }

        return null;
    }

    /** True when some tagset can unlock $tag. */
    public function isUnlockable(string $tag): bool
    {
        return $this->setsContaining($tag) !== [];
    }

    /**
     * The exclusive group $tag belongs to, or null when it is not in one.
     * @return list<string>|null
     */
    public function exclusiveGroupOf(string $tag): ?array
    {
        foreach ($this->setsContaining($tag) as $set) {
            if ($set['exclusive']) {
                return $set['unlocks'];
            }
        }

        return null;
    }

    /** @return list<string> the parent tags whose sets contain $tag */
    public function parentsOf(string $tag): array
    {
        return array_values(array_unique(array_map(static fn (array $set): string => $set['parent'], $this->setsContaining($tag))));
    }

    /** @return list<string> every tag that belongs to an exclusive group */
    public function exclusiveTags(): array
    {
        $out = [];
        foreach ($this->sets as $set) {
            if ($set['exclusive']) {
                foreach ($set['unlocks'] as $tag) {
                    $out[] = $tag;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @return list<array{parent:string,targets:list<string>,unlocks:list<string>,exclusive:bool,labels:array<string,string>}> */
    private function setsContaining(string $tag): array
    {
        $tag = strtolower(trim($tag));
        return array_values(array_filter($this->sets, static fn (array $set): bool => in_array($tag, $set['unlocks'], true)));
    }

    private static function tag(string $raw): ?string
    {
        $tag = strtolower(ltrim(trim($raw), '#'));
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $tag) === 1 ? $tag : null;
    }

    /** The text's Schema value; no Schema line means tagsets-v1. */
    private static function schemaOf(string $text): string
    {
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $line) {
            if (preg_match('/^\s*schema\s*:\s*(.*?)\s*$/i', $line, $match) === 1) {
                return $match[1];
            }
        }

        return self::SCHEMA_V1;
    }

    /** @return array{0:string,1:string}|null [tag, word] for "tag=word", or null when malformed */
    private static function labelPair(string $pair): ?array
    {
        $parts = explode('=', $pair);
        if (count($parts) !== 2) {
            return null;
        }
        $tag = self::tag($parts[0]);
        $word = trim($parts[1]);
        if ($tag === null || $word === '' || mb_strlen($word) > 40 || preg_match('/[\x00-\x1f\x7f]/', $word) === 1) {
            return null;
        }

        return [$tag, $word];
    }

    private static function readText(string $path): string
    {
        $text = is_file($path) ? @file_get_contents($path) : false;
        return is_string($text) ? $text : '';
    }
}
