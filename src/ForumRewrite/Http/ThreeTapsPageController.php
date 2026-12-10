<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Support\ThreeTapsRooms;
use ForumRewrite\Support\ThreeTapsRoomSeeder;
use PDO;

/**
 * /find-your-people/: the Three Taps questions. The page is one plain form; three_taps.js shows one
 * question at a time. Submitted answers (from the form or a readable address such as
 * ?ai=mixed,not&here=talk) are sent on to the visitor's room thread, keeping the answers
 * in its address so the room can show the offer.
 */
final class ThreeTapsPageController
{
    /**
     * @param \Closure(string, array<string, mixed>, string, string, string[]): string $renderPageTemplate
     */
    public function __construct(
        private readonly \Closure $renderPageTemplate,
        private readonly PDO $pdo,
        private readonly ThreeTapsRooms $rooms,
    ) {
    }

    /**
     * Answers from the query, in canonical order, or null when none were given.
     * Accepts `ai[]=x&ai[]=y` (the form) and `ai=x,y` (the readable address).
     * @param array<string, mixed> $query
     * @return array{ai:list<string>,here:list<string>,likes:list<string>}|null
     */
    public static function answersFromQuery(array $query): ?array
    {
        $read = static function (mixed $value): array {
            $items = is_array($value) ? $value : explode(',', is_scalar($value) ? (string) $value : '');
            return array_values(array_filter(array_map(static fn ($item): string => strtolower(trim(is_scalar($item) ? (string) $item : '')), $items), static fn (string $item): bool => $item !== ''));
        };
        if (!isset($query['ai']) && !isset($query['here']) && !isset($query['likes'])) {
            return null;
        }
        return ['ai' => $read($query['ai'] ?? []), 'here' => $read($query['here'] ?? []), 'likes' => $read($query['likes'] ?? [])];
    }

    /** The readable query a room address carries: ai=..&here=..&likes=.. @param array{ai:list<string>,here:list<string>,likes:list<string>} $answers */
    public static function readableQuery(array $answers): string
    {
        $parts = [];
        foreach (['ai', 'here', 'likes'] as $key) {
            if ($answers[$key] !== []) {
                $parts[] = $key . '=' . implode(',', $answers[$key]);
            }
        }
        return implode('&', $parts);
    }

    /**
     * Where submitted answers lead: ['location' => room address] or ['error' => message].
     * @param array{ai:list<string>,here:list<string>,likes:list<string>} $given
     * @return array{location?:string,error?:string}
     */
    public function resolve(array $given): array
    {
        $answers = ThreeTapsRooms::normalize($given['ai'], $given['here'], $given['likes']);
        if ($answers === null) {
            return ['error' => 'Pick at least one answer for the first two questions. "Into it" and "Not for me" can\'t both be picked.'];
        }
        $key = $this->rooms->assign($answers['ai'], $answers['here']);
        $threadId = $key === null ? null : ((new ThreeTapsRoomSeeder($this->rooms))->existing($this->pdo)[$key] ?? null);
        if ($threadId === null) {
            return ['error' => 'Your room isn\'t ready yet. Try again in a minute, or look around the board.'];
        }
        return ['location' => '/threads/' . rawurlencode($threadId) . '?' . self::readableQuery($answers)];
    }

    public function render(?string $error = null): string
    {
        $threads = (new ThreeTapsRoomSeeder($this->rooms))->existing($this->pdo);
        $routes = [];
        $aiSets = [['into'], ['mixed'], ['not'], ['into', 'mixed'], ['mixed', 'not']];
        foreach ($aiSets as $ai) {
            for ($mask = 1; $mask < 8; $mask++) {
                $here = array_values(array_filter(ThreeTapsRooms::HERE_ANSWERS, static fn (string $answer, int $i): bool => ($mask & (1 << $i)) !== 0, ARRAY_FILTER_USE_BOTH));
                $key = (string) $this->rooms->assign($ai, $here);
                $routes[] = [
                    'answers' => implode(',', $ai) . '|' . implode(',', $here),
                    'room' => $key,
                    'name' => $this->rooms->room($key)['name'] ?? '',
                    'href' => isset($threads[$key]) ? '/threads/' . rawurlencode($threads[$key]) : '',
                ];
            }
        }

        return ($this->renderPageTemplate)(
            'three_taps.php',
            ['questions' => $this->rooms->questions(), 'routes' => $routes, 'error' => $error],
            'Find your people',
            'board',
            ['/assets/three_taps.js'],
        );
    }
}
