<?php

declare(strict_types=1);

namespace ForumRewrite\View;

/**
 * The app navigation's destinations, labels, hrefs, order and place (bar or the
 * You menu), read from `resources/nav.txt` (plain `Key: value` blocks). File
 * order is bar order. Which destinations are on (feature flags, profile
 * settings) stays in TemplateRenderer, keyed by each item's `Needs:`.
 */
final class NavDefinition
{
    public const SCHEMA = 'nav-v1';
    public const PLACES = ['bar', 'menu'];
    public const NEEDS = ['members-only', 'events', 'gallery', 'music', 'agents', 'inbox', 'messages', 'toys'];

    private static ?self $shipped = null;

    /** @param list<array{section:string,label:string,href:string,place:string,needs:?string}> $items */
    private function __construct(private readonly array $items)
    {
    }

    public static function shippedPath(): string
    {
        return dirname(__DIR__, 3) . '/resources/nav.txt';
    }

    public static function shipped(): self
    {
        return self::$shipped ??= self::fromFile(self::shippedPath());
    }

    public static function fromFile(string $path): self
    {
        $text = @file_get_contents($path);
        if (!is_string($text)) {
            throw new \RuntimeException('Nav definition is missing: ' . $path);
        }
        try {
            return self::parse($text);
        } catch (\InvalidArgumentException $error) {
            throw new \RuntimeException('Nav definition ' . $path . ': ' . $error->getMessage(), 0, $error);
        }
    }

    public static function parse(string $text): self
    {
        $items = [];
        $schema = null;
        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", $text)) ?: [] as $chunk) {
            $fields = [];
            foreach (explode("\n", $chunk) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $colon = strpos($line, ':');
                if ($colon === false) {
                    throw new \InvalidArgumentException('line has no "Key:": ' . $line);
                }
                $fields[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
            }
            if ($fields === []) {
                continue;
            }
            if (isset($fields['schema'])) {
                $schema = $fields['schema'];
                continue;
            }
            $section = $fields['section'] ?? '';
            $item = [
                'section' => $section,
                'label' => $fields['label'] ?? '',
                'href' => $fields['href'] ?? '',
                'place' => $fields['place'] ?? '',
                'needs' => ($fields['needs'] ?? '') === '' ? null : $fields['needs'],
            ];
            if (preg_match('/^[a-z][a-z0-9-]*$/', $section) !== 1) {
                throw new \InvalidArgumentException('block needs a lowercase "Section:": ' . trim($chunk));
            }
            if (isset($items[$section])) {
                throw new \InvalidArgumentException('section "' . $section . '" is listed twice.');
            }
            if ($item['label'] === '' || !str_starts_with($item['href'], '/')) {
                throw new \InvalidArgumentException('section "' . $section . '" needs a Label and an Href starting with "/".');
            }
            if (!in_array($item['place'], self::PLACES, true)) {
                throw new \InvalidArgumentException('section "' . $section . '" has Place "' . $item['place'] . '"; use bar or menu.');
            }
            if ($item['needs'] !== null && !in_array($item['needs'], self::NEEDS, true)) {
                throw new \InvalidArgumentException('section "' . $section . '" has unknown Needs "' . $item['needs'] . '"; use one of ' . implode(', ', self::NEEDS) . '.');
            }
            $items[$section] = $item;
        }
        if ($schema !== self::SCHEMA) {
            throw new \InvalidArgumentException('needs "Schema: ' . self::SCHEMA . '".');
        }

        return new self(array_values($items));
    }

    /** @return list<array{section:string,label:string,href:string,place:string,needs:?string}> */
    public function items(): array
    {
        return $this->items;
    }

    /** Position of a section in bar order, or null when the file doesn't list it. */
    public function position(string $section): ?int
    {
        $index = array_search($section, array_column($this->items, 'section'), true);

        return $index === false ? null : $index;
    }

    public function place(string $section): ?string
    {
        $index = $this->position($section);

        return $index === null ? null : $this->items[$index]['place'];
    }
}
