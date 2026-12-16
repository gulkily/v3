<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\Canonical\ProfileNameRecordParser;
use ForumRewrite\Security\ReactionSignature;

final class ProfileNames
{
    /** @return array<string, array<string, string>> Latest verified update per identity. */
    public static function latest(string $root): array
    {
        $latest = [];
        foreach (self::history($root) as $identity => $records) {
            $latest[$identity] = $records[array_key_last($records)];
        }
        return $latest;
    }

    /** @return array<string, list<array<string, string>>> Verified updates per identity, oldest first by (Created-At, Record-ID). */
    public static function history(string $root): array
    {
        $history = [];
        foreach (glob($root . '/records/profile-names/*.txt') ?: [] as $file) {
            try {
                $contents = (string) file_get_contents($file);
                $record = (new ProfileNameRecordParser())->parse($contents);
                $path = 'records/profile-names/' . $record['Record-ID'] . '.txt';
                if (basename($file) !== $record['Record-ID'] . '.txt'
                    || ReactionSignature::status($root, $path, $contents, $record['Author-Identity-ID']) !== 'verified') continue;
                $history[$record['Author-Identity-ID']][] = $record;
            } catch (\RuntimeException) {
                // Unverified or malformed imported updates cannot change canonical identity labels.
            }
        }
        foreach ($history as &$records) {
            usort($records, static fn (array $a, array $b): int => ($a['Created-At'] . $a['Record-ID']) <=> ($b['Created-At'] . $b['Record-ID']));
        }
        return $history;
    }

    /**
     * The activity row for one name change, shared by the rebuild and the in-place name save.
     *
     * @param array{created_at:string,identity_id:string,previous_username:string,username:string,source_path:string,source_commit_sha:?string} $event
     * @param array{author_profile_slug:?string,author_username_token:?string,author_label:string,author_is_approved:int} $author
     * @return array<string, mixed>
     */
    public static function activityRow(array $event, array $author): array
    {
        return [
            'created_at' => $event['created_at'],
            'kind' => 'profile_name_change',
            'record_family' => 'profile_name',
            'action_key' => $event['source_path'],
            'post_id' => null,
            'thread_id' => null,
            'label' => 'Changed username from ' . $event['previous_username'] . ' to ' . $event['username'],
            'board_tags_json' => '["identity","profile-name"]',
            'author_identity_id' => $event['identity_id'],
            'author_profile_slug' => $author['author_profile_slug'],
            'author_username_token' => $author['author_username_token'],
            'author_label' => $author['author_label'],
            'author_is_approved' => $author['author_is_approved'],
            'source_path' => $event['source_path'],
            'source_commit_sha' => $event['source_commit_sha'],
        ];
    }
}
