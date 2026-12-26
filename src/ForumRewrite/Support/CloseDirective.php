<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * A reply in the site's backlog claims thread whose first line is
 * `close: PF-20261104-B18` says those backlog items are done. Read like
 * ClaimDirective; whether it takes effect is decided by BacklogClaims.
 */
final class CloseDirective
{
    /** @return list<string>|null the item IDs closed, or null when the post is not a close line */
    public static function extract(string $body): ?array
    {
        return ClaimDirective::ids(ClaimDirective::firstLine($body), 'close', false);
    }

    /**
     * The body a close is posted with.
     *
     * @param list<string> $ids
     */
    public static function body(array $ids): string
    {
        return 'close: ' . implode(', ', $ids);
    }

    /** True when the body is the close line and nothing else. */
    public static function isBare(string $body): bool
    {
        return self::extract($body) !== null && ClaimDirective::lineCount($body) === 1;
    }
}
