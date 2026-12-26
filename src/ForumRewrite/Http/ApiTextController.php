<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Pagination\PageNavigation;
use ForumRewrite\ReadModel\ThreadCatalog;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\ReadModel\ThreadSearchPage;
use ForumRewrite\Support\ThreadCatalogText;

/**
 * Fifteenth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md
 * and docs/plans/codebase_cleanup_audit_findings_v1.md): the plain-text
 * `/api/*` informational endpoints - `/api/`, `/api/list_index`,
 * `/api/get_thread`, `/api/get_post`, `/api/get_profile`, `/api/get_username`, and
 * `/api/get_username_claim_cta`. These are pure read-only formatters with
 * no auth/session/write-flow coupling, unlike most of the `/api` group
 * (deliberately deferred as a whole - see the plan doc), so they were
 * peeled off first rather than waiting for the full `/api` pass.
 *
 * fetchThread(), fetchThreadPosts(), fetchPost(), fetchProfileBySlug(), and
 * displayThreadTitle() stay on Application (3-12 other call sites each) and
 * are passed in as bound closures. fetchThreads() had exactly one caller
 * (this page's list index) and is called directly here via
 * ThreadRepository::fetchThreads(), the same repository BoardPageController
 * already uses, instead of keeping a single-caller wrapper on Application.
 */
final class ApiTextController
{
    /**
     * @param \Closure(string): (array<string, mixed>|null) $fetchThread
     * @param \Closure(string, bool=): array<int, array<string, mixed>> $fetchThreadPosts
     * @param \Closure(string, bool=): (array<string, mixed>|null) $fetchPost
     * @param \Closure(string): (array<string, mixed>|null) $fetchProfileBySlug
     * @param \Closure(array<string, mixed>): string $displayThreadTitle
     * @param (\Closure(): (array<string, mixed>|null))|null $authenticatedViewerProfile signed-in viewer, for pending_keys
     * @param (\Closure(string): (array<string, mixed>|null))|null $fetchProfileByIdentityId for get_profile?identity_id=
     * @param (\Closure(\PDO): bool)|null $likeStateIsCurrent stricter freshness for verification reads only
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $fetchThread,
        private readonly \Closure $fetchThreadPosts,
        private readonly \Closure $fetchPost,
        private readonly \Closure $fetchProfileBySlug,
        private readonly \Closure $displayThreadTitle,
        private readonly ?string $sourceRepositoryUrl = null,
        private readonly ?\Closure $authenticatedViewerProfile = null,
        private readonly ?\Closure $fetchProfileByIdentityId = null,
        private readonly ?\Closure $likeStateIsCurrent = null,
    ) {
    }

    /**
     * `/api/pending_keys`: the keys `/users/pending/` lists, as `Key: value` blocks separated by a
     * blank line, for agents that approve keys. Same query as the page, so the two cannot disagree.
     * Unlike the page it needs a signed-in session (no identity-hint cookie), since its reader is a
     * script about to sign approvals.
     */
    public function pendingKeys(string $method): void
    {
        if ($method !== 'GET') {
            $this->routeServices->sendText("method not allowed\n", 405, $this->routeServices->noStoreHeaders());
            return;
        }
        $viewer = $this->authenticatedViewerProfile !== null ? ($this->authenticatedViewerProfile)() : null;
        if ($viewer === null || (int) ($viewer['is_approved'] ?? 0) !== 1) {
            $this->routeServices->sendText("error=Sign in with an approved key to list pending keys.\n", 403, $this->routeServices->noStoreHeaders());
            return;
        }
        $profiles = \ForumRewrite\ReadModel\ProfileRepository::pendingDirectoryProfiles(
            $this->routeServices->pdo(),
            $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::USERNAME_CHANGES_ENABLED),
        );
        $blocks = [];
        foreach ($profiles as $profile) {
            $username = (string) ($profile['username'] ?? '');
            $blocks[] = 'Profile-Slug: ' . $profile['profile_slug'] . "\n"
                . 'Identity-ID: ' . $profile['identity_id'] . "\n"
                . 'Username: ' . ($username !== '' ? $username : (string) ($profile['fallback_label'] ?? '')) . "\n"
                . 'Posts: ' . (int) ($profile['post_count'] ?? 0) . "\n"
                . 'Latest-Activity-At: ' . (string) ($profile['latest_activity_at'] ?? '') . "\n"
                . 'Latest-Post-ID: ' . (string) ($profile['latest_activity_post_id'] ?? '') . "\n";
        }
        $this->routeServices->sendText('Pending-Count: ' . count($blocks) . "\n\n" . implode("\n", $blocks), 200, $this->routeServices->noStoreHeaders());
    }

    public function index(): void
    {
        $this->routeServices->sendText(
            ApiRouteCatalog::renderIndex($this->sourceRepositoryUrl)
            . "\nPrivate conversation lists require an approved authenticated identity; responses are no-store.\n"
            . "Success: {status: ok, conversations: [...], page_cursor: ..., next_cursor: ...}. Each row contains counterpart and latest message metadata plus encrypted_envelope; decrypt and verify locally.\n"
            . "Pages contain at most 25 counterparts ordered by latest activity (insertion order breaks timestamp ties). Pass next_cursor unchanged to continue; null means complete. page_cursor replays the current page.\n"
            . "Pagination preserves the opening snapshot. Omit cursor to refresh activity. Invalid cursors return HTTP 400 with restart: true; discard the old list and start again. Authentication failures return 401/403.\n"
            . "\nAll /api/private_messages endpoints require FORUM_PRIVATE_MESSAGES_ENABLED (default true). When disabled, responses are no-store HTTP 403 with {status: error, code: messaging_disabled, error: <explanation>}; no messaging data is returned or messaging writes performed. Stop messaging retries until re-enabled and reloaded; the Feature Flags page alone resumes its navigation/background work after a confirmed toggle or reset. GET /api/feature_flags/navigation returns no-store canonical navigation HTML, messaging eligibility/viewer, and dependency script URLs for the current session. Already-admitted requests may finish; preserve pending send IDs/envelopes for delivery reconciliation. Stored messages, read progress, and history-sync state are retained.\n"
            . "\nPOST /api/private_messages accepts message_id, recipient_username_token, and encrypted_envelope for an approved authenticated sender. Success is HTTP 201 with {status: ok, message: {message_id, created_at, sender_username_token, recipient_username_token}}; responses are no-store.\n"
            . "Retry an uncertain send with the SAME message ID and exact encrypted envelope under the same sending identity. An already accepted attempt returns its original metadata, even after recipient key eligibility changes. A conflicting identity, recipient, or envelope returns HTTP 400 without replacing the message. New attempts still require approved recipient keys.\n"
            . "Do not re-encrypt retries: encryption produces different ciphertext. Changed content is a new attempt with a new ID. Delivery confirmation does not establish signature verification; decrypt and verify in the browser.\n"
            . "GET /api/private_messages/conversation?username_token=<username>&cursor=<optional-opaque-cursor> requires an approved authenticated viewer and eligible counterpart; responses are no-store. Success: {status: ok, messages: [...], page_cursor: ..., next_cursor: ...}. Message fields and encrypted envelopes are unchanged.\n"
            . "Without cursor, open a snapshot of the newest 25 messages. Each page is chronological, with insertion order breaking timestamp ties. Pass next_cursor unchanged to retrieve older messages and prepend them; null means all history in this snapshot has been reached. page_cursor replays the same page.\n"
            . "Cursors are scoped to the viewer and counterpart. Arrivals, including backdated messages, do not alter the snapshot. Retry a failed request with the same cursor. HTTP 400 with restart: true means the position is unusable; explicitly omit cursor to open a fresh recent window, replacing loaded history only after that request succeeds. Viewer access failures return 401/403; an invalid or ineligible counterpart returns 400 with an explanation. Live updates are not provided.\n"
            . "\nGET /api/private_messages/unread requires an approved authenticated viewer. Success: {status: ok, viewer: <username>, unread_count: <conversation count>, conversations: {<requested username>: <boolean>, ...}, revision: <opaque coherence value>}. Accepts at most 25 counterparts[] per request; count covers the entire mailbox, not just requested rows. Batch larger row sets and apply only matching revisions. Responses are no-store and contain no envelopes or plaintext.\n"
            . "A fresh conversation response also includes read_token, scoped to the viewer/counterpart and its received-message insertion boundary; cursor requests return null for this field. It is separate from page_cursor and must not be edited.\n"
            . "POST /api/private_messages/read requires same-origin application/json with X-Requested-With: ForumPrivateMessages and {counterpart: <username>, read_token: <receipt>}. Success returns the current unread state with that counterpart. Retry an uncertain request with the SAME receipt; do not fetch a newer receipt merely to retry. Invalid receipts/eligibility return 400 with reopen: true; viewer access/request-guard failures return 401/403. All responses are no-store.\n"
            . "Acknowledge only after read attempts settle and the current window's latest-message region is presented in a visible focused conversation. This includes earlier unloaded messages and displayed failures, but never asserts verification or sends read receipts to the counterpart. Previews, hidden tabs, old-history loading, and own sends do not acknowledge. Later/backdated arrivals remain unread. State is shared across approved identities/devices for the username and advances only forward. Existing history is seen at the one-time tracking baseline; refresh on navigation, visible return, and acknowledgment, without polling.\n",
            200
        );
    }

    public function listIndex(): void
    {
        $lines = [];
        foreach (ThreadRepository::fetchThreads($this->routeServices->pdoWithoutTagSetup()) as $thread) {
            $subject = ($this->displayThreadTitle)($thread);
            $lines[] = $thread['root_post_id'] . "\t" . $subject . "\t" . $thread['reply_count'];
        }

        $this->routeServices->sendText(implode("\n", $lines) . "\n", 200);
    }

    /**
     * `/discover.txt`: the thread catalog, for an agent picking a few threads for its person.
     * Every reader gets the same list; what the person likes is never asked for or sent.
     *
     * @param array<string, mixed> $query
     */
    public function discover(array $query): void
    {
        $words = ThreadCatalog::words($query);
        $page = ThreadCatalog::page($this->routeServices->pdoWithoutTagSetup(), $words, gmdate('Y-m-d'));
        $header = [
            'Show: ' . $words['show'],
            'Sort: ' . $words['sort'],
            ...($words['tag'] === '' ? [] : ['Tag: ' . $words['tag']]),
            ...($words['not'] === [] ? [] : ['Not: ' . implode(' ', $words['not'])]),
            'Threads: ' . $page['total'],
            'Page: ' . $words['page'] . ' of ' . max(1, (int) ceil($page['total'] / $words['limit'])),
            ...($words['ignored'] === [] ? [] : ['Ignored: ' . trim((string) preg_replace('/\s+/', ' ', implode(', ', $words['ignored'])))]),
            'Read-Address: /api/get_thread?thread_id=<Thread-ID>',
            'Link: /threads/<Thread-ID>',
            'Words: show=' . implode('|', ThreadCatalog::SHOWS) . ' sort=' . implode('|', ThreadCatalog::SORTS)
                . ' tag=<tag> not=<tag>,<tag>|none limit=1-' . ThreadCatalog::MAX_LIMIT . ' page=<number>',
        ];
        $this->routeServices->sendText(ThreadCatalogText::render($header, $page['items'], $this->displayThreadTitle), 200);
    }

    /** `/api/search?q=`: what the `/search` page finds, as catalog blocks. */
    public function search(mixed $term, mixed $page): void
    {
        $term = is_string($term) ? trim((string) preg_replace('/\s+/', ' ', $term)) : '';
        if ($term === '') {
            $this->routeServices->sendText("error=Say what to look for: /api/search?q=<words>\n", 400);
            return;
        }
        $number = PageNavigation::pageNumber($page);
        $found = ThreadSearchPage::page($this->routeServices->pdoWithoutTagSetup(), $term, $number);
        $this->routeServices->sendText(ThreadCatalogText::render([
            'Query: ' . $term,
            'Page: ' . $number,
            'Shown: ' . count($found['items']),
            ...($found['has_next'] ? ['Next: /api/search?q=' . rawurlencode($term) . '&page=' . ($number + 1)] : []),
            'Searched: titles, opening posts and whole tags; not replies',
            'Read-Address: /api/get_thread?thread_id=<Thread-ID>',
            'Link: /threads/<Thread-ID>',
        ], $found['items'], $this->displayThreadTitle), 200);
    }

    /** @param array<string, mixed> $query */
    public function getLikeState(string $method, array $query): void
    {
        $headers = $this->routeServices->noStoreHeaders();
        if ($method !== 'GET') {
            $this->routeServices->sendText("method not allowed\n", 405, [...$headers, 'Allow: GET']);
            return;
        }
        $identity = $query['identity_id'] ?? null;
        $kind = $query['target_kind'] ?? null;
        $target = $query['target_id'] ?? null;
        if (!is_string($identity) || preg_match('/^openpgp:[a-f0-9]{40}$/D', $identity) !== 1
            || !is_string($kind) || !in_array($kind, ['thread', 'post'], true)
            || !is_string($target) || $target === '' || strlen($target) > 256
            || preg_match('/[\x00-\x20\x7f]/', $target) === 1) {
            $this->routeServices->sendText("invalid identity_id, target_kind or target_id\n", 400, $headers);
            return;
        }
        $pdo = $this->routeServices->pdo();
        $pdo->beginTransaction();
        try {
            if ($this->likeStateIsCurrent === null || !($this->likeStateIsCurrent)($pdo)) {
                $this->routeServices->sendText("like state unavailable; retry the read before retrying a saved write\n", 503, $headers);
                return;
            }
            $targetRow = $kind === 'thread' ? ($this->fetchThread)($target) : ($this->fetchPost)($target);
            // A thread's root must also be readable; fetchThread itself does not filter hidden roots.
            $visiblePost = $kind === 'thread' ? ($this->fetchPost)($target) : $targetRow;
            if ($targetRow === null || $visiblePost === null || self::retractedValue($targetRow) === 'yes'
                || self::retractedValue($visiblePost) === 'yes') {
                $this->routeServices->sendText("target not found\n", 404, $headers);
                return;
            }
            $state = \ForumRewrite\ReadModel\ViewerTagLookup::likeState($pdo, $kind, $target, $identity);
            $this->routeServices->sendText("Identity-ID: $identity\nTarget-Kind: $kind\nTarget-ID: $target\nTag: like\nRecorded: "
                . ($state['recorded'] ? 'yes' : 'no') . "\nCounted: " . ($state['counted'] ? 'yes' : 'no') . "\n", 200, $headers);
        } finally {
            $pdo->rollBack();
        }
    }

    public function getThread(string $threadId, bool $includeAuthors = false): void
    {
        $thread = ($this->fetchThread)($threadId);
        if ($thread === null) {
            $this->routeServices->sendText("thread not found\n", 404);
            return;
        }

        $lines = [
            'Thread-ID: ' . $thread['root_post_id'],
            'Created-At: ' . $thread['root_post_created_at'],
            'Last-Activity-At: ' . $thread['last_activity_at'],
            'Subject: ' . ($thread['subject'] ?: ''),
            'Reply-Count: ' . $thread['reply_count'],
            'Score-Total: ' . $thread['score_total'],
            'Labels: ' . implode(' ', $thread['thread_labels']),
            'Retracted: ' . self::retractedValue($thread),
            '',
        ];

        foreach (($this->fetchThreadPosts)($threadId, $includeAuthors) as $post) {
            if ($includeAuthors) {
                $lines[] = 'Post-ID: ' . $post['post_id'];
                $lines[] = 'Author: ' . str_replace(["\r", "\n"], ' ', (string) $post['author_label']);
                $identityHeader = self::authorIdentityHeader($post);
                if ($identityHeader !== '') {
                    $lines[] = rtrim($identityHeader, "\n");
                }
            }
            if (str_contains($post['body'], \ForumRewrite\Images\ImageReference::PREFIX)) { $lines[] = 'Image-Bytes: separate image backup required'; }
            $marker = ($post['retracted_at'] ?? null) !== null ? '(retracted) ' : self::resolutionMarker($post);
            $lines[] = '[' . $post['post_id'] . '] ' . $marker . trim(str_replace("\n", ' ', $post['body']));
            if ($includeAuthors) {
                $lines[] = '';
            }
        }

        $this->routeServices->sendText(implode("\n", $lines) . "\n", 200);
    }

    /**
     * `Board-Tags: a b` for a thread's opening post, so a client can check the
     * tags it sent; replies carry none.
     *
     * @param array<string, mixed> $post
     */
    private static function boardTagsHeader(array $post): string
    {
        if (($post['parent_id'] ?? null) !== null) {
            return '';
        }
        $tags = json_decode((string) ($post['board_tags_json'] ?? '[]'), true);
        $tags = array_filter(is_array($tags) ? $tags : [], is_string(...));

        return $tags === [] ? '' : 'Board-Tags: ' . implode(' ', $tags) . "\n";
    }

    /**
     * `Author-Identity-ID: openpgp:<fpr>` for a post signed by that identity, so a client can tell
     * which key wrote it when usernames are shared. Unsigned posts carry none: an identity they
     * name is only a claim. The value is already public in the signed record and on profile pages.
     *
     * @param array<string, mixed> $post
     */
    private static function authorIdentityHeader(array $post): string
    {
        $identityId = (string) ($post['author_identity_id'] ?? '');
        $signed = (string) ($post['source_signature_path'] ?? '') !== '';

        return $identityId !== '' && $signed ? "Author-Identity-ID: {$identityId}\n" : '';
    }

    public function getPost(string $postId): void
    {
        $post = ($this->fetchPost)($postId);
        if ($post === null) {
            $this->routeServices->sendText("post not found\n", 404);
            return;
        }

        $imageNote = str_contains($post['body'], \ForumRewrite\Images\ImageReference::PREFIX) ? "Image-Bytes: separate image backup required\n" : '';
        $this->routeServices->sendText(
            $imageNote . "Post-ID: {$post['post_id']}\nCreated-At: {$post['created_at']}\nThread-ID: {$post['thread_id']}\nAuthor: {$post['author_label']}\n" . self::authorIdentityHeader($post) . self::boardTagsHeader($post) . "Retracted: " . self::retractedValue($post) . "\nBody-Format: " . (($post['body_format'] ?? null) === 'markdown' ? 'markdown' : 'plain') . "\n" . $this->resolutionHeader($post) . "\n{$post['body']}",
            200
        );
    }

    /**
     * `Resolution: claimed|resolved|closed` for a post marked through a tagset (resources/tagsets.txt),
     * plus `Claimed-By:` for a claim; absent when the post is open or the feature is off.
     *
     * @param array<string, mixed> $post
     */
    private function resolutionHeader(array $post): string
    {
        $state = $this->resolutionState($post);
        if ($state === null) {
            return '';
        }
        $claimer = trim((string) ($post['resolution_set_by_username'] ?? ''));

        return 'Resolution: ' . $state . "\n" . ($state === 'claimed' && $claimer !== '' ? 'Claimed-By: ' . $claimer . "\n" : '');
    }

    /** @param array<string, mixed> $post */
    private function resolutionMarker(array $post): string
    {
        $state = $this->resolutionState($post);
        if ($state === null) {
            return '';
        }
        $claimer = trim((string) ($post['resolution_set_by_username'] ?? ''));

        return '(' . $state . ($state === 'claimed' && $claimer !== '' ? ' by ' . $claimer : '') . ') ';
    }

    /** @param array<string, mixed> $post */
    private function resolutionState(array $post): ?string
    {
        $state = $post['resolution_state'] ?? null;
        if (!is_string($state) || $state === ''
            || !$this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::TAG_UNLOCKS_ENABLED)) {
            return null;
        }

        return $state;
    }

    /**
     * Agents confirm a retraction from this header instead of inferring it from an empty
     * subject or body. Always present so one check answers both ways.
     *
     * @param array<string, mixed> $row
     */
    private static function retractedValue(array $row): string
    {
        return ($row['retracted_at'] ?? null) !== null ? 'yes' : 'no';
    }

    /**
     * `/api/get_profile`: a profile named by `profile_slug` (openpgp-<fingerprint>) or by
     * `identity_id` (openpgp:<fingerprint>); the slug wins when both are given.
     */
    public function getProfile(string $slug, string $identityId = ''): void
    {
        if ($slug === '' && $identityId === '') {
            $this->routeServices->sendText(
                "Name the profile with profile_slug=openpgp-<fingerprint> or identity_id=openpgp:<fingerprint>.\n",
                400,
                ['Cache-Control: no-store']
            );
            return;
        }

        $profile = $slug !== ''
            ? ($this->fetchProfileBySlug)($slug)
            : ($this->fetchProfileByIdentityId !== null ? ($this->fetchProfileByIdentityId)(strtolower($identityId)) : null);
        if ($profile === null) {
            $this->routeServices->sendText("profile not found\n", 404);
            return;
        }

        $approved = ((int) $profile['is_approved']) === 1 ? 'yes' : 'no';
        $imageUpload = $approved === 'yes'
            && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::IMAGE_CONTENT_ENABLED)
            && \ForumRewrite\Images\ImageUploadValidator::available() ? 'yes' : 'no';
        $audioUpload = $approved === 'yes'
            && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::AUDIO_CONTENT_ENABLED) ? 'yes' : 'no';
        $approvedBy = ((int) $profile['is_approved']) === 1 ? (string) ($profile['approved_by_label'] ?? '') : '';

        $history = $this->routeServices->approvalHistory()->forProfile($profile);
        $historyText = 'Retired: ' . (!empty($profile['retired_at']) ? 'yes' : 'no') . "\nRetired-At: " . ($profile['retired_at'] ?? '') . "\n"
            . 'Approval-Classification: ' . $history['classification'] . "\nAccepted-At: " . ($history['accepted_at'] ?? 'unknown')
            . "\nApproval-Evidence: " . ($history['source_path'] ?? 'unknown') . "\nAcceptance-Receipt: " . ($history['receipt_path'] ?? 'unknown')
            . "\nAccount-Key-History: /user/" . rawurlencode((string) $profile['username_token']) . "#account-keys\n";
        $historyText .= self::recentPostLines($this->routeServices->pdo(), (string) $profile['identity_id']);
        $this->routeServices->sendText(
            "Profile-Slug: {$profile['profile_slug']}\nIdentity-ID: {$profile['identity_id']}\nUsername: {$profile['username']}\nApproved: {$approved}\nImage-Upload-Allowed: {$imageUpload}\nAudio-Upload-Allowed: {$audioUpload}\nApproved-By: {$approvedBy}\nPosts: {$profile['post_count']}\nThreads: {$profile['thread_count']}\nBootstrap-Post-ID: {$profile['bootstrap_post_id']}\n" . $historyText,
            200,
            ['Cache-Control: no-store']
        );
    }

    /**
     * The newest posts on the profile page's Posts list, one line each:
     * `Recent-Post: <created_at> TAB <thread_id> TAB <post_id> TAB <text>`. The text
     * is a thread's title or a reply's opening words, on one line.
     */
    private static function recentPostLines(\PDO $pdo, string $identityId, int $limit = 3): string
    {
        $page = \ForumRewrite\ReadModel\AuthoredContentRepository::visibleIdentityPage($pdo, $identityId, 'posts', 1, $limit);
        $lines = '';
        foreach ($page['items'] as $item) {
            $isThread = (string) $item['post_id'] === (string) $item['thread_id'];
            $text = $isThread && trim((string) ($item['subject'] ?? '')) !== '' ? (string) $item['subject'] : (string) $item['body_preview'];
            $text = trim((string) preg_replace('/\s+/u', ' ', $text));
            if (mb_strlen($text) > 120) {
                $text = rtrim(mb_substr($text, 0, 119)) . "\u{2026}";
            }
            $lines .= 'Recent-Post: ' . $item['created_at'] . "\t" . $item['thread_id'] . "\t" . $item['post_id'] . "\t" . $text . "\n";
        }
        return $lines;
    }

    /**
     * How many approved keys use a username, so a new key can say it will join that user once approved.
     *
     * @param array<int, array<string, mixed>> $profiles profiles with this username token
     */
    public function getUsername(string $usernameToken, array $profiles): void
    {
        if (preg_match('/^[a-z0-9._-]{1,64}$/', $usernameToken) !== 1) {
            $this->routeServices->sendText("invalid username\n", 400, ['Cache-Control: no-store']);
            return;
        }

        $approvedKeys = count(array_filter($profiles, static fn (array $profile): bool => ((int) ($profile['is_approved'] ?? 0)) === 1));
        $this->routeServices->sendText(
            "Username-Token: {$usernameToken}\nApproved-Keys: {$approvedKeys}\n",
            200,
            ['Cache-Control: no-store']
        );
    }

    public function usernameClaimCta(): void
    {
        $this->routeServices->sendText("Generate a browser keypair, choose a username, and bootstrap your identity.\n", 200);
    }
}
