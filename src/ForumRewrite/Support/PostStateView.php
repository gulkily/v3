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

    /** "claimed by ilyag"; empty when open; any other state is its tag as written. */
    public static function label(?string $state, ?string $claimer = null): string
    {
        if ($state === null || $state === '' || $state === 'open') {
            return '';
        }
        if ($state === 'claimed') {
            $claimer = trim((string) $claimer);
            return $claimer !== '' ? 'claimed by ' . $claimer : 'claimed';
        }

        return $state;
    }

    /** A state button names the action: claim, resolve, close, unclaim, reopen; other tags as written. */
    public static function buttonLabel(string $tag, ?string $state): string
    {
        return match ($tag) {
            'claimed' => 'claim',
            'resolved' => 'resolve',
            'closed' => 'close',
            'open' => $state === 'claimed' ? 'unclaim' : 'reopen',
            default => $tag,
        };
    }

    /**
     * Shown while a tap saves and used for the confirmation ("resolved."): the tag as written.
     * The open button keeps its verb: thread_reactions.js turns it into "unclaimed." or "reopened.".
     */
    public static function appliedLabel(string $tag, ?string $state): string
    {
        return $tag === 'open' ? self::buttonLabel($tag, $state) : $tag;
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
