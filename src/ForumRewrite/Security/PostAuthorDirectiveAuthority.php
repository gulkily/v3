<?php

declare(strict_types=1);

namespace ForumRewrite\Security;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * Who may move a guest or unsigned post onto an account with an `author:` reply: a current
 * operator, when the flag is on. Decided at write time, like TitleDirectiveAuthority; a
 * `false` means the reply still posts as text and nothing else happens. A record keeps
 * counting if its writer later stops being an operator: it was a decision made then.
 */
final class PostAuthorDirectiveAuthority
{
    public static function allows(string $repositoryRoot, string $identityId, FeatureFlagEvaluator $flags): bool
    {
        return $flags->isEnabled(FeatureFlagRegistry::POST_AUTHOR_DIRECTIVE_ENABLED)
            && RetractionAuthority::currentOperator($repositoryRoot, $identityId);
    }
}
