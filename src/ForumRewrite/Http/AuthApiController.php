<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\Security\OpenPgpSignatureVerifier;
use ForumRewrite\Session\DeviceFingerprint;

/**
 * Twentieth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md):
 * /api/auth_challenge, /api/authenticate_identity, /api/auth_status - the
 * challenge/signature session-auth trio. fetchProfileByIdentityId() turned
 * out to be a one-line wrapper around ProfileRepository::byIdentityId(pdo()),
 * so it's called directly here instead of via a closure; only
 * authenticatedViewerProfile() (8 other call sites) stayed a bound closure.
 */
final class AuthApiController
{
    /**
     * @param \Closure(): (array<string, mixed>|null) $authenticatedViewerProfile
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $authenticatedViewerProfile,
        private readonly ?\Closure $recordHistoryActivity = null,
    ) {
    }

    public function authChallenge(string $method): void
    {
        if ($method !== 'GET') {
            $this->routeServices->sendText("method not allowed\n", 405);
            return;
        }

        // Challenges are single-use and need no session, so signing in never depends on a
        // cookie the browser may have refused.
        $challenge = $this->routeServices->viewerSessions()->createChallenge();
        $this->routeServices->sendText("challenge={$challenge}\n", 200, $this->routeServices->noStoreHeaders());
    }

    /**
     * @param array<string, mixed> $query
     */
    public function authenticateIdentity(string $method, array $query): void
    {
        if ($method !== 'POST') {
            $this->routeServices->sendText("method not allowed\n", 405);
            return;
        }

        $input = $this->routeServices->requestData($query);
        $challenge = trim((string) ($input['challenge'] ?? ''));
        $signature = trim((string) ($input['detached_signature'] ?? ''));
        $identityId = strtolower(trim((string) ($input['identity_id'] ?? '')));
        $sessions = $this->routeServices->viewerSessions();

        if (!$sessions->challengeIsOpen($challenge)) {
            $this->routeServices->sendText("error=Authentication challenge is missing or expired.\n", 400, $this->routeServices->noStoreHeaders());
            return;
        }

        $profile = ProfileRepository::byIdentityId($this->routeServices->pdo(), $identityId);
        if ($profile === null) {
            $this->routeServices->sendText("error=Identity not found.\n", 400, $this->routeServices->noStoreHeaders());
            return;
        }

        $fingerprint = strtoupper(trim((string) ($profile['signer_fingerprint'] ?? '')));
        $verification = (new OpenPgpSignatureVerifier())->verifyDetached(
            (string) ($profile['public_key'] ?? ''),
            $challenge,
            $signature,
            $fingerprint,
        );
        if (!$verification['ok']) {
            $this->routeServices->sendText("error=Identity signature verification failed.\n", 403, $this->routeServices->noStoreHeaders());
            return;
        }

        // Used up only by a verified signature, so a failed attempt can retry with the same challenge.
        if (!$sessions->consumeChallenge($challenge)) {
            $this->routeServices->sendText("error=Authentication challenge is missing or expired.\n", 400, $this->routeServices->noStoreHeaders());
            return;
        }
        try {
            // A retired key cannot start a session.
            // The browser that just signed is the one the session describes; see DeviceFingerprint.
            $device = DeviceFingerprint::fromUserAgent((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            $this->routeServices->withActiveIdentity($identityId, function () use ($sessions, $identityId, $device): void {
                $sessions->signIn($identityId, $device);
            });
        } catch (\RuntimeException $error) {
            $this->routeServices->sendText("error=" . $error->getMessage() . "\n", 403, $this->routeServices->noStoreHeaders());
            return;
        }
        if ($this->recordHistoryActivity) ($this->recordHistoryActivity)($profile);
        $approved = ((int) ($profile['is_approved'] ?? 0)) === 1 ? '1' : '0';
        $operator = $this->isOperator($profile) ? '1' : '0';
        // Tells the browser its session now describes it, so it stops re-signing for that reason.
        $deviceLine = $device !== '' ? "device=recorded\n" : '';
        $this->routeServices->sendText("status=ok\nidentity_id={$identityId}\napproved={$approved}\noperator={$operator}\n{$deviceLine}", 200, $this->routeServices->noStoreHeaders());
    }

    public function authenticationStatus(string $method): void
    {
        if ($method !== 'GET') {
            $this->routeServices->sendText("method not allowed\n", 405, $this->routeServices->noStoreHeaders());
            return;
        }

        $viewerProfile = ($this->authenticatedViewerProfile)();
        $isApproved = $viewerProfile !== null && ((int) ($viewerProfile['is_approved'] ?? 0)) === 1;
        $operatorLine = $isApproved ? 'operator=' . ($this->isOperator($viewerProfile) ? '1' : '0') . "\n" : '';
        $this->routeServices->sendText(
            $isApproved ? "status=authenticated\n{$operatorLine}" : "status=unauthenticated\n",
            $isApproved ? 200 : 401,
            $this->routeServices->noStoreHeaders(),
        );
    }

    /**
     * Whether this approved profile may act on other people's posts (Format, Retract).
     * Browsers remember it so shared high-traffic pages can show those controls
     * before paint (shared_post_controls); the write routes still check it themselves.
     *
     * @param array<string, mixed>|null $profile
     */
    private function isOperator(?array $profile): bool
    {
        if ($profile === null || ((int) ($profile['is_approved'] ?? 0)) !== 1) {
            return false;
        }
        $identityId = (string) ($profile['identity_id'] ?? '');
        return $identityId !== ''
            && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->routeServices->repositoryRoot(), $identityId);
    }
}
