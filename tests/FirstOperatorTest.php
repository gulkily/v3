<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/SeedOnlyCopy.php';
require_once __DIR__ . '/Support/ImportHttpServer.php';

use ForumRewrite\Security\ApprovalPolicy;
use ForumRewrite\Support\FirstOperator;
use ForumRewrite\Support\FirstOperatorTaken;

final class FirstOperatorTest
{
    private const DEMO = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testOpenUntilAnySeedBesidesTheDemoKey(): void
    {
        $copy = new SeedOnlyCopy();
        $first = FirstOperator::forProject($copy->projectRoot, $copy->repositoryRoot);
        assertTrue(is_file($copy->repositoryRoot . '/records/approval-seeds/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954.txt'), 'The seed carries the demo operator.');
        assertTrue($first->isOpen(), 'The demo key alone leaves the copy open.');
        assertSame([], $first->operators());

        // Local trust (pulled messages) writes a seed the same way: it closes the copy too.
        $someone = 'openpgp:' . str_repeat('ab', 20);
        file_put_contents($copy->repositoryRoot . '/records/approval-seeds/openpgp-' . str_repeat('ab', 20) . '.txt',
            "Approved-Identity-ID: {$someone}\nSeed-Reason: Trusted for pulled messages because https://zenmemes.com approves it\n\nSeed this identity as approved.\n");
        assertTrue(!$first->isOpen(), 'Any other seed closes it.');
        assertSame([$someone], $first->operators());

        unlink($copy->repositoryRoot . '/records/approval-seeds/openpgp-' . str_repeat('ab', 20) . '.txt');
        file_put_contents($copy->repositoryRoot . '/records/approval-seeds/garbled.txt', "not a seed\n");
        assertTrue(!$first->isOpen(), 'An unreadable seed counts as an operator.');
    }

    public function testClaimSeedsOnceAndHoldsTheLockWhileWriting(): void
    {
        $copy = new SeedOnlyCopy();
        $identityId = $copy->linkNewKey('first-person');
        $first = FirstOperator::forProject($copy->projectRoot, $copy->repositoryRoot);
        $lockHeld = null;
        $first->claim($identityId, function (string $id, string $reason) use ($copy, &$lockHeld): void {
            $probe = fopen($copy->repositoryRoot . '/.git/first-operator.lock', 'c');
            $lockHeld = !flock($probe, LOCK_EX | LOCK_NB);
            fclose($probe);
            (new \ForumRewrite\Write\LocalWriteService($copy->repositoryRoot, $copy->databasePath, $copy->artifactRoot,
                new \ForumRewrite\Canonical\CanonicalRecordRepository($copy->repositoryRoot)))->seedApprovedIdentity($id, $reason);
        });
        assertTrue($lockHeld === true, 'A second claim waits while the first writes.');
        assertTrue(ApprovalPolicy::isOperator($copy->repositoryRoot, $identityId));
        assertSame([$identityId], $first->operators());

        $second = $copy->linkNewKey('second-person');
        $taken = false;
        try {
            $first->claim($second, static function (): void { throw new RuntimeException('must not seed'); });
        } catch (FirstOperatorTaken) {
            $taken = true;
        }
        assertTrue($taken, 'A second claim is refused.');
        assertTrue(!ApprovalPolicy::isOperator($copy->repositoryRoot, $second));
    }

    public function testLocalServerActionIsGuardedAndRefusesASecondClaim(): void
    {
        $copy = new SeedOnlyCopy();
        $first = $copy->linkNewKey('first-person');
        $second = $copy->linkNewKey('second-person');
        $environment = $this->environment($copy);
        $server = new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), dirname($copy->repositoryRoot) . '/dev.log', $environment);
        // The token is made when the page is first opened, and the page carries it.
        assertTrue(preg_match('/name="token" value="([a-f0-9]{64})"/', $this->request($server->url, '/local/')[1], $match) === 1, 'The local page carries its token.');
        $token = $match[1];
        $json = ['X-Requested-With: ForumImport'];
        $welcome = $this->request($server->url, '/')[1];
        assertTrue(str_contains($welcome, 'data-getting-started') && str_contains($welcome, 'data-first-operator data-token="' . $token . '"'), 'The open step carries the token.');
        assertTrue(strpos($welcome, 'Become the operator') < strpos($welcome, 'Start a thread'), 'It is the first step.');
        assertTrue(str_contains($welcome, '<noscript>Or run <code>./v3 approval seed openpgp:&lt;fingerprint&gt;</code></noscript>'), 'Without script it names the command.');
        assertTrue(preg_match('~/assets/first_operator\.[a-f0-9]+\.js~', $welcome) === 1, 'The page loads the step script.');
        $claim = fn (string $id, array $headers = [], ?string $t = null): array
            => $this->request($server->url, '/local/', ['action' => 'become_operator', 'token' => $t ?? $token, 'identity_id' => $id], array_merge($json, $headers));

        assertSame(403, $claim($first, [], str_repeat('0', 64))[0], 'A wrong token is refused.');
        foreach ([['Origin: https://evil.example'], ['Sec-Fetch-Site: cross-site']] as $extra) {
            assertSame(403, $claim($first, $extra)[0], 'Refused with ' . $extra[0]);
        }
        // A proxied request is not local at all: the local routes don't exist for it.
        assertTrue(!in_array($claim($first, ['X-Forwarded-For: 127.0.0.1'])[0], [200, 409], true), 'A proxied request is refused.');
        assertSame(400, $claim('nobody')[0], 'A malformed key id is refused.');
        assertSame(409, $claim('openpgp:' . str_repeat('cd', 20))[0], 'A key this copy does not know is refused.');
        assertTrue(!ApprovalPolicy::isOperator($copy->repositoryRoot, $first), 'Nothing was seeded by refused requests.');

        [$code, $body] = $claim($first);
        assertSame(200, $code, $body);
        $payload = json_decode($body, true);
        assertSame('ok', $payload['status']);
        assertSame('/approvals/root/' . str_replace(':', '-', $first) . '/', $payload['root_url']);
        assertTrue(ApprovalPolicy::isOperator($copy->repositoryRoot, $first));
        $profile = \ForumRewrite\ReadModel\ProfileRepository::byIdentityId($copy->readModel(), $first);
        assertSame(1, (int) ($profile['is_approved'] ?? 0), 'The key reads as approved at once, without a rebuild.');
        assertSame(200, $this->request($server->url, $payload['root_url'])[0], 'The root approval page exists for the new operator.');

        $after = $this->request($server->url, '/')[1];
        assertTrue(str_contains($after, 'data-getting-started'), 'The copy is still fresh after the click.');
        assertTrue(!str_contains($after, 'data-first-operator data-token') && !str_contains($after, 'Become the operator'), 'The open step is gone.');
        assertTrue(str_contains($after, '<li data-first-operator-done="' . substr($first, 8) . '" hidden><a href="' . $payload['root_url'] . '">You are the operator</a></li>'), 'The operator\'s browser can be shown it is the operator.');

        [$takenCode, $takenBody] = $claim($second);
        assertSame(409, $takenCode, $takenBody);
        assertSame('taken', json_decode($takenBody, true)['status']);
        assertTrue(!ApprovalPolicy::isOperator($copy->repositoryRoot, $second));

        // A normal (deployed-style) server has no such action: /local/ is not routed there.
        $normal = new ImportHttpServer(realpath(__DIR__ . '/../public/router.php'), dirname($copy->repositoryRoot) . '/normal.log', array_merge($environment, ['V3_DEV_LOG' => '0']));
        $this->request($normal->url, '/local/', ['action' => 'become_operator', 'token' => $token, 'identity_id' => $second], $json);
        assertTrue(!ApprovalPolicy::isOperator($copy->repositoryRoot, $second), 'A normal server never seeds.');
    }

    /** @return array<string, string> */
    private function environment(SeedOnlyCopy $copy): array
    {
        $base = dirname($copy->repositoryRoot);
        file_put_contents($base . '/secrets.php', '<?php return [];');
        return ['V3_DEV_LOG' => '1', 'FORUM_REPOSITORY_ROOT' => $copy->repositoryRoot,
            'FORUM_DATABASE_PATH' => $copy->databasePath, 'FORUM_STATIC_HTML_ROOT' => $base . '/static',
            'FORUM_PUBLIC_ARTIFACT_ROOT' => $copy->artifactRoot, 'FORUM_TASK_QUEUE_DATABASE_PATH' => $base . '/private/tasks.sqlite3',
            'FORUM_SECRETS_PATH' => $base . '/secrets.php', 'FORUM_APPROVED_MEMBERS_ONLY' => 'false',
            'FAST_SCORING_ENABLED' => 'false'];
    }

    /** @return array{int, string} */
    private function request(string $url, string $path, ?array $data = null, array $headers = []): array
    {
        $options = ['method' => $data === null ? 'GET' : 'POST', 'ignore_errors' => true, 'timeout' => 60,
            'header' => implode("\r\n", array_merge($headers, $data === null ? [] : ['Content-Type: application/x-www-form-urlencoded']))];
        if ($data !== null) $options['content'] = http_build_query($data);
        $body = (string) file_get_contents($url . $path, false, stream_context_create(['http' => $options]));
        $statusLines = array_values(array_filter($http_response_header, static fn (string $line): bool => str_starts_with($line, 'HTTP/')));
        preg_match('/ ([0-9]{3})(?: |$)/', (string) end($statusLines), $match);
        return [(int) $match[1], $body];
    }
}
