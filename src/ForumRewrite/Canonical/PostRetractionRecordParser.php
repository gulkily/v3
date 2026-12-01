<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

final class PostRetractionRecordParser
{
    public const RECORD_ID_PREFIX = 'post-retraction-';

    private const REQUIRED_HEADERS = [
        'Record-ID',
        'Created-At',
        'Operation',
        'Author-Identity-ID',
    ];

    public function __construct(
        private readonly GenericTextRecordParser $parser = new GenericTextRecordParser(),
    ) {
    }

    public function parse(string $contents): PostRetractionRecord
    {
        $record = $this->parser->parse($contents);

        foreach (self::REQUIRED_HEADERS as $header) {
            if (!isset($record->headers[$header]) || $record->headers[$header] === '') {
                throw new CanonicalRecordParseException('Missing required post-retraction header: ' . $header);
            }
        }

        if ($record->body !== '') {
            throw new CanonicalRecordParseException('Post-retraction record must not carry a body.');
        }

        if ($record->headers['Operation'] !== 'retract') {
            throw new CanonicalRecordParseException('Post-retraction Operation must be retract in V1.');
        }

        // The target is named by Target-ID, or by Post-ID in requests signed before the rename.
        $target = RemovalTarget::fromHeaders($record->headers);
        $postId = $target['id'];
        $targetHeader = $target['legacy'] ? RemovalTarget::LEGACY_ID : RemovalTarget::ID;
        if ($target['legacy'] && RemovalTarget::isReactionId($postId)) {
            throw new CanonicalRecordParseException('A reaction can be retracted only with Target-ID.');
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $postId) !== 1) {
            throw new CanonicalRecordParseException('Post-retraction ' . $targetHeader . ' is not a valid identifier.');
        }

        if ($record->headers['Record-ID'] !== self::RECORD_ID_PREFIX . $postId) {
            throw new CanonicalRecordParseException('Post-retraction Record-ID must be derived from ' . $targetHeader . '.');
        }

        $authorIdentityId = $record->headers['Author-Identity-ID'];
        $guestTarget = $authorIdentityId === PostRetractionRecord::GUEST_AUTHOR;
        if (!$guestTarget && preg_match('/^openpgp:[a-f0-9]{40}$/', $authorIdentityId) !== 1) {
            throw new CanonicalRecordParseException('Author-Identity-ID must use the retained lowercase OpenPGP identity form.');
        }

        $actor = $record->headers['Actor-Identity-ID'] ?? null;
        $classification = $record->headers['Retraction-Class'] ?? 'author';
        if ($actor !== null || isset($record->headers['Retraction-Class'])) {
            if ($actor === null || preg_match('/^openpgp:[a-f0-9]{40}$/D', $actor) !== 1
                || !in_array($classification, ['author', 'operator'], true)
                || ($classification === 'author') !== ($actor === $authorIdentityId)) {
                throw new CanonicalRecordParseException('Invalid retraction actor or classification.');
            }
        }
        if ($guestTarget && ($actor === null || $classification !== 'operator')) {
            throw new CanonicalRecordParseException('Only an operator retraction may name a guest author.');
        }

        return new PostRetractionRecord(
            $record->headers['Record-ID'],
            $this->parseCreatedAt($record->headers['Created-At']),
            $postId,
            $record->headers['Operation'],
            $authorIdentityId,
            $actor,
            $classification,
        );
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
}
