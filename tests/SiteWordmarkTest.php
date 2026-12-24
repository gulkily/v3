<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\View\RapExpansions;
use ForumRewrite\View\SiteWordmark;

final class SiteWordmarkTest
{
    public function testOnlyThreeWordsStartingWithRAPCount(): void
    {
        assertSame('rhythm and poetry', RapExpansions::normalize("  Rhythm  AND poetry\n"));
        foreach (['', '# rap and poetry', 'rhythm & poetry', 'rhythm poetry and', 'rhythmic access to people', 'rap and poetry souls', 'r<b> a p'] as $line) {
            assertSame(null, RapExpansions::normalize($line), $line);
        }
    }

    public function testTheStarterListFillsTheHomePage(): void
    {
        $bucket = RapExpansions::all();
        assertSame(RapExpansions::SHOWN, count($bucket));
        assertSame('rhythm and poetry', $bucket[0]);
        assertSame(true, in_array('reflexes attention poise', $bucket, true));
        assertSame([], RapExpansions::all('/nonexistent/list.txt'));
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
        assertStringContains('<span class="wordmark__stack" aria-hidden="true" hidden><svg', $home);
        assertSame('mitrapclub.com', strip_tags((string) preg_replace('~<svg.*</svg>~s', '', $home)));
        assertStringContains('<tspan class="wordmark__initial">r</tspan>eflexes <tspan class="wordmark__initial">a</tspan>ttention', $home);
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
