<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** What each annunciator module is called, the plain question its value answers, where it links, and its 24×24 stroke icon path. */
final class StatusModules
{
    public const INFO = [
        'deploy' => ['label' => 'Deploy', 'question' => 'Is the live site up to date?', 'link' => '/tools/deploy/', 'icon' => 'M12 19V5M5 12l7-7 7 7'],
        'rebuild' => ['label' => 'Rebuild', 'question' => 'Is the post index up to date?', 'link' => '/tools/codebase/', 'icon' => 'M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7'],
        'tests' => ['label' => 'Tests', 'question' => 'Do the tests pass?', 'link' => null, 'icon' => 'M4 4h16v16H4zM8 12l3 3 5-6'],
        'worker' => ['label' => 'Worker', 'question' => 'Are background jobs keeping up?', 'link' => '/tools/codebase/', 'icon' => 'M12 9a3 3 0 1 0 0 6a3 3 0 1 0 0-6M12 2v4M12 18v4M2 12h4M18 12h4'],
        'backup' => ['label' => 'Backup', 'question' => 'Is a recent backup kept?', 'link' => '/tools/backup/', 'icon' => 'M3 5h18v4H3zM5 9v10h14V9M10 13h4'],
        'keys' => ['label' => 'Keys', 'question' => 'Are keys waiting for approval?', 'link' => '/users/pending', 'icon' => 'M15 8a4 4 0 1 1-8 0a4 4 0 0 1 8 0M11 12l8 8M15 16l2-2'],
        'reports' => ['label' => 'Reports', 'question' => 'Any new usage reports?', 'link' => '/tools/usage-reports/', 'icon' => 'M6 3h9l3 3v15H6zM9 17v-3M12 17v-6M15 17v-2'],
        'staged' => ['label' => 'Staged', 'question' => 'Are posts waiting for a fix?', 'link' => '/staged/', 'icon' => 'M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18M12 7v5l3 3'],
        'fastmod' => ['label' => 'Fastmod', 'question' => 'Is auto-moderation keeping up?', 'link' => '/tools/fastmod/', 'icon' => 'M12 3l8 3v6c0 5-3.5 8-8 9c-4.5-1-8-4-8-9V6z'],
        'traffic' => ['label' => 'Traffic', 'question' => 'How busy is the site?', 'link' => '/tools/visitor-statistics/', 'icon' => 'M3 12h4l3-7 4 14 3-7h4'],
    ];

    public const LEVEL_WORDS = [
        StatusResult::WARNING => 'Warning',
        StatusResult::CAUTION => 'Caution',
        StatusResult::TODO => 'Advisory',
    ];

    /** @return array{label:string,question:string,link:?string,icon:string} */
    public static function info(string $module): array
    {
        return self::INFO[$module] ?? ['label' => ucfirst($module), 'question' => '', 'link' => null, 'icon' => 'M4 12h16'];
    }

    /** Where an operator acts on this result: its tool page, or Operations while Static Page Serving lights Traffic. */
    public static function link(StatusResult $result): ?string
    {
        if ($result->module === 'traffic' && $result->isLit()) {
            return '/tools/operations/';
        }

        return self::info($result->module)['link'];
    }
}
