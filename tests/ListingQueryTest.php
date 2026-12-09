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

            // Crew: one query lists and orders the members in every sort, as the old two queries plus PHP sorting did.
            $pdo->exec("UPDATE profiles SET thread_count = 2 WHERE profile_slug LIKE 'openpgp-b%'");
            $members = ProfileRepository::approvedDirectoryUsers($pdo);
            $bounds = ProfileRepository::activityBoundsByUsernameToken($pdo);
            foreach ($members as &$member) {
                $member['active_at'] = $bounds[(string) $member['username_token']]['latest'] ?? '';
            }
            unset($member);
            $byName = $members;
            usort($byName, static fn (array $a, array $b): int => strcmp((string) $a['username_token'], (string) $b['username_token']));
            $byActive = $members;
            usort($byActive, static fn (array $a, array $b): int => strcmp((string) $b['active_at'], (string) $a['active_at'])
                ?: strcmp((string) $a['username_token'], (string) $b['username_token']));
            foreach (['activity' => $members, 'name' => $byName, 'active' => $byActive] as $sort => $expected) {
                $actual = ProfileRepository::directoryUsers($pdo, $sort);
                $pick = static fn (array $list): array => array_map(static fn (array $row): array => [(string) $row['username_token'], (string) $row['active_at'], (int) $row['thread_count']], $list);
                assertSame($pick($expected), $pick($actual), 'members by ' . $sort);
                assertSame($pick($actual), $pick($rows(ListingQuery::context('k', 'l', ProfileRepository::directoryUsersSql($sort)))), 'members View query by ' . $sort);
            }
            assertTrue(count($members) > 1, 'fixture has several members');

            // Zen memes view: its View query lists what ZenStrip::load() pages through.
            $pdo->exec("UPDATE threads SET board_tags_json = '[\"zen\",\"meme\"]' WHERE root_post_id = 'gallery-layer-01'");
            $pdo->exec("UPDATE posts SET author_identity_id = 'openpgp:one', attribution_counted = 1 WHERE post_id = 'gallery-layer-01'");
            $shown = array_column(\ForumRewrite\ReadModel\ZenStrip::load($pdo, ['zen', 'meme'], 12), 'root_post_id');
            assertSame(['gallery-layer-01'], $shown, 'fixture has a Zen meme');
            assertSame($shown, array_column($rows(ListingQuery::context('k', 'l', ...\ForumRewrite\ReadModel\ZenStrip::listSql(['Zen', 'meme']))), 'root_post_id'), 'zen memes');
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
