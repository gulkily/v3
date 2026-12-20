<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

/**
 * An operator's decision that a guest or unsigned post belongs to an account, made by a
 * signed `author:` reply to that post (see Support/PostAuthorDirective). Author-Identity-ID
 * is the operator who wrote it, as in every other record; Assigned-Identity-ID is the
 * account the post moves onto. The target post's own file is never changed.
 */
final class PostAuthorRecord
{
    public function __construct(
        public readonly string $recordId,
        public readonly string $createdAt,
        public readonly string $targetPostId,
        public readonly string $assignedIdentityId,
        public readonly string $assignedUsername,
        public readonly string $authorIdentityId,
        public readonly string $sourcePostId,
        public readonly string $sourcePostSha256,
        public readonly ?string $reason,
        public readonly string $body,
    ) {
    }
}
