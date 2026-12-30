<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Feedback\BacklogClaims;
use ForumRewrite\Feedback\FeedbackBacklog;
use ForumRewrite\Http\BacklogPageController;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Write\LocalWriteService;

/**
 * Tools → Backlog reads the checkout's own docs/feedback/items, so these tests
 * run against the real items and assert only what holds for any set of them.
 */
final class BacklogPageTest
{
    public function testFlagOffHidesThePageAndItsToolsEntry(): void
    {
        $this->withSite(false, function (Application $application): void {
            assertStringContains('Not Found', $this->render($application, '/backlog'));
            assertStringNotContains('href="/backlog"', $this->render($application, '/tools/'));
            assertStringContains('Not Found', $this->render($application, '/backlog/plans'));
            assertStringContains('Not Found', $this->render($application, '/backlog/board'));
        });
    }

    public function testSignedOutVisitorSeesTheDefaultList(): void
    {
        $this->withSite(true, function (Application $application): void {
            assertStringContains('href="/backlog"', $this->render($application, '/tools/'), 'Tools links to the backlog.');
            $html = $this->render($application, '/backlog');
            $items = BacklogPageController::load(dirname(__DIR__));
            $shown = FeedbackBacklog::sort(FeedbackBacklog::select($items, 'can-start', 'all'), 'salient', 'newest');
            assertTrue(count($shown) > 0);
            assertStringContains(count($shown) . ' of ' . count(FeedbackBacklog::select($items, 'open', 'all')) . ' open', $html);
            assertSame(count($shown), substr_count($html, 'class="backlog-row"'));
            assertTrue(strpos($html, $shown[0]->id()) < strpos($html, $shown[1]->id()), 'Rows follow the shared order.');
            assertStringContains('/assets/backlog.', $html, 'The page carries its own stylesheet.');
            assertStringContains('aria-current="true">Salient<span class="visually-hidden">, highest first</span>', $html);
            assertStringContains('aria-current="true">Can start</a>', $html);
            assertStringNotContains('data-workflow="blocked"', $html);
            assertStringNotContains('data-workflow="done"', $html);
        });
    }

    public function testBoardPutsEveryItemInItsWorkflowColumn(): void
    {
        $this->withSite(true, function (Application $application): void {
            assertStringContains('href="/backlog/board">Board</a>', $this->render($application, '/backlog'), 'The list links to the board.');
            $items = BacklogPageController::load(dirname(__DIR__));
            $html = $this->render($application, '/backlog/board');
            assertStringContains('aria-current="true">Board</a>', $html);
            $cycles = ['blocked' => [], 'in-progress' => []];
            foreach (\ForumRewrite\Plans\OpenCycles::scan(dirname(__DIR__)) as $cycle) {
                if ($cycle['state'] !== 'parked') {
                    $cycles[$cycle['state'] === 'waiting' ? 'blocked' : 'in-progress'][] = $cycle['cycle'];
                    $route = \ForumRewrite\Docs\PlatformDocsCatalog::routeForPath($cycle['path']);
                    assertStringContains('<a class="backlog-row__title" href="' . $route . '">' . $cycle['cycle'] . '</a>', $html, 'A cycle opens the site copy of its latest step.');
                    assertSame($route, \ForumRewrite\Docs\PlatformDocsCatalog::resolveLink('/' . $cycle['path'], null, dirname(__DIR__)), 'Platform Docs has the file.');
                }
            }
            assertStringNotContains('github.com', substr($html, (int) strpos($html, 'class="backlog-board"')), 'Nothing on the board leaves for GitHub.');
            foreach (['untriaged', 'ready', 'planned', 'in-progress', 'blocked', 'done'] as $workflow) {
                $expected = array_values(array_filter($items, static fn ($item): bool => $item->header('Workflow') === $workflow));
                $column = $this->boardColumn($html, $workflow);
                preg_match_all('/data-cycle="([^"]+)"/', $column, $shown);
                assertSame($cycles[$workflow] ?? [], $shown[1], 'Unparked cycles, oldest first: ' . $workflow);
                assertStringContains('data-column-count>' . (count($expected) + count($shown[1])) . '</span>', $column, 'The full count: ' . $workflow);
                assertSame(min(count($expected), BacklogPageController::BOARD_CARDS) + count($shown[1]), substr_count($column, 'class="card backlog-board__card"'));
            }
            $untriaged = FeedbackBacklog::sort(FeedbackBacklog::select($items, 'untriaged', 'bug'), 'effort', 'newest');
            $bugs = $this->render($application, '/backlog/board?sort=effort&kind=bug');
            assertStringNotContains('data-cycle=', $bugs, 'A cycle has no kind.');
            $column = $this->boardColumn($bugs, 'untriaged');
            assertStringContains('data-column-count>' . count($untriaged) . '</span>', $column);
            preg_match_all('#href="/backlog/(PF-[^"]+)"#', $column, $ids);
            assertSame(array_map(static fn ($item): string => $item->id(), array_slice($untriaged, 0, BacklogPageController::BOARD_CARDS)), $ids[1], 'Cards follow the shared order.');
            if (count($untriaged) > BacklogPageController::BOARD_CARDS) {
                assertStringContains('href="/backlog?sort=effort&amp;show=untriaged&amp;kind=bug">' . (count($untriaged) - BacklogPageController::BOARD_CARDS) . ' more</a>', $column, 'The rest open in the list.');
            }
            assertStringContains('href="/backlog/board?sort=impact&amp;kind=bug"', $bugs, 'Sort links stay on the board.');
            assertStringContains('Not understood, so the default is shown: kind=&lt;b&gt;', $this->render($application, '/backlog/board?kind=<b>'));
        });
    }

    public function testBoardShowsAHeldItemInProgress(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            $before = $this->render($application(), '/backlog/board?sort=entered');
            $this->reply($service, $thread, 'claim: ' . $ids[0], self::MEMBER);
            $html = $this->render($application(), '/backlog/board?sort=entered');
            $count = static fn (string $column): int => (int) preg_replace('/.*data-column-count>(\d+)<.*/s', '$1', $column);
            assertSame($count($this->boardColumn($before, 'in-progress')) + 1, $count($this->boardColumn($html, 'in-progress')));
            assertStringContains('Claimed by ', $this->boardColumn($html, 'in-progress'));
        });
    }

    private function boardColumn(string $html, string $key): string
    {
        assertSame(1, preg_match('#<section class="backlog-board__column" data-column="' . $key . '".*?</section>#s', $html, $match), 'One column: ' . $key);

        return $match[0];
    }

    public function testPlansViewListsUnfinishedCyclesFromThisCheckout(): void
    {
        $this->withSite(true, function (Application $application): void {
            assertStringContains('href="/backlog/plans">Plans</a>', $this->render($application, '/backlog'), 'The item list links to the plans view.');
            $cycles = \ForumRewrite\Plans\OpenCycles::scan(dirname(__DIR__));
            $html = $this->render($application, '/backlog/plans');
            assertStringContains('aria-current="true">Plans</a>', $html);
            assertStringContains('/assets/backlog.', $html);
            assertSame(count($cycles), substr_count($html, 'class="backlog-row"'), 'One row per open cycle.');
            $parked = array_values(array_filter($cycles, static fn (array $c): bool => $c['state'] === 'parked'));
            if ($parked !== []) {
                assertStringContains('<summary>Parked (' . count($parked) . ')</summary>', $html, 'Parked cycles sit in a closed group.');
            }
            $first = $cycles[0] ?? null;
            if ($first !== null) {
                assertStringContains('href="' . \ForumRewrite\Docs\PlatformDocsCatalog::routeForPath($first['path']) . '"', $html, 'A cycle links to the site copy of its latest step.');
            }
            $repository = \ForumRewrite\Support\SourceRepository::fromProjectRoot(dirname(__DIR__));
            if ($first !== null && $repository !== null && str_starts_with($repository, 'https://github.com/')) {
                $blob = \ForumRewrite\Feedback\BacklogItemText::githubHref($repository, $first['path']);
                assertStringContains('<a class="backlog-row__title" href="' . $blob . '">' . $first['cycle'] . '</a>', $html, 'The name opens the file on GitHub.');
                assertStringContains('href="' . \ForumRewrite\Docs\PlatformDocsCatalog::routeForPath($first['path']) . '">View</a>', $html, 'View opens the site copy.');
                assertStringNotContains('>Edit</a>', $html);
                assertTrue(strpos($html, '<h2 class="backlog-plans__heading">Closing a plan</h2>') > strpos($html, 'class="backlog-row"'), 'How to close a plan sits in its own card after the list.');
                assertStringContains('<code>closed: &lt;reason&gt;</code>', $html);
            }
            $text = $this->raw($application, '/backlog/plans.txt');
            assertStringContains(count($cycles) . ' open cycles, oldest first', $text);
            assertStringContains('/backlog/plans.txt', $this->raw($application, '/llms.txt'));
        });
    }

    public function testSortAndFilterLinksUseReadableWords(): void
    {
        $this->withSite(true, function (Application $application): void {
            $html = $this->render($application, '/backlog');
            assertStringContains('href="/backlog?order=oldest"', $html, 'The active sort flips its order.');
            assertStringContains('href="/backlog?sort=effort"', $html);
            assertStringContains('href="/backlog?show=waiting"', $html);
            assertStringContains('href="/backlog?kind=bug"', $html);
            assertStringContains('href="/backlog.txt"', $html);

            $bugs = $this->render($application, '/backlog?sort=effort&order=oldest&show=waiting&kind=bug');
            assertStringContains('href="/backlog?sort=effort&amp;show=waiting&amp;kind=bug"', $bugs, 'Effort flips back to newest; other words stay.');
            assertStringContains('href="/backlog?sort=impact&amp;show=waiting&amp;kind=bug"', $bugs, 'Another sort starts newest first.');
            assertStringContains('href="/backlog?sort=effort&amp;order=oldest&amp;kind=bug"', $bugs, 'Can start drops the show word.');
            assertStringContains('aria-current="true">Effort<span class="visually-hidden">, highest first</span>', $bugs, 'Flipped effort says highest first.');
            assertStringContains('aria-current="true">Waiting on you</a>', $bugs);
            assertStringNotContains('data-workflow="untriaged"', $bugs);
            preg_match_all('/href="(\/backlog[^"]*)"/', $bugs, $links);
            foreach ($links[1] as $link) {
                assertSame(1, preg_match('/^\/backlog(\.txt|\/board|\/plans|\/PF-\d{8}-[FBO]\d{2,})?(\?[a-z=&;-]+)?$/', $link), 'Readable words, another view or an item page only: ' . $link);
            }
        });
    }

    public function testSearchBoxKeepsTheOtherWordsAndLinksKeepTheSearch(): void
    {
        $this->withSite(true, function (Application $application): void {
            $html = $this->render($application, '/backlog');
            assertStringContains('<form class="board-toolbar backlog-search" action="/backlog" method="get" role="search">', $html);
            assertStringContains('name="q" value=""', $html);
            assertStringNotContains('type="hidden" name="sort"', $html, 'Words at their default are not carried.');

            $items = BacklogPageController::load(dirname(__DIR__));
            $open = FeedbackBacklog::select($items, 'open', 'all');
            $target = $open[0];
            $found = $this->render($application, '/backlog?show=open&sort=entered&q=' . rawurlencode(strtolower($target->id())));
            assertSame(1, substr_count($found, 'class="backlog-row"'), 'An ID finds its one item.');
            assertStringContains('>' . htmlspecialchars($target->header('Title'), ENT_QUOTES) . '</label>', $found);
            assertStringContains('1 of ' . count($open) . ' open', $found);
            assertStringContains('<input type="hidden" name="sort" value="entered">', $found);
            assertStringContains('<input type="hidden" name="show" value="open">', $found);
            assertStringContains('href="/backlog?sort=entered&amp;show=open&amp;kind=bug&amp;q=' . rawurlencode(strtolower($target->id())) . '"', $found, 'Filter links keep the search.');
            assertStringContains('href="/backlog.txt?sort=entered&amp;show=open&amp;q=', $found);

            $escaped = $this->render($application, '/backlog?q=' . rawurlencode('<b>zzqx'));
            assertStringContains('value="&lt;b&gt;zzqx"', $escaped);
            assertStringNotContains('<b>zzqx', $escaped);
            assertStringContains('Nothing here.', $escaped);
        });
    }

    public function testUnknownWordsFallBackWithANotice(): void
    {
        $this->withSite(true, function (Application $application): void {
            $html = $this->render($application, '/backlog?sort=sideways&show=<b>');
            assertStringContains('Not understood, so the default is shown: sort=sideways, show=&lt;b&gt;', $html);
            assertStringContains('aria-current="true">Salient', $html);
            assertStringNotContains('<b>', $html);

            $planned = $this->render($application, '/backlog?show=planned&kind=other');
            assertStringContains('aria-current="true">Planned</a>', $planned, 'A workflow word without a standing link shows while active.');
        });
    }

    public function testStartPageShowsThePromptForThePickedItems(): void
    {
        $this->withSite(true, function (Application $application): void {
            $items = BacklogPageController::load(dirname(__DIR__));
            $open = FeedbackBacklog::select($items, 'can-start', 'all');
            $closed = array_values(array_filter($items, static fn ($item): bool => $item->isClosed()));
            [$a, $b] = [$open[0]->id(), $open[1]->id()];

            $list = $this->render($application, '/backlog');
            assertStringContains('<form class="backlog-form" method="get" action="/backlog/start"', $list);
            assertStringContains('type="checkbox" name="items[]" value="' . $a . '"', $list);
            assertStringContains('<button type="submit">Start</button>', $list);

            $one = $this->render($application, '/backlog/start?items=' . $a);
            assertStringContains('Please work on this v3 backlog item as one Railspike cycle, one-shot or staged as AGENTS.md says.', $one);
            assertStringContains('- docs/feedback/items/' . $a . '.txt', $one);
            assertStringContains(htmlspecialchars(\ForumRewrite\Feedback\BacklogPrompt::ACCESS), $one, 'The prompt asks for a clone and a pull request, not patch files.');
            assertStringNotContains('belong in one pull request', $one, 'One item: nothing to group.');
            assertStringContains('aria-current="true">Agent decides</a>', $one, 'The agent decides by default.');
            assertSame(true, strpos($one, '>Agent decides</a>') < strpos($one, '>One-shot</a>') && strpos($one, '>One-shot</a>') < strpos($one, '>Staged cycle</a>'), 'Agent decides, One-shot, Staged cycle, in that order.');
            assertStringContains('href="/backlog/start?items=' . $a . '&amp;mode=one-shot"', $one);
            assertStringContains('href="/backlog/start?items=' . $a . '&amp;mode=staged"', $one);

            $oneShot = $this->render($application, '/backlog/start?items=' . $a . '&mode=one-shot');
            assertStringContains('Please work on this v3 backlog item as one Railspike one-shot cycle.', $oneShot, 'An explicit one-shot address still works.');
            assertStringContains('aria-current="true">One-shot</a>', $oneShot);
            assertStringContains('href="/backlog/start?items=' . $a . '"', $oneShot, 'Agent decides links to the address without a mode.');
            assertStringContains('href="/backlog/start.txt?items=' . $a . '"', $one);
            assertStringContains('class="copy-prompt"', $one, 'The shared prompt partial with Copy.');

            $two = $this->render($application, '/backlog/start?items=' . $a . ',' . $b . '&mode=staged');
            assertStringContains('Please work on these 2 v3 backlog items together as one staged Railspike cycle.', $two);
            assertStringContains(htmlspecialchars(\ForumRewrite\Feedback\BacklogPrompt::TOGETHER), $two, 'Several items: say so before building if they do not belong together.');
            assertStringContains('aria-current="true">Staged cycle</a>', $two);
            exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && ./v3 feedback start ' . $a . ' ' . $b . ' --mode=staged 2>/dev/null', $command);
            assertStringContains(htmlspecialchars(implode("\n", $command)), $two, 'The page and the command give the same prompt.');

            $mixed = $this->render($application, '/backlog/start?items=' . $a . ',' . $closed[0]->id() . ',PF-00000000-F99');
            assertStringContains('Left out, already closed: ' . $closed[0]->id(), $mixed);
            assertStringContains('Left out, no such item: PF-00000000-F99', $mixed);
            assertStringContains('Please work on this v3 backlog item', $mixed);
            assertStringContains('href="/backlog/start.txt?items=' . $a . '"', $mixed, 'The text link names only what starts.');

            $none = $this->render($application, '/backlog/start?items=' . $closed[0]->id());
            assertStringContains('Nothing to start.', $none);
            assertStringNotContains('class="copy-prompt', $none);
        });
    }

    public function testItemPageShowsTheFileAsAPage(): void
    {
        $this->withSite(true, function (Application $application): void {
            $items = BacklogPageController::load(dirname(__DIR__));
            $open = array_values(array_filter(FeedbackBacklog::select($items, 'can-start', 'all'), static fn ($item): bool => trim($item->section('Notes')) !== '' && $item->sources !== []));
            $closed = array_values(array_filter($items, static fn ($item): bool => $item->isClosed()));
            $item = $open[0];
            $id = $item->id();

            $list = $this->render($application, '/backlog');
            assertStringContains('<a class="backlog-row__id" href="/backlog/' . $open[0]->id() . '">', $list, 'The ID links to the item page.');
            assertStringNotContains('/blob/main/docs/feedback/items/', $list, 'Not to GitHub.');

            $html = $this->render($application, '/backlog/' . $id);
            assertStringContains('<h1 class="backlog-item__title">' . htmlspecialchars($item->header('Title'), ENT_QUOTES) . '</h1>', $html);
            assertStringContains('<title>' . htmlspecialchars($item->header('Title'), ENT_QUOTES), $html, 'The tab names the item.');
            assertStringContains('/assets/backlog.', $html);
            assertStringContains('<dt>Kind</dt><dd>' . $item->header('Kind') . '</dd>', $html);
            assertStringContains('<h2 class="backlog-item__heading">Request</h2>', $html);
            assertStringContains('<h2 class="backlog-item__heading">Notes</h2>', $html);
            assertStringContains('<a href="' . htmlspecialchars($item->sources[0], ENT_QUOTES) . '">', $html, 'Sources are links.');
            assertStringContains('href="/backlog/' . $id . '.txt"', $html);
            assertStringContains('<form class="backlog-start-bar" method="get" action="/backlog/start"', $html);
            assertStringContains('name="items" value="' . $id . '"', $html, 'Start sends the tidy start address.');
            assertSame(1, substr_count($html, '<h1'), 'One heading for the page.');

            $done = $this->render($application, '/backlog/' . $closed[0]->id());
            assertStringContains('<span class="chip backlog-chip">' . $closed[0]->header('Workflow') . '</span>', $done, 'A closed item has a page too.');
            assertStringNotContains('action="/backlog/start"', $done, 'No Start for a closed item.');
        });
    }

    public function testItemTextIsTheFileAndUnknownItemsAreNotFound(): void
    {
        $this->withSite(true, function (Application $application): void {
            $item = BacklogPageController::load(dirname(__DIR__))[0];
            assertSame(file_get_contents($item->path), $this->raw($application, '/backlog/' . $item->id() . '.txt'));
            assertStringContains('Not Found', $this->render($application, '/backlog/PF-20000101-F01'));
            assertStringContains('No such backlog item.', $this->raw($application, '/backlog/PF-20000101-F01.txt'));
        });
        $this->withSite(false, function (Application $application): void {
            $item = BacklogPageController::load(dirname(__DIR__))[0];
            assertStringContains('Not Found', $this->render($application, '/backlog/' . $item->id()));
            assertStringNotContains('Request:', $this->raw($application, '/backlog/' . $item->id() . '.txt'), 'The flag hides the text address too.');
        });
    }

    public function testStartRequestsAreRedirectedToTheTidyAddress(): void
    {
        $tidy = '/backlog/start?items=PF-20261101-F01,PF-20261101-B02';
        assertSame(null, BacklogPageController::startRedirect(['items' => 'PF-20261101-F01,PF-20261101-B02'], $tidy));
        assertSame($tidy, BacklogPageController::startRedirect(['items' => ['PF-20261101-F01', 'PF-20261101-B02']], '/backlog/start?items%5B%5D=PF-20261101-F01&items%5B%5D=PF-20261101-B02'));
        assertSame($tidy . '&mode=staged', BacklogPageController::startRedirect(['items' => 'PF-20261101-F01,PF-20261101-B02,PF-20261101-F01', 'mode' => 'staged'], '/x'));
        assertSame($tidy . '&mode=one-shot', BacklogPageController::startRedirect(['items' => ['PF-20261101-F01', 'PF-20261101-B02'], 'mode' => 'one-shot'], '/x'), 'One-shot is kept: it is no longer the default.');
        assertSame($tidy, BacklogPageController::startRedirect(['items' => 'PF-20261101-F01,PF-20261101-B02', 'mode' => 'auto'], '/x'), 'The default mode stays out of the address.');
        assertSame($tidy, BacklogPageController::startRedirect(['items' => 'PF-20261101-F01,PF-20261101-B02', 'mode' => 'fast'], '/x'), 'An unknown mode is dropped.');
        assertSame('/backlog', BacklogPageController::startRedirect([], '/backlog/start'), 'Nothing picked goes back to the list.');
        assertSame('/backlog', BacklogPageController::startRedirect(['items' => '<script>'], '/backlog/start?items=x'));

        $this->withSite(true, function (Application $application): void {
            $page = $this->render($application, '/backlog/start?items%5B%5D=PF-20261101-F01');
            assertStringContains('/backlog/start?items=PF-20261101-F01', $page, 'The redirect page names the tidy address.');
            assertStringNotContains('class="copy-prompt', $page);
            assertStringContains('Pick at least one item to start.', $this->render($application, '/backlog/start'));
        });
        $this->withSite(false, function (Application $application): void {
            assertStringContains('Not Found', $this->render($application, '/backlog/start?items=PF-20261101-F01'));
        });
    }

    public function testTextRoutesGiveTheSameBytesAsTheCommands(): void
    {
        $this->withSite(true, function (Application $application): void {
            $v3 = 'cd ' . escapeshellarg(dirname(__DIR__)) . ' && ./v3 feedback ';
            foreach ([['', ''], ['?sort=effort&kind=bug', '--sort=effort --kind=bug'], ['?sort=entered&order=oldest&show=waiting', '--sort=entered --order=oldest --show=waiting'], ['?show=open&q=calendar%20view', '--show=open --q="calendar view"']] as [$query, $options]) {
                $command = (string) shell_exec($v3 . 'list ' . $options . ' 2>/dev/null');
                assertTrue(str_starts_with($command, 'Sort: '));
                assertSame($command, $this->raw($application, '/backlog.txt' . $query), 'Same list for: ' . $query);
            }
            assertStringContains("Sort: salient\n", $this->raw($application, '/backlog.txt?sort=sideways'), 'An unknown word falls back.');

            $items = BacklogPageController::load(dirname(__DIR__));
            $open = FeedbackBacklog::select($items, 'can-start', 'all');
            [$a, $b] = [$open[0]->id(), $open[1]->id()];
            $command = (string) shell_exec($v3 . 'start ' . $a . ' ' . $b . ' --mode=staged 2>/dev/null');
            assertSame($command, $this->raw($application, '/backlog/start.txt?items=' . $a . ',' . $b . '&mode=staged'));
            assertSame($command, $this->raw($application, '/backlog/start.txt?items[]=' . $a . '&items[]=' . $b . '&mode=staged'));
            foreach (['' => '', '&mode=auto' => '', '&mode=one-shot' => ' --mode=one-shot'] as $word => $option) {
                $command = (string) shell_exec($v3 . 'start ' . $a . $option . ' 2>/dev/null');
                assertTrue(str_starts_with($command, 'Please work on '));
                assertSame($command, $this->raw($application, '/backlog/start.txt?items=' . $a . $word), 'Same prompt for: ' . ($word === '' ? 'no mode' : $word));
            }
            assertStringContains('Name at least one item', $this->raw($application, '/backlog/start.txt'));
            assertStringContains('Name at least one item', $this->raw($application, '/backlog/start.txt?items=' . $a . '&mode=fast'));
            assertStringContains('Nothing to start: no open item among PF-00000000-F99.', $this->raw($application, '/backlog/start.txt?items=PF-00000000-F99'));
            assertStringContains('- [Backlog](/backlog.txt)', $this->raw($application, '/llms.txt'));
        });
        $this->withSite(false, function (Application $application): void {
            assertStringContains('Not Found', $this->raw($application, '/backlog.txt'));
            assertStringContains('Not Found', $this->raw($application, '/backlog/start.txt?items=PF-20261101-F01'));
            assertStringNotContains('/backlog.txt', $this->raw($application, '/llms.txt'));
        });
    }

    public function testCheckoutWithoutItemsGivesAnEmptyList(): void
    {
        $root = sys_get_temp_dir() . '/v3-backlog-empty-' . bin2hex(random_bytes(4));
        mkdir($root);
        try {
            assertSame([], BacklogPageController::load($root));
        } finally {
            rmdir($root);
        }
    }

    /** @param callable(Application): void $test */
    public function testWithNoClaimsThreadNothingAboutClaimsIsShownOrPrinted(): void
    {
        $this->withSite(true, function (Application $application): void {
            $html = $this->render($application, '/backlog?claimed=hide');
            assertStringNotContains('Hide claimed', $html);
            assertStringNotContains('data-role="backlog-claim"', $html);
            assertStringNotContains('Not understood', $html, 'The word is known everywhere; it just hides nothing here.');
            $text = $this->raw($application, '/backlog.txt');
            assertSame(0, preg_match(self::CLAIM_KEYS, $text), 'No claim line of any kind.');
            assertSame($text, $this->raw($application, '/backlog.txt?claimed=hide'));
        });
    }

    public function testRowsShowWhoHoldsAnItemAndHideClaimedLeavesHeldRowsOut(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            [$held, $guest, $free] = $ids;
            // A claim posted through the write service is on the next request: nothing is rebuilt or deployed.
            $started = hrtime(true);
            $claim = $this->reply($service, $thread, "claim: {$held}\n\nBranch fix/example.", self::MEMBER);
            $html = $this->render($application(), '/backlog');
            assertTrue((hrtime(true) - $started) / 1e9 < 10, 'Post, then read, within one request each.');
            $this->reply($service, $thread, "claim: {$guest}", null);
            $html = $this->render($application(), '/backlog');

            $row = fn (string $page, string $id): string => (string) (preg_match('/<li class="backlog-row"[^>]*>\s*<input[^>]*value="' . preg_quote($id, '/') . '".*?<\/li>/s', $page, $m) === 1 ? $m[0] : '');
            assertSame(1, preg_match('/data-role="backlog-claim">Claimed by [^<·]+<\/span>/', $row($html, $held)), $row($html, $held));
            assertStringContains('data-role="backlog-claim">Claimed by a guest · not counted</span>', $row($html, $guest));
            assertStringNotContains('data-role="backlog-claim"', $row($html, $free));
            assertStringContains('<a class="nav-link" href="/backlog?claimed=hide">Hide claimed</a>', $html);

            $hidden = $this->render($application(), '/backlog?claimed=hide&kind=bug');
            assertSame('', $row($this->render($application(), '/backlog?claimed=hide'), $held), 'A counted claim hides the row.');
            assertTrue($row($this->render($application(), '/backlog?claimed=hide'), $guest) !== '', 'A guest claim does not.');
            assertStringContains('<a class="nav-link is-active" href="/backlog?kind=bug" aria-current="true">Hide claimed</a>', $hidden, 'The active word turns itself off and keeps the others.');
            assertStringContains('href="/backlog?sort=effort&amp;kind=bug&amp;claimed=hide"', $hidden, 'Sort links keep the word.');

            // Released by its holder, the row is free again.
            $this->reply($service, $thread, 'release', self::MEMBER, $claim);
            assertStringNotContains('data-role="backlog-claim"', $row($this->render($application(), '/backlog'), $held));
        });
    }

    public function testTextListCarriesClaimLines(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            [$held, $guest, $free] = $ids;
            $claim = $this->reply($service, $thread, "claim: {$held}, {$guest}", self::MEMBER);
            $this->reply($service, $thread, "claim: {$guest}", null);
            $text = $this->raw($application(), '/backlog.txt');

            assertStringContains("Start-Command: ./v3 feedback start <ID>...\nClaimed: show\nClaims-Address: /backlog/claims.txt?items=<ID>,<ID>\n\n", $text);
            $block = fn (string $all, string $id): string => (string) (preg_match('/^ID: ' . preg_quote($id, '/') . '\n.*?(?=\n\n|\z)/ms', $all, $m) === 1 ? $m[0] : '');
            assertSame(1, preg_match('/\nFile: [^\n]+\nClaim-State: held\nClaimed-By: [^\n]+\nClaimed-Since: [0-9T:Z-]+\nClaim-Post: ' . preg_quote($claim, '/') . '$/', $block($text, $held)), $block($text, $held));
            assertStringContains("\nGuest-Claims: 1", $block($text, $guest));
            assertSame(0, preg_match(self::CLAIM_KEYS, $block($text, $free)));

            $hidden = $this->raw($application(), '/backlog.txt?claimed=hide');
            assertStringContains("\nClaimed: hide\n", $hidden);
            assertSame('', $block($hidden, $held));
            assertTrue($block($hidden, $free) !== '');
        });
    }

    public function testStartPageShowsHoldersAndOffersClaimToARecognisedViewer(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            [$mine, $theirs, $free] = $ids;
            $second = (string) $service->linkIdentity(['public_key' => (string) file_get_contents(__DIR__ . '/fixtures/openpgp_signature/reaction-public-key.asc')])['identity_id'];
            (new PDO('sqlite:' . $this->database))->prepare('UPDATE profiles SET is_approved = 1 WHERE identity_id = ?')->execute([$second]);
            $this->reply($service, $thread, "claim: {$mine}", self::MEMBER);
            $this->reply($service, $thread, "claim: {$theirs}", $second);
            $path = "/backlog/start?items={$mine},{$theirs},{$free}";
            $oldCookies = $_COOKIE;
            try {
                // Nobody recognised: holders and "Not claimed" for everyone, no form.
                $_COOKIE = [];
                $anyone = $this->render($application(), $path);
                assertSame(1, preg_match('/data-claim-id="' . preg_quote($mine, '/') . '">Claimed by [^<·]+ since [A-Z][a-z]{2} \d{1,2}<\/span>/', $anyone), 'The holder and the date.');
                assertStringContains('data-claim-id="' . $free . '">Not claimed</span>', $anyone);
                assertStringNotContains('data-role="backlog-claim-form"', $anyone);
                assertStringContains('/assets/backlog_claim.', $anyone);
                assertStringContains('data-copy-prompt-source', $anyone, 'The prompt is there whatever the claims say.');

                // The member holds one item already; the form claims the other two, the held one included (Start warns, never refuses).
                $_COOKIE = ['identity_hint' => self::MEMBER];
                $member = $this->render($application(), $path);
                assertStringContains('<form class="backlog-claim-form requires-script" method="post" action="/compose/reply" data-role="backlog-claim-form" data-claim-ids="' . $theirs . ',' . $free . '">', $member);
                assertStringContains('<input type="hidden" name="thread_id" value="' . $thread . '">', $member);
                assertStringContains('<input type="hidden" name="parent_id" value="' . $thread . '">', $member);
                assertStringContains('<input type="hidden" name="body" value="claim: ' . $theirs . ', ' . $free . '">', $member);

                // Once they have a claim on every picked item there is nothing left to claim: a reload offers no form.
                $this->reply($service, $thread, "claim: {$theirs}, {$free}", self::MEMBER);
                $after = $this->render($application(), $path);
                assertStringNotContains('data-role="backlog-claim-form"', $after);
                assertSame(1, preg_match('/data-claim-id="' . preg_quote($theirs, '/') . '">Claimed by [^<·]+ since [^<·]+ · Also claimed by [^<·]+<\/span>/', $after), 'The earlier claim holds; the later one is listed.');
            } finally {
                $_COOKIE = $oldCookies;
            }
        });
    }

    public function testReleaseIsOfferedToTheHolderAndToAnOperator(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            [$mine, $theirs, $free] = $ids;
            $second = (string) $service->linkIdentity(['public_key' => (string) file_get_contents(__DIR__ . '/fixtures/openpgp_signature/reaction-public-key.asc')])['identity_id'];
            (new PDO('sqlite:' . $this->database))->prepare('UPDATE profiles SET is_approved = 1 WHERE identity_id = ?')->execute([$second]);
            $theirClaim = $this->reply($service, $thread, "claim: {$theirs}, {$free}", $second);
            $form = static fn (string $id, string $post): string => '<form id="release-' . $id . '" method="post" action="/compose/reply" data-role="backlog-release-form"';
            $button = static fn (string $id): string => '<button type="submit" class="backlog-release requires-script" form="release-' . $id . '">Release</button>';
            $oldCookies = $_COOKIE;
            try {
                // Nobody recognised, or a stranger: no Release anywhere.
                foreach ([[], ['identity_hint' => 'openpgp:' . str_repeat('b', 40)]] as $cookies) {
                    $_COOKIE = $cookies;
                    assertStringNotContains('backlog-release', $this->render($application(), '/backlog'));
                }

                // The holder: Release on their own rows, naming one item, so a two-item claim keeps the other.
                $_COOKIE = ['identity_hint' => $second];
                $holder = $this->render($application(), '/backlog');
                assertStringContains($button($theirs), $holder);
                assertStringContains($button($free), $holder);
                assertSame(2, substr_count($holder, 'data-role="backlog-release-form"'));
                assertSame(1, preg_match('/<form id="release-' . preg_quote($theirs, '/') . '"[^>]*>\s*<input type="hidden" name="thread_id" value="' . preg_quote($thread, '/') . '">\s*<input type="hidden" name="parent_id" value="' . preg_quote($theirClaim, '/') . '">\s*<input type="hidden" name="board_tags" value="general">\s*<input type="hidden" name="body" value="release: ' . preg_quote($theirs, '/') . '">/', $holder), 'A reply to the claim that releases this item only.');
                assertSame(0, preg_match('/<form class="backlog-form".*<form id="release-.*<\/form>\s*<div class="backlog-start-bar"/s', $holder), 'Release forms are not nested in the Start form.');
                assertStringContains($button($theirs), $this->render($application(), '/backlog/start?items=' . $theirs), 'Also beside their claim on the start page.');

                // The fixture's key is an operator: Release on rows it does not hold.
                $_COOKIE = ['identity_hint' => self::MEMBER];
                $operator = $this->render($application(), '/backlog');
                assertStringContains($button($theirs), $operator);
                assertStringNotContains($button($mine), $operator, 'Nothing to release on an unclaimed row.');

                // Releasing one item leaves the other held.
                $this->reply($service, $thread, 'release: ' . $theirs, $second, $theirClaim);
                $_COOKIE = ['identity_hint' => $second];
                $after = $this->render($application(), '/backlog');
                assertStringNotContains($button($theirs), $after);
                assertStringContains($button($free), $after);
            } finally {
                $_COOKIE = $oldCookies;
            }
        });
    }

    public function testAnOperatorClosesAnInProgressItemFromItsPage(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            [$held, $free] = $ids;
            $blocked = FeedbackBacklog::select(BacklogPageController::load(dirname(__DIR__)), 'waiting', 'all')[0]->id();
            $second = (string) $service->linkIdentity(['public_key' => (string) file_get_contents(__DIR__ . '/fixtures/openpgp_signature/reaction-public-key.asc')])['identity_id'];
            (new PDO('sqlite:' . $this->database))->prepare('UPDATE profiles SET is_approved = 1 WHERE identity_id = ?')->execute([$second]);
            $this->reply($service, $thread, "claim: {$held}", $second);
            $oldCookies = $_COOKIE;
            try {
                // Not for a visitor, nor for an approved member, the holder included.
                foreach ([[], ['identity_hint' => $second]] as $cookies) {
                    $_COOKIE = $cookies;
                    assertStringNotContains('backlog-close-form', $this->render($application(), '/backlog/' . $held));
                }
                $_COOKIE = ['identity_hint' => self::MEMBER];
                assertStringNotContains('backlog-close-form', $this->render($application(), '/backlog/' . $free), 'Nobody has started it.');
                assertStringContains('<input type="hidden" name="body" value="close: ' . $blocked . '">', $this->render($application(), '/backlog/' . $blocked), 'Waiting on you.');
                $page = $this->render($application(), '/backlog/' . $held);
                assertSame(1, preg_match('/data-role="backlog-close-form".*name="parent_id" value="' . preg_quote($thread, '/') . '".*value="close: ' . $held . '"/s', $page));
                assertStringContains('/assets/backlog_claim.', $page);

                // A member's close line changes nothing; an operator's closes the item everywhere.
                $this->reply($service, $thread, "close: {$held}", $second);
                assertStringContains('backlog-close-form', $this->render($application(), '/backlog/' . $held));
                $file = $this->raw($application(), "/backlog/{$held}.txt");
                $this->reply($service, $thread, "close: {$held}", self::MEMBER);
                $closed = $this->render($application(), '/backlog/' . $held);
                assertStringContains('backlog-chip">done</span>', $closed);
                foreach (['backlog-close-form', 'data-role="backlog-claim"', 'data-backlog-item-start'] as $absent) {
                    assertStringNotContains($absent, $closed);
                }
                assertStringNotContains($held, $this->render($application(), '/backlog?show=open'));
                assertStringNotContains('ID: ' . $held, $this->raw($application(), '/backlog.txt?show=open'));
                assertStringNotContains($held, $this->boardColumn($this->render($application(), '/backlog/board'), 'in-progress'));
                assertSame($file, $this->raw($application(), "/backlog/{$held}.txt"), 'The file is as it was.');
            } finally {
                $_COOKIE = $oldCookies;
            }
        });
    }

    public function testStartPageWithNoClaimsThreadSaysNothingAboutClaims(): void
    {
        $this->withSite(true, function (Application $application): void {
            $oldCookies = $_COOKIE;
            try {
                $_COOKIE = ['identity_hint' => self::MEMBER];
                $id = FeedbackBacklog::select(BacklogPageController::load(dirname(__DIR__)), 'can-start', 'all')[0]->id();
                $html = $this->render($application, '/backlog/start?items=' . $id);
                foreach (['Not claimed', 'data-role="backlog-claim', 'backlog_claim.', 'backlog-start-claims', 'Release'] as $absent) {
                    assertStringNotContains($absent, $html);
                }
                assertStringNotContains('backlog-claim-intent', $this->render($application, '/backlog'));
            } finally {
                $_COOKIE = $oldCookies;
            }
        });
    }

    public function testClaimsAddressSaysWhoHoldsTheNamedItems(): void
    {
        $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
            [$held, $guest, $free] = $ids;
            $claim = $this->reply($service, $thread, "claim: {$held}", self::MEMBER);
            $this->reply($service, $thread, "claim: {$guest}", null);
            $text = $this->raw($application(), "/backlog/claims.txt?items={$held},{$guest},{$free},PF-20990101-F99");

            assertStringContains("Claims-Thread: {$thread}\nStale-After-Days: 3\nClaim: reply to the thread with the first line \"claim: <ID>, <ID>\"\n", $text);
            assertSame(1, preg_match('/\n\nID: ' . preg_quote($held, '/') . '\nClaim-State: held\nClaimed-By: [^\n]+\nClaimed-Since: [^\n]+\nClaim-Post: ' . preg_quote($claim, '/') . '\n\n/', $text), $text);
            assertStringContains("\n\nID: {$guest}\nClaim-State: none\nGuest-Claims: 1\n\n", $text);
            assertStringContains("\n\nID: {$free}\nClaim-State: free\n", $text);
            assertStringNotContains('PF-20990101-F99', $text, 'An unknown item is left out (and named in X-Left-Out).');
            assertStringContains('Name at least one item', $this->raw($application(), '/backlog/claims.txt'));
        });
        $this->withSite(true, function (Application $application): void {
            assertStringContains('This site keeps no backlog claims.', $this->raw($application, '/backlog/claims.txt?items=PF-20261104-B10'));
        });
    }

    public function testASiteWithClaimsNamesItsClaimsAddressInThePrompt(): void
    {
        $oldHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'backlog.example';
        try {
            $this->withClaims(function (callable $application, LocalWriteService $service, string $thread, array $ids): void {
                [$a, $b] = $ids;
                $prompt = $this->raw($application(), "/backlog/start.txt?items={$a},{$b}");
                assertStringContains("\n\nRepository: ", $prompt);
                assertSame(1, preg_match('/\nRepository: [^\n]+\nClaims: http:\/\/backlog\.example\/backlog\/claims\.txt\?items=' . preg_quote($a, '/') . ',' . preg_quote($b, '/') . '\n\nWork in a clone/', $prompt), $prompt);
                assertTrue(substr_count($prompt, "\n") < 15, 'Still a short prompt.');
                assertStringContains('Claims: http://backlog.example/backlog/claims.txt?items=' . $a . ',' . $b, $this->render($application(), "/backlog/start?items={$a},{$b}"));
            });
            $this->withSite(true, function (Application $application): void {
                assertStringNotContains('Claims:', $this->raw($application, '/backlog/start.txt?items=PF-20261104-B10'), 'No claims thread, no line.');
            });
        } finally {
            if ($oldHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $oldHost;
            }
        }
    }

    public function testANamedThreadThatDoesNotExistShowsNoClaimsAndNoError(): void
    {
        $this->withClaims(function (callable $application): void {
            $html = $this->render($application(), '/backlog');
            assertStringContains('Hide claimed', $html);
            assertStringNotContains('data-role="backlog-claim"', $html);
            assertStringContains("\nClaimed: show\n", $this->raw($application(), '/backlog.txt'));
        }, 'thread-that-was-never-posted');
    }

    private string $database = '';

    /** Any Key: value line the text routes print about claims. */
    private const CLAIM_KEYS = '/^(Claim|Claimed|Claims|Also-Claimed|Guest-Claims)[A-Za-z-]*: /m';

    /** The fixture's committed root-approved operator. */
    private const MEMBER = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    /**
     * A site whose profile names a claims thread. The test gets a maker of fresh
     * applications (each request reads the posts anew), the write service, the
     * thread's ID and three real items that can start.
     *
     * @param callable(callable(): Application, LocalWriteService, string, list<string>): void $test
     */
    private function withClaims(callable $test, ?string $missingThread = null): void
    {
        $this->withSite(true, function (Application $first, string $repositoryRoot) use ($test, $missingThread): void {
            $database = dirname($repositoryRoot) . '/read-model.sqlite3';
            $this->database = $database;
            $this->render($first, '/');
            $service = new LocalWriteService($repositoryRoot, $database, dirname($repositoryRoot) . '/public', new CanonicalRecordRepository($repositoryRoot), featureFlags: FeatureFlagEvaluator::forRepository($repositoryRoot));
            $thread = $missingThread ?? (string) $service->createThread(['board_tags' => 'general', 'subject' => 'Backlog claims', 'body' => 'Claims on backlog items.', 'author_identity_id' => self::MEMBER])['thread_id'];
            $profiles = SiteProfileRegistry::all();
            foreach ($profiles as $siteId => $profile) {
                $profiles[$siteId]['backlogClaimsThread'] = $thread;
            }
            SiteProfileRegistry::setProfilesForTesting($profiles);
            try {
                $startable = FeedbackBacklog::select(BacklogPageController::load(dirname(__DIR__)), 'can-start', 'all');
                $ids = array_map(static fn ($item): string => $item->id(), array_slice($startable, 0, 3));
                $test(static fn (): Application => new Application(dirname(__DIR__), $repositoryRoot, $database), $service, $thread, $ids);
            } finally {
                SiteProfileRegistry::setProfilesForTesting(null);
            }
        });
    }

    private function reply(LocalWriteService $service, string $thread, string $body, ?string $author, ?string $parent = null): string
    {
        $input = ['thread_id' => $thread, 'parent_id' => $parent ?? $thread, 'body' => $body];
        if ($author !== null) {
            $input['author_identity_id'] = $author;
        }

        return (string) $service->createReply($input)['post_id'];
    }

    private function withSite(bool $enabled, callable $test): void
    {
        $oldFlag = getenv(FeatureFlagRegistry::BACKLOG_ENABLED);
        putenv(FeatureFlagRegistry::BACKLOG_ENABLED . '=' . ($enabled ? 'true' : 'false'));
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-backlog-' . bin2hex(random_bytes(6)) . '/repo';
        try {
            mkdir($repositoryRoot, 0777, true);
            $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
            foreach (['git init', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"', 'git add .', 'git commit -m "Test repository"'] as $command) {
                $this->runCommand($repositoryRoot, $command);
            }
            mkdir(dirname($repositoryRoot) . '/public', 0777, true);
            $test(new Application(dirname(__DIR__), $repositoryRoot, dirname($repositoryRoot) . '/read-model.sqlite3'), $repositoryRoot);
        } finally {
            putenv($oldFlag === false ? FeatureFlagRegistry::BACKLOG_ENABLED : FeatureFlagRegistry::BACKLOG_ENABLED . '=' . $oldFlag);
            exec('rm -rf ' . escapeshellarg(dirname($repositoryRoot)));
        }
    }

    /** The page without its inline critical CSS, which names every class. */
    private function render(Application $application, string $path): string
    {
        ob_start();
        $application->handle('GET', $path);

        return (string) preg_replace('/<style data-role="critical-css">.*?<\/style>/s', '', (string) ob_get_clean());
    }

    private function raw(Application $application, string $path): string
    {
        ob_start();
        $application->handle('GET', $path);

        return (string) ob_get_clean();
    }

    private function runCommand(string $cwd, string $command): void
    {
        exec('cd ' . escapeshellarg($cwd) . ' && ' . $command . ' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Command failed: ' . $command . "\n" . implode("\n", $output));
        }
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $targetPath = $destination . '/' . $iterator->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($targetPath)) mkdir($targetPath, 0777, true);
                continue;
            }
            copy($item->getPathname(), $targetPath);
        }
    }
}
