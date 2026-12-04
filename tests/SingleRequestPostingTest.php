<?php
require_once __DIR__.'/SignedPostIdentityTest.php';
require_once __DIR__.'/Support/ReadModelSnapshot.php';
use ForumRewrite\Write\{LocalWriteService,SignedPostTransaction};
use ForumRewrite\Canonical\CanonicalRecordRepository;
final class SingleRequestPostingTest
{
    /** A signed post updates the read model in place, and the result equals a full rebuild. */
    public function testSignedPostsMatchAFullRebuild(): void
    {
        $cases = [
            'new identity thread' => ['new' => true, 'reply' => false, 'body' => "Hello\n"],
            'new identity reply' => ['new' => true, 'reply' => true, 'body' => "Hello\n"],
            'known identity thread' => ['new' => false, 'reply' => false, 'body' => "Hello again\n"],
            'known identity reply' => ['new' => false, 'reply' => true, 'body' => "Hello again\n"],
            'thread with labels in its body' => ['new' => false, 'reply' => false, 'body' => "Tagged #upvote\n"],
            'reply with a title directive' => ['new' => false, 'reply' => 'own', 'body' => "title: A better title\n\nRetitled\n"],
        ];
        foreach ($cases as $name => $case) {
            [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            $input = SignedPostIdentityTest::bundle();
            // A thread by someone else gives new-identity replies a target.
            $target = $writer->createThread(['board_tags' => 'general', 'subject' => 'Target', 'body' => 'Reply here']);
            $own = $case['new'] ? null : $writer->createSignedPost($input);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();

            $replyTo = $case['reply'] === 'own' ? $own['post_id'] : ($case['reply'] ? $target['thread_id'] : null);
            $record = $this->signedRecord($input, $replyTo, $case['body']);
            $bundle = ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)] + $input;
            if (!$case['new']) unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']);
            $result = $writer->createSignedPost($bundle);

            assertSame('ok', $result['status'], $name);
            assertSame(false, isset($result['refresh_pending']), $name);
            assertSame(true, $result['read_model_update'] === 'targeted', $name . ': updated in place');
            $targeted = ReadModelSnapshot::take($db);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();
            assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($db), $targeted), $name);
            $written = trim((new \ForumRewrite\Write\SignedPostTransaction($root))->git(['show', '--name-only', '--format=', 'HEAD']));
            if (str_contains($name, 'labels')) assertStringContains('records/thread-labels/', $written, $name . ': label record written');
            if (str_contains($name, 'title')) assertStringContains('subject', $written, $name . ': title record written');
        }
    }

    public function testReplayWithACurrentReadModelDoesNotRefresh(): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
        $input = SignedPostIdentityTest::bundle();
        $writer->createSignedPost($input);
        clearstatcache(true, $db);
        $inode = fileinode($db);

        $replay = $writer->createSignedPost($input);

        assertSame(true, $replay['replayed']);
        assertSame('current', $replay['read_model_update']);
        clearstatcache(true, $db);
        assertSame($inode, fileinode($db), 'no rebuild swapped in a new file');
    }

    /** A skewed signed post publishes as signed and sorts by when it arrived, in place and after a rebuild. */
    public function testSkewedSignedPostsPublishWithReceipt(): void
    {
        foreach (['20 minutes behind' => [-1200, false], 'a day ahead' => [86400, false], 'reply an hour behind' => [-3600, true]] as $name => [$offset, $reply]) {
            [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            $input = SignedPostIdentityTest::bundle();
            $own = $writer->createSignedPost($input);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();

            $record = $this->signedRecord($input, $reply ? $own['post_id'] : null, "Late #upvote\n", $offset);
            $bundle = ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)] + $input;
            unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']);
            $before = time();
            $result = $writer->createSignedPost($bundle);

            assertSame('ok', $result['status'], $name);
            assertSame($record, file_get_contents($root . '/' . $result['record_path']), $name . ': stored as signed');
            $received = \ForumRewrite\Canonical\RecordReceipt::parse((string) @file_get_contents($root . '/' . $result['record_path'] . '.received'));
            assertSame(true, $received !== null && strtotime($received) >= $before && strtotime($received) <= time(), $name . ': receipt written');
            $written = trim((new SignedPostTransaction($root))->git(['show', '--name-only', '--format=', 'HEAD']));
            assertStringContains($result['record_path'] . '.received', $written, $name . ': receipt committed with the post');

            $pdo = new PDO('sqlite:' . $db);
            $createdAt = static fn (): string => (string) $pdo->query('SELECT created_at FROM posts WHERE post_id = ' . $pdo->quote($result['post_id']))->fetchColumn();
            assertSame($received, $createdAt(), $name . ': sorts by arrival in place');
            if (!$reply) assertSame($received, (string) $pdo->query('SELECT root_post_created_at FROM threads WHERE root_post_id = ' . $pdo->quote($result['post_id']))->fetchColumn(), $name . ': thread time');
            $targeted = ReadModelSnapshot::take($db);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();
            assertSame([], ReadModelSnapshot::differences(ReadModelSnapshot::take($db), $targeted), $name . ': rebuild agrees');

            assertSame(true, $writer->createSignedPost($bundle)['replayed'], $name . ': exact retry replays');
        }
    }

    /** A post whose headers are all authored but out of order is stored exactly as signed and reads back everywhere. */
    public function testReorderedHeadersPublishAsSigned(): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        [$destination] = SignedPostIdentityTest::helper('createTempEnvironment');
        $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
        $input = SignedPostIdentityTest::bundle();
        $writer->createSignedPost($input);
        [$headers, $body] = explode("\n\n", $this->signedRecord($input, null, "Out of order\n"), 2);
        $record = implode("\n", array_reverse(explode("\n", $headers))) . "\n\n" . $body;
        $bundle = ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)] + $input;
        unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']);

        $result = $writer->createSignedPost($bundle);
        assertSame('ok', $result['status']);
        assertSame($record, file_get_contents($root . '/' . $result['record_path']));
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root, $db, new CanonicalRecordRepository($root)))->rebuild();
        $pdo = new PDO('sqlite:' . $db);
        assertSame('Signed thread', (string) $pdo->query('SELECT subject FROM threads WHERE root_post_id = ' . $pdo->quote($result['post_id']))->fetchColumn());
        $plan = (new \ForumRewrite\Import\ContentImportPlanner())->plan($root, $destination);
        assertSame('import', $plan[$result['record_path']]['state']);
        assertSame(true, $writer->createSignedPost($bundle)['replayed']);
    }

    /** A signed post that verifies but breaks an authoring rule is kept off the record, not refused. */
    public function testSignedPostsThatBreakARuleAreStaged(): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
        $input = SignedPostIdentityTest::bundle();
        $writer->createSignedPost($input);
        $tx = new SignedPostTransaction($root);
        $head = trim($tx->git(['rev-parse', 'HEAD']));
        $sign = static fn (string $record): array => ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)];
        $known = static function (array $bundle): array { unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']); return $bundle; };

        $cases = [
            'emoji' => [$this->signedRecord($input, null, "Cypher recap \u{1F3A4}\n"), 'body', true],
            'CR LF' => [str_replace("\n", "\r\n", $this->signedRecord($input, null, "Windows\n")), 'record', false],
            'no final LF' => [$this->signedRecord($input, null, "No newline"), '', false],
            'unknown header' => [str_replace("Subject: Signed thread\n", "Subject: Signed thread\nImported-Score-Seed: 99\n", $this->signedRecord($input, null, "Seed\n")), 'record', false],
        ];
        foreach ($cases as $name => [$record, $field, $hasChars]) {
            $bundle = $known($sign($record) + $input);
            $result = $writer->createSignedPost($bundle);
            assertSame('staged', $result['status'], $name);
            assertSame($field, $result['field'], $name . ': field');
            assertSame($hasChars, $result['chars'] !== [], $name . ': character positions');
            if ($name === 'emoji') assertSame('U+1F3A4', $result['chars'][0]['codepoint']);
            if ($name === 'unknown header') assertSame('Unsupported header: Imported-Score-Seed.', $result['reason']);
            if ($name === 'CR LF') assertSame('Records use LF line endings, not CR LF.', $result['reason']);
            $stored = $writer->stagedSubmissions()->find($result['post_id']);
            assertSame($record, $stored['record'], $name . ': exact bytes kept');
            assertSame($result['staged_at'], $writer->createSignedPost($bundle)['staged_at'], $name . ': exact retry returns the same item');
        }
        assertSame($head, trim($tx->git(['rev-parse', 'HEAD'])), 'nothing staged reaches the records');
        assertSame('', trim($tx->git(['status', '--porcelain', '--', 'records'])));
        assertSame(false, str_contains(implode("\n", glob($root . '/records/**/*') ?: []), 'staged'));

        // Not the author's to fix: a bad signature and an unknown key are still refused.
        $bad = $known(['canonical_record' => $this->signedRecord($input, null, "Bad \u{1F3A4}\n"), 'detached_signature' => $sign("x\n")['detached_signature']] + $input);
        try { $writer->createSignedPost($bad); throw new LogicException('Expected refusal'); } catch (RuntimeException $e) { assertSame(false, $e instanceof LogicException); }
        [$root2, $db2, $artifacts2] = SignedPostIdentityTest::helper('createTempEnvironment');
        $fresh = new LocalWriteService($root2, $db2, $artifacts2, new CanonicalRecordRepository($root2));
        $first = $sign($this->signedRecord($input, null, "First \u{1F3A4}\n")) + $input;
        try { $fresh->createSignedPost($first); throw new LogicException('Expected refusal'); } catch (RuntimeException $e) { assertSame(false, $e instanceof LogicException); }

        // The per-author cap protects the store.
        for ($i = count($cases); $i < \ForumRewrite\Write\StagedSubmissionStore::PER_AUTHOR; $i++) {
            assertSame('staged', $writer->createSignedPost($known($sign($this->signedRecord($input, null, "Filler {$i} \u{1F3A4}\n")) + $input))['status']);
        }
        try { $writer->createSignedPost($known($sign($this->signedRecord($input, null, "One too many \u{1F3A4}\n")) + $input)); throw new LogicException('Expected cap'); }
        catch (RuntimeException $e) { assertStringContains('staged posts', $e->getMessage()); }
    }

    /** The author's signed fix with the same post ID publishes a staged post and clears the staged copy. */
    public function testSignedFixPublishesAStagedPost(): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
        $input = SignedPostIdentityTest::bundle();
        $writer->createSignedPost($input);
        $send = static function (string $record) use ($writer, $input): array {
            $bundle = ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)] + $input;
            unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']);
            return $writer->createSignedPost($bundle);
        };

        // Sent 20 minutes ago with an emoji; the fix keeps that post ID and Created-At.
        $staged = $this->signedRecord($input, null, "Cypher recap \u{1F3A4}\n", -1200);
        $postId = $send($staged)['post_id'];
        $stillBad = str_replace("\u{1F3A4}", "\u{1F3B6}", $staged);
        assertSame('U+1F3B6', $send($stillBad)['chars'][0]['codepoint'], 'a second bad fix updates the reason');
        assertSame(1, count($writer->stagedSubmissions()->listFor(null)));

        $fixed = str_replace(" \u{1F3A4}", '', $staged);
        $published = $send($fixed);
        assertSame('ok', $published['status']);
        assertSame($postId, $published['post_id']);
        assertSame($fixed, file_get_contents($root . '/' . $published['record_path']));
        assertSame(null, $writer->stagedSubmissions()->find($postId), 'staged copy discarded');
        assertSame(true, is_file($root . '/' . $published['record_path'] . '.received'), 'the old Created-At gets a receipt');
        $pdo = new PDO('sqlite:' . $db);
        assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM posts WHERE post_id = ' . $pdo->quote($postId))->fetchColumn());
        assertSame(true, $send($fixed)['replayed']);

        // A staged copy under someone else's key is left alone when this author publishes the ID.
        $other = $this->signedRecord($input, null, "Mine\n");
        preg_match('/^Post-ID: (.+)$/m', $other, $id);
        $writer->stagedSubmissions()->stage($id[1], 'openpgp:' . str_repeat('c', 40), null, "x\n", "s\n", 'r', '', [], time());
        assertSame('ok', $send($other)['status']);
        assertSame('openpgp:' . str_repeat('c', 40), $writer->stagedSubmissions()->find($id[1])['author_identity_id']);
    }

    private function signedRecord(array $input, ?string $threadId, string $body, int $offset = 0): string
    {
        preg_match('/^Author-Identity-ID: (.+)$/m', $input['canonical_record'], $author);
        $time = gmdate('Y-m-d\TH:i:s\Z', time() + $offset);
        $id = ($threadId === null ? 'thread-' : 'reply-') . gmdate('YmdHis', time() + $offset) . '-' . bin2hex(random_bytes(16));
        $headers = "Post-ID: {$id}\nCreated-At: {$time}\nBoard-Tags: general\n";
        if ($threadId !== null) $headers .= "Thread-ID: {$threadId}\nParent-ID: {$threadId}\n";
        $headers .= "Author-Identity-ID: {$author[1]}\n";
        if ($threadId === null) $headers .= "Subject: Signed thread\n";

        return $headers . "\n" . $body;
    }

    public function testFirstPostAndReplayKeepSeparateBootstrap(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $writer=new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root));
        $input=SignedPostIdentityTest::bundle(); $tx=new SignedPostTransaction($root);
        $before=(int)trim($tx->git(['rev-list','--count','HEAD']));
        $result=$writer->createSignedPost($input);
        assertSame(false,$result['replayed']); assertSame(false,isset($result['refresh_pending']));
        assertSame($before+1,(int)trim($tx->git(['rev-list','--count','HEAD'])));
        assertSame($input['canonical_record'],file_get_contents($root.'/'.$result['record_path']));
        assertSame(false,$result['bootstrap_post_id']===$result['post_id']);
        $input['detached_signature']=str_replace("\n","\r\n",$input['detached_signature']);
        $input['public_key']=str_replace("\n","\r\n",$input['public_key']);
        $retry=$writer->createSignedPost($input); assertSame(true,$retry['replayed']); assertSame($result['commit_sha'],$retry['commit_sha']);
        unset($input['public_key'],$input['bootstrap_record'],$input['bootstrap_signature']);
        assertSame(true,$writer->createSignedPost($input)['replayed']);
        assertSame($before+1,(int)trim($tx->git(['rev-list','--count','HEAD'])));
        $pdo=new PDO('sqlite:'.$db); assertSame(1,(int)$pdo->query("SELECT post_count FROM profiles WHERE identity_id='".$result['identity_id']."'")->fetchColumn());
    }
    public function testReplyReusesIdentityAndRefreshFailureIsAccepted(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $writer=new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root));
        $input=SignedPostIdentityTest::bundle(); $first=$writer->createSignedPost($input);
        $reply=str_replace(['Post-ID: thread-',"Subject: Test\n"],['Post-ID: reply-',''],$input['canonical_record']);
        $reply=str_replace('Author-Identity-ID:',"Thread-ID: {$first['post_id']}\nParent-ID: {$first['post_id']}\nAuthor-Identity-ID:",$reply);
        $input['canonical_record']=$reply; $input['detached_signature']=SignedPostIdentityTest::helper('signCanonicalRecord',SignedPostIdentityTest::$home,$reply);
        $input['bootstrap_record']=str_replace('bootstrap-', 'bootstrap-', $input['bootstrap_record']);
        $result=$writer->createSignedPost($input); assertSame($first['bootstrap_post_id'],$result['bootstrap_post_id']);
        $pdo=new PDO('sqlite:'.$db); assertSame(2,(int)$pdo->query("SELECT post_count FROM profiles WHERE identity_id='".$first['identity_id']."'")->fetchColumn());
        $broken=new class($root,$db,$artifacts,new CanonicalRecordRepository($root)) extends LocalWriteService {
            protected function rebuildReadModel(): array { throw new RuntimeException('injected refresh failure'); }
        };
        // A stale read model sends the write down the full-rebuild path, where the failure is injected.
        (new \ForumRewrite\ReadModel\ReadModelStaleMarker($db))->mark(['reason'=>'test']);
        $result=$broken->createSignedPost($input); assertSame(true,$result['refresh_pending']); assertSame('ok',$result['status']);
        assertSame(false,isset($writer->createSignedPost($input)['refresh_pending']));
    }
    public function testSignedReplyCarriesHiddenThemeHeader(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $writer=new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root));
        $input=SignedPostIdentityTest::bundle(); $first=$writer->createSignedPost($input);
        $reply=str_replace(['Post-ID: thread-',"Subject: Test\n"],['Post-ID: reply-',''],$input['canonical_record']);
        $reply=str_replace('Author-Identity-ID:',"Thread-ID: {$first['post_id']}\nParent-ID: {$first['post_id']}\nAuthor-Identity-ID:",$reply);
        $reply=preg_replace('/\n\n/',"\nTheme: midnight\n\n",$reply,1);
        $input['canonical_record']=$reply; $input['detached_signature']=SignedPostIdentityTest::helper('signCanonicalRecord',SignedPostIdentityTest::$home,$reply);
        $result=$writer->createSignedPost($input);
        assertSame('ok',$result['status']);
        assertSame($reply,file_get_contents($root.'/'.$result['record_path']));
        assertSame('midnight',(new CanonicalRecordRepository($root))->loadPost($result['record_path'])->theme);
    }
    /** Quill's Agent header after Subject publishes as signed, and the read model keeps the declaration. */
    public function testSignedThreadCarriesAgentHeader(): void
    {
        [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
        $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
        $input = SignedPostIdentityTest::bundle();
        $writer->createSignedPost($input);
        $record = preg_replace('/\n\n/', "\nAgent: yes\n\n", $this->signedRecord($input, null, "Written by an agent\n"), 1);
        $bundle = ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)] + $input;
        unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']);
        $result = $writer->createSignedPost($bundle);
        assertSame('ok', $result['status']);
        assertSame($record, file_get_contents($root . '/' . $result['record_path']));
        assertSame(true, (new CanonicalRecordRepository($root))->loadPost($result['record_path'])->agent);
        $pdo = new PDO('sqlite:' . $db);
        assertSame(1, (int) $pdo->query('SELECT agent_declared FROM posts WHERE post_id = ' . $pdo->quote($result['post_id']))->fetchColumn());
    }
    /** A signed agent reply to a thread that asks for no agent replies is staged for its author, not published. */
    public function testSignedAgentReplyToNoRepliesThreadIsStaged(): void
    {
        putenv('FORUM_AGENT_OPT_OUT_ENABLED=1');
        try {
            [$root, $db, $artifacts] = SignedPostIdentityTest::helper('createTempEnvironment');
            $writer = new LocalWriteService($root, $db, $artifacts, new CanonicalRecordRepository($root));
            $input = SignedPostIdentityTest::bundle();
            $writer->createSignedPost($input);
            $target = $writer->createThread(['board_tags' => 'general', 'subject' => 'People only', 'body' => "Asking people.\n\nagents: no-replies"]);
            $record = preg_replace('/\n\n/', "\nAgent: yes\n\n", $this->signedRecord($input, $target['thread_id'], "An agent answer\n"), 1);
            $bundle = ['canonical_record' => $record, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $record)] + $input;
            unset($bundle['public_key'], $bundle['bootstrap_record'], $bundle['bootstrap_signature']);
            $result = $writer->createSignedPost($bundle);
            assertSame('staged', $result['status']);
            assertStringContains('no agent replies', $result['reason']);

            // The same person replying with --human (Agent: no) publishes.
            $human = preg_replace('/\n\n/', "\nAgent: no\n\n", $this->signedRecord($input, $target['thread_id'], "A person's answer\n", 1), 1);
            $humanBundle = ['canonical_record' => $human, 'detached_signature' => SignedPostIdentityTest::helper('signCanonicalRecord', SignedPostIdentityTest::$home, $human)] + $input;
            unset($humanBundle['public_key'], $humanBundle['bootstrap_record'], $humanBundle['bootstrap_signature']);
            assertSame('ok', $writer->createSignedPost($humanBundle)['status']);
        } finally {
            putenv('FORUM_AGENT_OPT_OUT_ENABLED');
        }
    }

    public function testAgedReplayAndConflictingSignedContent(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $input=SignedPostIdentityTest::bundle();
        foreach(['canonical_record','bootstrap_record'] as $field) {
            $input[$field]=preg_replace('/Created-At: [^\n]+/', 'Created-At: 2020-01-01T00:00:00Z',$input[$field]);
            $input[$field]=preg_replace('/(thread|bootstrap)-[0-9]{14}-/','$1-20200101000000-',$input[$field]);
            $sig=$field==='canonical_record' ? 'detached_signature' : 'bootstrap_signature';
            $input[$sig]=SignedPostIdentityTest::helper('signCanonicalRecord',SignedPostIdentityTest::$home,$input[$field]);
        }
        $bundle=(new \ForumRewrite\Write\SignedPostIdentity($root,new \ForumRewrite\Write\SignedPostBundleValidator()))->resolve($input);
        $path=\ForumRewrite\Canonical\CanonicalPathResolver::datedPost($bundle['post']->postId,$bundle['post']->createdAt);
        $files=$bundle['files']+[$path=>$input['canonical_record'],$path.'.asc'=>$input['detached_signature']];
        (new SignedPostTransaction($root))->accept($files);
        $writer=new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root));
        assertSame(true,$writer->createSignedPost($input)['replayed']);
        $input['canonical_record']=str_replace('Hello','Different',$input['canonical_record']);
        $input['detached_signature']=SignedPostIdentityTest::helper('signCanonicalRecord',SignedPostIdentityTest::$home,$input['canonical_record']);
        try { $writer->createSignedPost($input); throw new LogicException('Expected conflict'); } catch(RuntimeException $e) { assertSame(409,$e->getCode()); }
    }
    public function testConcurrentFirstPostsKeepOneBootstrap(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $one=SignedPostIdentityTest::bundle(); $two=$one;
        foreach(['canonical_record','bootstrap_record'] as $field) {
            $two[$field]=preg_replace('/(-[a-f0-9]{32})\n/', '-'.bin2hex(random_bytes(16))."\n",$two[$field],1);
            $sig=$field==='canonical_record' ? 'detached_signature' : 'bootstrap_signature';
            $two[$sig]=SignedPostIdentityTest::helper('signCanonicalRecord',SignedPostIdentityTest::$home,$two[$field]);
        }
        $children=[];
        foreach([$one,$two] as $i=>$input) {
            $pid=pcntl_fork(); if($pid===0) {
                try { $r=(new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root)))->createSignedPost($input); file_put_contents($root.'/result-'.$i,serialize($r)); exit(0); }
                catch(Throwable $e) { file_put_contents($root.'/result-'.$i,$e->getMessage()); exit(1); }
            } $children[]=$pid;
        }
        foreach($children as $i=>$pid) { pcntl_waitpid($pid,$status); assertSame(0,pcntl_wexitstatus($status),(string)file_get_contents($root.'/result-'.$i)); }
        $a=unserialize(file_get_contents($root.'/result-0')); $b=unserialize(file_get_contents($root.'/result-1'));
        assertSame($a['bootstrap_post_id'],$b['bootstrap_post_id']);
        $pdo=new PDO('sqlite:'.$db); assertSame(2,(int)$pdo->query("SELECT post_count FROM profiles WHERE identity_id='".$a['identity_id']."'")->fetchColumn());
        assertSame(1,(int)$pdo->query("SELECT COUNT(*) FROM profiles WHERE identity_id='".$a['identity_id']."'")->fetchColumn());
    }
    public function testRemovalKeepsBootstrapAndRejectsReplay(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $input=SignedPostIdentityTest::bundle(); $writer=new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root));
        $r=$writer->createSignedPost($input);
        $prepared=$writer->prepareRetraction(['author_identity_id'=>$r['identity_id'],'post_id'=>$r['post_id']]);
        $prepared['detached_signature']=SignedPostIdentityTest::helper('signCanonicalRecord',SignedPostIdentityTest::$home,$prepared['canonical_record']);
        $prepared['author_identity_id']=$r['identity_id'];
        $writer->finalizePreparedRetraction($prepared);
        try { $writer->createSignedPost($input); throw new LogicException('Expected removed rejection'); } catch(RuntimeException $e) { assertSame(410,$e->getCode()); }
        assertSame(false,is_file($root.'/'.$r['record_path']));
        $identity=(new CanonicalRecordRepository($root))->loadIdentity(\ForumRewrite\Canonical\CanonicalPathResolver::identity(substr($r['identity_id'],8)));
        assertSame($r['bootstrap_post_id'],$identity->bootstrapByPost);
        assertSame('account bootstrap',(new CanonicalRecordRepository($root))->loadPost(\ForumRewrite\Canonical\CanonicalPathResolver::post($r['bootstrap_post_id']))->subject);
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root,$db,new CanonicalRecordRepository($root)))->rebuild();
        $pdo=new PDO('sqlite:'.$db); assertSame(1,(int)$pdo->query("SELECT COUNT(*) FROM profiles WHERE identity_id='".$r['identity_id']."'")->fetchColumn());
    }
    public function testApprovalRebuildAndSnapshotRestore(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $writer=new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root));
        $targetInput=SignedPostIdentityTest::bundle(); $target=$writer->createSignedPost($targetInput);
        $approver=$writer->createSignedPost(SignedPostIdentityTest::bundle()); $home=SignedPostIdentityTest::$home;
        SignedPostIdentityTest::helper('seedApprovedIdentity',$root,$approver['identity_id']);
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root,$db,new CanonicalRecordRepository($root)))->rebuild();
        $prepared=$writer->prepareApproval(['approver_identity_id'=>$approver['identity_id'],'target_identity_id'=>$target['identity_id'],'target_profile_slug'=>$target['profile_slug'],'thread_id'=>$target['bootstrap_post_id'],'parent_id'=>$target['bootstrap_post_id']]);
        $prepared['detached_signature']=SignedPostIdentityTest::helper('signCanonicalRecord',$home,$prepared['canonical_record']);
        $prepared['author_identity_id']=$approver['identity_id'];
        $writer->finalizePreparedApproval($prepared);
        $pdo=new PDO('sqlite:'.$db); assertSame(1,(int)$pdo->query("SELECT is_approved FROM profiles WHERE identity_id='".$target['identity_id']."'")->fetchColumn());
        $before=file_get_contents($root.'/records/identity/identity-'.str_replace(':','-',$target['identity_id']).'.txt');
        $writer->createSignedPost($targetInput);
        assertSame($before,file_get_contents($root.'/records/identity/identity-'.str_replace(':','-',$target['identity_id']).'.txt'));
        $archive=(new \ForumRewrite\Images\ImageBackup($root,$db))->export('tar.gz');
        $dest=$root.'-restore'; mkdir($dest);
        $r=\ForumRewrite\Support\BoundedProcess::run(['tar','-xzf',$archive['path'],'-C',$dest],new \ForumRewrite\Support\OperationBudget(20),1024*1024,'extract');
        assertSame(0,$r['exit_code']); $restored=$dest.'/repository';
        assertSame($targetInput['canonical_record'],file_get_contents($restored.'/'.$target['record_path']));
        assertSame($targetInput['detached_signature'],file_get_contents($restored.'/'.$target['signature_path']));
        (new \ForumRewrite\ReadModel\ReadModelBuilder($restored,$dest.'/read.sqlite3',new CanonicalRecordRepository($restored)))->rebuild();
        $restoredPdo=new PDO('sqlite:'.$dest.'/read.sqlite3');
        assertSame(1,(int)$restoredPdo->query("SELECT is_approved FROM profiles WHERE identity_id='".$target['identity_id']."'")->fetchColumn());
        file_put_contents($dest.'/unused.php','<?php return [];');
        $command=['env','FORUM_REPOSITORY_ROOT='.$root,'FORUM_SECRETS_PATH='.$dest.'/unused.php','FORUM_STATIC_HTML_ROOT='.$dest.'/static','FORUM_PUBLIC_ARTIFACT_ROOT='.$artifacts,dirname(__DIR__).'/v3','rebuild',$root,$db];
        $rebuilt=\ForumRewrite\Support\BoundedProcess::run($command,new \ForumRewrite\Support\OperationBudget(60),2*1024*1024,'CLI rebuild');
        assertSame(0,$rebuilt['exit_code'],$rebuilt['stdout'].$rebuilt['stderr']);
        assertSame(true,$writer->createSignedPost($targetInput)['replayed']);
        // Existing importer expects records/ at archive root, unlike snapshot exports.
        $repack=\ForumRewrite\Support\BoundedProcess::run(['tar','-czf',$dest.'/import.tar.gz','-C',$restored,'records'],new \ForumRewrite\Support\OperationBudget(20),1024*1024,'repack unchanged records');
        assertSame(0,$repack['exit_code']);
        [$importRoot,$importDb,$importArtifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $import=\ForumRewrite\Support\BoundedProcess::run(['env','FORUM_REPOSITORY_ROOT='.$importRoot,'FORUM_SECRETS_PATH='.$dest.'/unused.php',dirname(__DIR__).'/v3','import-repository',$dest.'/import.tar.gz',$importRoot,$importDb,$importArtifacts],new \ForumRewrite\Support\OperationBudget(60),2*1024*1024,'CLI import');
        assertSame(0,$import['exit_code'],'import exit '.var_export($import,true));
        assertSame($targetInput['canonical_record'],file_get_contents($importRoot.'/'.$target['record_path']),'imported post bytes');
        $imported=(new CanonicalRecordRepository($importRoot))->loadIdentity(\ForumRewrite\Canonical\CanonicalPathResolver::identity(substr($target['identity_id'],8)));
        assertSame($target['bootstrap_post_id'],$imported->bootstrapByPost,'imported bootstrap pointer');
        unlink($archive['path']);
    }
    public function testInvalidBundleDoesNotRegister(): void
    {
        [$root,$db,$artifacts]=SignedPostIdentityTest::helper('createTempEnvironment');
        $input=SignedPostIdentityTest::bundle(); $tx=new SignedPostTransaction($root); $before=$tx->git(['rev-parse','HEAD']);
        $input['bootstrap_signature']='invalid';
        try { (new LocalWriteService($root,$db,$artifacts,new CanonicalRecordRepository($root)))->createSignedPost($input); throw new LogicException('Expected rejection'); } catch(RuntimeException) {}
        assertSame($before,$tx->git(['rev-parse','HEAD'])); assertSame('',trim($tx->git(['status','--porcelain'])));
    }
}
