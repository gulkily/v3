<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Import\LastImportSummary;
use PDO;
use Throwable;

/**
 * Whether a local copy is still as `./v3 start` made it: no import has finished and no thread
 * exists besides the seed thread (resources/local_seed). While it is fresh, `/` on the loopback
 * dev server shows the Getting started page instead of the board. Reads only; anything it cannot
 * read counts as not fresh, so the board is the fallback. Threads tagged `internal` (the hidden
 * anchor a key link bootstraps into, and invitations) are not content and don't count.
 */
final class FreshLocalCopy
{
    public const SEED_THREAD_ID = 'root-001';

    /** @param \Closure(): PDO $readModel opened only when the import check passes */
    public function __construct(
        private readonly LastImportSummary $imports,
        private readonly \Closure $readModel,
    ) {
    }

    public function isFresh(): bool
    {
        try {
            if ($this->imports->read() !== null) {
                return false;
            }
            $stmt = ($this->readModel)()->prepare(
                'SELECT 1 FROM threads WHERE root_post_id <> :seed'
                . " AND COALESCE(board_tags_json, '') NOT LIKE '%\"internal\"%' LIMIT 1"
            );
            $stmt->execute(['seed' => self::SEED_THREAD_ID]);

            return $stmt->fetchColumn() === false;
        } catch (Throwable) {
            return false;
        }
    }
}
