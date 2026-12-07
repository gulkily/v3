<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ImportTestWorkspace.php';
require_once __DIR__ . '/Support/ImportHttpServer.php';

use ForumRewrite\Import\InstanceArchiveDownloader;

final class ImportInstanceCommandTest
{
    public function testRealInstanceDownloadPreviewImportAndRepeat(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('remote-renamed', true);
        $author = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
        $identityPath = '/records/identity/identity-openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt';
        $identity = str_replace('Subject: identity bootstrap', "Username: imported-author\nSubject: identity bootstrap", file_get_contents($source . $identityPath));
        $w->put($source . $identityPath, $identity);
        $w->put($source . '/records/posts/remote-thread.txt', str_replace("Subject: Imported remote-thread\n", '', $w->post('remote-thread', "Author-Identity-ID: {$author}\n")));
        $w->put($source . '/records/posts/remote-reply.txt', $w->post('remote-reply', "Thread-ID: remote-thread\nParent-ID: remote-thread\nAuthor-Identity-ID: {$author}\n"));
        $w->put($source . '/records/thread-subjects/remote-subject.txt', "Record-ID: remote-subject\nCreated-At: 2026-04-15T15:30:00Z\nThread-ID: remote-thread\nOperation: set\nSubject: Remote subject revised\n\n");
        $w->put($source . '/records/post-reactions/remote-like.txt', "Record-ID: remote-like\nCreated-At: 2026-04-15T15:30:00Z\nPost-ID: remote-thread\nOperation: add\nTags: like\nAuthor-Identity-ID: {$author}\n\n");
        $signedLabel = $w->signedLabel($source, ['.asc', '.sig']);
        $w->git($source);
        $target = $w->repository('target', true);
        unlink($target . '/' . $signedLabel);
        $w->put($target . $identityPath, $identity);
        $w->git($target);
        $server = new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), $w->root . '/source.log', [
            'FORUM_REPOSITORY_ROOT' => $source,
            'FORUM_DATABASE_PATH' => $w->root . '/source-cache/index.sqlite3',
            'FORUM_STATIC_HTML_ROOT' => $w->root . '/source-static',
            'FORUM_TASK_QUEUE_DATABASE_PATH' => $w->root . '/source-private/tasks.sqlite3',
            'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
        ]);
        $command = [__DIR__ . '/../v3', 'import-instance', $server->url,
            '--repository-root=' . $target, '--database-path=' . $w->root . '/target-cache/index.sqlite3', '--static-html-root=' . $w->root . '/target-static'];
        [$code, $output] = $w->command([...$command, '--dry-run']);
        assertSame(0, $code, $output);
        assertStringContains('Preview result: complete', $output);
        assertTrue(!is_file($target . '/records/posts/remote-thread.txt'));
        assertTrue(!is_file($target . '/' . $signedLabel . '.asc'));
        assertStringNotContains('Progress: ', $output);
        [$code, $output] = $w->command([...$command, '--progress-lines']);
        assertSame(0, $code, $output);
        assertStringContains('Import result: complete', $output);
        preg_match_all('/^Progress: (\S+)(?: (\d+)\/(\d+|\?))?$/m', $output, $steps, PREG_SET_ORDER);
        $order = array_values(array_unique(array_column($steps, 1)));
        assertSame(['download', 'extract', 'plan', 'install', 'commit', 'publish', 'images', 'done'], $order, $output);
        $installs = array_values(array_filter($steps, static fn (array $step): bool => $step[1] === 'install'));
        assertSame('0', $installs[0][2]);
        assertSame(end($installs)[3], end($installs)[2]);
        $downloads = array_values(array_filter($steps, static fn (array $step): bool => $step[1] === 'download'));
        assertSame(end($downloads)[3], end($downloads)[2]);
        assertStringNotContains('Rendering ', $output);
        assertStringNotContains('Fingerprinting and copying assets', $output);
        assertTrue(is_file($target . '/records/posts/remote-thread.txt'));
        foreach (['', '.asc', '.sig'] as $suffix) {
            assertSame(file_get_contents($source . '/' . $signedLabel . $suffix), file_get_contents($target . '/' . $signedLabel . $suffix));
        }
        assertTrue(!file_exists($w->root . '/target-static/current'));
        $targetServer = new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), $w->root . '/target.log', [
            'FORUM_REPOSITORY_ROOT' => $target,
            'FORUM_DATABASE_PATH' => $w->root . '/target-cache/index.sqlite3',
            'FORUM_STATIC_HTML_ROOT' => $w->root . '/target-static',
            'FORUM_TASK_QUEUE_DATABASE_PATH' => $w->root . '/target-private/tasks.sqlite3',
            'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
        ]);
        $page = file_get_contents($targetServer->url . '/threads/remote-thread');
        assertStringContains('Remote subject revised', $page);
        assertStringContains('Imported body', $page);
        assertStringContains('imported-author', $page);
        assertStringContains('Remote subject revised', file_get_contents($targetServer->url . '/tags/general'));
        assertStringContains('Remote subject revised', file_get_contents($targetServer->url . '/api/get_thread?thread_id=remote-thread'));
        $snapshot = file_get_contents($targetServer->url . '/offline/snapshot.sqlite3');
        assertSame("SQLite format 3\0", substr($snapshot, 0, 16));
        assertSame(hash_file('sha256', $w->root . '/target-static/offline/snapshot.sqlite3'), hash('sha256', $snapshot));
        $pdo = new PDO('sqlite:' . $w->root . '/target-cache/index.sqlite3');
        assertSame(1, (int) $pdo->query("SELECT post_score_total FROM posts WHERE post_id='remote-thread'")->fetchColumn());
        assertSame(1, (int) $pdo->query('SELECT count(*) FROM profiles WHERE is_approved=1')->fetchColumn());
        $pdo = null;
        $w->put($w->root . '/sources.json', json_encode(['remote' => $server->url]));
        $command[2] = 'remote';
        $command[] = '--sources=' . $w->root . '/sources.json';
        [$code, $output] = $w->command($command);
        assertSame(0, $code, $output);
        assertStringContains('import: 0', $output);
        assertSame('2', trim($w->command(['git', '-C', $target, 'rev-list', '--count', 'HEAD'])[1]));
    }

    public function testLegacySourceWithImagesDownloadsImportsAndReportsRealBackupFailures(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('legacy-source', true);
        $target = $w->repository('legacy-target', true);
        $image = $w->root . '/pixel.png';
        $w->put($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC'));
        $store = new \ForumRewrite\Images\ImageStore($source);
        $ref = \ForumRewrite\Images\ImageStore::inspect($image, 'Legacy pixel');
        $store->put($image, $ref);
        $bodies = ['legacy-text' => 'Legacy plain body', 'legacy-image' => \ForumRewrite\Images\ImageReference::line($ref), 'legacy-portable' => 'Legacy portable body'];
        $original = [];
        foreach ($bodies as $id => $body) {
            $original[$id] = str_replace("Created-At: 2026-04-10T12:00:00Z\n", '', $w->post($id, '', $body));
            $w->put($source . '/records/posts/' . $id . '.txt', $original[$id]);
        }
        $w->put($source . '/records/post-timestamps/legacy-portable.json', \ForumRewrite\Canonical\LegacyPostTimestamp::encode('legacy-portable', $original['legacy-portable'], '2020-01-02T03:04:05Z'));
        $w->git($source);
        $w->git($target);
        $loader = new \ForumRewrite\Canonical\CanonicalRecordRepository($source, allowLegacyFilesystemTimestamp: false);
        $expectedDates = [];
        foreach ($bodies as $id => $_) { $expectedDates[$id] = $loader->loadPost('records/posts/' . $id . '.txt')->createdAt; }
        $server = new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), $w->root . '/source.log', [
            'FORUM_REPOSITORY_ROOT' => $source,
            'FORUM_DATABASE_PATH' => $w->root . '/source-cache/index.sqlite3',
            'FORUM_STATIC_HTML_ROOT' => $w->root . '/source-static',
            'FORUM_TASK_QUEUE_DATABASE_PATH' => $w->root . '/source-private/tasks.sqlite3',
            'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
        ]);
        foreach (['repository.tar.gz' => "\x1f\x8b", 'repository.zip' => 'PK', 'images.zip' => 'PK', 'images.tar' => 'manifest.json'] as $format => $prefix) {
            $bytes = file_get_contents($server->url . '/downloads/' . $format);
            assertSame($prefix, substr($bytes, 0, strlen($prefix)), $format);
            assertStringContains('200', $http_response_header[0]);
        }
        $command = [__DIR__ . '/../v3', 'import-instance', $server->url,
            '--repository-root=' . $target, '--database-path=' . $w->root . '/target-cache/index.sqlite3', '--static-html-root=' . $w->root . '/target-static'];
        $targetStore = new \ForumRewrite\Images\ImageStore($target);
        [$code, $output] = $w->command([...$command, '--dry-run']);
        assertSame(0, $code, $output);
        assertStringContains('Preview result: complete', $output);
        assertStringContains('Images: complete', $output);
        assertStringContains('images_to_add: 1', $output);
        assertTrue(!is_file($target . '/records/posts/legacy-text.txt'));
        assertSame(false, $targetStore->isPresent($ref));
        [$code, $output] = $w->command($command);
        assertSame(0, $code, $output);
        assertStringContains('Import result: complete', $output);
        assertStringNotContains('Rendering ', $output);
        assertStringNotContains('Fingerprinting and copying assets', $output);
        assertStringContains('Images: complete', $output);
        assertStringContains('images_added: 1', $output);
        assertSame($ref, \ForumRewrite\Images\ImageStore::inspect($targetStore->resolve($ref), 'Legacy pixel'));
        $pdo = new PDO('sqlite:' . $w->root . '/target-cache/index.sqlite3');
        foreach ($original as $id => $bytes) {
            assertSame($bytes, file_get_contents($source . '/records/posts/' . $id . '.txt'));
            assertSame($bytes, file_get_contents($target . '/records/posts/' . $id . '.txt'));
            $query = $pdo->prepare('SELECT created_at FROM posts WHERE post_id = ?');
            $query->execute([$id]);
            assertSame($expectedDates[$id], $query->fetchColumn());
        }
        $query = null;
        $pdo = null;
        assertTrue(!file_exists($w->root . '/target-static/current'));
        $targetServer = new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), $w->root . '/target.log', [
            'FORUM_REPOSITORY_ROOT' => $target,
            'FORUM_DATABASE_PATH' => $w->root . '/target-cache/index.sqlite3',
            'FORUM_STATIC_HTML_ROOT' => $w->root . '/target-static',
            'FORUM_TASK_QUEUE_DATABASE_PATH' => $w->root . '/target-private/tasks.sqlite3',
            'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
            'FORUM_IMAGE_CONTENT_ENABLED' => 'true',
        ]);
        assertStringContains('Legacy plain body', file_get_contents($targetServer->url . '/threads/legacy-text'));
        assertSame(file_get_contents($image), file_get_contents($targetServer->url . '/images/' . \ForumRewrite\Images\ImageReference::filename($ref)));
        $head = $w->command(['git', '-C', $target, 'rev-parse', 'HEAD'])[1];
        [$code, $output] = $w->command($command);
        assertSame(0, $code, $output);
        assertStringContains('import: 0', $output);
        assertStringContains('images_present: 1', $output);
        assertStringNotContains('Downloading image backup', $output);
        assertSame($head, $w->command(['git', '-C', $target, 'rev-parse', 'HEAD'])[1]);
        assertSame('', trim($w->command(['git', '-C', $source, 'status', '--porcelain'])[1]));

        // Replay a source validation failure through the real exporter and CLI.
        $w->put($source . '/records/posts/broken.txt', $w->post('broken', '', \ForumRewrite\Images\ImageReference::line($ref) . "\n" . \ForumRewrite\Images\ImageReference::line($ref)));
        $w->git($source);
        [$code, $output] = $w->command([...$command, '--dry-run']);
        assertSame(1, $code, $output);
        if (!str_contains($output, 'Source archive returned HTTP 500')) { throw new RuntimeException($output); }
        assertStringNotContains('records/posts/broken.txt:', $output);
        assertStringContains('records/posts/broken.txt:', file_get_contents($w->root . '/source.log'));
        assertStringContains('source integrity', $output);
        assertStringNotContains('--resume', $output);
        assertSame($head, $w->command(['git', '-C', $target, 'rev-parse', 'HEAD'])[1]);
        unlink($source . '/records/posts/broken.txt');
        $w->git($source);
        unlink($store->resolve($ref));
        [$code, $output] = $w->command([...$command, '--dry-run']);
        // A missing source image no longer blocks the text: the archive lists it and the import continues.
        assertSame(0, $code, $output);
        assertStringContains('Excluded archive category missing-images.txt: 1', $output);
        assertStringContains('Preview result: complete', $output);
        assertSame($head, $w->command(['git', '-C', $target, 'rev-parse', 'HEAD'])[1]);
    }

    public function testPartialResultsExplainConflictsAndExclusions(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('source', true);
        $target = $w->repository('target', true);
        $w->git($target);
        $original = file_get_contents($target . '/records/posts/root-001.txt');
        $w->put($source . '/records/posts/root-001.txt', $w->post('root-001', '', 'Conflicting source content'));
        $w->put($source . '/records/new-family/unknown.txt', 'unsupported');
        $archive = $w->root . '/source.tar.gz';
        $w->command(['tar', '-czf', $archive, '-C', $w->root, 'source']);
        $router = $w->root . '/router.php';
        $w->put($router, '<?php readfile(__DIR__ . "/source.tar.gz");');
        $server = new ImportHttpServer($router, $w->root . '/http.log');
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, '--verbose',
            '--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3', '--static-html-root=' . $w->root . '/static']);
        assertSame(2, $code, $output);
        assertStringContains('Import result: partial', $output);
        assertStringContains('conflict: records/posts/root-001.txt', $output);
        assertStringContains('unsupported: records/new-family/unknown.txt', $output);
        assertStringContains('excluded: records/instance/public.txt', $output);
        assertStringContains('Review:', $output);
        assertStringContains('Review cause: records/posts/root-001.txt', $output);
        [$previewCode, $previewOutput] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, '--dry-run',
            '--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3']);
        assertSame(2, $previewCode, $previewOutput);
        assertStringContains('Conflict: Existing path or canonical identity has different bytes (1 file)', $previewOutput);
        assertStringNotContains('Review cause: ', $previewOutput);
        assertStringContains('Use --verbose', $previewOutput);
        assertTrue(!str_contains($previewOutput, 'conflict: records/posts/'));
        assertStringContains('Excluded: Instance authority', $previewOutput);
        assertSame($original, file_get_contents($target . '/records/posts/root-001.txt'));
        assertSame('1', trim($w->command(['git', '-C', $target, 'rev-list', '--count', 'HEAD'])[1]));
    }

    public function testWithApprovalsImportsApprovalRecordsAndPointsToSuggestRoots(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('source');
        $target = $w->repository('target', true);
        $w->git($target);
        $w->put($source . '/records/posts/approval-1.txt', str_replace('Board-Tags: general', 'Board-Tags: identity approval', $w->post('approval-1')));
        $w->command(['tar', '-czf', $w->root . '/source.tar.gz', '-C', $w->root, 'source']);
        $w->put($w->root . '/router.php', '<?php readfile(__DIR__ . "/source.tar.gz");');
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        $paths = ['--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3', '--static-html-root=' . $w->root . '/static'];

        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, '--dry-run', ...$paths]);
        assertStringContains('Approvals: 1 approval/invitation post(s) were left out', $output);
        assertStringContains('rerun this import with --with-approvals', $output);

        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, '--with-approvals', ...$paths]);
        assertSame(0, $code, $output);
        assertTrue(is_file($target . '/records/posts/approval-1.txt'));
        assertStringContains('Next: ./v3 approval suggest-roots --repository-root=', $output);

        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--resume', '--with-approvals', ...$paths]);
        assertSame(1, $code, $output);
        assertStringContains('--with-approvals applies to a new import', $output);
    }

    public function testCliResumeDoesNotNeedTheRemoteSourceAgain(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('source');
        $target = $w->repository('target', true);
        $w->git($target);
        $w->put($source . '/records/posts/resume-thread.txt', $w->post('resume-thread'));
        $w->command(['tar', '-czf', $w->root . '/source.tar.gz', '-C', $w->root, 'source']);
        $w->put($w->root . '/router.php', '<?php readfile(__DIR__ . "/source.tar.gz");');
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        $static = $w->root . '/static';
        $w->put($static, 'File blocking publication directory creation');
        $options = ['--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3', '--static-html-root=' . $static];
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, ...$options]);
        assertSame(1, $code, $output);
        assertTrue(is_file($target . '/records/posts/resume-thread.txt'));
        assertStringContains('An interrupted merge is pending. Use --resume', $output);
        $journal = file_get_contents($target . '/.git/instance-import/pending.json');
        $w->put($w->root . '/router.php', '<?php http_response_code(409); header("Content-Type: text/plain"); echo "Backup failed: Missing required post header: Created-At";');
        [$failedCode, $failedOutput] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, ...$options]);
        assertSame(1, $failedCode, $failedOutput);
        assertStringContains('Source error: Backup failed: Missing required post header: Created-At', $failedOutput);
        assertStringContains('An interrupted merge is pending. Use --resume', $failedOutput);
        assertSame($journal, file_get_contents($target . '/.git/instance-import/pending.json'));
        unset($server);
        unlink($static);
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--resume', ...$options]);
        if ($code !== 0) { throw new RuntimeException($output); }
        assertSame(0, $code, $output);
        assertStringContains('Import result: complete', $output);
        assertStringNotContains('Rendering ', $output);
        assertStringNotContains('Fingerprinting and copying assets', $output);
        assertTrue(!file_exists($static . '/current'));
        assertSame('2', trim($w->command(['git', '-C', $target, 'rev-list', '--count', 'HEAD'])[1]));
    }

    public function testCliCancelRefusesCommittedImportAndReportsMissingJournal(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('source');
        $target = $w->repository('target', true);
        $w->git($target);
        $w->put($source . '/records/posts/cancel-thread.txt', $w->post('cancel-thread'));
        $w->command(['tar', '-czf', $w->root . '/source.tar.gz', '-C', $w->root, 'source']);
        $w->put($w->root . '/router.php', '<?php readfile(__DIR__ . "/source.tar.gz");');
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        $static = $w->root . '/static';
        $w->put($static, 'File blocking publication directory creation');
        $options = ['--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3'];
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, ...$options, '--static-html-root=' . $static]);
        assertSame(1, $code, $output);
        assertStringContains('or --cancel to discard it', $output);
        unset($server);
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--cancel', ...$options]);
        assertSame(1, $code, $output);
        assertStringContains('already committed its content', $output);
        assertTrue(is_file($target . '/.git/instance-import/pending.json'));
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--cancel', '--resume', ...$options]);
        assertSame(1, $code, $output);
        unlink($static);
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--resume', ...$options, '--static-html-root=' . $static]);
        assertSame(0, $code, $output);
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--cancel', ...$options]);
        assertSame(1, $code, $output);
        assertStringContains('No interrupted import to cancel.', $output);
    }

    public function testImageFailuresKeepTextAndRerunOrResumeRecovers(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('source');
        $image = $w->root . '/pixel.png';
        $w->put($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC'));
        $ref = \ForumRewrite\Images\ImageStore::inspect($image, 'Recovery pixel');
        $name = \ForumRewrite\Images\ImageReference::filename($ref);
        $w->put($source . '/records/posts/image-thread.txt', $w->post('image-thread', '', \ForumRewrite\Images\ImageReference::line($ref)));
        $w->command(['tar', '-czf', $w->root . '/source.tar.gz', '-C', $w->root, 'source']);
        $zip = new ZipArchive();
        assertTrue($zip->open($w->root . '/images.zip', ZipArchive::CREATE) === true);
        $zip->addFromString('manifest.json', '{"schema":"forum-images-v1","repository_head":"unrelated","objects":{}}');
        $zip->addEmptyDir('objects');
        $zip->addFile($image, 'objects/' . $name);
        assertTrue($zip->close());
        $w->put($w->root . '/router.php', <<<'ROUTER'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/downloads/repository.tar.gz') { readfile(__DIR__ . '/source.tar.gz'); exit; }
$mode = trim((string) @file_get_contents(__DIR__ . '/mode'));
if ($path === '/downloads/images.zip' && $mode === 'ok') { header('Content-Type: application/zip'); readfile(__DIR__ . '/images.zip'); exit; }
if ($path === '/downloads/images.zip' && $mode === 'off') { http_response_code(403); header('Content-Type: text/plain'); echo "Backup unavailable.\n"; exit; }
if ($path === '/downloads/images.zip' && $mode === 'slow') { sleep(8); exit; }
http_response_code(404); echo 'not found';
ROUTER);
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        $target = $w->repository('target', true);
        $w->git($target);
        $store = new \ForumRewrite\Images\ImageStore($target);
        $options = ['--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3', '--static-html-root=' . $w->root . '/static'];
        $import = [__DIR__ . '/../v3', 'import-instance', $server->url, ...$options];

        foreach (['off' => 'image backups are turned off on the source', 'old' => 'the source has no image download'] as $mode => $reason) {
            $w->put($w->root . '/mode', $mode);
            [$code, $output] = $w->command($import);
            assertSame(2, $code, $output);
            assertStringContains('Import result: complete', $output);
            assertStringContains('Images: partial', $output);
            assertStringContains('Images missing: 1 — ' . $reason, $output);
            assertStringContains('Rerun ./v3 import-instance with the source URL', $output);
            assertTrue(is_file($target . '/records/posts/image-thread.txt'));
            assertSame(false, $store->isPresent($ref));
        }

        $w->put($w->root . '/mode', 'slow');
        [$code, $output] = $w->command([...$import, '--time-limit=4']);
        assertTrue($code !== 0, $output);
        assertTrue(is_file($target . '/records/posts/image-thread.txt'));
        assertTrue(!is_file($target . '/.git/instance-import/pending.json'));
        assertSame(false, $store->isPresent($ref));

        $w->put($w->root . '/mode', 'ok');
        [$code, $output] = $w->command($import);
        assertSame(0, $code, $output);
        assertStringContains('import: 0', $output);
        assertStringContains('images_added: 1', $output);
        assertSame($ref, \ForumRewrite\Images\ImageStore::inspect($store->resolve($ref), 'Recovery pixel'));

        // An interrupted import resumes its images from the saved source URL.
        $second = $w->repository('second', true);
        $w->git($second);
        $secondStore = new \ForumRewrite\Images\ImageStore($second);
        $static = $w->root . '/second-static';
        $w->put($static, 'File blocking publication directory creation');
        $secondOptions = ['--repository-root=' . $second, '--database-path=' . $w->root . '/second-cache/index.sqlite3', '--static-html-root=' . $static];
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url, ...$secondOptions]);
        assertSame(1, $code, $output);
        assertTrue(is_file($second . '/.git/instance-import/pending.json'));
        assertSame(false, $secondStore->isPresent($ref));
        unlink($static);
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', '--resume', ...$secondOptions]);
        assertSame(0, $code, $output);
        assertStringContains('images_added: 1', $output);
        assertTrue($secondStore->isPresent($ref));
    }

    public function testClosedOutputPipeStillFinishesImportWithoutNotices(): void
    {
        $w = new ImportTestWorkspace();
        $source = $w->repository('source');
        $target = $w->repository('target', true);
        $w->git($target);
        $w->put($source . '/records/posts/pipe-thread.txt', $w->post('pipe-thread'));
        $w->command(['tar', '-czf', $w->root . '/source.tar.gz', '-C', $w->root, 'source']);
        $w->put($w->root . '/router.php', '<?php readfile(__DIR__ . "/source.tar.gz");');
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        $process = proc_open([__DIR__ . '/../v3', 'import-instance', $server->url,
            '--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3',
            '--static-html-root=' . $w->root . '/static'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        // Equivalent to quitting less before the command finishes reporting.
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        assertSame(0, proc_close($process), $errors);
        assertSame('', $errors);
        assertTrue(is_file($target . '/records/posts/pipe-thread.txt'));
        assertTrue(!file_exists($w->root . '/static/current'));
        assertTrue(!is_file($target . '/.git/instance-import/pending.json'));
    }

    public function testNonArchiveResponseCannotMutateDestination(): void
    {
        $w = new ImportTestWorkspace();
        $target = $w->repository('target', true);
        $w->git($target);
        $w->put($w->root . '/router.php', '<?php echo "<html>Login required</html>";');
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url,
            '--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3', '--static-html-root=' . $w->root . '/static']);
        assertSame(1, $code, $output);
        assertSame('', trim($w->command(['git', '-C', $target, 'status', '--porcelain'])[1]));
        assertSame('1', trim($w->command(['git', '-C', $target, 'rev-list', '--count', 'HEAD'])[1]));
        assertTrue(!is_dir($w->root . '/static'));
    }

    public function testSourceErrorDetailIsBoundedAndSafe(): void
    {
        $w = new ImportTestWorkspace();
        $w->put($w->root . '/router.php', <<<'ROUTER'
<?php
http_response_code(409);
header('Content-Type: text/plain; charset=utf-8');
$path = $_SERVER['REQUEST_URI'];
if (str_starts_with($path, '/html/')) { header('Content-Type: text/html'); echo '<html>secret login</html>'; exit; }
if (str_starts_with($path, '/binary/')) { echo "\xff\x00"; exit; }
if (str_starts_with($path, '/empty/')) { exit; }
if (str_starts_with($path, '/large/')) { echo str_repeat('x', 100000) . 'TAIL'; exit; }
if (str_starts_with($path, '/slow/')) { echo 'prefix'; flush(); sleep(2); echo 'late'; exit; }
echo "Backup failed:\nMissing required post header: Created-At\x1b\r\x00\u{202e}";
ROUTER);
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        foreach (['plain', 'html', 'binary', 'empty', 'large', 'slow'] as $kind) {
            $started = microtime(true);
            try {
                (new InstanceArchiveDownloader(timeoutSeconds: 1))->download($server->url . '/' . $kind, $w->root . '/download');
                throw new RuntimeException('Expected download rejection');
            } catch (RuntimeException $error) {
                $message = $error->getMessage();
                assertStringContains('Source archive returned HTTP 409', $message);
                assertStringContains('Check the source repository download and retry.', $message);
                assertTrue(strlen($message) < 1200);
                assertSame(0, preg_match('/[\p{C}]/u', $message));
                if ($kind === 'plain') { assertStringContains('Backup failed: Missing required post header: Created-At', $message); }
                if (in_array($kind, ['html', 'binary', 'empty'], true)) { assertStringNotContains('Source error:', $message); }
                assertStringNotContains('secret login', $message);
                assertStringNotContains('TAIL', $message);
            }
            assertTrue(microtime(true) - $started < 1.8, 'Error read exceeded the configured deadline');
            assertTrue(!is_file($w->root . '/download'));
        }
    }

    public function testSource409DoesNotSuggestResumeOrChangeDestination(): void
    {
        $w = new ImportTestWorkspace();
        $target = $w->repository('target', true);
        $w->git($target);
        $head = $w->command(['git', '-C', $target, 'rev-parse', 'HEAD'])[1];
        $w->put($w->root . '/router.php', '<?php http_response_code(409); header("Content-Type: text/plain"); echo "Backup failed: Missing required post header: Created-At";');
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        [$code, $output] = $w->command([__DIR__ . '/../v3', 'import-instance', $server->url,
            '--repository-root=' . $target, '--database-path=' . $w->root . '/cache/index.sqlite3', '--static-html-root=' . $w->root . '/static']);
        assertSame(1, $code, $output);
        assertStringContains('Source error: Backup failed: Missing required post header: Created-At', $output);
        assertStringNotContains('--resume', $output);
        assertStringNotContains('public repository download is required', $output);
        assertSame($head, $w->command(['git', '-C', $target, 'rev-parse', 'HEAD'])[1]);
        assertSame('', trim($w->command(['git', '-C', $target, 'status', '--porcelain'])[1]));
        assertTrue(!is_file($target . '/.git/instance-import/pending.json'));
        assertTrue(!is_dir($w->root . '/static'));
        assertTrue(!is_file($w->root . '/cache/index.sqlite3'));
    }

    public function testImageDownloadUsesItsOwnPathAndReportsStatus(): void
    {
        $w = new ImportTestWorkspace();
        $w->put($w->root . '/router.php', <<<'ROUTER'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/ok/downloads/images.zip') { header('Content-Type: application/zip'); echo 'PKzip'; exit; }
if ($path === '/off/downloads/images.zip') { http_response_code(403); header('Content-Type: text/plain'); echo "Backup unavailable.\n"; exit; }
http_response_code(404); echo 'not found';
ROUTER);
        $server = new ImportHttpServer($w->root . '/router.php', $w->root . '/http.log');
        $downloader = new InstanceArchiveDownloader(timeoutSeconds: 5);
        assertSame(5, $downloader->download($server->url . '/ok', $w->root . '/ok.zip', InstanceArchiveDownloader::IMAGES_PATH));
        assertSame('PKzip', file_get_contents($w->root . '/ok.zip'));
        foreach (['/off' => 403, '/old' => 404] as $prefix => $status) {
            try {
                $downloader->download($server->url . $prefix, $w->root . '/failed.zip', InstanceArchiveDownloader::IMAGES_PATH);
                throw new RuntimeException('Expected image download rejection');
            } catch (RuntimeException $error) {
                assertSame($status, $error->getCode());
                assertStringContains('Source image download returned HTTP ' . $status, $error->getMessage());
                assertStringContains('Check the source image backup and retry.', $error->getMessage());
            }
            assertTrue(!is_file($w->root . '/failed.zip'));
        }
        $failed = false;
        try { $downloader->download($server->url, $w->root . '/other', '/downloads/read_model.sqlite3'); } catch (RuntimeException) { $failed = true; }
        assertTrue($failed);
    }

    public function testDownloadFailuresAreBoundedAndLeaveNoFile(): void
    {
        $w = new ImportTestWorkspace();
        $router = $w->root . '/router.php';
        $w->put($router, <<<'ROUTER'
<?php
if (str_starts_with($_SERVER['REQUEST_URI'], '/redirect/')) { header('Location: /redirect/downloads/repository.tar.gz'); exit; }
if (str_starts_with($_SERVER['REQUEST_URI'], '/large/')) { echo str_repeat('x', 300); exit; }
if (str_starts_with($_SERVER['REQUEST_URI'], '/slow/')) { sleep(2); echo 'x'; exit; }
http_response_code(404); echo 'not found';
ROUTER);
        $server = new ImportHttpServer($router, $w->root . '/http.log');
        foreach (['/missing', '/redirect', '/large', '/slow'] as $path) {
            $failed = false;
            try {
                (new InstanceArchiveDownloader(maxBytes: 100, timeoutSeconds: 1))->download($server->url . $path, $w->root . '/download');
            } catch (RuntimeException) { $failed = true; }
            assertTrue($failed);
            assertTrue(!is_file($w->root . '/download'));
        }
        foreach (['file:///etc/passwd', 'http://user:password@example.test', 'ftp://example.test'] as $url) {
            $failed = false;
            try { InstanceArchiveDownloader::validateUrl($url); } catch (RuntimeException) { $failed = true; }
            assertTrue($failed);
        }
    }
}
