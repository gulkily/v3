<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

final class PostAuthorRecordParser
{
    private const REQUIRED_HEADERS = [
        'Record-ID',
        'Created-At',
        'Target-Post-ID',
        'Assigned-Identity-ID',
        'Assigned-Username',
        'Author-Identity-ID',
        'Source-Post-ID',
        'Source-Post-SHA256',
    ];

    public function __construct(
        private readonly GenericTextRecordParser $parser = new GenericTextRecordParser(),
    ) {
    }

    public function parse(string $contents): PostAuthorRecord
    {
        $record = $this->parser->parse($contents);
        foreach (self::REQUIRED_HEADERS as $header) {
            if (!isset($record->headers[$header]) || $record->headers[$header] === '') {
                throw new CanonicalRecordParseException('Missing required post-author header: ' . $header);
            }
        }
        $headers = $record->headers;

        $createdAt = $headers['Created-At'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $createdAt) !== 1 || strtotime($createdAt) === false
            || gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($createdAt)) !== $createdAt) {
            throw new CanonicalRecordParseException('Created-At must use RFC 3339 UTC format like 2026-04-13T12:34:56Z.');
        }
        foreach (['Assigned-Identity-ID', 'Author-Identity-ID'] as $header) {
            if (preg_match('/^openpgp:[a-f0-9]{40}$/D', $headers[$header]) !== 1) {
                throw new CanonicalRecordParseException($header . ' must use the retained lowercase OpenPGP identity form.');
            }
        }
        foreach (['Target-Post-ID', 'Source-Post-ID'] as $header) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,200}$/D', $headers[$header]) !== 1) {
                throw new CanonicalRecordParseException($header . ' must be a post ID.');
            }
        }
        if (preg_match('/^[a-f0-9]{64}$/D', $headers['Source-Post-SHA256']) !== 1) {
            throw new CanonicalRecordParseException('Source-Post-SHA256 must be a lowercase SHA-256.');
        }

        return new PostAuthorRecord(
            $headers['Record-ID'],
            $createdAt,
            $headers['Target-Post-ID'],
            $headers['Assigned-Identity-ID'],
            $headers['Assigned-Username'],
            $headers['Author-Identity-ID'],
            $headers['Source-Post-ID'],
            $headers['Source-Post-SHA256'],
            $headers['Reason'] ?? null,
            $record->body,
        );
    }
}
