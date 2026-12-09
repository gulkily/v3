<?php
declare(strict_types=1);

use ForumRewrite\Calendar\CalendarQuery;
use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\ReadModel\RecentPostRepository;
use ForumRewrite\ReadModel\TagPage;
use ForumRewrite\Tools\ListingQuery;

require __DIR__ . '/../autoload.php';

/** dialog_pi: each list's View query shows the SQL its page runs, and that SQL lists the same rows. */
final class ListingQueryTest
{
    public function testInlineWritesParametersAsLiteralsAndLeavesStringsAlone(): void
    {
        assertSame("SELECT 1 WHERE a = 'x''y' AND b = 'x''y' AND t = '12:30' AND c = 3",
            ListingQuery::inline("SELECT 1 WHERE a = :tag AND b = :tag AND t = '12:30' AND c = ?", ['tag' => "x'y", 3]));
        assertSame("SELECT '?' , ':nope'", ListingQuery::inline("SELECT '?' , ':nope'", []));
        foreach ([['SELECT :missing', []], ['SELECT ?', []]] as [$sql, $params]) {
            $threw = false;
            try {
                ListingQuery::inline($sql, $params);
            } catch (InvalidArgumentException) {
                $threw = true;
            }
            assertTrue($threw, $sql);
        }
    }

    public function testEachListsQueryReturnsTheRowsItsPageShows(): void
    {
        $root = sys_get_temp_dir() . '/listing-query-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        try {
            exec('php ' . escapeshellarg(__DIR__ . '/Support/layer_switch_browser_fixture.php') . ' ' . escapeshellarg($root) . ' 2>&1', $output, $status);
            assertSame(0, $status, implode("\n", $output));
            $pdo = new PDO('sqlite:' . $root . '/read.sqlite3');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $rows = static fn (array $context): array => $pdo->query($context['querySql'])->fetchAll(PDO::FETCH_ASSOC);

            foreach ([false, true] as $imagesOnly) {
                $shown = array_column(RecentPostRepository::page($pdo, 1, 50, $imagesOnly)['items'], 'post_id');
                $listed = array_column($rows(ListingQuery::context('k', 'l', RecentPostRepository::listSql($imagesOnly))), 'post_id');
                assertSame($shown, array_slice($listed, 0, 50), $imagesOnly ? 'gallery' : 'recent');
                assertTrue($shown !== [], 'fixture has rows');
            }

            foreach (['music', ['general'], ['general', 'music']] as $tag) {
                $shown = array_column(TagPage::page($pdo, $tag, 1)['items'], 'root_post_id');
                $listed = array_column($rows(ListingQuery::context('k', 'l', ...TagPage::listSql($tag))), 'root_post_id');
                assertSame($shown, array_slice($listed, 0, count($shown)), 'tag ' . json_encode($tag));
            }

            $from = gmdate('Y-m-01');
            $to = gmdate('Y-m-d', strtotime('+2 months'));
            foreach ([null, 'general'] as $tag) {
                $shown = array_column(CalendarQuery::eventsBetween($pdo, $from, $to, $tag), 'root_post_id');
                assertSame($shown, array_column($rows(ListingQuery::context('k', 'l', ...CalendarQuery::eventsBetweenSql($from, $to, $tag))), 'root_post_id'), 'calendar');
                assertTrue($shown !== [], 'fixture has an event');
            }

            assertSame(
                array_column(ProfileRepository::approvedDirectoryUsers($pdo), 'username_token'),
                array_column($rows(ListingQuery::context('k', 'l', ProfileRepository::APPROVED_DIRECTORY_USERS_SQL)), 'username_token'),
            );
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
