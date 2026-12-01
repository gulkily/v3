<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** The ten modules in their fixed order: Site row, then Community row. */
final class StatusBoardFactory
{
    /** @param \Closure(): array<string, mixed> $collectOperatorStatus */
    public static function create(\Closure $collectOperatorStatus, string $projectRoot): StatusBoard
    {
        $snapshot = new OperatorSnapshot($collectOperatorStatus);

        return new StatusBoard([
            new DeployCheck(\ForumRewrite\Deploy\AppUpdate::forProject($projectRoot)),
            new RebuildCheck($snapshot),
            new TestsCheck(TestsCheck::defaultPath($projectRoot)),
            new WorkerCheck($snapshot),
            new NoSourceCheck('backup', 'site', 'Built on download; nothing records the last one.'),
            new NoSourceCheck('keys', 'community'),
            new NoSourceCheck('reports', 'community'),
            new NoSourceCheck('staged', 'community'),
            new NoSourceCheck('fastmod', 'community'),
            new NoSourceCheck('traffic', 'community'),
        ]);
    }
}
