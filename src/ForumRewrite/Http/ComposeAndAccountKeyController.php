<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Security\OpenPgpKeyInspector;
use ForumRewrite\Support\ThreadTitle;
use ForumRewrite\Write\ComposeAttemptRetired;
use RuntimeException;

/**
 * Fourteenth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md
 * and docs/plans/codebase_cleanup_audit_findings_v1.md): the "write flows"
 * slice - /compose/thread, /compose/reply, and /account/key, GET and POST
 * together. Earlier passes checked the GET side of these three routes
 * alongside /lobby//invites/ and left them on Application because they were
 * one-line wrappers around a render*Page() method shared with their own POST
 * handler - extracting only the GET half wasn't worth it. Pulling GET and
 * POST out together, once the POST side's own shared dependencies
 * (writer(), requestData(), the timing helpers) had a home on RouteServices,
 * closes that gap in one slice instead of two.
 *
 * fetchPost() and resolveViewerProfileFromIdentityHint() stay on Application
 * (12 and 16 call sites respectively at extraction time, spanning well
 * beyond this route group) and are passed in as bound closures.
 *
 * linkIdentityApi() (added later, alongside the /api/apply_thread_tag and
 * /api/set_feature_flag slices - see
 * docs/plans/codebase_cleanup_audit_plan_v1.md) is /api/link_identity, the
 * plain-text API twin of submitAccountKey()'s writer()->linkIdentity()
 * call - same write operation, different response shape, so it landed on
 * this controller rather than a new one. Needed no new closures at all.
 */
final class ComposeAndAccountKeyController
{
    /**
     * @param \Closure(string, bool=): (array<string, mixed>|null) $fetchPost
     * @param \Closure(): (array<string, mixed>|null) $resolveViewerProfileFromIdentityHint
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $fetchPost,
        private readonly \Closure $resolveViewerProfileFromIdentityHint,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    public function composeThread(array $query): string
    {
        return $this->renderComposeThreadPage(
            (string) ($query['board_tags'] ?? 'general'),
            (string) ($query['subject'] ?? ''),
            \ForumRewrite\Support\ReadableUrlHosts::decode((string) ($query['body'] ?? '')),
            null,
            null,
            (string) ($query['event_date'] ?? ''),
            (string) ($query['event_location'] ?? ''),
            (string) ($query['event_link'] ?? ''),
            (string) ($query['event_time'] ?? ''),
            (string) ($query['event_end_date'] ?? ''),
            (string) ($query['event_end_time'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $query
     */
    public function composeReply(array $query): string
    {
        return $this->renderComposeReplyPage(
            (string) ($query['thread_id'] ?? ''),
            (string) ($query['parent_id'] ?? '')
        );
    }

    public function accountKey(): string
    {
        return $this->renderAccountKeyPage();
    }

    /** /account/key/share?to=<loopback origin>: hands this browser's key to a local copy, after a click. */
    public function accountKeyShare(array $query): string
    {
        $to = is_string($query['to'] ?? null) ? $query['to'] : '';
        $target = preg_match('#^http://(127\.0\.0\.1|localhost|\[::1\]):[0-9]{1,5}$#D', $to) === 1 ? $to : '';
        return $this->routeServices->renderPageTemplate('account_key_share.php', ['target' => $target],
            'Use this key on your computer', 'account', $this->identityScripts(['/assets/key_handoff.js']), false);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function submitComposeThread(array $query): void
    {
        $this->submitComposeThreadForAuthoringMode($query, false);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function submitComposeQuote(array $query): void
    {
        $this->submitComposeThreadForAuthoringMode($query, true);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function submitComposeThreadForAuthoringMode(array $query, bool $isQdbQuote): void
    {
        $totalStartedAt = hrtime(true);
        $timings = [];
        $phaseStartedAt = hrtime(true);
        $input = $this->routeServices->requestData($query);
        $timings['request_data'] = $this->routeServices->elapsedMilliseconds($phaseStartedAt);
        if (!$isQdbQuote && (string) ($input['event_when_fill'] ?? '') !== '') {
            $this->routeServices->sendHtml($this->renderEventWhenFill($input), 200);
            return;
        }
        try {
            if (!$isQdbQuote && $this->submitPollyannaPaste($input)) {
                return;
            }
            $result = $isQdbQuote
                ? $this->routeServices->writer()->createQuote($input)
                : $this->routeServices->writer()->createThread($input);
            $result = $this->routeServices->mergeResultTimings($result, $timings, $totalStartedAt);
            $this->queueComposeDraftClear($this->composeDraftStorageKey('thread'));
            $returnTo = $this->resolveComposeThreadReturnTo((string) ($input['return_to'] ?? ''), (string) $result['thread_id']);
            $location = $returnTo
                . (str_contains($returnTo, '?') ? '&' : '?') . 'created_post_id=' . rawurlencode($result['post_id']);
            $this->routeServices->sendRedirect(
                $location,
                'Created thread ' . $result['thread_id'] . '. Commit ' . $result['commit_sha'] . '.',
                303,
                $this->routeServices->serverTimingHeaders($result)
            );
        } catch (RuntimeException $exception) {
            $this->routeServices->sendHtml(
                $isQdbQuote
                    ? $this->renderComposeQuotePage((string) ($input['body'] ?? ''), $exception->getMessage())
                    : $this->renderComposeThreadPage(
                        (string) ($input['board_tags'] ?? 'general'),
                        (string) ($input['subject'] ?? ''),
                        (string) ($input['body'] ?? ''),
                        null,
                        $exception->getMessage(),
                        (string) ($input['event_date'] ?? ''),
                        (string) ($input['event_location'] ?? ''),
                        (string) ($input['event_link'] ?? ''),
                        (string) ($input['event_time'] ?? ''),
                        (string) ($input['event_end_date'] ?? ''),
                        (string) ($input['event_end_time'] ?? ''),
                        $exception instanceof ComposeAttemptRetired ? $exception->attempt : null,
                        $this->eventWhenState($input)
                    ),
                400,
                $this->routeServices->serverTimingHeaders(['timings' => $this->routeServices->timingsWithTotal($timings, $totalStartedAt)])
            );
        }
    }

    /**
     * A New thread body that is one Pollyanna signed message or one public key block
     * (docs/concepts/pollyanna_message.md). The message's own signature names its author, so the
     * form's other fields are not used. Returns false for any other body, or with the flag off.
     *
     * @param array<string, mixed> $input
     */
    private function submitPollyannaPaste(array $input): bool
    {
        $body = (string) ($input['body'] ?? '');
        if (!$this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::POLLYANNA_MESSAGES_ENABLED)
            || (!\ForumRewrite\Canonical\PollyannaMessage::looksLikeMessage($body) && !\ForumRewrite\Canonical\PollyannaMessage::looksLikePublicKey($body))) {
            return false;
        }
        $result = $this->routeServices->writer()->acceptPollyannaText($body);
        $this->queueComposeDraftClear($this->composeDraftStorageKey('thread'));
        if ($result['kind'] === 'message' && $result['status'] === 'ok') {
            if (($result['fastmod_new_post'] ?? false) === true) {
                try {
                    $this->routeServices->enqueueFastScoreForPublishedPost((string) $result['post_id'], true);
                } catch (\Throwable) {
                    // Scoring is best effort; the post is published.
                }
            }
            $this->routeServices->sendRedirect('/threads/' . rawurlencode((string) $result['thread_id']) . '?created_post_id=' . rawurlencode((string) $result['post_id']),
                'Created thread ' . $result['thread_id'] . '.', 303);
            return true;
        }
        if ($result['kind'] === 'key' && count($result['released']) === 1) {
            $this->routeServices->sendRedirect('/threads/' . rawurlencode((string) $result['released'][0]), 'Created thread ' . $result['released'][0] . '.', 303);
            return true;
        }
        $notice = $result['kind'] === 'key'
            ? 'Key stored: ' . $result['username'] . '.' . ($result['released'] !== [] ? ' ' . count($result['released']) . ' messages posted.' : '')
            : 'Waiting for public key ' . $result['key_id'] . '.';
        $error = $result['kind'] === 'key' && $result['release_errors'] !== []
            ? implode(' ', array_map(static fn (array $failed): string => (string) $failed['error'], $result['release_errors']))
            : null;
        $this->routeServices->sendHtml($this->renderComposeThreadPage('general', '', '', $notice, $error), $result['status'] === 'held' ? 202 : 200);

        return true;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function submitComposeReply(array $query): void
    {
        $totalStartedAt = hrtime(true);
        $timings = [];
        $phaseStartedAt = hrtime(true);
        $input = $this->routeServices->requestData($query);
        $timings['request_data'] = $this->routeServices->elapsedMilliseconds($phaseStartedAt);
        $threadId = (string) ($input['thread_id'] ?? '');
        $parentId = (string) ($input['parent_id'] ?? '');
        // The pledge field on a campaign's reply form: without JavaScript the amount arrives beside the body.
        if ((string) ($input['pledge_amount'] ?? '') !== ''
            && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PLEDGES_ENABLED)) {
            $input['body'] = \ForumRewrite\Support\PledgeDirective::withAmount((string) ($input['body'] ?? ''), (string) $input['pledge_amount']);
        }

        try {
            $result = $this->routeServices->writer()->createReply($input);
            $result = $this->routeServices->mergeResultTimings($result, $timings, $totalStartedAt);
            $this->queueComposeDraftClear($this->composeDraftStorageKey('reply', $threadId, $parentId));
            $returnTo = $this->resolveComposeReplyReturnTo((string) ($input['return_to'] ?? ''), $result['thread_id']);
            $location = $returnTo
                . (str_contains($returnTo, '?') ? '&' : '?') . 'created_post_id=' . rawurlencode($result['post_id'])
                . '#post-' . rawurlencode($result['post_id']);
            $this->routeServices->sendRedirect(
                $location,
                'Created reply ' . $result['post_id'] . '. Commit ' . $result['commit_sha'] . '.',
                303,
                $this->routeServices->serverTimingHeaders($result)
            );
        } catch (RuntimeException $exception) {
            $this->routeServices->sendHtml(
                $this->renderComposeReplyPage(
                    $threadId,
                    $parentId,
                    null,
                    $exception->getMessage(),
                    (string) ($input['board_tags'] ?? 'general'),
                    (string) ($input['body'] ?? ''),
                    $exception instanceof ComposeAttemptRetired ? $exception->attempt : null
                ),
                400,
                $this->routeServices->serverTimingHeaders(['timings' => $this->routeServices->timingsWithTotal($timings, $totalStartedAt)])
            );
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function submitAccountKey(array $query): void
    {
        $totalStartedAt = hrtime(true);
        $timings = [];
        $phaseStartedAt = hrtime(true);
        $input = $this->routeServices->requestData($query);
        $timings['request_data'] = $this->routeServices->elapsedMilliseconds($phaseStartedAt);
        try {
            $result = $this->routeServices->writer()->linkIdentity($input);
            $result = $this->routeServices->mergeResultTimings($result, $timings, $totalStartedAt);
            $location = '/profiles/' . $result['profile_slug'];
            $this->routeServices->sendRedirect(
                $location,
                'Linked identity ' . $result['identity_id'] . ' as ' . $result['username'] . '. Commit ' . $result['commit_sha'] . '.',
                303,
                $this->routeServices->serverTimingHeaders($result)
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Identity already exists for this fingerprint.') {
                try {
                    $key = (new OpenPgpKeyInspector())->inspect((string) ($input['public_key'] ?? ''));
                    $this->routeServices->sendRedirect(
                        '/profiles/openpgp-' . strtolower($key['fingerprint']),
                        'This identity is already linked. Showing its existing profile.',
                    );
                    return;
                } catch (RuntimeException) {
                    // Keep the normal form error when the submitted key cannot be inspected.
                }
            }
            $this->routeServices->sendHtml(
                $this->renderAccountKeyPage(null, $exception->getMessage()),
                400,
                $this->routeServices->serverTimingHeaders(['timings' => $this->routeServices->timingsWithTotal($timings, $totalStartedAt)])
            );
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function linkIdentityApi(string $method, array $query): void
    {
        $totalStartedAt = hrtime(true);
        $timings = [];
        if ($method !== 'POST') {
            $this->routeServices->sendText("method not allowed\n", 405);
            return;
        }

        $phaseStartedAt = hrtime(true);
        $input = $this->routeServices->requestData($query);
        $timings['request_data'] = $this->routeServices->elapsedMilliseconds($phaseStartedAt);
        try {
            $result = $this->routeServices->writer()->linkIdentity($input);
            $result = $this->routeServices->mergeResultTimings($result, $timings, $totalStartedAt);
            $this->routeServices->sendText(
                "status=ok\nidentity_id={$result['identity_id']}\nprofile_slug={$result['profile_slug']}\nusername={$result['username']}\nbootstrap_post_id={$result['bootstrap_post_id']}\nbootstrap_thread_id={$result['bootstrap_thread_id']}\ncommit_sha={$result['commit_sha']}\n",
                200,
                $this->routeServices->serverTimingHeaders($result)
            );
        } catch (RuntimeException $exception) {
            $this->routeServices->sendText(
                "error=" . $exception->getMessage() . "\n",
                400,
                $this->routeServices->serverTimingHeaders(['timings' => $this->routeServices->timingsWithTotal($timings, $totalStartedAt)])
            );
        }
    }

    private function renderComposeThreadPage(
        string $boardTags = 'general',
        string $subject = '',
        string $body = '',
        ?string $notice = null,
        ?string $error = null,
        string $eventDate = '',
        string $eventLocation = '',
        string $eventLink = '',
        string $eventTime = '',
        string $eventEndDate = '',
        string $eventEndTime = '',
        ?string $retiredComposeAttempt = null,
        array $eventWhenState = []
    ): string {
        return $this->routeServices->renderPageTemplate('compose_thread.php', $eventWhenState + [
            'boardTags' => $boardTags !== '' ? $boardTags : 'general',
            'subject' => $subject,
            'body' => $body,
            'notice' => $notice,
            'error' => $error,
            'eventDate' => $eventDate,
            'eventLocation' => $eventLocation,
            'eventLink' => $eventLink,
            'eventTime' => $eventTime,
            'eventEndDate' => $eventEndDate,
            'eventEndTime' => $eventEndTime,
            'retiredComposeAttempt' => $retiredComposeAttempt,
        ], 'New Post', 'compose', $this->identityScripts(['/assets/outbox_store.js', '/assets/outbox_storage.js', '/assets/outbox_compose.js',
            ...($this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::INSTAGRAM_CLIP_ENABLED) ? ['/assets/instagram_clip.js'] : [])]));
    }

    /**
     * Fill without JavaScript: the composer comes back with the Event fields read from
     * the When phrase and the rest of the draft as typed. Nothing is posted. Today is
     * the UTC date here, since the server cannot know the poster's clock.
     *
     * @param array<string, mixed> $input
     */
    private function renderEventWhenFill(array $input): string
    {
        $today = gmdate('Y-m-d');
        $state = $this->eventWhenState($input);
        $result = EventPhraseFillFactory::forRequest($this->routeServices)->fill(
            (string) ($input['event_when'] ?? ''),
            $today,
            [
                'event_date' => (string) ($input['event_date'] ?? ''),
                'event_end_date' => (string) ($input['event_end_date'] ?? ''),
                'event_time' => (string) ($input['event_time'] ?? ''),
                'event_end_time' => (string) ($input['event_end_time'] ?? ''),
            ],
            $state['composerEventDateFixed']
        );
        $status = $result['status'];
        if ($result['filled']) {
            $status = trim($status . ' Read with today as ' . $today . ' (UTC).');
        }
        $state['eventWhenStatus'] = $status;

        return $this->renderComposeThreadPage(
            (string) ($input['board_tags'] ?? 'general'),
            (string) ($input['subject'] ?? ''),
            (string) ($input['body'] ?? ''),
            null,
            null,
            $result['fields']['event_date'],
            (string) ($input['event_location'] ?? ''),
            (string) ($input['event_link'] ?? ''),
            $result['fields']['event_time'],
            $result['fields']['event_end_date'],
            $result['fields']['event_end_time'],
            null,
            $state
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array{eventWhen:string, eventWhenStatus:string, composerEventDateFixed:bool}
     */
    private function eventWhenState(array $input): array
    {
        return [
            'eventWhen' => (string) ($input['event_when'] ?? ''),
            'eventWhenStatus' => '',
            'composerEventDateFixed' => (string) ($input['event_date_fixed'] ?? '') === '1',
        ];
    }

    private function renderComposeQuotePage(string $body, ?string $error = null): string
    {
        return $this->routeServices->renderPageTemplate('qdb_add.php', [
            'boardTags' => 'general',
            'subject' => '',
            'body' => $body,
            'notice' => null,
            'error' => $error,
        ], 'Add Quote', 'compose', $this->identityScripts());
    }

    private function renderComposeReplyPage(
        string $threadId,
        string $parentId,
        ?string $notice = null,
        ?string $error = null,
        string $boardTags = 'general',
        string $body = '',
        ?string $retiredComposeAttempt = null
    ): string {
        $parentPost = $parentId !== '' ? ($this->fetchPost)($parentId) : null;
        if (is_array($parentPost) && $threadId !== '' && (string) ($parentPost['thread_id'] ?? '') !== $threadId) {
            $parentPost = null;
        }
        // The reply context names the thread by its title, linking to it.
        $threadRoot = $threadId !== '' ? ($this->fetchPost)($threadId) : null;
        $threadTitle = is_array($threadRoot)
            ? ThreadTitle::displayTitle((string) ($threadRoot['subject'] ?? ''), \ForumRewrite\Support\PostText::plainPreview((string) ($threadRoot['body'] ?? ''), $threadRoot['body_format'] ?? null), $threadId)
            : '';

        return $this->routeServices->renderPageTemplate('compose_reply.php', [
            'threadId' => $threadId,
            'parentId' => $parentId,
            'parentPost' => $parentPost,
            'replyThreadTitle' => $threadTitle,
            'notice' => $notice,
            'error' => $error,
            'boardTags' => $boardTags !== '' ? $boardTags : 'general',
            'body' => $body,
            'retiredComposeAttempt' => $retiredComposeAttempt,
        ], 'Reply', 'compose', $this->identityScripts(['/assets/outbox_store.js', '/assets/outbox_storage.js', '/assets/outbox_compose.js', '/assets/outbox_sender.js', '/assets/offline_reply_context.js', '/assets/thread_reactions.js', '/assets/post_retraction.js', '/assets/post_analysis.js']));
    }

    private function renderAccountKeyPage(?string $notice = null, ?string $error = null): string
    {
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();

        return $this->routeServices->renderPageTemplate('account_key.php', [
            'testingSelfApprovalToken' => $this->routeServices->testingSelfApprovalToken(),
            'testingSelfApprovalEnabled' => $this->routeServices->testingSelfApprovalEnabled(),
            'identityHint' => $_COOKIE['identity_hint'] ?? '',
            'viewerProfile' => $viewerProfile,
            // A testing control for session key bootstrap; useless, so absent, without it.
            'keyLossTestEnabled' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::SESSION_KEY_BOOTSTRAP_ENABLED),
            // On a closed site a waiting key cannot post at all, so its line says so.
            'approvedMembersOnly' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::APPROVED_MEMBERS_ONLY),
            'notice' => $notice,
            'error' => $error,
        // The page signs in itself (data-auth-in-place) instead of the reloading public resume.
        ], 'Account', 'account', $this->identityScripts(['/assets/private_site_auth.js', '/assets/private_message_cache.js', '/assets/key_backup.js', '/assets/key_backup_status.js', '/assets/starfield.js', '/assets/key_backup_ui.js', '/assets/testing_self_approval.js']), false);
    }

    private function resolveComposeReplyReturnTo(string $requestedReturnTo, string $threadId): string
    {
        if (preg_match('#^/forte(?:\?(.*))?$#', $requestedReturnTo, $matches) === 1) {
            return $this->buildForteBoardReturnTo($matches[1] ?? '');
        }
        // Signing the guestbook from its book page returns to the book.
        if ($requestedReturnTo === '/guestbook/' && $threadId === \ForumRewrite\SiteProfileRegistry::guestbookThread()) {
            return '/guestbook/';
        }
        // Pledging from the support wall returns to the wall.
        if ($requestedReturnTo === '/support/' && $threadId === \ForumRewrite\Support\SupportThread::resolve($this->routeServices->repositoryRoot(), $this->routeServices->databasePath())) {
            return '/support/';
        }
        // Play next on a Music row returns to the Music page with that row marked Queued.
        // `/music/` is the page's old address, still sent by pages opened before the move.
        if (\ForumRewrite\SiteProfileRegistry::musicSection()
            && in_array($requestedReturnTo, ['/tracks/?queued=' . $threadId, '/music/?queued=' . $threadId], true)) {
            return '/tracks/?queued=' . rawurlencode($threadId);
        }

        return '/threads/' . $threadId;
    }

    /**
     * Sibling to resolveComposeReplyReturnTo() for thread creation: there's
     * no existing thread to whitelist a single-thread return path against
     * (the thread doesn't exist until after this call), so this only
     * recognizes the `/forte` board shape and always selects the
     * newly-created thread there, overriding anything the client sent.
     */
    private function resolveComposeThreadReturnTo(string $requestedReturnTo, string $newThreadId): string
    {
        if (preg_match('#^/forte(?:\?(.*))?$#', $requestedReturnTo, $matches) === 1) {
            return $this->buildForteBoardReturnTo($matches[1] ?? '', $newThreadId);
        }
        // A track shared from the Music page lands back on the page, newest first.
        if (in_array($requestedReturnTo, ['/tracks/', '/music/'], true) && \ForumRewrite\SiteProfileRegistry::musicSection()) {
            return '/tracks/';
        }

        return '/threads/' . $newThreadId;
    }

    /**
     * Rebuilds a `/forte` return URL from only a fixed, character-restricted
     * allowlist of query params (`tag`, `selected`), discarding anything else
     * so the client-supplied query string is never passed through verbatim.
     * $overrideSelected, when given, wins over any `selected` present in
     * $requestedQueryString (used by thread creation, where the client can't
     * know the new thread's ID up front).
     */
    private function buildForteBoardReturnTo(string $requestedQueryString, ?string $overrideSelected = null): string
    {
        parse_str($requestedQueryString, $params);
        $allowed = [];

        $tag = (string) ($params['tag'] ?? '');
        if ($tag !== '' && preg_match('/^[a-z0-9-]+$/', $tag) === 1) {
            $allowed['tag'] = $tag;
        }

        $selected = $overrideSelected ?? (string) ($params['selected'] ?? '');
        if ($selected !== '' && preg_match('/^[A-Za-z0-9._:-]+$/', $selected) === 1) {
            $allowed['selected'] = $selected;
        }

        $queryString = http_build_query($allowed);

        return '/forte' . ($queryString !== '' ? '?' . $queryString : '');
    }

    private function composeDraftStorageKey(string $kind, string $threadId = '', string $parentId = ''): string
    {
        if ($kind === 'reply') {
            return 'forum_compose_draft:reply:' . $threadId . ':' . $parentId;
        }

        return 'forum_compose_draft:' . $kind;
    }

    private function queueComposeDraftClear(string $storageKey): void
    {
        setcookie('forum_clear_compose_draft', $storageKey, [
            'expires' => time() + 300,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off',
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * @param string[] $extra
     * @return string[]
     */
    private function identityScripts(array $extra = []): array
    {
        return array_merge([
            '/assets/openpgp_loader.js',
            '/assets/browser_signing.js',
        ], $extra);
    }
}
