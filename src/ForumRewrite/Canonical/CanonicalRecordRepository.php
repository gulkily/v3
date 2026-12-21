<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

use ForumRewrite\Security\ReactionSignature;

final class CanonicalRecordRepository
{
    /** @var array<string,string> */
    private array $legacyPostCreatedAtByPath = [];

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly PostRecordParser $postParser = new PostRecordParser(),
        private readonly IdentityBootstrapRecordParser $identityParser = new IdentityBootstrapRecordParser(),
        private readonly PublicKeyRecordParser $publicKeyParser = new PublicKeyRecordParser(),
        private readonly ApprovalSeedRecordParser $approvalSeedParser = new ApprovalSeedRecordParser(),
        private readonly ThreadLabelRecordParser $threadLabelParser = new ThreadLabelRecordParser(),
        private readonly ThreadSubjectRecordParser $threadSubjectParser = new ThreadSubjectRecordParser(),
        private readonly PostAuthorRecordParser $postAuthorParser = new PostAuthorRecordParser(),
        private readonly PostReactionRecordParser $postReactionParser = new PostReactionRecordParser(),
        private readonly PostRetractionRecordParser $postRetractionParser = new PostRetractionRecordParser(),
        private readonly FeatureFlagChangeRecordParser $featureFlagChangeParser = new FeatureFlagChangeRecordParser(),
        private readonly OperatorGrantRecordParser $operatorGrantParser = new OperatorGrantRecordParser(),
        private readonly AttributionCutoffRecordParser $attributionCutoffParser = new AttributionCutoffRecordParser(),
        private readonly InstancePublicRecordParser $instanceParser = new InstancePublicRecordParser(),
        private readonly SiteFeatureFlagsRecordParser $featureFlagsParser = new SiteFeatureFlagsRecordParser(),
        private readonly bool $requireLegacyTimestampMetadata = false,
        private readonly ?string $signatureKeyFallbackRoot = null,
        private readonly bool $allowLegacyFilesystemTimestamp = true,
    ) {
    }

    public function loadPost(string $relativePath): PostRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/posts/');
        $relativePath = $this->resolvePostPath($relativePath);
        $contents = $this->read($relativePath);

        try {
            $record = $this->postParser->parse($contents);
        } catch (CanonicalRecordParseException $exception) {
            if ($exception->getMessage() !== 'Missing required post header: Created-At') {
                throw $exception;
            }

            $legacyCreatedAt = LegacyPostTimestamp::resolve($this->repositoryRoot, $relativePath, $contents);
            if ($legacyCreatedAt === null && !$this->requireLegacyTimestampMetadata) {
                $legacyCreatedAt = $this->resolveLegacyPostCreatedAt($relativePath);
            }
            if ($legacyCreatedAt === null) {
                throw $exception;
            }

            $record = $this->postParser->parse($this->withCreatedAtHeader($contents, $legacyCreatedAt));
        }

        if (!$this->isAllowedPostPath($relativePath, $record)) {
            throw new CanonicalRecordParseException('Post record path must match Post-ID.');
        }

        return $record;
    }

    /**
     * Preloads creation timestamps for legacy posts that lack `Created-At`.
     * A rebuild can parse many such records, so one history walk avoids
     * starting a separate `git log --follow` process for every legacy post.
     * Paths whose history includes a rename are intentionally left to the
     * existing per-path `--follow` fallback.
     *
     * @param list<string> $relativePaths
     */
    public function preloadLegacyPostCreatedAts(array $relativePaths): void
    {
        if ($relativePaths === [] || !is_dir($this->repositoryRoot . '/.git')) {
            return;
        }

        $requestedPaths = array_fill_keys($relativePaths, true);
        $command = sprintf(
            'git -C %s log --find-renames --diff-filter=A --format=%s --name-status -- records/posts 2>/dev/null',
            escapeshellarg($this->repositoryRoot),
            escapeshellarg('%aI%x1f'),
        );
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            return;
        }

        $createdAt = null;
        foreach ($output as $line) {
            if (str_ends_with($line, "\x1f")) {
                $createdAt = $this->normalizeLegacyPostCreatedAt(substr($line, 0, -1));
                continue;
            }

            if ($createdAt === null || !str_starts_with($line, "A\t")) {
                continue;
            }

            $relativePath = substr($line, 2);
            if (!isset($requestedPaths[$relativePath])) {
                continue;
            }

            // Git returns newest commits first; retain the oldest add event.
            $this->legacyPostCreatedAtByPath[$relativePath] = $createdAt;
        }
    }

    private function resolvePostPath(string $relativePath): string
    {
        if (is_file($this->repositoryRoot . '/' . $relativePath)) {
            return $relativePath;
        }

        if (preg_match('#^records/posts/([^/]+)\.txt$#', $relativePath, $matches) !== 1) {
            return $relativePath;
        }

        foreach (CanonicalPathResolver::postCandidates($matches[1]) as $candidate) {
            if (is_file($this->repositoryRoot . '/' . $candidate)) {
                return $candidate;
            }
        }

        return $relativePath;
    }

    private function isAllowedPostPath(string $relativePath, PostRecord $record): bool
    {
        if ($relativePath === CanonicalPathResolver::post($record->postId)) {
            return true;
        }

        return $relativePath === CanonicalPathResolver::datedPost($record->postId, $record->createdAt);
    }

    public function loadIdentity(string $relativePath): IdentityBootstrapRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/identity/');
        $record = $this->identityParser->parse($this->read($relativePath));

        $expectedPath = CanonicalPathResolver::identity(substr($record->identityId, strlen('openpgp:')));
        if ($relativePath !== $expectedPath) {
            throw new CanonicalRecordParseException('Identity record path must match Identity-ID.');
        }

        return $record;
    }

    public function loadPublicKey(string $relativePath): PublicKeyRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/public-keys/');

        $fileName = basename($relativePath);
        if (!preg_match('/^openpgp-([A-Fa-f0-9]+)\.asc$/', $fileName, $matches)) {
            throw new CanonicalRecordParseException('Public key path must use the canonical OpenPGP filename shape.');
        }

        return $this->publicKeyParser->parse($this->read($relativePath), strtoupper($matches[1]));
    }

    public function loadInstancePublic(string $relativePath): InstancePublicRecord
    {
        if ($relativePath !== CanonicalPathResolver::instancePublic()) {
            throw new CanonicalRecordParseException('Instance public record path must be records/instance/public.txt.');
        }

        return $this->instanceParser->parse($this->read($relativePath));
    }

    public function loadFeatureFlags(string $relativePath): SiteFeatureFlagsRecord
    {
        if ($relativePath !== CanonicalPathResolver::featureFlags()) {
            throw new CanonicalRecordParseException('Site feature flags record path must be records/instance/feature-flags.txt.');
        }

        if (!is_file($this->repositoryRoot . '/' . $relativePath)) {
            return SiteFeatureFlagsRecord::empty();
        }

        return $this->featureFlagsParser->parse($this->read($relativePath));
    }

    public function loadApprovalSeed(string $relativePath): ApprovalSeedRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/approval-seeds/');
        $record = $this->approvalSeedParser->parse($this->read($relativePath));

        $expectedPath = CanonicalPathResolver::approvalSeed(substr($record->approvedIdentityId, strlen('openpgp:')));
        if ($relativePath !== $expectedPath) {
            throw new CanonicalRecordParseException('Approval seed record path must match Approved-Identity-ID.');
        }

        return $record;
    }

    public function loadThreadLabel(string $relativePath): ThreadLabelRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/thread-labels/');
        $contents = $this->read($relativePath);
        $record = $this->threadLabelParser->parse($contents);

        $expectedPath = CanonicalPathResolver::threadLabel($record->recordId);
        if ($relativePath !== $expectedPath) {
            throw new CanonicalRecordParseException('Thread-label record path must match Record-ID.');
        }

        if (ReactionSignature::status($this->repositoryRoot, $relativePath, $contents, $record->authorIdentityId, $this->signatureKeyFallbackRoot) === 'invalid') {
            throw new CanonicalRecordParseException('Invalid reaction signature: ' . $relativePath);
        }
        return $record;
    }

    public function loadPostFormat(string $relativePath): PostFormatRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/post-formats/');
        $record = (new PostFormatRecordParser())->parse($this->read($relativePath));
        if ($relativePath !== CanonicalPathResolver::postFormat($record->recordId)) {
            throw new CanonicalRecordParseException('Post-format record path must match Record-ID.');
        }

        return $record;
    }

    /** @return list<PostFormatRecord> every readable format change for one post, oldest first */
    public function loadPostFormatsFor(string $postId): array
    {
        $records = [];
        foreach (glob($this->repositoryRoot . '/records/post-formats/' . PostFormatRecordParser::RECORD_ID_PREFIX . $postId . '-*.txt') ?: [] as $path) {
            try {
                $record = $this->loadPostFormat(substr($path, strlen($this->repositoryRoot) + 1));
            } catch (CanonicalRecordParseException) {
                continue;
            }
            if ($record->postId === $postId) {
                $records[] = $record;
            }
        }

        return $records;
    }

    public function loadThreadSubject(string $relativePath): ThreadSubjectRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/thread-subjects/');
        $record = $this->threadSubjectParser->parse($this->read($relativePath));

        $expectedPath = CanonicalPathResolver::threadSubject($record->recordId);
        if ($relativePath !== $expectedPath) {
            throw new CanonicalRecordParseException('Thread-subject record path must match Record-ID.');
        }

        return $record;
    }

    public function loadPostAuthor(string $relativePath): PostAuthorRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/post-authors/');
        $record = $this->postAuthorParser->parse($this->read($relativePath));

        if ($relativePath !== CanonicalPathResolver::postAuthor($record->recordId)) {
            throw new CanonicalRecordParseException('Post-author record path must match Record-ID.');
        }

        return $record;
    }

    public function loadPostReaction(string $relativePath): PostReactionRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/post-reactions/');
        $contents = $this->read($relativePath);
        $record = $this->postReactionParser->parse($contents);

        $expectedPath = CanonicalPathResolver::postReaction($record->recordId);
        if ($relativePath !== $expectedPath) {
            throw new CanonicalRecordParseException('Post-reaction record path must match Record-ID.');
        }

        if (ReactionSignature::status($this->repositoryRoot, $relativePath, $contents, $record->authorIdentityId, $this->signatureKeyFallbackRoot) === 'invalid') {
            throw new CanonicalRecordParseException('Invalid reaction signature: ' . $relativePath);
        }
        return $record;
    }

    public function loadPostRetraction(string $relativePath): PostRetractionRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/post-retractions/');
        if (!preg_match('#^records/post-retractions/post-retraction-([A-Za-z0-9][A-Za-z0-9._-]*)\.txt$#D', $relativePath, $match)) {
            throw new CanonicalRecordParseException('Post-retraction record path must match Record-ID.');
        }
        $accepted = AcceptedRetraction::read($this->repositoryRoot, $match[1]);
        if ($accepted === null) throw new CanonicalRecordParseException('Retraction lacks local acceptance evidence.');
        $request = $this->postRetractionParser->parse($accepted['signed_request']);
        return new PostRetractionRecord($request->recordId, $request->createdAt, $request->postId, $request->operation,
            $request->authorIdentityId, $request->actorIdentityId, $request->classification, true, $accepted['attribution']);
    }

    public function loadOperatorGrant(string $relativePath): OperatorGrantRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/operator-grants/');
        $record = $this->operatorGrantParser->parse($this->read($relativePath));
        if ($relativePath !== CanonicalPathResolver::operatorGrant($record->recordId)) {
            throw new CanonicalRecordParseException('Operator grant record path must match Record-ID.');
        }

        return $record;
    }

    public function loadFeatureFlagChange(string $relativePath): FeatureFlagChangeRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/feature-flag-changes/');
        $record = $this->featureFlagChangeParser->parse($this->read($relativePath));

        if ($relativePath !== CanonicalPathResolver::featureFlagChange($record->recordId)) {
            throw new CanonicalRecordParseException('Feature-flag change record path must match Record-ID.');
        }

        return $record;
    }

    public function loadAttributionCutoff(string $relativePath): AttributionCutoffRecord
    {
        $this->assertPathIsWithinFamily($relativePath, 'records/attribution-cutoffs/');
        $record = $this->attributionCutoffParser->parse($this->read($relativePath));

        if ($relativePath !== CanonicalPathResolver::attributionCutoff($record->recordId)) {
            throw new CanonicalRecordParseException('Attribution cutoff record path must match Record-ID.');
        }

        return $record;
    }

    private function read(string $relativePath): string
    {
        $path = $this->repositoryRoot . '/' . ltrim($relativePath, '/');
        if (!is_file($path)) {
            throw new CanonicalRecordParseException('Unable to read canonical record: ' . $relativePath);
        }
        $contents = RecordLimits::read($path);
        if ($contents === false) {
            throw new CanonicalRecordParseException('Unable to read canonical record: ' . $relativePath);
        }

        return $contents;
    }

    private function resolveLegacyPostCreatedAt(string $relativePath): ?string
    {
        $gitCreatedAt = $this->resolveLegacyPostCreatedAtFromGit($relativePath);
        if ($gitCreatedAt !== null) {
            return $gitCreatedAt;
        }

        if (!$this->allowLegacyFilesystemTimestamp) {
            return null;
        }

        $path = $this->repositoryRoot . '/' . ltrim($relativePath, '/');
        $mtime = @filemtime($path);
        if ($mtime !== false && $mtime > 0) {
            return gmdate('Y-m-d\TH:i:s\Z', $mtime);
        }

        return null;
    }

    private function resolveLegacyPostCreatedAtFromGit(string $relativePath): ?string
    {
        if (array_key_exists($relativePath, $this->legacyPostCreatedAtByPath)) {
            return $this->legacyPostCreatedAtByPath[$relativePath];
        }

        if (!is_dir($this->repositoryRoot . '/.git')) {
            return null;
        }

        $command = sprintf(
            'git -C %s log --diff-filter=A --follow --format=%%aI -- %s 2>/dev/null',
            escapeshellarg($this->repositoryRoot),
            escapeshellarg($relativePath)
        );
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            return null;
        }

        $lines = array_values(array_filter(array_map('trim', $output), static fn (string $line): bool => $line !== ''));
        if ($lines === []) {
            return null;
        }

        $value = $lines[array_key_last($lines)];

        return $this->normalizeLegacyPostCreatedAt($value);
    }

    private function normalizeLegacyPostCreatedAt(string $value): ?string
    {
        try {
            $timestamp = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        return $timestamp
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }

    private function withCreatedAtHeader(string $contents, string $createdAt): string
    {
        $separator = strpos($contents, "\n");
        if ($separator === false) {
            throw new CanonicalRecordParseException('Canonical text record must contain at least one header.');
        }

        return substr($contents, 0, $separator + 1)
            . 'Created-At: ' . $createdAt . "\n"
            . substr($contents, $separator + 1);
    }

    private function assertPathIsWithinFamily(string $relativePath, string $expectedPrefix): void
    {
        if (!str_starts_with($relativePath, $expectedPrefix)) {
            throw new CanonicalRecordParseException('Canonical record path is outside the expected family: ' . $relativePath);
        }
    }
}
