<?php

declare(strict_types=1);

namespace ForumRewrite\Cockpit;

/**
 * One annunciator module's answer: what it watches, how serious it is, the
 * value to show, and the command or query an operator can run to check it.
 */
final class StatusResult
{
    public const WARNING = 'warning';
    public const CAUTION = 'caution';
    public const TODO = 'todo';
    public const NONE = 'none';
    public const NO_SOURCE = 'nosource';
    public const OFF = 'off';
    public const FAILED = 'failed';

    /** Levels that light a module, most serious first. */
    public const LIT = [self::WARNING, self::CAUTION, self::TODO];

    public function __construct(
        public readonly string $module,
        public readonly string $area,
        public readonly string $level,
        public readonly string $value,
        public readonly string $reason,
        public readonly string $source,
        public readonly string $detail = '',
    ) {
    }

    public function isLit(): bool
    {
        return in_array($this->level, self::LIT, true);
    }

    public function withLevel(string $level, string $value, string $reason, string $detail = ''): self
    {
        return new self($this->module, $this->area, $level, $value, $reason, $this->source, $detail);
    }
}
