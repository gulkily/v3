<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

/** What {@see ReadModelCatchUp::catchUp()} did: caught up some commits, or why it can't. */
final class ReadModelCatchUpResult
{
    private function __construct(
        public readonly bool $caughtUp,
        public readonly int $commits,
        public readonly string $reason,
    ) {
    }

    public static function caughtUp(int $commits): self
    {
        return new self(true, $commits, '');
    }

    public static function fallback(string $reason): self
    {
        return new self(false, 0, $reason);
    }
}
