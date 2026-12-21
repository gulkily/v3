<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * A reply line of the form `author: username` asks to move the replied-to guest or
 * unsigned post onto that account. The line stays in the reply body as written; this
 * class only reads it. Scanning follows the `title:` rules (TitleDirective): quoted
 * lines are skipped and the first match wins.
 */
final class PostAuthorDirective
{
    public const REASON = 'Author directive in reply';

    public static function extract(string $body): ?string
    {
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (preg_match('/^\s*>/', $line) === 1) {
                continue;
            }
            if (preg_match('/^\s*author:\s*@?(\S+)\s*$/i', $line, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }
}
