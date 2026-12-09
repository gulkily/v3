<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * Wording and visibility for a post's tagset state (claimed, resolved, closed; open = none).
 * thread_reactions.js mirrors these rules when a tap changes the state without a reload.
 */
final class PostStateView
{
    /** States that fold a reply to its summary line. */
    public const FOLDING = ['resolved', 'closed'];

    public static function folds(?string $state): bool
    {
        return in_array($state, self::FOLDING, true);
    }

    /** Built-in states with their own wording; any other tagset tag is shown as written. */
    private const STATE_WORDS = ['resolved' => 'Resolved', 'closed' => 'Closed'];

    /** "Claimed by ilyag", "Resolved", "Closed"; empty when open; other tagset states as written. */
    public static function label(?string $state, ?string $claimer = null): string
    {
        if ($state === null || $state === '' || $state === 'open') {
            return '';
        }
        if ($state === 'claimed') {
            $claimer = trim((string) $claimer);
            return $claimer !== '' ? 'Claimed by ' . $claimer : 'Claimed';
        }

        return self::STATE_WORDS[$state] ?? $state;
    }

    /** A state button names the action: Claim, Resolve, Close, Unclaim, Reopen; other tags as written. */
    public static function buttonLabel(string $tag, ?string $state): string
    {
        return match ($tag) {
            'claimed' => 'Claim',
            'resolved' => 'Resolve',
            'closed' => 'Close',
            'open' => $state === 'claimed' ? 'Unclaim' : 'Reopen',
            default => $tag,
        };
    }

    /**
     * Shown while a tap saves and used for the confirmation ("Resolved."), like Like/Liked.
     * The open button keeps its verb: thread_reactions.js turns it into "Unclaimed." or "Reopened.".
     */
    public static function appliedLabel(string $tag, ?string $state): string
    {
        if ($tag === 'open') {
            return self::buttonLabel($tag, $state);
        }

        return $tag === 'claimed' ? 'Claimed' : (self::STATE_WORDS[$tag] ?? $tag);
    }

    /** An open post offers every state; a claimed one offers Resolve, Close, Unclaim; a folded one offers Reopen. */
    public static function buttonHidden(string $tag, ?string $state): bool
    {
        if ($state === null || $state === '') {
            return $tag === 'open';
        }
        if (self::folds($state)) {
            return $tag !== 'open';
        }

        return $tag === $state;
    }
}
