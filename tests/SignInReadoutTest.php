<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(($message !== '' ? $message . ' ' : '') . 'Expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true) . '.');
        }
    }
}

/** Sign-in check: the server's side of /account/sign-in/ (docs/plans/sign_in_readout/). */
final class SignInReadoutTest
{
    private const APPROVED = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
    private const FINGERPRINT = '0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    private string $repositoryRoot;
    private string $databasePath;

    public function __construct()
    {
        $this->repositoryRoot = __DIR__ . '/fixtures/parity_minimal_v1';
        $this->databasePath = sys_get_temp_dir() . '/forum-rewrite-sign-in-readout-' . bin2hex(random_bytes(6)) . '.sqlite3';
    }

    public function testSignedOutVisitorWithNoHint(): void
    {
        $facts = $this->readout(function (): void {
            TestViewerSession::signedOut();
        });
        assertSame('1', $facts['Readout-Version']);
        assertSame('none', $facts['Hint']);
        assertSame(false, isset($facts['Session-Key']));
        assertSame(true, in_array($facts['Session'], ['none', 'signed out'], true), 'Session was ' . $facts['Session']);
    }

    public function testNoCookieAtAllReportsNoSession(): void
    {
        $facts = $this->readout(function (): void {
            TestViewerSession::reset();
        });
        assertSame('absent', $facts['Session-Cookie']);
        assertSame('none', $facts['Session']);
    }

    public function testSignedInApprovedMember(): void
    {
        $facts = $this->readout(function (): void {
            TestViewerSession::signIn(self::APPROVED, 'firefox/ios/mobile');
        });
        assertSame('present', $facts['Session-Cookie']);
        assertSame('signed in', $facts['Session']);
        assertSame(self::FINGERPRINT, $facts['Session-Key']);
        assertSame('yes', $facts['Session-Approved']);
        assertSame('firefox/ios/mobile', $facts['Session-Device']);
        assertSame('no', $facts['Session-Made-A-Key']);
        assertSame(1, preg_match('/^\d+ \(\d+ approved\)$/', $facts['Session-Username-Keys']));
    }

    public function testUnknownSessionCookieIsNamedAsSuch(): void
    {
        $facts = $this->readout(function (): void {
            TestViewerSession::reset();
            $_COOKIE[\ForumRewrite\Session\ViewerSessionCookie::name(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')] = str_repeat('a', 64);
        });
        assertSame('present', $facts['Session-Cookie']);
        assertSame(1, preg_match('/^not recognised/', $facts['Session']));
    }

    public function testHintNamesItsKeyAndIsNeverASession(): void
    {
        $facts = $this->readout(function (): void {
            TestViewerSession::signedOut();
            $_COOKIE['identity_hint'] = self::APPROVED;
        });
        assertSame(self::APPROVED, $facts['Hint']);
        assertSame(self::FINGERPRINT, $facts['Hint-Key']);
        assertSame('yes', $facts['Hint-Approved']);
        assertSame(false, isset($facts['Session-Key']));
        // A hint gets only what the profile page shows publicly.
        assertSame([], array_values(array_filter(array_keys($facts), static fn (string $key): bool => str_starts_with($key, 'Hint-') && !in_array($key, ['Hint-Key', 'Hint-Approved'], true))));
    }

    public function testHintForNobody(): void
    {
        $facts = $this->readout(function (): void {
            TestViewerSession::signedOut();
            $_COOKIE['identity_hint'] = "no-such-name\r\nInjected: yes";
        });
        assertSame('no profile by that name', $facts['Hint-Key']);
        assertSame(false, isset($facts['Injected']));
    }

    public function testAnswerNeverCarriesTheSessionToken(): void
    {
        TestViewerSession::signIn(self::APPROVED);
        $text = $this->render('GET', '/api/sign_in_readout');
        foreach (TestViewerSession::cookie() as $value) {
            assertSame(false, str_contains($text, (string) $value));
        }
        $this->cleanup();
    }

    public function testOnlyGetIsAllowed(): void
    {
        TestViewerSession::signedOut();
        assertSame("method not allowed\n", $this->render('POST', '/api/sign_in_readout'));
        $this->cleanup();
    }

    public function testPageRendersForASignedOutVisitorAndAccountLinksToIt(): void
    {
        TestViewerSession::signedOut();
        $page = $this->render('GET', '/account/sign-in/');
        assertSame(true, str_contains($page, 'data-sign-in-readout'));
        assertSame(true, str_contains($page, '/assets/sign_in_readout.'));
        // The page carries what its own request saw, before any script could sign in again.
        assertSame(1, preg_match('#data-role="readout-as-found">Readout-Version: 1\n.*Session: none\n#s', $page));
        assertSame(true, str_contains($this->render('GET', '/account/key/'), 'href="/account/sign-in/"'));
        $this->cleanup();
    }

    public function testPageAndAnswerOpenOnAMembersOnlySiteWithoutASession(): void
    {
        $previous = getenv('FORUM_APPROVED_MEMBERS_ONLY');
        putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
        try {
            TestViewerSession::signedOut();
            assertSame(true, str_contains($this->render('GET', '/account/sign-in/'), 'data-sign-in-readout'));
            $text = $this->render('GET', '/api/sign_in_readout');
            assertSame(true, str_contains($text, "Members-Only: yes\n"));
            assertSame(true, str_contains($text, "Pages-Use-Hint: no\n"));
        } finally {
            putenv($previous === false ? 'FORUM_APPROVED_MEMBERS_ONLY' : 'FORUM_APPROVED_MEMBERS_ONLY=' . $previous);
            $this->cleanup();
        }
    }

    /** @return array<string, string> */
    private function readout(callable $arrange): array
    {
        unset($_COOKIE['identity_hint']);
        $arrange();
        $text = $this->render('GET', '/api/sign_in_readout');
        $this->cleanup();
        $facts = [];
        foreach (explode("\n", trim($text)) as $line) {
            [$key, $value] = explode(': ', $line, 2) + [1 => ''];
            $facts[$key] = $value;
        }
        return $facts;
    }

    private function render(string $method, string $path): string
    {
        $application = new Application(dirname(__DIR__), $this->repositoryRoot, $this->databasePath);
        ob_start();
        $application->handle($method, $path);
        return (string) ob_get_clean();
    }

    private function cleanup(): void
    {
        unset($_COOKIE['identity_hint']);
        TestViewerSession::reset();
        @unlink($this->databasePath);
    }
}
