<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * Collects OperatorStatusCollector's snapshot once per board run, so the
 * Rebuild and Worker checks share one read of the read model and task queue.
 */
final class OperatorSnapshot
{
    /** @var array<string, mixed>|null */
    private ?array $snapshot = null;

    /** @param \Closure(): array<string, mixed> $collect */
    public function __construct(private readonly \Closure $collect)
    {
    }

    /** @return array<string, mixed> */
    public function get(): array
    {
        return $this->snapshot ??= ($this->collect)();
    }
}
