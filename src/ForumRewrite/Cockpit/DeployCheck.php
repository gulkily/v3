<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

use ForumRewrite\Deploy\AppUpdate;

/**
 * To do when the checkout is behind origin/main as of the last fetch. Reads
 * local Git state only (AppUpdate::inspect()); never starts a fetch, so a
 * view of Tools never waits on GitHub. The header Deploy prompt does the fetching.
 */
final class DeployCheck implements StatusCheck
{
    public function __construct(private readonly AppUpdate $update)
    {
    }

    public function module(): string { return 'deploy'; }

    public function area(): string { return 'site'; }

    public function source(): string { return 'git rev-list --count HEAD..origin/main'; }

    public function run(): StatusResult
    {
        $state = $this->update->inspect();
        $base = new StatusResult($this->module(), $this->area(), StatusResult::NONE, '', '', $this->source());

        if (!$state['is_checkout']) {
            return $base->withLevel(StatusResult::NO_SOURCE, 'no source yet', 'The application directory is not a Git checkout.');
        }
        if ($state['behind'] === null) {
            return $base->withLevel(StatusResult::NONE, 'not checked', 'No fetch of origin/main yet. Tools → Deploy checks for updates.');
        }
        $checked = $state['last_checked_at'] !== null ? 'Last checked ' . $state['last_checked_at'] . '.' : '';
        $behind = (int) $state['behind'];
        if ($behind > 0) {
            return $base->withLevel(StatusResult::TODO, $behind . ($behind === 1 ? ' commit ready' : ' commits ready'), trim('Newest: ' . (string) ($state['incoming_commits'][0]['subject'] ?? 'unknown') . '. ' . $checked));
        }

        return $base->withLevel(StatusResult::NONE, 'current', $checked);
    }
}
