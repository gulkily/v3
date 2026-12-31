<?php

declare(strict_types=1);

namespace ForumRewrite\Write;

use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\CanonicalPathResolver;
use ForumRewrite\Canonical\AcceptedRetraction;
use ForumRewrite\Canonical\AttributionCutoffRecordParser;
use ForumRewrite\Canonical\FeatureFlagChangeRecordParser;
use ForumRewrite\Canonical\OperatorGrantRecordParser;
use ForumRewrite\Canonical\IdentityBootstrapRecordParser;
use ForumRewrite\Canonical\InvitationRecordParser;
use ForumRewrite\Canonical\LegacyReactionHeaders;
use ForumRewrite\Canonical\PostRecord;
use ForumRewrite\Canonical\PostRecordParser;
use ForumRewrite\Canonical\PostReactionRecordParser;
use ForumRewrite\Canonical\PostRetractionRecordParser;
use ForumRewrite\Canonical\RemovalTarget;
use ForumRewrite\Canonical\ReactionRecordParser;
use ForumRewrite\Canonical\RecordReceipt;
use ForumRewrite\Canonical\RetractedPosts;
use ForumRewrite\Canonical\SiteFeatureFlagsRecordParser;
use ForumRewrite\Canonical\ThreadLabelRecordParser;
use ForumRewrite\Canonical\ThreadSubjectRecordParser;
use ForumRewrite\Security\TitleDirectiveAuthority;
use ForumRewrite\Support\TitleDirective;
use ForumRewrite\Canonical\PostAuthorRecordParser;
use ForumRewrite\ReadModel\PostAuthorState;
use ForumRewrite\Security\PostAuthorDirectiveAuthority;
use ForumRewrite\Support\PostAuthorDirective;
use PDO;
use ForumRewrite\Qdb\QdbModeration;
use ForumRewrite\Qdb\QdbQuoteNumbers;
use ForumRewrite\Qdb\QdbVoteCaptionCatalog;
use ForumRewrite\Qdb\QdbVoteScoringPolicy;
use ForumRewrite\SiteConfig;
use ForumRewrite\TagScore;
use ForumRewrite\ReadModel\AgentAccount;
use ForumRewrite\ReadModel\IncrementalReadModelUpdater;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\ReadModel\ReadModelCandidateBuilder;
use ForumRewrite\ReadModel\ReadModelCandidatePromoter;
use ForumRewrite\ReadModel\ReadModelConnection;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\ReadModel\PendingWriteUpdate;
use ForumRewrite\ReadModel\ReadModelStaleMarker;
use ForumRewrite\Invitation\InvitationLedger;
use ForumRewrite\Invitation\InvitationToken;
use ForumRewrite\Support\ExecutionLock;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\Tagsets;
use ForumRewrite\Canonical\TagsetsChangeRecord;
use ForumRewrite\Canonical\TagsetsChangeRecordParser;
use ForumRewrite\Support\UnicodeTextPolicy;
use ForumRewrite\Security\ApprovalPolicy;
use ForumRewrite\Security\AttributionCutoff;
use ForumRewrite\ReadModel\VerifiedAttribution;
use ForumRewrite\Security\ApprovalAcceptance;
use ForumRewrite\Security\OpenPgpKeyInspector;
use ForumRewrite\Security\OpenPgpSignatureVerifier;
use ForumRewrite\SiteProfileRegistry;
use RuntimeException;
use ForumRewrite\Security\KeyRetirement;
use ForumRewrite\Security\KeyBootstrapReplay;
use ForumRewrite\Security\KeyRetirementPolicy;
use ForumRewrite\Security\PrivateAccessConfirmation;
use ForumRewrite\Security\ReactionSignature;
use ForumRewrite\Security\PrivateAccessConfirmationPolicy;
use ForumRewrite\Security\PrivateKeyAccess;
use ForumRewrite\Images\ImageReference;
use ForumRewrite\Images\ImageStore;

class LocalWriteService
{
    private const HIDDEN_BOOTSTRAP_BOARD_TAGS = 'identity internal';
    /** Seconds a signed reaction's Created-At may differ from the server clock before it gets a receipt. */
    private const SIGNED_REACTION_CLOCK_WINDOW = 300;
    /** Seconds a signed post's Created-At may differ from the server clock before it gets a receipt. */
    private const SIGNED_POST_CLOCK_WINDOW = 600;

    /** @var (callable():void)|null */
    private $enqueueOfflineSnapshotPublication;
    /** @var (callable(string): void)|null called with a new post's ID after its write lock is released */
    private $onPostPublished;
    private $enqueueRetractionSweep;
    /** What readModelNotCurrentReason() says for a readable read model that is marked stale. */
    private const STALE_MARKER_PRESENT = 'stale marker present';
    /** @var (callable(): void)|null asks the task queue for a read-model worker */
    private $requestReadModelUpdate;
    /** Set when this write left its read-model update to a worker. */
    private bool $readModelUpdatePending = false;
    private ?string $lastRetractionUpdateError = null;
    /** @var list<array<string, string>|null> markers this write caught up itself; their pages are cleared after the lock */
    private array $caughtUpInWrite = [];
    /** @var array<string,int|string> */
    private array $identityUpdateMetrics = [];

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $databasePath,
        private readonly string $artifactRoot,
        private readonly CanonicalRecordRepository $canonicalRepository,
        private readonly OpenPgpKeyInspector $keyInspector = new OpenPgpKeyInspector(),
        private readonly OpenPgpSignatureVerifier $signatureVerifier = new OpenPgpSignatureVerifier(),
        private readonly FeatureFlagEvaluator $featureFlags = new FeatureFlagEvaluator(),
        private readonly array $additionalArtifactRoots = [],
        ?callable $enqueueOfflineSnapshotPublication = null,
        ?callable $enqueueRetractionSweep = null,
        ?callable $onPostPublished = null,
        ?callable $requestReadModelUpdate = null,
    ) {
        $this->requestReadModelUpdate = $requestReadModelUpdate;
        $this->enqueueOfflineSnapshotPublication = $enqueueOfflineSnapshotPublication;
        $this->enqueueRetractionSweep = $enqueueRetractionSweep;
        $this->onPostPublished = $onPostPublished;
        Tagsets::useRepository($repositoryRoot);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function createThread(array $input): array
    {
        return $this->createThreadForAuthoringMode($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function createQuote(array $input): array
    {
        return $this->createThreadForAuthoringMode($input, true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function createThreadForAuthoringMode(array $input, bool $isQdbQuote): array
    {
        return $this->withTimedWriteLock(function () use ($input, $isQdbQuote): array {
            $this->assertWritableRepository();
            if ($isQdbQuote) {
                $this->assertQdbQuoteAuthoring();
            }
            $this->assertEventSupportAllowsInput($input);
            $timings = [];
            $totalStartedAt = hrtime(true);
            $postId = $this->mintThreadPostId($isQdbQuote);
            $boardTags = $this->normalizeBoardTags($this->boardTagsInput($input));
            $subject = $this->normalizeAuthoredLine((string) ($input['subject'] ?? ''), 'subject');
            $body = $this->normalizeAuthoredBody((string) ($input['body'] ?? ''), 'body');
            if (!empty($input['image']) || str_contains($body, ImageReference::PREFIX)) {
                throw new RuntimeException('Image attachments require signed publication by an approved member.');
            }
            if (!empty($input['audio']) || str_contains($body, \ForumRewrite\Audio\AudioReference::PREFIX)) {
                throw new RuntimeException('Audio attachments require signed publication by an approved member.');
            }
            $authorIdentityId = $this->resolveAuthorIdentityId($input);
            $createdAt = $this->canonicalTimestampNow();
            $eventDate = $this->normalizeEventDate((string) ($input['event_date'] ?? ''));
            $eventLocation = $this->normalizeAuthoredLine((string) ($input['event_location'] ?? ''), 'event_location');
            $eventLink = $this->normalizeAuthoredLine((string) ($input['event_link'] ?? ''), 'event_link');
            $eventTime = $this->normalizeEventTime((string) ($input['event_time'] ?? ''));
            $eventEndDate = $this->normalizeEventEndDate((string) ($input['event_end_date'] ?? ''), $eventDate);
            $eventWhen = $this->normalizeEventWhen($input, $eventDate);
            $eventEndTime = $this->normalizeEventEndTime((string) ($input['event_end_time'] ?? ''), $eventTime);

            $bodyFormat = $this->normalizeBodyFormat($input, $isQdbQuote ? PostRecord::FORMAT_PLAIN : PostRecord::FORMAT_MARKDOWN);
            $attemptId = !$isQdbQuote && $authorIdentityId === null ? $this->composeAttemptPostId('thread', $input) : null;
            if ($attemptId !== null) {
                $postId = $attemptId;
                $createdAt = $this->composeAttemptCreatedAt($postId) ?? $createdAt;
            }
            $contents = $this->buildThreadPostRecord($postId, $createdAt, $boardTags, $subject, $body, $authorIdentityId, $eventDate, $eventLocation, $eventLink, $eventTime, $bodyFormat, $eventEndDate, $this->normalizeTheme($input), $eventWhen, $eventEndTime);

            $record = (new PostRecordParser())->parse($contents);
            $recordPath = $attemptId !== null ? CanonicalPathResolver::post($postId) : CanonicalPathResolver::datedPost($postId, $createdAt);
            if ($attemptId !== null && ($replay = $this->replayComposeAttempt($record, $recordPath, $contents)) !== null) {
                $this->invalidator()->invalidateBoardThread($postId);
                return $replay;
            }
            $threadLabels = $this->extractThreadLabelsFromBody($body);
            $labelRecordPath = null;
            $phaseStartedAt = hrtime(true);
            $this->writeFile($recordPath, $contents);
            if ($threadLabels !== []) {
                [$labelRecordPath, $labelContents] = $this->buildReactionRecord(ReactionRecordParser::THREAD, $postId, $threadLabels, $authorIdentityId, $createdAt, sourcePostId: $postId, sourcePostSha256: hash('sha256', $contents));
                $this->writeFile($labelRecordPath, $labelContents);
            }
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);
            $phaseStartedAt = hrtime(true);
            $writtenPaths = [$recordPath];
            if ($labelRecordPath !== null) {
                $writtenPaths[] = $labelRecordPath;
            }
            $commitResult = $this->commitCanonicalWrite($writtenPaths, 'Create thread ' . $postId);
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];
            $timings = array_merge($timings, $this->synchronizePostDerivedState($record, $commitSha, $labelRecordPath !== null));
            $phaseStartedAt = hrtime(true);
            $this->invalidator()->invalidateBoardThread($postId);
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $postId,
                'fastmod_new_post' => true,
                'commit_sha' => $commitSha,
                'timings' => $timings,
            ];
        }, true);
    }

    /**
     * Writes a ported thread (docs/concepts/ported_thread.md): the root, every comment as a
     * reply under its parent, and a #ported label, all in one commit. Porting a source again adds
     * only the comments its thread doesn't hold yet (matched by source address), under their parents.
     *
     * @return array{status:string, thread_id:string, existing:bool, post_count:int, commit_sha?:string, timings?:array<string, float>}
     */
    public function createPortedThread(\ForumRewrite\Port\PortFile $port, string $porterIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($port, $porterIdentityId): array {
            $this->assertWritableRepository();
            $totalStartedAt = hrtime(true);
            $root = $port->root();
            $rootSource = $port->itemAddress($root->id);
            $existing = \ForumRewrite\Port\PortedThreadLookup::find($this->readModelPdo(), $port);
            $known = $existing['known'] ?? [];
            if ($existing !== null && \ForumRewrite\Port\PortedThreadLookup::newItemCount($port, $known) === 0) {
                return ['status' => 'ok', 'thread_id' => $existing['thread_id'], 'existing' => true, 'post_count' => 0];
            }

            $createdAt = $this->canonicalTimestampNow();
            $threadId = $existing['thread_id'] ?? $this->generateRecordId('thread');
            // One random part and a counter keep the replies' file names in port order, so a rebuild keeps it.
            $stamp = gmdate('YmdHis');
            $run = bin2hex(random_bytes(2));
            $postIds = [$root->id => $threadId];
            $paths = [];
            $records = [];
            foreach ($port->items as $index => $item) {
                $isRoot = $index === 0;
                if (isset($known[$port->itemAddress($item->id)])) {
                    $postIds[$item->id] = $known[$port->itemAddress($item->id)];
                    continue;
                }
                $postId = $isRoot ? $threadId : sprintf('reply-%s-%s%04x', $stamp, $run, $index);
                $postIds[$item->id] = $postId;
                $ported = 'Ported-From: ' . $port->itemAddress($item->id) . "\n"
                    . 'Ported-Author: ' . $item->author . "\n"
                    . 'Ported-Created-At: ' . $item->createdAt . "\n"
                    . 'Ported-By: ' . $porterIdentityId . "\n";
                if ($isRoot) {
                    $subject = $this->portedLine($port->threadTitle !== '' ? $port->threadTitle : $item->title);
                    $context = $item->title !== '' ? ($item->link !== '' ? $item->link : '') : $port->threadTitle . "\n" . $port->threadLink;
                    $body = $this->portedBody(trim($context . "\n\n" . $item->text));
                    $contents = "Post-ID: {$threadId}\nCreated-At: {$createdAt}\nBoard-Tags: general\n"
                        . ($subject !== '' ? "Subject: {$subject}\n" : '') . $ported
                        . ($port->format === \ForumRewrite\Port\PortFile::FORMAT ? "Theme: ochre\n" : '') . "Body-Format: plain\n\n{$body}";
                } else {
                    $body = $this->portedBody($item->text);
                    $contents = "Post-ID: {$postId}\nCreated-At: {$createdAt}\nBoard-Tags: general\nThread-ID: {$threadId}\nParent-ID: {$postIds[(string) $item->parent]}\n"
                        . $ported . "Body-Format: plain\n\n{$body}";
                }
                $records[] = (new PostRecordParser())->parse($contents);
                $paths[$postId] = [CanonicalPathResolver::datedPost($postId, $createdAt), $contents];
            }
            // A thread ported before already carries its #ported label.
            $label = $existing === null ? $this->buildReactionRecord(ReactionRecordParser::THREAD, $threadId, ['ported'], $porterIdentityId, $createdAt) : null;

            $phaseStartedAt = hrtime(true);
            $written = [...array_column(array_values($paths), 0), ...($label !== null ? [$label[0]] : [])];
            try {
                foreach ($paths as [$path, $contents]) {
                    $this->writeFile($path, $contents);
                }
                if ($label !== null) {
                    $this->writeFile($label[0], $label[1]);
                }
                $timings = ['write_file' => $this->elapsedMilliseconds($phaseStartedAt)];
                $commitResult = $this->commitCanonicalWrite($written, $existing === null
                    ? 'Port thread ' . $threadId . ' from ' . $rootSource
                    : 'Add ' . count($records) . ' new ported comments to ' . $threadId . ' from ' . $rootSource);
            } catch (\Throwable $throwable) {
                // Hundreds of uncommitted files would reappear on the next rebuild: take them all back.
                try {
                    $this->runGitCommand(['reset', '-q', '--', ...$written], 'Unable to unstage the failed port');
                } catch (\Throwable) {
                }
                foreach ($written as $path) {
                    @unlink($this->repositoryRoot . '/' . $path);
                }
                throw $throwable;
            }
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];

            $phaseStartedAt = hrtime(true);
            foreach ($records as $index => $record) {
                $result = $this->synchronizePostDerivedState($record, $commitSha, $index === 0 && $label !== null);
                // A rebuild reads every committed record, so the remaining posts are already in it.
                if (array_filter(array_keys($result), static fn (string $key): bool => str_contains($key, 'rebuild')) !== []) {
                    break;
                }
            }
            $timings['read_model'] = $this->elapsedMilliseconds($phaseStartedAt);
            $this->invalidator()->invalidateBoardThread($threadId);
            if ($existing !== null) {
                // New comments under already-ported ones change those posts' pages too.
                foreach (array_unique(array_intersect(array_map(static fn (PostRecord $r): string => (string) $r->parentId, $records), $known)) as $parentId) {
                    $this->invalidator()->invalidateReply($threadId, $parentId);
                }
            }
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return ['status' => 'ok', 'thread_id' => $threadId, 'existing' => $existing !== null, 'post_count' => count($records), 'commit_sha' => $commitSha, 'timings' => $timings];
        }, true);
    }

    /** Ported text follows this site's text rules; a character they refuse becomes "?" instead of refusing the port. */
    private function portedBody(string $text): string
    {
        $text = $text === '' ? '[deleted]' : $text;
        try {
            return $this->normalizeAuthoredBody($text, 'body');
        } catch (\RuntimeException) {
            return $this->normalizeAuthoredBody($this->replaceRefusedCharacters($text, fn (string $c): string => $this->normalizeAuthoredBody('a' . $c, 'body')), 'body');
        }
    }

    private function portedLine(string $text): string
    {
        if ($text === '') {
            return '';
        }
        try {
            return $this->normalizeAuthoredLine($text, 'subject');
        } catch (\RuntimeException) {
            return $this->normalizeAuthoredLine($this->replaceRefusedCharacters($text, fn (string $c): string => $this->normalizeAuthoredLine('a' . $c, 'subject')), 'subject');
        }
    }

    /** @param callable(string): string $check throws for a refused character */
    private function replaceRefusedCharacters(string $text, callable $check): string
    {
        $allowed = [];
        $out = '';
        foreach (mb_str_split(mb_convert_encoding($text, 'UTF-8', 'UTF-8')) as $character) {
            if ($character === "\n") {
                $out .= $character;
                continue;
            }
            if (!isset($allowed[$character])) {
                try {
                    $check($character);
                    $allowed[$character] = true;
                } catch (\RuntimeException) {
                    $allowed[$character] = false;
                }
            }
            $out .= $allowed[$character] ? $character : '?';
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @param (callable(string): string)|null $signer returns a detached signature of the record by its author
     * @return array<string, string>
     */
    public function createReply(array $input, ?array $agentResponse = null, ?callable $beforeWrite = null, ?callable $signer = null): array
    {
        return $this->withTimedWriteLock(function () use ($input, $agentResponse, $beforeWrite, $signer): array {
            $this->assertWritableRepository();
            if ($beforeWrite !== null) { $beforeWrite(); }
            $timings = [];
            $totalStartedAt = hrtime(true);
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $parentId = $this->requireAsciiToken((string) ($input['parent_id'] ?? ''), 'parent_id');
            $body = $this->normalizeAuthoredBody((string) ($input['body'] ?? ''), 'body');
            if (!empty($input['image']) || str_contains($body, ImageReference::PREFIX)) {
                throw new RuntimeException('Image attachments require signed publication by an approved member.');
            }
            if (!empty($input['audio']) || str_contains($body, \ForumRewrite\Audio\AudioReference::PREFIX)) {
                throw new RuntimeException('Audio attachments require signed publication by an approved member.');
            }
            $boardTags = $this->normalizeBoardTags($this->boardTagsInput($input));
            $authorIdentityId = $this->resolveAuthorIdentityId($input);
            $createdAt = $this->canonicalTimestampNow();

            $this->assertReplyTarget($threadId, $parentId);

            $attemptId = $authorIdentityId === null && $agentResponse === null && $signer === null ? $this->composeAttemptPostId('reply', $input) : null;
            if ($attemptId !== null) {
                $createdAt = $this->composeAttemptCreatedAt($attemptId) ?? $createdAt;
            }
            $postId = ($agentResponse['type'] ?? '') === \ForumRewrite\Canonical\AgentResponseMetadata::EXPANSION
                ? \ForumRewrite\Canonical\AgentResponseMetadata::expansionId($parentId) : ($attemptId ?? $this->generateRecordId('reply'));
            $existingPath = CanonicalPathResolver::post($postId);
            if ($attemptId === null && is_file($this->repositoryRoot . '/' . $existingPath)) {
                $existing = $this->canonicalRepository->loadPost($existingPath);
                if (($existing->agentResponse['expansion_of'] ?? null) !== $parentId || $existing->authorIdentityId !== $authorIdentityId) {
                    throw new RuntimeException('Expansion publication identity conflict.');
                }
                $recoverPaths = is_file($this->repositoryRoot . '/' . $existingPath . '.asc') ? [$existingPath, $existingPath . '.asc'] : [$existingPath];
                $dirty = trim($this->runGitCommand(['status', '--porcelain', '--', ...$recoverPaths], 'Unable to inspect expansion publication'));
                $head = $dirty !== ''
                    ? $this->commitCanonicalWrite($recoverPaths, 'Recover expansion ' . $postId)['commit_sha']
                    : trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to read publication head'));
                if ($this->staleMarker()->exists() || !$this->readModelHasPost($postId)) {
                    $this->handOffReadModelUpdate('expansion recovery', 'recovered post not in the read model', 'no_targeted_path', $head, $threadId);
                }
                $this->invalidator()->invalidateReply($threadId, $postId);
                $this->invalidator()->invalidateReply($threadId, $parentId);
                return ['status' => 'ok', 'post_id' => $postId, 'thread_id' => $threadId, 'already_posted' => true];
            }
            $contents = $this->buildReplyPostRecord($postId, $createdAt, $boardTags, $threadId, $parentId, $body, $authorIdentityId, $agentResponse, $this->normalizeBodyFormat($input, PostRecord::FORMAT_MARKDOWN), $this->normalizeTheme($input));

            $record = (new PostRecordParser())->parse($contents);
            $recordPath = ($agentResponse['type'] ?? '') === \ForumRewrite\Canonical\AgentResponseMetadata::EXPANSION || $attemptId !== null
                ? CanonicalPathResolver::post($postId) : CanonicalPathResolver::datedPost($postId, $createdAt);
            if ($attemptId !== null && ($replay = $this->replayComposeAttempt($record, $recordPath, $contents)) !== null) {
                $this->invalidator()->invalidateReply($threadId, $postId);
                return $replay;
            }
            $threadLabels = $this->extractThreadLabelsFromBody($body);
            $labelRecordPath = null;
            $signature = null;
            if ($signer !== null) {
                if ($authorIdentityId === null) {
                    throw new RuntimeException('A signed reply needs author_identity_id.');
                }
                $signature = $this->normalizeAsciiBody((string) $signer($contents), 'detached_signature');
                [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($authorIdentityId);
                $verification = $this->signatureVerifier->verifyDetached($publicKey, $contents, $signature, $expectedFingerprint);
                if (!$verification['ok']) {
                    throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
                }
            }
            $phaseStartedAt = hrtime(true);
            $this->writeFile($recordPath, $contents);
            if ($signature !== null) {
                $this->writeFile($recordPath . '.asc', $signature);
            }
            if ($threadLabels !== []) {
                [$labelRecordPath, $labelContents] = $this->buildReactionRecord(ReactionRecordParser::THREAD, $threadId, $threadLabels, $authorIdentityId, $createdAt, sourcePostId: $postId, sourcePostSha256: hash('sha256', $contents));
                $this->writeFile($labelRecordPath, $labelContents);
            }
            $subjectRecord = $this->titleDirectiveRecord($threadId, $postId, $contents, $body, $authorIdentityId, $createdAt);
            if ($subjectRecord !== null) {
                $this->writeFile($subjectRecord[0], $subjectRecord[1]);
            }
            // Only a signed reply can move a post; an unsigned one only names its author.
            $authorRecord = $signature !== null
                ? $this->postAuthorDirectiveRecord($parentId, $postId, $contents, $body, $authorIdentityId, $createdAt)
                : null;
            if ($authorRecord !== null) {
                $this->writeFile($authorRecord[0], $authorRecord[1]);
            }
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);
            $phaseStartedAt = hrtime(true);
            $writtenPaths = $signature !== null ? [$recordPath, $recordPath . '.asc'] : [$recordPath];
            if ($labelRecordPath !== null) {
                $writtenPaths[] = $labelRecordPath;
            }
            if ($subjectRecord !== null) {
                $writtenPaths[] = $subjectRecord[0];
            }
            if ($authorRecord !== null) {
                $writtenPaths[] = $authorRecord[0];
            }
            $commitResult = $this->commitCanonicalWrite($writtenPaths, 'Create reply ' . $postId);
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];
            $timings = array_merge($timings, $this->synchronizePostDerivedState($record, $commitSha, $labelRecordPath !== null, $subjectRecord !== null));
            if ($authorRecord !== null) {
                $this->synchronizePostAuthorDerivedState($parentId, $commitSha);
            }
            $phaseStartedAt = hrtime(true);
            $this->invalidator()->invalidateReply($threadId, $postId);
            if ($authorRecord !== null) {
                $this->invalidatePostAuthorArtifacts();
            }
            if ($subjectRecord !== null) {
                $this->invalidator()->invalidateBoardThread($threadId);
            }
            if (($agentResponse['type'] ?? '') === \ForumRewrite\Canonical\AgentResponseMetadata::EXPANSION) {
                $this->invalidator()->invalidateReply($threadId, $parentId);
            }
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'commit_sha' => $commitSha,
                'timings' => $timings,
            ];
        }, true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareThread(array $input): array
    {
        return $this->prepareThreadForAuthoringMode($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareQuote(array $input): array
    {
        return $this->prepareThreadForAuthoringMode($input, true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function prepareThreadForAuthoringMode(array $input, bool $isQdbQuote): array
    {
        return $this->withTimedWriteLock(function () use ($input, $isQdbQuote): array {
            $this->assertWritableRepository();
            if ($isQdbQuote) {
                $this->assertQdbQuoteAuthoring();
            }
            $this->assertEventSupportAllowsInput($input);
            $timings = [];
            $totalStartedAt = hrtime(true);
            $postId = $this->mintThreadPostId($isQdbQuote);
            $boardTags = $this->normalizeBoardTags($this->boardTagsInput($input));
            $subject = $this->normalizeAuthoredLine((string) ($input['subject'] ?? ''), 'subject');
            $body = $this->normalizeAuthoredBody((string) ($input['body'] ?? ''), 'body');
            $authorIdentityId = $this->requirePreparedAuthorIdentityId($input);
            $this->assertImageAuthor($body, $authorIdentityId);
            $this->assertAudioAuthor($body, $authorIdentityId);
            $createdAt = $this->canonicalTimestampNow();
            $eventDate = $this->normalizeEventDate((string) ($input['event_date'] ?? ''));
            $eventLocation = $this->normalizeAuthoredLine((string) ($input['event_location'] ?? ''), 'event_location');
            $eventLink = $this->normalizeAuthoredLine((string) ($input['event_link'] ?? ''), 'event_link');
            $eventTime = $this->normalizeEventTime((string) ($input['event_time'] ?? ''));
            $eventEndDate = $this->normalizeEventEndDate((string) ($input['event_end_date'] ?? ''), $eventDate);
            $eventWhen = $this->normalizeEventWhen($input, $eventDate);
            $eventEndTime = $this->normalizeEventEndTime((string) ($input['event_end_time'] ?? ''), $eventTime);
            $bodyFormat = $this->normalizeBodyFormat($input, $isQdbQuote ? PostRecord::FORMAT_PLAIN : PostRecord::FORMAT_MARKDOWN);
            $contents = $this->buildThreadPostRecord($postId, $createdAt, $boardTags, $subject, $body, $authorIdentityId, $eventDate, $eventLocation, $eventLink, $eventTime, $bodyFormat, $eventEndDate, $this->normalizeTheme($input), $eventWhen, $eventEndTime);

            (new PostRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'thread',
                'post_id' => $postId,
                'thread_id' => $postId,
                'parent_id' => null,
                'author_identity_id' => $authorIdentityId,
                'created_at' => $createdAt,
            ]);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return array_merge($prepared, [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $postId,
                'record_path' => $recordPath,
                'canonical_record' => $contents,
                'timings' => $timings,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareReply(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $parentId = $this->requireAsciiToken((string) ($input['parent_id'] ?? ''), 'parent_id');
            $body = $this->normalizeAuthoredBody((string) ($input['body'] ?? ''), 'body');
            $boardTags = $this->normalizeBoardTags($this->boardTagsInput($input));
            $authorIdentityId = $this->requirePreparedAuthorIdentityId($input);
            $this->assertImageAuthor($body, $authorIdentityId);
            $this->assertAudioAuthor($body, $authorIdentityId);
            $createdAt = $this->canonicalTimestampNow();

            $this->assertReplyTarget($threadId, $parentId);

            $postId = $this->generateRecordId('reply');
            $contents = $this->buildReplyPostRecord($postId, $createdAt, $boardTags, $threadId, $parentId, $body, $authorIdentityId, null, $this->normalizeBodyFormat($input, PostRecord::FORMAT_MARKDOWN), $this->normalizeTheme($input));

            (new PostRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'reply',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'parent_id' => $parentId,
                'author_identity_id' => $authorIdentityId,
                'created_at' => $createdAt,
            ]);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return array_merge($prepared, [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'record_path' => $recordPath,
                'canonical_record' => $contents,
                'timings' => $timings,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPreparedPost(array $input, ?string $imagePath = null, ?string $audioPath = null): array
    {
        return $this->withTimedWriteLock(function () use ($input, $imagePath, $audioPath): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (!in_array($prepared['kind'] ?? '', ['', 'thread', 'reply'], true)) {
                throw new RuntimeException('Protocol records require their dedicated finalization endpoint.');
            }

            if (strtotime((string) $prepared['expires_at']) < time()) {
                throw new RuntimeException('Prepared post has expired.');
            }

            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) $prepared['canonical_sha256']) {
                throw new RuntimeException('Prepared post canonical record mismatch.');
            }

            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $postId = $this->requirePreparedMatch($input, $prepared, 'post_id');
            $threadId = (string) $prepared['thread_id'];
            $authorIdentityId = $this->requireOpenPgpIdentityId(
                $this->requirePreparedMatch($input, $prepared, 'author_identity_id'),
                'author_identity_id'
            );

            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($authorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                $message = 'Detached signature verification failed: ' . $verification['status'];
                if ($verification['details'] !== '') {
                    $message .= ' (' . $verification['details'] . ')';
                }

                throw new RuntimeException($message);
            }

            $record = (new PostRecordParser())->parse($canonicalRecord);
            $this->normalizeBoardTags(implode(' ', $record->boardTags));
            if ($record->postId !== $postId || CanonicalPathResolver::datedPost($record->postId, $record->createdAt) !== $recordPath) {
                throw new RuntimeException('Prepared post canonical record does not match target path.');
            }
            if (($record->threadId ?? $record->postId) !== $threadId || $record->authorIdentityId !== $authorIdentityId) {
                throw new RuntimeException('Prepared post canonical record does not match prepared metadata.');
            }

            $image = $this->assertImageAuthor($record->body, $authorIdentityId);
            $imageStore = $image !== null ? new ImageStore($this->repositoryRoot) : null;
            if ($image !== null) {
                if ($imagePath === null) { throw new RuntimeException('Select the image again to publish or repair this attachment.'); }
                $imageStore->validateUpload($imagePath, $image);
            } elseif ($imagePath !== null) {
                throw new RuntimeException('Uploaded image is not bound to the signed post.');
            }
            $audio = $this->assertAudioAuthor($record->body, $authorIdentityId);
            $audioStore = $audio !== null ? new \ForumRewrite\Audio\AudioStore($this->repositoryRoot) : null;
            if ($audio !== null) {
                if ($audioPath === null) { throw new RuntimeException('Select the audio file again to publish or repair this attachment.'); }
                $audioStore->validateUpload($audioPath, $audio);
            } elseif ($audioPath !== null) {
                throw new RuntimeException('Uploaded audio is not bound to the signed post.');
            }
            if ($this->postTargetExists($postId)) {
                // Attachment finalization is retryable after a lost response or interrupted save.
                $committed = $this->runGitCommand(['show', 'HEAD:' . $recordPath], 'Unable to verify existing attachment post');
                if (($image === null && $audio === null) || rtrim($committed, "\n") !== rtrim($canonicalRecord, "\n")) {
                    throw new RuntimeException('Prepared post target already exists.');
                }
                if ($image !== null) { $imageStore->put($imagePath, $image); }
                if ($audio !== null) { $audioStore->put($audioPath, $audio); }
                $head = $this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to read repository revision');
                $this->synchronizePostDerivedState($record, $head, true);
                $this->invalidator()->invalidateReply($threadId, $postId);
                return ['status' => 'ok', 'post_id' => $postId, 'thread_id' => $threadId, 'record_path' => $recordPath, 'commit_sha' => $head];
            }

            if ($image !== null) {
                \ForumRewrite\Images\ImageUploadValidator::validate($imagePath);
            }

            $threadLabels = $this->extractThreadLabelsFromBody($record->body);
            $labelRecordPath = null;
            $phaseStartedAt = hrtime(true);
            $this->writeFile($recordPath, $canonicalRecord);
            $this->writeFile($recordPath . '.asc', $signature);
            if ($threadLabels !== []) {
                [$labelRecordPath, $labelContents] = $this->buildReactionRecord(ReactionRecordParser::THREAD, $threadId, $threadLabels, $authorIdentityId, $record->createdAt, sourcePostId: $postId, sourcePostSha256: hash('sha256', $canonicalRecord));
                $this->writeFile($labelRecordPath, $labelContents);
            }
            $subjectRecord = $record->isReply()
                ? $this->titleDirectiveRecord($threadId, $postId, $canonicalRecord, $record->body, $authorIdentityId, $record->createdAt)
                : null;
            if ($subjectRecord !== null) {
                $this->writeFile($subjectRecord[0], $subjectRecord[1]);
            }
            $authorRecord = $record->isReply()
                ? $this->postAuthorDirectiveRecord($record->parentId, $postId, $canonicalRecord, $record->body, $authorIdentityId, $record->createdAt)
                : null;
            if ($authorRecord !== null) {
                $this->writeFile($authorRecord[0], $authorRecord[1]);
            }
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);

            $writtenPaths = [$recordPath, $recordPath . '.asc'];
            if ($labelRecordPath !== null) {
                $writtenPaths[] = $labelRecordPath;
            }
            if ($subjectRecord !== null) {
                $writtenPaths[] = $subjectRecord[0];
            }
            if ($authorRecord !== null) {
                $writtenPaths[] = $authorRecord[0];
            }
            $commitResult = $this->commitCanonicalWrite($writtenPaths, ($record->isReply() ? 'Create signed reply ' : 'Create signed thread ') . $postId);
            $commitSha = $commitResult['commit_sha'];
            if ($image !== null) {
                try { $imageStore->put($imagePath, $image); }
                catch (RuntimeException $error) {
                    throw new RuntimeException('Post ' . $postId . ' committed, but image save failed. Retry this signed submission with the same image: ' . $error->getMessage());
                }
            }
            if ($audio !== null) {
                try { $audioStore->put($audioPath, $audio); }
                catch (RuntimeException $error) {
                    throw new RuntimeException('Post ' . $postId . ' committed, but audio save failed. Retry this signed submission with the same file: ' . $error->getMessage());
                }
            }
            $timings = array_merge($timings, $commitResult['timings']);
            $timings = array_merge($timings, $this->synchronizePostDerivedState($record, $commitSha, $labelRecordPath !== null, $subjectRecord !== null));
            if ($authorRecord !== null) {
                $this->synchronizePostAuthorDerivedState((string) $record->parentId, $commitSha);
            }

            $phaseStartedAt = hrtime(true);
            if ($record->isReply()) {
                $this->invalidator()->invalidateReply($threadId, $postId);
                if ($authorRecord !== null) {
                    $this->invalidatePostAuthorArtifacts();
                }
                if ($subjectRecord !== null) {
                    $this->invalidator()->invalidateBoardThread($threadId);
                }
            } else {
                $this->invalidator()->invalidateBoardThread($postId);
            }
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            if ($image === null && $audio === null) { $this->deletePreparedPost($prepareToken); }
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'record_path' => $recordPath,
                'signature_path' => $recordPath . '.asc',
                'fastmod_new_post' => true,
                'commit_sha' => $commitSha,
                'timings' => $timings,
            ];
        }, true);
    }

    /** Accept exact client-signed text, with optional atomic first-use bootstrap. */
    public function createSignedPost(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $validator = new SignedPostBundleValidator(
                $this->featureFlags->isEnabled(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT),
                $this->emojiAuthoredTextEnabled(),
            );
            try {
                $validator->validateRecord((string) ($input['canonical_record'] ?? ''));
            } catch (RuntimeException $ruleError) {
                // A correctly signed post that breaks an authoring rule is kept, not refused.
                // Anything else (a replay, an unknown key) continues to the original checks.
                $staged = $this->stageSignedPost($input, $ruleError);
                if ($staged !== null) return $staged;
            }
            $bundle = (new SignedPostIdentity($this->repositoryRoot, $validator))->resolve($input);
            $post = $bundle['post'];
            $path = CanonicalPathResolver::datedPost($post->postId, $post->createdAt);
            $tx = new SignedPostTransaction($this->repositoryRoot);
            $removal = \ForumRewrite\Canonical\AcceptedRemoval::read($this->repositoryRoot, $post->postId);
            if (($removal['operation'] ?? null) === 'delete') throw new RuntimeException('Post was removed; replay cannot restore it.', 410);
            $committed = $tx->git(['show', 'HEAD:' . $path], true);
            $replayed = $committed !== null;
            $hasLabels = false;
            $hasSubject = false;
            $authorRecord = null;
            if ($replayed) {
                if ($committed !== $input['canonical_record'] || !$bundle['known'] || $tx->git(['show','HEAD:' . $path . '.asc'], true) === null) {
                    throw new RuntimeException('Post ID conflicts with existing content.', 409);
                }
                $history = trim($tx->git(['log','--diff-filter=A','--format=%H','--reverse','--',$path]));
                $commit = explode("\n", $history)[0];
                if ($commit === '') throw new RuntimeException('Unable to identify accepted post commit.');
            } else {
                $validator->validateRecord($input['canonical_record']);
                if ($this->postTargetExists($post->postId)) throw new RuntimeException('Post ID is already reserved.', 409);
                if ($post->isReply()) $this->assertReplyTarget($post->threadId, $post->parentId);
                if (!$bundle['known']) {
                    if (\ForumRewrite\Canonical\AcceptedRemoval::read($this->repositoryRoot, $bundle['bootstrap']->postId) !== null || $this->postTargetExists($bundle['bootstrap']->postId)) throw new RuntimeException('Bootstrap ID is already reserved.', 409);
                }
                $files = $bundle['files'];
                $files[$path] = $input['canonical_record'];
                $files[$path . '.asc'] = $input['detached_signature'];
                // A skewed clock is accepted as signed; the receipt records when it arrived.
                $now = time();
                $effectiveCreatedAt = $post->createdAt;
                if (RecordReceipt::isSkewed($post->createdAt, $now, self::SIGNED_POST_CLOCK_WINDOW)) {
                    $files[$path . RecordReceipt::SUFFIX] = RecordReceipt::contents($now);
                    $effectiveCreatedAt = gmdate('Y-m-d\\TH:i:s\\Z', $now);
                }
                if (!$bundle['known'] && RecordReceipt::isSkewed($bundle['bootstrap']->createdAt, $now, self::SIGNED_POST_CLOCK_WINDOW)) {
                    $files[CanonicalPathResolver::datedPost($bundle['bootstrap']->postId, $bundle['bootstrap']->createdAt) . RecordReceipt::SUFFIX] = RecordReceipt::contents($now);
                }
                $labels = $this->extractThreadLabelsFromBody($post->body);
                if ($labels !== []) {
                    [$labelPath,$labelBytes] = $this->buildReactionRecord(ReactionRecordParser::THREAD, $post->threadId ?? $post->postId, $labels, $post->authorIdentityId, $effectiveCreatedAt, sourcePostId: $post->postId, sourcePostSha256: hash('sha256',$input['canonical_record']));
                    $files[$labelPath] = $labelBytes;
                    $hasLabels = true;
                }
                if ($post->isReply()) {
                    $subjectRecord = $this->titleDirectiveRecord($post->threadId, $post->postId, $input['canonical_record'], $post->body, $post->authorIdentityId, $effectiveCreatedAt);
                    if ($subjectRecord !== null) {
                        $files[$subjectRecord[0]] = $subjectRecord[1];
                        $hasSubject = true;
                    }
                    $authorRecord = $this->postAuthorDirectiveRecord($post->parentId, $post->postId, $input['canonical_record'], $post->body, $post->authorIdentityId, $effectiveCreatedAt);
                    if ($authorRecord !== null) {
                        $files[$authorRecord[0]] = $authorRecord[1];
                    }
                }
                $commit = $tx->accept($files);
            }
            // The post is committed: a staged copy from the same author is now replaced.
            $this->discardStagedCopy($post->postId, (string) $post->authorIdentityId);
            $result = ['status'=>'ok', 'post_id'=>$post->postId, 'thread_id'=>$post->threadId ?? $post->postId,
                'identity_id'=>$post->authorIdentityId, 'profile_slug'=>$bundle['identity']->identitySlug(),
                'bootstrap_post_id'=>$bundle['identity']->bootstrapByPost, 'record_path'=>$path,
                'signature_path'=>$path . '.asc', 'commit_sha'=>$commit, 'replayed'=>$replayed,
                'fastmod_new_post'=>!$replayed];
            try {
                $result['read_model_update'] = $this->refreshAfterSignedPost($post, $bundle, $replayed, $commit, $hasLabels, $hasSubject, $tx);
                if ($authorRecord !== null) {
                    $this->synchronizePostAuthorDerivedState((string) $post->parentId, $commit);
                    $this->invalidatePostAuthorArtifacts();
                }
                $this->invalidator()->invalidateIdentityLink($result['profile_slug'],$bundle['identity']->bootstrapByThread,$bundle['identity']->bootstrapByPost);
                if ($post->isReply()) $this->invalidator()->invalidateReply($post->threadId,$post->postId);
                else $this->invalidator()->invalidateBoardThread($post->postId);
            } catch (\Throwable $error) {
                error_log('Signed post accepted; refresh failed: ' . $error->getMessage());
                $result['refresh_pending'] = true;
                $result['recovery'] = 'Post is committed. Resend the same signed bundle to retry refresh; do not generate a new post ID.';
            }
            return $result;
        }, true);
    }

    /**
     * Stages a signed post that failed `$ruleError`, when the failure is the author's to fix:
     * the post ID and author parse, the author's key is registered, the signature verifies over
     * the exact bytes, and the post is not already published. Otherwise returns null and the
     * caller refuses the post as before.
     *
     * @return array<string, mixed>|null
     */
    private function stageSignedPost(array $input, RuntimeException $ruleError): ?array
    {
        $record = (string) ($input['canonical_record'] ?? '');
        $signature = (string) ($input['detached_signature'] ?? '');
        if ($record === '' || $signature === '') return null;
        $headers = self::lenientHeaders($record);
        $postId = $headers['Post-ID'] ?? '';
        $author = $headers['Author-Identity-ID'] ?? '';
        $createdAt = $headers['Created-At'] ?? '';
        if (!StagedSubmissionStore::validPostId($postId)
            || !preg_match('/^openpgp:[a-f0-9]{40,64}$/D', $author)
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $createdAt)
            || gmdate('YmdHis', (int) strtotime($createdAt)) !== substr($postId, strpos($postId, '-') + 1, 14)
            || (str_starts_with($postId, 'reply-') !== isset($headers['Thread-ID']))) {
            return null;
        }
        try {
            \ForumRewrite\Security\KeyRetirement::assertActive($this->repositoryRoot, $author);
            [$key, $fingerprint] = $this->publicKeyForIdentity($author);
        } catch (RuntimeException) {
            return null;
        }
        if (!$this->signatureVerifier->verifyDetached($key, $record, $signature, $fingerprint)['ok']
            || $this->postTargetExists($postId)) {
            return null;
        }

        [$reason, $field, $chars] = self::stagingReason($ruleError, $headers, $record);
        $item = $this->stagedSubmissions()->stage($postId, $author, $headers['Thread-ID'] ?? null, $record, $signature, $reason, $field, $chars, time());
        return [
            'status' => 'staged',
            'code' => 'staged',
            'post_id' => $postId,
            'thread_id' => $item['thread_id'] ?? $postId,
            'reason' => $item['reason'],
            'field' => $item['field'],
            'chars' => $item['chars'],
            'staged_at' => $item['staged_at'],
            'replayed' => false,
        ];
    }

    private function discardStagedCopy(string $postId, string $author): void
    {
        $store = $this->stagedSubmissions();
        $staged = $store->find($postId);
        if ($staged === null || $staged['author_identity_id'] !== $author) return;
        try {
            $store->discard($postId);
        } catch (RuntimeException $error) {
            // The post is published; a leftover copy is hidden from /staged/ and removed on retry.
            error_log('Published staged post; discard failed: ' . $error->getMessage());
        }
    }

    /** Pollyanna messages waiting for their public key (docs/concepts/pollyanna_message.md). */
    public function heldPollyannaMessages(): HeldPollyannaStore
    {
        return new HeldPollyannaStore(dirname($this->databasePath) . '/private/held-pollyanna-' . substr(hash('sha256', $this->repositoryRoot), 0, 16));
    }

    /**
     * Accepts one pasted Pollyanna block: a public key, or a clearsigned message
     * (docs/concepts/pollyanna_message.md).
     *
     * @return array<string, mixed>
     */
    public function acceptPollyannaText(string $text): array
    {
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::POLLYANNA_MESSAGES_ENABLED)) {
            throw new RuntimeException('Pollyanna messages are off on this site.');
        }
        if (\ForumRewrite\Canonical\PollyannaMessage::looksLikePublicKey($text)) {
            return $this->acceptPollyannaKey($text);
        }
        if (\ForumRewrite\Canonical\PollyannaMessage::looksLikeMessage($text)) {
            return $this->createPollyannaPost($text);
        }
        throw new RuntimeException('Text is not one Pollyanna signed message or one public key block.');
    }

    /**
     * Stores a pasted public key as an unapproved identity, named from the key's user ID, then
     * posts every held message that waited for it. A key already on the site returns its identity.
     *
     * @return array<string, mixed>
     */
    private function acceptPollyannaKey(string $text): array
    {
        $publicKey = \ForumRewrite\Canonical\PollyannaMessage::normalizePublicKey($text);
        $inspected = $this->keyInspector->inspectPublicOnly($publicKey);
        $fingerprintLower = strtolower((string) $inspected['fingerprint']);
        $identityId = 'openpgp:' . $fingerprintLower;
        $existing = is_file($this->repositoryRoot . '/' . CanonicalPathResolver::identity($fingerprintLower));
        $result = ['status' => 'ok', 'kind' => 'key', 'identity_id' => $identityId, 'profile_slug' => 'openpgp-' . $fingerprintLower,
            'username' => $inspected['username'], 'key_id' => strtoupper(substr($fingerprintLower, -16)), 'existing' => $existing];
        if (!$existing) {
            $linked = $this->linkIdentity(['public_key' => $publicKey]);
            $result['commit_sha'] = $linked['commit_sha'];
        }
        $result['released'] = [];
        $result['release_errors'] = [];
        $store = $this->heldPollyannaMessages();
        foreach ($store->forKey($result['key_id'], time()) as $held) {
            try {
                $posted = $this->createPollyannaPost($held['bytes']);
                if ($posted['status'] === 'ok') {
                    $result['released'][] = $posted['post_id'];
                    $store->discard($held['id']);
                }
            } catch (RuntimeException $error) {
                // The key stays; the message stays held with the reason, for the operator.
                $store->recordError($held['id'], $error->getMessage());
                $result['release_errors'][] = ['held_id' => $held['id'], 'error' => $error->getMessage()];
            }
        }

        return $result;
    }

    /**
     * Makes a thread from a clearsigned Pollyanna message. The post record is written by the
     * server, so it is written only after the signature verifies against a key on the site, in
     * the same lock. The whole pasted message is stored as the record's `.asc`; every later
     * reader re-checks it through ReactionSignature::status. A message whose key is not on the
     * site is held, not refused. The post ID comes from the signed bytes, so a repeat returns
     * the same post.
     *
     * @return array<string, mixed>
     */
    private function createPollyannaPost(string $bytes): array
    {
        return $this->withTimedWriteLock(function () use ($bytes): array {
            $this->assertWritableRepository();
            $bytes = str_replace(["\r\n", "\r"], "\n", ltrim($bytes));
            $bytes = rtrim($bytes, "\n") . "\n";
            $message = \ForumRewrite\Canonical\PollyannaMessage::parse($bytes);

            $keyFiles = array_values(array_filter(
                glob($this->repositoryRoot . '/records/public-keys/openpgp-*.asc') ?: [],
                static fn (string $file): bool => preg_match('/openpgp-([A-Fa-f0-9]{40})\.asc$/D', $file, $m) === 1
                    && strtoupper(substr($m[1], -16)) === $message->keyId
            ));
            if ($keyFiles === []) {
                $heldId = $this->heldPollyannaMessages()->hold($bytes, $message->keyId, $message->title, time());

                return ['status' => 'held', 'code' => 'held', 'kind' => 'message', 'key_id' => $message->keyId, 'held_id' => $heldId];
            }
            if (count($keyFiles) > 1) {
                throw new RuntimeException('More than one key on this site has the key ID ' . $message->keyId . '. An operator must choose.', 409);
            }
            preg_match('/openpgp-([A-Fa-f0-9]{40})\.asc$/D', $keyFiles[0], $match);
            $authorIdentityId = 'openpgp:' . strtolower($match[1]);
            \ForumRewrite\Security\KeyRetirement::assertActive($this->repositoryRoot, $authorIdentityId);
            [$publicKey, $fingerprint] = $this->publicKeyForIdentity($authorIdentityId);

            $verification = $this->signatureVerifier->verifyClearsigned($publicKey, $message->signedText, $message->signature, $fingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Signature check failed for key ' . $message->keyId . ' (' . $verification['status'] . '). The message was changed after signing, or was signed by another key.');
            }
            if ($message->signedAt === null) {
                throw new RuntimeException('Pollyanna message signature has no signing time.');
            }

            [$rawSubject, $rawBody] = $message->recordSubjectAndBody();
            $subject = $this->normalizeAuthoredLine($rawSubject, 'subject');
            $body = $this->normalizeAuthoredBody($rawBody, 'body');
            if (!$message->matchesRecord($subject, $body)) {
                throw new RuntimeException('This site\'s text rules would change the signed text, so the signature could not be shown as valid.');
            }

            $createdAt = gmdate('Y-m-d\TH:i:s\Z', $message->signedAt);
            $postId = 'thread-' . gmdate('YmdHis', $message->signedAt) . '-' . substr(hash('sha256', $message->signedText . "\n" . $message->signature), 0, 8);
            $path = CanonicalPathResolver::datedPost($postId, $createdAt);
            if ((\ForumRewrite\Canonical\AcceptedRemoval::read($this->repositoryRoot, $postId)['operation'] ?? null) === 'delete') {
                throw new RuntimeException('Post was removed; replay cannot restore it.', 410);
            }
            $base = ['status' => 'ok', 'kind' => 'message', 'post_id' => $postId, 'thread_id' => $postId, 'identity_id' => $authorIdentityId,
                'profile_slug' => 'openpgp-' . strtolower($match[1]), 'record_path' => $path, 'signature_path' => $path . '.asc'];
            if ($this->postTargetExists($postId)) {
                $stored = @file_get_contents($this->repositoryRoot . '/' . $path . '.asc');
                if (is_string($stored) && \ForumRewrite\Canonical\PollyannaMessage::looksLikeMessage($stored)
                    && \ForumRewrite\Canonical\PollyannaMessage::parse($stored)->signedText === $message->signedText) {
                    return $base + ['replayed' => true, 'fastmod_new_post' => false];
                }
                throw new RuntimeException('Post ID conflicts with existing content.', 409);
            }

            $contents = "Post-ID: {$postId}\nCreated-At: {$createdAt}\nBoard-Tags: general\nAuthor-Identity-ID: {$authorIdentityId}\n"
                . "Subject: {$subject}\nBody-Format: plain\n" . $message->recordHeaders() . "\n{$body}";
            $record = (new PostRecordParser())->parse($contents);
            $files = [$path => $contents, $path . '.asc' => $bytes];
            $now = time();
            // An old message keeps its signing time; the receipt records when it arrived here.
            if (RecordReceipt::isSkewed($createdAt, $now, self::SIGNED_POST_CLOCK_WINDOW)) {
                $files[$path . RecordReceipt::SUFFIX] = RecordReceipt::contents($now);
            }
            try {
                foreach ($files as $filePath => $fileContents) {
                    $this->writeFile($filePath, $fileContents);
                }
                $commitResult = $this->commitCanonicalWrite(array_keys($files), 'Post Pollyanna message ' . $postId);
            } catch (\Throwable $throwable) {
                try {
                    $this->runGitCommand(['reset', '-q', '--', ...array_keys($files)], 'Unable to unstage the failed Pollyanna post');
                } catch (\Throwable) {
                }
                foreach (array_keys($files) as $filePath) {
                    @unlink($this->repositoryRoot . '/' . $filePath);
                }
                throw $throwable;
            }
            $result = $base + ['commit_sha' => $commitResult['commit_sha'], 'replayed' => false, 'fastmod_new_post' => true];
            try {
                $this->synchronizePostDerivedState($record, $commitResult['commit_sha']);
                $this->invalidator()->invalidateBoardThread($postId);
            } catch (\Throwable $error) {
                error_log('Pollyanna post accepted; refresh failed: ' . $error->getMessage());
                $result['refresh_pending'] = true;
            }

            return $result;
        }, true);
    }

    /** Port files waiting for the preview's Port button (docs/concepts/ported_thread.md). */
    public function heldPorts(): \ForumRewrite\Port\HeldPortStore
    {
        return new \ForumRewrite\Port\HeldPortStore(dirname($this->databasePath) . '/private/held-ports-' . substr(hash('sha256', $this->repositoryRoot), 0, 16));
    }

    public function stagedSubmissions(): StagedSubmissionStore
    {
        return StagedSubmissionStore::forInstance($this->databasePath, $this->repositoryRoot);
    }

    /** @return array<string, string> header values from a record that may break the canonical rules */
    private static function lenientHeaders(string $record): array
    {
        $headers = [];
        $block = explode("\n\n", str_replace("\r\n", "\n", $record), 2)[0];
        foreach (explode("\n", $block) as $line) {
            if (preg_match('/^([A-Za-z][A-Za-z0-9-]*): (.*)$/D', $line, $m) === 1 && !isset($headers[$m[1]])) {
                $headers[$m[1]] = $m[2];
            }
        }
        return $headers;
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: string, 1: string, 2: list<array{codepoint: string, index: int}>}
     */
    private static function stagingReason(RuntimeException $error, array $headers, string $record): array
    {
        $authored = ['Post-ID', 'Created-At', 'Board-Tags', 'Thread-ID', 'Parent-ID', 'Author-Identity-ID', 'Subject', 'Body-Format', 'Theme'];
        $unknown = array_values(array_diff(array_keys($headers), $authored));
        if ($unknown !== []) {
            return ['Unsupported header: ' . implode(', ', $unknown) . '.', 'record', []];
        }
        if (str_contains($record, "\r\n")) {
            return ['Records use LF line endings, not CR LF.', 'record', []];
        }
        if ($error instanceof \ForumRewrite\Support\TextValidationException) {
            $chars = array_map(static fn (array $c): array => ['codepoint' => (string) $c['codepoint'], 'index' => (int) $c['index']], $error->chars);
            return [$error->getMessage(), $error->field, $chars];
        }
        return [$error->getMessage(), '', []];
    }

    /**
     * Updates the read model for a signed post in place, the way the two-request route does:
     * a new identity first (its link adds the bootstrap post), then the post with its labels
     * and title. If the identity step was left to a worker, the worker's catch-up covers the
     * post too, so the post step is skipped rather than counted twice. A replay changes nothing
     * when the read model is current at HEAD; otherwise it is left to a worker, at HEAD rather
     * than the historical acceptance commit.
     *
     * @param array{known: bool, identity_path: string} $bundle
     * @return 'targeted'|'pending'|'rebuilt'|'current' rebuilt only when there was no usable read model
     */
    private function refreshAfterSignedPost(PostRecord $post, array $bundle, bool $replayed, string $commit, bool $hasLabels, bool $hasSubject, SignedPostTransaction $tx): string
    {
        $outcome = static fn (array $timings): string => isset($timings['read_model_handoff']) ? 'pending'
            : (isset($timings['read_model_rebuild']) ? 'rebuilt' : 'targeted');
        if ($replayed) {
            if (RemovalUpdateContext::forPost($this->repositoryRoot, $this->databasePath, $post->postId) !== null) {
                return 'current';
            }
            return $outcome($this->handOffReadModelUpdate('replayed signed post', 'read model behind HEAD or post not in it', 'no_targeted_path', trim($tx->git(['rev-parse', 'HEAD'])), $post->threadId ?? $post->postId));
        }

        if (!$bundle['known'] && ($identity = $outcome($this->synchronizeIdentityDerivedState($bundle['identity_path'], $commit))) !== 'targeted') {
            return $identity;
        }

        return $outcome($this->synchronizePostDerivedState($post, $commit, $hasLabels, $hasSubject));
    }

    /** @return array{sha256:string, type:string, bytes:int, milliseconds:int, title:string}|null */
    private function assertAudioAuthor(string $body, string $identity): ?array
    {
        $audio = \ForumRewrite\Audio\AudioReference::fromBody($body);
        if ($audio === null) {
            return null;
        }
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED) || !$this->isApprovedIdentity($identity)) {
            throw new RuntimeException('Audio attachments require enabled audio support and an approved signing identity.');
        }
        \ForumRewrite\Audio\AudioReference::assertUploadDuration($audio['milliseconds'], $audio['type']);
        \ForumRewrite\Audio\AudioReference::assertUploadSize($audio['bytes']);
        return $audio;
    }

    private function assertImageAuthor(string $body, string $identity): ?array
    {
        $image = ImageReference::fromBody($body);
        if ($image !== null && (!$this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED) || !$this->isApprovedIdentity($identity))) {
            throw new RuntimeException('Image attachments require enabled image support and an approved signing identity.');
        }
        return $image;
    }

    private function buildThreadPostRecord(
        string $postId,
        string $createdAt,
        string $boardTags,
        string $subject,
        string $body,
        ?string $authorIdentityId,
        string $eventDate = '',
        string $eventLocation = '',
        string $eventLink = '',
        string $eventTime = '',
        ?string $bodyFormat = null,
        string $eventEndDate = '',
        ?string $theme = null,
        string $eventWhen = '',
        string $eventEndTime = ''
    ): string {
        return "Post-ID: {$postId}\n"
            . "Created-At: {$createdAt}\n"
            . "Board-Tags: {$boardTags}\n"
            . ($authorIdentityId !== null ? "Author-Identity-ID: {$authorIdentityId}\n" : '')
            . ($subject !== '' ? "Subject: {$subject}\n" : '')
            . ($eventDate !== '' ? "Event-Date: {$eventDate}\n" : '')
            . ($eventEndDate !== '' ? "Event-End-Date: {$eventEndDate}\n" : '')
            . ($eventTime !== '' ? "Event-Time: {$eventTime}\n" : '')
            . ($eventEndTime !== '' ? "Event-End-Time: {$eventEndTime}\n" : '')
            . ($eventLocation !== '' ? "Event-Location: {$eventLocation}\n" : '')
            . ($eventLink !== '' ? "Event-Link: {$eventLink}\n" : '')
            . ($eventWhen !== '' ? "Event-When: {$eventWhen}\n" : '')
            . ($bodyFormat !== null ? "Body-Format: {$bodyFormat}\n" : '')
            . ($theme !== null ? "Theme: {$theme}\n" : '')
            . "\n{$body}";
    }

    /**
     * The When phrase is kept only while Event phrases is on (otherwise it is ignored, as
     * before the flag existed) and only beside a date, so every event stays on the calendar.
     *
     * @param array<string, mixed> $input
     */
    private function normalizeEventWhen(array $input, string $eventDate): string
    {
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_WHEN_ENABLED)) {
            return '';
        }
        $eventWhen = trim($this->normalizeAuthoredLine((string) ($input['event_when'] ?? ''), 'event_when'));
        if ($eventWhen === '') {
            return '';
        }
        if ($eventDate === '') {
            throw new RuntimeException('Add a date for the event, or press Fill.');
        }
        if (mb_strlen($eventWhen) > PostRecordParser::EVENT_WHEN_MAX_LENGTH) {
            throw new RuntimeException('event_when must be at most ' . PostRecordParser::EVENT_WHEN_MAX_LENGTH . ' characters.');
        }

        return $eventWhen;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function assertEventSupportAllowsInput(array $input): void
    {
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)) {
            return;
        }

        foreach (['event_date', 'event_end_date', 'event_location', 'event_link', 'event_time', 'event_end_time'] as $field) {
            if (trim((string) ($input[$field] ?? '')) !== '') {
                throw new RuntimeException('Event support is disabled for this site.');
            }
        }
    }

    private function buildReplyPostRecord(
        string $postId,
        string $createdAt,
        string $boardTags,
        string $threadId,
        string $parentId,
        string $body,
        ?string $authorIdentityId,
        ?array $agentResponse = null,
        ?string $bodyFormat = null,
        ?string $theme = null
    ): string {
        return "Post-ID: {$postId}\n"
            . "Created-At: {$createdAt}\n"
            . "Board-Tags: {$boardTags}\n"
            . "Thread-ID: {$threadId}\n"
            . "Parent-ID: {$parentId}\n"
            . ($authorIdentityId !== null ? "Author-Identity-ID: {$authorIdentityId}\n" : '')
            . ($agentResponse !== null ? \ForumRewrite\Canonical\AgentResponseMetadata::toHeaders($agentResponse) : '')
            . ($bodyFormat !== null ? "Body-Format: {$bodyFormat}\n" : '')
            . ($theme !== null ? "Theme: {$theme}\n" : '')
            . "\n{$body}";
    }

    private function assertReplyTarget(string $threadId, string $parentId): void
    {
        $rootRemoval = \ForumRewrite\Canonical\LabelRemoval::read($this->repositoryRoot, $threadId);
        if (($rootRemoval['operation'] ?? null) === 'delete') {
            if ($rootRemoval['post']['thread_id'] !== $threadId || $rootRemoval['post']['parent_id'] !== null) {
                throw new RuntimeException('Target is not a thread root.');
            }
        } else {
            $thread = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($threadId));
            if ($thread->threadId !== null) throw new RuntimeException('Target is not a thread root.');
        }
        $parentRemoval = \ForumRewrite\Canonical\LabelRemoval::read($this->repositoryRoot, $parentId);
        $parentThreadId = ($parentRemoval['operation'] ?? null) === 'delete'
            ? $parentRemoval['post']['thread_id'] : (($parent = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($parentId)))->threadId ?? $parent->postId);
        if ($parentThreadId !== $threadId) throw new RuntimeException('Parent post must belong to the target thread.');
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requirePreparedAuthorIdentityId(array $input): string
    {
        $authorIdentityId = $this->resolveAuthorIdentityId($input);
        if ($authorIdentityId === null) {
            throw new RuntimeException('author_identity_id is required for signed prepare.');
        }

        return $authorIdentityId;
    }

    /**
     * Prepares the canonical retraction record for the post's author to sign. A retraction
     * that already exists is not re-signed; its derived-state refresh is retried instead.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareRetraction(array $input): array
    {
        $input = self::retractionTargetInput($input);
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $totalStartedAt = hrtime(true);
            $authorIdentityId = $this->requireOpenPgpIdentityId((string) ($input['actor_identity_id'] ?? $input['author_identity_id'] ?? ''), 'author_identity_id');
            $postId = $this->requireAsciiToken((string) ($input['post_id'] ?? ''), 'post_id');
            $accepted = AcceptedRetraction::read($this->repositoryRoot, $postId);
            if ($accepted !== null) {
                if ($accepted['actor'] !== $authorIdentityId && $accepted['post']['author_identity_id'] !== $authorIdentityId) {
                    throw new RuntimeException('Only the original actor or author can retry this retraction.');
                }
                $commit = RetractionDeletion::commit($this->repositoryRoot, $accepted);
                $this->staleMarker()->mark(['reason' => 'retraction_retry', 'commit_sha' => $commit]);
                return $this->retractionResult($postId, $accepted['post']['thread_id'], AcceptedRetraction::requestPath($postId), null, [], hrtime(true) - $totalStartedAt, true, $commit);
            }
            if (RemovalTarget::family($postId) === 'post') {
                $post = $this->requireRetractablePost($postId, $authorIdentityId);
                $threadId = $post->threadId ?? $post->postId;
                $targetAuthor = $post->authorIdentityId ?? \ForumRewrite\Canonical\PostRetractionRecord::GUEST_AUTHOR;
            } else {
                $reaction = $this->requireRetractableReaction($postId, $authorIdentityId);
                $threadId = $reaction['thread_id'];
                $targetAuthor = $reaction['author_identity_id'];
            }
            $recordPath = CanonicalPathResolver::postRetraction(PostRetractionRecordParser::RECORD_ID_PREFIX . $postId);

            $createdAt = $this->canonicalTimestampNow();
            $contents = 'Record-ID: ' . PostRetractionRecordParser::RECORD_ID_PREFIX . $postId . "\n"
                . "Created-At: {$createdAt}\n"
                . RemovalTarget::ID . ": {$postId}\n"
                . "Operation: retract\n"
                . "Author-Identity-ID: {$targetAuthor}\n"
                . ($targetAuthor === $authorIdentityId ? '' : "Actor-Identity-ID: {$authorIdentityId}\nRetraction-Class: operator\n")
                . "\n";
            (new PostRetractionRecordParser())->parse($contents);

            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'retraction',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'author_identity_id' => $authorIdentityId,
                'created_at' => $createdAt,
            ]);

            return array_merge($prepared, [
                'status' => 'ok',
                'post_id' => $postId,
                'target_id' => $postId,
                'thread_id' => $threadId,
                'record_path' => $recordPath,
                'canonical_record' => $contents,
                'already_retracted' => false,
                'timings' => ['total' => $this->elapsedMilliseconds($totalStartedAt)],
            ]);
        });
    }

    /**
     * Verifies the author's detached signature, commits the tombstone, and refreshes derived
     * state. The result's `retraction_status` is `complete`, or `partial` with the failed step
     * when the commit succeeded but a refresh did not; a repeat call retries the refresh.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedRetraction(array $input): array
    {
        $input = self::retractionTargetInput($input);
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            // A response can be lost after commit and prepared-token cleanup. Only an
            // exact replay of the retained signed action may use this recovery path.
            if (!is_file($this->preparedPostPath($prepareToken))) {
                $id = $this->requireAsciiToken((string) ($input['post_id'] ?? ''), 'post_id');
                $accepted = AcceptedRetraction::read($this->repositoryRoot, $id);
                $actor = (string) ($input['actor_identity_id'] ?? $input['author_identity_id'] ?? '');
                if ($accepted !== null && $actor === $accepted['actor']
                    && ($input['record_path'] ?? '') === AcceptedRetraction::requestPath($id)
                    && ($input['canonical_record'] ?? '') === $accepted['signed_request']
                    && $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature') === $accepted['signature']) {
                    $commit = RetractionDeletion::commit($this->repositoryRoot, $accepted);
                    $this->staleMarker()->mark(['reason' => 'retraction_retry', 'commit_sha' => $commit]);
                    return $this->retractionResult($id, $accepted['post']['thread_id'], AcceptedRetraction::requestPath($id), null, [], hrtime(true) - $totalStartedAt, true, $commit);
                }
            }
            $prepared = $this->loadPreparedPost($prepareToken);

            if (($prepared['kind'] ?? '') !== 'retraction') {
                throw new RuntimeException('Prepared post is not a retraction.');
            }
            if (strtotime((string) $prepared['expires_at']) < time()) {
                throw new RuntimeException('Prepared post has expired.');
            }

            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) $prepared['canonical_sha256']) {
                throw new RuntimeException('Prepared post canonical record mismatch.');
            }

            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $postId = $this->requirePreparedMatch($input, $prepared, 'post_id');
            $authorIdentityId = $this->requireOpenPgpIdentityId(
                $this->requirePreparedMatch(array_merge($input, ['author_identity_id' => $input['actor_identity_id'] ?? $input['author_identity_id'] ?? '']), $prepared, 'author_identity_id'),
                'author_identity_id'
            );

            $record = (new PostRetractionRecordParser())->parse($canonicalRecord);
            if ($record->postId !== $postId
                || $record->signerIdentityId() !== $authorIdentityId
                || CanonicalPathResolver::postRetraction($record->recordId) !== $recordPath
            ) {
                throw new RuntimeException('Prepared retraction canonical record does not match prepared metadata.');
            }

            $accepted = AcceptedRetraction::read($this->repositoryRoot, $postId);
            if ($accepted !== null) {
                if ($accepted['actor'] !== $authorIdentityId && $accepted['post']['author_identity_id'] !== $authorIdentityId) {
                    throw new RuntimeException('Only the original actor or author can retry this retraction.');
                }
                $commit = RetractionDeletion::commit($this->repositoryRoot, $accepted);
                $this->staleMarker()->mark(['reason' => 'retraction_retry', 'commit_sha' => $commit]);
                return $this->retractionResult($postId, $accepted['post']['thread_id'], AcceptedRetraction::requestPath($postId), null, [], hrtime(true) - $totalStartedAt, true, $commit);
            }
            $isReaction = RemovalTarget::family($postId) !== 'post';
            if ($isReaction) {
                $reaction = $this->requireRetractableReaction($postId, $authorIdentityId);
                $targetAuthor = $reaction['author_identity_id'];
                $threadId = $reaction['thread_id'];
            } else {
                $post = $this->requireRetractablePost($postId, $authorIdentityId);
                $targetAuthor = $post->authorIdentityId ?? \ForumRewrite\Canonical\PostRetractionRecord::GUEST_AUTHOR;
                $threadId = $post->threadId ?? $post->postId;
            }
            if ($record->authorIdentityId !== $targetAuthor) {
                throw new RuntimeException('Retraction target author mismatch.');
            }

            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($authorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }

            $attribution = $record->classification === 'operator'
                ? $this->retractionAttribution($record) : 'author';
            $phaseStartedAt = hrtime(true);
            $acceptedRequest = new \ForumRewrite\Canonical\PostRetractionRecord(
                $record->recordId, $record->createdAt, $record->postId, $record->operation,
                $record->authorIdentityId, $record->actorIdentityId, $record->classification, true);
            $sourceHash = null;
            foreach (RemovalTarget::sourceCandidates($postId) as $candidate) {
                if (is_file($this->repositoryRoot . '/' . $candidate)) { $sourceHash = hash_file('sha256', $this->repositoryRoot . '/' . $candidate); break; }
            }
            if ($isReaction) {
                $accepted = AcceptedRetraction::prepareReaction($reaction, $acceptedRequest, $canonicalRecord, $signature, $attribution, (string) $sourceHash);
                $commitSha = RetractionDeletion::commit($this->repositoryRoot, $accepted);
                $this->deletePreparedPost($prepareToken);
                $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);
                $failedStep = $this->refreshAfterReactionRetraction($reaction, $commitSha, $timings);
                return $this->retractionResult($postId, $threadId, AcceptedRetraction::requestPath($postId), $failedStep, $timings, hrtime(true) - $totalStartedAt, false, $commitSha);
            }
            $accepted = AcceptedRetraction::prepare($post, $acceptedRequest, $canonicalRecord, $signature, $attribution, $sourceHash);
            // Decided before the commit: the targeted update needs a read model current at this
            // HEAD, so commits it has not seen are caught up first (never a build).
            // A key bootstrap record is an identity record, which has no targeted removal.
            $isKeyBootstrap = in_array(KeyBootstrapReplay::TAG, $post->boardTags, true);
            $this->bringReadModelToHead('retraction update');
            $updateContext = $isKeyBootstrap ? null : RemovalUpdateContext::forPost($this->repositoryRoot, $this->databasePath, $postId);
            // Still waiting for a worker's build: the post can at least be hidden in the read
            // model as it is, so the retraction shows at once.
            $waitingContext = !$isKeyBootstrap && $updateContext === null && $this->readModelNotCurrentReason() === self::STALE_MARKER_PRESENT
                ? RemovalUpdateContext::forPost($this->repositoryRoot, $this->databasePath, $postId, true) : null;
            $commitSha = RetractionDeletion::commit($this->repositoryRoot, $accepted);
            $recordPath = AcceptedRetraction::requestPath($postId);
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);
            $this->deletePreparedPost($prepareToken);

            $failedStep = null;
            $targetedTimings = $updateContext === null ? null : $this->applyRetractionToOnePost($postId, $commitSha);
            if ($targetedTimings !== null) {
                $timings = array_merge($timings, $targetedTimings);
                try {
                    $this->invalidator()->invalidateRemovedPost($updateContext['thread_id'], $postId, $updateContext['tags'], $updateContext['profile_slug']);
                } catch (\Throwable) {
                    try {
                        $this->invalidateRetractedPostArtifacts();
                    } catch (\Throwable) {
                        $failedStep = 'artifact_invalidate';
                    }
                }
            } else {
                // No build inside the write (write_path Stage 4). The record is gone from the
                // repository; the rest of the read model is left to a worker's build. What must
                // not wait is done here, on the read model as it is.
                if ($isKeyBootstrap) {
                    // The grant the record carried is withdrawn now; its page follows.
                    $this->applyKeepingHead(fn (IncrementalReadModelUpdater $updater) => $updater->applyApprovalSeedWrite($commitSha));
                    $handoff = $this->handOffReadModelUpdate('retraction update', 'a key bootstrap record has no targeted removal', 'no_targeted_path', $commitSha, $threadId);
                } elseif ($updateContext === null) {
                    if ($waitingContext !== null) {
                        // The post is hidden now; the build follows.
                        $this->applyWhileWaiting(fn (IncrementalReadModelUpdater $updater) => $this->applyRemovalWith($updater, $postId, $commitSha));
                    }
                    $handoff = $this->handOffReadModelUpdate('retraction update',
                        $this->readModelNotCurrentReason() ?? 'post not in the read model', 'not_current', $commitSha, $threadId);
                } else {
                    // The targeted removal refused (a hidden post, an identity record, a post in
                    // an author change) or threw. A catch-up would run the same update, so the
                    // worker builds.
                    $handoff = $this->handOffReadModelUpdate('retraction update', $this->lastRetractionUpdateError ?? 'targeted update failed', 'update_failed', $commitSha, $threadId, false);
                }
                $timings = array_merge($timings, $handoff);
                try {
                    $this->invalidateRetractedPostArtifacts();
                } catch (\Throwable) {
                    $failedStep ??= 'artifact_invalidate';
                }
            }

            return $this->retractionResult($postId, $threadId, $recordPath, $failedStep, $timings, hrtime(true) - $totalStartedAt, false, $commitSha);
        });
    }

    /**
     * Prepares a signed change of how an existing post displays (Markdown or plain). The actor
     * is the post's author or a root-approved operator; the post itself is never rewritten.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function preparePostFormat(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $totalStartedAt = hrtime(true);
            $actor = $this->requireOpenPgpIdentityId((string) ($input['actor_identity_id'] ?? $input['author_identity_id'] ?? ''), 'author_identity_id');
            $postId = $this->requireAsciiToken((string) ($input['post_id'] ?? ''), 'post_id');
            $format = strtolower(trim((string) ($input['body_format'] ?? '')));
            if (!in_array($format, PostRecord::FORMATS, true)) {
                throw new RuntimeException('body_format must be markdown or plain.');
            }
            $post = $this->requireFormattablePost($postId, $actor);
            $threadId = $post->threadId ?? $post->postId;
            $createdAt = $this->canonicalTimestampNow();
            // Order between switches comes from Created-At, so each one must be strictly later.
            $latest = $this->latestPostFormatCreatedAt($postId);
            if ($latest !== null && $createdAt <= $latest) {
                $createdAt = gmdate('Y-m-d\TH:i:s\Z', strtotime($latest) + 1);
            }
            $recordId = \ForumRewrite\Canonical\PostFormatRecordParser::RECORD_ID_PREFIX . $postId . '-' . preg_replace('/\D/', '', $createdAt) . '-' . bin2hex(random_bytes(4));
            $contents = "Record-ID: {$recordId}\nCreated-At: {$createdAt}\nPost-ID: {$postId}\nBody-Format: {$format}\nActor-Identity-ID: {$actor}\n\n";
            (new \ForumRewrite\Canonical\PostFormatRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::postFormat($recordId);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'post-format',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'author_identity_id' => $actor,
                'created_at' => $createdAt,
            ]);

            return array_merge($prepared, [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'body_format' => $format,
                'record_path' => $recordPath,
                'canonical_record' => $contents,
                'timings' => ['total' => $this->elapsedMilliseconds($totalStartedAt)],
            ]);
        });
    }

    /**
     * Verifies the actor's signature, commits the format record and its signature, and updates
     * derived state. Replaying an already accepted request returns the same result.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPreparedPostFormat(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $totalStartedAt = hrtime(true);
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            if (!is_file($this->preparedPostPath($prepareToken))) {
                // The response may be lost after commit and token cleanup: an exact replay succeeds.
                $recordPath = (string) ($input['record_path'] ?? '');
                $existing = str_starts_with($recordPath, 'records/post-formats/') && !str_contains($recordPath, '..') ? $this->repositoryRoot . '/' . $recordPath : '';
                if ($existing !== '' && is_file($existing) && is_file($existing . '.asc')
                    && file_get_contents($existing) === $canonicalRecord && trim((string) file_get_contents($existing . '.asc')) === trim($signature)) {
                    $record = (new \ForumRewrite\Canonical\PostFormatRecordParser())->parse($canonicalRecord);
                    return ['status' => 'ok', 'post_id' => $record->postId, 'body_format' => $record->bodyFormat, 'record_path' => $recordPath, 'already_applied' => true,
                        'timings' => ['total' => $this->elapsedMilliseconds($totalStartedAt)]];
                }
            }
            $prepared = $this->loadPreparedPost($prepareToken);
            if (($prepared['kind'] ?? '') !== 'post-format') {
                throw new RuntimeException('Prepared request is not a post-format change.');
            }
            if (strtotime((string) $prepared['expires_at']) < time()) {
                throw new RuntimeException('Prepared post has expired.');
            }
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) $prepared['canonical_sha256']) {
                throw new RuntimeException('Prepared post canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $postId = $this->requirePreparedMatch($input, $prepared, 'post_id');
            $actor = $this->requireOpenPgpIdentityId(
                $this->requirePreparedMatch(array_merge($input, ['author_identity_id' => $input['actor_identity_id'] ?? $input['author_identity_id'] ?? '']), $prepared, 'author_identity_id'),
                'author_identity_id'
            );
            $record = (new \ForumRewrite\Canonical\PostFormatRecordParser())->parse($canonicalRecord);
            if ($record->postId !== $postId || $record->actorIdentityId !== $actor || CanonicalPathResolver::postFormat($record->recordId) !== $recordPath) {
                throw new RuntimeException('Prepared post-format record does not match prepared metadata.');
            }
            $post = $this->requireFormattablePost($postId, $actor);
            $latest = $this->latestPostFormatCreatedAt($postId);
            if ($latest !== null && $record->createdAt <= $latest) {
                throw new RuntimeException('A newer format change for this post was saved first. Prepare the change again.');
            }
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($actor);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }

            $this->writeFile($recordPath, $canonicalRecord);
            $this->writeFile($recordPath . '.asc', $signature);
            $commitSha = $this->commitCanonicalWrite([$recordPath, $recordPath . '.asc'], 'Set post format ' . $postId . ' to ' . $record->bodyFormat)['commit_sha'];
            $this->deletePreparedPost($prepareToken);
            $failedStep = null;
            try {
                if ($this->canIncrementallyUpdateReadModel()) {
                    $this->incrementalReadModelUpdater()->applyPostFormatWrite($postId, $commitSha);
                } else {
                    $this->handOffReadModelUpdate('post format update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);
                }
            } catch (\Throwable) {
                $failedStep = 'read_model_refresh';
                $this->staleMarker()->mark(['reason' => 'post_format_refresh_failed', 'commit_sha' => $commitSha, 'failed_at' => gmdate('c')]);
            }
            try {
                $this->invalidator()->invalidateBoardThread($post->threadId ?? $post->postId);
            } catch (\Throwable) {
                $failedStep ??= 'artifact_invalidate';
            }

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $post->threadId ?? $post->postId,
                'body_format' => $record->bodyFormat,
                'record_path' => $recordPath,
                'commit_sha' => $commitSha,
                'failed_step' => $failedStep,
                'timings' => ['total' => $this->elapsedMilliseconds($totalStartedAt)],
            ];
        }, true);
    }

    private function latestPostFormatCreatedAt(string $postId): ?string
    {
        $latest = null;
        foreach ($this->canonicalRepository->loadPostFormatsFor($postId) as $record) {
            if ($latest === null || $record->createdAt > $latest) {
                $latest = $record->createdAt;
            }
        }

        return $latest;
    }

    /** The author, or a root-approved operator, may switch an ordinary post that still exists. */
    private function requireFormattablePost(string $postId, string $actor): PostRecord
    {
        $post = null;
        foreach (CanonicalPathResolver::postCandidates($postId) as $candidate) {
            if (is_file($this->repositoryRoot . '/' . $candidate)) {
                $post = $this->canonicalRepository->loadPost($candidate);
                break;
            }
        }
        if ($post === null || AcceptedRetraction::read($this->repositoryRoot, $postId) !== null) {
            throw new RuntimeException('Post to switch was not found.');
        }
        if (RetractedPosts::isAuthorityPost($post)) {
            throw new RuntimeException('Identity, approval, and invitation records keep their format.');
        }
        if ($post->authorIdentityId !== $actor) {
            $allowed = $this->isApprovedIdentity($actor)
                && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->repositoryRoot, $actor);
            if (!$allowed) {
                throw new RuntimeException('Only the post author or an approved operator can change its format.');
            }
        }

        return $post;
    }

    /** Local acceptance metadata only: never part of the signer's canonical record. */
    private function retractionAttribution(\ForumRewrite\Canonical\PostRetractionRecord $record): string
    {
        $username = null;
        try {
            $pdo = $this->readModelPdo();
            $metadata = ReadModelMetadata::readMetadata($pdo);
            $fresh = !$this->staleMarker()->exists()
                && ReadModelMetadata::hasExpectedSchemaIdentity($metadata)
                && realpath($metadata['repository_root'] ?? '') === realpath($this->repositoryRoot)
                && ($metadata['repository_head'] ?? '') === ReadModelMetadata::repositoryHead($this->repositoryRoot)
                && trim($this->runGitCommand(['status', '--porcelain', '--', 'records'], 'Cannot inspect account evidence')) === '';
            if ($fresh) {
                $query = $pdo->prepare('SELECT username_token, is_approved FROM profiles WHERE identity_id = ?');
                $query->execute([$record->signerIdentityId()]);
                $actor = $query->fetch(\PDO::FETCH_ASSOC);
                $query->execute([$record->authorIdentityId]);
                $author = $query->fetch(\PDO::FETCH_ASSOC);
                if ($actor && $author && (int) $actor['is_approved'] === 1 && (int) $author['is_approved'] === 1
                    && $actor['username_token'] !== '' && $actor['username_token'] !== null
                    && $actor['username_token'] === $author['username_token']) {
                    // Empty legacy bootstrap names are displayed as "guest" in profiles;
                    // that fallback is not evidence of a shared canonical account name.
                    $names = [];
                    foreach ([$record->signerIdentityId(), $record->authorIdentityId] as $identityId) {
                        $identityPath = CanonicalPathResolver::identity(substr($identityId, 8));
                        $bootstrap = (new \ForumRewrite\Canonical\GenericTextRecordParser())->parse((string) file_get_contents($this->repositoryRoot . '/' . $identityPath));
                        $names[] = $bootstrap->headers['Username'] ?? '';
                    }
                    [$actorName, $authorName] = $names;
                    if (trim($actorName) !== '' && trim($authorName) !== ''
                        && strtolower($actorName) === $actor['username_token']
                        && strtolower($authorName) === $author['username_token']) {
                        $username = $actor['username_token'];
                    }
                }
            }
        } catch (\Throwable) {
            // Presentation uncertainty must neither grant authority nor prevent a valid retraction.
        }
        return $username === null ? 'operator' : 'author';
    }

    /**
     * A like the actor may retract: their own, or anyone's for a current operator. Other reactions
     * (flags, labels, labels owned by a post's hashtags) are listed but not retractable yet.
     *
     * @return array{record_id: string, thread_id: string, target_post_id: string, created_at: string, author_identity_id: string}
     */
    private function requireRetractableReaction(string $recordId, string $actorIdentityId): array
    {
        $described = \ForumRewrite\Canonical\ReactionTarget::describe($this->repositoryRoot, $recordId);
        if (!$described['is_like']) {
            throw new RuntimeException('Only likes can be retracted for now.');
        }
        $reaction = array_intersect_key($described, array_flip(['record_id', 'thread_id', 'target_post_id', 'created_at', 'author_identity_id']));
        if ($reaction['record_id'] !== $recordId || $reaction['author_identity_id'] === '') {
            throw new RuntimeException('Only likes with a signing author can be retracted.');
        }
        if ($reaction['author_identity_id'] !== $actorIdentityId
            && !($this->isApprovedIdentity($actorIdentityId) && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->repositoryRoot, $actorIdentityId))) {
            throw new RuntimeException('Only the person who liked this can retract it. An approved operator may also retract it.');
        }
        return $reaction;
    }

    /**
     * Retracting a like changes one thread's labels or one post's reactions: the like path's own
     * targeted update re-derives them from the remaining files, falling back to a full rebuild.
     *
     * @param array<string, string> $reaction
     * @param array<string, int|float> $timings
     */
    private function refreshAfterReactionRetraction(array $reaction, string $commitSha, array &$timings): ?string
    {
        try {
            $timings = array_merge($timings, RemovalTarget::family($reaction['record_id']) === 'thread-label'
                ? $this->synchronizeThreadLabelDerivedState($reaction['thread_id'], $commitSha)
                : $this->synchronizePostReactionDerivedState($reaction['target_post_id'], $commitSha));
        } catch (RuntimeException) {
            return 'read_model_refresh';
        }
        try {
            // Same pages a like refreshes: a reply's own page, or the thread for a root.
            if ($reaction['target_post_id'] !== $reaction['thread_id']) {
                $this->invalidator()->invalidateReply($reaction['thread_id'], $reaction['target_post_id']);
            } else {
                $this->invalidator()->invalidateBoardThread($reaction['thread_id']);
            }
        } catch (\Throwable) {
            return 'artifact_invalidate';
        }
        return null;
    }

    private function requireRetractablePost(string $postId, string $authorIdentityId): PostRecord
    {
        $post = null;
        foreach (CanonicalPathResolver::postCandidates($postId) as $candidate) {
            if (is_file($this->repositoryRoot . '/' . $candidate)) {
                $post = $this->canonicalRepository->loadPost($candidate);
                break;
            }
        }
        if ($post === null) {
            throw new RuntimeException('Post to retract was not found.');
        }
        if ($post->authorIdentityId !== $authorIdentityId) {
            $allowed = $this->isApprovedIdentity($authorIdentityId)
                && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->repositoryRoot, $authorIdentityId);
            if (!$allowed) {
                throw new RuntimeException($post->authorIdentityId === null
                    ? 'Only an approved operator can retract a guest post.'
                    : 'Only the post author can retract this post. An approved operator may also retract it.');
            }
        }
        // An operator (never its author) may retract a key bootstrap record; see RetractedPosts::retractable().
        if (!RetractedPosts::retractable($post, $post->authorIdentityId !== $authorIdentityId)) {
            throw new RuntimeException('Identity, approval, and invitation records cannot be retracted.');
        }

        return $post;
    }

    /**
     * A retracted post can appear in tag, profile, listing, and snapshot artifacts as well as
     * its own pages, so every generated presentation file is retired, not just the thread's.
     */
    /**
     * Updates the read model for the retracted post only, the same way `delete-record` does
     * for an operator deletion: a full rebuild produces the same placeholder. Returns null when
     * that fails; the caller then leaves the update to a worker.
     *
     * @return array<string, float>|null
     */
    private function applyRetractionToOnePost(string $postId, string $commitSha): ?array
    {
        $this->lastRetractionUpdateError = null;
        try {
            $timings = $this->applyRemovalWith(new IncrementalReadModelUpdater($this->databasePath, $this->repositoryRoot), $postId, $commitSha);
        } catch (\Throwable $error) {
            $this->lastRetractionUpdateError = $error->getMessage();

            return null;
        }
        $this->staleMarker()->clear();

        return $timings;
    }

    /** @return array<string, float> */
    private function applyRemovalWith(IncrementalReadModelUpdater $updater, string $postId, string $commitSha): array
    {
        $removal = \ForumRewrite\Canonical\AcceptedRemoval::read($this->repositoryRoot, $postId);
        if ($removal === null) {
            throw new RuntimeException('no accepted removal record');
        }

        return $updater->applyPostRemoval($removal, AcceptedRetraction::path($postId), array_keys($removal['labels'] ?? []), $commitSha);
    }

    private function invalidateRetractedPostArtifacts(): void
    {
        $this->invalidator()->invalidateAllGeneratedPresentation();
    }

    /**
     * When the retraction was already committed and derived state is still stale, the refresh
     * is retried here so repeating the request recovers a partial retraction.
     *
     * @param array<string, float> $timings
     * @return array<string, mixed>
     */
    /**
     * Retraction calls name their target as target_id; post_id stays an alias for older clients.
     * Both may be sent only when they agree. Downstream code reads the resolved value as post_id.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function retractionTargetInput(array $input): array
    {
        $target = (string) ($input['target_id'] ?? '');
        $alias = (string) ($input['post_id'] ?? '');
        if ($target !== '' && $alias !== '' && $target !== $alias) {
            throw new RuntimeException('target_id and post_id name different records; send target_id only.');
        }
        $input['post_id'] = $target !== '' ? $target : $alias;
        unset($input['target_id']);
        return $input;
    }

    private function retractionResult(
        string $postId,
        string $threadId,
        string $recordPath,
        ?string $failedStep,
        array $timings,
        float|int $elapsedNanoseconds,
        bool $alreadyRetracted,
        ?string $commitSha = null,
    ): array {
        if ($alreadyRetracted && $this->staleMarker()->exists()) {
            // Repeating the request after a partial retraction: the write already tried the
            // catch-up when it started; what is left is the worker's. Make sure one is asked.
            $this->requestReadModelWorker();
        }

        if ($alreadyRetracted) {
            try { $this->invalidateRetractedPostArtifacts(); }
            catch (\Throwable) { $failedStep ??= 'artifact_invalidate'; }
        }

        $cleanupStatus = 'pending';
        if ($this->enqueueRetractionSweep !== null) {
            try { ($this->enqueueRetractionSweep)(); }
            catch (\Throwable) { $cleanupStatus = 'failed'; }
        }

        $labelCleanup = [];
        // Independently authored labels/replies are not retraction cleanup targets.

        $timings['total'] = round($elapsedNanoseconds / 1000000, 1);

        return [
            'status' => 'ok',
            'retraction_status' => $failedStep === null ? 'complete' : 'partial',
            'cleanup_status' => $cleanupStatus,
            'label_cleanup_status' => $labelCleanup === [] ? 'complete' : 'unresolved',
            'unresolved_label_records' => $labelCleanup,
            'failed_step' => $failedStep,
            'already_retracted' => $alreadyRetracted,
            'post_id' => $postId,
            'target_id' => $postId,
            'thread_id' => $threadId,
            'record_path' => $recordPath,
            'signature_path' => $recordPath . '.asc',
            'acceptance_path' => AcceptedRetraction::path($postId),
            'commit_sha' => $commitSha,
            'timings' => $timings,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function applyThreadTag(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $tag = $this->normalizeThreadTag((string) ($input['tag'] ?? ''), $this->isQdbInstance());
            $authorIdentityId = $this->requireOpenPgpIdentityId((string) ($input['author_identity_id'] ?? ''), 'author_identity_id');
            $createdAt = $this->canonicalTimestampNow();
            $actionAt = $this->optionalOfflineActionAt($input);
            $intentId = $this->optionalOfflineIntentId($input);

            $thread = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($threadId));
            if ($thread->threadId !== null) {
                throw new RuntimeException('thread_id must refer to a root thread.');
            }

            $isQdbCaptionVote = $this->isQdbCaptionTag($tag);
            if ($isQdbCaptionVote && QdbQuoteNumbers::fromThreadId($threadId) === null) {
                throw new RuntimeException('QDB caption tags may be applied only to QDB quotes.');
            }

            $signed = $this->signedReactionInput('thread', $input, $threadId, $tag, $authorIdentityId);
            if (in_array($tag, QdbModeration::TAGS, true)) {
                $this->assertQdbModerationTag($threadId, $signed !== null, $authorIdentityId);
            }

            $viewerIsApproved = $this->isApprovedIdentity($authorIdentityId) ? 'yes' : 'no';
            if (($isQdbCaptionVote && $this->hasQdbVoteFromIdentity($threadId, $authorIdentityId))
                || $this->hasThreadTagFromIdentity($threadId, $tag, $authorIdentityId)) {
                $this->recoverReactionDerivedState();
                return [
                    'status' => 'ok',
                    'thread_id' => $threadId,
                    'tag' => $tag,
                    'score_total' => (string) $this->currentThreadScoreTotal($threadId),
                    'vote_count' => (string) $this->currentThreadVoteCount($threadId),
                    'author_identity_id' => $authorIdentityId,
                    'viewer_is_approved' => $viewerIsApproved,
                    'wrote_record' => 'no',
                    'action_at' => $actionAt ?? $createdAt,
                    'integration_at' => $createdAt,
                    'timings' => ['total' => $this->elapsedMilliseconds($totalStartedAt)],
                ];
            }

            $phaseStartedAt = hrtime(true);
            [$recordPath, $contents] = $signed ?? $this->buildReactionRecord(ReactionRecordParser::THREAD, $threadId, [$tag], $authorIdentityId, $createdAt, $actionAt, $intentId);
            if ($signed === null) {
                $this->writeFile($recordPath, $contents);
            } else {
                $this->beginSignedReactionWrite($signed);
                $this->writeSignedReactionPair($signed);
            }
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);

            $commitResult = $this->commitCanonicalWrite($signed === null ? [$recordPath] : $this->signedReactionPaths($signed), 'Apply thread tag ' . $tag . ' to ' . $threadId);
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];

            $timings = array_merge($timings, $this->synchronizeThreadLabelDerivedState($threadId, $commitSha));

            $phaseStartedAt = hrtime(true);
            $this->invalidator()->invalidateBoardThread($threadId);
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            if ($signed !== null) {
                $this->finishSignedReactionWrite($recordPath);
            }
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return [
                'status' => 'ok',
                'thread_id' => $threadId,
                'tag' => $tag,
                'score_total' => (string) $this->currentThreadScoreTotal($threadId),
                'vote_count' => (string) $this->currentThreadVoteCount($threadId),
                'author_identity_id' => $authorIdentityId,
                'viewer_is_approved' => $viewerIsApproved,
                'wrote_record' => 'yes',
                'commit_sha' => $commitSha,
                'action_at' => $actionAt ?? $createdAt,
                'integration_at' => $createdAt,
                'timings' => $timings,
            ];
        });
    }

    /**
     * System-only write path: sets a thread's subject when it is currently
     * empty. Never overwrites an existing subject, human-provided or
     * otherwise. No public API endpoint calls this directly - callers are
     * trusted internal code (the media-embed title-fetch beacon), not
     * request input.
     */
    public function setThreadSubjectIfEmpty(string $threadId, string $subject): bool
    {
        $this->assertWritableRepository();

        $pdo = $this->readModelPdo();
        $stmt = $pdo->prepare('SELECT subject FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        unset($stmt, $pdo);
        if (!is_array($row)) {
            return false;
        }

        $currentSubject = $row['subject'];
        if ($currentSubject !== null && trim((string) $currentSubject) !== '') {
            return false;
        }

        $createdAt = $this->canonicalTimestampNow();
        [$recordPath, $contents] = $this->buildThreadSubjectRecord($threadId, $subject, $createdAt);
        $this->writeFile($recordPath, $contents);

        $commitResult = $this->commitCanonicalWrite([$recordPath], 'Set fetched title for thread ' . $threadId);
        $commitSha = $commitResult['commit_sha'];

        $this->synchronizeThreadSubjectDerivedState($threadId, $commitSha);
        $this->invalidator()->invalidateBoardThread($threadId);

        return true;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function applyPostTag(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $postId = $this->requireAsciiToken((string) ($input['post_id'] ?? ''), 'post_id');
            $post = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($postId));
            $threadId = $post->threadId ?? $post->postId;
            $unlockedTag = $this->unlockedPostTag((string) ($input['tag'] ?? ''), $post);
            $tag = $unlockedTag ?? ($this->isAgentTagOnBootstrapPost((string) ($input['tag'] ?? ''), $postId)
                ? AgentAccount::TAG
                : $this->normalizeThreadTag((string) ($input['tag'] ?? ''), false));
            $authorIdentityId = $this->requireOpenPgpIdentityId((string) ($input['author_identity_id'] ?? ''), 'author_identity_id');
            $createdAt = $this->canonicalTimestampNow();
            $actionAt = $this->optionalOfflineActionAt($input);
            $intentId = $this->optionalOfflineIntentId($input);

            $signed = $this->signedReactionInput('post', $input, $postId, $tag, $authorIdentityId);
            $viewerIsApproved = $this->isApprovedIdentity($authorIdentityId) ? 'yes' : 'no';
            // A state tag (resolved/closed/open) may be given again: the latest counted mark wins.
            $repeatable = $unlockedTag !== null && Tagsets::forRepository($this->repositoryRoot)->exclusiveGroupOf($tag) !== null;
            if ($repeatable
                ? $this->hasPostTagFromIdentity($postId, $tag, $authorIdentityId, $intentId ?? $this->signedIntentId($input) ?? '')
                : $this->hasPostTagFromIdentity($postId, $tag, $authorIdentityId)) {
                $state = $this->currentPostReactionState($postId);

                $this->recoverReactionDerivedState();
                return [
                    'status' => 'ok',
                    'post_id' => $postId,
                    'thread_id' => $threadId,
                    'tag' => $tag,
                    'post_score_total' => (string) $state['post_score_total'],
                    'approved_flag_count' => (string) $state['approved_flag_count'],
                    'is_hidden' => $state['is_hidden'] ? 'yes' : 'no',
                    'author_identity_id' => $authorIdentityId,
                    'viewer_is_approved' => $viewerIsApproved,
                    'wrote_record' => 'no',
                    'action_at' => $actionAt ?? $createdAt,
                    'integration_at' => $createdAt,
                    'timings' => ['total' => $this->elapsedMilliseconds($totalStartedAt)],
                ];
            }

            $phaseStartedAt = hrtime(true);
            [$recordPath, $contents] = $signed ?? $this->buildReactionRecord(ReactionRecordParser::POST, $postId, [$tag], $authorIdentityId, $createdAt, $actionAt, $intentId);
            if ($signed === null) {
                $this->writeFile($recordPath, $contents);
            } else {
                $this->beginSignedReactionWrite($signed);
                $this->writeSignedReactionPair($signed);
            }
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);

            $commitResult = $this->commitCanonicalWrite($signed === null ? [$recordPath] : $this->signedReactionPaths($signed), 'Apply post tag ' . $tag . ' to ' . $postId);
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];

            $timings = array_merge($timings, $this->synchronizePostReactionDerivedState($postId, $commitSha, [$recordPath]));

            $phaseStartedAt = hrtime(true);
            if ($post->isReply()) {
                $this->invalidator()->invalidateReply($threadId, $postId);
            } else {
                $this->invalidator()->invalidateBoardThread($postId);
            }
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            if ($signed !== null) {
                $this->finishSignedReactionWrite($recordPath);
            }
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            $state = $this->currentPostReactionState($postId);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'tag' => $tag,
                'post_score_total' => (string) $state['post_score_total'],
                'approved_flag_count' => (string) $state['approved_flag_count'],
                'is_hidden' => $state['is_hidden'] ? 'yes' : 'no',
                'author_identity_id' => $authorIdentityId,
                'viewer_is_approved' => $viewerIsApproved,
                'wrote_record' => 'yes',
                'commit_sha' => $commitSha,
                'action_at' => $actionAt ?? $createdAt,
                'integration_at' => $createdAt,
                'timings' => $timings,
            ];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function applySignedReaction(array $input): array
    {
        $canonicalRecord = (string) ($input['canonical_record'] ?? '');
        $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
        $intentId = $this->intentField($canonicalRecord, 'Intent-ID');
        $action = $this->intentField($canonicalRecord, 'Action');
        $targetKind = $this->intentField($canonicalRecord, 'Target-Kind');
        $targetId = $this->intentField($canonicalRecord, 'Target-ID');
        $actionAt = $this->intentField($canonicalRecord, 'Action-At');
        $authorIdentityId = $this->intentField($canonicalRecord, 'Author-Identity-ID');
        $payloadJson = $this->intentField($canonicalRecord, 'Payload');
        if (!str_starts_with($canonicalRecord, "Schema: Forum Offline Intent v1\n") || $action !== 'reaction') {
            throw new RuntimeException('Signed offline intent is not a reaction.');
        }
        $authorIdentityId = $this->requireOpenPgpIdentityId($authorIdentityId, 'author_identity_id');
        $this->optionalOfflineActionAt(['action_at' => $actionAt]);
        $intentId = $this->optionalOfflineIntentId(['intent_id' => $intentId]);
        if ($intentId === null) {
            throw new RuntimeException('intent_id is required for a signed reaction.');
        }
        try {
            $payload = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuntimeException('Signed offline intent payload is invalid.');
        }
        if (!is_array($payload) || ($payload['tag'] ?? '') !== 'like') {
            throw new RuntimeException('Signed offline reactions currently support Like only.');
        }
        [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($authorIdentityId);
        $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
        if (!$verification['ok']) {
            throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
        }

        $reactionInput = [
            'tag' => 'like',
            'author_identity_id' => $authorIdentityId,
            'action_at' => $actionAt,
            'intent_id' => $intentId,
        ];
        if ($targetKind === 'thread' && (string) ($payload['threadId'] ?? '') === $targetId) {
            return $this->applyThreadTag(array_merge($reactionInput, ['thread_id' => $targetId]));
        }
        if ($targetKind === 'post' && (string) ($payload['postId'] ?? '') === $targetId) {
            return $this->applyPostTag(array_merge($reactionInput, ['post_id' => $targetId]));
        }

        throw new RuntimeException('Signed offline reaction target does not match its payload.');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function linkIdentity(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $timings = [];
            $startedAt = hrtime(true);
            $this->assertWritableRepository();
            $publicKey = $this->normalizeAsciiBody((string) ($input['public_key'] ?? ''), 'public_key');

            $inspected = $this->timePhase($timings, 'gpg_key_inspect', fn (): array => $this->keyInspector->inspect($publicKey));
            $fingerprintUpper = $inspected['fingerprint'];
            $fingerprintLower = strtolower($fingerprintUpper);
            $username = $inspected['username'];
            $identityId = 'openpgp:' . $fingerprintLower;
            KeyRetirement::assertActive($this->repositoryRoot, $identityId);
            $postId = 'identity-openpgp-' . $fingerprintLower;

            $identityPath = 'records/identity/' . $postId . '.txt';
            if (is_file($this->repositoryRoot . '/' . $identityPath)) {
                throw new RuntimeException('Identity already exists for this fingerprint.');
            }

            [$bootstrapPostId, $bootstrapThreadId, $bootstrapPath] = $this->resolveBootstrapAnchor($input);

            $publicKeyPath = 'records/public-keys/openpgp-' . $fingerprintUpper . '.asc';
            $writtenPaths = [];
            if ($bootstrapPath !== null) {
                $writtenPaths[] = $bootstrapPath;
            }
            if (!is_file($this->repositoryRoot . '/' . $publicKeyPath)) {
                $this->writeFile($publicKeyPath, $publicKey);
                $writtenPaths[] = $publicKeyPath;
            }

            $contents = "Post-ID: {$postId}\n"
                . "Board-Tags: identity\n"
                . "Subject: identity bootstrap\n"
                . "Username: {$username}\n"
                . "Identity-ID: {$identityId}\n"
                . "Signer-Fingerprint: {$fingerprintUpper}\n"
                . "Bootstrap-By-Post: {$bootstrapPostId}\n"
                . "Bootstrap-By-Thread: {$bootstrapThreadId}\n"
                . "\n{$publicKey}";

            (new IdentityBootstrapRecordParser())->parse($contents);
            $this->writeFile($identityPath, $contents);
            $writtenPaths[] = $identityPath;
            $commitResult = $this->commitCanonicalWrite($writtenPaths, 'Link identity ' . $postId);
            $commitSha = $commitResult['commit_sha'];
            $timings = array_merge($timings, $this->synchronizeIdentityDerivedState($identityPath, $commitSha));
            $this->timePhase($timings, 'artifact_invalidate', function () use ($fingerprintLower, $bootstrapThreadId, $bootstrapPostId): void {
                $this->invalidator()->invalidateIdentityLink(
                    'openpgp-' . $fingerprintLower,
                    $bootstrapThreadId,
                    $bootstrapPostId
                );
            });
            $timings['write_total'] = $this->elapsedMilliseconds($startedAt);

            return [
                'status' => 'ok',
                'identity_id' => $identityId,
                'profile_slug' => 'openpgp-' . $fingerprintLower,
                'username' => $username,
                'bootstrap_post_id' => $bootstrapPostId,
                'bootstrap_thread_id' => $bootstrapThreadId,
                'commit_sha' => $commitSha,
                'timings' => array_merge($commitResult['timings'], $timings),
                'identity_update_metrics' => $this->identityUpdateMetrics,
            ];
        });
    }

    private function assertUsernameChangeAllowed(string $identityId, string $name): void
    {
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::USERNAME_CHANGES_ENABLED)) return;
        $identity = $this->canonicalRepository->loadIdentity(CanonicalPathResolver::identity(substr($identityId, 8)));
        $history = \ForumRewrite\ReadModel\ProfileNames::history($this->repositoryRoot);
        if (strtolower($identity->username) === 'guest' && !isset($history[$identityId]) && $name !== 'guest') return;
        throw new RuntimeException('Username changes are disabled. Only an unnamed guest may choose an initial name.');
    }

    /** Exact committed requests remain retryable after their prepare token is removed. */
    private function recoverProfileName(array $input): ?array
    {
        $contents = (string) ($input['canonical_record'] ?? '');
        if ($contents === '') return null;
        $record = (new \ForumRewrite\Canonical\ProfileNameRecordParser())->parse($contents);
        $path = 'records/profile-names/' . $record['Record-ID'] . '.txt';
        $identity = $record['Author-Identity-ID'];
        if (($input['record_path'] ?? '') !== $path || ($input['author_identity_id'] ?? '') !== $identity
            || !is_file($this->repositoryRoot . '/' . $path)) return null;
        if (file_get_contents($this->repositoryRoot . '/' . $path) !== $contents
            || !is_file($this->repositoryRoot . '/' . $path . '.asc')
            || file_get_contents($this->repositoryRoot . '/' . $path . '.asc') !== ($input['detached_signature'] ?? '')) return null;
        foreach ([$path, $path . '.asc'] as $relative) {
            if ($this->runGitCommand(['rev-parse', 'HEAD:' . $relative], 'Unable to verify saved name')
                !== $this->runGitCommand(['hash-object', '--', $relative], 'Unable to hash saved name')) return null;
        }
        $history = \ForumRewrite\ReadModel\ProfileNames::history($this->repositoryRoot)[$identity] ?? [];
        if (!in_array($record['Record-ID'], array_column($history, 'Record-ID'), true)) return null;
        $latest = $history[array_key_last($history)];
        $head = trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to inspect saved name'));
        $derived = $this->synchronizeProfileNameDerivedState($identity, $head, $this->readModelIsAtHead($head));
        return ['status' => 'ok', 'identity_id' => $identity, 'username' => $latest['Username'],
            'recovered' => true, 'commit_sha' => $head] + $derived;
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function prepareProfileName(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $identity = $this->requireOpenPgpIdentityId((string) ($input['author_identity_id'] ?? ''), 'author_identity_id');
            $this->publicKeyForIdentity($identity);
            $name = strtolower(trim((string) ($input['username'] ?? '')));
            if (preg_match('/^[a-z0-9._-]{1,80}$/D', $name) !== 1) throw new RuntimeException('Invalid profile name.');
            $this->assertUsernameChangeAllowed($identity, $name);
            $id = 'profile-name-' . bin2hex(random_bytes(16));
            $latest = \ForumRewrite\ReadModel\ProfileNames::latest($this->repositoryRoot)[$identity] ?? null;
            $createdAt = gmdate('Y-m-d\TH:i:s\Z', max(time(), $latest === null ? 0 : strtotime($latest['Created-At']) + 1));
            $contents = "Record-ID: {$id}\nCreated-At: " . $createdAt
                . "\nOperation: set-name\nAuthor-Identity-ID: {$identity}\nUsername: {$name}\n\n";
            (new \ForumRewrite\Canonical\ProfileNameRecordParser())->parse($contents);
            return $this->storePreparedPost('records/profile-names/' . $id . '.txt', $contents, [
                'kind' => 'profile-name', 'author_identity_id' => $identity, 'username' => $name,
            ]) + ['status' => 'ok', 'canonical_record' => $contents, 'record_path' => 'records/profile-names/' . $id . '.txt'];
        });
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function finalizePreparedProfileName(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $recovered = $this->recoverProfileName($input);
            if ($recovered !== null) return $recovered;
            $token = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($token);
            $contents = (string) ($input['canonical_record'] ?? '');
            if (($prepared['kind'] ?? '') !== 'profile-name' || strtotime($prepared['expires_at']) < time()
                || hash('sha256', $contents) !== $prepared['canonical_sha256']) {
                throw new RuntimeException('Prepared profile name mismatch or expiry.');
            }
            $identity = $this->requireOpenPgpIdentityId($this->requirePreparedMatch($input, $prepared, 'author_identity_id'), 'author_identity_id');
            $path = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $record = (new \ForumRewrite\Canonical\ProfileNameRecordParser())->parse($contents);
            if ($record['Author-Identity-ID'] !== $identity || $path !== 'records/profile-names/' . $record['Record-ID'] . '.txt') {
                throw new RuntimeException('Prepared profile name metadata mismatch.');
            }
            [$key, $fingerprint] = $this->publicKeyForIdentity($identity);
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            if (!$this->signatureVerifier->verifyDetached($key, $contents, $signature, $fingerprint)['ok']) {
                throw new RuntimeException('Profile name signature verification failed.');
            }
            $this->assertUsernameChangeAllowed($identity, $record['Username']);
            $latest = \ForumRewrite\ReadModel\ProfileNames::latest($this->repositoryRoot)[$identity] ?? null;
            if ($latest !== null && $record['Created-At'] <= $latest['Created-At']) {
                throw new RuntimeException('A newer username was saved. Retry to prepare a fresh name change.');
            }
            $wasCurrent = $this->readModelIsAtHead(trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to inspect the repository before saving the name')));
            $commit = ['commit_sha' => (new SignedPostTransaction($this->repositoryRoot))->accept(
                [$path => $contents, $path . '.asc' => $signature], 'Set profile name for ' . $identity)];
            $derived = $this->synchronizeProfileNameDerivedState($identity, $commit['commit_sha'], $wasCurrent);
            $this->deletePreparedPost($token);
            return ['status' => 'ok', 'identity_id' => $identity, 'username' => $record['Username'], 'commit_sha' => $commit['commit_sha']] + $derived;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareIdentityBootstrap(array $input): array
    {
        $timings = [];
        $totalStartedAt = hrtime(true);
        try {
            return $this->withTimedWriteLock(function () use ($input, &$timings, $totalStartedAt): array {
                $this->assertWritableRepository();
                $diagnosticContext = $this->identityBootstrapDiagnosticContext($input);
                $publicKey = $this->normalizeAsciiBody((string) ($input['public_key'] ?? ''), 'public_key');
                $inspected = $this->timePhase($timings, 'gpg_key_inspect', fn (): array => $this->keyInspector->inspect($publicKey));
                $fingerprintUpper = $inspected['fingerprint'];
                $fingerprintLower = strtolower($fingerprintUpper);
                $identityId = 'openpgp:' . $fingerprintLower;
            KeyRetirement::assertActive($this->repositoryRoot, $identityId);
                $identityPath = 'records/identity/identity-openpgp-' . $fingerprintLower . '.txt';
                if (is_file($this->repositoryRoot . '/' . $identityPath)) {
                    throw new RuntimeException('Identity already exists for this fingerprint.');
                }

                $postId = $this->generateRecordId('bootstrap');
                $createdAt = $this->canonicalTimestampNow();
                $contents = $this->buildThreadPostRecord(
                    $postId,
                    $createdAt,
                    self::HIDDEN_BOOTSTRAP_BOARD_TAGS,
                    'account bootstrap',
                    "Automatic account bootstrap anchor.\n",
                    $identityId,
                );
                (new PostRecordParser())->parse($contents);
                $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
                $prepared = $this->timePhase($timings, 'prepared_post_store', fn (): array => $this->storePreparedPost($recordPath, $contents, [
                    'kind' => 'identity-bootstrap',
                    'post_id' => $postId,
                    'thread_id' => $postId,
                    'author_identity_id' => $identityId,
                    'created_at' => $createdAt,
                    'public_key' => $publicKey,
                    'fingerprint' => $fingerprintUpper,
                    'username' => $inspected['username'],
                    'diagnostic_context' => $diagnosticContext,
                ]));
                $timings['write_total'] = $this->elapsedMilliseconds($totalStartedAt);

                return array_merge($prepared, $diagnosticContext, [
                    'status' => 'ok',
                    'post_id' => $postId,
                    'thread_id' => $postId,
                    'record_path' => $recordPath,
                    'canonical_record' => $contents,
                    'timings' => $timings,
                ]);
            });
        } catch (RuntimeException $exception) {
            throw new IdentityBootstrapTimingException(
                $exception->getMessage(),
                $this->timingsWithTotal($timings, $totalStartedAt),
                $exception,
            );
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createIdentityBootstrap(array $input): array
    {
        $timings = [];
        $totalStartedAt = hrtime(true);
        try {
            return $this->withTimedWriteLock(function () use ($input, &$timings, $totalStartedAt): array {
            $this->assertWritableRepository();
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (($prepared['kind'] ?? '') !== 'identity-bootstrap') {
                throw new RuntimeException('Prepared post is not an identity bootstrap.');
            }
            if (strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared identity bootstrap has expired.');
            }
            $diagnosticContext = $this->identityBootstrapDiagnosticContext($input);
            $preparedDiagnosticContext = is_array($prepared['diagnostic_context'] ?? null)
                ? $prepared['diagnostic_context']
                : [];
            if ($diagnosticContext !== $preparedDiagnosticContext) {
                throw new RuntimeException('Prepared identity bootstrap diagnostic context mismatch.');
            }

            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) $prepared['canonical_sha256']) {
                throw new RuntimeException('Prepared identity bootstrap canonical record mismatch.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            $verification = $this->timePhase(
                $timings,
                'identity_signature_verify',
                fn (): array => $this->signatureVerifier->verifyDetached(
                    (string) $prepared['public_key'],
                    $canonicalRecord,
                    $signature,
                    (string) $prepared['fingerprint'],
                ),
            );
            $timings = array_merge($timings, $verification['timings']);
            if (!$verification['ok']) {
                $this->logIdentityBootstrapVerificationFailure($verification, (string) $prepared['fingerprint'], $diagnosticContext);
                throw new RuntimeException('Identity bootstrap signature verification failed: ' . $verification['status']);
            }

            $record = $this->timePhase($timings, 'canonical_record_parse', fn (): PostRecord => (new PostRecordParser())->parse($canonicalRecord));
            $identityId = (string) $prepared['author_identity_id'];
            KeyRetirement::assertActive($this->repositoryRoot, $identityId);
            if ($record->postId !== (string) $prepared['post_id']
                || $record->createdAt !== (string) $prepared['created_at']
                || $record->authorIdentityId !== $identityId
                || ($record->threadId ?? $record->postId) !== (string) $prepared['thread_id']) {
                throw new RuntimeException('Prepared identity bootstrap does not match its metadata.');
            }

            $fingerprintUpper = (string) $prepared['fingerprint'];
            $fingerprintLower = strtolower($fingerprintUpper);
            $identityPath = 'records/identity/identity-openpgp-' . $fingerprintLower . '.txt';
            if (is_file($this->repositoryRoot . '/' . $identityPath)) {
                throw new RuntimeException('Identity already exists for this fingerprint.');
            }

            $publicKey = (string) $prepared['public_key'];
            $identityContents = "Post-ID: identity-openpgp-{$fingerprintLower}\n"
                . "Board-Tags: identity\n"
                . "Subject: identity bootstrap\n"
                . "Username: " . (string) $prepared['username'] . "\n"
                . "Identity-ID: {$identityId}\n"
                . "Signer-Fingerprint: {$fingerprintUpper}\n"
                . "Bootstrap-By-Post: " . (string) $prepared['post_id'] . "\n"
                . "Bootstrap-By-Thread: " . (string) $prepared['thread_id'] . "\n"
                . "\n{$publicKey}";
            (new IdentityBootstrapRecordParser())->parse($identityContents);

            $recordPath = (string) $prepared['record_path'];
            $publicKeyPath = 'records/public-keys/openpgp-' . $fingerprintUpper . '.asc';
            $this->timePhase($timings, 'identity_write_files', function () use ($recordPath, $canonicalRecord, $signature, $publicKeyPath, $publicKey, $identityPath, $identityContents) {
                $this->writeFile($recordPath, $canonicalRecord);
                $this->writeFile($recordPath . '.asc', $signature);
                if (!is_file($this->repositoryRoot . '/' . $publicKeyPath)) {
                    $this->writeFile($publicKeyPath, $publicKey);
                }
                $this->writeFile($identityPath, $identityContents);

                return null;
            });
            $commitResult = $this->timePhase($timings, 'identity_commit', fn (): array => $this->commitCanonicalWrite(
                [$recordPath, $recordPath . '.asc', $publicKeyPath, $identityPath],
                'Link signed identity ' . $identityPath,
            ));
            $timings = array_merge($timings, $commitResult['timings']);
            $derivedTimings = $this->timePhase(
                $timings,
                'identity_derived_state',
                fn (): array => $this->synchronizeIdentityDerivedState($identityPath, $commitResult['commit_sha']),
            );
            $timings = array_merge($timings, $derivedTimings);
            $this->timePhase($timings, 'artifact_invalidate', function () use ($fingerprintLower, $prepared) {
                $this->invalidator()->invalidateIdentityLink(
                    'openpgp-' . $fingerprintLower,
                    (string) $prepared['thread_id'],
                    (string) $prepared['post_id'],
                );

                return null;
            });
            $this->timePhase($timings, 'prepared_post_delete', fn () => $this->deletePreparedPost($prepareToken));
            $timings['write_total'] = $this->elapsedMilliseconds($totalStartedAt);
            $this->logIdentityBootstrapVerificationSuccess($verification, (string) $prepared['fingerprint'], $diagnosticContext);

            return [
                'status' => 'ok',
                'identity_id' => $identityId,
                'profile_slug' => 'openpgp-' . $fingerprintLower,
                'username' => (string) $prepared['username'],
                'bootstrap_post_id' => (string) $prepared['post_id'],
                'bootstrap_thread_id' => (string) $prepared['thread_id'],
                'signature_path' => $recordPath . '.asc',
                'commit_sha' => $commitResult['commit_sha'],
                'timings' => $timings,
                'identity_update_metrics' => $this->identityUpdateMetrics,
            ];
            });
        } catch (RuntimeException $exception) {
            throw new IdentityBootstrapTimingException(
                $exception->getMessage(),
                $this->timingsWithTotal($timings, $totalStartedAt),
                $exception,
            );
        }
    }

    /**
     * A registered key publishes an updated copy of itself (agent_dm_keys): same primary key, every
     * old packet kept, only validly bound subkeys added. Used to add an encryption subkey, which is
     * how a key turns on private messages. The request is signed by the key itself, over the
     * updated armor. Rewrites records/public-keys/openpgp-<FPR>.asc and the key in the identity
     * record; Git keeps the old bytes.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updatePublicKey(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $updated = $this->normalizeAsciiBody((string) ($input['public_key'] ?? ''), 'public_key');
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            $fingerprintUpper = $this->keyInspector->inspectPublicOnly($updated)['fingerprint'];
            $fingerprintLower = strtolower($fingerprintUpper);
            $identityId = 'openpgp:' . $fingerprintLower;
            $identityPath = 'records/identity/identity-openpgp-' . $fingerprintLower . '.txt';
            $publicKeyPath = 'records/public-keys/openpgp-' . $fingerprintUpper . '.asc';
            if (!is_file($this->repositoryRoot . '/' . $identityPath) || !is_file($this->repositoryRoot . '/' . $publicKeyPath)) {
                throw new RuntimeException('Key update refused: this key is not registered here. Register it first (prepare_identity).');
            }
            KeyRetirement::assertActive($this->repositoryRoot, $identityId);
            $current = (string) file_get_contents($this->repositoryRoot . '/' . $publicKeyPath);
            $check = (new \ForumRewrite\Security\KeyUpdateCheck($this->keyInspector))->check($current, $updated);
            $verification = $this->signatureVerifier->verifyDetached($current, $updated, $signature, $fingerprintUpper);
            if (!$verification['ok']) {
                throw new RuntimeException('Key update refused: the signature over the updated key does not verify with the current key (' . $verification['status'] . ').');
            }

            $identityContents = (string) file_get_contents($this->repositoryRoot . '/' . $identityPath);
            $separator = strpos($identityContents, "\n\n");
            if ($separator === false) {
                throw new RuntimeException('Key update refused: the identity record could not be read.');
            }
            $identityContents = substr($identityContents, 0, $separator + 2) . $updated;
            (new IdentityBootstrapRecordParser())->parse($identityContents);
            $this->writeFile($publicKeyPath, $updated);
            $this->writeFile($identityPath, $identityContents);
            $commitResult = $this->commitCanonicalWrite([$publicKeyPath, $identityPath], 'Update public key ' . $fingerprintUpper . ' (added ' . $check['added_subkeys'] . ' subkey)');
            if ($this->canIncrementallyUpdateReadModel()) {
                $statement = $this->readModelPdo()->prepare('UPDATE profiles SET public_key = :public_key WHERE identity_id = :identity_id');
                $statement->execute([':public_key' => $updated, ':identity_id' => $identityId]);
            } else {
                $this->handOffReadModelUpdate('public key update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitResult['commit_sha']);
            }

            return [
                'status' => 'ok',
                'identity_id' => $identityId,
                'fingerprint' => $fingerprintUpper,
                'added_subkeys' => $check['added_subkeys'],
                'can_encrypt' => $this->keyInspector->canEncrypt($updated),
                'commit_sha' => $commitResult['commit_sha'],
            ];
        });
    }

    /** @return array<string,mixed> */
    public function seedApprovedIdentity(string $identityId, string $seedReason): array
    {
        return $this->withTimedWriteLock(function () use ($identityId, $seedReason): array {
            $this->assertWritableRepository();
            if (!preg_match('/^openpgp:[a-f0-9]{40}$/', $identityId) || preg_match('/[\r\n]/', $seedReason)) {
                throw new RuntimeException('Invalid seed identity or reason. Seed not written.');
            }
            KeyRetirement::assertActive($this->repositoryRoot, $identityId);
            $path = CanonicalPathResolver::approvalSeed(substr($identityId, 8));
            $absolute = $this->repositoryRoot . '/' . $path;
            $contents = "Approved-Identity-ID: {$identityId}\nSeed-Reason: {$seedReason}\n\nSeed this identity as approved.\n";
            (new \ForumRewrite\Canonical\ApprovalSeedRecordParser())->parse($contents);
            $exists = is_file($absolute);
            if ($exists && $this->canonicalRepository->loadApprovalSeed($path)->seedReason !== $seedReason) {
                throw new RuntimeException('Approval seed already exists with a different reason; existing seed preserved.');
            }
            try {
                $this->assertApprovalSeedReadModelReady($exists ? $path : null);
            } catch (\Throwable $error) {
                throw new RuntimeException($this->approvalSeedPersistenceStatus($path) . ' Refresh not performed: ' . $error->getMessage()
                    . ' Resolve canonical changes, repair with ./v3 rebuild ' . escapeshellarg($this->repositoryRoot) . ' ' . escapeshellarg($this->databasePath)
                    . ', then retry the same seed command.', 0, $error);
            }
            $commitSha = ReadModelMetadata::repositoryHead($this->repositoryRoot);
            $persisted = $exists;
            $started = hrtime(true);
            try {
                if (!$exists) {
                    if (!is_dir(dirname($absolute)) && !mkdir(dirname($absolute), 0777, true) && !is_dir(dirname($absolute))) {
                        throw new RuntimeException('Unable to create approval seed directory.');
                    }
                    $this->persistApprovalSeed($absolute, $contents);
                    $persisted = true;
                }
                if ($commitSha !== 'no-git' && !$this->approvalSeedIsCommitted($path)) {
                    $this->runGitCommand(['add', '--', $path], 'Unable to stage approval seed');
                    $this->runGitCommand([
                        '-c', 'user.name=Forum Rewrite', '-c', 'user.email=forum-rewrite@example.invalid',
                        'commit', '--only', '-m', 'Seed approval ' . $identityId, '--', $path,
                    ], 'Unable to commit approval seed');
                    $commitSha = ReadModelMetadata::repositoryHead($this->repositoryRoot);
                }
                $refreshStarted = hrtime(true);
                $result = $this->incrementalReadModelUpdater()->applyApprovalSeedWrite($commitSha);
                $refreshMilliseconds = $this->elapsedMilliseconds($refreshStarted);
                $invalidationStarted = hrtime(true);
                $this->invalidator()->invalidateApprovalSeed();
                return [
                    'identity_id' => $identityId, 'commit_sha' => $commitSha,
                    'timings' => [
                        'read_model_approval_seed_incremental' => $refreshMilliseconds,
                        'artifact_invalidate' => $this->elapsedMilliseconds($invalidationStarted),
                        'write_total' => $this->elapsedMilliseconds($started),
                    ] + $result['timings'],
                ];
            } catch (\Throwable $error) {
                if ($persisted) {
                    $this->staleMarker()->mark(['reason' => 'approval_seed_refresh_failed', 'commit_sha' => $commitSha, 'message' => $error->getMessage()]);
                }
                throw new RuntimeException($this->approvalSeedPersistenceStatus($path) . ' Refresh incomplete. '
                    . $error->getMessage() . ' Resolve canonical changes, repair with ./v3 rebuild ' . escapeshellarg($this->repositoryRoot) . ' ' . escapeshellarg($this->databasePath)
                    . ', then retry the same seed command.', 0, $error);
            }
        });
    }

    private function persistApprovalSeed(string $path, string $contents): void
    {
        $temporary = tempnam(dirname($path), '.approval-seed-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create temporary approval seed.');
        }
        try {
            if (@file_put_contents($temporary, $contents) !== strlen($contents)
                || !@chmod($temporary, 0666 & ~umask())
                || !@rename($temporary, $path)) {
                throw new RuntimeException('Unable to persist approval seed atomically.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private function approvalSeedIsCommitted(string $path): bool
    {
        try {
            return $this->runGitCommand(['show', 'HEAD:' . $path], 'Unable to read committed seed')
                === rtrim((string) file_get_contents($this->repositoryRoot . '/' . $path), "\n");
        } catch (\Throwable) {
            return false;
        }
    }

    private function approvalSeedPersistenceStatus(string $path): string
    {
        if (!is_file($this->repositoryRoot . '/' . $path)) {
            return 'Approval seed not written.';
        }
        if (ReadModelMetadata::repositoryHead($this->repositoryRoot) === 'no-git') {
            return 'Approval seed persisted; Git commit not applicable (non-Git repository).';
        }
        return $this->approvalSeedIsCommitted($path)
            ? 'Approval seed persisted and committed.'
            : 'Approval seed persisted but not committed.';
    }

    private function assertApprovalSeedReadModelReady(?string $retryPath): void
    {
        if (!$this->canIncrementallyUpdateReadModel()) {
            throw new RuntimeException('Read model is missing, stale, or incompatible. Repair it explicitly, then retry.');
        }
        $metadata = ReadModelMetadata::readMetadata($this->readModelPdo());
        $head = ReadModelMetadata::repositoryHead($this->repositoryRoot);
        if ($head === 'git-error' || ($metadata['repository_head'] ?? '') !== $head) {
            throw new RuntimeException('Read model is behind repository HEAD. Repair it explicitly, then retry.');
        }
        if ($head === 'no-git') {
            if (($metadata['canonical_fingerprint'] ?? '') !== ReadModelMetadata::canonicalFingerprint($this->repositoryRoot)) {
                throw new RuntimeException('Non-Git freshness evidence is missing or outdated. Repair the read model explicitly, then retry.');
            }
        } elseif ($this->runGitCommand(['status', '--porcelain', '--untracked-files=all', '--', 'records', ...($retryPath === null ? [] : [':(exclude)' . $retryPath])], 'Unable to inspect canonical records') !== '') {
            throw new RuntimeException('Canonical records have uncommitted changes. Resolve them and repair the read model before retrying.');
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function approveUser(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);

            $approverIdentityId = $this->requireOpenPgpIdentityId((string) ($input['approver_identity_id'] ?? ''), 'approver_identity_id');
            $targetIdentityId = $this->requireOpenPgpIdentityId((string) ($input['target_identity_id'] ?? ''), 'target_identity_id');
            $targetProfileSlug = $this->requireAsciiToken((string) ($input['target_profile_slug'] ?? ''), 'target_profile_slug');
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $parentId = $this->requireAsciiToken((string) ($input['parent_id'] ?? ''), 'parent_id');

            $context = $this->approvalContext($approverIdentityId, $targetIdentityId, $threadId, $parentId);
            if ($context['target_profile_slug'] !== $targetProfileSlug) {
                throw new RuntimeException('Approval target profile mismatch.');
            }

            $thread = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($threadId));
            $parent = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($parentId));
            $parentThreadId = $parent->threadId ?? $parent->postId;
            if ($thread->postId !== $threadId || $parentThreadId !== $threadId || $parent->postId !== $parentId) {
                throw new RuntimeException('Approval target bootstrap thread is invalid.');
            }

            $postId = $this->generateRecordId('reply');
            $createdAt = $this->canonicalTimestampNow();
            $contents = "Post-ID: {$postId}\n"
                . "Created-At: {$createdAt}\n"
                . "Board-Tags: identity approval\n"
                . "Thread-ID: {$threadId}\n"
                . "Parent-ID: {$parentId}\n"
                . "Author-Identity-ID: {$approverIdentityId}\n"
                . "\nApprove-Identity-ID: {$targetIdentityId}\n";

            $record = (new PostRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $phaseStartedAt = hrtime(true);
            $commitResult = $this->commitApprovalAcceptance($recordPath, $contents, null, $context, 'direct',
                'Approve user ' . $targetIdentityId . ' by ' . $approverIdentityId);
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];
            $timings = array_merge($timings, $this->synchronizeApprovalDerivedState($record, $commitSha));
            $phaseStartedAt = hrtime(true);
            $this->invalidator()->invalidateApproval($targetProfileSlug, $threadId, $parentId, $postId);
            $this->invalidateThreadsAuthoredBy($targetProfileSlug);
            $this->invalidateAccountHistory($context);
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'target_identity_id' => $targetIdentityId,
                'commit_sha' => $commitSha,
                'timings' => $timings,
            ];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareKeyRetirement(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $actor = $this->requireOpenPgpIdentityId((string)($input['actor_identity_id'] ?? ''),'actor_identity_id');
            $target = $this->requireOpenPgpIdentityId((string)($input['target_identity_id'] ?? ''),'target_identity_id');
            $this->requireCurrentReadModel('key retirement check');
            $context = (new KeyRetirementPolicy($this->readModelPdo(),$this->repositoryRoot))->evaluate($actor,$target,(string)($input['replacement_identity_id'] ?? ''));
            $id = 'key-retirement-'.bin2hex(random_bytes(16)); $created = $this->canonicalTimestampNow();
            $hash = KeyRetirementPolicy::hash($context); $replacement = $context['replacement']['identity_id'];
            $record = "Version: 1\nAction-ID: {$id}\nCreated-At: {$created}\nActor-Identity-ID: {$actor}\nTarget-Identity-ID: {$target}\nAccount: {$context['target']['username_token']}\nAuthority: {$context['authority']}\nReplacement-Identity-ID: {$replacement}\nContext-SHA256: {$hash}\n\n";
            KeyRetirement::parse($record); $path = KeyRetirement::path($target);
            return $this->storePreparedPost($path,$record,['kind'=>'key-retirement','retirement_context'=>$context])
                + ['status'=>'ok','canonical_record'=>$record,'record_path'=>$path,'retirement_review'=>KeyRetirementPolicy::review($context)];
        });
    }

    public function keyRetirementStatus(string $target): array
    {
        $record = KeyRetirement::read($this->repositoryRoot,$target);
        return ['status'=>$record === null?'not_retired':'retired','target_identity_id'=>$target]
            + ($record === null?[]:['accepted_at'=>$record['Accepted-At'],'actor_identity_id'=>$record['Actor-Identity-ID'],
                'replacement_identity_id'=>$record['Replacement-Identity-ID'],'record_path'=>$record['source_path']]);
    }

    public function finalizePreparedKeyRetirement(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $bytes = (string)($input['canonical_record'] ?? ''); $record = KeyRetirement::parse($bytes);
            $target = $record['Target-Identity-ID']; $signature = (string)($input['detached_signature'] ?? '');
            if (strlen($signature)>65536 || $signature==='') throw new RuntimeException('Invalid retirement signature.');
            $existing = KeyRetirement::read($this->repositoryRoot,$target);
            if ($existing !== null) {
                if (!hash_equals($existing['canonical_record'],$bytes)
                    || !hash_equals((string)file_get_contents($this->repositoryRoot.'/'.$existing['source_path'].'.asc'),$signature)) throw new RuntimeException('This key already has a different accepted retirement.');
                $sha = ReadModelMetadata::repositoryHead($this->repositoryRoot);
            } else {
                $token = $this->requireHexToken((string)($input['prepare_token'] ?? ''),'prepare_token');
                $prepared = $this->loadPreparedPost($token);
                if (($prepared['kind'] ?? '')!=='key-retirement' || strtotime($prepared['expires_at'])<time()
                    || !hash_equals($prepared['canonical_sha256'],hash('sha256',$bytes))) throw new RuntimeException('Retirement review changed or expired. Prepare and review it again.');
                $this->requireCurrentReadModel('key retirement check');
                $context = (new KeyRetirementPolicy($this->readModelPdo(),$this->repositoryRoot))->evaluate($record['Actor-Identity-ID'],$target,$record['Replacement-Identity-ID']);
                if (!hash_equals(KeyRetirementPolicy::hash($context),$record['Context-SHA256'])
                    || $context !== $prepared['retirement_context']) throw new RuntimeException('Retirement authority changed. Prepare and review it again.');
                [$key,$fingerprint] = $this->publicKeyForIdentity($record['Actor-Identity-ID']);
                if (!$this->signatureVerifier->verifyDetached($key,$bytes,$signature,$fingerprint)['ok']) throw new RuntimeException('Retirement signature verification failed.');
                $path = KeyRetirement::path($target);
                $sha = (new SignedPostTransaction($this->repositoryRoot))->accept([$path=>$bytes,$path.'.asc'=>$signature,
                    KeyRetirement::acceptancePath($target)=>KeyRetirement::acceptance($bytes,$signature,$this->canonicalTimestampNow())]);
            }
            $result = $this->keyRetirementStatus($target)+['commit_sha'=>$sha,'recovered'=>$existing !== null];
            // The accepted signature is authoritative. The read model gets the retirement alone
            // (no build); if that cannot run it is left to a worker, and the key is refused
            // meanwhile anyway: KeyRetirement::assertActive() reads the record on disk.
            $apply = fn (IncrementalReadModelUpdater $updater) => $updater->applyKeyRetirementWrite($sha);
            if ($this->canIncrementallyUpdateReadModel()) {
                try {
                    $apply($this->incrementalReadModelUpdater());
                } catch (\Throwable $error) {
                    $this->handOffReadModelUpdate('key retirement update', $error->getMessage(), 'update_failed', $sha);
                    $this->catchUpNow();
                }
            } else {
                $this->applyWhileWaiting($apply);
                $this->handOffReadModelUpdate('key retirement update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $sha);
            }
            try {
                $this->invalidator()->invalidateApprovalSeed();
                if (isset($token)) $this->deletePreparedPost($token);
            } catch (\Throwable) {
                return $result+['refresh'=>'pending','warning'=>'Retirement accepted. Saved pages were not cleared; send the same signed request again.'];
            }
            return $this->staleMarker()->exists()
                ? $result+['refresh'=>'pending','warning'=>'Retirement accepted. Pages show it within about a minute.']
                : $result+['refresh'=>'complete'];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function preparePrivateAccessConfirmation(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $actor = $this->requireOpenPgpIdentityId((string) ($input['actor_identity_id'] ?? ''), 'actor_identity_id');
            $target = $this->requireOpenPgpIdentityId((string) ($input['target_identity_id'] ?? ''), 'target_identity_id');
            $timings = [];
            $context = $this->timePhase($timings, 'policy', fn (): array
                => (new PrivateAccessConfirmationPolicy($this->readModelPdo(), $this->repositoryRoot))->evaluate($actor, $target));
            $id = 'private-access-confirmation-' . bin2hex(random_bytes(16));
            $created = $this->canonicalTimestampNow();
            $hash = PrivateAccessConfirmationPolicy::hash($context);
            $record = "Version: 1\nAction-ID: {$id}\nCreated-At: {$created}\nActor-Identity-ID: {$actor}\nTarget-Identity-ID: {$target}\n"
                . "Account: {$context['account']}\nAuthority: {$context['authority']}\nContext-SHA256: {$hash}\n\n";
            PrivateAccessConfirmation::parse($record);
            $path = PrivateAccessConfirmation::path($target);

            return $this->storePreparedPost($path, $record, ['kind' => 'private-access-confirmation', 'confirmation_context' => $context])
                + ['status' => 'ok', 'canonical_record' => $record, 'record_path' => $path, 'confirmation_context' => $context, 'timings' => $timings];
        });
    }

    /** @return array<string, mixed> */
    public function privateAccessStatus(string $target): array
    {
        $target = $this->requireOpenPgpIdentityId($target, 'target_identity_id');
        $access = new PrivateKeyAccess($this->readModelPdo(), $this->repositoryRoot);
        $record = PrivateAccessConfirmation::read($this->repositoryRoot, $target);

        return ['status' => 'ok', 'target_identity_id' => $target, 'reason' => $access->reason($target), 'has_access' => $access->hasAccess($target)]
            + ($record === null ? [] : ['confirmed_at' => $record['Accepted-At'], 'actor_identity_id' => $record['Actor-Identity-ID'], 'record_path' => $record['source_path']]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePrivateAccessConfirmation(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $bytes = (string) ($input['canonical_record'] ?? '');
            $record = PrivateAccessConfirmation::parse($bytes);
            $target = $record['Target-Identity-ID'];
            $signature = (string) ($input['detached_signature'] ?? '');
            if (strlen($signature) > 65536 || $signature === '') {
                throw new RuntimeException('Invalid confirmation signature.');
            }
            $timings = [];
            $existing = PrivateAccessConfirmation::read($this->repositoryRoot, $target);
            if ($existing !== null) {
                // A repeat of the accepted request is a no-op; any other confirm for the target is refused.
                if (!hash_equals($existing['canonical_record'], $bytes)
                    || !hash_equals((string) file_get_contents($this->repositoryRoot . '/' . $existing['source_path'] . '.asc'), $signature)) {
                    throw new RuntimeException('This key already has a different accepted confirmation.');
                }
                $sha = ReadModelMetadata::repositoryHead($this->repositoryRoot);
            } else {
                $token = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
                $prepared = $this->loadPreparedPost($token);
                if (($prepared['kind'] ?? '') !== 'private-access-confirmation' || strtotime($prepared['expires_at']) < time()
                    || !hash_equals($prepared['canonical_sha256'], hash('sha256', $bytes))) {
                    throw new RuntimeException('Confirmation review changed or expired. Prepare it again.');
                }
                $context = $this->timePhase($timings, 'policy', fn (): array
                    => (new PrivateAccessConfirmationPolicy($this->readModelPdo(), $this->repositoryRoot))->evaluate($record['Actor-Identity-ID'], $target));
                if (!hash_equals(PrivateAccessConfirmationPolicy::hash($context), $record['Context-SHA256'])
                    || $context !== $prepared['confirmation_context']) {
                    throw new RuntimeException('Confirmation authority changed. Prepare it again.');
                }
                [$key, $fingerprint] = $this->publicKeyForIdentity($record['Actor-Identity-ID']);
                $verified = $this->timePhase($timings, 'verify', fn (): bool => $this->signatureVerifier->verifyDetached($key, $bytes, $signature, $fingerprint)['ok']);
                if (!$verified) {
                    throw new RuntimeException('Confirmation signature verification failed.');
                }
                $path = PrivateAccessConfirmation::path($target);
                $sha = $this->timePhase($timings, 'commit', fn (): string => (new SignedPostTransaction($this->repositoryRoot))->accept([$path => $bytes, $path . '.asc' => $signature,
                    PrivateAccessConfirmation::acceptancePath($target) => PrivateAccessConfirmation::acceptance($bytes, $signature, $this->canonicalTimestampNow())]));
                // The answer below and the next page load read this record back; reuse this check instead of running gpg again.
                ReactionSignature::rememberVerified($this->repositoryRoot, $path, $bytes, $signature, $record['Actor-Identity-ID'], $key, $fingerprint);
                $this->deletePreparedPost($token);
            }

            $status = $this->timePhase($timings, 'status', fn (): array => $this->privateAccessStatus($target));

            return $status + ['commit_sha' => $sha, 'recovered' => $existing !== null, 'timings' => $timings];
        });
    }

    public function prepareApproval(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);

            $approverIdentityId = $this->requireOpenPgpIdentityId((string) ($input['approver_identity_id'] ?? ''), 'approver_identity_id');
            $targetIdentityId = $this->requireOpenPgpIdentityId((string) ($input['target_identity_id'] ?? ''), 'target_identity_id');
            $targetProfileSlug = $this->requireAsciiToken((string) ($input['target_profile_slug'] ?? ''), 'target_profile_slug');
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $parentId = $this->requireAsciiToken((string) ($input['parent_id'] ?? ''), 'parent_id');

            $context = $this->approvalContext($approverIdentityId, $targetIdentityId, $threadId, $parentId);
            if ($context['target_profile_slug'] !== $targetProfileSlug) {
                throw new RuntimeException('Approval target profile mismatch.');
            }

            $thread = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($threadId));
            $parent = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($parentId));
            $parentThreadId = $parent->threadId ?? $parent->postId;
            if ($thread->postId !== $threadId || $parentThreadId !== $threadId || $parent->postId !== $parentId) {
                throw new RuntimeException('Approval target bootstrap thread is invalid.');
            }

            $postId = $this->generateRecordId('reply');
            $createdAt = $this->canonicalTimestampNow();
            $contents = "Post-ID: {$postId}\n"
                . "Created-At: {$createdAt}\n"
                . "Board-Tags: identity approval\n"
                . "Thread-ID: {$threadId}\n"
                . "Parent-ID: {$parentId}\n"
                . "Author-Identity-ID: {$approverIdentityId}\n"
                . "\nApprove-Identity-ID: {$targetIdentityId}\n"
                . "Approval-Context-SHA256: " . hash('sha256', json_encode($context, JSON_THROW_ON_ERROR)) . "\n";

            (new PostRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'approval',
                'approval_context' => $context,
                'post_id' => $postId,
                'thread_id' => $threadId,
                'parent_id' => $parentId,
                'author_identity_id' => $approverIdentityId,
                'target_identity_id' => $targetIdentityId,
                'target_profile_slug' => $targetProfileSlug,
                'created_at' => $createdAt,
            ]);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return array_merge($prepared, [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'record_path' => $recordPath,
                'canonical_record' => $contents,
                'approval_review' => ApprovalPolicy::review($context),
                'timings' => $timings,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedApproval(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $recovered = $this->recoverAcceptedApproval($input);
            if ($recovered !== null) return $recovered;
            $prepared = $this->loadPreparedPost($prepareToken);

            if (($prepared['kind'] ?? '') !== 'approval') {
                throw new RuntimeException('Prepared post is not an approval.');
            }
            if (strtotime((string) $prepared['expires_at']) < time()) {
                throw new RuntimeException('Prepared post has expired.');
            }

            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) $prepared['canonical_sha256']) {
                throw new RuntimeException('Prepared post canonical record mismatch.');
            }

            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $postId = $this->requirePreparedMatch($input, $prepared, 'post_id');
            $threadId = (string) $prepared['thread_id'];
            $authorIdentityId = $this->requireOpenPgpIdentityId(
                $this->requirePreparedMatch($input, $prepared, 'author_identity_id'),
                'author_identity_id'
            );
            $targetIdentityId = $this->requireOpenPgpIdentityId((string) ($prepared['target_identity_id'] ?? ''), 'target_identity_id');
            $targetProfileSlug = $this->requireAsciiToken((string) ($prepared['target_profile_slug'] ?? ''), 'target_profile_slug');

            $context = $this->approvalContext($authorIdentityId, $targetIdentityId, $threadId, (string) $prepared['parent_id']);
            $preparedContext = $prepared['approval_context'] ?? null;
            if ($preparedContext !== $context) {
                // The approved-key count is part of the signed review, so it must match too; when it is the only
                // change, another approval for this username finished first and nothing needs reviewing again.
                if (is_array($preparedContext) && array_key_exists('existing_key_count', $preparedContext)
                    && array_diff_key($preparedContext, ['existing_key_count' => true]) === array_diff_key($context, ['existing_key_count' => true])) {
                    throw new RuntimeException('Approval context changed: another approval for this username finished first. Approve again.');
                }
                throw new RuntimeException('Approval context changed. Refresh and review the account and key again before signing.');
            }
            if ($this->postTargetExists($postId)) {
                throw new RuntimeException('Prepared post target already exists.');
            }

            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($authorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                $message = 'Detached signature verification failed: ' . $verification['status'];
                if ($verification['details'] !== '') {
                    $message .= ' (' . $verification['details'] . ')';
                }

                throw new RuntimeException($message);
            }

            $record = (new PostRecordParser())->parse($canonicalRecord);
            if ($record->postId !== $postId || CanonicalPathResolver::datedPost($record->postId, $record->createdAt) !== $recordPath) {
                throw new RuntimeException('Prepared post canonical record does not match target path.');
            }
            if (($record->threadId ?? $record->postId) !== $threadId || $record->authorIdentityId !== $authorIdentityId) {
                throw new RuntimeException('Prepared post canonical record does not match prepared metadata.');
            }
            if (!str_contains($record->body, 'Approve-Identity-ID: ' . $targetIdentityId)) {
                throw new RuntimeException('Prepared approval canonical record does not match target identity.');
            }

            $phaseStartedAt = hrtime(true);
            $commitResult = $this->commitApprovalAcceptance($recordPath, $canonicalRecord, $signature, $context, 'direct',
                'Approve user ' . $targetIdentityId . ' by ' . $authorIdentityId);
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];
            $timings = array_merge($timings, $this->synchronizeApprovalDerivedState($record, $commitSha));

            $phaseStartedAt = hrtime(true);
            $this->invalidator()->invalidateApproval($targetProfileSlug, $threadId, (string) $prepared['parent_id'], $postId);
            $this->invalidateThreadsAuthoredBy($targetProfileSlug);
            $this->invalidateAccountHistory($context);
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            $this->deletePreparedPost($prepareToken);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $threadId,
                'profile_slug' => $targetProfileSlug,
                'record_path' => $recordPath,
                'signature_path' => $recordPath . '.asc',
                'commit_sha' => $commitSha,
                'timings' => $timings,
            ];
        });
    }

    /**
     * Prepares the record a new key signs to be approved on the word of a signed-in
     * session (see KeyBootstrapReplay). The caller has already checked the session,
     * its scheme and its device; this checks the accounts and builds the record.
     *
     * @param array<string, mixed> $input from_identity_id (the session's key), identity_id (the new key)
     * @return array<string, mixed>
     */
    public function prepareKeyBootstrap(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $fromIdentityId = $this->requireOpenPgpIdentityId((string) ($input['from_identity_id'] ?? ''), 'from_identity_id');
            $identityId = $this->requireOpenPgpIdentityId((string) ($input['identity_id'] ?? ''), 'identity_id');
            $context = $this->keyBootstrapContext($fromIdentityId, $identityId);

            $postId = $this->generateRecordId('reply');
            $createdAt = $this->canonicalTimestampNow();
            $contents = "Post-ID: {$postId}\n"
                . "Created-At: {$createdAt}\n"
                . 'Board-Tags: identity ' . KeyBootstrapReplay::TAG . "\n"
                . "Thread-ID: {$context['target_thread_id']}\n"
                . "Parent-ID: {$context['target_post_id']}\n"
                . "Author-Identity-ID: {$identityId}\n"
                . "\n" . KeyBootstrapReplay::FROM_HEADER . ": {$fromIdentityId}\n";
            (new PostRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'key-bootstrap',
                'approval_context' => $context,
                'post_id' => $postId,
                'author_identity_id' => $identityId,
                'from_identity_id' => $fromIdentityId,
            ]);

            return $prepared + [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $context['target_thread_id'],
                'record_path' => $recordPath,
                'canonical_record' => $contents,
            ];
        });
    }

    /**
     * Accepts a prepared bootstrap record signed by the new key and commits it with a
     * `session` receipt. A retry of an accepted record returns the accepted result.
     *
     * With $recoveryOnly, nothing new is accepted: only a repeat of an accepted record returns.
     *
     * @param array<string, mixed> $input prepare_token, post_id, record_path, author_identity_id, canonical_record, detached_signature
     * @return array<string, mixed>
     */
    public function finalizeKeyBootstrap(array $input, bool $recoveryOnly = false): array
    {
        return $this->withTimedWriteLock(function () use ($input, $recoveryOnly): array {
            $this->assertWritableRepository();
            $token = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $recovered = $this->recoverAcceptedApproval($input, 'session');
            if ($recovered !== null) return $recovered;
            if ($recoveryOnly) throw new RuntimeException('This session already added a key.');
            $prepared = $this->loadPreparedPost($token);
            if (($prepared['kind'] ?? '') !== 'key-bootstrap' || strtotime((string) $prepared['expires_at']) < time()) {
                throw new RuntimeException('Key bootstrap expired. Reload the page to try again.');
            }
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || !hash_equals((string) $prepared['canonical_sha256'], hash('sha256', $canonicalRecord))) {
                throw new RuntimeException('Prepared post canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $postId = $this->requirePreparedMatch($input, $prepared, 'post_id');
            $identityId = $this->requireOpenPgpIdentityId($this->requirePreparedMatch($input, $prepared, 'author_identity_id'), 'author_identity_id');
            $fromIdentityId = $this->requireOpenPgpIdentityId((string) ($prepared['from_identity_id'] ?? ''), 'from_identity_id');

            $context = $this->keyBootstrapContext($fromIdentityId, $identityId);
            if (($prepared['approval_context'] ?? null) !== $context) {
                throw new RuntimeException('Key bootstrap context changed. Reload the page to try again.');
            }
            if ($this->postTargetExists($postId)) {
                throw new RuntimeException('Prepared post target already exists.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $fingerprint] = $this->publicKeyForIdentity($identityId);
            if (!$this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $fingerprint)['ok']) {
                throw new RuntimeException('Key bootstrap signature verification failed.');
            }
            $record = (new PostRecordParser())->parse($canonicalRecord);
            if ($record->authorIdentityId !== $identityId || KeyBootstrapReplay::fromIdentityId($record->body) !== $fromIdentityId
                || CanonicalPathResolver::datedPost($record->postId, $record->createdAt) !== $recordPath) {
                throw new RuntimeException('Prepared key bootstrap does not match its record.');
            }

            $commit = $this->commitApprovalAcceptance($recordPath, $canonicalRecord, $signature, $context, 'session',
                'Bootstrap key ' . $identityId . ' from the session of ' . $fromIdentityId);
            $this->synchronizeApprovalDerivedState($record, $commit['commit_sha']);
            $this->invalidator()->invalidateApproval($context['target_profile_slug'], $context['target_thread_id'], $context['target_post_id'], $postId);
            $this->invalidateThreadsAuthoredBy($context['target_profile_slug']);
            $this->invalidateAccountHistory($context);
            $this->deletePreparedPost($token);

            return [
                'status' => 'ok',
                'post_id' => $postId,
                'thread_id' => $context['target_thread_id'],
                'profile_slug' => $context['target_profile_slug'],
                'record_path' => $recordPath,
                'signature_path' => $recordPath . '.asc',
                'commit_sha' => $commit['commit_sha'],
            ];
        });
    }

    /** Approval policy for a bootstrap: the session's key adds a key to its own account, never another's. */
    private function keyBootstrapContext(string $fromIdentityId, string $identityId): array
    {
        $target = \ForumRewrite\ReadModel\ProfileRepository::byIdentityId($this->readModelPdo(), $identityId);
        if ($target === null) {
            throw new RuntimeException('Approval target profile not found.');
        }
        $context = $this->approvalContext($fromIdentityId, $identityId, (string) $target['bootstrap_thread_id'], (string) $target['bootstrap_post_id']);
        if ($context['classification'] !== 'own_account_key') {
            throw new RuntimeException('A session can only add a key with its own username.');
        }
        return $context;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareInvitation(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $issuerIdentityId = $this->requireOpenPgpIdentityId((string) ($input['issuer_identity_id'] ?? ''), 'issuer_identity_id');
            if (!$this->isApprovedIdentity($issuerIdentityId)) {
                throw new RuntimeException('Only approved users can issue invitations.');
            }
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $parentId = $this->requireAsciiToken((string) ($input['parent_id'] ?? ''), 'parent_id');
            $action = trim((string) ($input['action'] ?? 'issue'));
            if (!in_array($action, ['issue', 'revoke'], true)) {
                throw new RuntimeException('Invitation action must be issue or revoke.');
            }
            $verificationHash = $this->requireInvitationHash((string) ($input['verification_hash'] ?? ''));
            $expiresAt = $action === 'issue' ? $this->requireInvitationExpiry((string) ($input['expires_at'] ?? '')) : null;
            $destination = $action === 'issue' ? $this->normalizeInvitationDestination((string) ($input['destination'] ?? '')) : null;
            $maxRedemptions = null;
            if (array_key_exists('max_redemptions', $input)) {
                $value = $input['max_redemptions'];
                if ($action !== 'issue' || (!is_int($value) && !is_string($value))
                    || preg_match('/^[1-9][0-9]{0,3}$/D', (string) $value) !== 1 || (int) $value > 1000) {
                    throw new RuntimeException('max_redemptions must be an integer from 1 to 1000 on issuance only.');
                }
                $maxRedemptions = (int) $value;
            }

            $thread = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($threadId));
            $parent = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($parentId));
            if ($thread->postId !== $threadId || ($parent->threadId ?? $parent->postId) !== $threadId || $parent->postId !== $parentId) {
                throw new RuntimeException('Invitation issuer bootstrap thread is invalid.');
            }

            $postId = $this->generateRecordId('reply');
            $invitationId = $action === 'issue'
                ? 'invite-' . bin2hex(random_bytes(12))
                : $this->requireInvitationId((string) ($input['invitation_id'] ?? ''));
            if ($action === 'revoke') {
                $entry = $this->invitationLedger()->find($invitationId);
                if ($entry === null || $entry['issued']->post->authorIdentityId !== $issuerIdentityId) {
                    throw new RuntimeException('Only the invitation issuer may revoke an invitation.');
                }
                if ($entry['revoked'] !== null) {
                    throw new RuntimeException('Invitation is no longer revocable.');
                }
                if (!hash_equals($entry['issued']->verificationHash, $verificationHash)) {
                    throw new RuntimeException('Invitation verification hash does not match issuance.');
                }
            }
            $createdAt = $this->canonicalTimestampNow();
            $body = "Invitation-ID: {$invitationId}\n"
                . "Invitation-Action: {$action}\n"
                . "Verification-Hash: {$verificationHash}\n"
                . ($expiresAt !== null ? "Expires-At: {$expiresAt}\n" : '')
                . ($maxRedemptions !== null ? "Max-Redemptions: {$maxRedemptions}\n" : '')
                . ($destination !== null ? "Destination: {$destination}\n" : '')
                . "\n";
            $contents = "Post-ID: {$postId}\n"
                . "Created-At: {$createdAt}\n"
                . "Board-Tags: identity invitation internal\n"
                . "Thread-ID: {$threadId}\n"
                . "Parent-ID: {$parentId}\n"
                . "Author-Identity-ID: {$issuerIdentityId}\n\n"
                . $body;
            (new InvitationRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'invitation_' . $action,
                'post_id' => $postId,
                'thread_id' => $threadId,
                'parent_id' => $parentId,
                'author_identity_id' => $issuerIdentityId,
                'invitation_id' => $invitationId,
                'verification_hash' => $verificationHash,
                'invitation_action' => $action,
                'expires_at_invitation' => $expiresAt ?? '',
                'destination' => $destination ?? '',
                'created_at' => $createdAt,
            ]);

            return array_merge($prepared, [
                'status' => 'ok',
                'post_id' => $postId,
                'invitation_id' => $invitationId,
                'record_path' => $recordPath,
                'canonical_record' => $contents,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedInvitation(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $recovered = $this->recoverAcceptedApproval($input, 'invitation');
            if ($recovered !== null) return $recovered;
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (!in_array((string) ($prepared['kind'] ?? ''), ['invitation_issue', 'invitation_revoke', 'invitation_redeem'], true)) {
                throw new RuntimeException('Prepared post is not an invitation.');
            }
            if (strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared post has expired.');
            }
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) ($prepared['canonical_sha256'] ?? '')) {
                throw new RuntimeException('Prepared post canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $postId = $this->requirePreparedMatch($input, $prepared, 'post_id');
            $authorIdentityId = $this->requireOpenPgpIdentityId($this->requirePreparedMatch($input, $prepared, 'author_identity_id'), 'author_identity_id');
            if ((string) $prepared['invitation_action'] !== 'redeem' && !$this->isApprovedIdentity($authorIdentityId)) {
                throw new RuntimeException('Only approved users can issue invitations.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($authorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }
            $record = (new InvitationRecordParser())->parse($canonicalRecord);
            if ($record->post->postId !== $postId || CanonicalPathResolver::datedPost($postId, $record->post->createdAt) !== $recordPath
                || $record->post->authorIdentityId !== $authorIdentityId || $record->action !== (string) $prepared['invitation_action']
                || $record->invitationId !== (string) $prepared['invitation_id'] || $record->verificationHash !== (string) $prepared['verification_hash']) {
                throw new RuntimeException('Prepared invitation canonical record does not match metadata.');
            }
            if ($record->action === 'redeem') {
                $entry = $this->invitationLedger()->find($record->invitationId);
                if ($entry === null || !hash_equals($entry['issued']->verificationHash, $record->verificationHash)) {
                    throw new RuntimeException('Invitation is invalid or revoked.');
                }
                if (isset($entry['recipients'][$authorIdentityId])) {
                    // A newly prepared same-key retry also repairs a failed projection refresh.
                    $this->repairApprovalInReadModel($entry['recipients'][$authorIdentityId]->post,
                        trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to inspect invitation recovery')), 'invitation recovery');
                    if (!$this->isApprovedIdentity($authorIdentityId) && $this->staleMarker()->exists()) {
                        throw new RuntimeException('Member access is being updated. Try again in a minute.');
                    }
                    if (!$this->isApprovedIdentity($authorIdentityId)) {
                        throw new RuntimeException('Invitation is used by another identity or member access is unavailable.');
                    }
                    $this->deletePreparedPost($prepareToken);
                    return ['status' => 'ok', 'destination' => $entry['issued']->destination ?? '', 'recovered' => true];
                }
                if ($entry['revoked'] !== null || count($entry['recipients']) >= $entry['issued']->maxRedemptions) {
                    throw new RuntimeException('Invitation is expired, revoked, or used by another identity.');
                }
                KeyRetirement::assertActive($this->repositoryRoot, (string) $entry['issued']->post->authorIdentityId);
                if (strtotime($entry['issued']->expiresAt) <= time()) throw new RuntimeException('Invitation has expired.');
                if ($this->isApprovedIdentity($authorIdentityId)) {
                    return ['status' => 'ok', 'destination' => $entry['issued']->destination ?? '', 'already_approved' => true];
                }
                $context = $this->approvalContext((string) $entry['issued']->post->authorIdentityId, $authorIdentityId, (string) $record->post->threadId, (string) $record->post->parentId);
            }
            if ($record->action !== 'redeem') {
                // Preparation is advisory: recheck issuance/revocation against current state under the lock.
                $this->invitationLedger()->apply($record);
            }
            if ($this->postTargetExists($postId)) throw new RuntimeException('Prepared post target already exists.');
            $message = ucfirst($record->action) . ' invitation ' . $record->invitationId . ' by ' . $authorIdentityId;
            if ($record->action === 'redeem') {
                $commitResult = $this->commitApprovalAcceptance($recordPath, $canonicalRecord, $signature, $context, 'invitation', $message, $entry['issued']->expiresAt);
            } else {
                $this->writeFile($recordPath, $canonicalRecord);
                $this->writeFile($recordPath . '.asc', $signature);
                $commitResult = $this->commitCanonicalWrite([$recordPath, $recordPath . '.asc'], $message);
            }
            if ($record->action === 'redeem') {
                // A redemption derives member approval from the issuer's existing
                // approval, so it needs the approval-aware projection update.
                $this->synchronizeApprovalDerivedState($record->post, $commitResult['commit_sha']);
                $this->invalidator()->invalidateApproval($context['target_profile_slug'], $context['target_thread_id'], $context['target_post_id'], $postId);
                $this->invalidateThreadsAuthoredBy($context['target_profile_slug']);
                $this->invalidateAccountHistory($context);
            } else {
                $this->synchronizePostDerivedState($record->post, $commitResult['commit_sha']);
            }
            $this->deletePreparedPost($prepareToken);

            return [
                'status' => 'ok', 'destination' => $prepared['destination'] ?? '', 'post_id' => $postId, 'invitation_id' => $record->invitationId,
                'verification_hash' => $record->verificationHash, 'commit_sha' => $commitResult['commit_sha'],
            ];
        });
    }

    /** Read-only bearer inspection; does not authenticate a recipient or consume an invite. */
    public function inspectInvitation(string $token): array
    {
        $entry = $this->invitationForToken($token);
        if ($entry['recipients'] === [] && ($entry['revoked'] !== null || strtotime($entry['issued']->expiresAt) <= time())) {
            throw new RuntimeException('Invitation is expired or revoked.');
        }
        return ['status' => 'ok', 'targeted' => $entry['issued']->destination !== null,
            'state' => $entry['revoked'] === null && strtotime($entry['issued']->expiresAt) > time()
                && count($entry['recipients']) < $entry['issued']->maxRedemptions ? 'available' : 'used'];
    }

    private function invitationForToken(string $token): array
    {
        if (!InvitationToken::isValidBearer($token)) throw new RuntimeException('Invitation token is invalid.');
        $entry = $this->invitationLedger()->findByVerificationHash('sha256:' . hash('sha256', $token));
        if ($entry === null) throw new RuntimeException('Invitation not found.');
        return $entry;
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function prepareInvitationRedemption(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $recipientIdentityId = $this->requireOpenPgpIdentityId((string) ($input['recipient_identity_id'] ?? ''), 'recipient_identity_id');
            $entry = $this->invitationForToken(trim((string) ($input['invite_token'] ?? '')));
            $sameRecipient = isset($entry['recipients'][$recipientIdentityId]);
            if (!$sameRecipient) KeyRetirement::assertActive($this->repositoryRoot, (string) $entry['issued']->post->authorIdentityId);
            if (!$sameRecipient && ($entry['revoked'] !== null
                || count($entry['recipients']) >= $entry['issued']->maxRedemptions
                || strtotime($entry['issued']->expiresAt) <= time())) {
                throw new RuntimeException('Invitation is expired, revoked, or used by another identity.');
            }
            $threadId = $this->requireAsciiToken((string) ($input['thread_id'] ?? ''), 'thread_id');
            $parentId = $this->requireAsciiToken((string) ($input['parent_id'] ?? ''), 'parent_id');
            $postId = $this->generateRecordId('reply');
            $createdAt = $this->canonicalTimestampNow();
            if (!$sameRecipient && !$this->isApprovedIdentity($recipientIdentityId)) {
            $context = $this->approvalContext((string) $entry['issued']->post->authorIdentityId, $recipientIdentityId, $threadId, $parentId);
            }
            $body = "Invitation-ID: {$entry['issued']->invitationId}\n"
                . "Invitation-Action: redeem\n"
                . "Verification-Hash: {$entry['issued']->verificationHash}\n\n";
            $contents = "Post-ID: {$postId}\nCreated-At: {$createdAt}\nBoard-Tags: identity invitation internal\n"
                . "Thread-ID: {$threadId}\nParent-ID: {$parentId}\nAuthor-Identity-ID: {$recipientIdentityId}\n\n{$body}";
            (new InvitationRecordParser())->parse($contents);
            $recordPath = CanonicalPathResolver::datedPost($postId, $createdAt);
            $prepared = $this->storePreparedPost($recordPath, $contents, [
                'kind' => 'invitation_redeem', 'post_id' => $postId, 'thread_id' => $threadId, 'parent_id' => $parentId,
                'author_identity_id' => $recipientIdentityId, 'invitation_id' => $entry['issued']->invitationId,
                'verification_hash' => $entry['issued']->verificationHash, 'invitation_action' => 'redeem',
                'destination' => $entry['issued']->destination ?? '', 'created_at' => $createdAt,
            ]);
            return array_merge($prepared, ['status' => 'ok', 'post_id' => $postId, 'record_path' => $recordPath,
                'canonical_record' => $contents, 'destination' => $entry['issued']->destination ?? '']);
        });
    }

    /**
     * Writes a site feature flag without a signed record. Tools writes flags through signed
     * records; this stays (tests only today) as the fallback for when records can't be signed.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function setFeatureFlag(array $input): array
    {
        return $this->withTimedWriteLock(function () use ($input): array {
            $this->assertWritableRepository();
            $timings = [];
            $totalStartedAt = hrtime(true);
            $key = $this->requireFeatureFlagKey((string) ($input['key'] ?? ''));
            $requestedValue = $this->requireBooleanValue($input['value'] ?? null, 'value');
            $currentState = $this->featureFlags->evaluate($key);
            if ($currentState->environmentValue !== null) {
                throw new RuntimeException('feature flag is currently overridden by environment: ' . $key);
            }
            if ($currentState->siteError !== null) {
                throw new RuntimeException('feature flags record is invalid: ' . $currentState->siteError);
            }

            $recordPath = CanonicalPathResolver::featureFlags();
            $record = $this->canonicalRepository->loadFeatureFlags($recordPath);
            if (array_key_exists($key, $record->values) && $record->values[$key] === $requestedValue) {
                $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

                return [
                    'status' => 'ok',
                    'key' => $key,
                    'site_value' => $requestedValue ? 'true' : 'false',
                    'effective_value' => $currentState->effectiveValue ? 'true' : 'false',
                    'source' => $currentState->source,
                    'wrote_record' => 'no',
                    'timings' => $timings,
                ];
            }

            $values = $record->values;
            $values[$key] = $requestedValue;

            $phaseStartedAt = hrtime(true);
            $contents = $this->buildFeatureFlagsRecord($values);
            $this->writeFile($recordPath, $contents);
            $timings['write_file'] = $this->elapsedMilliseconds($phaseStartedAt);

            $commitResult = $this->commitCanonicalWrite([$recordPath], 'Set feature flag ' . $key . '=' . ($requestedValue ? 'true' : 'false'));
            $timings = array_merge($timings, $commitResult['timings']);
            $commitSha = $commitResult['commit_sha'];

            $phaseStartedAt = hrtime(true);
            $this->syncReadModelAfterFeatureFlagWrite($key, $requestedValue, $recordPath, $commitSha);
            $timings['activity_update'] = $this->elapsedMilliseconds($phaseStartedAt);

            $phaseStartedAt = hrtime(true);
            $this->invalidator()->invalidateFeatureFlags();
            $timings['artifact_invalidate'] = $this->elapsedMilliseconds($phaseStartedAt);
            $timings['total'] = $this->elapsedMilliseconds($totalStartedAt);

            $updatedState = $this->featureFlags->withSiteValues($values)->evaluate($key);

            return [
                'status' => 'ok',
                'key' => $key,
                'site_value' => $requestedValue ? 'true' : 'false',
                'effective_value' => $updatedState->effectiveValue ? 'true' : 'false',
                'source' => $updatedState->source,
                'wrote_record' => 'yes',
                'commit_sha' => $commitSha,
                'timings' => $timings,
            ];
        });
    }

    /** Signed private settings action; no canonical content or read-model write. */
    public function changeFastmodRubrics(array $input, string $operatorIdentityId, string $projectRoot, bool $finalize): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId, $projectRoot, $finalize): array {
            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot, $operatorIdentityId)) {
                throw new RuntimeException('Fastmod settings require an approved operator identity.');
            }
            $config = \ForumRewrite\Scoring\FastScoringConfig::fromPrivateConfig(
                \ForumRewrite\Support\PrivateConfig::load($projectRoot));
            $settings = new \ForumRewrite\Scoring\FastmodSelection($projectRoot);
            if (!$finalize) {
                $ids = $input['rubrics'] ?? null;
                if (!is_array($ids) || !array_is_list($ids)) {
                    throw new RuntimeException('Select at least one Fastmod rubric.');
                }
                $composition = (new \ForumRewrite\Scoring\FastmodRubrics($projectRoot, $config->promptPath))->compose($ids);
                $sources = \ForumRewrite\Scoring\FastmodRubricSources::normalize($input['sources'] ?? []);
                $record = json_encode(['action' => 'fastmod-rubrics', 'operator' => $operatorIdentityId,
                    'rubrics' => $composition['ids'], 'sources' => $sources, 'revision' => $composition['revision'],
                    'nonce' => bin2hex(random_bytes(16))], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                $prepared = $this->storePreparedPost('private/fastmod-rubrics', $record, [
                    'kind' => 'fastmod-rubrics', 'operator_identity_id' => $operatorIdentityId]);
                return $prepared + ['status' => 'ok', 'canonical_record' => $record];
            }
            $token = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($token);
            $record = (string) ($input['canonical_record'] ?? '');
            if (($prepared['kind'] ?? '') !== 'fastmod-rubrics'
                || ($prepared['operator_identity_id'] ?? '') !== $operatorIdentityId
                || strtotime((string) ($prepared['expires_at'] ?? '')) < time()
                || $record === '' || !hash_equals((string) ($prepared['canonical_sha256'] ?? ''), hash('sha256', $record))) {
                throw new RuntimeException('Prepared Fastmod change is invalid or expired.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $fingerprint] = $this->publicKeyForIdentity($operatorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $record, $signature, $fingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed.');
            }
            $action = json_decode($record, true, 512, JSON_THROW_ON_ERROR);
            $composition = (new \ForumRewrite\Scoring\FastmodRubrics($projectRoot, $config->promptPath))->compose($action['rubrics']);
            if ($composition['revision'] !== $action['revision']) {
                throw new RuntimeException('Rubric templates changed; reopen the dialog and try again.');
            }
            $settings->save($action['rubrics'], $config);
            // A record with no sources (including ones signed before sources existed) leaves the saved sources as they are.
            $sources = is_array($action['sources'] ?? null) && $action['sources'] !== []
                ? (new \ForumRewrite\Scoring\FastmodRubricSources($projectRoot))->save($action['sources'])
                : (new \ForumRewrite\Scoring\FastmodRubricSources($projectRoot))->sources();
            $this->deletePreparedPost($token);
            return ['status' => 'ok', 'rubrics' => $composition['ids'], 'sources' => $sources, 'revision' => $composition['revision']];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    /** Signed instance-local routing action; never replicated as a canonical site flag. */
    public function changeHighTraffic(array $input, string $operatorIdentityId, string $projectRoot, bool $finalize): array
    {
        return $this->withTimedWriteLock(function () use ($input,$operatorIdentityId,$projectRoot,$finalize): array {
            $operatorIdentityId=$this->requireOpenPgpIdentityId($operatorIdentityId,'operator_identity_id');
            if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot,$operatorIdentityId)) throw new RuntimeException('High-traffic changes require an approved operator identity.');
            $cache=new \ForumRewrite\Host\HighTrafficCache($projectRoot,$this->repositoryRoot,$this->databasePath,\ForumRewrite\Support\DeploymentSettings::value('FORUM_PUBLIC_ARTIFACT_ROOT', $projectRoot) ?: $projectRoot . '/public');
            $mode=new \ForumRewrite\Host\HighTrafficMode($cache);
            if (!$finalize) {
                $enabled=$this->requireBooleanValue($input['enabled'] ?? null,'enabled');
                // mode is the high-traffic switch itself; turn-on and turn-off are the automation switches.
                $setting=(string)($input['setting'] ?? 'mode');
                if (!in_array($setting,['mode','turn-on','turn-off'],true)) throw new RuntimeException('Unknown high-traffic setting.');
                if ($setting==='turn-off' && $enabled && ($why=\ForumRewrite\Host\HighTrafficAutomation::turnOffUnavailable($cache))!==null) throw new RuntimeException($why);
                $fields=['action'=>'high-traffic','operator'=>$operatorIdentityId,'enabled'=>$enabled];
                if ($setting!=='mode') $fields['setting']=$setting;
                $record=json_encode($fields+['generation'=>$cache->state()['generation'],'nonce'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
                return $this->storePreparedPost('private/high-traffic',$record,['kind'=>'high-traffic','operator_identity_id'=>$operatorIdentityId])
                    + ['status'=>'ok','canonical_record'=>$record];
            }
            $token=$this->requireHexToken((string)($input['prepare_token'] ?? ''),'prepare_token');
            $prepared=$this->loadPreparedPost($token);$record=(string)($input['canonical_record'] ?? '');
            if (($prepared['kind'] ?? '')!=='high-traffic' || ($prepared['operator_identity_id'] ?? '')!==$operatorIdentityId
                || strtotime((string)($prepared['expires_at'] ?? ''))<time() || $record===''
                || !hash_equals((string)$prepared['canonical_sha256'],hash('sha256',$record))) throw new RuntimeException('Prepared mode change is invalid or expired.');
            [$key,$fingerprint]=$this->publicKeyForIdentity($operatorIdentityId);
            $signature=$this->normalizeAsciiBody((string)($input['detached_signature'] ?? ''),'detached_signature');
            if (!$this->signatureVerifier->verifyDetached($key,$record,$signature,$fingerprint)['ok']) throw new RuntimeException('Detached signature verification failed.');
            $action=json_decode($record,true,512,JSON_THROW_ON_ERROR);
            if ($action['generation']!==$cache->state()['generation']) throw new RuntimeException('Mode state changed. Reload and retry.');
            $reason='Signed operator action by ' . $operatorIdentityId;
            $setting=$action['setting'] ?? 'mode';
            if ($setting==='mode') $result=$mode->change($action['enabled'],$reason);
            else {
                \ForumRewrite\Host\HighTrafficAutomation::set($cache,$setting==='turn-on' ? $action['enabled'] : null,$setting==='turn-off' ? $action['enabled'] : null,$reason);
                $result=$mode->status();
            }
            $this->deletePreparedPost($token);
            return ['status'=>'ok','status_reason'=>\ForumRewrite\Host\HighTrafficAutomation::statusReason($result)]+$result;
        });
    }

    /**
     * Prepare an operator's request to make another approved key an operator.
     * Authority comes from the approval seed that finalize writes; the signed
     * grant record is evidence of who asked.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareOperatorGrant(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            $targetIdentityId = $this->requireOpenPgpIdentityId((string) ($input['target_identity_id'] ?? ''), 'target_identity_id');
            $targetUsername = $this->assertOperatorGrantAllowed($operatorIdentityId, $targetIdentityId);

            $recordId = $this->generateRecordId('operator-grant');
            $canonicalRecord = $this->buildOperatorGrantRecord($recordId, $this->canonicalTimestampNow(), $operatorIdentityId, $targetIdentityId, $targetUsername);
            $recordPath = CanonicalPathResolver::operatorGrant($recordId);
            $prepared = $this->storePreparedPost($recordPath, $canonicalRecord, [
                'kind' => 'operator-grant', 'record_id' => $recordId,
                'operator_identity_id' => $operatorIdentityId, 'target_identity_id' => $targetIdentityId,
            ]);

            return array_merge($prepared, [
                'status' => 'ok', 'record_id' => $recordId, 'record_path' => $recordPath,
                'canonical_record' => $canonicalRecord, 'target_username' => $targetUsername,
            ]);
        });
    }

    /**
     * Verify the operator's signature and commit the grant, its signature and
     * the target's approval seed together.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedOperatorGrant(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (($prepared['kind'] ?? '') !== 'operator-grant') {
                throw new RuntimeException('Prepared record is not an operator grant.');
            }
            if (strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared operator grant has expired.');
            }
            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            if ($operatorIdentityId !== (string) ($prepared['operator_identity_id'] ?? '')) {
                throw new RuntimeException('Prepared operator grant operator identity mismatch.');
            }
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) ($prepared['canonical_sha256'] ?? '')) {
                throw new RuntimeException('Prepared operator grant canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $recordId = $this->requirePreparedMatch($input, $prepared, 'record_id');
            $grant = (new OperatorGrantRecordParser())->parse($canonicalRecord);
            if ($grant->recordId !== $recordId
                || CanonicalPathResolver::operatorGrant($grant->recordId) !== $recordPath
                || $grant->operatorIdentityId !== $operatorIdentityId
                || $grant->targetIdentityId !== (string) ($prepared['target_identity_id'] ?? '')) {
                throw new RuntimeException('Prepared operator grant does not match its canonical record.');
            }
            // Re-check inside this lock: the operator may have been retired, or
            // the target granted or retired, since the page was shown.
            $this->assertOperatorGrantAllowed($operatorIdentityId, $grant->targetIdentityId);
            if (is_file($this->repositoryRoot . '/' . $recordPath) || is_file($this->repositoryRoot . '/' . $recordPath . '.asc')) {
                throw new RuntimeException('Operator grant record already exists.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($operatorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }
            $this->assertApprovalSeedReadModelReady(null);

            $seedPath = CanonicalPathResolver::approvalSeed(substr($grant->targetIdentityId, 8));
            $seed = "Approved-Identity-ID: {$grant->targetIdentityId}\n"
                . "Seed-Reason: Granted by {$operatorIdentityId}\n"
                . "Operator-Grant-ID: {$grant->recordId}\n\n"
                . "Made an operator with the Make root button.\n";
            (new \ForumRewrite\Canonical\ApprovalSeedRecordParser())->parse($seed);
            $this->writeFile($recordPath, $canonicalRecord);
            $this->writeFile($recordPath . '.asc', $signature);
            $this->writeFile($seedPath, $seed);
            $commitResult = $this->commitCanonicalWrite(
                [$recordPath, $recordPath . '.asc', $seedPath],
                'Grant operator ' . $grant->targetIdentityId . ' by ' . $operatorIdentityId
            );
            $commitSha = $commitResult['commit_sha'];
            try {
                $this->incrementalReadModelUpdater()->applyApprovalSeedWrite($commitSha);
            } catch (\Throwable $error) {
                $this->staleMarker()->mark(['reason' => 'operator_grant_refresh_failed', 'commit_sha' => $commitSha, 'message' => $error->getMessage()]);
                throw new RuntimeException('Operator grant committed as ' . $commitSha . ', but the read model refresh failed: '
                    . $error->getMessage() . ' Repair with ./v3 rebuild.', 0, $error);
            }
            $this->invalidator()->invalidateApprovalSeed();
            $this->deletePreparedPost($prepareToken);

            return [
                'status' => 'ok', 'record_id' => $grant->recordId, 'record_path' => $recordPath,
                'seed_path' => $seedPath, 'target_identity_id' => $grant->targetIdentityId, 'commit_sha' => $commitSha,
            ];
        });
    }

    /** Returns the target's username when the grant is allowed; throws otherwise. */
    private function assertOperatorGrantAllowed(string $operatorIdentityId, string $targetIdentityId): string
    {
        if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isActiveOperator($this->repositoryRoot, $operatorIdentityId)) {
            throw new RuntimeException('Only an active operator can make another key an operator.');
        }
        if ($targetIdentityId === $operatorIdentityId) {
            throw new RuntimeException('This key is already an operator.');
        }
        if (!$this->isApprovedIdentity($targetIdentityId)) {
            throw new RuntimeException('Only an approved key can be made an operator.');
        }
        if (ApprovalPolicy::isOperator($this->repositoryRoot, $targetIdentityId)) {
            throw new RuntimeException('This key is already an operator.');
        }
        $stmt = $this->readModelPdo()->prepare('SELECT username_token FROM profiles WHERE identity_id = :identity_id');
        $stmt->execute(['identity_id' => $targetIdentityId]);
        $username = (string) $stmt->fetchColumn();
        if ($username === '') {
            throw new RuntimeException('Operator grant target has no username.');
        }

        return $username;
    }

    public function prepareFeatureFlagChange(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot, $operatorIdentityId)) {
                throw new RuntimeException('Feature flag changes require an approved operator identity.');
            }
            $key = $this->requireFeatureFlagKey((string) ($input['key'] ?? ''));
            $requestedValue = $this->requireBooleanValue($input['value'] ?? null, 'value');
            $currentState = $this->featureFlags->evaluate($key);
            if ($currentState->environmentValue !== null) {
                throw new RuntimeException('feature flag is currently overridden by environment: ' . $key);
            }
            if ($currentState->siteError !== null) {
                throw new RuntimeException('feature flags record is invalid: ' . $currentState->siteError);
            }

            $record = $this->canonicalRepository->loadFeatureFlags(CanonicalPathResolver::featureFlags());
            if (array_key_exists($key, $record->values) && $record->values[$key] === $requestedValue) {
                return [
                    'status' => 'ok', 'wrote_record' => 'no', 'key' => $key,
                    'site_value' => $requestedValue ? 'true' : 'false',
                    'effective_value' => $currentState->effectiveValue ? 'true' : 'false', 'source' => $currentState->source,
                ];
            }

            $recordId = $this->generateRecordId('feature-flag-change');
            $createdAt = $this->canonicalTimestampNow();
            $canonicalRecord = $this->buildFeatureFlagChangeRecord($recordId, $createdAt, $key, $requestedValue, $operatorIdentityId);
            $recordPath = CanonicalPathResolver::featureFlagChange($recordId);
            $prepared = $this->storePreparedPost($recordPath, $canonicalRecord, [
                'kind' => 'feature-flag-change', 'record_id' => $recordId, 'flag_key' => $key,
                'value' => $requestedValue ? 'true' : 'false', 'operator_identity_id' => $operatorIdentityId,
            ]);

            return array_merge($prepared, [
                'status' => 'ok', 'wrote_record' => 'yes', 'record_id' => $recordId,
                'record_path' => $recordPath, 'canonical_record' => $canonicalRecord,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedFeatureFlagChange(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (($prepared['kind'] ?? '') !== 'feature-flag-change') {
                throw new RuntimeException('Prepared record is not a feature-flag change.');
            }
            if (strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared feature-flag change has expired.');
            }

            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            if ($operatorIdentityId !== (string) ($prepared['operator_identity_id'] ?? '')) {
                throw new RuntimeException('Prepared feature-flag change operator identity mismatch.');
            }
            if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot, $operatorIdentityId)) {
                throw new RuntimeException('Feature flag changes require an approved operator identity.');
            }
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) ($prepared['canonical_sha256'] ?? '')) {
                throw new RuntimeException('Prepared feature-flag change canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $recordId = $this->requirePreparedMatch($input, $prepared, 'record_id');
            $action = (new FeatureFlagChangeRecordParser())->parse($canonicalRecord);
            if ($action->recordId !== $recordId
                || CanonicalPathResolver::featureFlagChange($action->recordId) !== $recordPath
                || $action->operatorIdentityId !== $operatorIdentityId
                || $action->flagKey !== (string) ($prepared['flag_key'] ?? '')
                || ($action->value ? 'true' : 'false') !== (string) ($prepared['value'] ?? '')) {
                throw new RuntimeException('Prepared feature-flag change does not match its canonical action record.');
            }
            if (is_file($this->repositoryRoot . '/' . $recordPath) || is_file($this->repositoryRoot . '/' . $recordPath . '.asc')) {
                throw new RuntimeException('Feature-flag change record already exists.');
            }

            $currentState = $this->featureFlags->evaluate($action->flagKey);
            if ($currentState->environmentValue !== null) {
                throw new RuntimeException('feature flag is currently overridden by environment: ' . $action->flagKey);
            }
            if ($currentState->siteError !== null) {
                throw new RuntimeException('feature flags record is invalid: ' . $currentState->siteError);
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($operatorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }

            $featureFlagsRecord = $this->canonicalRepository->loadFeatureFlags(CanonicalPathResolver::featureFlags());
            $values = $featureFlagsRecord->values;
            $values[$action->flagKey] = $action->value;
            $snapshot = $this->buildFeatureFlagsRecord($values);
            $snapshotPath = CanonicalPathResolver::featureFlags();
            $this->writeFile($recordPath, $canonicalRecord);
            $this->writeFile($recordPath . '.asc', $signature);
            $this->writeFile($snapshotPath, $snapshot);
            $commitResult = $this->commitCanonicalWrite(
                [$snapshotPath, $recordPath, $recordPath . '.asc'],
                'Set feature flag ' . $action->flagKey . '=' . ($action->value ? 'true' : 'false') . ' by ' . $operatorIdentityId
            );
            $commitSha = $commitResult['commit_sha'];
            $this->syncReadModelAfterFeatureFlagWrite(
                $action->flagKey,
                $action->value,
                $snapshotPath,
                $commitSha,
                $operatorIdentityId,
                $recordPath,
                $action->createdAt,
            );
            $this->invalidator()->invalidateFeatureFlags();
            $this->deletePreparedPost($prepareToken);
            $updatedState = $this->featureFlags->withSiteValues($values)->evaluate($action->flagKey);

            return [
                'status' => 'ok', 'key' => $action->flagKey,
                'site_value' => $action->value ? 'true' : 'false',
                'effective_value' => $updatedState->effectiveValue ? 'true' : 'false', 'source' => $updatedState->source,
                'wrote_record' => 'yes', 'record_id' => $recordId, 'record_path' => $recordPath,
                'signature_path' => $recordPath . '.asc', 'operator_identity_id' => $operatorIdentityId,
                'commit_sha' => $commitSha, 'timings' => $commitResult['timings'],
            ] + ($action->flagKey === FeatureFlagRegistry::VERIFIED_ATTRIBUTION
                ? ['attribution_cutoff_at' => AttributionCutoff::resolve($this->repositoryRoot)['cutoff_at'] ?? '']
                : []);
        });
    }

    /**
     * Prepare an operator's change to the site tagsets: `operation` set with `text`, or reset.
     * Text that fails Tagsets::check() is refused with every error, one per line.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareTagsetsChange(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $operatorIdentityId = $this->requireTagsetsOperator($operatorIdentityId);
            $operation = (string) ($input['operation'] ?? TagsetsChangeRecord::SET);
            if (!in_array($operation, [TagsetsChangeRecord::SET, TagsetsChangeRecord::RESET], true)) {
                throw new RuntimeException('operation must be set or reset.');
            }
            $text = $operation === TagsetsChangeRecord::SET ? self::normalizeTagsetsText((string) ($input['text'] ?? '')) : '';
            if ($operation === TagsetsChangeRecord::SET && ($errors = Tagsets::check($text)) !== []) {
                throw new RuntimeException(implode("\n", $errors));
            }
            $sitePath = $this->repositoryRoot . '/' . CanonicalPathResolver::tagsets();
            $current = is_file($sitePath) ? (string) file_get_contents($sitePath) : null;
            if (($operation === TagsetsChangeRecord::RESET && $current === null) || ($operation === TagsetsChangeRecord::SET && $current === $text)) {
                return ['status' => 'ok', 'wrote_record' => 'no', 'operation' => $operation];
            }

            $recordId = $this->generateRecordId('tagsets-change');
            $canonicalRecord = $this->buildTagsetsChangeRecord($recordId, $this->canonicalTimestampNow(), $operation, $operatorIdentityId, $text);
            $recordPath = CanonicalPathResolver::tagsetsChange($recordId);
            $prepared = $this->storePreparedPost($recordPath, $canonicalRecord, [
                'kind' => 'tagsets-change', 'record_id' => $recordId, 'operation' => $operation,
                'operator_identity_id' => $operatorIdentityId,
            ]);

            return array_merge($prepared, [
                'status' => 'ok', 'wrote_record' => 'yes', 'operation' => $operation, 'record_id' => $recordId,
                'record_path' => $recordPath, 'canonical_record' => $canonicalRecord,
            ]);
        });
    }

    /**
     * Verify the operator's signature, then write the change record and set or remove
     * records/instance/tagsets.txt in one commit.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedTagsetsChange(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (($prepared['kind'] ?? '') !== 'tagsets-change') {
                throw new RuntimeException('Prepared record is not a tagsets change.');
            }
            if (strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared tagsets change has expired. Save again.');
            }
            $operatorIdentityId = $this->requireTagsetsOperator($operatorIdentityId);
            if ($operatorIdentityId !== (string) ($prepared['operator_identity_id'] ?? '')) {
                throw new RuntimeException('Prepared tagsets change operator identity mismatch.');
            }
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || !hash_equals((string) ($prepared['canonical_sha256'] ?? ''), hash('sha256', $canonicalRecord))) {
                throw new RuntimeException('Prepared tagsets change canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $recordId = $this->requirePreparedMatch($input, $prepared, 'record_id');
            $action = (new TagsetsChangeRecordParser())->parse($canonicalRecord);
            if ($action->recordId !== $recordId || CanonicalPathResolver::tagsetsChange($action->recordId) !== $recordPath
                || $action->operatorIdentityId !== $operatorIdentityId || $action->operation !== (string) ($prepared['operation'] ?? '')) {
                throw new RuntimeException('Prepared tagsets change does not match its canonical action record.');
            }
            if ($action->operation === TagsetsChangeRecord::SET && ($errors = Tagsets::check($action->text)) !== []) {
                throw new RuntimeException(implode("\n", $errors));
            }
            if (is_file($this->repositoryRoot . '/' . $recordPath) || is_file($this->repositoryRoot . '/' . $recordPath . '.asc')) {
                throw new RuntimeException('Tagsets change record already exists.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($operatorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }

            $snapshotPath = CanonicalPathResolver::tagsets();
            $this->writeFile($recordPath, $canonicalRecord);
            $this->writeFile($recordPath . '.asc', $signature);
            if ($action->operation === TagsetsChangeRecord::SET) {
                $this->writeFile($snapshotPath, $action->text);
            } elseif (is_file($this->repositoryRoot . '/' . $snapshotPath) && !unlink($this->repositoryRoot . '/' . $snapshotPath)) {
                throw new RuntimeException('Unable to remove the site tagsets record.');
            }
            $commitResult = $this->commitCanonicalWrite(
                [$snapshotPath, $recordPath, $recordPath . '.asc'],
                ($action->operation === TagsetsChangeRecord::SET ? 'Set site tagsets' : 'Reset site tagsets to the shipped default')
                    . ' by ' . $operatorIdentityId
            );
            Tagsets::forget();
            $this->deletePreparedPost($prepareToken);
            $commitSha = $commitResult['commit_sha'];
            $changedPostIds = [];
            if ($this->canIncrementallyUpdateReadModel()) {
                try {
                    $changedPostIds = $this->incrementalReadModelUpdater()->applyTagsetsWrite($commitSha)['changed_post_ids'];
                } catch (\Throwable $error) {
                    $this->staleMarker()->mark(['reason' => 'tagsets_refresh_failed', 'commit_sha' => $commitSha, 'failed_at' => gmdate('c'), 'message' => $error->getMessage()]);
                    throw new RuntimeException('Tagsets saved as ' . $commitSha . ', but post states could not be updated: '
                        . $error->getMessage() . ' The read model is marked stale and will rebuild.', 0, $error);
                }
            } else {
                $this->handOffReadModelUpdate('tagsets update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);
            }
            $this->invalidator()->invalidateAllGeneratedPresentation(false);

            return [
                'status' => 'ok', 'wrote_record' => 'yes', 'operation' => $action->operation,
                'updated_posts' => (string) count($changedPostIds),
                'source' => Tagsets::stateFor($this->repositoryRoot)['source'],
                'record_id' => $recordId, 'record_path' => $recordPath, 'signature_path' => $recordPath . '.asc',
                'operator_identity_id' => $operatorIdentityId, 'commit_sha' => $commitResult['commit_sha'],
                'timings' => $commitResult['timings'],
            ];
        });
    }

    private function requireTagsetsOperator(string $operatorIdentityId): string
    {
        $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
        if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot, $operatorIdentityId)) {
            throw new RuntimeException('Tagset changes require an approved operator identity.');
        }

        return $operatorIdentityId;
    }

    /** LF line endings, no trailing spaces, exactly one final newline; empty text stays empty. */
    public static function normalizeTagsetsText(string $text): string
    {
        $lines = array_map('rtrim', explode("\n", str_replace(["\r\n", "\r"], "\n", $text)));
        $text = rtrim(implode("\n", $lines), "\n");

        return $text === '' ? '' : $text . "\n";
    }

    private function buildTagsetsChangeRecord(string $recordId, string $createdAt, string $operation, string $operatorIdentityId, string $text): string
    {
        $contents = "Record-ID: {$recordId}\n"
            . "Created-At: {$createdAt}\n"
            . "Operation: {$operation}\n"
            . "Operator-Identity-ID: {$operatorIdentityId}\n\n"
            . $text;
        (new TagsetsChangeRecordParser())->parse($contents);

        return $contents;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareAttributionCutoff(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            if (!$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot, $operatorIdentityId)) {
                throw new RuntimeException('Moving the attribution cutoff requires an approved operator identity.');
            }
            $cutoffAt = $this->requireAttributionCutoffAt((string) ($input['cutoff_at'] ?? ''));
            $recordId = $this->generateRecordId('attribution-cutoff');
            $canonicalRecord = $this->buildAttributionCutoffRecord($recordId, $this->canonicalTimestampNow(), $cutoffAt, $operatorIdentityId);
            $recordPath = CanonicalPathResolver::attributionCutoff($recordId);
            $prepared = $this->storePreparedPost($recordPath, $canonicalRecord, [
                'kind' => 'attribution-cutoff', 'record_id' => $recordId, 'operator_identity_id' => $operatorIdentityId,
            ]);

            return array_merge($prepared, [
                'status' => 'ok', 'record_id' => $recordId,
                'record_path' => $recordPath, 'canonical_record' => $canonicalRecord,
            ]);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function finalizePreparedAttributionCutoff(array $input, string $operatorIdentityId): array
    {
        return $this->withTimedWriteLock(function () use ($input, $operatorIdentityId): array {
            $this->assertWritableRepository();
            $prepareToken = $this->requireHexToken((string) ($input['prepare_token'] ?? ''), 'prepare_token');
            $prepared = $this->loadPreparedPost($prepareToken);
            if (($prepared['kind'] ?? '') !== 'attribution-cutoff' || strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared attribution cutoff is invalid or expired.');
            }
            $operatorIdentityId = $this->requireOpenPgpIdentityId($operatorIdentityId, 'operator_identity_id');
            if ($operatorIdentityId !== (string) ($prepared['operator_identity_id'] ?? '')
                || !$this->isApprovedIdentity($operatorIdentityId) || !ApprovalPolicy::isOperator($this->repositoryRoot, $operatorIdentityId)) {
                throw new RuntimeException('Moving the attribution cutoff requires an approved operator identity.');
            }
            $canonicalRecord = (string) ($input['canonical_record'] ?? '');
            if ($canonicalRecord === '' || hash('sha256', $canonicalRecord) !== (string) ($prepared['canonical_sha256'] ?? '')) {
                throw new RuntimeException('Prepared attribution cutoff canonical record mismatch.');
            }
            $recordPath = $this->requirePreparedMatch($input, $prepared, 'record_path');
            $recordId = $this->requirePreparedMatch($input, $prepared, 'record_id');
            $record = (new AttributionCutoffRecordParser())->parse($canonicalRecord);
            if ($record->recordId !== $recordId || CanonicalPathResolver::attributionCutoff($recordId) !== $recordPath
                || $record->operatorIdentityId !== $operatorIdentityId) {
                throw new RuntimeException('Prepared attribution cutoff does not match its canonical record.');
            }
            if (is_file($this->repositoryRoot . '/' . $recordPath)) {
                throw new RuntimeException('Attribution cutoff record already exists.');
            }
            $signature = $this->normalizeAsciiBody((string) ($input['detached_signature'] ?? ''), 'detached_signature');
            [$publicKey, $expectedFingerprint] = $this->publicKeyForIdentity($operatorIdentityId);
            $verification = $this->signatureVerifier->verifyDetached($publicKey, $canonicalRecord, $signature, $expectedFingerprint);
            if (!$verification['ok']) {
                throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
            }

            $this->writeFile($recordPath, $canonicalRecord);
            $this->writeFile($recordPath . '.asc', $signature);
            $commitResult = $this->commitCanonicalWrite(
                [$recordPath, $recordPath . '.asc'],
                'Move attribution cutoff to ' . $record->cutoffAt . ' by ' . $operatorIdentityId
            );
            $this->syncReadModelAfterAttributionCutoffWrite($commitResult['commit_sha']);
            $this->invalidator()->invalidateFeatureFlags();
            $this->deletePreparedPost($prepareToken);

            return [
                'status' => 'ok', 'attribution_cutoff_at' => $record->cutoffAt,
                'record_id' => $recordId, 'record_path' => $recordPath, 'signature_path' => $recordPath . '.asc',
                'operator_identity_id' => $operatorIdentityId, 'commit_sha' => $commitResult['commit_sha'],
                'timings' => $commitResult['timings'],
            ];
        });
    }

    /**
     * @return array<string, float>
     */
    /**
     * Builds a new read model beside the live one and swaps it in, so readers keep the old
     * file until the new one is complete. Callers hold the write lock, so no write can land
     * between the build and the swap. If the swap is refused (for example a leftover SQLite
     * journal), it falls back to rebuilding in place, as before.
     */
    protected function rebuildReadModel(): array
    {
        $candidates = new ReadModelCandidateBuilder($this->repositoryRoot, $this->databasePath, 'write_refresh');
        $candidatePath = $candidates->build();
        try {
            (new ReadModelCandidatePromoter($this->repositoryRoot, $this->databasePath))->promoteWhileLocked($candidatePath);

            return $candidates->timings();
        } catch (\Throwable) {
            @unlink($candidatePath);
        }

        $builder = new ReadModelBuilder(
            $this->repositoryRoot,
            $this->databasePath,
            new CanonicalRecordRepository($this->repositoryRoot),
            'write_refresh',
        );
        $builder->rebuild();

        return $builder->timings();
    }

    /**
     * @return array<string, float>
     */
    private function refreshDerivedStateAfterCommit(string $commitSha): array
    {
        $pendingWrites = new PendingWriteUpdate($this->repositoryRoot, $this->databasePath);
        $pending = $pendingWrites->pending();
        try {
            $timings = $this->rebuildReadModel();
            $this->staleMarker()->clear();
            $pendingWrites->refreshPages($pending);
            return $timings;
        } catch (\Throwable $throwable) {
            $this->staleMarker()->mark([
                'reason' => 'write_refresh_failed',
                'commit_sha' => $commitSha,
                'failed_at' => gmdate('c'),
                'message' => $throwable->getMessage(),
            ]);

            throw new RuntimeException(
                'Canonical write committed at ' . $commitSha . ' but read-model refresh failed. Derived state marked stale.'
            );
        }
    }

    /**
     * @return array<string, float>
     */
    private function synchronizePostDerivedState(PostRecord $record, string $commitSha, bool $hasThreadLabelWrite = false, bool $hasThreadSubjectWrite = false): array
    {
        $phaseStartedAt = hrtime(true);
        $threadId = $record->threadId ?? $record->postId;
        if (!$this->canIncrementallyUpdateReadModel()) {
            return $this->handOffReadModelUpdate('post update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha, $threadId);
        }

        try {
            $updater = $this->incrementalReadModelUpdater();
            $postTimings = $updater->applyPostWrite($record, $commitSha);
            if ($hasThreadLabelWrite) {
                $threadLabelTimings = $updater->applyThreadLabelWrite($threadId, $commitSha);
                $incrementalTimings = [];
                foreach ($postTimings as $name => $duration) {
                    $incrementalTimings['post_' . $name] = $duration;
                }
                foreach ($threadLabelTimings as $name => $duration) {
                    $incrementalTimings['thread_label_' . $name] = $duration;
                }
            } else {
                $incrementalTimings = $postTimings;
            }
            if ($hasThreadSubjectWrite) {
                foreach ($updater->applyThreadSubjectWrite($threadId, $commitSha) as $name => $duration) {
                    $incrementalTimings['thread_subject_' . $name] = $duration;
                }
            }

            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            return $this->handOffReadModelUpdate('post update', $throwable->getMessage(), 'update_failed', $commitSha, $threadId);
        }

        $timings = [
            'read_model_incremental_update' => $this->elapsedMilliseconds($phaseStartedAt),
        ];
        foreach ($incrementalTimings as $name => $duration) {
            $timings['read_model_incremental_' . $name] = $duration;
        }

        return $timings;
    }

    /**
     * @return array<string, float>
     */
    private function synchronizeThreadLabelDerivedState(string $threadId, string $commitSha): array
    {
        $phaseStartedAt = hrtime(true);
        if (!$this->canIncrementallyUpdateReadModel()) {
            return $this->handOffReadModelUpdate('thread label update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha, $threadId);
        }

        try {
            $incrementalTimings = $this->incrementalReadModelUpdater()->applyThreadLabelWrite($threadId, $commitSha);
            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            return $this->handOffReadModelUpdate('thread label update', $throwable->getMessage(), 'update_failed', $commitSha, $threadId);
        }

        $timings = [
            'read_model_incremental_update' => $this->elapsedMilliseconds($phaseStartedAt),
        ];
        foreach ($incrementalTimings as $name => $duration) {
            $timings['read_model_incremental_' . $name] = $duration;
        }

        return $timings;
    }

    private function synchronizeThreadSubjectDerivedState(string $threadId, string $commitSha): void
    {
        if (!$this->canIncrementallyUpdateReadModel()) {
            $this->handOffReadModelUpdate('thread title update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha, $threadId);

            return;
        }

        try {
            $this->incrementalReadModelUpdater()->applyThreadSubjectWrite($threadId, $commitSha);
            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            $this->handOffReadModelUpdate('thread title update', $throwable->getMessage(), 'update_failed', $commitSha, $threadId);
        }
    }

    /**
     * @return array<string, float>
     */
    /** @param list<string>|null $writtenPaths reaction records this write added; null scans them all */
    private function synchronizePostReactionDerivedState(string $postId, string $commitSha, ?array $writtenPaths = null): array
    {
        $phaseStartedAt = hrtime(true);
        if (!$this->canIncrementallyUpdateReadModel()) {
            return $this->handOffReadModelUpdate('post reaction update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);
        }

        try {
            $incrementalTimings = $this->incrementalReadModelUpdater()->applyPostReactionWrite($postId, $commitSha, $writtenPaths);
            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            return $this->handOffReadModelUpdate('post reaction update', $throwable->getMessage(), 'update_failed', $commitSha);
        }

        $timings = [
            'read_model_incremental_update' => $this->elapsedMilliseconds($phaseStartedAt),
        ];
        foreach ($incrementalTimings as $name => $duration) {
            $timings['read_model_incremental_' . $name] = $duration;
        }

        return $timings;
    }

    /**
     * @return array<string, float>
     */
    private function synchronizeIdentityDerivedState(string $identityPath, string $commitSha): array
    {
        $phaseStartedAt = hrtime(true);
        $this->identityUpdateMetrics = ['path' => 'incremental'];
        if (!$this->canIncrementallyUpdateReadModel()) {
            $timings = $this->handOffReadModelUpdate('identity link update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);
            $this->identityUpdateMetrics = ['path' => isset($timings['read_model_handoff']) ? 'pending' : 'full_rebuild', 'fallback_reason' => 'incremental_unavailable'];

            return $timings;
        }

        $identity = $this->canonicalRepository->loadIdentity($identityPath);

        $updater = null;
        try {
            $updater = $this->incrementalReadModelUpdater();
            $incrementalTimings = $updater->applyIdentityLink($identity, $commitSha);
            $this->identityUpdateMetrics += $updater->identityUpdateMetrics();
            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            $this->identityUpdateMetrics = ['path' => 'pending', 'fallback_reason' => 'incremental_update_failed'] + ($updater?->identityUpdateMetrics() ?? []);

            return $this->handOffReadModelUpdate('identity link update', $throwable->getMessage(), 'update_failed', $commitSha);
        }

        $timings = [
            'read_model_incremental_update' => $this->elapsedMilliseconds($phaseStartedAt),
        ];
        foreach ($incrementalTimings as $name => $duration) {
            $timings['read_model_incremental_' . $name] = $duration;
        }

        return $timings;
    }

    /**
     * After a name record is committed: update the read model in place and clear only the pages
     * that show the member (registration_speed). When the read model was not at the commit's
     * parent, or the update fails, the update is left to a worker and every page is cleared.
     *
     * @param bool $wasCurrent whether the read model matched HEAD before the commit
     * @return array{timings:array<string,float>,derived_path:'in_place'|'pending'|'full_rebuild',fallback_reason?:string}
     */
    private function synchronizeProfileNameDerivedState(string $identityId, string $commitSha, bool $wasCurrent): array
    {
        $startedAt = hrtime(true);
        $reason = !$wasCurrent ? 'read model behind the repository'
            : ($this->canIncrementallyUpdateReadModel() ? null : ($this->readModelNotCurrentReason() ?? 'read model not current'));
        if ($reason === null) {
            try {
                $applied = $this->incrementalReadModelUpdater()->applyProfileName($identityId, $commitSha);
                $this->staleMarker()->clear();
                $timings = ['read_model_incremental_update' => $this->elapsedMilliseconds($startedAt)];
                foreach ($applied['timings'] as $name => $duration) $timings['read_model_incremental_' . $name] = $duration;
                $clearStartedAt = hrtime(true);
                $this->invalidator()->invalidateRenamedMember($applied['previous_username'], $applied['username'],
                    $applied['thread_ids'], $applied['post_ids'], [$applied['profile_slug'], ...$applied['approvee_slugs']]);
                $timings['artifact_invalidate'] = $this->elapsedMilliseconds($clearStartedAt);

                return ['timings' => $timings, 'derived_path' => 'in_place'];
            } catch (\Throwable $throwable) {
                $reason = 'in-place update failed: ' . $throwable->getMessage();
            }
        }
        $timings = $this->handOffReadModelUpdate('profile name update', $reason, str_starts_with($reason, 'in-place update failed') ? 'update_failed' : 'not_current', $commitSha);
        $clearStartedAt = hrtime(true);
        $this->invalidator()->invalidateAllGeneratedPresentation();
        $timings['artifact_invalidate'] = $this->elapsedMilliseconds($clearStartedAt);

        return ['timings' => $timings, 'derived_path' => isset($timings['read_model_handoff']) ? 'pending' : 'full_rebuild', 'fallback_reason' => $reason];
    }

    /** Whether the read model was last brought up to $head (a targeted update may then follow it). */
    private function readModelIsAtHead(string $head): bool
    {
        try {
            $stored = (new ReadModelConnection($this->databasePath))->open()
                ->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn();
        } catch (\Throwable) {
            return false;
        }

        return is_string($stored) && $stored !== '' && $stored === $head;
    }

    /**
     * @return array<string, float>
     */
    private function synchronizeApprovalDerivedState(PostRecord $record, string $commitSha): array
    {
        $phaseStartedAt = hrtime(true);
        if (!$this->canIncrementallyUpdateReadModel()) {
            // Waiting for a worker's build: show the approval in the read model now, because
            // this request may read the member's access next. The build still follows.
            $this->applyWhileWaiting(fn (IncrementalReadModelUpdater $updater) => $updater->applyApprovalWrite($record, $commitSha));

            return $this->handOffReadModelUpdate('approval update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);
        }

        try {
            $incrementalTimings = $this->incrementalReadModelUpdater()->applyApprovalWrite($record, $commitSha);
            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            // No build here either: mark it, then catch up at once from the commit's files.
            $timings = $this->handOffReadModelUpdate('approval update', $throwable->getMessage(), 'update_failed', $commitSha);
            $this->catchUpNow();

            return $timings;
        }

        $timings = [
            'read_model_approval_incremental_update' => $this->elapsedMilliseconds($phaseStartedAt),
        ];
        foreach ($incrementalTimings as $name => $duration) {
            $timings['read_model_approval_incremental_' . $name] = $duration;
        }

        return $timings;
    }

    /**
     * A write never rebuilds a read model that pages are being served from (write_path Stages
     * 3 and 4; no exceptions). When the targeted update cannot run or throws, the write marks
     * the read model stale ({@see PendingWriteUpdate}), asks for a worker and returns. Pages
     * keep serving the read model as it was; the worker catches it up from the commits' files,
     * or builds again.
     *
     * With no usable read model at all (no file, another schema or repository) there is
     * nothing to serve or catch up, so the write builds it as before. A web request never gets
     * here: Application makes the read model usable before a write runs. The command line and
     * the first write of a new site do.
     *
     * @param 'not_current'|'update_failed'|'no_targeted_path' $cause
     * @param bool|null $catchUp false when a catch-up would only repeat the update that failed
     * @return array<string, float> `read_model_handoff`, or `read_model_rebuild` and its phases
     */
    private function handOffReadModelUpdate(string $update, string $reason, string $cause, string $commitSha, ?string $threadId = null, ?bool $catchUp = null): array
    {
        $startedAt = hrtime(true);
        $state = $this->readModelNotCurrentReason();
        if ($state !== null && $state !== self::STALE_MARKER_PRESENT) {
            $this->logRebuildFallback($update, $state, 'not_current');
            $timings = [];
            foreach ($this->refreshDerivedStateAfterCommit($commitSha) as $name => $duration) {
                $timings['read_model_' . $name] = $duration;
            }

            return ['read_model_rebuild' => $this->elapsedMilliseconds($startedAt)] + $timings;
        }
        error_log('Read model: ' . $update . ' left to a worker: ' . $reason);
        (new \ForumRewrite\ReadModel\RebuildLog($this->databasePath))->fallback($update, $cause, $reason, true);
        // A failed update may have saved part of this commit and moved the head to it.
        $canCatchUp = $catchUp ?? ($cause === 'not_current' || ($cause === 'update_failed' && $this->rewindReadModelHead($commitSha)));
        (new PendingWriteUpdate($this->repositoryRoot, $this->databasePath))->mark($update, $cause, $reason, $commitSha,
            [$this->artifactRoot, ...$this->additionalArtifactRoots], $threadId, $canCatchUp);
        $this->readModelUpdatePending = true;
        $this->requestReadModelWorker();

        return ['read_model_handoff' => $this->elapsedMilliseconds($startedAt)];
    }

    private function requestReadModelWorker(): void
    {
        if ($this->requestReadModelUpdate === null) {
            return; // the next page request finds the marker and asks
        }
        try {
            ($this->requestReadModelUpdate)();
        } catch (\Throwable $error) {
            error_log('Read model: asking for a worker failed: ' . $error->getMessage());
        }
    }

    /**
     * For a decision that must not rest on an old read model (who may retire a key). Brings it
     * to HEAD without a build, or refuses with a message to try again once the worker has
     * built it. Holding the write lock for a whole build is what this replaces.
     */
    private function requireCurrentReadModel(string $for): void
    {
        if (!$this->bringReadModelToHead($for)) {
            throw new RuntimeException('The site is updating its pages. Try again in a minute.');
        }
    }

    /**
     * Catches up writes that wait for a worker, now, inside this write (it holds the lock).
     * For a write whose answer or next step reads the read model. True when the marker is gone.
     */
    private function catchUpNow(): bool
    {
        $pendingWrites = new PendingWriteUpdate($this->repositoryRoot, $this->databasePath);
        $pending = $pendingWrites->pending();
        if (!$pendingWrites->catchUp(null, false)) {
            return false;
        }
        $this->caughtUpInWrite[] = $pending; // pages are cleared after the lock

        return true;
    }

    private function readModelHead(): ?string
    {
        try {
            $head = $this->readModelPdo()->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn();

            return is_string($head) ? $head : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Usable, not marked stale, and at the repository's HEAD. */
    private function readModelIsCurrentAtHead(): bool
    {
        return $this->canIncrementallyUpdateReadModel()
            && $this->readModelIsAtHead(ReadModelMetadata::repositoryHead($this->repositoryRoot));
    }

    /**
     * Makes the read model current at HEAD without building it: catches up waiting writes, and
     * commits it has not seen (an operator's own Git commit). True when it is current. False
     * when that needs a build; a worker is then asked, and the caller decides what to do
     * meanwhile. With no usable read model at all it is built here, as in the first write.
     */
    private function bringReadModelToHead(string $for): bool
    {
        if ($this->readModelIsCurrentAtHead()) {
            return true;
        }
        $state = $this->readModelNotCurrentReason();
        $head = ReadModelMetadata::repositoryHead($this->repositoryRoot);
        if ($state !== null && $state !== self::STALE_MARKER_PRESENT) {
            $this->handOffReadModelUpdate($for, $state, 'not_current', $head);

            return $this->readModelIsCurrentAtHead();
        }
        if ($state === null) {
            (new PendingWriteUpdate($this->repositoryRoot, $this->databasePath))->mark($for, 'not_current', 'read model behind HEAD', $head,
                [$this->artifactRoot, ...$this->additionalArtifactRoots]);
        }
        $this->catchUpNow();
        if ($this->readModelIsCurrentAtHead()) {
            return true;
        }
        $this->requestReadModelWorker();

        return false;
    }

    /**
     * The read model is readable but waits for a worker's build. Applies one change to it now,
     * so pages and this request's own checks see it, and puts the head back: the build (or a
     * catch-up) still covers the whole range. False when it is not in that state or the change
     * could not be applied; nothing is thrown.
     *
     * @param callable(IncrementalReadModelUpdater): mixed $apply
     */
    private function applyWhileWaiting(callable $apply): bool
    {
        return $this->readModelNotCurrentReason() === self::STALE_MARKER_PRESENT && $this->applyKeepingHead($apply);
    }

    /**
     * Applies one change to a readable read model and puts its head back, for a change whose
     * rest is left to a worker: the catch-up or build still covers the whole range.
     *
     * @param callable(IncrementalReadModelUpdater): mixed $apply
     */
    private function applyKeepingHead(callable $apply): bool
    {
        $state = $this->readModelNotCurrentReason();
        if (($state !== null && $state !== self::STALE_MARKER_PRESENT) || ($head = $this->readModelHead()) === null) {
            return false;
        }
        try {
            $apply($this->incrementalReadModelUpdater());
            $this->readModelPdo()->prepare("UPDATE metadata SET value = :head WHERE key = 'repository_head'")->execute(['head' => $head]);

            return true;
        } catch (\Throwable $error) {
            error_log('Read model: a change could not be applied while it waits for a build: ' . $error->getMessage());

            return false;
        }
    }

    /**
     * An approval that is committed must be in the read model before this request answers:
     * an invitation reads the new member's access from it. Never builds a usable read model.
     */
    private function repairApprovalInReadModel(PostRecord $post, string $head, string $update): void
    {
        if ($this->readModelHasPost($post->postId)) {
            return;
        }
        if ($this->canIncrementallyUpdateReadModel()) {
            $this->synchronizeApprovalDerivedState($post, $head);

            return;
        }
        $this->applyWhileWaiting(fn (IncrementalReadModelUpdater $updater) => $updater->applyApprovalWrite($post, $head));
        $this->handOffReadModelUpdate($update, $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $head);
    }

    /**
     * After an update for `$commitSha` threw: if the read model's head is already that commit,
     * one step of the update was saved, so the head goes back to the commit's parent and the
     * catch-up replays the whole commit (each refresh recomputes its rows). False when the
     * head cannot be read or moved; the read model is then built again.
     */
    private function rewindReadModelHead(string $commitSha): bool
    {
        try {
            $pdo = $this->readModelPdo();
            if ($pdo->query("SELECT value FROM metadata WHERE key = 'repository_head'")->fetchColumn() !== $commitSha) {
                return true;
            }
            $parent = trim($this->runGitCommand(['rev-parse', '--verify', $commitSha . '^'], 'Unable to read the parent commit'));
            if (preg_match('/^[0-9a-f]{40}$/D', $parent) !== 1) {
                return false;
            }
            $pdo->prepare("UPDATE metadata SET value = :head WHERE key = 'repository_head'")->execute(['head' => $parent]);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * One log line whenever a targeted update gives way to a full rebuild inside the write, so
     * each cause can be found and fixed (see docs/plans/rebuild_triggers_checklist.md).
     */
    /** Says which write gave up on its targeted update and why: the rebuild log and the error log. */
    private function logRebuildFallback(string $update, string $reason, string $cause = 'update_failed'): void
    {
        error_log('Read model: ' . $update . ' fell back to a full rebuild: ' . $reason);
        (new \ForumRewrite\ReadModel\RebuildLog($this->databasePath))->fallback($update, $cause, $reason);
    }

    /** Why the read model cannot take a targeted update, or null when it can. */
    private function readModelNotCurrentReason(): ?string
    {
        if (!is_file($this->databasePath)) return 'no read model';
        if ($this->staleMarker()->exists()) return self::STALE_MARKER_PRESENT;
        try {
            $metadata = (new ReadModelConnection($this->databasePath))->open()->query('SELECT key, value FROM metadata')->fetchAll(\PDO::FETCH_KEY_PAIR);
        } catch (\Throwable $error) {
            return 'metadata unreadable: ' . $error->getMessage();
        }
        if (!ReadModelMetadata::hasExpectedSchemaIdentity($metadata)) return 'schema differs';
        if (($metadata['repository_root'] ?? null) !== $this->repositoryRoot) return 'repository root differs';

        return null;
    }

    protected function canIncrementallyUpdateReadModel(): bool
    {
        if (!is_file($this->databasePath) || $this->staleMarker()->exists()) {
            return false;
        }

        try {
            $pdo = (new ReadModelConnection($this->databasePath))->open();
            $metadata = [];
            foreach ($pdo->query('SELECT key, value FROM metadata')->fetchAll() as $row) {
                if (!is_array($row) || !isset($row['key'], $row['value'])) {
                    continue;
                }

                $metadata[(string) $row['key']] = (string) $row['value'];
            }

            return ReadModelMetadata::hasExpectedSchemaIdentity($metadata)
                && ($metadata['repository_root'] ?? null) === $this->repositoryRoot;
        } catch (\Throwable) {
            return false;
        }
    }

    protected function incrementalReadModelUpdater(): IncrementalReadModelUpdater
    {
        return new IncrementalReadModelUpdater($this->databasePath(), $this->repositoryRoot());
    }

    protected function repositoryRoot(): string
    {
        return $this->repositoryRoot;
    }

    protected function databasePath(): string
    {
        return $this->databasePath;
    }

    private function approvalContext(string $actorId, string $targetId, string $threadId, string $parentId): array
    {
        // An approval is decided on a current read model. Commits it has not seen are caught
        // up first (never a build); what still needs a build refuses below.
        if (is_file($this->databasePath)) {
            $this->bringReadModelToHead('approval check');
        }
        if (!is_file($this->databasePath) || $this->staleMarker()->exists()) {
            throw new RuntimeException('Approval state is stale. Refresh or rebuild the read model before retrying.');
        }
        $pdo = $this->readModelPdo();
        $metadata = ReadModelMetadata::readMetadata($pdo);
        if (!ReadModelMetadata::hasExpectedSchemaIdentity($metadata)
            || realpath($metadata['repository_root'] ?? '') !== realpath($this->repositoryRoot)
            || ($metadata['repository_head'] ?? '') !== ReadModelMetadata::repositoryHead($this->repositoryRoot)) {
            throw new RuntimeException('Approval state is stale. Refresh or rebuild the read model before retrying.');
        }
        $context = (new ApprovalPolicy($pdo, $this->repositoryRoot))->evaluate($actorId, $targetId);
        ApprovalPolicy::assertAllowed($context);
        if ($context['target_thread_id'] !== $threadId || $context['target_post_id'] !== $parentId) {
            throw new RuntimeException('Approval target bootstrap thread is invalid.');
        }
        return $context;
    }

    /**
     * Approval changes how this person's posts count, so every thread they posted in is baked again,
     * and so is the board, whose campaign rows show those counts.
     */
    private function invalidateThreadsAuthoredBy(string $profileSlug): void
    {
        $query = $this->readModelPdo()->prepare('SELECT DISTINCT posts.thread_id FROM posts
            JOIN profiles ON profiles.identity_id = posts.author_identity_id WHERE profiles.profile_slug = ?');
        $query->execute([$profileSlug]);
        $this->invalidator()->invalidateThreads(array_map('strval', $query->fetchAll(\PDO::FETCH_COLUMN)));
        $this->invalidator()->invalidateBoardPages();
    }

    private function readModelPdo(): \PDO
    {
        return (new ReadModelConnection($this->databasePath))->open();
    }

    /** Verified totals depend on the cutoff throughout, so a moved cutoff leaves them to a worker's rebuild. */
    private function syncReadModelAfterAttributionCutoffWrite(string $commitSha): void
    {
        $this->handOffReadModelUpdate('attribution cutoff update', 'verified totals depend on the cutoff throughout', 'no_targeted_path', $commitSha);
    }

    private function syncReadModelAfterFeatureFlagWrite(
        string $key,
        bool $value,
        string $recordPath,
        string $commitSha,
        ?string $operatorIdentityId = null,
        ?string $actionPath = null,
        ?string $createdAt = null,
    ): void
    {
        $cutoffChanged = false;
        if ($key === FeatureFlagRegistry::VERIFIED_ATTRIBUTION && $this->canIncrementallyUpdateReadModel()) {
            // The first switch-on sets the cutoff, which verified totals depend on.
            $cutoffChanged = VerifiedAttribution::storedCutoff($this->readModelPdo()) !== VerifiedAttribution::resolveCutoff($this->repositoryRoot);
        }
        if ($cutoffChanged || !$this->canIncrementallyUpdateReadModel()) {
            // The worker's catch-up or rebuild replays feature-flag activity from git history
            // too (see FeatureFlagActivity), so it already covers this write - don't also
            // insert the activity row below, or it would be duplicated.
            $cutoffChanged
                ? $this->handOffReadModelUpdate('feature flag update', 'the attribution cutoff changed', 'no_targeted_path', $commitSha)
                : $this->handOffReadModelUpdate('feature flag update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);

            return;
        }

        $pdo = $this->readModelPdo();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO activity (
                    created_at, kind, record_family, action_key, post_id, thread_id, label, board_tags_json,
                    author_identity_id, author_profile_slug, author_username_token, author_label, author_is_approved,
                    source_path, source_commit_sha
                 ) VALUES (
                    :created_at, :kind, :record_family, :action_key, NULL, NULL, :label, :board_tags_json,
                    :author_identity_id, :author_profile_slug, :author_username_token, :author_label, :author_is_approved,
                    :source_path, :source_commit_sha
                 )'
            );
            $author = $this->featureFlagActivityAuthor($operatorIdentityId);
            $stmt->execute([
                'created_at' => $createdAt ?? $this->canonicalTimestampNow(),
                'kind' => 'site_feature_flag',
                'record_family' => 'instance_feature_flags',
                'action_key' => ($actionPath ?? $recordPath) . '@' . $commitSha,
                'label' => 'Set feature flag ' . $key . '=' . ($value ? 'true' : 'false'),
                'board_tags_json' => '["site"]',
                'author_identity_id' => $operatorIdentityId,
                'author_profile_slug' => $author['profile_slug'],
                'author_username_token' => $author['username_token'],
                'author_label' => $author['label'],
                'author_is_approved' => $author['is_approved'],
                'source_path' => $actionPath ?? $recordPath,
                'source_commit_sha' => $commitSha,
            ]);

            if ($key === FeatureFlagRegistry::VERIFIED_ATTRIBUTION) {
                VerifiedAttribution::apply($pdo, $this->featureFlags->withSiteValues([$key => $value])->isEnabled($key));
            }
            $this->incrementalReadModelUpdater()->writeMetadata($pdo, $commitSha);
            $pdo->commit();
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }

        $this->staleMarker()->clear();
    }

    /** @return array{profile_slug:?string,username_token:?string,label:string,is_approved:int} */
    private function featureFlagActivityAuthor(?string $identityId): array
    {
        if ($identityId === null) {
            return ['profile_slug' => null, 'username_token' => null, 'label' => 'site configuration', 'is_approved' => 1];
        }
        $stmt = $this->readModelPdo()->prepare(
            'SELECT profile_slug, username_token, username, is_approved FROM profiles WHERE identity_id = :identity_id'
        );
        $stmt->execute(['identity_id' => $identityId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return ['profile_slug' => null, 'username_token' => null, 'label' => $identityId, 'is_approved' => 0];
        }

        return [
            'profile_slug' => $row['profile_slug'] !== null ? (string) $row['profile_slug'] : null,
            'username_token' => $row['username_token'] !== null ? (string) $row['username_token'] : null,
            'label' => (string) $row['username'],
            'is_approved' => (int) $row['is_approved'],
        ];
    }

    private function invalidateAccountHistory(array $context): void
    {
        $query = $this->readModelPdo()->prepare('SELECT profile_slug FROM profiles WHERE username_token = ?');
        $query->execute([$context['target_username']]);
        $this->invalidator()->invalidateAccountHistory($context['target_username'], $query->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function recoverAcceptedApproval(array $input, string $kind = 'direct'): ?array
    {
        $contents = (string) ($input['canonical_record'] ?? '');
        if ($contents === '' || !isset($input['post_id'], $input['record_path'], $input['author_identity_id'], $input['detached_signature'])) return null;
        $post = (new PostRecordParser())->parse($contents);
        $path = CanonicalPathResolver::datedPost($post->postId, $post->createdAt);
        if ($input['record_path'] !== $path || $input['post_id'] !== $post->postId || $input['author_identity_id'] !== $post->authorIdentityId
            || !is_file($this->repositoryRoot . '/' . $path)) return null;
        if (file_get_contents($this->repositoryRoot . '/' . $path) !== $contents
            || !is_file($this->repositoryRoot . '/' . $path . '.asc')
            || file_get_contents($this->repositoryRoot . '/' . $path . '.asc') !== $input['detached_signature']) return null;
        $receipt = ApprovalAcceptance::read($this->repositoryRoot, $path);
        if ($receipt === null || $receipt['kind'] !== $kind) return null;
        foreach ([$path, $path . '.asc', ...ApprovalAcceptance::existingPaths($this->repositoryRoot, $post->postId)] as $relative) {
            $bytes = (string) file_get_contents($this->repositoryRoot . '/' . $relative);
            if ($this->runGitCommand(['rev-parse', 'HEAD:' . $relative], 'Unable to verify accepted approval')
                !== $this->runGitCommand(['hash-object', '--', $relative], 'Unable to hash accepted approval')) return null;
        }
        $head = trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to inspect accepted approval'));
        try {
            $this->repairApprovalInReadModel($post, $head, 'approval recovery');
        } catch (\Throwable $error) {
            throw new RuntimeException('Approval already committed at ' . $head . ' but refresh failed. Retry refresh; do not approve again.', 0, $error);
        }
        $context = $receipt['context'];
        try {
            $this->invalidator()->invalidateApproval($context['target_profile_slug'], $context['target_thread_id'], $context['target_post_id'], $post->postId);
            $this->invalidateThreadsAuthoredBy($context['target_profile_slug']);
            $this->invalidateAccountHistory($context);
        } catch (\Throwable $error) {
            throw new RuntimeException('Approval already committed at ' . $head . ' but cached-view refresh failed. Retry refresh; do not approve again.', 0, $error);
        }
        if ($kind === 'invitation') {
            $invitation = (new InvitationRecordParser())->parse($contents);
            $entry = $this->invitationLedger()->find($invitation->invitationId);
            if ($entry === null || !isset($entry['recipients'][$post->authorIdentityId])
                || !$this->isApprovedIdentity($post->authorIdentityId)) {
                throw new RuntimeException('Invitation member access is unavailable.');
            }
            return ['status' => 'ok', 'recovered' => true, 'post_id' => $post->postId,
                'destination' => $entry['issued']->destination ?? '', 'commit_sha' => $head];
        }
        return ['status' => 'ok', 'recovered' => true, 'post_id' => $post->postId, 'thread_id' => $post->threadId,
            'profile_slug' => $receipt['context']['target_profile_slug'], 'record_path' => $path,
            'signature_path' => $path . '.asc', 'commit_sha' => $head];
    }

    /** Commit the grant, signature, and receipt together; discard incomplete writes on failure. */
    private function commitApprovalAcceptance(string $path, string $contents, ?string $signature, array $context, string $kind, string $message, ?string $expiresAt = null): array
    {
        $post = (new PostRecordParser())->parse($contents);
        $receiptPath = ApprovalAcceptance::path($post->postId);
        if (ApprovalAcceptance::existingPaths($this->repositoryRoot, $post->postId) !== []) throw new RuntimeException('Approval acceptance target already exists.');
        $acceptedAt = $this->canonicalTimestampNow();
        if ($expiresAt !== null && strtotime($expiresAt) <= strtotime($acceptedAt)) throw new RuntimeException('Invitation has expired.');
        $files = [$path => $contents, $receiptPath => ApprovalAcceptance::encode($contents, $context, $acceptedAt, $kind)];
        if ($signature !== null) $files[$path . '.asc'] = $signature;
        foreach ($files as $relative => $bytes) {
            if (file_exists($this->repositoryRoot . '/' . $relative) || is_link($this->repositoryRoot . '/' . $relative)) {
                throw new RuntimeException('Approval acceptance target already exists.');
            }
        }
        $before = trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to inspect acceptance base'));
        $written = [];
        try {
            foreach ($files as $relative => $bytes) {
                $written[] = $relative;
                $this->writeFile($relative, $bytes);
            }
            ApprovalAcceptance::read($this->repositoryRoot, $path);
            return $this->commitCanonicalWrite(array_keys($files), $message);
        } catch (\Throwable $error) {
            $after = trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to inspect acceptance outcome'));
            if ($after !== $before) {
                // Never remove a committed grant because subsequent reporting failed.
                foreach ($files as $relative => $bytes) {
                    if ($this->runGitCommand(['rev-parse', 'HEAD:' . $relative], 'Unable to verify committed acceptance')
                        !== $this->runGitCommand(['hash-object', '--', $relative], 'Unable to hash committed acceptance')) throw $error;
                }
                return ['commit_sha' => $after, 'timings' => []];
            }
            if ($written !== []) {
                $this->runGitCommand(['reset', '-q', 'HEAD', '--', ...$written], 'Unable to unstage incomplete acceptance');
                foreach ($written as $relative) {
                    $file = $this->repositoryRoot . '/' . $relative;
                    if (is_file($file) && !unlink($file)) throw new RuntimeException('Unable to remove incomplete acceptance.', 0, $error);
                }
            }
            throw $error;
        }
    }

    /**
     * @param list<string> $relativePaths
     */
    private function commitCanonicalWrite(array $relativePaths, string $message): array
    {
        if (!is_dir($this->repositoryRoot . '/.git')) {
            throw new RuntimeException('Writable repository must be a git checkout before writes are allowed.');
        }

        $timings = [];
        $phaseStartedAt = hrtime(true);
        $this->runGitCommand(array_merge(['add', '--'], $relativePaths), 'Unable to stage canonical write');
        $timings['git_add'] = $this->elapsedMilliseconds($phaseStartedAt);
        $phaseStartedAt = hrtime(true);
        $this->runGitCommand([
            '-c', 'user.name=Forum Rewrite',
            '-c', 'user.email=forum-rewrite@example.invalid',
            'commit', '-m', $message,
        ], 'Unable to commit canonical write');
        $timings['git_commit'] = $this->elapsedMilliseconds($phaseStartedAt);
        $phaseStartedAt = hrtime(true);
        $commitSha = trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to read commit SHA'));
        $timings['git_rev_parse'] = $this->elapsedMilliseconds($phaseStartedAt);

        return [
            'commit_sha' => $commitSha,
            'timings' => $timings,
        ];
    }

    private function elapsedMilliseconds(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1000000, 1);
    }

    /**
     * @template T
     * @param array<string, float|int> $timings
     * @param callable(): T $callback
     * @return T
     */
    private function timePhase(array &$timings, string $phase, callable $callback): mixed
    {
        $startedAt = hrtime(true);
        try {
            return $callback();
        } finally {
            $timings[$phase] = $this->elapsedMilliseconds($startedAt);
        }
    }

    /**
     * @param array<string, float|int> $timings
     * @return array<string, float|int>
     */
    private function timingsWithTotal(array $timings, int $totalStartedAt): array
    {
        $timings['write_total'] = $this->elapsedMilliseconds($totalStartedAt);

        return $timings;
    }

    private function writeFile(string $relativePath, string $contents): void
    {
        \ForumRewrite\Host\HighTrafficSafety::beforeWrite($this->repositoryRoot, $this->databasePath, $relativePath, $contents);
        $path = $this->repositoryRoot . '/' . $relativePath;
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $bytes = file_put_contents($path, $contents);
        if ($bytes === false) {
            throw new RuntimeException('Unable to write canonical file: ' . $relativePath);
        }
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array{prepare_token:string,expires_at:string,canonical_sha256:string}
     */
    private function storePreparedPost(string $recordPath, string $canonicalRecord, array $metadata): array
    {
        $token = bin2hex(random_bytes(16));
        $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 600);
        $payload = array_merge($metadata, [
            'prepare_token' => $token,
            'record_path' => $recordPath,
            'canonical_sha256' => hash('sha256', $canonicalRecord),
            'canonical_record' => $canonicalRecord,
            'expires_at' => $expiresAt,
        ]);
        $directory = $this->preparedPostDirectory();
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        $bytes = file_put_contents(
            $directory . '/' . $token . '.json',
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n"
        );
        if ($bytes === false) {
            throw new RuntimeException('Unable to store prepared post.');
        }

        return [
            'prepare_token' => $token,
            'expires_at' => $expiresAt,
            'canonical_sha256' => hash('sha256', $canonicalRecord),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadPreparedPost(string $token): array
    {
        $path = $this->preparedPostPath($token);
        if (!is_file($path)) {
            throw new RuntimeException('Prepared post not found.');
        }

        $payload = json_decode((string) file_get_contents($path), true);
        if (!is_array($payload)) {
            throw new RuntimeException('Prepared post is invalid.');
        }

        return $payload;
    }

    private function deletePreparedPost(string $token): void
    {
        $path = $this->preparedPostPath($token);
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Unable to delete prepared post.');
        }
    }

    private function preparedPostPath(string $token): string
    {
        return $this->preparedPostDirectory() . '/' . $token . '.json';
    }

    private function preparedPostDirectory(): string
    {
        return dirname($this->databasePath) . '/prepared-posts';
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $prepared
     */
    private function requirePreparedMatch(array $input, array $prepared, string $field): string
    {
        $submitted = (string) ($input[$field] ?? '');
        $expected = (string) ($prepared[$field] ?? '');
        if ($submitted === '' || $submitted !== $expected) {
            throw new RuntimeException('Prepared post ' . $field . ' mismatch.');
        }

        return $submitted;
    }

    private function postTargetExists(string $postId): bool
    {
        if ((\ForumRewrite\Canonical\LabelRemoval::read($this->repositoryRoot, $postId)['operation'] ?? null) === 'delete') return true;
        foreach (CanonicalPathResolver::postCandidates($postId) as $candidate) {
            if (is_file($this->repositoryRoot . '/' . $candidate) || is_file($this->repositoryRoot . '/' . $candidate . '.asc')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{string,string}
     */
    private function publicKeyForIdentity(string $authorIdentityId): array
    {
        $fingerprintLower = substr($authorIdentityId, strlen('openpgp:'));
        $identity = $this->canonicalRepository->loadIdentity(CanonicalPathResolver::identity($fingerprintLower));
        $publicKeyPath = CanonicalPathResolver::publicKey($identity->signerFingerprint);
        if (!is_file($this->repositoryRoot . '/' . $publicKeyPath)) {
            throw new RuntimeException('author_identity_id does not resolve to a stored public key.');
        }

        $publicKey = $this->canonicalRepository->loadPublicKey($publicKeyPath);

        return [$publicKey->armoredKey, $identity->signerFingerprint];
    }

    private function assertWritableRepository(): void
    {
        if (str_contains($this->repositoryRoot, '/tests/fixtures/')) {
            throw new RuntimeException('Write APIs are disabled against the committed fixture repository. Initialize a local writable copy and set FORUM_REPOSITORY_ROOT.');
        }
    }

    private function invalidator(): StaticArtifactInvalidator
    {
        return new StaticArtifactInvalidator($this->artifactRoot, ...$this->additionalArtifactRoots);
    }

    private function staleMarker(): ReadModelStaleMarker
    {
        return new ReadModelStaleMarker($this->databasePath);
    }

    private function executionLock(): ExecutionLock
    {
        return new ExecutionLock(dirname($this->databasePath) . '/forum-rewrite.lock');
    }

    /**
     * @param callable(): array<string, mixed> $callback
     * @return array<string, mixed>
     */
    /**
     * @param bool $refreshThreadPage true for writes that add or change a post: once the
     *        lock is released, high-traffic mode re-renders that post's thread page.
     */
    private function withTimedWriteLock(callable $callback, bool $refreshThreadPage = false): array
    {
        $this->readModelUpdatePending = false;
        $this->caughtUpInWrite = [];
        $pendingWrites = new PendingWriteUpdate($this->repositoryRoot, $this->databasePath);
        $caughtUp = null;
        $locked = $this->executionLock()->withExclusiveLockTimed(function () use ($callback, $pendingWrites, &$caughtUp): array {
            // Earlier writes that left their update to a worker: catch up first when their
            // files allow it, so this write reads and updates a current read model.
            if ($this->staleMarker()->exists()) {
                $pending = $pendingWrites->pending();
                $caughtUp = $pendingWrites->catchUp(null, false) ? $pending : null;
            }
            (new SignedPostTransaction($this->repositoryRoot))->recover();
            $this->recoverSignedReactionWrites();
            return \ForumRewrite\Support\PublicationLock::withLock($this->repositoryRoot,$callback);
        });
        $result = $locked['result'];
        // After the lock, so other writers are not held up: pages saved while it was behind.
        $pendingWrites->refreshPages($caughtUp);
        foreach ($this->caughtUpInWrite as $caughtUpLater) {
            $pendingWrites->refreshPages($caughtUpLater);
        }
        // Still waiting only if the marker is still there: the write may have caught up itself.
        if ($this->readModelUpdatePending && $this->staleMarker()->exists()) {
            $result['read_model_update'] = 'pending';
        }
        if (($result['commit_sha'] ?? null) !== null && $this->enqueueOfflineSnapshotPublication !== null) {
            try {
                ($this->enqueueOfflineSnapshotPublication)();
            } catch (\Throwable) {
                error_log('Offline snapshot publication enqueue failed after a successful write.');
            }
        }
        $timings = isset($result['timings']) && is_array($result['timings'])
            ? $result['timings']
            : [];
        if ($refreshThreadPage && ($result['status'] ?? null) === 'ok' && is_string($result['thread_id'] ?? null)) {
            // After the lock: the read model has the post, and other writers are not held up.
            $refreshStartedAt = hrtime(true);
            $outcome = \ForumRewrite\Host\HighTrafficSafety::afterPost($this->repositoryRoot, $this->databasePath, $result['thread_id']);
            if ($outcome !== 'inactive') {
                $timings['high_traffic_refresh'] = $this->elapsedMilliseconds($refreshStartedAt);
            }
        }
        if ($refreshThreadPage && $this->onPostPublished !== null && ($result['status'] ?? null) === 'ok' && is_string($result['post_id'] ?? null)
            && empty($result['already_posted']) && empty($result['already_applied']) && empty($result['existing'])) {
            // After the lock, like the refresh above: push notices for the new post (PushNotices).
            try {
                ($this->onPostPublished)($result['post_id']);
            } catch (\Throwable $error) {
                error_log('Push notice after a successful write failed: ' . $error->getMessage());
            }
        }
        $result['timings'] = array_merge($locked['timings'], $timings);

        return $result;
    }

    /**
     * @param list<string> $args
     */
    private function runGitCommand(array $args, string $failureMessage): string
    {
        $command = 'git';
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }

        $output = [];
        $exitCode = 0;
        exec('cd ' . escapeshellarg($this->repositoryRoot) . ' && ' . $command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException($failureMessage . ': ' . implode("\n", $output));
        }

        return implode("\n", $output);
    }

    private function generateRecordId(string $prefix): string
    {
        return sprintf('%s-%s-%s', $prefix, gmdate('YmdHis'), substr(bin2hex(random_bytes(4)), 0, 8));
    }

    private function mintThreadPostId(bool $isQdbQuote): string
    {
        if (!$isQdbQuote) {
            return $this->generateRecordId('thread');
        }

        return QdbQuoteNumbers::mint(gmdate('YmdHis'), QdbQuoteNumbers::nextAvailable($this->readModelPdo()));
    }

    /**
     * A retried anonymous submission keeps one post ID, so a lost response cannot publish twice.
     * The ID holds no date: the server alone decides when a post was created.
     *
     * @param array<string, mixed> $input
     */
    private function composeAttemptPostId(string $prefix, array $input): ?string
    {
        $attempt = $input['compose_attempt'] ?? null;
        if ($attempt === null) {
            return null;
        }
        if (!is_string($attempt) || preg_match('/^[a-f0-9]{32}$/D', $attempt) !== 1) {
            throw new ComposeAttemptRetired('Invalid compose attempt.', is_string($attempt) ? $attempt : '');
        }
        $postId = $prefix . '-' . $attempt;
        if ((\ForumRewrite\Canonical\AcceptedRemoval::read($this->repositoryRoot, $postId)['operation'] ?? null) === 'delete'
            || (\ForumRewrite\Canonical\LabelRemoval::read($this->repositoryRoot, $postId)['operation'] ?? null) === 'delete') {
            throw new ComposeAttemptRetired('An earlier send of this post was removed. Post again to publish it as a new post.', $attempt);
        }

        return $postId;
    }

    /** An earlier try's time keeps the retried record byte-identical. */
    private function composeAttemptCreatedAt(string $postId): ?string
    {
        $path = $this->repositoryRoot . '/' . CanonicalPathResolver::post($postId);
        if (!is_file($path)) {
            return null;
        }
        try {
            return (new PostRecordParser())->parse((string) file_get_contents($path))->createdAt;
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null the published result, or null when the record still has to be committed
     */
    private function replayComposeAttempt(PostRecord $record, string $recordPath, string $contents): ?array
    {
        $path = $this->repositoryRoot . '/' . $recordPath;
        if (!is_file($path)) {
            return null;
        }
        // A commit that failed or died leaves the file behind; committing it now finishes that try.
        $committed = trim($this->runGitCommand(['status', '--porcelain', '--', $recordPath], 'Unable to inspect compose submission')) === '';
        if (!$committed && $this->composeAttemptCreatedAt($record->postId) === null) {
            return null;
        }
        if (rtrim((string) file_get_contents($path), "\n") !== rtrim($contents, "\n")) {
            // Never stuck: the browser drops this ID and the next send publishes under a fresh one.
            throw new ComposeAttemptRetired(
                'This post does not match its earlier send. Post again to publish it as a new post.',
                substr($record->postId, strpos($record->postId, '-') + 1)
            );
        }
        if (!$committed) {
            return null;
        }

        $head = trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to read publication head'));
        $repair = $this->staleMarker()->exists() || !$this->readModelHasPost($record->postId);
        if ($repair) {
            $this->handOffReadModelUpdate('replayed compose attempt', 'read model stale or post not in it', 'no_targeted_path', $head, $record->threadId ?? $record->postId);
        }

        return [
            'status' => 'ok',
            'post_id' => $record->postId,
            'thread_id' => $record->threadId ?? $record->postId,
            'commit_sha' => $head,
            // Only a repair can mean the first request died before enqueueing the post.
            'fastmod_new_post' => $repair,
        ];
    }

    private function readModelHasPost(string $postId): bool
    {
        if (!is_file($this->databasePath)) {
            return false;
        }
        try {
            $query = $this->readModelPdo()->prepare('SELECT 1 FROM posts WHERE post_id = ?');
            $query->execute([$postId]);

            return $query->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Approve and reject are signed operator decisions on quotes; nothing else may write them. */
    private function assertQdbModerationTag(string $threadId, bool $signed, string $authorIdentityId): void
    {
        if (QdbQuoteNumbers::fromThreadId($threadId) === null) {
            throw new RuntimeException('Only quotes can be approved or rejected.');
        }
        if (!$signed || !ApprovalPolicy::isActiveOperator($this->repositoryRoot, $authorIdentityId)) {
            throw new RuntimeException('Only an operator signing in this browser can approve or reject quotes.');
        }
    }

    private function assertQdbQuoteAuthoring(): void
    {
        if (SiteProfileRegistry::active()['name'] !== 'qdb') {
            throw new RuntimeException('QDB quote authoring is available only on the QDB site.');
        }
    }

    private function canonicalTimestampNow(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    /**
     * @return list<string>
     */
    private function extractThreadLabelsFromBody(string $body): array
    {
        return $this->featureFlags->isEnabled(FeatureFlagRegistry::HASHTAG_SELF_TAGS_ENABLED)
            ? \ForumRewrite\Support\ThreadLabels::selfTags($body)
            : \ForumRewrite\Support\ThreadLabels::fromBody($body);
    }

    private function reactionJournalDirectory(): string
    {
        return dirname($this->databasePath) . '/signed-reaction-writes-' . substr(hash('sha256', $this->repositoryRoot), 0, 16);
    }

    private function atomicReactionFile(string $path, string $bytes, int $mode = 0600): void
    {
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
        $temporary = tempnam(dirname($path), '.reaction-');
        if ($temporary === false) throw new RuntimeException('Unable to stage reaction file.');
        try {
            if (file_put_contents($temporary, $bytes) !== strlen($bytes) || !chmod($temporary, $mode) || !rename($temporary, $path)) {
                throw new RuntimeException('Unable to publish reaction file.');
            }
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
    }

    private function beginSignedReactionWrite(array $signed): void
    {
        $this->atomicReactionFile($this->reactionJournalDirectory() . '/' . hash('sha256', $signed[0]) . '.json',
            json_encode($signed, JSON_THROW_ON_ERROR));
    }

    private function finishSignedReactionWrite(string $path): void
    {
        $journal = $this->reactionJournalDirectory() . '/' . hash('sha256', $path) . '.json';
        if (is_file($journal) && !unlink($journal)) throw new RuntimeException('Unable to finish reaction journal.');
    }

    private function writeSignedReactionPair(array $signed): void
    {
        \ForumRewrite\Host\HighTrafficSafety::beforeWrite($this->repositoryRoot, $this->databasePath, $signed[0], $signed[1]);
        // Publish the signature first: a crash must never leave a new apparently unsigned vote.
        $files = [$signed[0] . '.asc' => $signed[2], $signed[0] => $signed[1]];
        if (isset($signed[3])) {
            $files = [$signed[0] . RecordReceipt::SUFFIX => $signed[3]] + $files;
        }
        foreach ($files as $relative => $bytes) {
            $path = $this->repositoryRoot . '/' . $relative;
            if (file_exists($path)) {
                if (file_get_contents($path) !== $bytes) throw new RuntimeException('Reaction recovery collision: ' . $relative);
                continue;
            }
            $this->atomicReactionFile($path, $bytes, 0644);
        }
    }

    private function recoverReactionDerivedState(): void
    {
        if ($this->staleMarker()->exists()) {
            // Already marked: a worker brings the read model up to date. Make sure one is asked.
            $this->requestReadModelWorker();
        }
    }

    private function recoverSignedReactionWrites(): void
    {
        foreach (glob($this->reactionJournalDirectory() . '/*.json') ?: [] as $journal) {
            $signed = json_decode((string) file_get_contents($journal), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($signed) || !in_array(count($signed), [3, 4], true) || !is_string($signed[0] ?? null)
                || (isset($signed[3]) && RecordReceipt::parse((string) $signed[3]) === null)
                || !preg_match('#^records/(thread-labels|post-reactions)/[A-Za-z0-9_-]+\.txt$#D', $signed[0])) {
                throw new RuntimeException('Invalid reaction recovery journal.');
            }
            $record = str_starts_with($signed[0], 'records/thread-labels/')
                ? (new ThreadLabelRecordParser())->parse($signed[1]) : (new PostReactionRecordParser())->parse($signed[1]);
            if (basename($signed[0]) !== $record->recordId . '.txt') throw new RuntimeException('Reaction recovery path mismatch.');
            [$key, $fingerprint] = $this->publicKeyForIdentity($record->authorIdentityId ?? '');
            if (!$this->signatureVerifier->verifyDetached($key, $signed[1], $signed[2], $fingerprint)['ok']) {
                throw new RuntimeException('Reaction recovery signature is invalid.');
            }
            $this->writeSignedReactionPair($signed);
            $paths = $this->signedReactionPaths($signed);
            $dirty = trim($this->runGitCommand(array_merge(['status', '--porcelain', '--'], $paths), 'Unable to inspect reaction recovery'));
            $head = $dirty === ''
                ? trim($this->runGitCommand(['rev-parse', 'HEAD'], 'Unable to read commit SHA'))
                : $this->commitCanonicalWrite($paths, 'Recover signed reaction ' . $record->recordId)['commit_sha'];
            $this->handOffReadModelUpdate('signed reaction recovery', 'recovered reaction not in the read model', 'no_targeted_path', $head);
            $this->finishSignedReactionWrite($signed[0]);
        }
    }

    private function signedReactionInput(string $kind, array $input, string $target, string $tag, string $author): ?array
    {
        if (!array_key_exists('canonical_record', $input) && !array_key_exists('detached_signature', $input) && !array_key_exists('prepare_token', $input)) {
            return null;
        }
        $contents = (string) ($input['canonical_record'] ?? '');
        $signature = (string) ($input['detached_signature'] ?? '');
        if ($contents === '' || $signature === '' || strlen($contents) > 4096 || strlen($signature) > 16384) {
            throw new RuntimeException('A complete signed reaction record and signature are required.');
        }
        $record = $kind === 'thread' ? (new ThreadLabelRecordParser())->parse($contents) : (new PostReactionRecordParser())->parse($contents);
        $prefix = $kind === 'thread' ? 'thread-label' : 'post-reaction';
        if (!preg_match('/^' . $prefix . '-[a-zA-Z0-9][a-zA-Z0-9_-]{0,100}$/D', $record->recordId)) {
            throw new RuntimeException('Invalid signed reaction record identifier.');
        }
        // A post mark may carry Action-At with milliseconds, within Created-At's second, so
        // two taps in one second keep their order; it cannot move a mark to another time.
        $actionAt = $kind === 'post' ? $record->actionAt : null;
        if ($actionAt !== null && substr($actionAt, 0, 19) !== substr($record->createdAt, 0, 19)) {
            throw new RuntimeException('Signed reaction Action-At must fall in the same second as Created-At.');
        }
        $expected = ReactionRecordParser::build($kind, $record->recordId, $record->createdAt, $target, [$tag], $author, $actionAt);
        if ($contents !== $expected
            && $contents !== LegacyReactionHeaders::signedClientRecord($kind, $record->recordId, $record->createdAt, $target, $tag, $author)) {
            throw new RuntimeException('Signed reaction must match the requested author, target, and tag exactly.');
        }
        [$key, $fingerprint] = $this->publicKeyForIdentity($author);
        $verification = $this->signatureVerifier->verifyDetached($key, $contents, $signature, $fingerprint);
        if (!$verification['ok']) {
            throw new RuntimeException('Detached signature verification failed: ' . $verification['status']);
        }
        $path = $kind === 'thread' ? CanonicalPathResolver::threadLabel($record->recordId) : CanonicalPathResolver::postReaction($record->recordId);
        // A retracted or deleted like stays gone: its signed bytes are public in history, so a
        // replay must not write it back. A new like needs a new Record-ID.
        foreach ([AcceptedRetraction::path($record->recordId), \ForumRewrite\Canonical\LabelRemoval::path($record->recordId)] as $receipt) {
            if (file_exists($this->repositoryRoot . '/' . $receipt)) {
                throw new RuntimeException('This reaction was retracted and cannot be restored. Like again to add a new one.');
            }
        }
        if (isset($input['prepare_token'])) {
            $token = $this->requireHexToken((string) $input['prepare_token'], 'prepare_token');
            $prepared = $this->loadPreparedPost($token);
            if (($prepared['kind'] ?? '') !== 'reaction-' . $kind
                || ($prepared['canonical_record'] ?? '') !== $contents
                || ($prepared['author_identity_id'] ?? '') !== $author
                || strtotime((string) ($prepared['expires_at'] ?? '')) < time()) {
                throw new RuntimeException('Prepared reaction is expired or does not match this action.');
            }
        }

        foreach ([$path => $contents, $path . '.asc' => $signature] as $candidate => $bytes) {
            if (file_exists($this->repositoryRoot . '/' . $candidate)
                && file_get_contents($this->repositoryRoot . '/' . $candidate) !== $bytes) {
                throw new RuntimeException('Signed reaction record identifier collision.');
            }
        }
        // A skewed clock is accepted as signed; the receipt records when it arrived.
        if (!isset($input['prepare_token']) && RecordReceipt::isSkewed($record->createdAt, time(), self::SIGNED_REACTION_CLOCK_WINDOW)) {
            return [$path, $contents, $signature, RecordReceipt::forWrite($this->repositoryRoot, $path, time())];
        }
        return [$path, $contents, $signature];
    }

    /**
     * Repository paths a signed reaction write commits.
     *
     * @param array{0:string,1:string,2:string,3?:string} $signed
     * @return list<string>
     */
    private function signedReactionPaths(array $signed): array
    {
        return isset($signed[3])
            ? [$signed[0], $signed[0] . '.asc', $signed[0] . RecordReceipt::SUFFIX]
            : [$signed[0], $signed[0] . '.asc'];
    }

    /**
     * Builds a unified-format reaction record in its family directory.
     *
     * @param list<string> $tags
     * @return array{string,string}
     */
    private function buildReactionRecord(string $kind, string $targetId, array $tags, ?string $authorIdentityId, string $createdAt, ?string $actionAt = null, ?string $intentId = null, ?string $sourcePostId = null, ?string $sourcePostSha256 = null): array
    {
        $thread = $kind === ReactionRecordParser::THREAD;
        $recordId = $this->generateRecordId($thread ? 'thread-label' : 'post-reaction');
        $contents = ReactionRecordParser::build($kind, $recordId, $createdAt, $targetId, $tags, $authorIdentityId,
            $actionAt, $intentId, $sourcePostId, $sourcePostSha256);

        $thread ? (new ThreadLabelRecordParser())->parse($contents) : (new PostReactionRecordParser())->parse($contents);

        return [
            $thread ? CanonicalPathResolver::threadLabel($recordId) : CanonicalPathResolver::postReaction($recordId),
            $contents,
        ];
    }

    /**
     * @return array{string,string}
     */
    private function buildThreadSubjectRecord(
        string $threadId,
        string $subject,
        string $createdAt,
        ?string $authorIdentityId = null,
        ?string $sourcePostId = null,
        ?string $sourcePostSha256 = null,
        string $reason = 'Fetched title for bare media-embed URL',
    ): array {
        $recordId = $this->generateRecordId('thread-subject');
        $subject = trim(str_replace(["\r\n", "\r", "\n"], ' ', $subject));
        $contents = "Record-ID: {$recordId}\n"
            . "Created-At: {$createdAt}\n"
            . "Thread-ID: {$threadId}\n"
            . "Operation: set\n"
            . "Subject: {$subject}\n"
            . ($authorIdentityId !== null ? "Author-Identity-ID: {$authorIdentityId}\n" : '')
            . ($sourcePostId !== null ? "Source-Post-ID: {$sourcePostId}\nSource-Post-SHA256: {$sourcePostSha256}\n" : '')
            . "Reason: {$reason}\n"
            . "\n";

        (new ThreadSubjectRecordParser())->parse($contents);

        return [
            CanonicalPathResolver::threadSubject($recordId),
            $contents,
        ];
    }

    /**
     * The authored thread-subject record a reply's `title:` line produces, or null when
     * the reply has no usable directive or its author lacks authority. The reply itself
     * is never changed or rejected by this decision.
     *
     * @return array{string,string}|null [record path, contents]
     */
    private function titleDirectiveRecord(string $threadId, string $replyPostId, string $replyContents, string $body, ?string $authorIdentityId, string $createdAt): ?array
    {
        if ($authorIdentityId === null || !$this->featureFlags->isEnabled(FeatureFlagRegistry::TITLE_DIRECTIVE_ENABLED)) {
            return null;
        }
        $title = TitleDirective::extract($body);
        if ($title === null) {
            return null;
        }
        try {
            $title = $this->normalizeAuthoredLine($title, 'title');
        } catch (RuntimeException) {
            return null;
        }
        if ($title === '') {
            return null;
        }
        try {
            $root = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($threadId));
        } catch (\ForumRewrite\Canonical\CanonicalRecordParseException | RuntimeException) {
            return null;
        }
        if (!TitleDirectiveAuthority::allows($this->repositoryRoot, $this->readModelPdo(), $root, $authorIdentityId, $this->featureFlags)) {
            return null;
        }

        return $this->buildThreadSubjectRecord($threadId, $title, $createdAt, $authorIdentityId, $replyPostId, hash('sha256', $replyContents), TitleDirective::REASON);
    }

    /**
     * The post-author record a signed reply's `author:` line produces, or null when the reply
     * has no usable directive, its author is not an operator, the replied-to post was signed
     * by someone, or the name has no approved account. The reply itself is never changed or
     * rejected by this decision.
     *
     * @return array{string,string}|null [record path, contents]
     */
    private function postAuthorDirectiveRecord(?string $targetPostId, string $replyPostId, string $replyContents, string $body, ?string $authorIdentityId, string $createdAt): ?array
    {
        if ($targetPostId === null || $authorIdentityId === null) {
            return null;
        }
        $username = PostAuthorDirective::extract($body);
        if ($username === null || !PostAuthorDirectiveAuthority::allows($this->repositoryRoot, $authorIdentityId, $this->featureFlags)) {
            return null;
        }
        $pdo = $this->readModelPdo();
        if (!PostAuthorState::eligibleTarget($this->repositoryRoot, $pdo, $targetPostId)) {
            return null;
        }
        $assigned = $this->approvedIdentityForUsername($pdo, $username);
        if ($assigned === null) {
            return null;
        }

        $recordId = $this->generateRecordId('post-author');
        $contents = "Record-ID: {$recordId}\n"
            . "Created-At: {$createdAt}\n"
            . "Target-Post-ID: {$targetPostId}\n"
            . "Assigned-Identity-ID: {$assigned}\n"
            . "Assigned-Username: {$username}\n"
            . "Author-Identity-ID: {$authorIdentityId}\n"
            . "Source-Post-ID: {$replyPostId}\n"
            . 'Source-Post-SHA256: ' . hash('sha256', $replyContents) . "\n"
            . 'Reason: ' . PostAuthorDirective::REASON . "\n"
            . "\n";
        (new PostAuthorRecordParser())->parse($contents);

        return [CanonicalPathResolver::postAuthor($recordId), $contents];
    }

    /** The approved, unretired account a name routes to; when the routed key is not one, the first such key with that name. */
    private function approvedIdentityForUsername(PDO $pdo, string $username): ?string
    {
        $stmt = $pdo->prepare(
            'SELECT profiles.identity_id FROM profiles
             LEFT JOIN username_routes ON username_routes.identity_id = profiles.identity_id
             WHERE profiles.username_token = :token AND profiles.is_approved = 1 AND profiles.retired_at IS NULL
             ORDER BY username_routes.identity_id IS NULL, profiles.identity_id
             LIMIT 1'
        );
        $stmt->execute(['token' => strtolower($username)]);
        $identityId = $stmt->fetchColumn();
        $stmt->closeCursor();

        return is_string($identityId) && $identityId !== '' ? $identityId : null;
    }

    /**
     * Applies a committed post-author record to the read model, falling back to a full
     * rebuild the way synchronizeThreadSubjectDerivedState does.
     */
    private function synchronizePostAuthorDerivedState(string $targetPostId, string $commitSha): void
    {
        if (!$this->canIncrementallyUpdateReadModel()) {
            $this->handOffReadModelUpdate('post author update', $this->readModelNotCurrentReason() ?? 'read model not current', 'not_current', $commitSha);

            return;
        }

        try {
            $this->incrementalReadModelUpdater()->applyPostAuthorWrite($targetPostId, $commitSha);
            $this->staleMarker()->clear();
        } catch (\Throwable $throwable) {
            $this->handOffReadModelUpdate('post author update', $throwable->getMessage(), 'update_failed', $commitSha);
        }
    }

    /**
     * A moved post changes its thread, its post page, both accounts' pages and every list
     * that shows authors. Moves are rare operator actions, so clear what a retraction clears.
     */
    private function invalidatePostAuthorArtifacts(): void
    {
        $this->invalidator()->invalidateAllGeneratedPresentation(false);
    }

    /** `#agent` marks an account as an agent, so it is accepted only on a key's account bootstrap post (AgentAccount). */
    private function isAgentTagOnBootstrapPost(string $value, string $postId): bool
    {
        if (ltrim(strtolower(trim($value)), '#') !== AgentAccount::TAG) {
            return false;
        }
        $statement = $this->readModelPdo()->prepare('SELECT 1 FROM profiles WHERE bootstrap_post_id = :post_id LIMIT 1');
        $statement->execute(['post_id' => $postId]);

        return $statement->fetchColumn() !== false;
    }

    private function normalizeThreadTag(string $value, bool $allowQdbCaptionTag = false): string
    {
        $tag = strtolower(trim($value));
        if (!TagScore::isScoredTag($tag)
            && !($allowQdbCaptionTag && $this->qdbVoteCaptionCatalog()->isActiveTag($tag))
            && !($allowQdbCaptionTag && in_array($tag, QdbModeration::TAGS, true))) {
            throw new RuntimeException('tag must be one of: ' . implode(', ', array_keys(TagScore::scoredTags())) . '. To add a topic label such as #prompt, reply to the thread with the hashtag in the body.');
        }

        return $tag;
    }

    /**
     * The tag when a tagset unlocks it for this post, null when it is an ordinary tag.
     * Throws when the tag is unlockable but this post's thread lacks the parent tag.
     */
    private function unlockedPostTag(string $value, PostRecord $post): ?string
    {
        $tag = strtolower(trim($value));
        $tagsets = Tagsets::forRepository($this->repositoryRoot);
        if (TagScore::isScoredTag($tag) || !$tagsets->isUnlockable($tag)
            || !FeatureFlagEvaluator::forRepository($this->repositoryRoot)->isEnabled(FeatureFlagRegistry::TAG_UNLOCKS_ENABLED)) {
            return null;
        }
        $target = $post->threadId === null ? Tagsets::TARGET_ROOT : Tagsets::TARGET_REPLY;
        if (!in_array($tag, $tagsets->unlockedFor($this->threadTagsForUnlocks($post->threadId ?? $post->postId), $target), true)) {
            throw new RuntimeException('tag ' . $tag . ' applies only to posts in threads tagged #'
                . implode(' or #', $tagsets->parentsOf($tag)) . '.');
        }

        return $tag;
    }

    /** @return list<string> the thread's authored board tags and labels, plus public Fastmod tags */
    private function threadTagsForUnlocks(string $threadId): array
    {
        $pdo = \ForumRewrite\Scoring\FastmodMetaRead::forApplication($this->readModelPdo(), dirname(__DIR__, 3), $this->repositoryRoot);
        $stmt = $pdo->prepare('SELECT board_tags_json, thread_labels_json FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!is_array($row)) {
            return [];
        }
        $tags = [];
        foreach (['board_tags_json', 'thread_labels_json'] as $column) {
            $decoded = json_decode((string) $row[$column], true);
            foreach (is_array($decoded) ? $decoded : [] as $tag) {
                $tags[] = strtolower((string) $tag);
            }
        }

        return array_values(array_unique($tags));
    }

    private function isQdbInstance(): bool
    {
        return SiteConfig::siteName() === 'qdb';
    }

    private function qdbVoteCaptionCatalog(): QdbVoteCaptionCatalog
    {
        return QdbVoteCaptionCatalog::forReadModel($this->databasePath);
    }

    private function isQdbCaptionTag(string $tag): bool
    {
        return $this->isQdbInstance() && $this->qdbVoteCaptionCatalog()->isKnownTag($tag);
    }

    private function hasQdbVoteFromIdentity(string $threadId, string $identityId): bool
    {
        $policy = new QdbVoteScoringPolicy($this->qdbVoteCaptionCatalog());
        foreach (glob($this->repositoryRoot . '/records/thread-labels/*.txt') ?: [] as $path) {
            try { $record = $this->canonicalRepository->loadThreadLabel('records/thread-labels/' . basename($path)); } catch (\ForumRewrite\Canonical\CanonicalRecordParseException) { continue; }
            if ($record->threadId !== $threadId || $record->authorIdentityId !== $identityId) {
                continue;
            }

            foreach ($record->labels as $label) {
                if ($policy->isVoteTag($label)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function requireFeatureFlagKey(string $key): string
    {
        $key = trim($key);
        $definition = (new FeatureFlagRegistry())->get($key);
        if ($definition === null) {
            throw new RuntimeException('unknown feature flag: ' . $key);
        }
        if (!$definition->siteMutable) {
            throw new RuntimeException('feature flag is not mutable from site content: ' . $key);
        }

        return $key;
    }

    private function requireBooleanValue(mixed $value, string $field): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if ($normalized === 'true') {
                return true;
            }
            if ($normalized === 'false') {
                return false;
            }
            if ($normalized === 'enabled') {
                return true;
            }
            if ($normalized === 'disabled') {
                return false;
            }
        }

        throw new RuntimeException($field . ' must be true or false.');
    }

    /**
     * @param array<string, bool> $values
     */
    private function buildFeatureFlagsRecord(array $values): string
    {
        ksort($values);
        $contents = "Schema: " . SiteFeatureFlagsRecordParser::SCHEMA . "\n"
            . 'Updated-At: ' . $this->canonicalTimestampNow() . "\n\n";
        foreach ($values as $key => $value) {
            $contents .= $key . ': ' . ($value ? 'true' : 'false') . "\n";
        }

        (new SiteFeatureFlagsRecordParser())->parse($contents);

        return $contents;
    }

    private function buildOperatorGrantRecord(string $recordId, string $createdAt, string $operatorIdentityId, string $targetIdentityId, string $targetUsername): string
    {
        $contents = "Record-ID: {$recordId}\n"
            . "Created-At: {$createdAt}\n"
            . "Operator-Identity-ID: {$operatorIdentityId}\n"
            . "Target-Identity-ID: {$targetIdentityId}\n"
            . "Target-Username: {$targetUsername}\n\n";
        (new OperatorGrantRecordParser())->parse($contents);

        return $contents;
    }

    private function buildFeatureFlagChangeRecord(string $recordId, string $createdAt, string $flagKey, bool $value, string $operatorIdentityId): string
    {
        $contents = "Record-ID: {$recordId}\n"
            . "Created-At: {$createdAt}\n"
            . "Flag-Key: {$flagKey}\n"
            . 'Value: ' . ($value ? 'true' : 'false') . "\n"
            . "Operator-Identity-ID: {$operatorIdentityId}\n\n";
        (new FeatureFlagChangeRecordParser())->parse($contents);

        return $contents;
    }

    private function buildAttributionCutoffRecord(string $recordId, string $createdAt, string $cutoffAt, string $operatorIdentityId): string
    {
        $contents = "Record-ID: {$recordId}\n"
            . "Created-At: {$createdAt}\n"
            . "Cutoff-At: {$cutoffAt}\n"
            . "Operator-Identity-ID: {$operatorIdentityId}\n\n";
        (new AttributionCutoffRecordParser())->parse($contents);

        return $contents;
    }

    /** Accepts RFC 3339 UTC or a browser datetime-local value read as UTC; a cutoff in the future is refused. */
    private function requireAttributionCutoffAt(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1) {
            $value .= ':00Z';
        }
        try {
            $cutoffAt = AttributionCutoffRecordParser::parseTimestamp($value, 'cutoff_at');
        } catch (\ForumRewrite\Canonical\CanonicalRecordParseException $exception) {
            throw new RuntimeException($exception->getMessage());
        }
        if ($cutoffAt > $this->canonicalTimestampNow()) {
            throw new RuntimeException('The attribution cutoff cannot be in the future.');
        }

        return $cutoffAt;
    }

    private function isApprovedIdentity(string $identityId): bool
    {
        KeyRetirement::assertActive($this->repositoryRoot, $identityId);
        $stmt = $this->readModelPdo()->prepare('SELECT is_approved FROM profiles WHERE identity_id = :identity_id');
        $stmt->execute(['identity_id' => $identityId]);
        $value = $stmt->fetchColumn();

        return ((int) $value) === 1;
    }

    private function hasThreadTagFromIdentity(string $threadId, string $tag, string $identityId): bool
    {
        foreach (glob($this->repositoryRoot . '/records/thread-labels/*.txt') ?: [] as $path) {
            $relativePath = 'records/thread-labels/' . basename($path);
            try { $record = $this->canonicalRepository->loadThreadLabel($relativePath); } catch (\ForumRewrite\Canonical\CanonicalRecordParseException) { continue; }
            if ($record->threadId !== $threadId || $record->authorIdentityId !== $identityId) {
                continue;
            }

            if (in_array($tag, $record->labels, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $input */
    private function signedIntentId(array $input): ?string
    {
        return preg_match('/^Intent-ID: (\S+)$/m', (string) ($input['canonical_record'] ?? ''), $match) === 1 ? $match[1] : null;
    }

    /** With $intentId, matches only a record from that same offline intent (a replay). */
    private function hasPostTagFromIdentity(string $postId, string $tag, string $identityId, ?string $intentId = null): bool
    {
        if ($intentId === '') {
            return false;
        }
        foreach (glob($this->repositoryRoot . '/records/post-reactions/*.txt') ?: [] as $path) {
            $relativePath = 'records/post-reactions/' . basename($path);
            try { $record = $this->canonicalRepository->loadPostReaction($relativePath); } catch (\ForumRewrite\Canonical\CanonicalRecordParseException) { continue; }
            if ($record->postId !== $postId || $record->authorIdentityId !== $identityId) {
                continue;
            }

            if (in_array($tag, $record->tags, true) && ($intentId === null || $record->intentId === $intentId)) {
                return true;
            }
        }

        return false;
    }

    private function currentThreadScoreTotal(string $threadId): int
    {
        $stmt = $this->readModelPdo()->prepare('SELECT score_total FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            throw new RuntimeException('thread_id does not resolve to a known thread.');
        }

        return (int) $value;
    }

    private function currentThreadVoteCount(string $threadId): int
    {
        $stmt = $this->readModelPdo()->prepare('SELECT vote_count FROM threads WHERE root_post_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            throw new RuntimeException('thread_id does not resolve to a known thread.');
        }

        return (int) $value;
    }

    /**
     * @return array{post_score_total:int,approved_flag_count:int,is_hidden:bool}
     */
    private function currentPostReactionState(string $postId): array
    {
        $stmt = $this->readModelPdo()->prepare(
            'SELECT post_score_total, approved_flag_count, is_hidden
             FROM posts
             WHERE post_id = :post_id'
        );
        $stmt->execute(['post_id' => $postId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('post_id does not resolve to a known post.');
        }

        return [
            'post_score_total' => (int) $row['post_score_total'],
            'approved_flag_count' => (int) $row['approved_flag_count'],
            'is_hidden' => ((int) $row['is_hidden']) === 1,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{string,string,?string}
     */
    private function resolveBootstrapAnchor(array $input): array
    {
        $providedBootstrapPostId = trim((string) ($input['bootstrap_post_id'] ?? ''));
        if ($providedBootstrapPostId !== '') {
            $bootstrapPostId = $this->requireAsciiToken($providedBootstrapPostId, 'bootstrap_post_id');
            $bootstrapPost = $this->canonicalRepository->loadPost(CanonicalPathResolver::post($bootstrapPostId));

            return [$bootstrapPostId, $bootstrapPost->threadId ?? $bootstrapPost->postId, null];
        }

        $bootstrapPostId = $this->generateRecordId('bootstrap');
        $createdAt = $this->canonicalTimestampNow();
        $contents = "Post-ID: {$bootstrapPostId}\n"
            . "Created-At: {$createdAt}\n"
            . 'Board-Tags: ' . self::HIDDEN_BOOTSTRAP_BOARD_TAGS . "\n"
            . "Subject: account bootstrap\n"
            . "\nAutomatic account bootstrap anchor.\n";

        (new PostRecordParser())->parse($contents);
        $bootstrapPath = CanonicalPathResolver::datedPost($bootstrapPostId, $createdAt);
        $this->writeFile($bootstrapPath, $contents);

        return [$bootstrapPostId, $bootstrapPostId, $bootstrapPath];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function resolveAuthorIdentityId(array $input): ?string
    {
        $value = trim((string) ($input['author_identity_id'] ?? ''));
        if ($value === '') {
            return null;
        }

        return $this->requireOpenPgpIdentityId($value, 'author_identity_id');
    }

    private function requireOpenPgpIdentityId(string $value, string $field): string
    {
        $identityId = $this->requireAsciiToken($value, $field);
        if (!str_starts_with($identityId, 'openpgp:')) {
            throw new RuntimeException("{$field} must use the retained openpgp identity form.");
        }

        $fingerprint = substr($identityId, strlen('openpgp:'));
        if ($fingerprint === '' || preg_match('/[^a-f0-9]/', $fingerprint)) {
            throw new RuntimeException("{$field} must use a lowercase OpenPGP fingerprint.");
        }

        KeyRetirement::assertActive($this->repositoryRoot, $identityId);
        $identityPath = $this->repositoryRoot . '/' . CanonicalPathResolver::identity($fingerprint);
        if (!is_file($identityPath)) {
            throw new RuntimeException("{$field} does not resolve to a known identity.");
        }

        return $identityId;
    }

    /**
     * Reads the optional `theme` input, which writes the hidden `Theme:` header. Blank means
     * no header; a value that is not a theme name or `none` is rejected. Whether the theme
     * applies (site permission, author or operator) is decided on read by ThreadTheme.
     *
     * @param array<string, mixed> $input
     */
    private function normalizeTheme(array $input): ?string
    {
        $value = strtolower(trim((string) ($input['theme'] ?? '')));
        if ($value === '') {
            return null;
        }
        if (!\ForumRewrite\Canonical\PostRecordParser::isThemeValue($value)) {
            throw new RuntimeException('theme must be a theme name or none.');
        }

        return $value;
    }

    /**
     * Reads the optional `body_format` input. Blank means the caller's default; anything
     * other than markdown or plain is rejected rather than guessed.
     *
     * @param array<string, mixed> $input
     */
    private function normalizeBodyFormat(array $input, string $default): string
    {
        $value = strtolower(trim((string) ($input['body_format'] ?? '')));
        if ($value === '') {
            return $default;
        }
        if (!in_array($value, PostRecord::FORMATS, true)) {
            throw new RuntimeException('body_format must be markdown or plain.');
        }

        return $value;
    }

    /**
     * A JSON request may send board_tags as a list; join it like the string form.
     *
     * @param array<string, mixed> $input
     */
    private function boardTagsInput(array $input): string
    {
        $value = $input['board_tags'] ?? 'general';
        if (is_array($value)) {
            $value = implode(' ', array_filter($value, is_scalar(...)));
        }

        return is_scalar($value) ? (string) $value : 'general';
    }

    private function normalizeBoardTags(string $value): string
    {
        $normalized = strtolower(trim($value));
        // Commas, semicolons and # separate tags like spaces do ("prompt,community",
        // "#prompt #community"); read as nothing they ran tags together into one.
        $normalized = preg_replace('/[,;#]+/', ' ', $normalized) ?? '';
        $normalized = preg_replace('/[^a-z0-9\s-]+/', '', $normalized) ?? '';
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? '';
        $normalized = implode(' ', array_values(array_unique(explode(' ', trim($normalized)))));

        if (in_array('identity', explode(' ', $normalized), true)) {
            throw new RuntimeException('Identity protocol records require their dedicated endpoint.');
        }

        return $normalized !== '' ? $normalized : 'general';
    }

    private function normalizeEventDate(string $value, string $field = 'event_date'): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new RuntimeException($field . ' must use the format YYYY-MM-DD like 2026-11-01.');
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new RuntimeException($field . ' must be a valid calendar date.');
        }

        if ($date->format('Y-m-d') !== $value) {
            throw new RuntimeException($field . ' must be a valid calendar date.');
        }

        return $value;
    }

    /**
     * An end date equal to the start is a one-day event, so it is dropped rather than recorded.
     */
    private function normalizeEventEndDate(string $value, string $eventDate): string
    {
        $value = $this->normalizeEventDate($value, 'event_end_date');
        if ($value === '') {
            return '';
        }
        if ($eventDate === '') {
            throw new RuntimeException('event_end_date requires event_date.');
        }
        if ($value < $eventDate) {
            throw new RuntimeException('event_end_date must not be before event_date.');
        }

        return $value === $eventDate ? '' : $value;
    }

    private function normalizeEventTime(string $value, string $field = 'event_time'): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{2}:\d{2}$/', $value) !== 1) {
            throw new RuntimeException($field . ' must use 24-hour HH:MM format like 19:00.');
        }

        $time = \DateTimeImmutable::createFromFormat('!H:i', $value);
        if ($time === false || $time->format('H:i') !== $value) {
            throw new RuntimeException($field . ' must be a valid 24-hour time.');
        }

        return $value;
    }

    /** An end time needs a start time; one at or before the start means the next day. */
    private function normalizeEventEndTime(string $value, string $eventTime): string
    {
        $value = $this->normalizeEventTime($value, 'event_end_time');
        if ($value !== '' && $eventTime === '') {
            throw new RuntimeException('event_end_time requires event_time.');
        }

        return $value;
    }

    private function normalizeAsciiLine(string $value, string $field): string
    {
        $original = $value;
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        \ForumRewrite\Support\TextValidationException::ascii($original, $value, $field, false, "{$field} must be printable ASCII.");

        return $value;
    }

    private function normalizeAuthoredLine(string $value, string $field): string
    {
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT)) {
            return (new UnicodeTextPolicy($this->emojiAuthoredTextEnabled()))->normalizeLine($value, $field);
        }

        return $this->normalizeAsciiLine($value, $field);
    }

    private function requireAsciiToken(string $value, string $field): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/[^A-Za-z0-9._:-]/', $value)) {
            throw new RuntimeException("{$field} is required and must be an ASCII token.");
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    private function optionalOfflineActionAt(array $input): ?string
    {
        $value = trim((string) ($input['action_at'] ?? ''));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{3})?Z$/', $value) !== 1) {
            throw new RuntimeException('action_at must use RFC 3339 UTC format.');
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    private function optionalOfflineIntentId(array $input): ?string
    {
        $value = trim((string) ($input['intent_id'] ?? ''));
        if ($value === '') {
            return null;
        }

        return $this->requireAsciiToken($value, 'intent_id');
    }

    private function intentField(string $canonicalRecord, string $field): string
    {
        $pattern = '/^' . preg_quote($field, '/') . ': (.*)$/m';
        if (preg_match($pattern, $canonicalRecord, $matches) !== 1 || $matches[1] === '') {
            throw new RuntimeException('Signed offline intent is missing ' . $field . '.');
        }

        return $matches[1];
    }

    private function requireHexToken(string $value, string $field): string
    {
        $value = trim($value);
        if (!preg_match('/^[a-f0-9]{32}$/', $value)) {
            throw new RuntimeException("{$field} is required and must be a prepared post token.");
        }

        return $value;
    }

    private function requireInvitationHash(string $value): string
    {
        $value = strtolower(trim($value));
        if (preg_match('/^sha256:[a-f0-9]{64}$/', $value) !== 1) {
            throw new RuntimeException('verification_hash must be a lowercase sha256 hash.');
        }

        return $value;
    }

    private function requireInvitationId(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^invite-[a-z0-9]{16,64}$/', $value) !== 1) {
            throw new RuntimeException('invitation_id must be a canonical invitation ID.');
        }

        return $value;
    }

    private function invitationLedger(): InvitationLedger
    {
        $records = [];
        $receipts = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->repositoryRoot . '/records/posts', \FilesystemIterator::SKIP_DOTS)
        );
        $parser = new InvitationRecordParser();
        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.txt')) {
                continue;
            }
            $contents = file_get_contents($file->getPathname());
            if ($contents === false || !str_contains($contents, 'Board-Tags: identity invitation internal')) {
                continue;
            }
            $record = $parser->parse($contents);
            $records[] = $record;
            if ($record->action === 'redeem') {
                $path = substr($file->getPathname(), strlen($this->repositoryRoot) + 1);
                $receipts[$record->post->postId] = ApprovalAcceptance::read($this->repositoryRoot, $path);
            }
        }

        usort($records, static fn ($left, $right): int =>
            \ForumRewrite\Invitation\InvitationReplayOrder::key($left->post->createdAt, $left->post->body, $left->post->postId)
            <=> \ForumRewrite\Invitation\InvitationReplayOrder::key($right->post->createdAt, $right->post->body, $right->post->postId));
        return new InvitationLedger($records, $receipts);
    }

    private function requireInvitationExpiry(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value) !== 1 || strtotime($value) <= time()) {
            throw new RuntimeException('expires_at must be a future RFC 3339 UTC timestamp.');
        }

        return $value;
    }

    private function normalizeInvitationDestination(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!\ForumRewrite\Support\InternalDestination::isValid($value)) {
            throw new RuntimeException('destination must be an internal absolute path.');
        }

        return $value;
    }

    private function normalizeAsciiBody(string $value, string $field): string
    {
        $original = $value;
        $value = str_replace("\r\n", "\n", trim($value));
        if ($value === '') {
            throw new RuntimeException("{$field} is required.");
        }

        \ForumRewrite\Support\TextValidationException::ascii($original, $value, $field, true, "{$field} must be ASCII only.");

        return $value . "\n";
    }

    /**
     * @param array{ok:bool,fingerprint:?string,status:string,details:string,timings:array<string, float>,diagnostics:array{import_exit_code:?int,import_accepted:?bool,import_result_counts:?list<int>,import_debug_output:list<string>,gpg_import_started_at_epoch:?int,public_key_packet_inspection_exit_code:?int,public_key_creation_epoch:?int,public_key_creation_offset_seconds:?int,post_import_key_lookup_exit_code:?int,post_import_key_lookup_found:?bool,verification_exit_code:?int,validsig_present:bool,gpg_status_codes:list<string>}} $verification
     * @param array{bootstrap_attempt_id:string,bootstrap_retry_index:int,openpgp_bundle_version:string}|array{} $diagnosticContext
     */
    private function logIdentityBootstrapVerificationFailure(array $verification, string $expectedFingerprint, array $diagnosticContext): void
    {
        error_log('[forum] ' . self::identityBootstrapVerificationDiagnostic($verification, $expectedFingerprint, $diagnosticContext));
    }

    /**
     * @param array{ok:bool,fingerprint:?string,status:string,details:string,timings:array<string, float>,diagnostics:array{import_exit_code:?int,import_accepted:?bool,import_result_counts:?list<int>,import_debug_output:list<string>,gpg_import_started_at_epoch:?int,public_key_packet_inspection_exit_code:?int,public_key_creation_epoch:?int,public_key_creation_offset_seconds:?int,post_import_key_lookup_exit_code:?int,post_import_key_lookup_found:?bool,verification_exit_code:?int,validsig_present:bool,gpg_status_codes:list<string>}} $verification
     * @param array{bootstrap_attempt_id:string,bootstrap_retry_index:int,openpgp_bundle_version:string}|array{} $diagnosticContext
     */
    private function logIdentityBootstrapVerificationSuccess(array $verification, string $expectedFingerprint, array $diagnosticContext): void
    {
        error_log('[forum] ' . self::identityBootstrapVerificationDiagnostic(
            $verification,
            $expectedFingerprint,
            $diagnosticContext,
            'identity_bootstrap_signature_verified',
        ));
    }

    /**
     * Builds an operator diagnostic without retaining key or signature material.
     * An import anomaly includes bounded GnuPG output for local debugging.
     *
     * @param array{ok:bool,fingerprint:?string,status:string,details:string,timings:array<string, float>,diagnostics:array{import_exit_code:?int,import_accepted:?bool,import_result_counts:?list<int>,import_debug_output:list<string>,gpg_import_started_at_epoch:?int,public_key_packet_inspection_exit_code:?int,public_key_creation_epoch:?int,public_key_creation_offset_seconds:?int,post_import_key_lookup_exit_code:?int,post_import_key_lookup_found:?bool,verification_exit_code:?int,validsig_present:bool,gpg_status_codes:list<string>}} $verification
     * @param array{bootstrap_attempt_id:string,bootstrap_retry_index:int,openpgp_bundle_version:string}|array{} $diagnosticContext
     */
    private static function identityBootstrapVerificationDiagnostic(
        array $verification,
        string $expectedFingerprint,
        array $diagnosticContext = [],
        string $event = 'identity_bootstrap_signature_verification_failed',
    ): string
    {
        $diagnostics = is_array($verification['diagnostics'] ?? null) ? $verification['diagnostics'] : [];
        $gpgStatusCodes = is_array($diagnostics['gpg_status_codes'] ?? null)
            ? array_values(array_filter($diagnostics['gpg_status_codes'], 'is_string'))
            : [];
        $importResultCounts = is_array($diagnostics['import_result_counts'] ?? null)
            ? array_values(array_filter($diagnostics['import_result_counts'], 'is_int'))
            : null;
        $importDebugOutput = is_array($diagnostics['import_debug_output'] ?? null)
            ? array_values(array_filter($diagnostics['import_debug_output'], 'is_string'))
            : [];

        $payload = array_merge([
            'event' => $event,
            'status' => (string) $verification['status'],
            'expected_fingerprint' => strtoupper(trim($expectedFingerprint)),
            'reported_fingerprint' => strtoupper(trim((string) ($verification['fingerprint'] ?? ''))),
            'import_exit_code' => is_int($diagnostics['import_exit_code'] ?? null) ? $diagnostics['import_exit_code'] : null,
            'import_accepted' => is_bool($diagnostics['import_accepted'] ?? null) ? $diagnostics['import_accepted'] : null,
            'import_result_counts' => $importResultCounts,
            'import_debug_output' => $importDebugOutput,
            'gpg_import_started_at_epoch' => is_int($diagnostics['gpg_import_started_at_epoch'] ?? null) ? $diagnostics['gpg_import_started_at_epoch'] : null,
            'public_key_packet_inspection_exit_code' => is_int($diagnostics['public_key_packet_inspection_exit_code'] ?? null) ? $diagnostics['public_key_packet_inspection_exit_code'] : null,
            'public_key_creation_epoch' => is_int($diagnostics['public_key_creation_epoch'] ?? null) ? $diagnostics['public_key_creation_epoch'] : null,
            'public_key_creation_offset_seconds' => is_int($diagnostics['public_key_creation_offset_seconds'] ?? null) ? $diagnostics['public_key_creation_offset_seconds'] : null,
            'post_import_key_lookup_exit_code' => is_int($diagnostics['post_import_key_lookup_exit_code'] ?? null) ? $diagnostics['post_import_key_lookup_exit_code'] : null,
            'post_import_key_lookup_found' => is_bool($diagnostics['post_import_key_lookup_found'] ?? null) ? $diagnostics['post_import_key_lookup_found'] : null,
            'verification_exit_code' => is_int($diagnostics['verification_exit_code'] ?? null) ? $diagnostics['verification_exit_code'] : null,
            'validsig_present' => ($diagnostics['validsig_present'] ?? false) === true,
            'gpg_status_codes' => $gpgStatusCodes,
        ], $diagnosticContext);

        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{bootstrap_attempt_id:string,bootstrap_retry_index:int,openpgp_bundle_version:string}|array{}
     */
    private function identityBootstrapDiagnosticContext(array $input): array
    {
        $attemptId = trim((string) ($input['bootstrap_attempt_id'] ?? ''));
        $retryIndex = trim((string) ($input['bootstrap_retry_index'] ?? ''));
        $bundleVersion = trim((string) ($input['openpgp_bundle_version'] ?? ''));
        if ($attemptId === '' && $retryIndex === '' && $bundleVersion === '') {
            return [];
        }

        if (preg_match('/^[a-z0-9][a-z0-9-]{7,63}$/', $attemptId) !== 1) {
            throw new RuntimeException('bootstrap_attempt_id is invalid.');
        }
        if (preg_match('/^(?:0|[1-9][0-9]{0,2})$/', $retryIndex) !== 1) {
            throw new RuntimeException('bootstrap_retry_index is invalid.');
        }
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $bundleVersion) !== 1) {
            throw new RuntimeException('openpgp_bundle_version is invalid.');
        }

        return [
            'bootstrap_attempt_id' => $attemptId,
            'bootstrap_retry_index' => (int) $retryIndex,
            'openpgp_bundle_version' => $bundleVersion,
        ];
    }

    private function normalizeAuthoredBody(string $value, string $field): string
    {
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT)) {
            return (new UnicodeTextPolicy($this->emojiAuthoredTextEnabled()))->normalizeBody($value, $field);
        }

        return $this->normalizeAsciiBody($value, $field);
    }

    private function emojiAuthoredTextEnabled(): bool
    {
        return $this->featureFlags->isEnabled(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);
    }
}
