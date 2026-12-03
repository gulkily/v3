<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

final class PostRetractionRecord
{
    /** Author-Identity-ID of a guest (unsigned) target; only an operator can retract one. */
    public const GUEST_AUTHOR = 'guest';

    public function __construct(
        public readonly string $recordId,
        public readonly string $createdAt,
        public readonly string $postId,
        public readonly string $operation,
        public readonly string $authorIdentityId,
        public readonly ?string $actorIdentityId = null,
        public readonly string $classification = 'author',
        public readonly bool $operatorAccepted = false,
        public readonly ?string $attribution = null,
    ) {
    }

    public function signerIdentityId(): string
    {
        return $this->actorIdentityId ?? $this->authorIdentityId;
    }
}
