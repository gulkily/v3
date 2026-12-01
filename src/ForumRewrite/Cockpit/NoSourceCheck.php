<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** A module with no confirmed source yet: unlit, labelled "no source yet". */
final class NoSourceCheck implements StatusCheck
{
    public function __construct(private readonly string $module, private readonly string $area, private readonly string $why = '')
    {
    }

    public function module(): string { return $this->module; }

    public function area(): string { return $this->area; }

    public function source(): string { return 'none'; }

    public function run(): StatusResult
    {
        return new StatusResult($this->module, $this->area, StatusResult::NO_SOURCE, 'no source yet', $this->why, 'none');
    }
}
