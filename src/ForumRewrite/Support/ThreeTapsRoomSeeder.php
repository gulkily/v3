<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Write\LocalWriteService;
use PDO;

/**
 * Finds the twelve Three Taps room threads by their `room-<key>` tag and creates any that
 * are missing, as ordinary unsigned threads. Rerunning creates nothing new; a room whose
 * thread was deleted is created again.
 */
final class ThreeTapsRoomSeeder
{
    public function __construct(private readonly ThreeTapsRooms $rooms)
    {
    }

    /**
     * Room key => thread id, for each room that has a thread (the oldest when several do).
     * @return array<string, string>
     */
    public function existing(PDO $pdo): array
    {
        $statement = $pdo->prepare('SELECT root_post_id FROM threads
            WHERE EXISTS (SELECT 1 FROM json_each(threads.board_tags_json) WHERE type = \'text\' AND lower(value) = :tag)
            ORDER BY root_post_created_at ASC, root_post_id ASC LIMIT 1');
        $found = [];
        foreach ($this->rooms->rooms() as $key => $room) {
            $statement->execute([':tag' => ThreeTapsRooms::TAG_PREFIX . $key]);
            $threadId = $statement->fetchColumn();
            if (is_string($threadId) && $threadId !== '') {
                $found[$key] = $threadId;
            }
        }
        return $found;
    }

    /** @return list<string> room keys with no thread */
    public function missing(PDO $pdo): array
    {
        return array_values(array_diff(array_keys($this->rooms->rooms()), array_keys($this->existing($pdo))));
    }

    /**
     * The cron worker's and the CLI's entry: when the flag is on (or $force), create any
     * missing rooms in this deployment. Skips a site with no repository or read model yet.
     * @return array<string, string> room key => new thread id
     */
    public static function reconcile(string $projectRoot, string $repositoryRoot, string $databasePath, string $staticHtmlRoot, bool $force = false): array
    {
        if (!is_dir($repositoryRoot . '/.git') || !is_file($databasePath)) {
            return [];
        }
        if (!$force && !FeatureFlags\FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled(FeatureFlags\FeatureFlagRegistry::THREE_TAPS_ENABLED)) {
            return [];
        }
        $seeder = new self(ThreeTapsRooms::shipped());
        $pdo = new PDO('sqlite:' . $databasePath);
        if ($seeder->missing($pdo) === []) {
            return [];
        }
        $writer = new LocalWriteService(
            $repositoryRoot,
            $databasePath,
            DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT') ?: ($projectRoot . '/public'),
            new \ForumRewrite\Canonical\CanonicalRecordRepository($repositoryRoot),
            additionalArtifactRoots: [$staticHtmlRoot],
        );
        return $seeder->seedMissing($pdo, $writer);
    }

    /**
     * Create a thread for each missing room. Returns room key => new thread id.
     * @return array<string, string>
     */
    public function seedMissing(PDO $pdo, LocalWriteService $writer): array
    {
        $created = [];
        foreach ($this->missing($pdo) as $key) {
            $room = $this->rooms->room($key);
            if ($room === null) {
                continue;
            }
            $result = $writer->createThread([
                'subject' => $room['name'],
                'body' => $room['about'],
                'board_tags' => ThreeTapsRooms::TAG_PREFIX . $key,
                'body_format' => 'plain',
            ]);
            $created[$key] = (string) ($result['thread_id'] ?? '');
        }
        return $created;
    }
}
