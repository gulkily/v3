<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

final class PostRecord
{
    public const FORMAT_MARKDOWN = 'markdown';
    public const FORMAT_PLAIN = 'plain';
    public const FORMATS = [self::FORMAT_MARKDOWN, self::FORMAT_PLAIN];

    /**
     * @param string[] $boardTags
     * @param string[] $taskDependsOn
     * @param string[] $taskSources
     */
    public function __construct(
        public readonly string $postId,
        public readonly string $createdAt,
        public readonly array $boardTags,
        public readonly ?string $threadId,
        public readonly ?string $parentId,
        public readonly ?string $authorIdentityId,
        public readonly ?string $subject,
        public readonly ?string $threadType,
        public readonly ?string $taskStatus,
        public readonly ?float $taskPresentabilityImpact,
        public readonly ?float $taskImplementationDifficulty,
        public readonly array $taskDependsOn,
        public readonly array $taskSources,
        public readonly string $body,
        public readonly ?int $importedScoreSeed = null,
        public readonly ?int $importedVoteCountSeed = null,
        public readonly ?string $eventDate = null,
        public readonly ?string $eventLocation = null,
        public readonly ?string $eventLink = null,
        public readonly ?string $eventTime = null,
        public readonly ?array $agentResponse = null,
        /** `markdown`, `plain`, or null when the record predates Body-Format (renders as plain). */
        public readonly ?string $bodyFormat = null,
        /** Inclusive last day of a multi-day event; null means the event is one day. */
        public readonly ?string $eventEndDate = null,
        /** The thread's page theme set from this post without a visible `theme:` line; `none` clears. */
        public readonly ?string $theme = null,
        /** The poster's own words for when the event happens ("next Friday at 7"); requires an event date. */
        public readonly ?string $eventWhen = null,
        /** Set when the post was copied from another site (Ported-* headers). */
        public readonly ?PortedSource $ported = null,
        /** When a timed event ends, 24-hour `HH:MM`; requires a start time. At or before the start means the next day. */
        public readonly ?string $eventEndTime = null,
        /** Self-reported `Agent:` header: true (yes), false (no) or null when absent. */
        public readonly ?bool $agent = null,
    ) {
    }

    /** Kept for callers that hold a PostRecord; most code reads the read model's body format instead. */
    public function rendersMarkdown(): bool
    {
        return $this->bodyFormat === self::FORMAT_MARKDOWN;
    }

    public function isReply(): bool
    {
        return $this->threadId !== null;
    }

    public function isRoot(): bool
    {
        return $this->threadId === null && $this->parentId === null;
    }
}
