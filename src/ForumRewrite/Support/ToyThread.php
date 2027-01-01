<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * A toy's thread: the one an operator tagged #toy-<name> most recently ({@see SiteChosenThread}),
 * such as #toy-trains, else none. What people write from the toy goes there as ordinary replies.
 * A toy whose pack says it reads a thread has a second one, tagged #toy-data-<name>: its replies
 * are what the toy is given ({@see ToyData}).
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

    /** The tag for the thread a toy reads (a pack's `Data: <toy> | thread` line): #toy-data-<name>. */
    public static function dataLabel(string $slug): string
    {
        return 'toy-data-' . preg_replace('/-+/', '-', $slug);
    }

    /** The thread whose replies the toy is given, chosen as its own thread is, else none. */
    public static function resolveData(string $repositoryRoot, ?string $databasePath, string $slug): ?string
    {
        return SiteChosenThread::resolve($repositoryRoot, $databasePath, self::dataLabel($slug), null);
    }

    /** New post with the toy's name as title and the tag in the text, for an operator to start its thread. */
    public static function startAddress(string $slug, string $name): string
    {
        return '/compose/thread?' . http_build_query(['subject' => $name, 'body' => '#' . self::label($slug)], '', '&', PHP_QUERY_RFC3986);
    }

    /** The same for the thread whose replies the toy reads (toy_data). */
    public static function startDataAddress(string $slug, string $name): string
    {
        return '/compose/thread?' . http_build_query(['subject' => $name, 'body' => '#' . self::dataLabel($slug)], '', '&', PHP_QUERY_RFC3986);
    }
}
