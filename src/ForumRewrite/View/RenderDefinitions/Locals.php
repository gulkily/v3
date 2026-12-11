<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/** Facts both emitters need about a parsed definition (render_definitions cycle). */
final class Locals
{
    /**
     * The names that set and for assign, in first-use order.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<string>
     */
    public static function collect(array $nodes): array
    {
        $names = [];
        foreach ($nodes as $node) {
            if ($node['type'] === 'set' || $node['type'] === 'for') {
                $names[] = $node['var'];
            }
            foreach (['body', 'else'] as $key) {
                if (is_array($node[$key] ?? null)) {
                    $names = array_merge($names, self::collect($node[$key]));
                }
            }
            foreach ($node['branches'] ?? [] as $branch) {
                $names = array_merge($names, self::collect($branch['body']));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The server pieces a definition reads: server('key', ...) calls, in order.
     *
     * @param array<string, mixed>|list<array<string, mixed>> $tree
     * @return list<string>
     */
    public static function pieces(array $tree): array
    {
        $keys = [];
        if (($tree['type'] ?? null) === 'call' && $tree['name'] === 'server') {
            $keys[] = (string) $tree['args'][0]['value'];
        }
        foreach ($tree as $value) {
            if (is_array($value)) {
                $keys = array_merge($keys, self::pieces($value));
            }
        }

        return array_values(array_unique($keys));
    }

    /** @param array<string, mixed> $expr */
    public static function isBoolean(array $expr): bool
    {
        return $expr['type'] === 'not'
            || ($expr['type'] === 'bin' && $expr['op'] !== '~')
            || ($expr['type'] === 'lit' && is_bool($expr['value']));
    }
}
