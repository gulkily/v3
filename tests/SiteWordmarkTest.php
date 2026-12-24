<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\ReadModel\RapExpansionPosts;
use ForumRewrite\ReadModel\ReadModelSchema;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\View\RapExpansions;
use ForumRewrite\View\SiteWordmark;

final class SiteWordmarkTest
{
    public function testOnlyThreeWordsStartingWithRAPCount(): void
    {
        assertSame('rhythm and poetry', RapExpansions::normalize("  Rhythm  AND poetry\n"));
        assertSame('rhythm and poetry', RapExpansions::normalize('Rhythm and Poetry!!'));
        assertSame("rappin' ain't playin'", RapExpansions::normalize('Rappin’ ain’t playin’.'));
        assertSame('rhymes a plenty', RapExpansions::normalize('rhymes a plenty'));
        foreach (['', 'R A P', str_repeat('r', 17) . ' and poetry', 'rhythm, and poetry', 'rhythm and poetry #rapclub', '# rap and poetry', 'rhythm & poetry', 'rhythm poetry and', 'rhythmic access to people', 'rap and poetry souls', 'r<b> a p'] as $line) {
            assertSame(null, RapExpansions::normalize($line), $line);
        }
    }

    public function testTheStarterListFillsTheHomePage(): void
    {
        $bucket = RapExpansions::starters();
        assertSame(RapExpansions::SHOWN, count($bucket));
        assertSame('rhythm and poetry', $bucket[0]);
        assertSame(true, in_array('reflexes attention poise', $bucket, true));
        assertSame([], RapExpansions::starters('/nonexistent/list.txt'));
    }

    public function testALargerBucketMovesOnDailyAndShowsEveryLine(): void
    {
        $bucket = array_map(static fn (int $n): string => 'r a p' . $n, range(1, 8));
        $day = new \DateTimeImmutable('2026-12-24 00:01', new \DateTimeZone('America/New_York'));
        $today = RapExpansions::forDay($bucket, $day);
        assertSame(6, count(array_unique($today)));
        assertSame($today, RapExpansions::forDay($bucket, $day->setTime(23, 59)), 'the same all day');
        assertSame(true, $today !== RapExpansions::forDay($bucket, $day->modify('+1 day')));
        $seen = [];
        for ($i = 0; $i < 4; $i++) {
            $seen = array_merge($seen, RapExpansions::forDay($bucket, $day->modify("+{$i} days")));
        }
        assertSame(8, count(array_unique($seen)));
        assertSame(array_slice($bucket, 0, 3), RapExpansions::forDay(array_slice($bucket, 0, 3), $day));
    }

    public function testTheRapClubNameReadsAsOneWordAndOnlyItsHomePageHasTheStack(): void
    {
        $profile = SiteProfileRegistry::all()['mitrapclub'];
        $plain = SiteWordmark::html($profile, false);
        assertSame('mitrapclub.com', strip_tags($plain));
        assertSame(false, str_contains($plain, '<svg'));

        $home = SiteWordmark::html($profile, true);
        assertSame(6, substr_count($home, '<text '));
        assertSame(6, substr_count($home, 'textLength="1000"'));
        // Hidden until a theme shows it, and never read out.
        assertStringContains('<span class="wordmark__stack" aria-hidden="true" data-day="' . (new \DateTimeImmutable('now', new \DateTimeZone($profile['calendarTimeZone'] ?? 'UTC')))->format('Y-m-d') . '" hidden><svg', $home);
        assertSame('mitrapclub.com', strip_tags((string) preg_replace('~<svg.*</svg>~s', '', $home)));
        assertStringContains('<tspan class="wordmark__initial">r</tspan>eflexes <tspan class="wordmark__initial">a</tspan>ttention', $home);
    }

    public function testALinePostedTodayShowsTodayThenTakesItsTurn(): void
    {
        $zone = new \DateTimeZone('America/New_York');
        $posted = ['rolling another page' => '2026-12-01T12:00:00Z', 'real artists persist' => '2026-12-25T03:30:00Z'];
        // 03:30 UTC on the 25th is still the 24th in Cambridge.
        $shown = RapExpansions::shown($posted, new \DateTimeImmutable('2026-12-24 23:00', $zone));
        assertSame('real artists persist', $shown[0]);
        assertSame(6, count(array_unique($shown)));
        $seen = [];
        for ($i = 1; $i <= 4; $i++) {
            $seen = array_merge($seen, RapExpansions::shown($posted, new \DateTimeImmutable("2026-12-2{$i} 12:00", $zone)));
        }
        assertSame(8, count(array_unique($seen)), 'starters and posts all get a turn');
        assertSame(RapExpansions::starters(), RapExpansions::shown([], new \DateTimeImmutable('2026-12-24', $zone)));
        assertSame(6, count(RapExpansions::shown(['not a date' => 'soon'], new \DateTimeImmutable('2026-12-24', $zone))));
    }

    public function testPostsCountOnlyFromApprovedMembersAndOnlyWhileTheyAreUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        foreach (ReadModelSchema::statements() as $sql) { $pdo->exec($sql); }
        $profile = $pdo->prepare("INSERT INTO profiles (identity_id,profile_slug,username,username_token,fallback_label,signer_fingerprint,bootstrap_post_id,bootstrap_thread_id,public_key,is_approved,was_approved) VALUES (?,?,?,?,?,'fp','b','b','k',?,?)");
        foreach (['approved' => 1, 'pending' => 0] as $name => $approved) {
            $profile->execute(['id-' . $name, $name, $name, $name, $name, $approved, $approved]);
        }
        $post = $pdo->prepare("INSERT INTO posts (post_id,created_at,thread_id,subject,body,board_tags_json,author_identity_id,author_label,attribution_counted,sequence_number,post_score_total,is_hidden,retracted_at) VALUES (?,?,?,?,?,?,?,'x',?,?,?,?,?)");
        // id, thread, subject, body, author, signed, score, hidden, retracted
        $rows = [
            ['title', 'title', 'Rhymes Against Poverty', "A long first post about it.\n", 'approved', 1, 0, 0, null],
            ['untitled', 'untitled', '', "raw audio power\n", 'approved', 1, 0, 0, null],
            ['reply', 'title', '', "Real Artists Persist.\n", 'approved', 1, 0, 0, null],
            ['repeat', 'title', '', "real artists persist\n", 'approved', 1, 0, 0, null],
            // Out: titled thread whose text matches, a sentence, a pending key, unsigned, a guest, flagged, hidden, removed.
            ['other-title', 'other-title', 'My answer', "ready and poised\n", 'approved', 1, 0, 0, null],
            ['sentence', 'title', '', "real artists persist every day\n", 'approved', 1, 0, 0, null],
            ['pending', 'title', '', "rough and pending\n", 'pending', 1, 0, 0, null],
            ['unsigned', 'title', '', "random anonymous person\n", 'approved', 0, 0, 0, null],
            ['guest', 'title', '', "rude awful prank\n", 'nobody', 1, 0, 0, null],
            ['flagged', 'title', '', "rejected and poor\n", 'approved', 1, -1, 0, null],
            ['hidden', 'title', '', "removed at posting\n", 'approved', 1, 0, 1, null],
            ['retracted', 'title', '', "regretted already posted\n", 'approved', 1, 0, 0, '2026-12-24'],
        ];
        foreach ($rows as $i => [$id, $thread, $subject, $body, $author, $signed, $score, $hidden, $retracted]) {
            $post->execute([$id, sprintf('2026-12-24T00:00:%02dZ', $i), $thread, $subject, $body, '["general"]', 'id-' . $author, $signed, $i, $score, $hidden, $retracted]);
        }
        assertSame([
            'rhymes against poverty' => '2026-12-24T00:00:00Z',
            'raw audio power' => '2026-12-24T00:00:01Z',
            'real artists persist' => '2026-12-24T00:00:02Z',
        ], RapExpansionPosts::load($pdo));
    }

    public function testTheHomePageUsesThePostsAndSurvivesAReadFailure(): void
    {
        $profile = SiteProfileRegistry::all()['mitrapclub'];
        $now = new \DateTimeImmutable('2026-12-24T17:00:00Z');
        $html = SiteWordmark::html($profile, true, static fn (): array => ['real artists persist' => '2026-12-24T16:00:00Z'], $now);
        assertStringContains('</tspan>ersist</text>', $html);
        $asked = false;
        SiteWordmark::html($profile, false, static function () use (&$asked): array { $asked = true; return []; }, $now);
        assertSame(false, $asked, 'other pages do not read posts');

        $log = ini_set('error_log', '/dev/null');
        try {
            $html = SiteWordmark::html($profile, true, static fn (): array => throw new \RuntimeException('no such table'), $now);
        } finally {
            ini_set('error_log', (string) $log);
        }
        assertSame(6, substr_count($html, '<text '));
    }

    public function testASavedHomePageFromAnEarlierDayIsOutOfDate(): void
    {
        $old = getenv('FORUM_SITE_ID');
        try {
            putenv('FORUM_SITE_ID=mitrapclub');
            $now = new \DateTimeImmutable('2026-12-24T17:00:00Z');
            $page = '<p>' . SiteWordmark::html(SiteProfileRegistry::active(), true, null, $now) . '</p>';
            assertSame(true, SiteWordmark::isCurrent($page, $now));
            assertSame(false, SiteWordmark::isCurrent($page, $now->modify('+1 day')));
            assertSame(true, SiteWordmark::isCurrent('<p>any other page</p>', $now));
        } finally {
            putenv($old === false ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $old);
        }
    }

    public function testOtherSitesKeepTheirDisplayName(): void
    {
        foreach (SiteProfileRegistry::all() as $id => $profile) {
            if ($id !== 'mitrapclub') {
                assertSame($profile['displayName'], SiteWordmark::html($profile, true), $id);
                assertSame(false, isset($profile['homeTitle']), $id);
            }
        }
        assertSame('A &amp; B', SiteWordmark::html(['displayName' => 'A & B'], true));
    }
}
