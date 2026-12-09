<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\CanonicalPathResolver;

/**
 * Activity rows for site feature-flag changes, as a full build writes them: one per signed
 * change record, and one per other commit that changed the flags snapshot. Shared by
 * {@see ReadModelBuilder} and {@see ReadModelCatchUp}, so a catch-up writes what a build would.
 */
final class FeatureFlagActivity
{
    /**
     * Commits that changed the flags snapshot, newest first, leaving out those a signed change
     * record already accounts for.
     *
     * @param array<string, true> $excludedCommitShas
     * @param string|null $range a `from..to` revision range; null for all history
     * @return list<array{created_at:string,label:string,source_commit_sha:string}>
     */
    public static function snapshotEvents(string $repositoryRoot, array $excludedCommitShas = [], ?string $range = null): array
    {
        $path = CanonicalPathResolver::featureFlags();
        if (!is_file($repositoryRoot . '/' . $path) || !is_dir($repositoryRoot . '/.git')) {
            return [];
        }

        $command = ['git', '-C', $repositoryRoot, 'log', '--format=%cI%x00%H%x00%s', ...($range !== null ? [$range] : []), '--', $path];
        $output = [];
        $exitCode = 0;
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $exitCode);
        if ($exitCode !== 0) {
            return [];
        }

        $events = [];
        foreach ($output as $line) {
            $parts = explode("\0", $line, 3);
            if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '' || isset($excludedCommitShas[$parts[1]])) {
                continue;
            }
            $subject = trim($parts[2]);
            $events[] = [
                'created_at' => $parts[0],
                'label' => $subject !== '' ? $subject : 'Updated site feature flags',
                'source_commit_sha' => $parts[1],
            ];
        }

        return $events;
    }

    /**
     * @param array{created_at:string,flag_key:string,value:bool,operator_identity_id:string,source_path:string,source_commit_sha:string} $event
     * @param array{author_profile_slug:?string,author_username_token:?string,author_label:string,author_is_approved:int} $author
     * @return array<string, mixed> an activity row
     */
    public static function signedRow(array $event, array $author): array
    {
        return [
            'created_at' => $event['created_at'],
            'kind' => 'site_feature_flag',
            'record_family' => 'instance_feature_flags',
            'action_key' => $event['source_path'] . '@' . $event['source_commit_sha'],
            'post_id' => null,
            'thread_id' => null,
            'label' => 'Set feature flag ' . $event['flag_key'] . '=' . ($event['value'] ? 'true' : 'false'),
            'board_tags_json' => '["site"]',
            'author_identity_id' => $event['operator_identity_id'],
            'author_profile_slug' => $author['author_profile_slug'],
            'author_username_token' => $author['author_username_token'],
            'author_label' => $author['author_label'],
            'author_is_approved' => $author['author_is_approved'],
            'source_path' => $event['source_path'],
            'source_commit_sha' => $event['source_commit_sha'],
        ];
    }

    /**
     * @param array{created_at:string,label:string,source_commit_sha:string} $event
     * @return array<string, mixed> an activity row
     */
    public static function snapshotRow(array $event): array
    {
        return [
            'created_at' => $event['created_at'],
            'kind' => 'site_feature_flag',
            'record_family' => 'instance_feature_flags',
            'action_key' => CanonicalPathResolver::featureFlags() . '@' . $event['source_commit_sha'],
            'post_id' => null,
            'thread_id' => null,
            'label' => $event['label'],
            'board_tags_json' => '["site"]',
            'author_identity_id' => null,
            'author_profile_slug' => null,
            'author_username_token' => null,
            'author_label' => 'site configuration',
            'author_is_approved' => 1,
            'source_path' => CanonicalPathResolver::featureFlags(),
            'source_commit_sha' => $event['source_commit_sha'],
        ];
    }
}
