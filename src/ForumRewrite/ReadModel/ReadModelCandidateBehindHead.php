<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use RuntimeException;

/** A finished read-model candidate misses commits that landed while it was being built. */
final class ReadModelCandidateBehindHead extends RuntimeException
{
    /** The finished file, kept for a catch-up, when the builder kept it; null when it was deleted. */
    public ?string $candidatePath = null;

    public static function kept(string $candidatePath, string $message): self
    {
        $behind = new self($message);
        $behind->candidatePath = $candidatePath;

        return $behind;
    }
}
