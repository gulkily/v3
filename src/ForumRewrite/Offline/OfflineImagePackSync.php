<?php

declare(strict_types=1);

namespace ForumRewrite\Offline;

use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;
use ForumRewrite\Images\ThumbnailStore;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use PDO;

/**
 * Keeps the offline image packs in step with the saved archive: each time the
 * archive is published, the tile copy of every image it names, and that no
 * pack holds yet, is added to the newest pack, oldest post first. Only the
 * archive is read, so only public images reach a pack.
 *
 * Search aliases: offline images, pack step, image pack sync.
 */
final class OfflineImagePackSync
{
    /** The first run starts with this many of the newest images (about one pack); older ones are set aside. */
    public const FIRST_RUN_IMAGES = 96;

    /** Most copies added in one run, so one publish never makes many tiles at once; the next run continues. */
    public const ADD_LIMIT = 20;

    public function __construct(
        private readonly ImageStore $images,
        private readonly OfflineImagePacks $packs,
        private readonly ?ThumbnailStore $thumbnails = null,
        private readonly int $firstRunImages = self::FIRST_RUN_IMAGES,
        private readonly int $addLimit = self::ADD_LIMIT,
    ) {
    }

    /**
     * Runs after an archive is published. Never stops the publish: the answer
     * says what happened, and a failure is also written to the PHP error log.
     */
    public static function afterArchive(string $archivePath, ?string $repositoryRoot, string $projectRoot): string
    {
        try {
            if ($repositoryRoot === null || !is_dir($repositoryRoot)) {
                return 'none: the archive source has no repository';
            }
            $images = new ImageStore($repositoryRoot);
            $packs = new OfflineImagePacks($images);
            // The flag needs Image attachments on: with attachments off the site shows no images, so the offline app must not either.
            if (!FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)->isEnabled(FeatureFlagRegistry::OFFLINE_IMAGES_ENABLED)) {
                $packs->removeAll();
                return 'off';
            }
            $result = (new self($images, $packs))->sync($archivePath);
            return 'added ' . $result['added'] . ', waiting ' . $result['waiting'] . ', set aside ' . $result['set_aside'] . ', failed ' . $result['failed'];
        } catch (\Throwable $throwable) {
            error_log('Offline image packs: ' . $throwable->getMessage());
            return 'failed: ' . $throwable->getMessage();
        }
    }

    /** @return array{added:int,waiting:int,set_aside:int,failed:int} */
    public function sync(string $archivePath): array
    {
        $pending = [];
        foreach ($this->archiveImages($archivePath) as $sha => $reference) {
            if (!$this->packs->known($sha) && $this->images->isPresent($reference)) {
                $pending[$sha] = $reference;
            }
        }
        $setAside = 0;
        if (!$this->packs->started() && count($pending) > $this->firstRunImages) {
            $older = array_slice(array_keys($pending), 0, count($pending) - $this->firstRunImages);
            $this->packs->skip($older);
            $setAside = count($older);
            $pending = array_slice($pending, $setAside, null, true);
        }
        $thumbnails = $this->thumbnails ?? new ThumbnailStore($this->images);
        $added = 0;
        $failed = 0;
        foreach ($pending as $reference) {
            if ($added >= $this->addLimit) {
                break;
            }
            try {
                if ($this->packs->add($reference, $thumbnails->path($reference, 'tile'))) {
                    $added++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $throwable) {
                // One image that cannot be copied (no GD, a damaged original) must not stop the others.
                error_log('Offline image packs: ' . $reference['sha256'] . ': ' . $throwable->getMessage());
                $failed++;
            }
        }
        return ['added' => $added, 'waiting' => count($pending) - $added - $failed, 'set_aside' => $setAside, 'failed' => $failed];
    }

    /** @return array<string,array> image sha256 => reference, oldest post first, each image once */
    private function archiveImages(string $archivePath): array
    {
        $archive = new PDO('sqlite:file:' . $archivePath . '?mode=ro');
        $archive->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $images = [];
        foreach ($archive->query("SELECT body FROM posts WHERE body LIKE '%Image-v1: %' ORDER BY created_at, post_id") as $row) {
            try {
                $reference = ImageReference::fromBody((string) $row['body']);
            } catch (\Throwable) {
                continue;
            }
            if ($reference !== null && !isset($images[$reference['sha256']])) {
                $images[$reference['sha256']] = $reference;
            }
        }
        return $images;
    }
}
