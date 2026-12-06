<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use RuntimeException;

/** The read model cannot serve this request until a queued rebuild finishes. */
final class ReadModelUnavailable extends RuntimeException
{
    /**
     * @param 'updating'|'rebuilding'|'failed'|'maintenance' $state
     * @param array<string, string> $details why it failed, for the page's Details
     */
    public function __construct(public readonly string $state, public readonly string $reason, public readonly array $details = [])
    {
        parent::__construct('Read model unavailable (' . $reason . '); rebuild ' . $state . '.');
    }
}
