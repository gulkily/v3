<?php
require_once __DIR__.'/AgentPostingApiTest.php';
final class QuillClientTest
{
    /**
     * Quill keeps its keyring at <state-dir>/<16-hex site hash>/keyring (the full 64-hex hash for a
     * folder that already held a key). Under a long test root the gpg-agent socket paths (the longest is
     * S.gpg-agent.browser) pass the ~107-byte Unix socket limit and the agent cannot start unless
     * /run/user/<uid> exists (it does on desktop Linux, not in containers), so the test state dir stays short.
     */
    private static function stateDir(string $root, string $name): string
    {
        $dir=sys_get_temp_dir().'/f'.substr(hash('sha256',$root.'/'.$name),0,6);
        static $registered=[];
        if (!isset($registered[$dir])) {
            $registered[$dir]=true;
            register_shutdown_function(static function () use ($dir): void {
                foreach (glob($dir.'/*/keyring') ?: [] as $home) { \ForumRewrite\Security\GpgHomeCleaner::dispose($home); }
                @exec('rm -rf '.escapeshellarg($dir));
            });
        }
        return $dir;
    }
    /** Every Quill version and the interpreter that runs it; the HTTP tests run each one (docs/reference/multi_language_scripts.md). */
    private const CLIENTS = ['quill.py' => 'python3', 'quill.pl' => 'perl', 'quill.php' => 'php'];
    /** The version the current check runs; quill.py outside self::each(). */
    private static string $client = 'quill.py';

    /** Runs a check once per Quill version, naming the version in any failure. */
    private static function each(callable $check): void
    {
        foreach (array_keys(self::CLIENTS) as $client) {
            self::$client=$client;
            try { $check($client); }
            catch (Throwable $error) { throw new RuntimeException($client.': '.$error->getMessage(),0,$error); }
            finally { self::$client='quill.py'; }
        }
    }

    /** Downloads the current version from the test server, as an agent would. */
    private static function download(object $server, string $root): string
    {
        $script=$root.'/'.self::$client; file_put_contents($script,file_get_contents($server->url.'/'.self::$client));
        return $script;
    }

    /** Runs a script with the interpreter for its extension unless one is given. */
    public static function run(string $script, array $args, ?string $interpreter=null): array
    {
        $interpreter??=self::CLIENTS['quill.'.pathinfo($script,PATHINFO_EXTENSION)] ?? 'python3';
        $cmd=$interpreter.' '.escapeshellarg($script).' '.implode(' ',array_map('escapeshellarg',$args));
        exec($cmd.' 2>&1',$output,$code); return [$code,implode("\n",$output)];
    }
    public function testLostResponseResumeWithoutDuplicateForBothProtocols(): void
    {
        self::each(fn () => $this->checkLostResponseResumeWithoutDuplicateForBothProtocols());
    }

    private function checkLostResponseResumeWithoutDuplicateForBothProtocols(): void
    {
        foreach ([false,true] as $legacy) {
            [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
            try {
                $marker=$root.'/lose-response'; file_put_contents($marker,'yes');
                $router=$server->directory.'/public/router.php';
                $route=$legacy?'/api/create_prepared_post':'/api/create_signed_post';
                $hook='if ($_SERVER["REQUEST_URI"] === '.var_export($route,true).') ob_start(function($body) { if (is_file('.var_export($marker,true).')) { unlink('.var_export($marker,true).'); http_response_code(502); return "response lost"; } return $body; });';
                if ($legacy) $hook.='ob_start(fn($body) => preg_replace("/^POST \\/api\\/create_signed_post[^\\n]*\\n/m", "", $body));';
                file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
                $script=self::download($server,$root);
                file_put_contents($root.'/body.txt',"Recovery body.\n");
                $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client'),'--retries','0'];
                $write=['thread','--subject','Recovery','--markdown','--body-file',$root.'/body.txt'];
                [$code,$out]=self::run($script,array_merge($base,$write)); assertSame(2,$code,$out); assertStringContains('Resume:',$out);
                $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0];
                $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);$head=$tx->git(['rev-parse','HEAD']);
                [$code,$out]=self::run($script,array_merge($base,$write));assertSame(2,$code,$out);assertStringContains('Unresolved operation',$out);
                [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(0,$code,$out);
                assertSame($head,$tx->git(['rev-parse','HEAD']));
                \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
            } finally {$server->close();}
        }
    }

    public function testBusyRetriesAreBoundedAndExact(): void
    {
        self::each(fn () => $this->checkBusyRetriesAreBoundedAndExact());
    }

    private function checkBusyRetriesAreBoundedAndExact(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $counter=$root.'/attempts';$hashes=$root.'/hashes';
            $hook='if ($_SERVER["REQUEST_URI"] === "/api/create_signed_post") { $n=is_file('.var_export($counter,true).')?(int)file_get_contents('.var_export($counter,true).'):0; file_put_contents('.var_export($counter,true).', $n+1); file_put_contents('.var_export($hashes,true).',hash("sha256",file_get_contents("php://input"))."\n",FILE_APPEND); if($n<3) {http_response_code(503);header("Retry-After: 0");echo json_encode(["status"=>"busy","error"=>"busy","retry_after"=>0]);return;} }';
            $router=$server->directory.'/public/router.php';file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Busy body.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Busy','--body-file',$root.'/body.txt']));
            assertSame(2,$code,$out);assertSame('3',file_get_contents($counter));
            $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0];
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(0,$code,$out);
            assertSame(1,count(array_unique(file($hashes,FILE_IGNORE_NEW_LINES))));
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testConnectionThatNeverSentIsTriedAgain(): void
    {
        self::each(fn () => $this->checkConnectionThatNeverSentIsTriedAgain());
    }

    /** A curl on PATH that fails the publish with exit 35 (a reset TLS handshake) a set number of times. */
    private function checkConnectionThatNeverSentIsTriedAgain(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $real=trim((string) shell_exec('command -v curl')); assertTrue($real!=='','curl is needed');
            $bin=$root.'/bin'; mkdir($bin); $fails=$root.'/fails'; $tries=$root.'/tries';
            file_put_contents($bin.'/curl',"#!/bin/sh\nfor last; do :; done\ncase \"\$last\" in *'/api/create_signed_post')\n  echo x >> ".escapeshellarg($tries)."\n  n=\$(cat ".escapeshellarg($fails).")\n  if [ \"\$n\" -gt 0 ]; then echo \$((n-1)) > ".escapeshellarg($fails)."; echo 'curl: (35) Recv failure: Connection reset by peer' >&2; exit 35; fi;;\nesac\nexec ".escapeshellarg($real)." \"\$@\"\n");
            chmod($bin.'/curl',0755);
            $interpreter='env PATH='.escapeshellarg($bin.':'.getenv('PATH')).' '.self::CLIENTS[self::$client];
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Reset body.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);

            file_put_contents($fails,'2');
            $head=trim($tx->git(['rev-parse','HEAD']));
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Reset','--body-file',$root.'/body.txt']),$interpreter);
            assertSame(0,$code,$out); assertStringContains('Retry: connection failed before sending (curl exit 35); waiting 1 seconds (1/4)',$out);
            assertSame(3,count(file($tries))); assertSame(1,(int) $tx->git(['rev-list','--count',$head.'..HEAD']),$out);

            file_put_contents($fails,'5'); unlink($tries);
            [$code,$out]=self::run($script,array_merge($base,['reply','--thread',self::threadIdFrom($out),'--body-file',$root.'/body.txt']),$interpreter);
            assertSame(2,$code,$out); assertStringContains('Network outcome unknown: curl: (35) Recv failure: Connection reset by peer (5 tries)',$out);
            assertStringContains('waiting 8 seconds (4/4)',$out);
            assertStringContains('Resume:',$out); assertSame(5,count(file($tries)));
            $head=trim($tx->git(['rev-parse','HEAD']));
            $operation=trim((string) preg_replace('/^.*--resume /s','',strtok(substr($out,strpos($out,'Resume:')),"\n")));
            [$code,$out]=self::run($script,array_merge($base,['reply','--resume',$operation]),$interpreter);
            assertSame(0,$code,$out); assertSame(1,(int) $tx->git(['rev-list','--count',$head.'..HEAD']),$out);
            foreach (glob(self::stateDir($root,'client').'/*/keyring') ?: [] as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
        } finally {$server->close();}
    }

    public function testResumeTakesKeyOptionsThatNameTheSavedKey(): void
    {
        self::each(fn () => $this->checkResumeTakesKeyOptionsThatNameTheSavedKey());
    }

    /**
     * Agents add their usual key options to the printed Resume: line. The saved key's own options
     * resume; another key, or new content, is refused before any request, and neither that refusal
     * nor "Unresolved operation" files a trouble report, since nothing reached the site.
     */
    private function checkResumeTakesKeyOptionsThatNameTheSavedKey(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        $other=self::stateDir($root,'other').'/keyring';
        try {
            $marker=$root.'/lose-response'; file_put_contents($marker,'yes');
            $hook='if ($_SERVER["REQUEST_URI"] === "/api/create_signed_post") ob_start(function($body) { if (is_file('.var_export($marker,true).')) { unlink('.var_export($marker,true).'); http_response_code(502); return "response lost"; } return $body; });';
            $router=$server->directory.'/public/router.php';file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Resume with key options.\n");
            $state=self::stateDir($root,'client');
            $base=['--site',$server->url,'--state-dir',$state,'--retries','0'];
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo); $head=trim($tx->git(['rev-parse','HEAD']));
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Keys','--body-file',$root.'/body.txt'])); assertSame(2,$code,$out);
            $operation=glob($state.'/*/operation-*')[0]; $published=trim($tx->git(['rev-parse','HEAD']));
            $key=[]; foreach (file($operation.'/key.txt',FILE_IGNORE_NEW_LINES) as $line) { [$name,$value]=explode(': ',$line,2); $key[$name]=$value; }

            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Again','--body-file',$root.'/body.txt','--report-thread','thread-reports']));
            assertSame(2,$code,$out); assertStringContains('Unresolved operation',$out); assertStringNotContains('Trouble-report',$out);

            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation,'--body-file',$root.'/body.txt']));
            assertSame(2,$code,$out); assertStringContains('--resume sends the saved draft; drop --body-file and run the printed Resume: line.',$out);

            mkdir($other,0700,true);
            exec('gpg --homedir '.escapeshellarg($other).' --batch --pinentry-mode loopback --passphrase "" --quick-generate-key other-agent ed25519 sign 0 2>&1',$lines,$made); assertSame(0,$made,implode("\n",$lines));
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation,'--signing-key','other-agent','--gpg-home',$other,'--report-thread','thread-reports']));
            assertSame(2,$code,$out); assertStringContains('This operation signs with key '.$key['Fingerprint'].'; --signing-key and --gpg-home name another key.',$out);
            assertStringContains('Resume:',$out); assertStringNotContains('Trouble-report',$out);
            assertSame($published,trim($tx->git(['rev-parse','HEAD'])),'the refused resume sent nothing new');

            [$code,$out]=self::run($script,['--site',$server->url,'--state-dir',$state,'--no-report','thread','--resume',$operation,'--signing-key',$key['Fingerprint'],'--gpg-home',$key['Home']]);
            assertSame(0,$code,$out); assertStringContains('Post-ID: thread-',$out);
            assertSame(1,(int) $tx->git(['rev-list','--count',$head.'..HEAD']),$out);
            \ForumRewrite\Security\GpgHomeCleaner::dispose($key['Home']);
        } finally {\ForumRewrite\Security\GpgHomeCleaner::dispose($other); $server->close();}
    }

    private static function postIdFrom(string $out): string
    {
        assertTrue(preg_match('/^Post-ID: (\S+)/m',$out,$m)===1,$out);
        return $m[1];
    }

    private static function threadIdFrom(string $out): string
    {
        assertTrue(preg_match('/^Post-ID: (thread-\S+)/m',$out,$m)===1,$out);
        return $m[1];
    }

    public function testCharacterCorrectionPreservesOriginalPositionsAndKey(): void
    {
        self::each(fn () => $this->checkCharacterCorrectionPreservesOriginalPositionsAndKey());
    }

    private function checkCharacterCorrectionPreservesOriginalPositionsAndKey(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_UNICODE_AUTHORED_TEXT'=>'true']);
        try {
            $script=self::download($server,$root);
            // A no-break space is still rejected; arrows were accepted in c90eea84.
            $body="  Cafe\u{0301}\r\nx\u{00A0}\n";file_put_contents($root.'/body.txt',$body);
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            $write=['thread','--subject','Correction','--body-file',$root.'/body.txt'];
            [$code,$out]=self::run($script,array_merge($base,$write)); assertSame(2,$code,$out);assertStringContains('U+00A0 at body index 10',$out);
            $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0];assertSame($body,file_get_contents($operation.'/original-body.txt'));
            file_put_contents($root.'/body.txt',"Café accepted.\n");
            [$code,$out]=self::run($script,array_merge($base,$write));assertSame(0,$code,$out);
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testStagedPostIsReportedAndReplacedUnderItsId(): void
    {
        self::each(fn () => $this->checkStagedPostIsReportedAndReplacedUnderItsId());
    }

    private function checkStagedPostIsReportedAndReplacedUnderItsId(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_UNICODE_AUTHORED_TEXT'=>'true','FORUM_EMOJI_AUTHORED_TEXT'=>'false']);
        try {
            $script=self::download($server,$root);
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'staged')];
            file_put_contents($root.'/first.txt',"Registering this key.\n");
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','First','--body-file',$root.'/first.txt'])); assertSame(0,$code,$out);

            file_put_contents($root.'/body.txt',"Saturday ran long.\n");
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject',"Cypher recap \u{1F3A4}","--markdown",'--body-file',$root.'/body.txt']));
            assertSame(3,$code,$out);
            assertStringContains('Staged: the server kept this post but has not published it.',$out);
            assertStringContains('U+1F3A4 at subject index 13',$out);
            assertStringContains('View: '.$server->url.'/staged/',$out);
            preg_match('/^Post-ID: (thread-\S+)$/m',$out,$id);
            assertStringContains('thread --replace '.$id[1].' --body-file FIXED_DRAFT --subject SUBJECT',$out);
            assertSame(false,str_contains($out,'Resume:'),'a staged post is not an unresolved write');
            $operation=dirname(glob(self::stateDir($root,'staged').'/*/operation-*/operation.txt')[0]);
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',dirname(self::findOperation($root,$id[1]))]));
            assertSame(2,$code,$out); assertStringContains('was staged, not lost',$out);

            // Another write is not blocked, and the fix publishes under the staged ID.
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Unrelated','--body-file',$root.'/first.txt'])); assertSame(0,$code,$out);
            sleep(1); // The fix is signed in a later second than the staged post.
            [$code,$out]=self::run($script,array_merge($base,['thread','--replace',$id[1],'--subject','Cypher recap','--body-file',$root.'/body.txt']));
            assertSame(0,$code,$out); assertStringContains('Post-ID: '.$id[1],$out);
            $post=file_get_contents($server->url.'/api/get_post?post_id='.urlencode($id[1]));
            assertStringContains('Post-ID: '.$id[1],$post); assertStringContains('Saturday ran long.',$post);
            assertStringContains('Body-Format: markdown',$post);
            [$code,$out]=self::run($script,array_merge($base,['thread','--replace',$id[1],'--subject','Again','--body-file',$root.'/body.txt']));
            assertSame(2,$code,$out); assertStringContains('No staged operation for '.$id[1],$out);
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    private static function findOperation(string $root, string $postId, string $name='staged'): string
    {
        foreach (glob(self::stateDir($root,$name).'/*/operation-*/operation.txt') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'Post-ID: '.$postId."\n")) return $file;
        }
        throw new RuntimeException('No operation for '.$postId);
    }

    public function testInterruptedLegacyRegistrationResolvesSameIdentity(): void
    {
        self::each(fn () => $this->checkInterruptedLegacyRegistrationResolvesSameIdentity());
    }

    private function checkInterruptedLegacyRegistrationResolvesSameIdentity(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $marker=$root.'/lose-registration';file_put_contents($marker,'yes');
            $router=$server->directory.'/public/router.php';
            $hook='ob_start(fn($body) => preg_replace("/^POST \\/api\\/create_signed_post[^\\n]*\\n/m", "", $body)); if($_SERVER["REQUEST_URI"] === "/api/create_identity") ob_start(function($body) { if(is_file('.var_export($marker,true).')) {unlink('.var_export($marker,true).');http_response_code(502);return "lost";}return $body;});';
            file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Registered then resumed.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            $before=count(glob($repo.'/records/identity/*'));
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Recovery','--body-format','plain','--body-file',$root.'/body.txt'])); assertSame(2,$code,$out);
            $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0]; assertStringContains('registration-sending',file_get_contents($operation.'/operation.txt'));
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(0,$code,$out);
            assertStringContains('Body-Format: plain',file_get_contents($server->url.'/api/get_post?post_id='.self::postIdFrom($out)));
            assertSame($before+1,count(glob($repo.'/records/identity/*')));
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testLegacyMissingTokenAndUnknownReadDoNotReprepare(): void
    {
        self::each(fn () => $this->checkLegacyMissingTokenAndUnknownReadDoNotReprepare());
    }

    private function checkLegacyMissingTokenAndUnknownReadDoNotReprepare(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $marker=$root.'/block';file_put_contents($marker,'yes');
            $router=$server->directory.'/public/router.php';
            $hook='ob_start(fn($body) => preg_replace("/^POST \\/api\\/create_signed_post[^\\n]*\\n/m", "", $body)); if($_SERVER["REQUEST_URI"] === "/api/create_prepared_post" && is_file('.var_export($marker,true).')) {http_response_code(503);echo "busy";return;}';
            file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Uncertain.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client'),'--retries','0'];
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Recovery','--body-file',$root.'/body.txt']));assertSame(2,$code,$out);
            $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0];
            $head=(new \ForumRewrite\Write\SignedPostTransaction($repo))->git(['rev-parse','HEAD']);
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(2,$code,$out);assertStringContains('outcome is unresolved',$out);
            // Simulate saved ready state after interruption before its first finalization, with an expired token.
            unlink($marker);$meta=$operation.'/operation.txt';file_put_contents($meta,str_replace('State: sending','State: ready',file_get_contents($meta)));file_put_contents($operation.'/prepare_token.txt','expired');
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(2,$code,$out);
            assertSame($head,(new \ForumRewrite\Write\SignedPostTransaction($repo))->git(['rev-parse','HEAD']));
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testMemberDenialAndSigningFailurePreserveWork(): void
    {
        self::each(fn () => $this->checkMemberDenialAndSigningFailurePreserveWork());
    }

    private function checkMemberDenialAndSigningFailurePreserveWork(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_APPROVED_MEMBERS_ONLY'=>'true']);
        try {
            $script=self::download($server,$root);
            $body="Retained draft.\n";file_put_contents($root.'/body.txt',$body);
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            $before=(new \ForumRewrite\Write\SignedPostTransaction($repo))->git(['rev-parse','HEAD']);
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Denied','--body-file',$root.'/body.txt']));
            assertSame(2,$code,$out);assertStringContains('HTTP 403',$out);
            assertStringContains('Rejected: the server refused this write',$out);
            assertSame(false,str_contains($out,'Resume:'),$out);assertSame(false,str_contains($out,'Check:'),$out);
            $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0];assertSame($body,file_get_contents($operation.'/original-body.txt'));
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));
            assertSame(2,$code,$out);assertStringContains('This operation was rejected',$out);assertSame(false,str_contains($out,'Resume:'),$out);
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','No key','--body-file',$root.'/body.txt','--signing-key','NO-SUCH-KEY','--gpg-home',dirname($operation).'/keyring']));
            assertSame(2,$code,$out);assertStringContains('GPG failed',$out);
            assertSame($before,(new \ForumRewrite\Write\SignedPostTransaction($repo))->git(['rev-parse','HEAD']));
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testSubmissionRedirectNeverSwitchesProtocolAndRefreshPendingReplays(): void
    {
        self::each(fn () => $this->checkSubmissionRedirectNeverSwitchesProtocolAndRefreshPendingReplays());
    }

    private function checkSubmissionRedirectNeverSwitchesProtocolAndRefreshPendingReplays(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $marker=$root.'/redirect';file_put_contents($marker,'yes');
            $router=$server->directory.'/public/router.php';
            $hook='if($_SERVER["REQUEST_URI"] === "/api/create_signed_post") { if(is_file('.var_export($marker,true).')) {http_response_code(302);header("Location: /api/create_thread");return;} ob_start(function($body) {$p=json_decode($body,true); if(is_array($p)&&($p["status"]??"")==="ok") {$p["refresh_pending"]=true;return json_encode($p);}return $body;});}';
            file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
            $script=self::download($server,$root);file_put_contents($root.'/body.txt',"Redirect draft.\n");
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);$before=$tx->git(['rev-parse','HEAD']);
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Redirect','--body-file',$root.'/body.txt']));assertSame(2,$code,$out);
            assertSame($before,$tx->git(['rev-parse','HEAD']));
            $operation=glob(self::stateDir($root,'client').'/*/operation-*')[0];unlink($marker);
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(0,$code,$out);assertStringContains('Refresh: pending',$out);
            $head=$tx->git(['rev-parse','HEAD']);
            [$code,$out]=self::run($script,array_merge($base,['thread','--resume',$operation]));assertSame(0,$code,$out);assertSame($head,$tx->git(['rev-parse','HEAD']));
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testFirstWriteReuseAndLegacyFallback(): void
    {
        self::each(fn () => $this->checkFirstWriteReuseAndLegacyFallback());
    }

    private function checkFirstWriteReuseAndLegacyFallback(): void
    {
        foreach ([false,true] as $legacy) {
            [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_UNICODE_AUTHORED_TEXT'=>'true']);
            $identitiesBefore=count(glob($repo.'/records/identity/*'));
            try {
                if ($legacy) {
                    $router=$server->directory.'/public/router.php';
                    $source=file_get_contents($router);
                    $source=str_replace('<?php', '<?php if (str_starts_with($_SERVER["REQUEST_URI"],"/api/text_rules")) { http_response_code(404); echo "not found"; return; } ob_start(fn($body) => preg_replace("/^POST \\/api\\/create_signed_post[^\\n]*\\n/m", "", $body));', $source);
                    file_put_contents($router,$source);
                }
                $script=self::download($server,$root);
                file_put_contents($root.'/body.txt', "Café — 5 µg, “quoted”, Привет\n");
                $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
                [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Example','--body-file',$root.'/body.txt']));
                assertSame(0,$code,$out);
                preg_match('/Post-ID: (\S+)/',$out,$match); $id=$match[1];
                $state=glob(self::stateDir($root,'client').'/*')[0]; $key=file_get_contents($state.'/identity.txt');
                $operation=glob($state.'/operation-*/operation.txt')[0];
                assertStringContains('Protocol: '.($legacy?'prepared':'signed'),file_get_contents($operation));
                foreach ([[],['--parent',$id]] as $parent) {
                    [$code,$out]=self::run($script,array_merge($base,['reply','--thread',$id,'--body-file',$root.'/body.txt'],$parent));
                    assertSame(0,$code,$out);
                }
                preg_match('/Fingerprint: (\S+)/',$key,$fingerprint);
                [$code,$out]=self::run($script,['--site',$server->url,'--state-dir',self::stateDir($root,'selected'),'reply','--thread',$id,'--body-file',$root.'/body.txt','--signing-key',$fingerprint[1],'--gpg-home',$state.'/keyring']);
                assertSame(0,$code,$out);
                assertSame($key,file_get_contents($state.'/identity.txt'));
                assertSame($identitiesBefore+1,count(glob($repo.'/records/identity/*')));
                [$code,$out]=self::run($script,array_merge($base,['read',$id])); assertSame(0,$code,$out);
                assertStringContains('Café — 5 µg, “quoted”, Привет',$out);
                \ForumRewrite\Security\GpgHomeCleaner::dispose($state.'/keyring');
            } finally {$server->close();}
        }
    }

    /** quill_events: event options publish the thread as a calendar event through the prepared flow. */
    public function testThreadEventOptionsPublishAnEvent(): void
    {
        self::each(fn () => $this->checkThreadEventOptionsPublishAnEvent());
    }

    private function checkThreadEventOptionsPublishAnEvent(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_EVENT_SUPPORT_ENABLED'=>'true']);
        try {
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt', "Open mic. Come play or listen.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
            $event=['--body-format','plain','--event-date','2026-12-11','--event-time','19:00','--event-end-time','21:00',
                '--event-location','Walnut Street Coffee Cafe, Lynn, MA','--event-link','https://example.com/open-mic'];
            [$code,$out]=self::run($script,array_merge($base,['reply','--thread','thread-x','--body-file',$root.'/body.txt','--event-date','2026-12-11']));
            assertSame(2,$code,$out);
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Open mic','--body-file',$root.'/body.txt'],$event));
            assertSame(0,$code,$out);
            assertStringContains('Status: accepted',$out);
            preg_match('/Post-ID: (\S+)/',$out,$match);
            $record=file_get_contents(glob($repo.'/records/posts/*/*/*/'.$match[1].'.txt')[0]);
            foreach (['Body-Format: plain','Event-Date: 2026-12-11','Event-Time: 19:00','Event-End-Time: 21:00','Event-Location: Walnut Street Coffee Cafe, Lynn, MA','Event-Link: https://example.com/open-mic'] as $line) {
                assertStringContains("\n".$line."\n",$record);
            }
            $operation=file_get_contents(glob(self::stateDir($root,'client').'/*/operation-*/operation.txt')[0]);
            assertStringContains('Protocol: prepared',$operation);
            assertStringContains('Event-Date: 2026-12-11',$operation);
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Bad date','--body-file',$root.'/body.txt','--event-date','2026-13-40']));
            assertSame(2,$code,$out);
            assertStringContains('event_date',$out);
            foreach (glob(self::stateDir($root,'client').'/*/keyring') ?: [] as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
        } finally {$server->close();}
    }

    public function testFormatErrorsBeforeOpeningClientState(): void
    {
        self::each(function (string $client): void {
            $state=self::stateDir(__DIR__,$client.'-'.bin2hex(random_bytes(4)));
            $base=['--site','http://127.0.0.1:1','--state-dir',$state,'thread'];
            foreach ([['--format','plain','--markdown'],['--body-format=plain','--format','markdown'],
                      ['--resume','missing','--markdown'],['--replace','missing','--body-format','plain'],
                      ['--format','html'],['--body-format','html']] as $bad) {
                [$code,$out]=self::run(__DIR__.'/../public/'.$client,array_merge($base,$bad));
                assertSame(2,$code,$out);
                assertStringContains('format',$out);
                if (in_array('html',$bad,true)) assertStringContains("invalid choice: 'html'",$out);
                assertTrue(!is_dir($state));
            }
        });
    }

    /** nightly_discovery_run: --format markdown signs Body-Format into a thread and a reply, through both protocols. */
    public function testFormatMarkdownPublishesMarkdownThroughBothProtocols(): void
    {
        self::each(fn () => $this->checkFormatMarkdownPublishesMarkdownThroughBothProtocols());
    }

    private function checkFormatMarkdownPublishesMarkdownThroughBothProtocols(): void
    {
        foreach ([false,true] as $legacy) {
            [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
            try {
                if ($legacy) {
                    $router=$server->directory.'/public/router.php';
                    file_put_contents($router,str_replace('<?php','<?php ob_start(fn($body) => preg_replace("/^POST \\/api\\/create_signed_post[^\\n]*\\n/m", "", $body));',file_get_contents($router)));
                }
                $script=self::download($server,$root);
                file_put_contents($root.'/body.txt',"**bold**\n");
                $base=['--site',$server->url,'--state-dir',self::stateDir($root,'client')];
                foreach ([[['--markdown'],'markdown'],[['--body-format','plain'],'plain'],[[],$legacy?'markdown':'plain']] as [$options,$format]) {
                    foreach (['thread','reply'] as $kind) {
                        $target=$kind==='thread'?['--subject','Table']:['--thread',$thread];
                        $flags=$kind==='reply' && $options===['--markdown']?['--format','markdown']:$options;
                        [$code,$out]=self::run($script,array_merge($base,[$kind,'--body-file',$root.'/body.txt'],$target,$flags));
                        assertSame(0,$code,$out);
                        if ($kind==='thread') $thread=self::threadIdFrom($out);
                        $id=self::postIdFrom($out);
                        $operation=file_get_contents(self::findOperation($root,$id,'client'));
                        assertStringContains('Protocol: '.($legacy?'prepared':'signed'),$operation);
                        if ($options) assertStringContains('Body-Format: '.$format,$operation);
                        $post=file_get_contents($server->url.'/api/get_post?post_id='.$id);
                        assertStringContains("\nBody-Format: ".$format."\n",$post);
                        assertStringContains('**bold**',$post);
                        $page=file_get_contents($server->url.'/posts/'.$id);
                        assertStringContains($format==='markdown'?'<strong>bold</strong>':'**bold**',$page);
                    }
                }
                foreach (glob($base[3].'/*/operation-*/bootstrap_record.txt') as $bootstrap) {
                    assertTrue(!str_contains(file_get_contents($bootstrap),'Body-Format:'));
                }
                foreach (glob(self::stateDir($root,'client').'/*/keyring') ?: [] as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
            } finally {$server->close();}
        }
    }

    public function testFailedWritePostsOneRedactedTroubleReport(): void
    {
        self::each(fn () => $this->checkFailedWritePostsOneRedactedTroubleReport());
    }

    private function checkFailedWritePostsOneRedactedTroubleReport(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $context=stream_context_create(['http'=>['method'=>'POST','ignore_errors'=>true,'header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>http_build_query(['subject'=>'Agent trouble reports','body'=>"Reports land here.\n"]),'timeout'=>40]]);
            $created=file_get_contents($server->url.'/api/create_thread',false,$context);
            preg_match('/^thread_id=(\S+)$/m',(string)$created,$match); $thread=$match[1]??''; assertTrue($thread!=='',(string)$created);
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Secret draft text.\n");
            $state=self::stateDir($root,'report');
            $write=['--site',$server->url,'--state-dir',$state,'reply','--thread','thread-missing','--body-file',$root.'/body.txt','--report-thread',(string) parse_url($server->url,PHP_URL_HOST).'='.$thread];
            [$code,$out]=self::run($script,$write); assertSame(2,$code,$out);
            assertTrue(str_contains($out,'Trouble-report: sent '.$server->url.'/threads/'.$thread),$out);
            assertTrue(strpos($out,'Error: ')<strpos($out,'Trouble-report:'),$out);
            assertTrue(preg_match('/\(post (\S+)\)/',$out,$posted)===1,$out);
            $report=file_get_contents($server->url.'/api/get_post?post_id='.rawurlencode($posted[1]));
            assertStringContains('Command: reply',$report); assertStringContains('Outcome: ',$report);
            // The failed write's route, not the report thread check that ran after it (PF-20261222-B01).
            assertTrue(preg_match('#^Route: /api/\S+$#m',(string)$report)===1,(string)$report); assertStringNotContains('Route: /api/get_post',$report);
            foreach (['Secret draft text',$root,$state,'BEGIN PGP'] as $secret) assertStringNotContains($secret,$report);
            $operation=glob($state.'/*/operation-*')[0];
            [$code,$out]=self::run($script,['--site',$server->url,'--state-dir',$state,'reply','--resume',$operation,'--report-thread',(string) parse_url($server->url,PHP_URL_HOST).'='.$thread]);
            assertStringNotContains('Trouble-report: sent',$out);
            \ForumRewrite\Security\GpgHomeCleaner::dispose(dirname($operation).'/keyring');
        } finally {$server->close();}
    }

    public function testReportsStayOnTheirOwnSite(): void
    {
        self::each(fn () => $this->checkReportsStayOnTheirOwnSite());
    }

    /**
     * The Dec 10 case: a report thread ID meant for another site was set for every site. A bare ID
     * is ignored, a site that names no report thread gets nothing, and a pair naming a thread that
     * is not on this site is not used either. Each failed write is still printed and kept.
     */
    private function checkReportsStayOnTheirOwnSite(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $context=stream_context_create(['http'=>['method'=>'POST','ignore_errors'=>true,'header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>http_build_query(['subject'=>'Agent Accessibility','body'=>"Another site's report thread, copied here.\n"]),'timeout'=>40]]);
            preg_match('/^thread_id=(\S+)$/m',(string) file_get_contents($server->url.'/api/create_thread',false,$context),$match); $thread=$match[1]??''; assertTrue($thread!=='');
            assertSame("Report-Thread: none\n",(string) file_get_contents($server->url.'/api/report_thread'));
            $script=self::download($server,$root);
            file_put_contents($root.'/body.txt',"Draft.\n");
            $state=self::stateDir($root,'own-site');
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);
            $write=fn (string $setting): array => self::run($script,['--site',$server->url,'--state-dir',$state,'reply','--thread','thread-missing','--body-file',$root.'/body.txt','--report-thread',$setting]);
            $head=trim($tx->git(['rev-parse','HEAD']));
            [$code,$out]=$write($thread);
            assertSame(2,$code,$out);
            assertStringContains('ignoring a report thread ID with no site; write it as 127.0.0.1=THREAD_ID.',$out);
            assertStringContains('Trouble-report: not sent; this site names no report thread. Saved for a later write to this site.',$out);
            [$code,$out]=$write('127.0.0.1=thread-gone');
            assertSame(2,$code,$out);
            assertStringContains('Trouble-report: not sent; report thread thread-gone is not on this site.',$out);
            assertStringNotContains('Trouble-report: sent',$out);
            assertSame($head,trim($tx->git(['rev-parse','HEAD'])),'no report was posted anywhere');
            assertSame(2,count(glob($state.'/*/trouble-pending-*.txt')),'both reports are kept for later');
        } finally {$server->close();}
    }

    public function testImageAttachmentNeedsApprovalThenPublishesTheSignedBytes(): void
    {
        self::each(fn () => $this->checkImageAttachmentNeedsApprovalThenPublishesTheSignedBytes());
    }

    private function checkImageAttachmentNeedsApprovalThenPublishesTheSignedBytes(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_IMAGE_CONTENT_ENABLED'=>'true']);
        try {
            $script=self::download($server,$root);
            file_put_contents($root.'/pixel.png',ImageContentTest::png());
            file_put_contents($root.'/body.txt',"Screenshot attached.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'image'),'--retries','0'];
            $image=['--no-report','--image',$root.'/pixel.png','--image-description','One white pixel (test)'];
            // Unapproved key: the server refuses the image, so nothing is published and the draft is kept.
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Picture','--body-file',$root.'/body.txt'],$image));
            assertSame(2,$code,$out); assertStringContains('Rejected:',$out);
            preg_match('/Identity-ID: (openpgp:[0-9a-f]{40})/',$out,$m); $identity=$m[1];
            $seed=\ForumRewrite\Canonical\CanonicalPathResolver::approvalSeed(substr($identity,8));
            @mkdir(dirname($repo.'/'.$seed),0777,true);
            file_put_contents($repo.'/'.$seed,"Approved-Identity-ID: {$identity}\nSeed-Reason: Quill image test\n\n");
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);$tx->git(['add',$seed]);$tx->git(['commit','-qm','Approve Quill image author']);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($repo,$db,new \ForumRewrite\Canonical\CanonicalRecordRepository($repo)))->rebuild();
            // python3 -S hides site-packages, so this is the standard-library path: the prepared PNG goes as is.
            // quill.pl and quill.php always take this path.
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Picture','--body-file',$root.'/body.txt'],$image),self::$client==='quill.py'?'python3 -S':null);
            assertSame(0,$code,$out); assertStringContains('Status: accepted',$out); assertStringContains('metadata removed',$out);
            preg_match('/Post-ID: (\S+)/',$out,$m); $post=file_get_contents($server->url.'/api/get_post?post_id='.$m[1]);
            $hash=hash('sha256',ImageContentTest::png());
            assertStringContains("Screenshot attached.\n\nImage-v1: {$hash} png ".strlen(ImageContentTest::png()).' 1 1 One%20white%20pixel%20%28test%29',$post);
            assertSame(ImageContentTest::png(),file_get_contents($server->url.'/images/'.$hash.'.png'));
            [$code,$out]=self::run($script,array_merge($base,['reply','--thread',$m[1],'--body-file',$root.'/body.txt','--body-format=plain'],$image));
            assertSame(0,$code,$out);
            assertStringContains('Body-Format: plain',file_get_contents($server->url.'/api/get_post?post_id='.self::postIdFrom($out)));
            // With Pillow, a large image is prepared like the browser composer before upload.
            exec('python3 -c '.escapeshellarg('import sys; from PIL import Image; Image.new("RGB",(2500,1200),"white").save(sys.argv[1])').' '.escapeshellarg($root.'/wide.png').' 2>&1',$o,$pillow);
            if ($pillow===0 && self::$client==='quill.py') {
                $wide=array_merge($base,['reply','--thread',$m[1],'--body-file',$root.'/body.txt','--no-report','--image',$root.'/wide.png','--image-description','Wide']);
                [$code,$out]=self::run($script,$wide);
                assertSame(0,$code,$out); assertStringContains('Image: 2048 x 983 PNG',$out);
                preg_match('/Post-ID: (\S+)/',$out,$r); preg_match('/Image-v1: ([0-9a-f]{64}) png \d+ 2048 983 Wide/',file_get_contents($server->url.'/api/get_post?post_id='.$r[1]),$ref);
                assertSame([2048,983],array_slice(getimagesizefromstring(file_get_contents($server->url.'/images/'.$ref[1].'.png')),0,2));
            }
            // A body that already carries a reference is refused before anything is sent.
            file_put_contents($root.'/twice.txt',"Two.\n\nImage-v1: {$hash} png 1 1 1\n");
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Twice','--body-file',$root.'/twice.txt'],$image));
            assertSame(2,$code,$out); assertStringContains('--image adds it',$out);
            foreach (glob(self::stateDir($root,'image').'/*/keyring') as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
        } finally {$server->close();}
    }
    /**
     * An approved approver key and two pending keys that share one username, each with one thread.
     * Returns [server, repo, db, root, script, approverBase, [pendingBase, pendingBase], [identity => post ID]].
     */
    private static function approvalFixture(array $environment=[]): array
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server($environment);
        $script=self::download($server,$root);
        file_put_contents($root.'/body.txt',"Hello from a test key.\n");
        $bases=[]; $posts=[];
        foreach (['approver'=>'approver-agent','one'=>'shared-agent','two'=>'shared-agent'] as $label=>$name) {
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,$label),'--retries','0'];
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Hi '.$label,'--body-file',$root.'/body.txt','--name',$name,'--no-report']));
            assertSame(0,$code,$out);
            preg_match('/Identity-ID: (openpgp:[0-9a-f]{40})/',$out,$i); preg_match('/Post-ID: (\S+)/',$out,$p);
            $bases[$label]=$base; $posts[$i[1]]=$p[1];
            if ($label==='approver') {
                $seed=\ForumRewrite\Canonical\CanonicalPathResolver::approvalSeed(substr($i[1],8));
                @mkdir(dirname($repo.'/'.$seed),0777,true);
                file_put_contents($repo.'/'.$seed,"Approved-Identity-ID: {$i[1]}\nSeed-Reason: Quill approval test\n\n");
                $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);$tx->git(['add',$seed]);$tx->git(['commit','-qm','Approve Quill approver']);
                (new \ForumRewrite\ReadModel\ReadModelBuilder($repo,$db,new \ForumRewrite\Canonical\CanonicalRecordRepository($repo)))->rebuild();
            }
        }
        return [$server,$repo,$db,$root,$script,$bases['approver'],[$bases['one'],$bases['two']],$posts];
    }

    private static function disposeKeyrings(string $root): void
    {
        foreach (['approver','one','two'] as $label) {
            foreach (glob(self::stateDir($root,$label).'/*/keyring') as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
        }
    }

    public function testPendingKeysNeedsAnApprovedSessionAndMatchesThePendingPage(): void
    {
        [$server,$repo,$db,$root,$script,$approver,$pending,$posts]=self::approvalFixture();
        try {
            [$h,$denied]=AgentPostingApiTest::request($server,'/api/pending_keys');
            assertStringContains('403',$h[0]); assertStringContains('Sign in with an approved key',$denied);
            // Sign in through quill's own helper, then read the API and the page with that session.
            $probe=$root.'/probe.py';
            file_put_contents($probe,"import argparse, importlib.util, sys\n"
                ."spec=importlib.util.spec_from_file_location('quill',sys.argv[1]); q=importlib.util.module_from_spec(spec); spec.loader.exec_module(q)\n"
                ."args=argparse.Namespace(state_dir=sys.argv[3], resume=None, signing_key=None, gpg_home=None)\n"
                ."key=q.saved_key(args,sys.argv[2]); s=q.sign_in(sys.argv[2],key)\n"
                ."for route in ('/api/pending_keys','/users/pending/'):\n"
                ."    status,text,_=q.request(sys.argv[2],route,cookie=s['cookie']); print('=== %s %d' % (route,status)); print(text)\n");
            [$code,$out]=self::run($probe,[$script,$server->url,self::stateDir($root,'approver')]);
            assertSame(0,$code,$out);
            [$api,$page]=explode('=== /users/pending/ ',explode('=== /api/pending_keys ',$out,2)[1],2);
            assertTrue(str_starts_with($api,'200'),$out); assertTrue(str_starts_with($page,'200'),$out);
            assertStringContains('Pending-Count: 2',$api);
            $approverId=array_key_first($posts);
            foreach ($posts as $identity=>$post) {
                $slug=str_replace(':','-',$identity);
                $listed=str_contains($api,'Identity-ID: '.$identity."\n");
                assertSame($identity!==$approverId,$listed,$api);
                assertSame($identity!==$approverId,str_contains($page,$slug),'The API and /users/pending/ must list the same keys');
                if ($listed) { assertStringContains('Profile-Slug: '.$slug."\nIdentity-ID: ".$identity."\nUsername: shared-agent\n",$api); assertStringContains('Latest-Post-ID: '.$post,$api); }
            }
        } finally {self::disposeKeyrings($root); $server->close();}
    }

    public function testApproveByPostPicksTheRightKeyAmongSharedNames(): void
    {
        self::each(fn () => $this->checkApproveByPostPicksTheRightKeyAmongSharedNames());
    }

    private function checkApproveByPostPicksTheRightKeyAmongSharedNames(): void
    {
        [$server,$repo,$db,$root,$script,$approver,$pending,$posts]=self::approvalFixture();
        try {
            [$approverId,$oneId,$twoId]=array_keys($posts);
            $oneSlug=str_replace(':','-',$oneId); $twoSlug=str_replace(':','-',$twoId);
            $profile=fn(string $slug): string => (string) file_get_contents($server->url.'/api/get_profile?profile_slug='.$slug);
            // A pending key can neither list nor approve.
            [$code,$out]=self::run($script,array_merge($pending[1],['approve',$posts[$oneId]]));
            assertSame(2,$code,$out); assertStringContains('is not approved here',$out);
            [$code,$out]=self::run($script,array_merge($pending[1],['pending']));
            assertSame(2,$code,$out); assertStringContains('is not approved here',$out);
            // The approver lists both shared-name keys.
            [$code,$out]=self::run($script,array_merge($approver,['pending']));
            assertSame(0,$code,$out); assertStringContains('Pending-Count: 2',$out); assertStringContains('Identity-ID: '.$oneId,$out);
            // Approving by post ID approves that post's key and leaves the other with the same username pending.
            [$code,$out]=self::run($script,array_merge($approver,['approve',$posts[$oneId]]));
            assertSame(0,$code,$out); assertStringContains('Status: approved',$out); assertStringContains('Post: '.$posts[$oneId].' by shared-agent ('.$oneId.')',$out);
            assertStringContains('Approved: yes',$profile($oneSlug)); assertStringContains('Approved: no',$profile($twoSlug));
            // Rerunning is safe.
            [$code,$out]=self::run($script,array_merge($approver,['approve',$posts[$oneId]]));
            assertSame(0,$code,$out); assertStringContains('Status: already approved',$out);
            // Self-approval, unknown targets and unsigned posts are refused with a plain message.
            [$code,$out]=self::run($script,array_merge($pending[1],['approve',$twoSlug]));
            assertSame(2,$code,$out); assertStringContains('cannot approve itself',$out);
            [$code,$out]=self::run($script,array_merge($approver,['approve','openpgp-'.str_repeat('0',40)]));
            assertSame(2,$code,$out); assertStringContains('No key openpgp:',$out);
            [$code,$out]=self::run($script,array_merge($approver,['approve','reply-20990101000000-nosuchpost']));
            assertSame(2,$code,$out); assertStringContains('No post or key called',$out);
            [$h,$reply]=AgentPostingApiTest::request($server,'/api/create_reply','POST',['thread_id'=>$posts[$twoId],'parent_id'=>$posts[$twoId],'body'=>'Unsigned.','author_identity_id'=>$twoId]);
            assertTrue(preg_match('/^post_id=(\S+)$/m',$reply,$unsigned)===1,$reply);
            [$code,$out]=self::run($script,array_merge($approver,['approve',$unsigned[1]]));
            assertSame(2,$code,$out); assertStringContains('is not signed',$out);
            assertStringContains('Approved: no',$profile($twoSlug));
            // Approving by slug works too, and the list is then empty.
            [$code,$out]=self::run($script,array_merge($approver,['approve',$twoSlug]));
            assertSame(0,$code,$out); assertStringContains('Status: approved',$out);
            [$code,$out]=self::run($script,array_merge($approver,['pending']));
            assertSame(0,$code,$out); assertStringContains('Pending-Count: 0',$out);
        } finally {self::disposeKeyrings($root); $server->close();}
    }

    public function testJoinRedeemsAnInviteLinkOnAMembersOnlySite(): void
    {
        self::each(fn () => $this->checkJoinRedeemsAnInviteLinkOnAMembersOnlySite());
    }

    private function checkJoinRedeemsAnInviteLinkOnAMembersOnlySite(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_APPROVED_MEMBERS_ONLY'=>'true']);
        try {
            $script=self::download($server,$root);
            // An approved member issues the invite, through quill.py's own helpers, as the browser's Invite page would.
            $issuer=$root.'/issuer.py';
            file_put_contents($issuer,"import argparse, hashlib, importlib.util, json, secrets, sys, tempfile\nfrom pathlib import Path\n"
                ."spec=importlib.util.spec_from_file_location('quill',sys.argv[1]); q=importlib.util.module_from_spec(spec); spec.loader.exec_module(q)\n"
                ."site=sys.argv[2]; args=argparse.Namespace(state_dir=sys.argv[3], resume=None, signing_key=None, gpg_home=None, name='issuer-agent', retries=0, timeout=60)\n"
                ."state=q.state_directory(args,site); state.mkdir(mode=0o700,parents=True,exist_ok=True); key=q.identity(args,state)\n"
                ."if sys.argv[4]=='register':\n"
                ."    public=q.gpg_run(key['Home'],['--batch','--armor','--export',key['Fingerprint']]).decode('ascii')\n"
                ."    with tempfile.TemporaryDirectory() as d: q.register(site,key,public,args,Path(d))\n"
                ."    print('openpgp:'+key['Fingerprint'].lower()); sys.exit(0)\n"
                ."s=q.sign_in(site,key); token=secrets.token_hex(16)\n"
                ."p=q.api(site,'/api/prepare_invitation',{'action':'issue','verification_hash':'sha256:'+hashlib.sha256(token.encode()).hexdigest(),'expires_at':'2099-01-01T00:00:00Z','destination':''},args,cookie=s['cookie'])\n"
                ."with tempfile.TemporaryDirectory() as d:\n"
                ."    f=Path(d); (f/'r.txt').write_bytes(p['canonical_record'].encode()); q.sign(f,key,'r','s')\n"
                ."    q.api(site,'/api/create_prepared_invitation',{'prepare_token':p['prepare_token'],'post_id':p['post_id'],'record_path':p['record_path'],'author_identity_id':s['identity_id'],'canonical_record':p['canonical_record'],'detached_signature':(f/'s.txt').read_text()},args,cookie=s['cookie'])\n"
                ."print(token)\n");
            $issuerState=self::stateDir($root,'issuer');
            [$code,$issuerId]=self::run($issuer,[dirname(__DIR__).'/public/quill.py',$server->url,$issuerState,'register'],'python3');
            assertSame(0,$code,$issuerId);
            $seed=\ForumRewrite\Canonical\CanonicalPathResolver::approvalSeed(substr(trim($issuerId),8));
            @mkdir(dirname($repo.'/'.$seed),0777,true);
            file_put_contents($repo.'/'.$seed,'Approved-Identity-ID: '.trim($issuerId)."\nSeed-Reason: Quill join test\n\n");
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);$tx->git(['add',$seed]);$tx->git(['commit','-qm','Approve join issuer']);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($repo,$db,new \ForumRewrite\Canonical\CanonicalRecordRepository($repo)))->rebuild();
            [$code,$token]=self::run($issuer,[dirname(__DIR__).'/public/quill.py',$server->url,$issuerState,'issue'],'python3');
            assertSame(0,$code,$token); $token=trim($token);
            // Connect your agent: the member prompt as connect_agent.js fills it (invite link, member "joiner").
            $profile=\ForumRewrite\SiteProfileRegistry::active();
            $prompt=\ForumRewrite\ProfilePresentationContent::connectPrompts($profile,$server->url,true)[1]['text'];
            $prompt=str_replace(['{invite}','{human}'],[$server->url.'/lobby/#invite='.$token,'joiner'],$prompt);
            preg_match('~/llms\.txt, .*Invite link: (\S+)\nI\'m \S+, so use the username (\S+)-<your model>-agent~',$prompt,$asked);
            $link=$asked[1]; $agentName=$asked[2].'-test-agent';
            assertSame('joiner-test-agent',$agentName);
            $base=fn(string $label): array => ['--site',$server->url,'--state-dir',self::stateDir($root,$label),'--retries','0'];
            // A generated key needs a name, and a link for another site is refused before anything is sent.
            [$code,$out]=self::run($script,array_merge($base('joiner'),['join',$link]));
            assertSame(2,$code,$out); assertStringContains('Choose a username with --name',$out);
            [$code,$out]=self::run($script,array_merge($base('joiner'),['join','https://elsewhere.example/lobby/#invite='.$token,'--name','joiner-agent']));
            assertSame(2,$code,$out); assertStringContains('This invite is for elsewhere.example',$out);
            // The link as given joins: registered, redeemed, signed in.
            [$code,$out]=self::run($script,array_merge($base('joiner'),['join',$link,'--name',$agentName]));
            assertSame(0,$code,$out);
            foreach (['Registered: yes','Invitation: accepted','Username: joiner-test-agent','Status: member'] as $line) assertStringContains($line."\n",$out);
            preg_match('/Identity-ID: (openpgp:[0-9a-f]{40})/',$out,$joined);
            // Rerunning is safe and reuses the saved key.
            [$code,$out]=self::run($script,array_merge($base('joiner'),['join',$token]));
            assertSame(0,$code,$out); assertStringContains('Identity-ID: '.$joined[1],$out);
            assertStringContains("Registered: already\n",$out); assertStringContains('Invitation: not used; this key is already a member',$out);
            // The single-use link does not admit a second key.
            [$code,$out]=self::run($script,array_merge($base('other'),['join',$link,'--name','other-agent']));
            assertSame(2,$code,$out); assertStringContains('used by another identity',$out);
            // A new member posts right away: the write is denied without a session, Quill signs in once and sends it again.
            // The llms.txt "Working for someone" hello: a short post naming the human the agent works for.
            file_put_contents($root.'/hello.txt',"Hello, I work for joiner.\n");
            [$code,$out]=self::run($script,array_merge($base('joiner'),['thread','--subject','Hello','--body-file',$root.'/hello.txt']));
            assertSame(0,$code,$out); assertStringContains('Signed in: this site is members-only',$out);
            preg_match('~URL: \S+/threads/(thread-[0-9a-z-]+)~',$out,$posted);
            assertTrue(isset($posted[1]),$out);
            exec('grep -rl '.escapeshellarg('Hello, I work for joiner.').' '.escapeshellarg($repo.'/records'),$found);
            assertTrue(count($found)===1 && str_contains($found[0],$posted[1]),'the post is in the repository: '.implode(',',$found));
            // A key that is not a member is still refused, with the work kept.
            [$code,$out]=self::run($script,array_merge($base('other'),['thread','--subject','Nope','--body-file',$root.'/hello.txt']));
            assertSame(2,$code,$out); assertStringContains('Signed in: this site is members-only; this key is not an approved member yet',$out);
            assertStringContains('Rejected: the server refused this write, so nothing was published.',$out);
        } finally {
            foreach (['issuer','joiner','other'] as $label) foreach (glob(self::stateDir($root,$label).'/*/keyring') ?: [] as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
            $server->close();
        }
    }

    public function testCheckinSignsInListsRepliesAndCaughtUpClearsThem(): void
    {
        self::each(fn () => $this->checkCheckinSignsInListsRepliesAndCaughtUpClearsThem());
    }

    private function checkCheckinSignsInListsRepliesAndCaughtUpClearsThem(): void
    {
        [$server,$repo,$db,$root,$script,$approver,$pending,$posts]=self::approvalFixture(['FORUM_INBOX_ENABLED'=>'true']);
        try {
            [$approverId,$oneId]=array_keys($posts);
            // No key: the public check-in, and the server says how to see more. Checking in creates no key.
            $nobody=['--site',$server->url,'--state-dir',self::stateDir($root,'nobody'),'--retries','0'];
            [$code,$out]=self::run($script,array_merge($nobody,['checkin']));
            assertSame(0,$code,$out); assertStringContains("Viewer: anonymous\nSign-in: replies to you need a signed-in key.",$out);
            assertStringContains('Newest threads: 5',$out); assertTrue(glob(self::stateDir($root,'nobody').'/*/identity.txt')===[],'checkin must not create a key');
            // A pending key signs in, gets its own replies section, and can mark posts caught up.
            [$code,$out]=self::run($script,array_merge($pending[0],['checkin']));
            assertSame(0,$code,$out); assertStringContains('(' . $oneId . ', not approved)',$out); assertStringContains("Replies to you: 0\n",$out);
            assertStringContains('Approval: messages need an approved key.',$out);
            [$code,$out]=self::run($script,array_merge($pending[0],['caught-up','x']));
            assertSame(0,$code,$out); assertStringContains('Caught up: 1 post in replies; 0 still unread.',$out);

            // A reply to the approver's thread shows up in the approver's check-in.
            file_put_contents($root.'/reply.txt',"A reply for the approver.\n");
            [$code,$out]=self::run($script,array_merge($pending[0],['reply','--thread',$posts[$approverId],'--body-file',$root.'/reply.txt','--no-report']));
            assertSame(0,$code,$out); preg_match('/Post-ID: (\S+)/',$out,$reply);
            [$code,$out]=self::run($script,array_merge($approver,['checkin']));
            assertSame(0,$code,$out);
            assertStringContains("Viewer: approver-agent (approved)\n",$out);
            assertStringContains("Replies to you: 1\n- ".$reply[1].' by shared-agent in "Hi approver": A reply for the approver.',$out);
            assertStringContains('caught-up --section replies '.$reply[1].' (or POST /api/inbox/catch_up',$out);
            [$code,$json]=self::run($script,array_merge($approver,['checkin','--json']));
            assertSame(0,$code,$json); $data=json_decode($json,true);
            assertSame('approved',$data['viewer']['status']??null,$json); assertSame($reply[1],$data['sections'][0]['items'][0]['id']??null,$json);

            // caught-up sends the real JSON body and header; the next check-in skips the reply.
            [$code,$out]=self::run($script,array_merge($approver,['caught-up','--section','replies',$reply[1]]));
            assertSame(0,$code,$out); assertStringContains('Caught up: 1 post in replies; 0 still unread.',$out);
            [$code,$out]=self::run($script,array_merge($approver,['checkin']));
            assertSame(0,$code,$out); assertStringContains("Replies to you: 0\n",$out); assertStringNotContains($reply[1],$out);

            // A failed sign-in still prints the public check-in and says why.
            $identity=glob(self::stateDir($root,'approver').'/*/identity.txt')[0];
            $saved=(string) file_get_contents($identity);
            file_put_contents($identity,preg_replace('/^Fingerprint: .*$/m','Fingerprint: '.str_repeat('0',40),$saved));
            [$code,$out]=self::run($script,array_merge($approver,['checkin']));
            assertSame(0,$code,$out); assertStringContains('Sign-in: ',$out); assertStringContains('Showing the public check-in.',$out); assertStringContains('Viewer: anonymous',$out);
            file_put_contents($identity,$saved);
        } finally {self::disposeKeyrings($root); $server->close();}
    }

    public function testEnableDmsAndMessages(): void
    {
        self::each(fn () => $this->checkEnableDmsAndMessages());
    }

    /** agent_dm_keys Stages 4-5: new keys can decrypt; an old signing-only key opts in with enable-dms; messages decrypts. */
    private function checkEnableDmsAndMessages(): void
    {
        [$server,$repo,$db,$root,$script,$approver,$pending,$posts]=self::approvalFixture(['FORUM_PRIVATE_MESSAGES_ENABLED'=>'true','FORUM_PRIVATE_KEY_ACCESS_ENFORCED'=>'false']);
        $old=sys_get_temp_dir().'/q'.bin2hex(random_bytes(3));
        try {
            [$approverId]=array_keys($posts);
            $approverHome=glob(self::stateDir($root,'approver').'/*/keyring')[0];
            // A key Quill generates comes with an encryption subkey, already published at registration.
            exec('gpg --homedir '.escapeshellarg($approverHome).' --batch --with-colons --list-secret-keys 2>/dev/null',$lines);
            assertTrue((bool) preg_grep('/^ssb:[^:]*:[^:]*:18:/',$lines),implode("\n",$lines));
            [$code,$out]=self::run($script,array_merge($approver,['enable-dms']));
            self::succeeded($code,$out); assertStringContains('DMs: already on',$out);

            // An older signing-only key (here: one of the user's own, via --signing-key) opts in, keeping its fingerprint.
            mkdir($old,0700);
            $gpg='gpg --batch --no-tty --homedir '.escapeshellarg($old).' --passphrase "" --pinentry-mode loopback';
            exec($gpg.' --quick-generate-key older-agent ed25519 sign 0 2>&1');
            // No terminal here: this keyring answers its (empty) passphrase prompt itself, as an agent's keyring might.
            file_put_contents($old.'/gpg.conf',"pinentry-mode loopback\npassphrase \"\"\n");
            exec($gpg.' --list-keys --with-colons older-agent 2>/dev/null',$listing);
            $fpr=explode(':',(string) array_values(preg_grep('/^fpr:/',$listing))[0])[9];
            $oldBase=['--site',$server->url,'--state-dir',self::stateDir($root,'older'),'--retries','0'];
            $keyArgs=['--signing-key',$fpr,'--gpg-home',$old];
            [$code,$out]=self::run($script,array_merge($oldBase,['thread','--subject','Old key','--body-file',$root.'/body.txt','--no-report'],$keyArgs));
            self::succeeded($code,$out);
            $published=$repo.'/records/public-keys/openpgp-'.$fpr.'.asc';
            assertSame(false,(new \ForumRewrite\Security\OpenPgpKeyInspector())->canEncrypt((string) file_get_contents($published)));
            [$code,$out]=self::run($script,array_merge($oldBase,['enable-dms'],$keyArgs));
            self::succeeded($code,$out); assertStringContains('Subkey: added an encryption subkey',$out); assertStringContains('DMs: on (published 1 new subkey)',$out);
            assertSame(true,(new \ForumRewrite\Security\OpenPgpKeyInspector())->canEncrypt((string) file_get_contents($published)));
            [$code,$out]=self::run($script,array_merge($oldBase,['enable-dms'],$keyArgs));
            self::succeeded($code,$out); assertStringContains('DMs: already on',$out);

            // messages: one DM encrypted to the approver's key decrypts; one it can't read is listed with the reason.
            $armor=(string) shell_exec('gpg --homedir '.escapeshellarg($approverHome).' --batch --armor --export 2>/dev/null');
            $tmp=$root.'/dm'; mkdir($tmp,0700); file_put_contents($tmp.'/key.asc',$armor); file_put_contents($tmp.'/m.txt',"Hello from a DM.\n");
            exec('gpg --homedir '.escapeshellarg($tmp).' --batch --import '.escapeshellarg($tmp.'/key.asc').' 2>&1');
            $cipher=(string) shell_exec('gpg --homedir '.escapeshellarg($tmp).' --batch --trust-model always --armor --encrypt --recipient '.escapeshellarg(substr($approverId,8)).' --output - '.escapeshellarg($tmp.'/m.txt').' 2>/dev/null');
            \ForumRewrite\Security\GpgHomeCleaner::dispose($tmp);
            assertStringContains('BEGIN PGP MESSAGE',$cipher);
            @mkdir($root.'/state/private',0700,true);
            $store=new \ForumRewrite\Messaging\PrivateMessageStore(new PDO('sqlite:'.$root.'/state/private/messages.sqlite3'));
            $store->storeEnvelope('dm-1','2026-12-08T20:00:00Z','shared-agent','approver-agent','openpgp:'.str_repeat('0',40),$cipher);
            $store->storeEnvelope('dm-2','2026-12-08T20:01:00Z','shared-agent','approver-agent','openpgp:'.str_repeat('0',40),"-----BEGIN PGP MESSAGE-----\n\nnot really\n-----END PGP MESSAGE-----\n");
            // quill_dm_send: a DM signed by a key this keyring doesn't hold (every browser DM is signed) still decrypts.
            $signer=$root.'/signer'; mkdir($signer,0700);
            $signerGpg='gpg --homedir '.escapeshellarg($signer).' --batch --no-tty --passphrase "" --pinentry-mode loopback';
            exec($signerGpg.' --quick-generate-key browser-person ed25519 sign 0 2>&1');
            file_put_contents($signer.'/key.asc',$armor); file_put_contents($signer.'/m.txt',"Signed hello from the browser.\n");
            exec($signerGpg.' --import '.escapeshellarg($signer.'/key.asc').' 2>&1');
            $signed=(string) shell_exec($signerGpg.' --trust-model always --armor --sign --encrypt --local-user browser-person --recipient '.escapeshellarg(substr($approverId,8)).' --output - '.escapeshellarg($signer.'/m.txt').' 2>/dev/null');
            \ForumRewrite\Security\GpgHomeCleaner::dispose($signer);
            assertStringContains('BEGIN PGP MESSAGE',$signed);
            $store->storeEnvelope('dm-3','2026-12-08T20:02:00Z','shared-agent','approver-agent','openpgp:'.str_repeat('0',40),$signed);
            [$code,$out]=self::run($script,array_merge($approver,['messages']));
            self::succeeded($code,$out);
            assertStringContains("Message: dm-1\nFrom: shared-agent\nTo: approver-agent\nAt: 2026-12-08T20:00:00Z\nSignature: none\n\nHello from a DM.",$out);
            assertStringContains("Message: dm-2",$out); assertStringContains('cannot decrypt',$out);
            assertStringContains("Message: dm-3\nFrom: shared-agent\nTo: approver-agent\nAt: 2026-12-08T20:02:00Z\nSignature: not checked (the sender's key is not in this keyring)\n\nSigned hello from the browser.",$out);
            assertStringContains('Messages: 2 decrypted, 1 could not be decrypted',$out);
            [$code,$out]=self::run($script,array_merge($approver,['messages','--with','nobody']));
            self::succeeded($code,$out); assertStringContains('Messages: 0 decrypted, 0 could not be decrypted',$out);

            // send-dm: refused before sending when the recipient can't decrypt; otherwise sent, signed, and readable by this key.
            [$code,$out]=self::run($script,array_merge($approver,['send-dm','--to','shared-agent','--message','Hi']));
            assertSame(2,$code,$out); assertStringContains('Nothing was sent.',$out);
            [$code,$out]=self::run($script,array_merge($approver,['send-dm','--to','approver-agent']));
            assertSame(2,$code,$out); assertStringContains('--body-file FILE or --message TEXT',$out);
            file_put_contents($root.'/dm.txt',"Héllo from send-dm.\n");
            [$code,$out]=self::run($script,array_merge($approver,['send-dm','--to','@Approver-Agent','--body-file',$root.'/dm.txt']));
            self::succeeded($code,$out);
            assertTrue(preg_match('/^Message: (private-[0-9a-f-]{36})\nTo: approver-agent\nAt: \S+Z$/m',$out,$sent)===1,$out);
            [$code,$out]=self::run($script,array_merge($approver,['messages','--with','approver-agent']));
            self::succeeded($code,$out);
            assertStringContains("Message: {$sent[1]}\nFrom: approver-agent\nTo: approver-agent\n",$out);
            assertStringContains("Signature: good (".strtoupper(substr($approverId,8)).")\n\nHéllo from send-dm.",$out);
            assertStringContains('Messages: 3 decrypted, 1 could not be decrypted',$out);
        } finally {
            \ForumRewrite\Security\GpgHomeCleaner::dispose($old);
            foreach (glob(self::stateDir($root,'older').'/*/keyring') ?: [] as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
            self::disposeKeyrings($root); $server->close();
        }
    }

    private static function succeeded(int $code, string $out): void
    {
        if ($code!==0) throw new RuntimeException('exit '.$code.': '.$out);
    }

    public function testDeployToysUpdatesTheInstalledPacksForAnOperatorOnly(): void
    {
        self::each(fn () => $this->checkDeployToysUpdatesTheInstalledPacksForAnOperatorOnly());
    }

    private function checkDeployToysUpdatesTheInstalledPacksForAnOperatorOnly(): void
    {
        $toys=sys_get_temp_dir().'/quill-toys-'.bin2hex(random_bytes(6)); $slug='quill-'.bin2hex(random_bytes(4));
        $commit=static function (string $html) use ($toys): string {
            file_put_contents($toys.'/pack/index.html',$html);
            return (string) shell_exec('cd '.escapeshellarg($toys.'/pack').' && git init -q && git add . && git -c user.name=T -c user.email=t@example.invalid commit -qm x && git rev-parse HEAD');
        };
        mkdir($toys.'/pack',0755,true);
        copy(__DIR__.'/fixtures/toy_pack/icon.png',$toys.'/pack/icon.png');
        file_put_contents($toys.'/pack/pack.txt',"Schema: toy-pack-v1\nToy: {$slug} | Quill toy | index.html | icon.png | For a test.\n");
        $first=substr($commit('<h1>one</h1>'),0,12);
        [$server,$repo,$db,$root,$script,$approver,$pending,$posts]=self::approvalFixture(['FORUM_TOY_INSTALL_ROOT'=>$toys.'/state/toys']);
        try {
            [$code,$out]=self::run($script,array_merge($approver,['deploy','toys']));
            assertSame(1,$code,$out); assertStringContains("Action: toys\nOutcome: refused\nReason: not_installed\nMessage: No toy packs are installed here.\n",$out);

            (new \ForumRewrite\ToyInstaller($toys.'/state/toys'))->add($toys.'/pack');
            $second=substr($commit('<h1>two</h1>'),0,12);
            [$code,$out]=self::run($script,array_merge($pending[0],['deploy','toys']));
            assertSame(2,$code,$out); assertStringContains('HTTP 403',$out);
            assertStringContains('one',(string) file_get_contents($toys.'/state/toys/pack/index.html'));

            [$code,$out]=self::run($script,array_merge($approver,['deploy','toys']));
            assertSame(0,$code,$out);
            assertStringContains("Outcome: updated\nReason: -\nMessage: Quill toy updated.\nOld-Commit: {$first}\nNew-Commit: {$second}\n",$out);
            assertStringContains('two',(string) file_get_contents($toys.'/state/toys/pack/index.html'));
            $log=(string) file_get_contents($toys.'/state/logs/toy_updates.txt');
            assertStringContains("Pack: pack\nActor: ".array_key_first($posts)."\nOld-Commit: {$first}",$log);

            [$code,$out]=self::run($script,array_merge($approver,['deploy','toys']));
            assertSame(0,$code,$out); assertStringContains("Outcome: up_to_date\nReason: -\nMessage: Quill toy is up to date.\n",$out);

            $commit('<script src="gone.js"></script>');
            [$code,$out]=self::run($script,array_merge($approver,['deploy','toys']));
            assertSame(1,$code,$out); assertStringContains('Outcome: failed',$out); assertStringContains("'gone.js' is not in the pack.",$out);
            assertStringContains('two',(string) file_get_contents($toys.'/state/toys/pack/index.html'));
            assertSame($log,(string) file_get_contents($toys.'/state/logs/toy_updates.txt'));
        } finally {
            $server->close(); self::disposeKeyrings($root);
            exec('rm -rf '.escapeshellarg($toys).' '.escapeshellarg(dirname(__DIR__).'/public/assets/toys/').$slug.'-*');
        }
    }

    public function testDeployRunsThePageActionsForAnOperatorOnly(): void
    {
        self::each(fn () => $this->checkDeployRunsThePageActionsForAnOperatorOnly());
    }

    /**
     * deploy signs in and posts to /tools/deploy/ like the page's buttons. The test server's
     * application directory is not a Git checkout, so status shows no commit and now is refused
     * without touching anything.
     */
    private function checkDeployRunsThePageActionsForAnOperatorOnly(): void
    {
        [$server,$repo,$db,$root,$script,$approver,$pending,$posts]=self::approvalFixture();
        try {
            // A key that is not a root-approved operator is refused by the server, and says so.
            [$code,$out]=self::run($script,array_merge($pending[0],['deploy','status']));
            assertSame(2,$code,$out); assertStringContains('Error: HTTP 403: Deploying requires a signed-in root-approved operator.',$out);

            [$code,$out]=self::run($script,array_merge($approver,['deploy','status']));
            assertSame(0,$code,$out);
            assertStringContains("Action: status\nCommit: -\nTarget: -\nBehind: -\nLast-Checked: -\nBusy: no\n",$out);
            assertStringContains("Latest-Outcome: -\nLatest-Actor: -\nLatest-Finished-At: -\nLatest-Message: -",$out);
            assertStringNotContains('Outcome: refused',$out);

            // A refused deploy exits 1 and names the reason; the attempt is recorded with this key as the actor.
            [$code,$out]=self::run($script,array_merge($approver,['deploy','now']));
            assertSame(1,$code,$out);
            assertStringContains("Action: now\nOutcome: refused\nReason: not_a_checkout\nMessage: The application directory is not a Git checkout.\nOld-Commit: -\nNew-Commit: -\n",$out);
            assertStringContains("Latest-Outcome: refused\nLatest-Actor: ".array_key_first($posts)."\n",$out);

            // --expect reaches the server with now; a value that is not a commit is refused there with exit 2.
            [$code,$out]=self::run($script,array_merge($approver,['deploy','now','--expect',str_repeat('ab',20)]));
            assertSame(1,$code,$out); assertStringContains('Reason: not_a_checkout',$out);
            [$code,$out]=self::run($script,array_merge($approver,['deploy','now','--expect','main']));
            assertSame(2,$code,$out); assertStringContains('Error: HTTP 400: expect must be a full commit SHA, as deploy check reports it.',$out);
            [$code,$out]=self::run($script,array_merge($approver,['deploy','check','--expect',str_repeat('ab',20)]));
            assertSame(2,$code,$out); assertStringContains('Error: --expect goes with deploy now',$out);
        } finally {self::disposeKeyrings($root); $server->close();}
    }

    public function testDownloadedReaderAndPublicDelivery(): void
    {
        self::each(fn () => $this->checkDownloadedReaderAndPublicDelivery());
    }

    private function checkDownloadedReaderAndPublicDelivery(): void
    {
        $name=self::$client;
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            [$h,$script]=AgentPostingApiTest::request($server,'/'.$name);
            assertStringContains('200',$h[0]); assertTrue(in_array('Content-Type: text/plain; charset=utf-8',$h,true));
            assertSame(file_get_contents(dirname(__DIR__).'/public/'.$name),$script);
            if ($name==='quill.py') {
                [$h,$old]=AgentPostingApiTest::request($server,'/frm.py');
                assertStringContains('200',$h[0]); assertSame($script,$old);
            }
            $path=$root.'/downloaded.'.pathinfo($name,PATHINFO_EXTENSION); file_put_contents($path,$script);
            [$code,$out]=self::run($path,['--site',$server->url,'index']); assertSame(0,$code,$out);
            $input=SignedPostIdentityTest::bundle(); [, $post]=SingleRequestHttpTest::request($server,$input);
            foreach(['read','check'] as $action) {
                [$code,$out]=self::run($path,['--site',$server->url,$action,$post['post_id']]); assertSame(0,$code,$out);
                assertStringContains($post['post_id'],$out);
            }
            [$code,$out]=self::run($path,['--site',$server->url,'check','missing']); assertSame(1,$code,$out);
            assertStringContains('Status: missing',$out);
            [$h,$body]=AgentPostingApiTest::request($server,'/'.$name,'HEAD'); assertSame('',$body);
        } finally {$server->close();}
        [$server]=SingleRequestHttpTest::server(['FORUM_APPROVED_MEMBERS_ONLY'=>'true']);
        try {
            [$h,$body]=AgentPostingApiTest::request($server,'/'.$name); assertStringContains('200',$h[0]);
            [$code,$out]=self::run($path,['--site',$server->url,'check','missing']); assertSame(2,$code,$out); assertStringContains('Status: unknown',$out);
        } finally {$server->close();}
    }

    /** The served PHP client is text, never a script the web server runs. */
    public function testServedPhpClientIsNeverExecuted(): void
    {
        [$server]=SingleRequestHttpTest::server();
        try {
            [$h,$body]=AgentPostingApiTest::request($server,'/quill.php');
            assertTrue(in_array('Content-Type: text/plain; charset=utf-8',$h,true)); assertStringContains("const QUILL_VERSION = '",$body);
        } finally {$server->close();}
        exec('php-cgi -v 2>/dev/null',$o,$cgi);
        if ($cgi===0) {
            exec('php-cgi -q '.escapeshellarg(dirname(__DIR__).'/public/quill.php').' 2>&1',$output,$code);
            assertSame('',trim(implode("\n",$output)),'Outside the CLI, quill.php prints nothing');
        }
    }

    public function testUpdateNoticeComparesVersions(): void
    {
        $public=dirname(__DIR__).'/public';
        foreach (['quill'=>'quill.py','quill-pl'=>'quill.pl','quill-php'=>'quill.php'] as $agent=>$name) {
            $current=\ForumRewrite\Http\ClientDownload::currentVersion($public,$name);
            assertTrue($current!==null && preg_match('/^\d{4}-\d{2}-\d{2}(\.\d+)?$/',$current)===1, 'public/'.$name.' needs a QUILL_VERSION line');
            $notice=\ForumRewrite\Http\ClientDownload::notice($agent.'/2000-01-01',$public);
            assertSame('You are running Quill 2000-01-01; this site serves '.$current.'. Fetch it from /'.$name.'.',$notice);
            foreach ([$agent.'/'.$current,$agent.'/'.$current.'.2',$agent.'/2999-01-01',$agent.'/unknown'] as $same) {
                assertSame(null,\ForumRewrite\Http\ClientDownload::notice($same,$public),$same);
            }
        }
        foreach (['Python-urllib/3.12','curl/8.5.0','quill-rb/2000-01-01',''] as $agent) {
            assertSame(null,\ForumRewrite\Http\ClientDownload::notice($agent,$public),$agent);
        }
        $root=sys_get_temp_dir().'/quill-version-'.bin2hex(random_bytes(4)); mkdir($root);
        try {
            file_put_contents($root.'/quill.py',"#!/usr/bin/env python3\n\"\"\"Quill.\"\"\"\nQUILL_VERSION = \"2026-11-16.2\"\n");
            file_put_contents($root.'/quill.pl',"#!/usr/bin/env perl\nour \$QUILL_VERSION = '2026-11-17';\n");
            file_put_contents($root.'/quill.php',"#!/usr/bin/env php\n<?php\n\ndeclare(strict_types=1);\n\nconst QUILL_VERSION = '2026-11-18.3';\n");
            assertSame('2026-11-16.2',\ForumRewrite\Http\ClientDownload::currentVersion($root));
            assertSame('2026-11-17',\ForumRewrite\Http\ClientDownload::currentVersion($root,'quill.pl'));
            assertSame('2026-11-18.3',\ForumRewrite\Http\ClientDownload::currentVersion($root,'quill.php'));
            assertTrue(\ForumRewrite\Http\ClientDownload::notice('quill/2026-11-16',$root)!==null);
            assertSame(null,\ForumRewrite\Http\ClientDownload::notice('quill/2026-11-16.2',$root));
            // Each version is compared with its own file: a Perl copy as new as quill.pl is current even though quill.py is older.
            assertSame(null,\ForumRewrite\Http\ClientDownload::notice('quill-pl/2026-11-17',$root));
            assertTrue(str_ends_with((string) \ForumRewrite\Http\ClientDownload::notice('quill-php/2026-11-18.2',$root),'Fetch it from /quill.php.'));
            assertSame(null,\ForumRewrite\Http\ClientDownload::notice('quill/2026-11-16',$root.'/missing'));
        } finally { foreach (['py','pl','php'] as $ext) @unlink($root.'/quill.'.$ext); @rmdir($root); }
    }

    public function testOutdatedCopyIsToldOnEveryResponse(): void
    {
        self::each(fn () => $this->checkOutdatedCopyIsToldOnEveryResponse());
    }

    private function checkOutdatedCopyIsToldOnEveryResponse(): void
    {
        $name=self::$client;
        $agent=['quill.py'=>'quill','quill.pl'=>'quill-pl','quill.php'=>'quill-php'][$name];
        $versionLine=['quill.py'=>'/^QUILL_VERSION = "[^"]+"/m','quill.pl'=>'/^our \$QUILL_VERSION = \'[^\']+\'/m','quill.php'=>'/^const QUILL_VERSION = \'[^\']+\'/m'][$name];
        $oldLine=['quill.py'=>'QUILL_VERSION = "2000-01-01"','quill.pl'=>'our $QUILL_VERSION = \'2000-01-01\'','quill.php'=>'const QUILL_VERSION = \'2000-01-01\''][$name];
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server();
        try {
            $get=static function (string $path, string $agent) use ($server): array {
                $context=stream_context_create(['http'=>['ignore_errors'=>true,'header'=>'User-Agent: '.$agent."\r\n",'timeout'=>40]]);
                $body=file_get_contents($server->url.$path,false,$context);
                return [$http_response_header,$body];
            };
            foreach (['/api/','/api/list_index','/'.$name,'/no-such-page'] as $path) {
                [$h]=$get($path,$agent.'/2000-01-01');
                assertTrue((bool) preg_grep('/^X-Quill-Update: You are running Quill 2000-01-01; .*Fetch it from \/'.preg_quote($name,'/').'\.$/i',$h),$path);
                [$h]=$get($path,'curl/8.5.0');
                assertSame([],preg_grep('/^X-Quill-Update:/i',$h),$path);
            }
            [, $script]=$get('/'.$name,'curl/8.5.0');
            $current=\ForumRewrite\Http\ClientDownload::currentVersion(dirname(__DIR__).'/public',$name);
            [$h]=$get('/api/',$agent.'/'.$current); assertSame([],preg_grep('/^X-Quill-Update:/i',$h));
            $path=$root.'/'.($name==='quill.py'?'frm.py':$name); file_put_contents($path,preg_replace($versionLine,$oldLine,$script,1));
            assertStringContains('2000-01-01',(string) file_get_contents($path));
            [$code,$out]=self::run($path,['--site',$server->url,'index']); assertSame(0,$code,$out);
            assertSame(1,substr_count($out,'Update: You are running Quill 2000-01-01; this site serves '.$current.'. Fetch it from /'.$name.'.'),$out);
            file_put_contents($path,$script);
            [$code,$out]=self::run($path,['--site',$server->url,'index']); assertSame(0,$code,$out);
            assertTrue(!str_contains($out,'Update:'),$out);
        } finally {$server->close();}
    }

    /**
     * The three versions share one state directory: a key made by one posts from the others under
     * the same identity, and a write one version saved is resumed by another without a duplicate.
     */
    public function testVersionsShareKeysAndResumeEachOthersOperations(): void
    {
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_UNICODE_AUTHORED_TEXT'=>'true']);
        try {
            $marker=$root.'/lose-response';
            $router=$server->directory.'/public/router.php';
            $hook='if ($_SERVER["REQUEST_URI"] === "/api/create_signed_post") ob_start(function($body) { if (is_file('.var_export($marker,true).')) { unlink('.var_export($marker,true).'); http_response_code(502); return "response lost"; } return $body; });';
            file_put_contents($router,str_replace('<?php','<?php '.$hook,file_get_contents($router)));
            $scripts=[];
            foreach (array_keys(self::CLIENTS) as $name) { self::$client=$name; $scripts[$name]=self::download($server,$root); }
            self::$client='quill.py';
            file_put_contents($root.'/body.txt',"Shared key, three clients. Café.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'shared'),'--retries','0'];
            $identitiesBefore=count(glob($repo.'/records/identity/*'));
            [$code,$out]=self::run($scripts['quill.py'],array_merge($base,['thread','--subject','Shared','--body-file',$root.'/body.txt','--no-report']));
            assertSame(0,$code,$out); preg_match('/Post-ID: (\S+)/',$out,$thread); preg_match('/Identity-ID: (\S+)/',$out,$identity);
            assertSame(1,preg_match('/^thread-\d{14}-[a-f0-9]{8}$/D',$thread[1]),'quill.py post ID: '.$thread[1]);
            assertStringContains("\nURL: ".$server->url.'/threads/'.$thread[1]."\n",$out."\n");
            foreach (['quill.pl','quill.php'] as $name) {
                [$code,$out]=self::run($scripts[$name],array_merge($base,['reply','--thread',$thread[1],'--body-file',$root.'/body.txt','--no-report']));
                assertSame(0,$code,$name.': '.$out); assertStringContains('Identity-ID: '.$identity[1],$out);
                preg_match('/Post-ID: (\S+)/',$out,$reply);
                assertSame(1,preg_match('/^reply-\d{14}-[a-f0-9]{8}$/D',$reply[1]),$name.' post ID: '.$reply[1]);
                assertStringContains("\nURL: ".$server->url.'/threads/'.$thread[1].'#post-'.$reply[1]."\n",$out."\n");
                // The printed anchor must name an element on the thread page.
                assertStringContains('id="post-'.$reply[1].'"',(string) file_get_contents($server->url.'/threads/'.rawurlencode($thread[1])));
                $post=(string) file_get_contents($server->url.'/api/get_post?post_id='.rawurlencode($reply[1]));
                assertStringContains('Author-Identity-ID: '.$identity[1],$post); assertStringContains('Shared key, three clients. Café.',$post);
            }
            assertSame($identitiesBefore+1,count(glob($repo.'/records/identity/*')));
            // A lost response in one version, resumed by the next: same bytes, one post.
            $tx=new \ForumRewrite\Write\SignedPostTransaction($repo);
            foreach ([['quill.pl','quill.py'],['quill.py','quill.php'],['quill.php','quill.pl']] as [$writer,$resumer]) {
                file_put_contents($marker,'yes');
                [$code,$out]=self::run($scripts[$writer],array_merge($base,['reply','--thread',$thread[1],'--body-file',$root.'/body.txt','--no-report']));
                assertSame(2,$code,$writer.': '.$out); assertStringContains('Resume: ',$out);
                preg_match('/^Saved-operation: (.+)$/m',$out,$operation);
                $head=$tx->git(['rev-parse','HEAD']);
                [$code,$out]=self::run($scripts[$resumer],array_merge($base,['reply','--resume',$operation[1],'--no-report']));
                assertSame(0,$code,$resumer.' resuming '.$writer.': '.$out); assertSame($head,$tx->git(['rev-parse','HEAD']));
                assertSame(1,preg_match('#^URL: '.preg_quote($server->url,'#').'/threads/'.preg_quote($thread[1],'#').'\#post-\S+$#m',$out),$resumer.': '.$out);
            }
            foreach (glob(self::stateDir($root,'shared').'/*/keyring') as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
        } finally {$server->close();}
    }

    /** Without the intl extension, quill.php sends non-ASCII drafts through the prepared route; the server composes NFC. */
    public function testPhpWithoutIntlStillPostsUnicode(): void
    {
        exec('php -n -r '.escapeshellarg('echo class_exists("Normalizer") ? "yes" : "no";'),$o,$code);
        if (($o[0]??'')!=='no') return; // intl is compiled in; nothing to check
        [$server,$repo,$db,$root]=SingleRequestHttpTest::server(['FORUM_UNICODE_AUTHORED_TEXT'=>'true']);
        try {
            self::$client='quill.php'; $script=self::download($server,$root); self::$client='quill.py';
            file_put_contents($root.'/body.txt',"Cafe\u{0301} without intl.\n");
            $base=['--site',$server->url,'--state-dir',self::stateDir($root,'nointl')];
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','Café','--body-file',$root.'/body.txt','--no-report']),'php -n');
            assertSame(0,$code,$out); assertStringContains('intl extension unavailable',$out);
            preg_match('/Post-ID: (\S+)/',$out,$id);
            $post=(string) file_get_contents($server->url.'/api/get_post?post_id='.rawurlencode($id[1]));
            assertStringContains("Caf\u{00E9} without intl.",$post);
            assertStringContains('Protocol: prepared',(string) file_get_contents(glob(self::stateDir($root,'nointl').'/*/operation-*/operation.txt')[0]));
            file_put_contents($root.'/ascii.txt',"Plain ASCII.\n");
            [$code,$out]=self::run($script,array_merge($base,['thread','--subject','ASCII','--body-file',$root.'/ascii.txt','--no-report']),'php -n');
            assertSame(0,$code,$out); assertStringNotContains('intl extension unavailable',$out);
            foreach (glob(self::stateDir($root,'nointl').'/*/keyring') as $home) \ForumRewrite\Security\GpgHomeCleaner::dispose($home);
        } finally {$server->close();}
    }
}
