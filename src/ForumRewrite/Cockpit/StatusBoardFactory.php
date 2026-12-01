<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** The ten modules in their fixed order: Site row, then Community row. */
final class StatusBoardFactory
{
    /**
     * @param \Closure(): array<string, mixed> $collectOperatorStatus
     * @param array<string, StatusCheck> $community Community-row checks by module; a missing one reads "no source yet"
     */
    public static function create(\Closure $collectOperatorStatus, string $projectRoot, array $community = []): StatusBoard
    {
        $snapshot = new OperatorSnapshot($collectOperatorStatus);

        return new StatusBoard([
            new DeployCheck(\ForumRewrite\Deploy\AppUpdate::forProject($projectRoot)),
            new RebuildCheck($snapshot),
            new TestsCheck(TestsCheck::defaultPath($projectRoot)),
            new WorkerCheck($snapshot),
            new NoSourceCheck('backup', 'site', 'Built on download; nothing records the last one.'),
            $community['keys'] ?? new NoSourceCheck('keys', 'community'),
            $community['reports'] ?? new NoSourceCheck('reports', 'community'),
            $community['staged'] ?? new NoSourceCheck('staged', 'community'),
            $community['fastmod'] ?? new NoSourceCheck('fastmod', 'community'),
            $community['traffic'] ?? new NoSourceCheck('traffic', 'community'),
        ]);
    }
}
