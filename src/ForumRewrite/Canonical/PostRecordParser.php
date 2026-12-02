<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

final class PostRecordParser
{
    private const REQUIRED_HEADERS = [
        'Post-ID',
        'Created-At',
        'Board-Tags',
    ];

    private const TASK_ROOT_HEADERS = [
        'Task-Status',
        'Task-Presentability-Impact',
        'Task-Implementation-Difficulty',
        'Task-Depends-On',
        'Task-Sources',
    ];

    /** Same limit as the composer's When box (EventPhraseReader::MAX_LENGTH). */
    public const EVENT_WHEN_MAX_LENGTH = 120;

    private const EVENT_HEADERS = [
        'Event-Date',
        'Event-Location',
        'Event-Link',
        'Event-Time',
        'Event-End-Date',
        'Event-When',
        'Event-End-Time',
    ];

    public function __construct(
        private readonly GenericTextRecordParser $parser = new GenericTextRecordParser(),
    ) {
    }

    public function parse(string $contents): PostRecord
    {
        $record = $this->parser->parse($contents);

        foreach (self::REQUIRED_HEADERS as $header) {
            if (!isset($record->headers[$header]) || $record->headers[$header] === '') {
                throw new CanonicalRecordParseException('Missing required post header: ' . $header);
            }
        }

        // A retraction's Target-ID tells posts from reactions by prefix, so posts may not take a reaction's.
        if (RemovalTarget::isReactionId($record->headers['Post-ID'])) {
            throw new CanonicalRecordParseException('Post-ID must not start with a reaction record prefix.');
        }

        $threadId = $record->headers['Thread-ID'] ?? null;
        $parentId = $record->headers['Parent-ID'] ?? null;
        $authorIdentityId = $record->headers['Author-Identity-ID'] ?? null;
        $threadType = $record->headers['Thread-Type'] ?? null;
        $createdAt = $this->parseCreatedAt($record->headers['Created-At']);

        $boardTags = array_values(array_filter(explode(' ', $record->headers['Board-Tags']), static fn (string $tag): bool => $tag !== ''));
        if ($boardTags === []) {
            throw new CanonicalRecordParseException('Board-Tags must include at least one tag.');
        }

        $isReply = $threadId !== null || $parentId !== null;
        if ($isReply && ($threadId === null || $parentId === null)) {
            throw new CanonicalRecordParseException('Replies must include both Thread-ID and Parent-ID.');
        }

        if ($isReply && $threadType !== null) {
            throw new CanonicalRecordParseException('Replies must not include Thread-Type.');
        }

        if ($isReply) {
            foreach (self::TASK_ROOT_HEADERS as $header) {
                if (isset($record->headers[$header])) {
                    throw new CanonicalRecordParseException('Replies must not include typed root header: ' . $header);
                }
            }

            foreach (['Imported-Score-Seed', 'Imported-Vote-Count-Seed'] as $header) {
                if (isset($record->headers[$header])) {
                    throw new CanonicalRecordParseException('Replies must not include typed root header: ' . $header);
                }
            }

            foreach (self::EVENT_HEADERS as $header) {
                if (isset($record->headers[$header])) {
                    throw new CanonicalRecordParseException('Replies must not include typed root header: ' . $header);
                }
            }
        }

        if ($authorIdentityId !== null && preg_match('/[^A-Za-z0-9._:-]/', $authorIdentityId)) {
            throw new CanonicalRecordParseException('Author-Identity-ID must be an ASCII token when present.');
        }

        $taskStatus = null;
        $taskPresentabilityImpact = null;
        $taskImplementationDifficulty = null;
        $taskDependsOn = [];
        $taskSources = [];

        [$importedScoreSeed, $importedVoteCountSeed] = $this->parseImportedSeeds(
            $record->headers['Imported-Score-Seed'] ?? null,
            $record->headers['Imported-Vote-Count-Seed'] ?? null,
        );

        if ($threadType !== null) {
            if ($isReply) {
                throw new CanonicalRecordParseException('Replies must not include typed root metadata.');
            }

            if ($threadType !== 'task') {
                throw new CanonicalRecordParseException('Unsupported Thread-Type: ' . $threadType);
            }

            foreach (['Task-Status', 'Task-Presentability-Impact', 'Task-Implementation-Difficulty'] as $header) {
                if (!isset($record->headers[$header]) || $record->headers[$header] === '') {
                    throw new CanonicalRecordParseException('Task roots must include ' . $header . '.');
                }
            }

            $taskStatus = $record->headers['Task-Status'];
            $taskPresentabilityImpact = $this->parseUnitDecimal($record->headers['Task-Presentability-Impact'], 'Task-Presentability-Impact');
            $taskImplementationDifficulty = $this->parseUnitDecimal($record->headers['Task-Implementation-Difficulty'], 'Task-Implementation-Difficulty');
            $taskDependsOn = $this->splitSpaceSeparated($record->headers['Task-Depends-On'] ?? '');
            $taskSources = $this->splitSemicolonSeparated($record->headers['Task-Sources'] ?? '');
        }

        $bodyFormat = $record->headers['Body-Format'] ?? null;
        if ($bodyFormat !== null && !in_array($bodyFormat, PostRecord::FORMATS, true)) {
            throw new CanonicalRecordParseException('Body-Format must be markdown or plain when present.');
        }

        $theme = $record->headers['Theme'] ?? null;
        if ($theme !== null && !self::isThemeValue($theme)) {
            throw new CanonicalRecordParseException('Theme must be a lowercase theme name or none when present.');
        }

        $agent = null;
        if (isset($record->headers['Agent'])) {
            $agent = match ($record->headers['Agent']) {
                'yes' => true,
                'no' => false,
                default => throw new CanonicalRecordParseException('Agent must be yes or no when present.'),
            };
        }

        $eventDate = isset($record->headers['Event-Date']) ? $this->parseEventDate($record->headers['Event-Date']) : null;
        $eventLocation = $record->headers['Event-Location'] ?? null;
        $eventLink = $record->headers['Event-Link'] ?? null;
        $eventTime = isset($record->headers['Event-Time']) ? $this->parseEventTime($record->headers['Event-Time']) : null;
        $eventEndDate = isset($record->headers['Event-End-Date']) ? $this->parseEventDate($record->headers['Event-End-Date'], 'Event-End-Date') : null;
        if ($eventEndDate !== null) {
            if ($eventDate === null) {
                throw new CanonicalRecordParseException('Event-End-Date requires Event-Date.');
            }
            if ($eventEndDate < $eventDate) {
                throw new CanonicalRecordParseException('Event-End-Date must not be before Event-Date.');
            }
        }
        $eventEndTime = isset($record->headers['Event-End-Time']) ? $this->parseEventTime($record->headers['Event-End-Time'], 'Event-End-Time') : null;
        if ($eventEndTime !== null && $eventTime === null) {
            throw new CanonicalRecordParseException('Event-End-Time requires Event-Time.');
        }
        $eventWhen = $record->headers['Event-When'] ?? null;
        if ($eventWhen !== null) {
            if ($eventDate === null) {
                throw new CanonicalRecordParseException('Event-When requires Event-Date.');
            }
            if (trim($eventWhen) === '' || mb_strlen($eventWhen) > self::EVENT_WHEN_MAX_LENGTH) {
                throw new CanonicalRecordParseException('Event-When must be 1 to ' . self::EVENT_WHEN_MAX_LENGTH . ' characters.');
            }
        }

        return new PostRecord(
            $record->headers['Post-ID'],
            $createdAt,
            $boardTags,
            $threadId,
            $parentId,
            $authorIdentityId,
            $record->headers['Subject'] ?? null,
            $threadType,
            $taskStatus,
            $taskPresentabilityImpact,
            $taskImplementationDifficulty,
            $taskDependsOn,
            $taskSources,
            $record->body,
            $importedScoreSeed,
            $importedVoteCountSeed,
            $eventDate,
            $eventLocation,
            $eventLink,
            $eventTime,
            AgentResponseMetadata::fromHeaders($record->headers, $parentId),
            $bodyFormat,
            $eventEndDate,
            $theme,
            $eventWhen,
            PortedSource::fromHeaders($record->headers),
            $eventEndTime,
            $agent,
        );
    }

    public static function isThemeValue(string $value): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $value) === 1;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function parseImportedSeeds(?string $scoreValue, ?string $voteCountValue): array
    {
        if ($scoreValue === null && $voteCountValue === null) {
            return [null, null];
        }

        if ($scoreValue === null || $voteCountValue === null) {
            throw new CanonicalRecordParseException('Imported-Score-Seed and Imported-Vote-Count-Seed must both be present or both absent.');
        }

        if (!preg_match('/^-?\d+$/', $scoreValue)) {
            throw new CanonicalRecordParseException('Imported-Score-Seed must be an integer.');
        }

        if (!preg_match('/^\d+$/', $voteCountValue)) {
            throw new CanonicalRecordParseException('Imported-Vote-Count-Seed must be a non-negative integer.');
        }

        return [(int) $scoreValue, (int) $voteCountValue];
    }

    private function parseCreatedAt(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value) !== 1) {
            throw new CanonicalRecordParseException('Created-At must use RFC 3339 UTC format like 2026-04-13T12:34:56Z.');
        }

        try {
            $timestamp = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new CanonicalRecordParseException('Created-At must be a valid UTC timestamp.');
        }

        if ($timestamp->format('Y-m-d\TH:i:s\Z') !== $value) {
            throw new CanonicalRecordParseException('Created-At must be a valid UTC timestamp.');
        }

        return $value;
    }

    private function parseEventDate(string $value, string $header = 'Event-Date'): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new CanonicalRecordParseException($header . ' must use the format YYYY-MM-DD like 2026-11-01.');
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new CanonicalRecordParseException($header . ' must be a valid calendar date.');
        }

        if ($date->format('Y-m-d') !== $value) {
            throw new CanonicalRecordParseException($header . ' must be a valid calendar date.');
        }

        return $value;
    }

    private function parseEventTime(string $value, string $header = 'Event-Time'): string
    {
        if (preg_match('/^\d{2}:\d{2}$/', $value) !== 1) {
            throw new CanonicalRecordParseException($header . ' must use 24-hour HH:MM format like 19:00.');
        }

        $time = \DateTimeImmutable::createFromFormat('!H:i', $value);
        if ($time === false || $time->format('H:i') !== $value) {
            throw new CanonicalRecordParseException($header . ' must be a valid 24-hour time.');
        }

        return $value;
    }

    private function parseUnitDecimal(string $value, string $header): float
    {
        if (!preg_match('/^(0(\.\d+)?|1(\.0+)?)$/', $value)) {
            throw new CanonicalRecordParseException($header . ' must be a decimal from 0 to 1.');
        }

        return (float) $value;
    }

    /**
     * @return string[]
     */
    private function splitSpaceSeparated(string $value): array
    {
        return array_values(array_filter(explode(' ', trim($value)), static fn (string $item): bool => $item !== ''));
    }

    /**
     * @return string[]
     */
    private function splitSemicolonSeparated(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(';', $value)), static fn (string $item): bool => $item !== ''));
    }
}
