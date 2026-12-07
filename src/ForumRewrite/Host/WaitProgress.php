<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\TaskQueue\SqliteTaskQueueStore;

/**
 * What the wait page says about a running read-model rebuild: the current step and count, when it
 * started, and roughly how long is left. Built from the task queue alone, never the read model,
 * which is what is being rebuilt.
 */
final class WaitProgress
{
    public function __construct(
        public readonly ?string $step,
        public readonly ?int $done,
        public readonly ?int $total,
        public readonly int $elapsedSeconds,
        public readonly ?int $secondsLeft,
        public readonly int $taskId = 0,
    ) {
    }

    /** The rebuild that is queued or running now, or null when none is. */
    public static function forCurrentRebuild(SqliteTaskQueueStore $store, ?int $now = null): ?self
    {
        $task = $store->latestByType(SqliteTaskQueueStore::REBUILD_READ_MODEL);
        if ($task === null || in_array((string) $task['status'], ['completed', 'failed', 'blocked'], true)) {
            return null;
        }
        $id = (int) $task['id'];
        $messages = array_map(static fn (array $event): string => (string) $event['message'], array_reverse($store->taskProgress($id, 40)));
        [$step, $done, $total] = self::currentStep($messages);
        $requested = strtotime((string) ($task['requested_at'] ?? ''));
        $elapsed = $requested === false ? 0 : max(0, ($now ?? time()) - $requested);

        return new self($step, $done, $total, $elapsed,
            self::secondsLeft($store->previousCompletedDuration(SqliteTaskQueueStore::REBUILD_READ_MODEL, $id), $elapsed), $id);
    }

    /**
     * The newest step a progress line names, with its count when it has one:
     * "Read model: index posts (12400/30000)." or "Read model: index commits...".
     *
     * @param list<string> $newestFirst
     * @return array{0: ?string, 1: ?int, 2: ?int}
     */
    public static function currentStep(array $newestFirst): array
    {
        foreach ($newestFirst as $message) {
            if (preg_match('#^Read model: ([a-z][a-z ]*?) \((\d+)/(\d+)\)\.$#', $message, $match) === 1) {
                return [$match[1], (int) $match[2], (int) $match[3]];
            }
            if (preg_match('#^Read model: ([a-z][a-z ]*?)\.\.\.$#', $message, $match) === 1) {
                return [$match[1], null, null];
            }
        }

        return [null, null, null];
    }

    /** Time left from the last finished rebuild's total; none once this one has run longer. */
    public static function secondsLeft(?int $previousSeconds, int $elapsedSeconds): ?int
    {
        if ($previousSeconds === null || $previousSeconds <= $elapsedSeconds) {
            return null;
        }

        return $previousSeconds - $elapsedSeconds;
    }

    /** "Index posts: 12,400 of 30,000", or just the step. */
    public function stepText(): ?string
    {
        if ($this->step === null) {
            return null;
        }
        $label = ucfirst($this->step);

        return $this->total === null ? $label : $label . ': ' . number_format((int) $this->done) . ' of ' . number_format($this->total);
    }

    /** "Started 4 minutes ago" (relative, so no time zone is needed). */
    public function startedText(): string
    {
        $minutes = intdiv($this->elapsedSeconds, 60);

        return match (true) {
            $minutes < 1 => 'Started less than a minute ago',
            $minutes === 1 => 'Started 1 minute ago',
            $minutes < 120 => 'Started ' . $minutes . ' minutes ago',
            default => 'Started ' . intdiv($minutes, 60) . ' hours ago',
        };
    }

    /** "About 3 minutes left", never seconds; null when there is no estimate. */
    public function timeLeftText(): ?string
    {
        if ($this->secondsLeft === null) {
            return null;
        }
        $minutes = (int) ceil($this->secondsLeft / 60);

        return match (true) {
            $minutes <= 1 => 'About a minute left',
            $minutes < 90 => 'About ' . $minutes . ' minutes left',
            default => 'About ' . (int) round($minutes / 60) . ' hours left',
        };
    }
}
