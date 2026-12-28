<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * A toy's thread: the one an operator tagged #toy-<name> most recently ({@see SiteChosenThread}),
 * such as #toy-trains, else none. What people write from the toy goes there as ordinary replies.
 */
final class ToyThread
{
    public static function label(string $slug): string
    {
        return 'toy-' . preg_replace('/-+/', '-', $slug); // a tag has no double hyphens
    }

    public static function resolve(string $repositoryRoot, ?string $databasePath, string $slug): ?string
    {
        return SiteChosenThread::resolve($repositoryRoot, $databasePath, self::label($slug), null);
    }

    /** New post with the toy's name as title and the tag in the text, for an operator to start its thread. */
    public static function startAddress(string $slug, string $name): string
    {
        return '/compose/thread?' . http_build_query(['subject' => $name, 'body' => '#' . self::label($slug)], '', '&', PHP_QUERY_RFC3986);
    }
}
