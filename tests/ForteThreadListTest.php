<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\Http\ForteThreadList;

/** Forte's compact board list: the shared sort and the list endpoint (forte_device_list). */
final class ForteThreadListTest
{
    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        $row = static fn (string $id, string $title, string $author, string $date, int $replies, int $score, array $tags): array
            => ['id' => $id, 'title' => $title, 'author' => $author, 'date' => $date, 'replies' => $replies, 'score' => $score, 'tags' => $tags];

        return [
            $row('a', 'beta', 'zed', '2026-01-03T00:00:00Z', 2, 5, ['irc']),
            $row('b', 'Alpha', 'amy', '2026-01-01T00:00:00Z', 2, -1, []),
            $row('c', '10', 'amy', '2026-01-02T00:00:00Z', 7, 5, ['irc', 'funny']),
            $row('d', '9', 'Bob', '2026-01-04T00:00:00Z', 0, 0, ['irc']),
        ];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function ids(array $rows): string
    {
        return implode('', array_column($rows, 'id'));
    }

    public function testSortKeepsListOrderForTiesAndReversesWholeForDescending(): void
    {
        $rows = $this->rows();
        assertSame('abcd', $this->ids(ForteThreadList::sort($rows, '', '')));
        assertSame('dabc', $this->ids(ForteThreadList::sort($rows, 'replies', 'asc')));
        assertSame('cbad', $this->ids(ForteThreadList::sort($rows, 'replies', 'desc')));
        assertSame('bdac', $this->ids(ForteThreadList::sort($rows, 'score', 'asc')));
        assertSame('cadb', $this->ids(ForteThreadList::sort($rows, 'score', 'desc')));
        assertSame('bcda', $this->ids(ForteThreadList::sort($rows, 'from', 'asc')));
        assertSame('bcad', $this->ids(ForteThreadList::sort($rows, 'date', 'asc')));
    }

    public function testSubjectSortComparesTextNotNumbers(): void
    {
        // PHP's <=> would put "9" before "10"; the browser compares strings, so the server must too.
        assertSame('cdba', $this->ids(ForteThreadList::sort($this->rows(), 'subject', 'asc')));
    }

    public function testResolveSortAcceptsScoreAndDefaultsDirection(): void
    {
        assertSame(['column' => 'score', 'dir' => 'desc'], ForteThreadList::resolveSort('score', ''));
        assertSame(['column' => 'subject', 'dir' => 'asc'], ForteThreadList::resolveSort('subject', 'sideways'));
        assertSame(['column' => '', 'dir' => ''], ForteThreadList::resolveSort('body', 'asc'));
    }

    public function testPayloadSharesTagSets(): void
    {
        $payload = ForteThreadList::payload($this->rows());
        assertSame(4, $payload['count']);
        assertSame(['a', 'b', 'c', 'd'], $payload['ids']);
        assertSame([['irc'], [], ['irc', 'funny']], $payload['tag_sets']);
        assertSame([0, 1, 2, 0], $payload['tag_set']);
        assertSame([5, -1, 5, 0], $payload['scores']);
    }

    public function testEndpointListsEveryBoardThreadInBoardOrderAndRevalidates(): void
    {
        $databasePath = sys_get_temp_dir() . '/forte-thread-list-' . bin2hex(random_bytes(6)) . '.sqlite3';
        $application = new Application(dirname(__DIR__), __DIR__ . '/fixtures/parity_minimal_v1', $databasePath);
        $previous = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
        try {
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
            $body = $this->render($application, '/api/forte_thread_list');
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            assertSame('ok', $payload['status']);
            assertSame(1, $payload['format']);
            assertSame($payload['count'], count($payload['ids']));
            assertTrue(in_array('root-001', $payload['ids'], true), 'root-001 listed');
            foreach (['titles', 'authors', 'dates', 'replies', 'scores', 'tag_set'] as $column) {
                assertSame($payload['count'], count($payload[$column]), $column . ' length');
            }

            // The board page and the endpoint show the same rows in the same order.
            $page = $this->render($application, '/forte');
            preg_match_all('/data-paned-thread-id="([^"]+)"/', $page, $matches);
            assertSame($matches[1], $payload['ids']);

            $_SERVER['HTTP_IF_NONE_MATCH'] = '"' . hash('sha256', $body) . '"';
            http_response_code(200);
            assertSame('', $this->render($application, '/api/forte_thread_list'));
            assertSame(304, http_response_code());
        } finally {
            if ($previous === null) {
                unset($_SERVER['HTTP_IF_NONE_MATCH']);
            } else {
                $_SERVER['HTTP_IF_NONE_MATCH'] = $previous;
            }
            http_response_code(200);
            @unlink($databasePath);
        }
    }

    public function testBoardPageCarriesAWindowAroundTheSelectionAndCountsEveryThread(): void
    {
        $repositoryRoot = sys_get_temp_dir() . '/forte-window-' . bin2hex(random_bytes(6));
        $databasePath = $repositoryRoot . '.sqlite3';
        $this->copyTree(__DIR__ . '/fixtures/parity_minimal_v1', $repositoryRoot);
        // 250 threads, a minute apart; every third is #quotes.
        for ($i = 1; $i <= 250; $i++) {
            $id = sprintf('win-%03d', $i);
            file_put_contents($repositoryRoot . '/records/posts/' . $id . '.txt', sprintf(
                "Post-ID: %s\nCreated-At: 2026-05-01T%02d:%02d:00Z\nBoard-Tags: general%s\nSubject: Window thread %03d\n\nBody %d.\n",
                $id, intdiv($i, 60), $i % 60, $i % 3 === 0 ? ' quotes' : '', $i, $i,
            ));
        }

        try {
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath);
            $listed = json_decode($this->render($application, '/api/forte_thread_list'), true, 512, JSON_THROW_ON_ERROR);
            $total = $listed['count'];
            assertTrue($total > 250, 'fixture threads plus 250');

            $page = $this->render($application, '/forte');
            preg_match_all('/data-paned-thread-id="([^"]+)"/', $page, $matches);
            assertSame(array_slice($listed['ids'], 0, 100), $matches[1]);
            assertStringContains('data-paned-list-size="' . $total . '" data-paned-list-start="0"', $page);
            assertStringContains('data-paned-board-total-count="' . $total . '"', $page);
            assertStringContains('>' . $total . ' threads · ', $page);

            // A deep link far down the date sort puts the thread mid-window, selected.
            $byDate = array_column(ForteThreadList::sort(ForteThreadList::rows(
                array_map(static fn (string $id, string $date): array => ['root_post_id' => $id, 'root_post_created_at' => $date], $listed['ids'], $listed['dates']),
                false,
            ), 'date', 'asc'), 'id');
            $target = $byDate[200];
            $deep = $this->render($application, '/forte?sort=date&dir=asc&selected=' . $target);
            preg_match_all('/data-paned-thread-id="([^"]+)"/', $deep, $matches);
            assertSame(100, count($matches[1]));
            assertSame(array_slice($byDate, 150, 100), $matches[1]);
            assertStringContains('data-paned-list-start="150"', $deep);
            assertTrue(preg_match('/<a class="paned-list-row paned-list-row--selected" href="[^"]*selected=' . $target . '" data-paned-thread-id="' . $target . '"/', $deep) === 1, 'selected row links to itself');

            // A folder's window holds only its threads; its count stays whole.
            $folder = $this->render($application, '/forte?tag=quotes');
            preg_match_all('/data-paned-thread-tags="([^"]*)"/', $folder, $matches);
            assertSame(83, count($matches[1]));
            foreach ($matches[1] as $tags) {
                assertTrue(in_array('quotes', explode(',', $tags), true), 'row in #quotes');
            }
            assertStringContains('data-paned-list-size="83"', $folder);
            assertStringNotContains('data-paned-list-more', $folder);

            // Links for visitors without scripts: sort headers keep folder and
            // selection, folders keep the sort, and a windowed list says where the rest is.
            assertStringContains('href="/forte?sort=date&amp;dir=desc&amp;selected=' . $target . '" data-paned-sort-column="date"', $deep);
            assertStringContains('href="/forte?sort=subject&amp;dir=asc&amp;selected=' . $target . '" data-paned-sort-column="subject"', $deep);
            assertStringContains('href="/forte?tag=quotes&amp;sort=date&amp;dir=asc"', $deep);
            assertStringContains('Showing 151–250 of ' . number_format($total) . ' · <a href="/threads/">All threads</a>', $deep);
            assertStringContains('Showing 83 of ' . $total . ' threads (#quotes)', $folder);
        } finally {
            $this->deleteTree($repositoryRoot);
            @unlink($databasePath);
        }
    }

    private function copyTree(string $source, string $target): void
    {
        mkdir($target, 0777, true);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $destination = $target . '/' . substr($item->getPathname(), strlen($source) + 1);
            $item->isDir() ? mkdir($destination, 0777, true) : copy($item->getPathname(), $destination);
        }
    }

    private function deleteTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }

    private function render(Application $application, string $path): string
    {
        ob_start();
        $application->handle('GET', $path);

        return (string) ob_get_clean();
    }
}
