<?php

declare(strict_types=1);

namespace ForumRewrite\Scoring;

use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

final class FastScoreDatabaseConfig
{
    public const OFF_MESSAGE = 'The Fastmod database is off. Turn on "Fastmod database" in Tools > Feature Flags.';

    /** False means nothing may open the database. Page requests ask their own evaluator for the same flag. */
    public static function enabled(string $projectRoot, ?string $repositoryRoot = null): bool
    {
        return FastmodTaggingPolicy::flags($projectRoot, $repositoryRoot)->isEnabled(FeatureFlagRegistry::FASTMOD_DATABASE_ENABLED);
    }

    /**
     * @param array<string, mixed> $privateConfig
     */
    public static function path(string $projectRoot, array $privateConfig = []): string
    {
        $configuredPath = trim((string) ($privateConfig['FAST_SCORING_DATABASE_PATH'] ?? ''));
        if ($configuredPath !== '') {
            return $configuredPath;
        }

        return rtrim($projectRoot, '/\\') . '/state/private/fast_scores.sqlite3';
    }
}
