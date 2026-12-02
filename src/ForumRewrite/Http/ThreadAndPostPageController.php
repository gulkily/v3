<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Agent\AgentResponseTask;
use ForumRewrite\ReadModel\SignalActors;
use ForumRewrite\ReadModel\ViewerTagLookup;
use ForumRewrite\Qdb\QdbVoteCaptionCatalog;
use ForumRewrite\Support\ThreadTitle;

/**
 * Twenty-eighth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md):
 * the single-thread view - /threads/{id} (+ /threads/{id}?format=rss) and
 * /posts/{id}. Earlier passes flagged this as harder tier (13+
 * collaborators spanning agent-reply, LLM-exchange, and
 * post-analysis subsystems), but by the time this slice landed, every one
 * of those subsystems had already been extracted into ActivityService/
 * PostWorkflowService - so what's left here are calls to already-cheap
 * delegating wrappers, not core logic. This controller builds its own
 * PostWorkflowService directly (same three closures
 * PostWorkflowApiController needs) rather than taking six more closures
 * for methods that just forward to it.
 *
 * viewerCanInspectLlmExchanges()/fetchLlmExchangesForPosts() stay on
 * Application (llmExchangeStore() has an external consumer,
 * LlmExchangesController, beyond this cluster) - passed in as closures,
 * same as the PostWorkflowApiController slice.
 */
final class ThreadAndPostPageController
{
    /**
     * @param \Closure(string): (array<string, mixed>|null) $fetchThread
     * @param \Closure(string): array<int, array<string, mixed>> $fetchThreadPosts
     * @param \Closure(string, bool): (array<string, mixed>|null) $fetchPost
     * @param \Closure(array<string, mixed>): string $displayThreadTitle
     * @param \Closure(): (array<string, mixed>|null) $resolveViewerProfileFromIdentityHint
     * @param \Closure(): (\ForumRewrite\Llm\LlmExchangeRecorder|null) $llmExchangeRecorderFactory
     * @param \Closure(): bool $viewerCanInspectLlmExchanges
     * @param \Closure(array<int, array<string, mixed>>): array<string, list<array<string, mixed>>> $fetchLlmExchangesForPosts
     * @param \Closure(array<string, mixed>): (array<string, mixed>|null) $latestFastScoreForPost
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $repositoryRoot,
        private readonly \Closure $fetchThread,
        private readonly \Closure $fetchThreadPosts,
        private readonly \Closure $fetchPost,
        private readonly \Closure $displayThreadTitle,
        private readonly \Closure $resolveViewerProfileFromIdentityHint,
        private readonly \Closure $llmExchangeRecorderFactory,
        private readonly \Closure $viewerCanInspectLlmExchanges,
        private readonly \Closure $fetchLlmExchangesForPosts,
        private readonly \Closure $latestFastScoreForPost,
    ) {
    }

    private function postWorkflowService(): \ForumRewrite\Agent\PostWorkflowService
    {
        return $this->routeServices->postWorkflowService(
            $this->fetchPost,
            $this->fetchThreadPosts,
            $this->llmExchangeRecorderFactory,
        );
    }

    /**
     * @return string[]
     */
    private function identityScripts(array $extra = []): array
    {
        return array_merge([
            '/assets/openpgp_loader.js',
            '/assets/browser_signing.js',
        ], $extra);
    }

    public function thread(string $threadId, string $createdPostId = ''): ?string
    {
        $threadRow = ($this->fetchThread)($threadId);
        if ($threadRow === null) {
            return null;
        }
        $qdbModerationState = \ForumRewrite\Qdb\QdbModeration::current()->state($this->routeServices->pdo(), $threadId);
        if ($qdbModerationState === \ForumRewrite\Qdb\QdbModeration::REJECTED) {
            return null;
        }

        $service = $this->postWorkflowService();
        $title = ($this->displayThreadTitle)($threadRow);
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        $viewerHasLiked = $viewerProfile !== null
            && $this->viewerHasThreadTag($threadId, 'like', (string) $viewerProfile['identity_id']);
        $viewerHasVoted = false;
        $voteCaptionPair = null;
        $qdbVoteTags = [];
        if ($viewerProfile !== null && \ForumRewrite\SiteConfig::siteName() === 'qdb') {
            $viewerIdentityId = (string) $viewerProfile['identity_id'];
            $pdo = $this->routeServices->pdo();
            $viewerHasVoted = isset(ViewerTagLookup::threadTags($pdo, [$threadId], 'upvote', $viewerIdentityId)[$threadId])
                || isset(ViewerTagLookup::threadTags($pdo, [$threadId], 'downvote', $viewerIdentityId)[$threadId]);
        }
        if (\ForumRewrite\SiteConfig::siteName() === 'qdb') {
            $catalog = QdbVoteCaptionCatalog::forReadModel($this->routeServices->databasePath());
            $voteCaptionPair = $catalog->selectActivePair();
            $qdbVoteTags = array_values(array_unique(['upvote', 'downvote', ...$catalog->knownTags()]));
            if ($viewerProfile !== null) {
                $pdo = $this->routeServices->pdo();
                foreach ($qdbVoteTags as $tag) {
                    $viewerHasVoted = $viewerHasVoted || isset(ViewerTagLookup::threadTags($pdo, [$threadId], $tag, (string) $viewerProfile['identity_id'])[$threadId]);
                }
            }
        }
        $posts = ($this->fetchThreadPosts)($threadId);
        $posts = array_values(array_filter($posts, static fn (array $row): bool => !self::isScriptureExpansion($row)));
        $agentHiddenCount = 0;
        if (\ForumRewrite\Support\AgentView::hiding()) {
            $marked = \ForumRewrite\Support\AgentMarker::markedIdentityIds($this->routeServices->pdo());
            foreach ($posts as $row) {
                if ((string) $row['post_id'] === $threadId && \ForumRewrite\Support\AgentMarker::isMarked($row, $marked)) {
                    return $this->agentHiddenPage('/threads/' . rawurlencode($threadId), 'This thread was started by an AI agent.');
                }
            }
            [$posts, $agentHiddenCount] = self::withoutAgentReplies($posts, $marked, $threadId);
        }
        $viewerPostFlags = $viewerProfile !== null
            ? $this->viewerPostTagsForPosts(array_column($posts, 'post_id'), 'flag', (string) $viewerProfile['identity_id'])
            : [];
        $viewerPostLikes = $viewerProfile !== null
            ? $this->viewerPostTagsForPosts(array_column($posts, 'post_id'), 'like', (string) $viewerProfile['identity_id'])
            : [];
        $signalActors = SignalActors::load($this->routeServices->pdo(), $threadId, array_values(array_unique([$threadId, ...array_map('strval', array_column($posts, 'post_id'))])));
        $viewerCanSeePostAnalysis = RouteServices::signedInApproved($viewerProfile);
        $viewerCanRequestAgentReply = $viewerCanSeePostAnalysis && $service->agentResponseRequestsEnabled();
        $createdPostId = $this->createdPostIdForThread($threadId, $createdPostId);
        $postAnalysesForWork = $service->fetchPostAnalysesForPosts($posts);
        $agentRepliesByPostId = $service->fetchAgentReplyGenerationsForPosts($posts);
        $flags = $this->routeServices->featureFlags();
        $threadActivityDrawerEnabled = $flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::THREAD_ACTIVITY_DRAWER_ENABLED);
        $postRecordsEnabled = $flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::POST_RECORDS_ENABLED);
        // Record pages exist only with Post records on; look records up only when the drawer has a reaction to link.
        $hasReactions = ($signalActors['thread_likes'] ?? []) !== []
            || array_filter($signalActors['posts'] ?? [], static fn (array $tags): bool => ($tags['like'] ?? []) !== [] || ($tags['flag'] ?? []) !== []) !== [];
        $threadReactionRecordIds = [];
        if ($threadActivityDrawerEnabled && $postRecordsEnabled && $hasReactions) {
            try {
                $threadReactionRecordIds = \ForumRewrite\Canonical\PostRecordList::reactionRecordIds($this->repositoryRoot, array_map('strval', array_column($posts, 'post_id')), $threadId);
            } catch (\Throwable) { /* names fall back to profile links */ }
        }

        $pledgeCampaign = $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PLEDGES_ENABLED)
            ? \ForumRewrite\View\PledgeCampaign::fromPosts(
                $posts,
                $threadId,
                fn (string $identityId): bool => \ForumRewrite\Security\ApprovalPolicy::isActiveOperator($this->routeServices->repositoryRoot(), $identityId),
            )
            : null;

        return $this->routeServices->renderPageTemplate(
            'thread.php',
            [
                'threadReactionRecordIds' => $threadReactionRecordIds,
                'collapseSameAuthorPostsEnabled' => $this->routeServices->featureFlags()->isEnabled(
                    \ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED
                ),
                'threadActivityDrawerEnabled' => $threadActivityDrawerEnabled,
                'titleDirectiveEnabled' => $flags->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::TITLE_DIRECTIVE_ENABLED),
                'postRecordsEnabled' => $postRecordsEnabled,
                'thread' => $threadRow,
                'eventState' => ((string) ($threadRow['event_date'] ?? '')) !== ''
                    && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)
                    ? \ForumRewrite\Calendar\EventStatus::forThread($this->routeServices->pdo(), $this->repositoryRoot, $threadId)
                    : null,
                'threadTheme' => \ForumRewrite\View\ThreadTheme::forThread($this->routeServices->pdo(), $this->repositoryRoot, $threadId),
                'pledgeCampaign' => $pledgeCampaign,
                'posts' => $posts,
                'agentHiddenCount' => $agentHiddenCount,
                'title' => $title,
                'viewerProfile' => $viewerProfile,
                'viewerCanRetractOthers' => $viewerProfile !== null
                    && (int) ($viewerProfile['is_approved'] ?? 0) === 1
                    && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->repositoryRoot, (string) $viewerProfile['identity_id']),
                'viewerHasLiked' => $viewerHasLiked,
                'viewerHasVoted' => $viewerHasVoted,
                'voteCaptionPair' => $voteCaptionPair,
                'qdbVoteTags' => $qdbVoteTags,
                'viewerPostFlags' => $viewerPostFlags,
                'viewerPostLikes' => $viewerPostLikes,
                'signalActors' => $signalActors,
                'createdPostId' => $createdPostId,
                'qdbModerationState' => $qdbModerationState,
                'viewerCanSeePostAnalysis' => $viewerCanSeePostAnalysis,
                'viewerCanRequestAgentReply' => $viewerCanRequestAgentReply,
                'agentMarkEnabled' => $viewerProfile !== null && (int) ($viewerProfile['is_approved'] ?? 0) === 1 && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::AGENT_OPT_OUT_ENABLED),
                'agentResponseModes' => $viewerCanRequestAgentReply ? AgentResponseTask::selectableModes() : [],
                'postAnalysesByPostId' => $viewerCanSeePostAnalysis ? $postAnalysesForWork : [],
                'agentRepliesByPostId' => $agentRepliesByPostId,
                'scriptureExpansionsByPostId' => $service->scriptureExpansionsForPosts($posts),
                'agentReplyWorkByPostId' => $service->agentReplyWorkByPostId(
                    $posts,
                    $createdPostId,
                    $postAnalysesForWork,
                    $agentRepliesByPostId
                ),
            ],
            $title,
            'board',
            $this->identityScripts([
                '/assets/inline_reply_form.js',
                '/assets/outbox_store.js',
                '/assets/outbox_storage.js',
                '/assets/outbox_compose.js',
                '/assets/outbox_sender.js',
                '/assets/thread_reactions.js',
                '/assets/post_retraction.js',
                '/assets/post_analysis.js',
                '/assets/private_site_auth.js',
                ...($pledgeCampaign !== null ? ['/assets/pledge_field.js', '/assets/pledge_withdraw.js'] : []),
            ]),
        );
    }

    public function threadRss(string $threadId): ?string
    {
        $thread = ($this->fetchThread)($threadId);
        if ($thread === null) {
            return null;
        }

        $items = [];
        foreach (($this->fetchThreadPosts)($threadId) as $post) {
            if (self::isScriptureExpansion($post)) { continue; }
            $items[] = RssFeed::item(
                $post['post_id'],
                '/posts/' . $post['post_id'],
                trim($post['body']),
                (string) $post['created_at']
            );
        }

        return RssFeed::feed(($this->displayThreadTitle)($thread), '/threads/' . $threadId . '?format=rss', $items);
    }

    private static function isScriptureExpansion(array $post): bool
    {
        $meta = json_decode((string) ($post['agent_response_json'] ?? ''), true);
        return ($post['author_label'] ?? '') === 'reply-agent' && ($meta['type'] ?? '') === 'scripture_expansion';
    }

    /**
     * `/records/<Record-ID>`: one signed record in readable form, or the removal notice for one
     * that was retracted or deleted. Shown only with the post records flag on.
     */
    public function record(string $recordId): ?string
    {
        if (!$this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::POST_RECORDS_ENABLED)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,200}$/D', $recordId) !== 1) {
            return null;
        }
        $candidates = match (true) {
            str_starts_with($recordId, 'post-format-') => [\ForumRewrite\Canonical\CanonicalPathResolver::postFormat($recordId)],
            str_starts_with($recordId, 'thread-subject-') => [\ForumRewrite\Canonical\CanonicalPathResolver::threadSubject($recordId)],
            default => \ForumRewrite\Canonical\RemovalTarget::sourceCandidates($recordId),
        };
        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($this->repositoryRoot . '/' . $candidate) && !is_link($this->repositoryRoot . '/' . $candidate)) { $path = $candidate; break; }
        }
        $removal = null;
        try {
            $removal = \ForumRewrite\Canonical\AcceptedRetraction::read($this->repositoryRoot, $recordId)
                ?? \ForumRewrite\Canonical\LabelRemoval::read($this->repositoryRoot, $recordId);
        } catch (\Throwable) { /* unreadable evidence shows as no removal */ }
        if (($removal['operation'] ?? 'delete') !== 'delete') {
            $removal = null; // a label repair ("resolve") leaves its post in place
        }
        if ($path === null && $removal === null) {
            return null;
        }
        $headers = [];
        $body = '';
        if ($path !== null) {
            try {
                $parsed = (new \ForumRewrite\Canonical\GenericTextRecordParser())->parse((string) \ForumRewrite\Canonical\RecordLimits::read($this->repositoryRoot . '/' . $path));
                $headers = $parsed->headers;
                $body = $parsed->body;
            } catch (\RuntimeException) { /* shown as unreadable below */ }
        }
        $family = \ForumRewrite\Canonical\RemovalTarget::family($recordId);
        $target = $family === 'post' && !str_starts_with($recordId, 'post-format-') && !str_starts_with($recordId, 'thread-subject-')
            ? ($headers['Parent-ID'] ?? null)
            : ($headers['Target-ID'] ?? $headers['Post-ID'] ?? $headers['Thread-ID'] ?? ($removal['post']['parent_id'] ?? null));
        $signaturePath = $path !== null && is_file($this->repositoryRoot . '/' . $path . '.asc') ? $path . '.asc' : null;
        $signatureStatus = null;
        if ($path !== null) {
            $query = $this->routeServices->pdo()->prepare('SELECT signature_status FROM reaction_signatures WHERE source_path = ?');
            $query->execute([$path]);
            $signatureStatus = $query->fetchColumn() ?: null;
        }
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();

        return $this->routeServices->renderPageTemplate(
            'record.php',
            [
                'recordId' => $recordId,
                'family' => $family,
                'recordPath' => $path,
                'headers' => $headers,
                'body' => $body,
                'targetPostId' => $target,
                'isPost' => $family === 'post' && $path !== null && str_starts_with($path, 'records/posts/'),
                'signaturePath' => $signaturePath,
                'signatureStatus' => $signatureStatus,
                'removal' => $removal,
                'removalPath' => $removal === null ? null
                    : (isset($removal['signed_request']) ? \ForumRewrite\Canonical\AcceptedRetraction::path($recordId) : \ForumRewrite\Canonical\LabelRemoval::path($recordId)),
                'viewerProfile' => $viewerProfile,
                'viewerCanRetractOthers' => $viewerProfile !== null
                    && (int) ($viewerProfile['is_approved'] ?? 0) === 1
                    && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->repositoryRoot, (string) $viewerProfile['identity_id']),
            ],
            'Record ' . $recordId,
            'board',
            $this->identityScripts(['/assets/post_retraction.js'])
        );
    }

    /** The page a reader who hides agent posts gets for a marked post or thread, with a way to show it. */
    private function agentHiddenPage(string $returnPath, string $message): string
    {
        return $this->routeServices->renderMessagePage(
            'Agent post hidden',
            'Agent post hidden',
            $message . ' You chose to hide posts marked as agent.',
            'board',
            \ForumRewrite\Support\AgentView::switchHref(\ForumRewrite\Support\AgentView::SHOW, $returnPath),
            'Show agent posts',
        );
    }

    /**
     * Drops marked replies from a thread for a reader who hides them. A reply under a dropped one
     * moves up to its nearest shown ancestor, so a person's answer to an agent stays in the thread.
     *
     * @param list<array<string, mixed>> $posts
     * @param list<string> $markedIdentityIds
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public static function withoutAgentReplies(array $posts, array $markedIdentityIds, string $threadId): array
    {
        $parents = [];
        $hidden = [];
        foreach ($posts as $row) {
            $id = (string) $row['post_id'];
            $parents[$id] = (string) ($row['parent_id'] ?? '');
            if ($id !== $threadId && \ForumRewrite\Support\AgentMarker::isMarked($row, $markedIdentityIds)) {
                $hidden[$id] = true;
            }
        }
        if ($hidden === []) {
            return [$posts, 0];
        }
        $kept = [];
        foreach ($posts as $row) {
            if (isset($hidden[(string) $row['post_id']])) {
                continue;
            }
            $parent = (string) ($row['parent_id'] ?? '');
            $steps = 0;
            while ($parent !== '' && isset($hidden[$parent]) && $steps++ < 1000) {
                $parent = $parents[$parent] ?? $threadId;
            }
            if ($parent !== (string) ($row['parent_id'] ?? '')) {
                $row['parent_id'] = $parent === '' ? $threadId : $parent;
            }
            $kept[] = $row;
        }

        return [$kept, count($hidden)];
    }

    public function post(string $postId): ?string
    {
        $post = ($this->fetchPost)($postId, true);
        if ($post === null) {
            return null;
        }

        if (((int) ($post['is_hidden'] ?? 0)) === 1) {
            return $this->routeServices->renderMessagePage('Post Hidden', 'Post Hidden', 'This post has been hidden.', 'board');
        }
        if (\ForumRewrite\Support\AgentView::hiding()
            && \ForumRewrite\Support\AgentMarker::isMarked($post, \ForumRewrite\Support\AgentMarker::markedIdentityIds($this->routeServices->pdo()))) {
            return $this->agentHiddenPage('/posts/' . rawurlencode($postId), 'This post was written by an AI agent.');
        }

        $service = $this->postWorkflowService();
        if (self::isScriptureExpansion($post)) {
            $parent = ($this->fetchPost)((string) $post['parent_id']);
            try {
                $status = $service->scriptureExpansionService()->status((string) $post['parent_id']);
                if ($parent === null || ($status['agent_post_id'] ?? '') !== $post['post_id']) { return null; }
                $post = $parent;
            } catch (\InvalidArgumentException) { return null; }
        }
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        $viewerPostFlags = $viewerProfile !== null
            ? $this->viewerPostTagsForPosts([$post['post_id']], 'flag', (string) $viewerProfile['identity_id'])
            : [];
        $viewerPostLikes = $viewerProfile !== null
            ? $this->viewerPostTagsForPosts([$post['post_id']], 'like', (string) $viewerProfile['identity_id'])
            : [];
        $signalActors = SignalActors::load($this->routeServices->pdo(), (string) $post['thread_id'], [(string) $post['post_id']]);
        $viewerCanSeePostAnalysis = RouteServices::signedInApproved($viewerProfile);
        $viewerCanRequestAgentReply = $viewerCanSeePostAnalysis && $service->agentResponseRequestsEnabled();
        $posts = [$post];
        $postAnalysesForWork = $service->fetchPostAnalysesForPosts($posts);
        $agentRepliesByPostId = $service->fetchAgentReplyGenerationsForPosts($posts);
        $llmExchangesByPostId = ($this->viewerCanInspectLlmExchanges)() ? ($this->fetchLlmExchangesForPosts)($posts) : [];

        return $this->routeServices->renderPageTemplate(
            'post.php',
            [
                'post' => $post,
                'viewerProfile' => $viewerProfile,
                'viewerCanRetractOthers' => $viewerProfile !== null
                    && (int) ($viewerProfile['is_approved'] ?? 0) === 1
                    && \ForumRewrite\Security\RetractionAuthority::currentOperator($this->repositoryRoot, (string) $viewerProfile['identity_id']),
                'viewerPostFlags' => $viewerPostFlags,
                'viewerPostLikes' => $viewerPostLikes,
                'signalActors' => $signalActors,
                'viewerCanSeePostAnalysis' => $viewerCanSeePostAnalysis,
                'viewerCanRequestAgentReply' => $viewerCanRequestAgentReply,
                'agentMarkEnabled' => $viewerProfile !== null && (int) ($viewerProfile['is_approved'] ?? 0) === 1 && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::AGENT_OPT_OUT_ENABLED),
                'agentResponseModes' => $viewerCanRequestAgentReply ? AgentResponseTask::selectableModes() : [],
                'postAnalysesByPostId' => $viewerCanSeePostAnalysis ? $postAnalysesForWork : [],
                'agentRepliesByPostId' => $agentRepliesByPostId,
                'scriptureExpansionsByPostId' => $service->scriptureExpansionsForPosts($posts),
                'llmExchangesByPostId' => $llmExchangesByPostId,
                'fastScore' => ($this->latestFastScoreForPost)($post),
                'localScore' => $this->routeServices->latestLocalScoreForPost($post),
                'postRecords' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::POST_RECORDS_ENABLED)
                    ? \ForumRewrite\Canonical\PostRecordList::forPost($this->repositoryRoot, (string) $post['post_id'], (string) $post['thread_id'] === (string) $post['post_id'])
                    : null,
                'agentReplyWorkByPostId' => $service->agentReplyWorkByPostId(
                    $posts,
                    '',
                    $postAnalysesForWork,
                    $agentRepliesByPostId
                ),
            ],
            'Post ' . $post['post_id'],
            'board',
            $this->identityScripts([
                '/assets/outbox_store.js',
                '/assets/outbox_storage.js',
                '/assets/outbox_compose.js',
                '/assets/outbox_sender.js',
                '/assets/thread_reactions.js',
                '/assets/post_retraction.js',
                '/assets/post_analysis.js',
                '/assets/private_site_auth.js',
                '/assets/file_windows.js',
            ]),
        );
    }

    private function viewerHasThreadTag(string $threadId, string $tag, string $identityId): bool
    {
        return isset(
            ViewerTagLookup::threadTags($this->routeServices->pdo(), [$threadId], $tag, $identityId)[$threadId]
        );
    }

    /**
     * @param array<int, mixed> $postIds
     * @return array<string, true>
     */
    private function viewerPostTagsForPosts(array $postIds, string $tag, string $identityId): array
    {
        return ViewerTagLookup::postTags($this->routeServices->pdo(), $postIds, $tag, $identityId);
    }

    private function createdPostIdForThread(string $threadId, string $createdPostId): string
    {
        $createdPostId = trim($createdPostId);
        if ($createdPostId === '') {
            return '';
        }

        $post = ($this->fetchPost)($createdPostId);
        if ($post === null || (string) $post['thread_id'] !== $threadId) {
            return '';
        }

        return $createdPostId;
    }
}
