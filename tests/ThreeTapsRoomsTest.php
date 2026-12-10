<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Support\ThreeTapsRooms;

final class ThreeTapsRoomsTest
{
    /** Every non-empty subset of $items, in canonical order. @return list<list<string>> */
    private static function subsets(array $items): array
    {
        $out = [];
        for ($mask = 1; $mask < (1 << count($items)); $mask++) {
            $set = [];
            foreach ($items as $i => $item) {
                if ($mask & (1 << $i)) {
                    $set[] = $item;
                }
            }
            $out[] = $set;
        }
        return $out;
    }

    public function testAll245AnswerSetsLandInTheStepOneTable(): void
    {
        $rooms = ThreeTapsRooms::shipped();
        $aiSets = [['into'], ['mixed'], ['not'], ['into', 'mixed'], ['mixed', 'not']];
        $counts = [];
        $total = 0;
        foreach ($aiSets as $ai) {
            foreach (self::subsets(ThreeTapsRooms::HERE_ANSWERS) as $here) {
                foreach (self::subsets(ThreeTapsRooms::LIKES_ANSWERS) as $likes) {
                    assertTrue(ThreeTapsRooms::normalize($ai, $here, $likes) !== null);
                    $key = $rooms->assign($ai, $here);
                    assertTrue($key !== null, 'No room for ' . implode('+', $ai) . ' / ' . implode('+', $here));
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                    $total++;
                }
            }
        }
        assertSame(245, $total);
        assertSame([
            'agent-builders' => 28, 'ai-workshop' => 28, 'ai-talkers' => 28, 'ai-watchers' => 14,
            'careful-builders' => 14, 'tinkerers-table' => 14, 'curious-talkers' => 14, 'curious-lookers' => 7,
            'handmade-builders' => 28, 'human-workshop' => 28, 'human-first-talkers' => 28, 'quiet-readers' => 14,
        ], array_merge(array_fill_keys(array_keys($rooms->rooms()), 0), $counts));
    }

    public function testRulesFromStepOne(): void
    {
        $rooms = ThreeTapsRooms::shipped();
        assertSame('curious-talkers', $rooms->assign(['mixed'], ['talk']));
        assertSame('human-first-talkers', $rooms->assign(['mixed', 'not'], ['talk', 'look']), '"Not for me" wins over "mixed".');
        assertSame('agent-builders', $rooms->assign(['into'], ['build', 'look']));
        assertSame('ai-workshop', $rooms->assign(['into', 'mixed'], ['build', 'talk', 'look']));
        assertSame('quiet-readers', $rooms->assign(['not'], ['look']));
        assertSame(null, $rooms->assign(['into', 'not'], ['talk']), '"Into it" and "Not for me" exclude each other.');
        assertSame(null, $rooms->assign([], ['talk']));
        assertSame(null, $rooms->assign(['mixed'], []));
        assertSame(null, $rooms->assign(['maybe'], ['talk']));
    }

    public function testAlsoFitsListsNeighbouringRooms(): void
    {
        $rooms = ThreeTapsRooms::shipped();
        assertSame(['curious-talkers', 'curious-lookers', 'quiet-readers'], $rooms->alsoFits(['not', 'mixed'], ['look', 'talk']));
        assertSame([], $rooms->alsoFits(['into'], ['build']));
        assertSame(['agent-builders', 'ai-talkers'], $rooms->alsoFits(['into'], ['build', 'talk']));
    }

    public function testOnlyIntoItRoomsGetStarterPosts(): void
    {
        foreach (ThreeTapsRooms::shipped()->rooms() as $room) {
            assertSame($room['ai'] === 'into', $room['starter'], $room['key']);
        }
    }

    public function testRejectsIncompleteDefinitions(): void
    {
        $text = (string) file_get_contents(ThreeTapsRooms::shippedPath());
        foreach ([
            'missing schema' => str_replace('Schema: three-taps-v1', '', $text),
            'missing room' => preg_replace('/Room: quiet-readers.*$/s', '', $text),
            'bad offer' => str_replace('Offer: agent', 'Offer: dance', $text),
            'reordered answers' => str_replace('into=Into it, mixed=Mixed feelings', 'mixed=Mixed feelings, into=Into it', $text),
        ] as $label => $broken) {
            $threw = false;
            try {
                ThreeTapsRooms::parse((string) $broken);
            } catch (\InvalidArgumentException) {
                $threw = true;
            }
            assertTrue($threw, $label);
        }
    }
}
