<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/** A check whose rule is a closure: given the unlit base result, return the module's result. */
final class ClosureCheck implements StatusCheck
{
    /** @param \Closure(StatusResult): StatusResult $rule */
    public function __construct(
        private readonly string $module,
        private readonly string $area,
        private readonly string $source,
        private readonly \Closure $rule,
    ) {
    }

    public function module(): string { return $this->module; }

    public function area(): string { return $this->area; }

    public function source(): string { return $this->source; }

    public function run(): StatusResult
    {
        return ($this->rule)(new StatusResult($this->module, $this->area, StatusResult::NONE, '', '', $this->source));
    }
}
