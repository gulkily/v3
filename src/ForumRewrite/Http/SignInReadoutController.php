<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\Session\DeviceFingerprint;
use ForumRewrite\Session\ViewerSessionCookie;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * Sign-in check (/account/sign-in/ and /api/sign_in_readout).
 *
 * Several places answer "who is this browser, and is it approved?": the session, the
 * name hint cookie and the key's profile here, and the stored key, the remembered
 * approval and saved page copies in the browser. The page shows them side by side and
 * marks the ones that disagree. This class gives the server's side, for the caller's own
 * cookies only. It reads; it changes nothing and never sends the session token.
 */
final class SignInReadoutController
{
    /**
     * @param \Closure(string): (array<string, mixed>|null) $profileForIdentityHint the lookup pages use for the hint cookie
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $profileForIdentityHint,
    ) {
    }

    public function page(): string
    {
        return $this->routeServices->renderPageTemplate(
            'sign_in_readout.php',
            // What this very request carried, before any page script could sign in again.
            ['asFound' => $this->text()],
            'Sign-in check',
            'account',
            ['/assets/sign_in_readout.js'],
        );
    }

    public function readout(string $method): void
    {
        if ($method !== 'GET') {
            $this->routeServices->sendText("method not allowed\n", 405, $this->routeServices->noStoreHeaders());
            return;
        }

        $this->routeServices->sendText($this->text(), 200, $this->routeServices->noStoreHeaders());
    }

    private function text(): string
    {
        $lines = [];
        foreach ($this->facts($_COOKIE, $_SERVER) as $key => $value) {
            $lines[] = $key . ': ' . preg_replace('/[\r\n]+/', ' ', $value);
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private function facts(array $cookies, array $server): array
    {
        $sessions = $this->routeServices->viewerSessions();
        $flags = $this->routeServices->featureFlags();
        $https = $sessions->isHttps();
        $membersOnly = $flags->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);
        $requestDevice = DeviceFingerprint::fromUserAgent((string) ($server['HTTP_USER_AGENT'] ?? ''));

        $facts = [
            'Readout-Version' => '1',
            'Server-Time' => gmdate('Y-m-d\TH:i:s\Z'),
            'Scheme' => $https ? 'https' : 'http',
            'Host' => (string) ($server['HTTP_HOST'] ?? ''),
            'Members-Only' => $membersOnly ? 'yes' : 'no',
            'Request-Device' => $requestDevice === '' ? 'unknown' : $requestDevice,
        ];

        // The other scheme's cookie is never read for sign-in; seeing it explains "signed in over there, not here".
        $otherSchemeCookie = isset($cookies[ViewerSessionCookie::name(!$https)]);
        if (!$sessions->hasCookie()) {
            $facts['Session-Cookie'] = $otherSchemeCookie
                ? 'absent for ' . ($https ? 'https' : 'http') . '; one for ' . ($https ? 'http' : 'https') . ' was sent'
                : 'absent';
            $facts['Session'] = 'none';
        } else {
            $facts['Session-Cookie'] = 'present';
            $session = $sessions->current();
            if ($session === null) {
                $facts['Session'] = 'not recognised (expired, or the session store was reset)';
            } else {
                $facts['Session'] = $session->isSignedIn() ? 'signed in' : 'signed out';
                $facts['Session-Expires'] = gmdate('Y-m-d', $session->expiresAt);
                $facts['Session-Device'] = $session->deviceFingerprint === '' ? 'not recorded' : $session->deviceFingerprint;
                $facts['Session-Made-A-Key'] = $session->keyBootstrappedAt === 0 ? 'no' : gmdate('Y-m-d', $session->keyBootstrappedAt);
                if ($session->isSignedIn()) {
                    $facts += $this->profileFacts('Session', $session->identityId);
                } elseif ($session->lobbyIdentityId !== '') {
                    $facts['Signed-Out-Of'] = self::fingerprint($session->lobbyIdentityId);
                }
            }
        }

        $hint = strtolower(trim((string) ($cookies['identity_hint'] ?? '')));
        if ($hint === '') {
            $facts['Hint'] = 'none';
        } else {
            // The hint is unproven. Only what the named profile's public page already shows is given.
            $facts['Hint'] = substr($hint, 0, 120);
            $profile = ($this->profileForIdentityHint)($hint);
            $facts['Hint-Key'] = $profile === null ? 'no profile by that name' : self::fingerprint((string) ($profile['identity_id'] ?? ''));
            if ($profile !== null) {
                $facts['Hint-Approved'] = ((int) ($profile['is_approved'] ?? 0)) === 1 ? 'yes' : 'no';
            }
        }
        // Members-only sites describe the viewer from the session (or the Lobby), never from the hint.
        $facts['Pages-Use-Hint'] = $membersOnly ? 'no' : 'when no session answers';

        $facts['Key-Bootstrap'] = !$flags->isEnabled(FeatureFlagRegistry::SESSION_KEY_BOOTSTRAP_ENABLED) ? 'off'
            : (!$https && !$flags->isEnabled(FeatureFlagRegistry::SESSION_KEY_BOOTSTRAP_HTTP_ENABLED) ? 'on, https only' : 'on');

        return $facts;
    }

    /** @return array<string, string> */
    private function profileFacts(string $prefix, string $identityId): array
    {
        $facts = [$prefix . '-Key' => self::fingerprint($identityId)];
        $profile = ProfileRepository::byIdentityId($this->routeServices->pdo(), $identityId);
        if ($profile === null) {
            $facts[$prefix . '-Profile'] = 'missing (the key is not in the read model)';
            return $facts;
        }
        $facts[$prefix . '-Username'] = (string) ($profile['username'] ?? '');
        $facts[$prefix . '-Approved'] = ((int) ($profile['is_approved'] ?? 0)) === 1 ? 'yes' : 'no';
        if (trim((string) ($profile['retired_at'] ?? '')) !== '') {
            $facts[$prefix . '-Retired'] = 'yes';
        }
        // Approval is per key, so the count says whether "pending" means "this key" or "this person".
        $token = (string) ($profile['username_token'] ?? '');
        if ($token !== '') {
            $stmt = $this->routeServices->pdo()->prepare(
                'SELECT COUNT(*) AS total, COALESCE(SUM(is_approved), 0) AS approved FROM profiles WHERE username_token = :token'
            );
            $stmt->execute(['token' => $token]);
            $row = $stmt->fetch();
            if ($row !== false) {
                $facts[$prefix . '-Username-Keys'] = (int) $row['total'] . ' (' . (int) $row['approved'] . ' approved)';
            }
        }
        return $facts;
    }

    private static function fingerprint(string $identityId): string
    {
        return strtolower((string) preg_replace('/^openpgp:/i', '', $identityId));
    }
}
