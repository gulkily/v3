<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Feedback\BacklogClaims;
use ForumRewrite\Feedback\BacklogItemText;
use ForumRewrite\Feedback\BacklogPrompt;
use ForumRewrite\Feedback\BacklogText;
use ForumRewrite\Feedback\FeedbackBacklog;
use ForumRewrite\Feedback\FeedbackItem;
use ForumRewrite\Feedback\FeedbackItemCheck;
use ForumRewrite\Docs\PlatformDocsCatalog;
use ForumRewrite\Plans\OpenCycles;
use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\SourceRepository;

/**
 * Tools → Backlog: the open feedback items in this checkout's
 * docs/feedback/items, sorted and filtered by readable words in the address.
 * The same words give the same list from /backlog.txt and ./v3 feedback list.
 */
final class BacklogPageController
{
    private const SORT_LABELS = ['salient' => 'Salient', 'entered' => 'Entered', 'touched' => 'Touched', 'effort' => 'Effort', 'impact' => 'Impact'];
    private const SHOW_LABELS = ['can-start' => 'Can start', 'untriaged' => 'Untriaged', 'ready' => 'Ready', 'waiting' => 'Waiting on you', 'open' => 'All open'];
    private const KIND_LABELS = ['all' => 'All kinds', 'bug' => 'Bugs', 'feature' => 'Features', 'other' => 'Other'];

    /** Board column => its heading and the workflow it holds. Declined and duplicate items have no column. */
    private const BOARD_COLUMNS = [
        'untriaged' => 'Untriaged', 'ready' => 'Ready', 'planned' => 'Planned',
        'in-progress' => 'In progress', 'blocked' => 'Waiting on you', 'done' => 'Done',
    ];
    /** Open cycle state => the column its card sits in. Parked cycles stay on the Plans view. */
    private const BOARD_CYCLES = [OpenCycles::WAITING => 'blocked', OpenCycles::APPROVED => 'in-progress', OpenCycles::UNKNOWN => 'in-progress'];
    /** Item cards drawn per column; the column's count is always the full one. */
    public const BOARD_CARDS = 12;

    /** What a page needs to sign and send a claim or a release: the signing set the guestbook uses, then the claim script. */
    private const CLAIM_SCRIPTS = [
        '/assets/openpgp_loader.js',
        '/assets/browser_signing.js',
        '/assets/outbox_store.js',
        '/assets/outbox_storage.js',
        '/assets/outbox_compose.js',
        '/assets/outbox_sender.js',
        '/assets/private_site_auth.js',
        '/assets/backlog_claim.js',
    ];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $claimsPosts = null;

    public function __construct(private readonly RouteServices $routeServices, private readonly string $projectRoot) {}

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $viewer as for start(): it only decides where Release is drawn
     */
    public function list(array $query, ?array $viewer = null): string
    {
        $words = FeedbackBacklog::words($query);
        $all = $this->items();
        $open = FeedbackBacklog::select($all, 'open', 'all');
        $claims = $this->claims($all);
        $items = FeedbackBacklog::sort($this->withoutClaimed(FeedbackBacklog::select($all, $words['show'], $words['kind'], $words['q']), $words, $claims), $words['sort'], $words['order']);
        [$viewerId, $viewerIsOperator] = $this->viewer($viewer, $claims);

        $rows = array_map(static fn (FeedbackItem $item): array => [
                'id' => $item->id(),
                'title' => $item->header('Title'),
                'kind' => $item->header('Kind'),
                'workflow' => $item->header('Workflow'),
                'effort' => $item->number('Estimate') !== null ? $item->header('Estimate') : null,
                'impact' => $item->number('Impact') !== null ? $item->header('Impact') : null,
                'touched' => $item->touched(),
                'href' => self::itemHref($item->id()),
                'claim_lines' => BacklogClaims::lines($claims[$item->id()] ?? null),
                'release_post' => BacklogClaims::releasable($claims[$item->id()] ?? null, $viewerId, $viewerIsOperator),
            ], $items);

        return $this->routeServices->renderPageTemplate('backlog.php', [
            'backlogItems' => $rows,
            'backlogOpenCount' => count($open),
            'backlogUnknownWords' => $words['unknown'],
            'backlogVersion' => substr(ReadModelMetadata::repositoryHead($this->projectRoot), 0, 12),
            'backlogSortOptions' => $this->sortOptions($words),
            'backlogShowOptions' => [
                ...$this->options('show', self::SHOW_LABELS, $words),
                // One more word on the Show row, only where claims exist: a switch, so the active link turns it off.
                ...($claims === null ? [] : [[
                    'key' => 'claimed', 'label' => 'Hide claimed', 'is_active' => $words['claimed'] === 'hide',
                    'href' => self::href($words, ['claimed' => $words['claimed'] === 'hide' ? 'show' : 'hide']),
                ]]),
            ],
            'backlogKindOptions' => $this->options('kind', self::KIND_LABELS, $words),
            'backlogSearch' => $words['q'],
            'backlogSearchKeep' => self::keptWords($words),
            'backlogTextHref' => self::href($words, [], '/backlog.txt'),
            'backlogClaimsThread' => $claims === null ? null : SiteProfileRegistry::backlogClaimsThread(),
        // The signing scripts are only needed where a Release button is drawn.
        ], 'Backlog', 'tools', array_filter(array_column($rows, 'release_post')) === [] ? [] : self::CLAIM_SCRIPTS);
    }

    /**
     * /backlog/board: the same items as cards, one column per workflow. An item
     * somebody holds a claim on sits in In progress, whatever its file says. Unparked
     * Railspike cycles come first in their column, oldest first; they have no kind,
     * so a kind filter leaves them out.
     *
     * @param array<string, mixed> $query sort, order and kind, as for list()
     */
    public function board(array $query): string
    {
        // The columns show every workflow and every holder, so show and claimed have no meaning here.
        $words = FeedbackBacklog::words(array_intersect_key($query, ['sort' => 1, 'order' => 1, 'kind' => 1]));
        $all = $this->items();
        $claims = $this->claims($all);
        $columns = array_fill_keys(array_keys(self::BOARD_COLUMNS), []);
        foreach ($all as $item) {
            $workflow = $item->header('Workflow');
            if (!isset($columns[$workflow]) || ($words['kind'] !== 'all' && $item->header('Kind') !== $words['kind'])) {
                continue;
            }
            $columns[!$item->isClosed() && BacklogClaims::isHeld($claims[$item->id()] ?? null) ? 'in-progress' : $workflow][] = $item;
        }

        $cycles = array_fill_keys(array_keys($columns), []);
        foreach ($words['kind'] === 'all' ? $this->openCycles() : [] as $cycle) {
            $key = self::BOARD_CYCLES[$cycle['state']] ?? null;
            if ($key !== null) {
                $cycles[$key][] = [
                    'cycle' => $cycle['cycle'],
                    'step' => $cycle['step'],
                    'updated' => $cycle['updated'],
                    'href' => PlatformDocsCatalog::routeForPath($cycle['path']),
                ];
            }
        }

        $drawn = [];
        foreach ($columns as $key => $items) {
            // Finished work reads best as what finished lately, whatever the open columns are sorted by.
            $items = $key === 'done' ? FeedbackBacklog::sort($items, 'touched', 'newest') : FeedbackBacklog::sort($items, $words['sort'], $words['order']);
            $drawn[] = [
                'key' => $key,
                'label' => self::BOARD_COLUMNS[$key],
                'count' => count($items) + count($cycles[$key]),
                'cycles' => $cycles[$key],
                'more' => max(0, count($items) - self::BOARD_CARDS),
                'more_href' => isset(FeedbackBacklog::SHOWS[$key]) ? self::href($words, ['show' => $key]) : null,
                'cards' => array_map(static fn (FeedbackItem $item): array => [
                    'title' => $item->header('Title'),
                    'href' => self::itemHref($item->id()),
                    'kind' => $item->header('Kind'),
                    'effort' => $item->number('Estimate') !== null ? $item->header('Estimate') : null,
                    'impact' => $item->number('Impact') !== null ? $item->header('Impact') : null,
                    'claim_lines' => $item->isClosed() ? [] : BacklogClaims::lines($claims[$item->id()] ?? null),
                ], array_slice($items, 0, self::BOARD_CARDS)),
            ];
        }

        return $this->routeServices->renderPageTemplate('backlog_board.php', [
            'boardColumns' => $drawn,
            'backlogUnknownWords' => $words['unknown'],
            'backlogVersion' => substr(ReadModelMetadata::repositoryHead($this->projectRoot), 0, 12),
            'backlogSortOptions' => $this->sortOptions($words, '/backlog/board'),
            'backlogKindOptions' => $this->options('kind', self::KIND_LABELS, $words, '/backlog/board'),
        ], 'Backlog board', 'tools');
    }

    /**
     * /backlog/plans: Railspike cycles in this checkout's docs/plans with no Step 4
     * summary or one-shot record, as ./v3 plans open lists them, grouped by their
     * Status: line. Parked ones sit closed under the open groups.
     */
    public function plans(): string
    {
        $groups = [];
        $repository = SourceRepository::fromProjectRoot($this->projectRoot);
        foreach (OpenCycles::GROUPS as $state => $title) {
            $rows = [];
            foreach ($this->openCycles() as $cycle) {
                if ($cycle['state'] !== $state) {
                    continue;
                }
                $rows[] = [
                    'cycle' => $cycle['cycle'],
                    'step' => $cycle['step'],
                    'updated' => $cycle['updated'],
                    'status' => $cycle['status'],
                    // The name opens the file on GitHub (its pencil edits it); View opens the site's copy.
                    'href' => self::planHref($repository, $cycle['path']),
                    'view_href' => BacklogItemText::githubHref($repository, $cycle['path']) === null ? null : PlatformDocsCatalog::routeForPath($cycle['path']),
                ];
            }
            if ($rows !== []) {
                $groups[] = ['state' => $state, 'title' => $title, 'rows' => $rows];
            }
        }

        return $this->routeServices->renderPageTemplate('backlog_plans.php', [
            'planGroups' => $groups,
            'planCanEdit' => $repository !== null && str_starts_with($repository, 'https://github.com/'),
            'backlogVersion' => substr(ReadModelMetadata::repositoryHead($this->projectRoot), 0, 12),
        ], 'Plans in progress', 'tools');
    }

    /** Where a cycle's name goes: its latest step on GitHub, or the site's copy when the repository is not known. */
    private static function planHref(?string $repository, string $path): ?string
    {
        return BacklogItemText::githubHref($repository, $path) ?? PlatformDocsCatalog::routeForPath($path);
    }

    /** /backlog/plans.txt: the same list as ./v3 plans open --text. */
    public function plansText(): string
    {
        return OpenCycles::render($this->openCycles(), true);
    }

    /** @return list<array{cycle:string,step:int,state:string,status:string,path:string,updated:string,branch:string}> */
    private function openCycles(): array
    {
        return OpenCycles::cached($this->projectRoot, ReadModelMetadata::repositoryHead($this->projectRoot));
    }

    /** An item's own page. */
    public static function itemHref(string $id): string
    {
        return '/backlog/' . rawurlencode($id);
    }

    /**
     * /backlog/<ID>: one item, open or closed, as a page. Null when no loaded
     * item has that ID (an unknown ID, or a file that fails the check).
     *
     * @param array<string, mixed>|null $viewer as for start(): it only decides where Release and Close are drawn
     */
    public function item(string $id, ?array $viewer = null): ?string
    {
        $all = $this->items();
        $item = self::find($all, $id);
        if ($item === null) {
            return null;
        }
        $claims = $this->claims($all);
        [$viewerId, $viewerIsOperator] = $this->viewer($viewer, $claims);
        $repository = SourceRepository::fromProjectRoot($this->projectRoot);
        $knownIds = array_fill_keys(array_map(static fn (FeedbackItem $other): string => $other->id(), $all), true);
        unset($knownIds[$item->id()]);
        $text = fn (string $label): ?string => trim($item->section($label)) === '' ? null
            : BacklogItemText::html($item->section($label), $this->projectRoot, $knownIds, $repository);
        $values = [];
        foreach (['Kind' => 'Kind', 'Created' => 'Created', 'Touched' => 'Touched', 'Estimate' => 'Effort', 'Impact' => 'Impact', 'Evidence' => 'Evidence', 'Aliases' => 'Aliases', 'Duplicate-Of' => 'Duplicate of', 'Superseded-By' => 'Superseded by'] as $header => $label) {
            $value = $header === 'Touched' ? $item->touched() : $item->header($header);
            if ($value === '' || ($header === 'Touched' && $value === $item->header('Created'))) {
                continue;
            }
            $target = in_array($header, ['Duplicate-Of', 'Superseded-By'], true) && isset($knownIds[$value]) ? self::itemHref($value) : null;
            $values[] = ['label' => $label, 'value' => $value, 'href' => $target];
        }
        $claim = $claims[$item->id()] ?? null;
        $release = BacklogClaims::releasable($claim, $viewerId, $viewerIsOperator);
        // Where the board shows In progress or Waiting on you.
        $canClose = $viewerIsOperator && !$item->isClosed()
            && (in_array($item->header('Workflow'), ['in-progress', 'blocked'], true) || BacklogClaims::isHeld($claim));

        return $this->routeServices->renderPageTemplate('backlog_item.php', [
            'backlogItem' => [
                'id' => $item->id(),
                'title' => $item->header('Title'),
                'workflow' => $item->header('Workflow'),
                'values' => $values,
                'request' => $text('Request'),
                'done_when' => $text('Done when'),
                'sources' => BacklogItemText::sources($item->section('Sources')),
                'notes' => $text('Notes'),
                'start_href' => $item->isClosed() ? null : self::startHref([$item->id()], BacklogPrompt::MODES[0]),
                'text_href' => self::itemHref($item->id()) . '.txt',
                'github_href' => BacklogItemText::githubHref($repository, 'docs/feedback/items/' . $item->id() . '.txt'),
                'claim_lines' => BacklogClaims::lines($claim),
                'release_post' => $release,
                'can_close' => $canClose,
            ],
            'backlogClaimsThread' => $claims === null ? null : SiteProfileRegistry::backlogClaimsThread(),
        ], $item->header('Title'), 'tools', $release === null && !$canClose ? [] : self::CLAIM_SCRIPTS);
    }

    /** /backlog/<ID>.txt: the item file's bytes, or null as for item(). */
    public function itemText(string $id): ?string
    {
        $item = self::find($this->items(), $id);
        $contents = $item === null ? false : @file_get_contents($item->path);

        return $contents === false ? null : $contents;
    }

    /** @param list<FeedbackItem> $items */
    private static function find(array $items, string $id): ?FeedbackItem
    {
        foreach ($items as $item) {
            if ($item->id() === $id) {
                return $item;
            }
        }

        return null;
    }

    /**
     * The tidy address for a start request, when the request is not already in
     * that form. A plain form sends items[]=A&items[]=B; the page lives at
     * ?items=A,B, with the mode named only when it is not the default (the agent decides).
     *
     * @param array<string, mixed> $query
     */
    public static function startRedirect(array $query, string $requestUri, string $path = '/backlog/start'): ?string
    {
        $ids = BacklogPrompt::ids($query['items'] ?? null);
        if ($ids === []) {
            return '/backlog';
        }
        $tidy = self::startHref($ids, BacklogPrompt::mode($query['mode'] ?? null), $path);
        return $requestUri === $tidy ? null : $tidy;
    }

    /** @param list<string> $ids */
    public static function startHref(array $ids, string $mode, string $path = '/backlog/start'): string
    {
        return $path . '?items=' . implode(',', $ids) . ($mode === BacklogPrompt::MODES[0] ? '' : '&mode=' . $mode);
    }

    /**
     * @param array<string, mixed> $query a tidy start request: at least one ID-shaped word
     * @param array<string, mixed>|null $viewer the viewer the thread page would recognise (session, else identity hint);
     *     it only decides whether a Claim form is drawn, since the claim itself is a signed post
     */
    public function start(array $query, ?array $viewer = null): string
    {
        $ids = BacklogPrompt::ids($query['items'] ?? null);
        $mode = BacklogPrompt::mode($query['mode'] ?? null);
        $all = $this->items();
        $picked = BacklogPrompt::pick($all, $ids);
        $openIds = array_map(static fn (FeedbackItem $item): string => $item->id(), $picked['items']);
        $claims = $this->claims($all);
        [$viewerId, $viewerIsOperator] = $this->viewer($viewer, $claims);
        $modes = [];
        foreach (['auto' => 'Agent decides', 'one-shot' => 'One-shot', 'staged' => 'Staged cycle'] as $key => $label) {
            $modes[] = ['key' => $key, 'label' => $label, 'href' => self::startHref($ids, $key), 'is_active' => $mode === $key];
        }

        return $this->routeServices->renderPageTemplate('backlog_start.php', [
            'backlogStartItems' => array_map(static fn (FeedbackItem $item): array => [
                'id' => $item->id(),
                'href' => self::itemHref($item->id()),
                'title' => $item->header('Title'),
                'claim' => $claims[$item->id()] ?? null,
                'release_post' => BacklogClaims::releasable($claims[$item->id()] ?? null, $viewerId, $viewerIsOperator),
            ], $picked['items']),
            // Null on a site with no claims thread: the page then says nothing about claims.
            'backlogClaimsThread' => $claims === null ? null : SiteProfileRegistry::backlogClaimsThread(),
            'backlogViewerId' => $viewerId,
            'backlogStartUnknown' => $picked['unknown'],
            'backlogStartClosed' => $picked['closed'],
            'backlogStartModes' => $modes,
            'backlogStartPrompt' => $picked['items'] === [] ? null : [
                'id' => 'backlog-start',
                'label' => 'Prompt',
                'text' => BacklogPrompt::build($picked['items'], $mode, SourceRepository::fromProjectRoot($this->projectRoot), $this->claimsAddress($claims, $openIds)),
            ],
            'backlogStartTextHref' => $openIds === [] ? null : self::startHref($openIds, $mode, '/backlog/start.txt'),
        ], 'Start', 'tools', $claims === null ? [] : self::CLAIM_SCRIPTS);
    }

    /**
     * /backlog.txt: the list as Key: value text, byte for byte what
     * ./v3 feedback list prints for the same words.
     *
     * @param array<string, mixed> $query
     */
    public function listText(array $query): string
    {
        $words = FeedbackBacklog::words($query);
        $all = $this->items();
        $claims = $this->claims($all);
        $items = FeedbackBacklog::sort($this->withoutClaimed(FeedbackBacklog::select($all, $words['show'], $words['kind'], $words['q']), $words, $claims), $words['sort'], $words['order']);
        return BacklogText::render($items, $words, ReadModelMetadata::repositoryHead($this->projectRoot), $claims);
    }

    /**
     * /backlog/start.txt: the prompt for the named items, as ./v3 feedback
     * start prints it. Items left out are named in the X-Left-Out header.
     *
     * @param array<string, mixed> $query
     * @return array{status: int, text: string, headers: list<string>}
     */
    public function startText(array $query): array
    {
        $ids = BacklogPrompt::ids($query['items'] ?? null);
        $mode = $query['mode'] ?? BacklogPrompt::MODES[0];
        if ($ids === [] || !is_string($mode) || !in_array($mode, BacklogPrompt::MODES, true)) {
            return ['status' => 400, 'text' => "Name at least one item and, to set it, the mode (auto, one-shot or staged; auto lets the agent choose):\n/backlog/start.txt?items=PF-YYYYMMDD-F01,PF-YYYYMMDD-B02&mode=staged\nThe list is at /backlog.txt.\n", 'headers' => []];
        }
        $all = $this->items();
        $picked = BacklogPrompt::pick($all, $ids);
        $leftOut = array_merge($picked['unknown'], $picked['closed']);
        $headers = $leftOut === [] ? [] : ['X-Left-Out: ' . implode(',', $leftOut)];
        if ($picked['items'] === []) {
            return ['status' => 404, 'text' => "Nothing to start: no open item among " . implode(', ', $ids) . ".\nThe list is at /backlog.txt.\n", 'headers' => $headers];
        }
        // Held items are named, as left-out ones are, and the prompt is returned all the same.
        $claims = $this->claims($all);
        $openIds = array_map(static fn (FeedbackItem $item): string => $item->id(), $picked['items']);
        $held = [];
        foreach ($openIds as $id) {
            if (BacklogClaims::isHeld($claims[$id] ?? null)) {
                $held[] = $id . ' by ' . preg_replace('/[^\x20-\x7E]|[,;]/', '?', $claims[$id]['holder']['name']) . ' since ' . $claims[$id]['holder']['since'];
            }
        }
        if ($held !== []) {
            $headers[] = 'X-Claimed: ' . implode(', ', $held);
        }
        return ['status' => 200, 'text' => BacklogPrompt::build($picked['items'], $mode, SourceRepository::fromProjectRoot($this->projectRoot), $this->claimsAddress($claims, $openIds)), 'headers' => $headers];
    }

    /**
     * /backlog/claims.txt?items=A,B: who holds the named open items.
     *
     * @param array<string, mixed> $query
     * @return array{status: int, text: string, headers: list<string>}
     */
    public function claimsText(array $query): array
    {
        $all = $this->items();
        $claims = $this->claims($all);
        $threadId = SiteProfileRegistry::backlogClaimsThread();
        if ($claims === null || $threadId === null) {
            return ['status' => 404, 'text' => "This site keeps no backlog claims. Look for a branch or pull request that names the item instead.\nThe list is at /backlog.txt.\n", 'headers' => []];
        }
        $ids = BacklogPrompt::ids($query['items'] ?? null);
        if ($ids === []) {
            return ['status' => 400, 'text' => "Name at least one item:\n/backlog/claims.txt?items=PF-YYYYMMDD-F01,PF-YYYYMMDD-B02\nThe list, with every item's claim, is at /backlog.txt.\n", 'headers' => []];
        }
        $picked = BacklogPrompt::pick($all, $ids);
        $leftOut = array_merge($picked['unknown'], $picked['closed']);

        return [
            'status' => 200,
            'text' => BacklogText::claims(array_map(static fn (FeedbackItem $item): string => $item->id(), $picked['items']), $claims, $threadId),
            'headers' => $leftOut === [] ? [] : ['X-Left-Out: ' . implode(',', $leftOut)],
        ];
    }

    /**
     * The address a prompt names for these items' claims, or null where there is none to name.
     *
     * @param array<string, array<string, mixed>>|null $claims
     * @param list<string> $ids
     */
    private function claimsAddress(?array $claims, array $ids): ?string
    {
        return $claims === null || $ids === [] ? null : \ForumRewrite\View\TemplateRenderer::requestOrigin() . '/backlog/claims.txt?items=' . implode(',', $ids);
    }

    /**
     * Who holds what, read from the site's claims thread now. Null when the site
     * names no claims thread: the backlog then shows and prints nothing about
     * claims. A named thread that does not exist yet gives no claims.
     *
     * @param list<FeedbackItem> $items
     * @return array<string, array<string, mixed>>|null
     */
    public function claims(array $items): ?array
    {
        if (SiteProfileRegistry::backlogClaimsThread() === null) {
            return null;
        }

        return BacklogClaims::fromPosts($this->claimsPosts(), $items, time(), $this->isOperator(...));
    }

    /** @return array<int, array<string, mixed>> the claims thread's replies, read once per request; none without a thread */
    private function claimsPosts(): array
    {
        if ($this->claimsPosts !== null) {
            return $this->claimsPosts;
        }
        $threadId = SiteProfileRegistry::backlogClaimsThread();
        $pdo = $threadId === null ? null : $this->routeServices->pdo();
        $thread = $pdo === null ? null : ThreadRepository::byId($pdo, $threadId);

        return $this->claimsPosts = $thread === null || ($thread['retracted_at'] ?? null) !== null
            ? [] : ThreadRepository::replyPostsByThreadId($pdo, $threadId);
    }

    private function isOperator(string $identityId): bool
    {
        return \ForumRewrite\Security\ApprovalPolicy::isActiveOperator($this->routeServices->repositoryRoot(), $identityId);
    }

    /**
     * The viewer's identity and whether they are an operator, for drawing Claim
     * and Release. Nobody on a site with no claims thread.
     *
     * @param array<string, mixed>|null $viewer
     * @param array<string, array<string, mixed>>|null $claims
     * @return array{0: string, 1: bool}
     */
    private function viewer(?array $viewer, ?array $claims): array
    {
        $identity = $claims === null ? '' : (string) ($viewer['identity_id'] ?? '');

        return [$identity, $identity !== '' && $this->isOperator($identity)];
    }

    /**
     * @param list<FeedbackItem> $items
     * @param array<string, mixed> $words
     * @param array<string, array<string, mixed>>|null $claims
     * @return list<FeedbackItem>
     */
    private function withoutClaimed(array $items, array $words, ?array $claims): array
    {
        if ($claims === null || $words['claimed'] !== 'hide') {
            return $items;
        }

        return array_values(array_filter($items, static fn (FeedbackItem $item): bool => !BacklogClaims::isHeld($claims[$item->id()] ?? null)));
    }

    /** @return list<FeedbackItem> the checkout's items; one an operator closed on the site reads done before its file does */
    public function items(): array
    {
        $closed = BacklogClaims::closedIds($this->claimsPosts(), $this->isOperator(...));

        return array_map(
            static fn (FeedbackItem $item): FeedbackItem => isset($closed[$item->id()]) && !$item->isClosed() ? $item->withWorkflow('done') : $item,
            self::load($this->projectRoot),
        );
    }

    /** @return list<FeedbackItem> items that pass the check; a checkout with no items folder gives none */
    public static function load(string $projectRoot): array
    {
        $directory = $projectRoot . '/docs/feedback/items';
        return is_dir($directory) ? FeedbackItemCheck::run($directory)->items : [];
    }

    /**
     * The address for these words, leaving out every word at its default.
     *
     * @param array<string, mixed> $words
     * @param array<string, string> $change
     */
    public static function href(array $words, array $change = [], string $path = '/backlog'): string
    {
        $query = [];
        foreach (FeedbackBacklog::DEFAULTS as $name => $default) {
            $value = $change[$name] ?? $words[$name] ?? $default;
            if ($value !== $default) {
                $query[] = $name . '=' . rawurlencode((string) $value);
            }
        }
        return $path . ($query === [] ? '' : '?' . implode('&', $query));
    }

    /**
     * The words other than q that are not at their default, for the search form's hidden fields,
     * so a search keeps the sort and filters in use.
     *
     * @param array<string, mixed> $words
     * @return array<string, string>
     */
    private static function keptWords(array $words): array
    {
        $kept = [];
        foreach (FeedbackBacklog::DEFAULTS as $name => $default) {
            if ($name !== 'q' && ($words[$name] ?? $default) !== $default) {
                $kept[$name] = (string) $words[$name];
            }
        }
        return $kept;
    }

    /**
     * A sort link switches to that sort in its first direction (order=newest). The active sort's link reverses it.
     *
     * @param array<string, mixed> $words
     * @return list<array{key: string, label: string, href: string, is_active: bool, order: string}>
     */
    private function sortOptions(array $words, string $path = '/backlog'): array
    {
        $options = [];
        foreach (self::SORT_LABELS as $key => $label) {
            $active = $words['sort'] === $key;
            $options[] = [
                'key' => $key,
                'label' => $label,
                'href' => self::href($words, ['sort' => $key, 'order' => $active && $words['order'] === 'newest' ? 'oldest' : 'newest'], $path),
                'is_active' => $active,
                'order' => $active ? (string) $words['order'] : 'newest',
            ];
        }
        return $options;
    }

    /**
     * @param array<string, string> $labels
     * @param array<string, mixed> $words
     * @return list<array{key: string, label: string, href: string, is_active: bool}>
     */
    private function options(string $name, array $labels, array $words, string $path = '/backlog'): array
    {
        $options = [];
        // A workflow word outside the labelled ones (planned, in-progress, blocked) still gets a link while it is active.
        if (!isset($labels[$words[$name]])) {
            $labels[(string) $words[$name]] = ucfirst(str_replace('-', ' ', (string) $words[$name]));
        }
        foreach ($labels as $key => $label) {
            $options[] = ['key' => $key, 'label' => $label, 'href' => self::href($words, [$name => $key], $path), 'is_active' => $words[$name] === $key];
        }
        return $options;
    }
}
