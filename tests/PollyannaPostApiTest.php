<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/SingleRequestHttpTest.php';

use ForumRewrite\Security\ReactionSignature;

/** POST /api/create_pollyanna_post end to end, with the stand-in fixtures of PollyannaMessageTest. */
final class PollyannaPostApiTest
{
    private const ON = ['FORUM_POLLYANNA_MESSAGES_ENABLED' => 'true'];

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/pollyanna/' . $name);
    }

    /** @return array{0:list<string>,1:array<string,mixed>} */
    private static function post(FrontendTestServer $server, array $input, string $method = 'POST'): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => http_build_query($input), 'timeout' => 60]]);
        $body = file_get_contents($server->url . '/api/create_pollyanna_post', false, $context);

        return [$http_response_header, json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function testFlagOffRefuses(): void
    {
        [$server] = SingleRequestHttpTest::server();
        try {
            [$headers, $result] = self::post($server, ['text' => self::fixture('pub.asc')]);
            assertStringContains('400', $headers[0]);
            assertStringContains('off on this site', $result['error']);
        } finally { $server->close(); }
    }

    public function testKeyThenMessageBecomesAVerifiedThread(): void
    {
        [$server, $repo] = SingleRequestHttpTest::server(self::ON);
        try {
            [$headers, $key] = self::post($server, ['text' => self::fixture('pub.asc')]);
            assertStringContains('200', $headers[0]);
            assertSame('key', $key['kind']);
            assertSame('pollytester', $key['username']);
            assertSame(false, $key['existing']);
            [, $again] = self::post($server, ['text' => str_replace("\n", "\r\n", self::fixture('pub.asc'))]);
            assertSame(true, $again['existing']);
            assertSame($key['identity_id'], $again['identity_id']);

            // A browser form sends CRLF line ends.
            [$headers, $post] = self::post($server, ['text' => str_replace("\n", "\r\n", self::fixture('message.txt'))]);
            assertStringContains('200', $headers[0]);
            assertSame('ok', $post['status']);
            assertSame($key['identity_id'], $post['identity_id']);
            assertSame(false, $post['replayed']);

            $record = (string) file_get_contents($repo . '/' . $post['record_path']);
            assertStringContains("Subject: Stand-in title line\n", $record);
            assertStringContains('Author-Identity-ID: ' . $key['identity_id'] . "\n", $record);
            assertStringContains("Pollyanna-Cookie: B55DAB0B0617634B\nPollyanna-Received: 1734651713\nPollyanna-Client: B7F410756C7146CE\n", $record);
            assertSame(1, substr_count($record, 'Pollyanna-Cookie'));
            assertStringContains("- a dash line\n-----not armor\nLast line.", $record);
            assertSame(self::fixture('message.txt'), (string) file_get_contents($repo . '/' . $post['signature_path']));
            assertSame('verified', ReactionSignature::status($repo, $post['record_path'], $record, $key['identity_id']));

            [, $replay] = self::post($server, ['text' => self::fixture('message.txt')]);
            assertSame(true, $replay['replayed']);
            assertSame($post['post_id'], $replay['post_id']);

            $page = (string) file_get_contents($server->url . '/threads/' . $post['thread_id']);
            assertStringContains('Stand-in title line', $page);
            assertStringContains('Last line.', $page);
            assertFalse(str_contains($page, 'B55DAB0B0617634B'));
            assertFalse(str_contains($page, 'BEGIN PGP'));
        } finally { $server->close(); }
    }

    public function testRebuildKeepsThePostUnderItsAuthor(): void
    {
        [$server, $repo, $db] = SingleRequestHttpTest::server(self::ON + ['FORUM_VERIFIED_ATTRIBUTION' => 'true']);
        try {
            [, $key] = self::post($server, ['text' => self::fixture('pub.asc')]);
            [, $post] = self::post($server, ['text' => self::fixture('message.txt')]);
            (new \ForumRewrite\ReadModel\ReadModelBuilder($repo, $db, new \ForumRewrite\Canonical\CanonicalRecordRepository($repo)))->rebuild();
            $pdo = new PDO('sqlite:' . $db);
            $row = $pdo->query('SELECT author_identity_id, attribution_verified, subject FROM posts WHERE post_id = ' . $pdo->quote($post['post_id']))->fetch(PDO::FETCH_ASSOC);
            assertSame($key['identity_id'], $row['author_identity_id']);
            assertSame(1, (int) $row['attribution_verified']);
            assertStringContains('Stand-in title line', (string) file_get_contents($server->url . '/threads/' . $post['thread_id']));
        } finally { $server->close(); }
    }

    public function testChangedMessageIsRefusedWithTheReason(): void
    {
        [$server, $repo] = SingleRequestHttpTest::server(self::ON);
        try {
            self::post($server, ['text' => self::fixture('pub.asc')]);
            [$headers, $error] = self::post($server, ['text' => str_replace('Last line.', 'Last lime.', self::fixture('message.txt'))]);
            assertStringContains('400', $headers[0]);
            assertSame('invalid_pollyanna_text', $error['code']);
            assertStringContains('Signature check failed for key', $error['error']);
            assertSame([], glob($repo . '/records/posts/*/*/thread-*.txt.asc') ?: []);
        } finally { $server->close(); }
    }

    public function testRecordThatDoesNotCarryTheSignedTextIsInvalid(): void
    {
        [$server, $repo] = SingleRequestHttpTest::server(self::ON);
        try {
            [, $key] = self::post($server, ['text' => self::fixture('pub.asc')]);
            [, $post] = self::post($server, ['text' => self::fixture('message.txt')]);
            $record = (string) file_get_contents($repo . '/' . $post['record_path']);
            assertSame('invalid', ReactionSignature::status($repo, $post['record_path'], str_replace('Last line.', 'Words the author never signed.', $record), $key['identity_id']));
            assertSame('invalid', ReactionSignature::status($repo, $post['record_path'], str_replace('Subject: Stand-in', 'Subject: Forged', $record), $key['identity_id']));
        } finally { $server->close(); }
    }

    public function testMessageWithoutItsKeyIsHeldThenPostedWhenTheKeyArrives(): void
    {
        [$server, $repo, $db] = SingleRequestHttpTest::server(self::ON);
        try {
            [$headers, $held] = self::post($server, ['text' => self::fixture('message.txt')]);
            assertStringContains('202', $headers[0]);
            assertSame('held', $held['status']);
            assertSame(16, strlen($held['key_id']));
            assertStringContains($held['key_id'], $held['error']);
            [, $heldAgain] = self::post($server, ['text' => self::fixture('message.txt')]);
            assertSame($held['held_id'], $heldAgain['held_id']);
            assertSame([], glob($repo . '/records/posts/*/*/thread-*.txt.asc') ?: []);

            // Another key does not release it.
            [, $other] = self::post($server, ['text' => self::fixture('other_pub.asc')]);
            assertSame([], $other['released']);

            [, $key] = self::post($server, ['text' => self::fixture('pub.asc')]);
            assertSame(1, count($key['released']));
            assertSame([], $key['release_errors']);
            assertStringContains('Stand-in title line', (string) file_get_contents($server->url . '/threads/' . $key['released'][0]));
            assertSame([], glob(dirname($db) . '/private/held-pollyanna-*/*', GLOB_ONLYDIR) ?: []);
        } finally { $server->close(); }
    }

    /** @return array{0:list<string>,1:string} */
    private static function form(FrontendTestServer $server, string $body): array
    {
        $context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(['board_tags' => 'general', 'subject' => '', 'body' => $body, 'author_identity_id' => '', 'return_to' => '']), 'timeout' => 60]]);
        $page = (string) file_get_contents($server->url . '/compose/thread', false, $context);

        return [$http_response_header, $page];
    }

    public function testNewThreadFormTakesThePasteWithoutJavaScript(): void
    {
        [$server] = SingleRequestHttpTest::server(self::ON);
        try {
            assertStringContains('data-pollyanna-messages="1"', (string) file_get_contents($server->url . '/compose/thread'));

            [$headers, $page] = self::form($server, str_replace("\n", "\r\n", self::fixture('message.txt')));
            assertStringContains('202', $headers[0]);
            assertStringContains('Waiting for public key', $page);

            [$headers, $page] = self::form($server, self::fixture('other_pub.asc'));
            assertStringContains('200', $headers[0]);
            assertStringContains('Key stored: othertester.', $page);

            // The waiting message's key arrives: the reader lands on the new thread.
            [$headers] = self::form($server, self::fixture('pub.asc'));
            assertStringContains('303', $headers[0]);
            $location = '';
            foreach ($headers as $header) {
                if (stripos($header, 'Location: ') === 0) $location = substr($header, 10);
            }
            assertStringContains('/threads/thread-', $location);
            assertStringContains('Stand-in title line', (string) file_get_contents($server->url . $location));

            [$headers] = self::form($server, self::fixture('message.txt'));
            assertStringContains('303', $headers[0]);

            [$headers, $page] = self::form($server, str_replace('Last line.', 'Last lime.', self::fixture('message.txt')));
            assertStringContains('400', $headers[0]);
            assertStringContains('Signature check failed for key', $page);
            assertStringContains('Last lime.', $page, 'the pasted text stays in the form');
        } finally { $server->close(); }
    }

    public function testFlagOffLeavesTheFormAlone(): void
    {
        [$server] = SingleRequestHttpTest::server();
        try {
            assertFalse(str_contains((string) file_get_contents($server->url . '/compose/thread'), 'data-pollyanna-messages'));
        } finally { $server->close(); }
    }

    public function testOtherTextAndExtraFieldsAreRefused(): void
    {
        [$server] = SingleRequestHttpTest::server(self::ON);
        try {
            [$headers, $error] = self::post($server, ['text' => "I saw this:\n" . self::fixture('message.txt')]);
            assertStringContains('400', $headers[0]);
            assertStringContains('not one Pollyanna signed message', $error['error']);
            [$headers] = self::post($server, ['text' => self::fixture('pub.asc'), 'author_identity_id' => 'x']);
            assertStringContains('400', $headers[0]);
            [$headers, $error] = self::post($server, [], 'GET');
            assertStringContains('405', $headers[0]);
        } finally { $server->close(); }
    }
}
