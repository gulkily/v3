<?php

declare(strict_types=1);

use ForumRewrite\Canonical\CanonicalPathResolver;
use ForumRewrite\Canonical\CanonicalRecordParseException;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Canonical\AttributionCutoffRecordParser;
use ForumRewrite\Canonical\FeatureFlagChangeRecordParser;
use ForumRewrite\Canonical\OperatorGrantRecordParser;
use ForumRewrite\Canonical\SourcePathValidator;
use ForumRewrite\Canonical\ApprovalSeedRecordParser;
use ForumRewrite\Canonical\IdentityBootstrapRecordParser;
use ForumRewrite\Canonical\InstancePublicRecordParser;
use ForumRewrite\Canonical\InvitationRecordParser;
use ForumRewrite\Canonical\PostReactionRecordParser;
use ForumRewrite\Canonical\PostRetractionRecordParser;
use ForumRewrite\Canonical\ReactionRecordParser;
use ForumRewrite\Canonical\PostRecordParser;
use ForumRewrite\Canonical\PublicKeyRecordParser;
use ForumRewrite\Canonical\SiteFeatureFlagsRecordParser;
use ForumRewrite\Canonical\ThreadLabelRecordParser;
use ForumRewrite\Canonical\ThreadSubjectRecordParser;
use ForumRewrite\Invitation\InvitationLedger;
use ForumRewrite\Invitation\InvitationToken;
use ForumRewrite\Write\LocalWriteService;

require __DIR__ . '/../autoload.php';

final class CanonicalRecordParsersTest
{
    private string $fixtureRoot;

    public function __construct()
    {
        $this->fixtureRoot = __DIR__ . '/fixtures/parity_minimal_v1/records';
    }

    public function testParsesRootPostFixture(): void
    {
        $record = (new PostRecordParser())->parse($this->readFixture('posts/root-001.txt'));

        assertSame('root-001', $record->postId);
        assertSame('2026-04-10T12:00:00Z', $record->createdAt);
        assertSame(['general', 'meta'], $record->boardTags);
        assertNullValue($record->threadId);
        assertNullValue($record->parentId);
        assertSame('Hello world', $record->subject);
        assertTrue($record->isRoot());
        assertSame("First line preview.\nSecond line body.\n", $record->body);
    }

    public function testParsesReplyFixture(): void
    {
        $record = (new PostRecordParser())->parse($this->readFixture('posts/reply-001.txt'));

        assertSame('reply-001', $record->postId);
        assertSame('2026-04-10T12:05:00Z', $record->createdAt);
        assertSame(['general'], $record->boardTags);
        assertSame('root-001', $record->threadId);
        assertSame('root-001', $record->parentId);
        assertNullValue($record->authorIdentityId);
        assertTrue($record->isReply());
    }

    public function testCanonicalThreadPostBuilderPreservesRecordBytes(): void
    {
        $service = $this->localWriteServiceForBuilderTests();
        $method = new ReflectionMethod(LocalWriteService::class, 'buildThreadPostRecord');
        $method->setAccessible(true);

        $contents = $method->invoke(
            $service,
            'thread-builder-test',
            '2026-07-19T20:00:00Z',
            'general meta',
            'Builder subject',
            "Builder body.\n",
            'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'
        );

        assertSame(
            "Post-ID: thread-builder-test\n"
            . "Created-At: 2026-07-19T20:00:00Z\n"
            . "Board-Tags: general meta\n"
            . "Author-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n"
            . "Subject: Builder subject\n"
            . "\n"
            . "Builder body.\n",
            $contents
        );
    }

    public function testPostBodyFormatHeaderIsOptionalAndValidated(): void
    {
        $base = "Post-ID: format-test\nCreated-At: 2026-11-03T12:00:00Z\nBoard-Tags: general\n";
        $parser = new PostRecordParser();

        assertNullValue($parser->parse($base . "\n*kept*\n")->bodyFormat);
        assertTrue(!$parser->parse($base . "\n*kept*\n")->rendersMarkdown());
        assertSame('markdown', $parser->parse($base . "Body-Format: markdown\n\nBody.\n")->bodyFormat);
        assertTrue($parser->parse($base . "Body-Format: markdown\n\nBody.\n")->rendersMarkdown());
        assertSame('plain', $parser->parse($base . "Body-Format: plain\n\nBody.\n")->bodyFormat);
        assertSame('plain', $parser->parse($base . "Thread-ID: root-001\nParent-ID: root-001\nBody-Format: plain\n\nReply.\n")->bodyFormat);
        assertThrows(fn () => $parser->parse($base . "Body-Format: html\n\nBody.\n"), 'Body-Format must be markdown or plain when present.');
    }

    public function testPostThemeHeaderIsOptionalAndValidated(): void
    {
        $base = "Post-ID: theme-test\nCreated-At: 2026-11-07T12:00:00Z\nBoard-Tags: general\n";
        $parser = new PostRecordParser();

        assertNullValue($parser->parse($base . "\nBody.\n")->theme);
        assertSame('midnight', $parser->parse($base . "Theme: midnight\n\nBody.\n")->theme);
        assertSame('none', $parser->parse($base . "Thread-ID: root-001\nParent-ID: root-001\nTheme: none\n\nReply.\n")->theme);
        assertThrows(fn () => $parser->parse($base . "Theme: Midnight Blue\n\nBody.\n"), 'Theme must be a lowercase theme name or none when present.');
    }

    public function testCanonicalPostBuildersAppendBodyFormatOnlyWhenGiven(): void
    {
        $service = $this->localWriteServiceForBuilderTests();
        $thread = new ReflectionMethod(LocalWriteService::class, 'buildThreadPostRecord');
        $thread->setAccessible(true);
        $reply = new ReflectionMethod(LocalWriteService::class, 'buildReplyPostRecord');
        $reply->setAccessible(true);

        assertSame(
            "Post-ID: t\nCreated-At: 2026-11-03T12:00:00Z\nBoard-Tags: general\nSubject: S\nBody-Format: markdown\n\nBody.\n",
            $thread->invoke($service, 't', '2026-11-03T12:00:00Z', 'general', 'S', "Body.\n", null, '', '', '', '', 'markdown')
        );
        assertSame(
            "Post-ID: r\nCreated-At: 2026-11-03T12:00:00Z\nBoard-Tags: general\nThread-ID: t\nParent-ID: t\nBody-Format: plain\n\nReply.\n",
            $reply->invoke($service, 'r', '2026-11-03T12:00:00Z', 'general', 't', 't', "Reply.\n", null, null, 'plain')
        );
        assertSame(
            "Post-ID: t\nCreated-At: 2026-11-03T12:00:00Z\nBoard-Tags: general\nSubject: S\nBody-Format: markdown\nTheme: midnight\n\nBody.\n",
            $thread->invoke($service, 't', '2026-11-03T12:00:00Z', 'general', 'S', "Body.\n", null, '', '', '', '', 'markdown', '', 'midnight')
        );
        assertSame(
            "Post-ID: r\nCreated-At: 2026-11-03T12:00:00Z\nBoard-Tags: general\nThread-ID: t\nParent-ID: t\nBody-Format: plain\nTheme: none\n\nReply.\n",
            $reply->invoke($service, 'r', '2026-11-03T12:00:00Z', 'general', 't', 't', "Reply.\n", null, null, 'plain', 'none')
        );
    }

    public function testCanonicalReplyPostBuilderPreservesRecordBytes(): void
    {
        $service = $this->localWriteServiceForBuilderTests();
        $method = new ReflectionMethod(LocalWriteService::class, 'buildReplyPostRecord');
        $method->setAccessible(true);

        $contents = $method->invoke(
            $service,
            'reply-builder-test',
            '2026-07-19T20:05:00Z',
            'general',
            'thread-builder-test',
            'thread-builder-test',
            "Reply body.\n",
            'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'
        );

        assertSame(
            "Post-ID: reply-builder-test\n"
            . "Created-At: 2026-07-19T20:05:00Z\n"
            . "Board-Tags: general\n"
            . "Thread-ID: thread-builder-test\n"
            . "Parent-ID: thread-builder-test\n"
            . "Author-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n"
            . "\n"
            . "Reply body.\n",
            $contents
        );
    }

    public function testParsesAuthoredReplyHeader(): void
    {
        $contents = "Post-ID: reply-002\nCreated-At: 2026-04-10T12:06:00Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\nBody.\n";

        $record = (new PostRecordParser())->parse($contents);

        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->authorIdentityId);
    }

    public function testParsesUnicodeAuthoredPostProse(): void
    {
        $contents = "Post-ID: root-unicode\nCreated-At: 2026-04-10T12:06:00Z\nBoard-Tags: general\nSubject: Привет\n\nПривет мир.\n";

        $record = (new PostRecordParser())->parse($contents);

        assertSame('Привет', $record->subject);
        assertSame("Привет мир.\n", $record->body);
    }

    public function testRejectsReplyWithTypedRootHeader(): void
    {
        $contents = "Post-ID: reply-002\nCreated-At: 2026-04-10T12:06:00Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\nThread-Type: task\n\nBody.\n";

        assertThrows(
            static fn () => (new PostRecordParser())->parse($contents),
            'Replies must not include Thread-Type.'
        );
    }

    public function testParsesTypedTaskRoot(): void
    {
        $contents = "Post-ID: T01\nCreated-At: 2026-04-10T12:07:00Z\nBoard-Tags: planning\nSubject: Publish planning files\nThread-Type: task\nTask-Status: proposed\nTask-Presentability-Impact: 0.94\nTask-Implementation-Difficulty: 0.34\nTask-Depends-On: root-001 root-002\nTask-Sources: todo.txt; docs/plans/plan.md\n\nExpose raw planning files.\n";

        $record = (new PostRecordParser())->parse($contents);

        assertSame('task', $record->threadType);
        assertSame('proposed', $record->taskStatus);
        assertSame(0.94, $record->taskPresentabilityImpact);
        assertSame(0.34, $record->taskImplementationDifficulty);
        assertSame(['root-001', 'root-002'], $record->taskDependsOn);
        assertSame(['todo.txt', 'docs/plans/plan.md'], $record->taskSources);
    }

    public function testRejectsInvalidCreatedAtHeader(): void
    {
        $contents = "Post-ID: root-002\nCreated-At: 2026-04-10 12:00:00\nBoard-Tags: general\n\nBody.\n";

        assertThrows(
            static fn () => (new PostRecordParser())->parse($contents),
            'Created-At must use RFC 3339 UTC format like 2026-04-13T12:34:56Z.'
        );
    }

    public function testParsesIdentityFixture(): void
    {
        $record = (new IdentityBootstrapRecordParser())->parse(
            $this->readFixture('identity/identity-openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt')
        );

        assertSame('identity-openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->postId);
        assertSame('guest', $record->username);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->identityId);
        assertSame('openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->identitySlug());
        assertSame('root-001', $record->bootstrapByThread);
    }

    public function testRejectsIdentityWithMismatchedDerivedIds(): void
    {
        $contents = "Post-ID: identity-openpgp-bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb\nBoard-Tags: identity\nSubject: identity bootstrap\nIdentity-ID: openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb\nSigner-Fingerprint: AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA\nBootstrap-By-Post: root-001\nBootstrap-By-Thread: root-001\n\n-----BEGIN PGP PUBLIC KEY BLOCK-----\n-----END PGP PUBLIC KEY BLOCK-----\n";

        assertThrows(
            static fn () => (new IdentityBootstrapRecordParser())->parse($contents),
            'Identity-ID must be derived from Signer-Fingerprint.'
        );
    }

    public function testParsesPublicKeyFixture(): void
    {
        $record = (new PublicKeyRecordParser())->parse(
            $this->readFixture('public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc'),
            '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954'
        );

        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $record->fingerprint);
        assertTrue(str_contains($record->armoredKey, 'BEGIN PGP PUBLIC KEY BLOCK'));
    }

    public function testParsesApprovalSeedFixture(): void
    {
        $record = (new ApprovalSeedRecordParser())->parse(
            $this->readFixture('approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt')
        );

        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->approvedIdentityId);
        assertSame('initial approved fixture user', $record->seedReason);
    }

    public function testParsesThreadLabelFixture(): void
    {
        $record = (new ThreadLabelRecordParser())->parse(
            $this->readFixture('thread-labels/thread-label-20260415153000-ab12cd34.txt')
        );

        assertSame('thread-label-20260415153000-ab12cd34', $record->recordId);
        assertSame('2026-04-15T15:30:00Z', $record->createdAt);
        assertSame('root-001', $record->threadId);
        assertSame('add', $record->operation);
        assertSame(['bug', 'needs-review'], $record->labels);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->authorIdentityId);
        assertSame('Triage labels applied', $record->reason);
        assertSame('', $record->body);
    }

    public function testLabelSourceProvenanceAndContentBinding(): void
    {
        $base = "Record-ID: label-test\nCreated-At: 2026-04-10T12:00:00Z\nThread-ID: root-001\nOperation: add\nLabels: pinned\n";
        $post = "Post-ID: root-001\nCreated-At: 2026-04-10T12:00:00Z\nBoard-Tags: general\nSubject: Example\n\n#pinned\n";
        $dir = sys_get_temp_dir() . '/label-ownership-' . bin2hex(random_bytes(6));
        mkdir($dir . '/records/posts', 0777, true);
        file_put_contents($dir . '/records/posts/root-001.txt', $post);
        try {
            $parser = new ThreadLabelRecordParser();
            $label = $parser->parse($base . "Source-Post-ID: root-001\nSource-Post-SHA256: " . hash('sha256', $post) . "\n\n");
            assertSame('proven', \ForumRewrite\Canonical\LabelOwnership::inspect($label, $dir)['status']);
            file_put_contents($dir . '/records/posts/root-001.txt', $post . 'changed');
            assertSame('unresolved', \ForumRewrite\Canonical\LabelOwnership::inspect($label, $dir)['status']);
            assertSame('unresolved', \ForumRewrite\Canonical\LabelOwnership::inspect($parser->parse($base . "\n"), $dir)['status']);
            assertThrows(static fn () => $parser->parse($base . "Source-Post-ID: root-001\n\n"), 'Label source requires a valid post ID and SHA-256 together.');
        } finally {
            unlink($dir . '/records/posts/root-001.txt');
            rmdir($dir . '/records/posts'); rmdir($dir . '/records'); rmdir($dir);
        }
    }

    public function testPreviousRemovalJsonIsUnsupportedAndNewReceiptRejectsMalformedData(): void
    {
        $root = sys_get_temp_dir() . '/label-removal-' . bin2hex(random_bytes(6));
        mkdir($root . '/records/posts', 0777, true);
        $git = static fn (array $args): string => \ForumRewrite\Canonical\LabelRemoval::git($root, $args);
        $post = "Post-ID: root-001\nCreated-At: 2026-04-10T12:00:00Z\nBoard-Tags: general\nSubject: Example\n\n#pinned\n";
        try {
            $git(['init', '-q']); $git(['config', 'user.email', 'test@example.test']); $git(['config', 'user.name', 'Test']);
            file_put_contents($root . '/records/posts/root-001.txt', $post);
            $git(['add', 'records']); $git(['commit', '-qm', 'Create source']);
            $record = \ForumRewrite\Canonical\LabelRemoval::prepare($root, 'root-001', 'delete');
            mkdir($root . '/records/post-removals', 0775, true);
            $old = $root . '/records/post-removals/root-001.json';
            file_put_contents($old, json_encode($record));
            assertSame(null, \ForumRewrite\Canonical\LabelRemoval::read($root, 'root-001'));
            assertSame([], \ForumRewrite\Canonical\LabelRemoval::all($root));
            $path = \ForumRewrite\Canonical\LabelRemoval::store($root, $record);
            assertSame('delete', \ForumRewrite\Canonical\LabelRemoval::read($root, 'root-001')['operation']);
            assertSame(json_encode($record), file_get_contents($old));
            file_put_contents($root . '/' . $path, "Format: unsupported\n\n");
            assertThrowsRuntime(static fn () => \ForumRewrite\Canonical\LabelRemoval::read($root, 'root-001'), 'Unsupported removal receipt format.');

        } finally {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
            rmdir($root);
        }
    }

    public function testRejectsThreadLabelWithUnsupportedOperation(): void
    {
        $contents = "Record-ID: thread-label-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: root-001\nOperation: remove\nLabels: bug\n\n";

        assertThrows(
            static fn () => (new ThreadLabelRecordParser())->parse($contents),
            'Thread-label Operation must be add in V1.'
        );
    }

    public function testRejectsThreadLabelWithInvalidLabelToken(): void
    {
        $contents = "Record-ID: thread-label-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: root-001\nOperation: add\nLabels: Needs-Review\n\n";

        assertThrows(
            static fn () => (new ThreadLabelRecordParser())->parse($contents),
            'Invalid label token: Needs-Review'
        );
    }

    public function testParsesThreadSubjectFixture(): void
    {
        $record = (new ThreadSubjectRecordParser())->parse(
            $this->readFixture('thread-subjects/thread-subject-20260415153000-ab12cd34.txt')
        );

        assertSame('thread-subject-20260415153000-ab12cd34', $record->recordId);
        assertSame('2026-04-15T15:30:00Z', $record->createdAt);
        assertSame('root-001', $record->threadId);
        assertSame('set', $record->operation);
        assertSame('Fetched Video Title', $record->subject);
        assertNullValue($record->authorIdentityId);
        assertSame('Fetched title for bare media-embed URL', $record->reason);
        assertSame('', $record->body);
    }

    public function testRejectsThreadSubjectWithUnsupportedOperation(): void
    {
        $contents = "Record-ID: thread-subject-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: root-001\nOperation: clear\nSubject: Fetched Video Title\n\n";

        assertThrows(
            static fn () => (new ThreadSubjectRecordParser())->parse($contents),
            'Thread-subject Operation must be set in V1.'
        );
    }

    public function testParsesThreadSubjectWithAuthorAndReplyProvenance(): void
    {
        $hash = str_repeat('ab', 32);
        $contents = "Record-ID: thread-subject-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: root-001\nOperation: set\nSubject: Better name\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\nSource-Post-ID: reply-001\nSource-Post-SHA256: {$hash}\nReason: Title directive in reply\n\n";

        $record = (new ThreadSubjectRecordParser())->parse($contents);

        assertSame('Better name', $record->subject);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->authorIdentityId);
        assertSame('reply-001', $record->sourcePostId);
        assertSame($hash, $record->sourcePostSha256);
    }

    public function testRejectsThreadSubjectWithIncompleteOrInvalidProvenance(): void
    {
        $base = "Record-ID: thread-subject-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: root-001\nOperation: set\nSubject: Better name\n";
        $expected = 'Thread-subject source requires a valid post ID and SHA-256 together.';

        assertThrows(static fn () => (new ThreadSubjectRecordParser())->parse($base . "Source-Post-ID: reply-001\n\n"), $expected);
        assertThrows(static fn () => (new ThreadSubjectRecordParser())->parse($base . 'Source-Post-SHA256: ' . str_repeat('ab', 32) . "\n\n"), $expected);
        assertThrows(static fn () => (new ThreadSubjectRecordParser())->parse($base . "Source-Post-ID: reply 001\nSource-Post-SHA256: " . str_repeat('ab', 32) . "\n\n"), $expected);
        assertThrows(static fn () => (new ThreadSubjectRecordParser())->parse($base . "Source-Post-ID: reply-001\nSource-Post-SHA256: nothex\n\n"), $expected);
    }

    public function testRejectsThreadSubjectWithMissingRequiredHeaders(): void
    {
        $headers = [
            'Record-ID' => 'thread-subject-20260415153000-ab12cd34',
            'Created-At' => '2026-04-15T15:30:00Z',
            'Thread-ID' => 'root-001',
            'Operation' => 'set',
            'Subject' => 'Fetched Video Title',
        ];

        foreach (array_keys($headers) as $missing) {
            $remaining = $headers;
            unset($remaining[$missing]);

            $contents = '';
            foreach ($remaining as $name => $value) {
                $contents .= "{$name}: {$value}\n";
            }
            $contents .= "\n";

            assertThrows(
                static fn () => (new ThreadSubjectRecordParser())->parse($contents),
                'Missing required thread-subject header: ' . $missing
            );
        }
    }

    public function testParsesPostReactionRecord(): void
    {
        $contents = "Record-ID: post-reaction-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: reply-001\nOperation: add\nTags: flag flag\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\nReason: Flagged reply-agent content\n\n";

        $record = (new PostReactionRecordParser())->parse($contents);

        assertSame('post-reaction-20260415153000-ab12cd34', $record->recordId);
        assertSame('2026-04-15T15:30:00Z', $record->createdAt);
        assertSame('reply-001', $record->postId);
        assertSame('add', $record->operation);
        assertSame(['flag'], $record->tags);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->authorIdentityId);
        assertSame('Flagged reply-agent content', $record->reason);
        assertSame('', $record->body);
    }

    public function testParsesPostRetractionRecord(): void
    {
        $record = (new PostRetractionRecordParser())->parse($this->postRetractionContents());

        assertSame('post-retraction-reply-001', $record->recordId);
        assertSame('2026-10-13T12:00:00Z', $record->createdAt);
        assertSame('reply-001', $record->postId);
        assertSame('retract', $record->operation);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->authorIdentityId);
    }

    public function testRejectsPostRetractionWithBodyOrBadOperationOrMismatchedRecordId(): void
    {
        $parser = new PostRetractionRecordParser();
        $valid = $this->postRetractionContents();

        assertThrows(
            static fn () => $parser->parse($valid . "Deleted prose\n"),
            'Post-retraction record must not carry a body.'
        );
        assertThrows(
            static fn () => $parser->parse(str_replace('Operation: retract', 'Operation: restore', $valid)),
            'Post-retraction Operation must be retract in V1.'
        );
        assertThrows(
            static fn () => $parser->parse(str_replace('Post-ID: reply-001', 'Post-ID: reply-002', $valid)),
            'Post-retraction Record-ID must be derived from Post-ID.'
        );
        assertThrows(
            static fn () => $parser->parse(str_replace("Author-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n", '', $valid)),
            'Missing required post-retraction header: Author-Identity-ID'
        );
    }

    public function testGuestAuthorRetractionRequiresOperatorClass(): void
    {
        $parser = new PostRetractionRecordParser();
        $operator = 'openpgp:' . str_repeat('ab', 20);
        $guest = str_replace('Author-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', 'Author-Identity-ID: guest', $this->postRetractionContents());
        $byOperator = str_replace("Author-Identity-ID: guest\n", "Author-Identity-ID: guest\nActor-Identity-ID: {$operator}\nRetraction-Class: operator\n", $guest);

        $record = $parser->parse($byOperator);
        assertSame('guest', $record->authorIdentityId);
        assertSame($operator, $record->signerIdentityId());
        assertSame('operator', $record->classification);
        assertThrows(static fn () => $parser->parse($guest), 'Only an operator retraction may name a guest author.');
        assertThrows(
            static fn () => $parser->parse(str_replace('Author-Identity-ID: guest', 'Author-Identity-ID: anonymous', $byOperator)),
            'Author-Identity-ID must use the retained lowercase OpenPGP identity form.'
        );
    }

    public function testRepositoryRejectsUnacceptedRetractionAndPathMismatch(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        mkdir($tempRoot . '/records/post-retractions');
        file_put_contents($tempRoot . '/records/post-retractions/post-retraction-reply-001.txt', $this->postRetractionContents());
        file_put_contents($tempRoot . '/records/post-retractions/wrong-name.txt', $this->postRetractionContents());
        $repository = new CanonicalRecordRepository($tempRoot);

        assertThrows(static fn () => $repository->loadPostRetraction('records/post-retractions/post-retraction-reply-001.txt'),
            'Retraction lacks local acceptance evidence.');
        assertThrows(
            static fn () => $repository->loadPostRetraction('records/post-retractions/wrong-name.txt'),
            'Post-retraction record path must match Record-ID.'
        );
    }

    public function testInternalDestinationsPreserveFragmentsAndRejectBrowserEscapes(): void
    {
        foreach (['/threads/a?q=1#reply', '/search?q=hello%20world', '/'] as $value) {
            assertTrue(\ForumRewrite\Support\InternalDestination::isValid($value));
        }
        foreach (['//evil.test', '/\\evil.test', '/%2fevil.test', '/%5cevil.test', "/a%0d%0ab", 'https://evil.test'] as $value) {
            assertSame(false, \ForumRewrite\Support\InternalDestination::isValid($value));
        }
    }

    public function testParsesIssuedInvitationRecord(): void
    {
        $record = (new InvitationRecordParser())->parse($this->invitationContents(
            'issue',
            'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
            '/threads/root-001'
        ));

        assertSame('invite-0123456789abcdef', $record->invitationId);
        assertSame('issue', $record->action);
        assertSame('sha256:' . str_repeat('a', 64), $record->verificationHash);
        assertSame('2026-12-31T23:59:59Z', $record->expiresAt);
        assertSame('/threads/root-001', $record->destination);
    }

    public function testInvitationLimitsAreBoundedAndLegacyBytesArePreserved(): void
    {
        $parser = new InvitationRecordParser();
        $legacy = $this->invitationContents('issue', 'openpgp:' . str_repeat('a', 40));
        assertSame(1, $parser->parse($legacy)->maxRedemptions);
        foreach (['1', '2', '1000'] as $value) {
            $contents = str_replace('Expires-At:', "Max-Redemptions: {$value}\nExpires-At:", $legacy);
            assertSame((int) $value, $parser->parse($contents)->maxRedemptions);
        }
        foreach (['0', '-1', '01', '1.5', '1001', '999999999999999999999', '2 ', "2\nMax-Redemptions: 3"] as $value) {
            $contents = str_replace('Expires-At:', "Max-Redemptions: {$value}\nExpires-At:", $legacy);
            $failed = false;
            try { $parser->parse($contents); } catch (\ForumRewrite\Canonical\CanonicalRecordParseException) { $failed = true; }
            assertTrue($failed, 'Invalid limit accepted: ' . $value);
        }
        $redeem = $this->invitationContents('redeem', 'openpgp:' . str_repeat('b', 40));
        assertThrows(fn () => $parser->parse(str_replace('Verification-Hash:', "Max-Redemptions: 2\nVerification-Hash:", $redeem)),
            'Max-Redemptions must be an integer from 1 to 1000 on issuance only.');
        assertSame(1, $parser->parse($legacy)->maxRedemptions);
    }

    public function testRejectsExternalInvitationDestination(): void
    {
        assertThrows(
            fn () => (new InvitationRecordParser())->parse($this->invitationContents(
                'issue',
                'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
                'https://example.test/elsewhere'
            )),
            'Invitation Destination must be an internal absolute path.'
        );
    }

    public function testInvitationLedgerRejectsReuseAndForeignRevocation(): void
    {
        $parser = new InvitationRecordParser();
        $issuer = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $recipient = 'openpgp:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
        $issued = $parser->parse($this->invitationContents('issue', $issuer));
        $redeemed = $parser->parse($this->invitationContents('redeem', $recipient));
        $ledger = new InvitationLedger([$issued, $redeemed]);
        assertTrue($ledger->find('invite-0123456789abcdef')['redeemed'] !== null);

        $ledger->apply($parser->parse($this->invitationContents('redeem', $recipient, null, 'reply-invite-redeem-2')));
        assertSame(1, count($ledger->find('invite-0123456789abcdef')['recipients']));
        try {
            $ledger->apply($parser->parse($this->invitationContents('redeem', 'openpgp:' . str_repeat('b', 40))));
        } catch (RuntimeException $error) {
            assertSame('Invitation is no longer redeemable.', $error->getMessage());
            return;
        }
        throw new RuntimeException('Expected excess recipient rejection.');
    }

    public function testInvitationBearerTokenAcceptsNewAndPreviousFormats(): void
    {
        assertTrue(InvitationToken::isValidBearer(str_repeat('a', 32)));
        assertTrue(InvitationToken::isValidBearer('AbCdEfGhIjKlMnOpQrStUw'));
        assertTrue(InvitationToken::isValidBearer(str_repeat('a', 64)));
        assertFalse(InvitationToken::isValidBearer('AbCdEfGhIjKlMnOpQrStUx'));
        assertFalse(InvitationToken::isValidBearer('not-an-invitation-token'));
    }

    public function testRejectsPostReactionWithUnsupportedOperation(): void
    {
        $contents = "Record-ID: post-reaction-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: reply-001\nOperation: remove\nTags: flag\n\n";

        assertThrows(
            static fn () => (new PostReactionRecordParser())->parse($contents),
            'Post-reaction Operation must be add in V1.'
        );
    }

    public function testRejectsPostReactionWithInvalidTagToken(): void
    {
        $contents = "Record-ID: post-reaction-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: reply-001\nOperation: add\nTags: Needs-Review\n\n";

        assertThrows(
            static fn () => (new PostReactionRecordParser())->parse($contents),
            'Invalid tag token: Needs-Review'
        );
    }

    public function testParsesUnifiedReactionRecordsInBothScopes(): void
    {
        $author = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $thread = ReactionRecordParser::build('thread', 'thread-label-abc', '2026-04-15T15:30:00Z', 'root-001', ['bug', 'bug', 'like'],
            $author, sourcePostId: 'root-001', sourcePostSha256: str_repeat('a', 64));
        assertSame("Record-ID: thread-label-abc\nCreated-At: 2026-04-15T15:30:00Z\nTarget-Kind: thread\nTarget-ID: root-001\nOperation: add\nTags: bug bug like\nAuthor-Identity-ID: {$author}\nSource-Post-ID: root-001\nSource-Post-SHA256: " . str_repeat('a', 64) . "\n\n", $thread);
        $label = (new ThreadLabelRecordParser())->parse($thread);
        assertSame('root-001', $label->threadId);
        assertSame(['bug', 'like'], $label->labels);
        assertSame($author, $label->authorIdentityId);
        assertSame('root-001', $label->sourcePostId);

        $post = ReactionRecordParser::build('post', 'post-reaction-abc', '2026-04-15T15:30:00Z', 'reply-001', ['flag'],
            $author, '2026-04-15T15:29:00.123Z', 'intent-1');
        $reaction = (new PostReactionRecordParser())->parse($post);
        assertSame('reply-001', $reaction->postId);
        assertSame(['flag'], $reaction->tags);
        assertSame('2026-04-15T15:29:00.123Z', $reaction->actionAt);
        assertSame('intent-1', $reaction->intentId);
    }

    public function testUnifiedReactionScopeMustMatchFamily(): void
    {
        $thread = ReactionRecordParser::build('thread', 'thread-label-abc', '2026-04-15T15:30:00Z', 'root-001', ['like']);
        $post = ReactionRecordParser::build('post', 'post-reaction-abc', '2026-04-15T15:30:00Z', 'reply-001', ['flag']);

        assertThrows(static fn () => (new PostReactionRecordParser())->parse($thread),
            'Reaction Target-Kind must be post in the post-reaction family.');
        assertThrows(static fn () => (new ThreadLabelRecordParser())->parse($post),
            'Reaction Target-Kind must be thread in the thread-label family.');
        assertThrows(static fn () => (new ThreadLabelRecordParser())->parse(str_replace('Target-Kind: thread', 'Target-Kind: Thread', $thread)),
            'Reaction Target-Kind must be thread in the thread-label family.');
    }

    public function testUnifiedReactionRejectsMixedOrMisplacedHeaders(): void
    {
        $head = "Record-ID: thread-label-abc\nCreated-At: 2026-04-15T15:30:00Z\n";
        foreach (['Thread-ID: root-001', 'Post-ID: root-001', 'Labels: like'] as $legacy) {
            $contents = $head . "Target-Kind: thread\nTarget-ID: root-001\nOperation: add\nTags: like\n{$legacy}\n\n";
            assertThrows(static fn () => (new ThreadLabelRecordParser())->parse($contents),
                'Reaction record mixes unified and legacy headers: ' . explode(':', $legacy)[0]);
        }
        assertThrows(static fn () => (new ThreadLabelRecordParser())->parse($head . "Target-ID: root-001\nOperation: add\nTags: like\n\n"),
            'Missing required thread-label header: Target-Kind');
        assertThrows(static fn () => (new ThreadLabelRecordParser())->parse($head . "Thread-ID: root-001\nTarget-Kind: thread\nOperation: add\nLabels: like\n\n"),
            'Reaction record mixes unified and legacy headers: Thread-ID');

        $post = "Record-ID: post-reaction-abc\nCreated-At: 2026-04-15T15:30:00Z\nTarget-Kind: post\nTarget-ID: reply-001\nOperation: add\nTags: flag\nSource-Post-ID: reply-001\nSource-Post-SHA256: " . str_repeat('a', 64) . "\n\n";
        assertThrows(static fn () => (new PostReactionRecordParser())->parse($post),
            'Label source headers apply only to thread scope.');
    }

    public function testLegacyReactionFamiliesStillRejectEachOthersHeaders(): void
    {
        $threadInPost = "Record-ID: post-reaction-abc\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: root-001\nOperation: add\nLabels: like\n\n";
        assertThrows(static fn () => (new PostReactionRecordParser())->parse($threadInPost),
            'Missing required post-reaction header: Post-ID');
        $postInThread = "Record-ID: thread-label-abc\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: reply-001\nOperation: add\nTags: flag\n\n";
        assertThrows(static fn () => (new ThreadLabelRecordParser())->parse($postInThread),
            'Missing required thread-label header: Thread-ID');
    }

    public function testParsesInstanceFixture(): void
    {
        $record = (new InstancePublicRecordParser())->parse($this->readFixture('instance/public.txt'));

        assertSame('zenmemes', $record->headers['Instance-Name']);
        assertSame("zenmemes summary.\n", $record->body);
    }

    public function testParsesSiteFeatureFlagsRecord(): void
    {
        $contents = "Schema: site-feature-flags-v1\nUpdated-At: 2026-06-27T00:00:00Z\n\nFORUM_APP_VERSION_NOTIFICATION: true\nFORUM_UNKNOWN_FUTURE_FLAG: false\nFORUM_UNICODE_AUTHORED_TEXT: false\n";

        $record = (new SiteFeatureFlagsRecordParser())->parse($contents);

        assertSame('2026-06-27T00:00:00Z', $record->updatedAt);
        assertSame([
            'FORUM_APP_VERSION_NOTIFICATION' => true,
            'FORUM_UNICODE_AUTHORED_TEXT' => false,
            'FORUM_UNKNOWN_FUTURE_FLAG' => false,
        ], $record->values);
    }

    public function testParsesFeatureFlagChangeRecord(): void
    {
        $contents = "Record-ID: feature-flag-change-20261009120000-ab12cd34\nCreated-At: 2026-10-09T12:00:00Z\nFlag-Key: FORUM_APP_VERSION_NOTIFICATION\nValue: false\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n";

        $record = (new FeatureFlagChangeRecordParser())->parse($contents);

        assertSame('feature-flag-change-20261009120000-ab12cd34', $record->recordId);
        assertSame('2026-10-09T12:00:00Z', $record->createdAt);
        assertSame('FORUM_APP_VERSION_NOTIFICATION', $record->flagKey);
        assertFalse($record->value);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->operatorIdentityId);
    }

    public function testRejectsMalformedFeatureFlagChangeRecord(): void
    {
        assertThrows(
            static fn () => (new FeatureFlagChangeRecordParser())->parse("Record-ID: change-001\nCreated-At: 2026-10-09T12:00:00Z\nFlag-Key: FORUM_APP_VERSION_NOTIFICATION\nValue: false\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"),
            'Feature-flag change Record-ID is invalid.'
        );
        assertThrows(
            static fn () => (new FeatureFlagChangeRecordParser())->parse("Record-ID: feature-flag-change-001\nCreated-At: 2026-10-09T12:00:00Z\nFlag-Key: forum_lower\nValue: false\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"),
            'Feature-flag change Flag-Key is invalid.'
        );
        assertThrows(
            static fn () => (new FeatureFlagChangeRecordParser())->parse("Record-ID: feature-flag-change-001\nCreated-At: 2026-10-09T12:00:00Z\nFlag-Key: FORUM_APP_VERSION_NOTIFICATION\nValue: no\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"),
            'Feature-flag change Value must be true or false.'
        );
    }

    public function testPostFormatRecordsAreServableSourcePaths(): void
    {
        // A post's Records table links each record's source; a format change was "Invalid source path".
        $path = CanonicalPathResolver::postFormat('post-format-thread-20261205224646-d469e912-20261205225516-a01d99c8');
        assertSame('records/post-formats/post-format-thread-20261205224646-d469e912-20261205225516-a01d99c8.txt', $path);
        assertTrue(SourcePathValidator::isValidCanonicalPath($path));
        assertTrue(SourcePathValidator::isValidCanonicalPath($path . '.asc'));
        assertSame(false, SourcePathValidator::isValidCanonicalPath('records/post-formats/notes.txt'));
    }

    public function testParsesAndRejectsOperatorGrantRecords(): void
    {
        $valid = "Record-ID: operator-grant-20261109060000-ab12cd34\nCreated-At: 2026-11-09T06:00:00Z\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\nTarget-Identity-ID: openpgp:1fc2edb074108568ad28fec8748e323e033d32b4\nTarget-Username: ilyag\n\n";
        $record = (new OperatorGrantRecordParser())->parse($valid);
        assertSame('operator-grant-20261109060000-ab12cd34', $record->recordId);
        assertSame('2026-11-09T06:00:00Z', $record->createdAt);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->operatorIdentityId);
        assertSame('openpgp:1fc2edb074108568ad28fec8748e323e033d32b4', $record->targetIdentityId);
        assertSame('ilyag', $record->targetUsername);
        assertSame('records/operator-grants/operator-grant-20261109060000-ab12cd34.txt', CanonicalPathResolver::operatorGrant($record->recordId));
        assertTrue(SourcePathValidator::isValidCanonicalRecordPath('records/operator-grants/operator-grant-20261109060000-ab12cd34.txt'));
        assertTrue(SourcePathValidator::isValidCanonicalDetachedSignaturePath('records/operator-grants/operator-grant-20261109060000-ab12cd34.txt.asc'));
        assertSame(false, SourcePathValidator::isValidCanonicalRecordPath('records/operator-grants/notes.txt'));

        $cases = [
            [str_replace('operator-grant-2026', 'grant-2026', $valid), 'Operator grant Record-ID is invalid.'],
            [str_replace("Target-Username: ilyag\n", '', $valid), 'Missing required operator grant header: Target-Username'],
            [str_replace('2026-11-09T06:00:00Z', '2026-11-31T06:00:00Z', $valid), 'Operator grant Created-At must be a valid RFC 3339 UTC timestamp.'],
            [str_replace('1fc2edb074108568ad28fec8748e323e033d32b4', '1FC2EDB074108568AD28FEC8748E323E033D32B4', $valid), 'Operator grant Target-Identity-ID must use the retained lowercase OpenPGP identity form.'],
            [str_replace('1fc2edb074108568ad28fec8748e323e033d32b4', '0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $valid), 'Operator grant cannot target its own operator.'],
            [$valid . "body\n", 'Operator grant record body must be empty.'],
        ];
        foreach ($cases as [$contents, $message]) {
            assertThrows(static fn () => (new OperatorGrantRecordParser())->parse($contents), $message);
        }

        $seed = (new ApprovalSeedRecordParser())->parse("Approved-Identity-ID: openpgp:1fc2edb074108568ad28fec8748e323e033d32b4\nSeed-Reason: Granted by openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\nOperator-Grant-ID: operator-grant-20261109060000-ab12cd34\n\nGranted from the Make root button.\n");
        assertSame('operator-grant-20261109060000-ab12cd34', $seed->operatorGrantId);
        assertThrows(
            static fn () => (new ApprovalSeedRecordParser())->parse("Approved-Identity-ID: openpgp:1fc2edb074108568ad28fec8748e323e033d32b4\nSeed-Reason: x\nOperator-Grant-ID: ../escape\n\n"),
            'Operator-Grant-ID is invalid.'
        );
        $repository = new CanonicalRecordRepository(__DIR__ . '/fixtures/parity_minimal_v1');
        assertNullValue($repository->loadApprovalSeed('records/approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt')->operatorGrantId);
    }

    public function testParsesAndRejectsAttributionCutoffRecords(): void
    {
        $record = (new AttributionCutoffRecordParser())->parse("Record-ID: attribution-cutoff-20261023150000-ab12cd34\nCreated-At: 2026-10-23T15:00:00Z\nCutoff-At: 2026-10-01T00:00:00Z\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n");

        assertSame('attribution-cutoff-20261023150000-ab12cd34', $record->recordId);
        assertSame('2026-10-23T15:00:00Z', $record->createdAt);
        assertSame('2026-10-01T00:00:00Z', $record->cutoffAt);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $record->operatorIdentityId);
        assertThrows(
            static fn () => (new AttributionCutoffRecordParser())->parse("Record-ID: attribution-cutoff-001\nCreated-At: 2026-10-23T15:00:00Z\nCutoff-At: 2026-10-01\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"),
            'Attribution cutoff Cutoff-At must use RFC 3339 UTC format.'
        );
        assertThrows(
            static fn () => (new AttributionCutoffRecordParser())->parse("Record-ID: cutoff-001\nCreated-At: 2026-10-23T15:00:00Z\nCutoff-At: 2026-10-01T00:00:00Z\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"),
            'Attribution cutoff Record-ID is invalid.'
        );
    }

    public function testRejectsMalformedSiteFeatureFlagsRecord(): void
    {
        assertThrows(
            static fn () => (new SiteFeatureFlagsRecordParser())->parse("Schema: wrong\n\nFORUM_APP_VERSION_NOTIFICATION: true\n"),
            'Site feature flags Schema must be site-feature-flags-v1.'
        );
        assertThrows(
            static fn () => (new SiteFeatureFlagsRecordParser())->parse("Schema: site-feature-flags-v1\nUpdated-At: 2026-06-27 00:00:00\n\nFORUM_APP_VERSION_NOTIFICATION: true\n"),
            'Updated-At must use RFC 3339 UTC format like 2026-04-13T12:34:56Z.'
        );
        assertThrows(
            static fn () => (new SiteFeatureFlagsRecordParser())->parse("Schema: site-feature-flags-v1\n\nFORUM_APP_VERSION_NOTIFICATION: yes\n"),
            'Invalid site feature flag line: FORUM_APP_VERSION_NOTIFICATION: yes'
        );
        assertThrows(
            static fn () => (new SiteFeatureFlagsRecordParser())->parse("Schema: site-feature-flags-v1\n\nforum_lower: true\n"),
            'Invalid site feature flag line: forum_lower: true'
        );
        assertThrows(
            static fn () => (new SiteFeatureFlagsRecordParser())->parse("Schema: site-feature-flags-v1\n\nFORUM_APP_VERSION_NOTIFICATION: true\nFORUM_APP_VERSION_NOTIFICATION: false\n"),
            'Duplicate site feature flag key: FORUM_APP_VERSION_NOTIFICATION'
        );
    }

    public function testRepositoryLoadsFixtureRecordsByFamily(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        mkdir($tempRoot . '/records/post-reactions');
        mkdir($tempRoot . '/records/feature-flag-changes');
        file_put_contents(
            $tempRoot . '/records/post-reactions/post-reaction-20260415153000-ab12cd34.txt',
            "Record-ID: post-reaction-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: reply-001\nOperation: add\nTags: flag\n\n"
        );
        file_put_contents(
            $tempRoot . '/records/instance/feature-flags.txt',
            "Schema: site-feature-flags-v1\n\nFORUM_APP_VERSION_NOTIFICATION: false\n"
        );
        file_put_contents(
            $tempRoot . '/records/feature-flag-changes/feature-flag-change-20261009120000-ab12cd34.txt',
            "Record-ID: feature-flag-change-20261009120000-ab12cd34\nCreated-At: 2026-10-09T12:00:00Z\nFlag-Key: FORUM_APP_VERSION_NOTIFICATION\nValue: false\nOperator-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n"
        );
        $repository = new CanonicalRecordRepository($tempRoot);

        $post = $repository->loadPost('records/posts/root-001.txt');
        $identity = $repository->loadIdentity('records/identity/identity-openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt');
        $publicKey = $repository->loadPublicKey('records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc');
        $approvalSeed = $repository->loadApprovalSeed('records/approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt');
        $threadLabel = $repository->loadThreadLabel('records/thread-labels/thread-label-20260415153000-ab12cd34.txt');
        $threadSubject = $repository->loadThreadSubject('records/thread-subjects/thread-subject-20260415153000-ab12cd34.txt');
        $instance = $repository->loadInstancePublic('records/instance/public.txt');
        $featureFlags = $repository->loadFeatureFlags('records/instance/feature-flags.txt');
        $postReaction = $repository->loadPostReaction('records/post-reactions/post-reaction-20260415153000-ab12cd34.txt');
        $featureFlagChange = $repository->loadFeatureFlagChange('records/feature-flag-changes/feature-flag-change-20261009120000-ab12cd34.txt');

        assertSame('root-001', $post->postId);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $identity->identityId);
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $publicKey->fingerprint);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $approvalSeed->approvedIdentityId);
        assertSame(['bug', 'needs-review'], $threadLabel->labels);
        assertSame('Fetched Video Title', $threadSubject->subject);
        assertSame(['flag'], $postReaction->tags);
        assertSame('zenmemes', $instance->headers['Instance-Name']);
        assertSame(['FORUM_APP_VERSION_NOTIFICATION' => false], $featureFlags->values);
        assertSame('FORUM_APP_VERSION_NOTIFICATION', $featureFlagChange->flagKey);
    }

    public function testRepositoryReturnsEmptyFeatureFlagsWhenRecordIsAbsent(): void
    {
        $repository = new CanonicalRecordRepository($this->createTempFixtureRoot());

        $featureFlags = $repository->loadFeatureFlags('records/instance/feature-flags.txt');

        assertSame([], $featureFlags->values);
        assertNullValue($featureFlags->updatedAt);
    }

    public function testRepositoryAcceptsLegacyLowercasePublicKeyPath(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        $source = $tempRoot . '/records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc';
        $target = $tempRoot . '/records/public-keys/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.asc';
        rename($source, $target);

        $repository = new CanonicalRecordRepository($tempRoot);

        $record = $repository->loadPublicKey('records/public-keys/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.asc');

        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $record->fingerprint);
    }

    public function testRepositoryRejectsPostPathMismatch(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        rename(
            $tempRoot . '/records/posts/root-001.txt',
            $tempRoot . '/records/posts/not-the-post-id.txt'
        );
        $repository = new CanonicalRecordRepository($tempRoot);

        assertThrows(
            static fn () => $repository->loadPost('records/posts/not-the-post-id.txt'),
            'Post record path must match Post-ID.'
        );
    }

    public function testRepositoryBackfillsLegacyPostTimestampFromGitHistory(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        file_put_contents(
            $tempRoot . '/records/posts/root-001.txt',
            "Post-ID: root-001\nBoard-Tags: general meta\nSubject: Hello world\n\nFirst line preview.\nSecond line body.\n"
        );

        $this->runCommand($tempRoot, 'git init');
        $this->runCommand($tempRoot, 'git config user.name "Forum Rewrite Tests"');
        $this->runCommand($tempRoot, 'git config user.email "forum-rewrite-tests@example.invalid"');
        $this->runCommand(
            $tempRoot,
            'git add records/posts/root-001.txt && GIT_AUTHOR_DATE=2026-04-10T12:00:00Z GIT_COMMITTER_DATE=2026-04-10T12:00:00Z git commit -m "Add legacy post"'
        );

        $repository = new CanonicalRecordRepository($tempRoot);
        $record = $repository->loadPost('records/posts/root-001.txt');

        assertSame('2026-04-10T12:00:00Z', $record->createdAt);
    }

    public function testRepositoryPreloadsLegacyPostTimestampsFromGitHistory(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        file_put_contents(
            $tempRoot . '/records/posts/root-001.txt',
            "Post-ID: root-001\nBoard-Tags: general meta\nSubject: Hello world\n\nFirst line preview.\nSecond line body.\n"
        );

        $this->runCommand($tempRoot, 'git init');
        $this->runCommand($tempRoot, 'git config user.name "Forum Rewrite Tests"');
        $this->runCommand($tempRoot, 'git config user.email "forum-rewrite-tests@example.invalid"');
        $this->runCommand(
            $tempRoot,
            'git add records/posts/root-001.txt && GIT_AUTHOR_DATE=2026-04-10T12:00:00Z GIT_COMMITTER_DATE=2026-04-10T12:00:00Z git commit -m "Add legacy post"'
        );

        $repository = new CanonicalRecordRepository($tempRoot);
        $repository->preloadLegacyPostCreatedAts(['records/posts/root-001.txt']);
        $record = $repository->loadPost('records/posts/root-001.txt');

        assertSame('2026-04-10T12:00:00Z', $record->createdAt);
    }

    public function testRepositoryRejectsThreadLabelPathMismatch(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        rename(
            $tempRoot . '/records/thread-labels/thread-label-20260415153000-ab12cd34.txt',
            $tempRoot . '/records/thread-labels/not-the-record-id.txt'
        );
        $repository = new CanonicalRecordRepository($tempRoot);

        assertThrows(
            static fn () => $repository->loadThreadLabel('records/thread-labels/not-the-record-id.txt'),
            'Thread-label record path must match Record-ID.'
        );
    }

    public function testRepositoryRejectsThreadSubjectPathMismatch(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        rename(
            $tempRoot . '/records/thread-subjects/thread-subject-20260415153000-ab12cd34.txt',
            $tempRoot . '/records/thread-subjects/not-the-record-id.txt'
        );
        $repository = new CanonicalRecordRepository($tempRoot);

        assertThrows(
            static fn () => $repository->loadThreadSubject('records/thread-subjects/not-the-record-id.txt'),
            'Thread-subject record path must match Record-ID.'
        );
    }

    public function testRepositoryRejectsPostReactionPathMismatch(): void
    {
        $tempRoot = $this->createTempFixtureRoot();
        mkdir($tempRoot . '/records/post-reactions');
        file_put_contents(
            $tempRoot . '/records/post-reactions/not-the-record-id.txt',
            "Record-ID: post-reaction-20260415153000-ab12cd34\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: reply-001\nOperation: add\nTags: flag\n\n"
        );
        $repository = new CanonicalRecordRepository($tempRoot);

        assertThrows(
            static fn () => $repository->loadPostReaction('records/post-reactions/not-the-record-id.txt'),
            'Post-reaction record path must match Record-ID.'
        );
    }

    public function testCanonicalPathResolverMatchesSpecs(): void
    {
        assertSame('records/posts/root-001.txt', CanonicalPathResolver::post('root-001'));
        assertSame(
            'records/identity/identity-openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt',
            CanonicalPathResolver::identity('0168ff20eb09c3ea6193bd3c92a73aa7d20a0954')
        );
        assertSame(
            'records/public-keys/openpgp-0168FF20EB09C3EA6193BD3C92A73AA7D20A0954.asc',
            CanonicalPathResolver::publicKey('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954')
        );
        assertSame(
            'records/approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt',
            CanonicalPathResolver::approvalSeed('0168ff20eb09c3ea6193bd3c92a73aa7d20a0954')
        );
        assertSame(
            'records/thread-labels/thread-label-20260415153000-ab12cd34.txt',
            CanonicalPathResolver::threadLabel('thread-label-20260415153000-ab12cd34')
        );
        assertSame(
            'records/thread-subjects/thread-subject-20260415153000-ab12cd34.txt',
            CanonicalPathResolver::threadSubject('thread-subject-20260415153000-ab12cd34')
        );
        assertSame(
            'records/post-reactions/post-reaction-20260415153000-ab12cd34.txt',
            CanonicalPathResolver::postReaction('post-reaction-20260415153000-ab12cd34')
        );
        assertSame(
            'records/post-retractions/post-retraction-reply-001.txt',
            CanonicalPathResolver::postRetraction('post-retraction-reply-001')
        );
        assertSame(
            'records/feature-flag-changes/feature-flag-change-20261009120000-ab12cd34.txt',
            CanonicalPathResolver::featureFlagChange('feature-flag-change-20261009120000-ab12cd34')
        );
        assertSame('records/instance/public.txt', CanonicalPathResolver::instancePublic());
        assertSame('records/instance/feature-flags.txt', CanonicalPathResolver::featureFlags());
    }

    private function localWriteServiceForBuilderTests(): LocalWriteService
    {
        $repositoryRoot = dirname($this->fixtureRoot);

        return new LocalWriteService(
            $repositoryRoot,
            sys_get_temp_dir() . '/unused-builder.sqlite3',
            sys_get_temp_dir() . '/unused-builder-public',
            new CanonicalRecordRepository($repositoryRoot)
        );
    }

    private function postRetractionContents(): string
    {
        return "Record-ID: post-retraction-reply-001\nCreated-At: 2026-10-13T12:00:00Z\nPost-ID: reply-001\nOperation: retract\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n";
    }

    private function invitationContents(string $action, string $authorIdentityId, ?string $destination = null, string $postId = 'reply-invite-001'): string
    {
        $body = "Invitation-ID: invite-0123456789abcdef\n"
            . "Invitation-Action: {$action}\n"
            . 'Verification-Hash: sha256:' . str_repeat('a', 64) . "\n";
        if ($action === 'issue') {
            $body .= "Expires-At: 2026-12-31T23:59:59Z\n";
            if ($destination !== null) {
                $body .= "Destination: {$destination}\n";
            }
        }

        return "Post-ID: {$postId}\n"
            . "Created-At: 2026-07-19T20:05:00Z\n"
            . "Board-Tags: identity invitation internal\n"
            . "Thread-ID: root-001\n"
            . "Parent-ID: root-001\n"
            . "Author-Identity-ID: {$authorIdentityId}\n\n"
            . $body . "\n";
    }

    private function readFixture(string $relativePath): string
    {
        $path = $this->fixtureRoot . '/' . $relativePath;
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read fixture: ' . $path);
        }

        return $contents;
    }

    private function createTempFixtureRoot(): string
    {
        $tempRoot = sys_get_temp_dir() . '/forum-rewrite-tests-' . bin2hex(random_bytes(6));
        mkdir($tempRoot, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $tempRoot);

        return $tempRoot;
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $targetPath = $destination . '/' . $iterator->getSubPathName();

            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0777, true);
                }

                continue;
            }

            copy($item->getPathname(), $targetPath);
        }
    }

    private function runCommand(string $cwd, string $command): void
    {
        $output = [];
        $exitCode = 0;
        exec('cd ' . escapeshellarg($cwd) . ' && ' . $command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Command failed: ' . implode("\n", $output));
        }
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException('Failed asserting that values are identical.');
        }
    }
}

if (!function_exists('assertNullValue')) {
    function assertNullValue(mixed $actual): void
    {
        if ($actual !== null) {
            throw new RuntimeException('Failed asserting that value is null.');
        }
    }
}

if (!function_exists('assertTrue')) {
    function assertTrue(bool $actual): void
    {
        if ($actual !== true) {
            throw new RuntimeException('Failed asserting that value is true.');
        }
    }
}

if (!function_exists('assertThrows')) {
    function assertThrows(callable $callback, string $expectedMessage): void
    {
        try {
            $callback();
        } catch (CanonicalRecordParseException $exception) {
            if ($exception->getMessage() !== $expectedMessage) {
                throw new RuntimeException('Unexpected exception message: ' . $exception->getMessage());
            }

            return;
        }

        throw new RuntimeException('Expected CanonicalRecordParseException was not thrown.');
    }
}
