<?php
declare(strict_types=1);

namespace ForumRewrite\Tools;

/**
 * View query for any list built from a database query (dialog_pi cycle): the SQL the list's own
 * repository runs, with its parameters written in, so the browser's SQLite viewer can run it as
 * shown. Callers pass the same SQL their repository executes (a shared listSql()/…Sql() method),
 * never a second copy. The Board keeps its own BoardListingQuery.
 */
final class ListingQuery
{
    /**
     * @param array<string|int, string|int> $params named (`:name`) or positional (`?`) parameters
     * @return array{queryKey:string,queryLabel:string,querySql:string}
     */
    public static function context(string $key, string $label, string $sql, array $params = []): array
    {
        return [
            'queryKey' => $key,
            'queryLabel' => $label,
            'querySql' => self::inline($sql, $params),
        ];
    }

    /** @param array<string|int, string|int> $params */
    public static function inline(string $sql, array $params): string
    {
        $named = [];
        $positional = [];
        foreach ($params as $name => $value) {
            if (is_int($name)) {
                $positional[] = $value;
            } else {
                $named[ltrim($name, ':')] = $value;
            }
        }
        $literal = static fn (string|int $value): string => is_int($value) ? (string) $value : "'" . str_replace("'", "''", $value) . "'";
        // Skip quoted strings so a ':' or '?' inside a literal is never taken for a parameter.
        return (string) preg_replace_callback(
            "/'(?:[^']|'')*'|:([A-Za-z_][A-Za-z0-9_]*)|\\?/",
            static function (array $match) use (&$positional, $named, $literal): string {
                if ($match[0][0] === "'") {
                    return $match[0];
                }
                if ($match[0] === '?') {
                    if ($positional === []) {
                        throw new \InvalidArgumentException('Listing query has more ? placeholders than parameters.');
                    }
                    return $literal(array_shift($positional));
                }
                $name = $match[1];
                if (!array_key_exists($name, $named)) {
                    throw new \InvalidArgumentException('Listing query parameter :' . $name . ' has no value.');
                }
                return $literal($named[$name]);
            },
            $sql,
        );
    }
}
