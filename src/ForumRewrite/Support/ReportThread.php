<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\SiteProfileRegistry;

/**
 * Where agents send automatic trouble reports about this site: the thread an operator tagged
 * #agent-reports most recently ({@see SiteChosenThread}), else the site profile's reportThread,
 * else none. Served at /api/report_thread and named in llms.txt.
 */
final class ReportThread
{
    public const LABEL = 'agent-reports';

    public static function resolve(string $repositoryRoot, ?string $databasePath): ?string
    {
        return SiteChosenThread::resolve($repositoryRoot, $databasePath, self::LABEL, SiteProfileRegistry::reportThread());
    }
}
