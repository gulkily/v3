<?php

declare(strict_types=1);

namespace ForumRewrite\Images;

use RuntimeException;

/** An image backup refused because referenced images are missing or damaged; it never ships partial. */
final class ImageBackupIncomplete extends RuntimeException
{
    /** @param list<array{object:string, kind:string, message:string, posts:list<string>}> $problems */
    public function __construct(public readonly array $problems)
    {
        $shown = [];
        foreach (array_slice($problems, 0, 3) as $problem) {
            $posts = $problem['posts'] === [] ? '' : ' (' . implode(', ', array_slice($problem['posts'], 0, 3)) . (count($problem['posts']) > 3 ? ', …' : '') . ')';
            $shown[] = $problem['kind'] . ' ' . $problem['object'] . $posts;
        }
        parent::__construct(count($problems) . ' referenced image(s) cannot be backed up: ' . implode('; ', $shown)
            . (count($problems) > 3 ? '; …' : '') . '. Run ./v3 images check for the full list.');
    }
}
