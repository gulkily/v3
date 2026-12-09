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

    /** A button's word: the tagset's label for the tag (Labels: claimed=claim), else the tag as written. */
    public static function buttonLabel(string $tag, Tagsets $tagsets): string
    {
        return $tagsets->labelFor($tag) ?? $tag;
    }

    /** An open post offers every state; a claimed one offers resolved, closed, open; a folded one offers open. */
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
