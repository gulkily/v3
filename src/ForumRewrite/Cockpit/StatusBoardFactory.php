<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** The ten modules in their fixed order: Site row, then Community row. */
final class StatusBoardFactory
{
    /**
     * Deploy's git calls can take over 250 ms on the first run after the host sat
     * idle (333 ms on zenmemes.com, 2026-12-01), which lit "check failed" and wrote
     * two history blocks; later runs were quick.
     */
    public const MODULE_LIMITS_MS = ['deploy' => 1000];

    /**
     * @param \Closure(): array<string, mixed> $collectOperatorStatus
     * @param array<string, StatusCheck> $community Community-row checks by module; a missing one reads "no source yet"
     * @param \ForumRewrite\ReadModel\RebuildLog|null $rebuildLog lets Rebuild light for a rebuild daily operation caused
     */
    public static function create(\Closure $collectOperatorStatus, string $projectRoot, array $community = [], ?\ForumRewrite\ReadModel\RebuildLog $rebuildLog = null): StatusBoard
    {
        $snapshot = new OperatorSnapshot($collectOperatorStatus);

        return new StatusBoard([
            new DeployCheck(\ForumRewrite\Deploy\AppUpdate::forProject($projectRoot)),
            new RebuildCheck($snapshot, $rebuildLog),
            new TestsCheck(TestsCheck::defaultPath($projectRoot)),
            new WorkerCheck($snapshot),
            new NoSourceCheck('backup', 'site', 'Built on download, not recorded.'),
            $community['keys'] ?? new NoSourceCheck('keys', 'community'),
            $community['reports'] ?? new NoSourceCheck('reports', 'community'),
            $community['staged'] ?? new NoSourceCheck('staged', 'community'),
            $community['fastmod'] ?? new NoSourceCheck('fastmod', 'community'),
            $community['traffic'] ?? new NoSourceCheck('traffic', 'community'),
        ], 250, self::MODULE_LIMITS_MS);
    }
}
