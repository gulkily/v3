<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** What each annunciator module is called, watches, and looks like (24×24 stroke icon path). */
final class StatusModules
{
    public const INFO = [
        'deploy' => ['label' => 'Deploy', 'watches' => 'code waiting to go live', 'icon' => 'M12 19V5M5 12l7-7 7 7'],
        'rebuild' => ['label' => 'Rebuild', 'watches' => 'read model freshness', 'icon' => 'M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7'],
        'tests' => ['label' => 'Tests', 'watches' => 'latest test run here', 'icon' => 'M4 4h16v16H4zM8 12l3 3 5-6'],
        'worker' => ['label' => 'Worker', 'watches' => 'background task runner', 'icon' => 'M12 9a3 3 0 1 0 0 6a3 3 0 1 0 0-6M12 2v4M12 18v4M2 12h4M18 12h4'],
        'backup' => ['label' => 'Backup', 'watches' => 'latest backup', 'icon' => 'M3 5h18v4H3zM5 9v10h14V9M10 13h4'],
        'keys' => ['label' => 'Keys', 'watches' => 'keys awaiting approval', 'icon' => 'M15 8a4 4 0 1 1-8 0a4 4 0 0 1 8 0M11 12l8 8M15 16l2-2'],
        'reports' => ['label' => 'Reports', 'watches' => 'uploaded usage reports', 'icon' => 'M6 3h9l3 3v15H6zM9 17v-3M12 17v-6M15 17v-2'],
        'staged' => ['label' => 'Staged', 'watches' => 'posts kept for a fix', 'icon' => 'M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18M12 7v5l3 3'],
        'fastmod' => ['label' => 'Fastmod', 'watches' => 'moderation scoring queue', 'icon' => 'M12 3l8 3v6c0 5-3.5 8-8 9c-4.5-1-8-4-8-9V6z'],
        'traffic' => ['label' => 'Traffic', 'watches' => 'visits this hour', 'icon' => 'M3 12h4l3-7 4 14 3-7h4'],
    ];

    public const LEVEL_WORDS = [
        StatusResult::WARNING => 'Warning',
        StatusResult::CAUTION => 'Caution',
        StatusResult::TODO => 'To do',
    ];

    /** @return array{label:string,watches:string,icon:string} */
    public static function info(string $module): array
    {
        return self::INFO[$module] ?? ['label' => ucfirst($module), 'watches' => '', 'icon' => 'M4 12h16'];
    }
}
