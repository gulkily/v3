<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** One annunciator module. run() reads an existing source and never waits on the network. */
interface StatusCheck
{
    /** Stable key, e.g. "rebuild". */
    public function module(): string;

    /** "site" or "community". */
    public function area(): string;

    /** Repository-relative command or query an operator can run to see the same value. */
    public function source(): string;

    public function run(): StatusResult;
}
