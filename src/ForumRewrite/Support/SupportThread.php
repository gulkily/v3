<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\SiteProfileRegistry;

/**
 * Which thread /support/ draws: the thread an operator tagged #support-wall most recently
 * ({@see SiteChosenThread}), else the site profile's supportThread.
 */
final class SupportThread
{
    public const LABEL = 'support-wall';

    public static function resolve(string $repositoryRoot, ?string $databasePath): ?string
    {
        return SiteChosenThread::resolve($repositoryRoot, $databasePath, self::LABEL, SiteProfileRegistry::supportThread());
    }

    /** For tests that change records or profiles between requests in one process. */
    public static function forget(): void
    {
        SiteChosenThread::forget();
    }
}
