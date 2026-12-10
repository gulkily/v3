<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * Three Taps: the three questions a new visitor answers and the twelve rooms they land in.
 * The shipped definitions are `resources/three_taps.txt` (plain `Key: value` blocks).
 *
 * A room is chosen from the first two answers. AI: "into" or "not" wins over "mixed",
 * which only softens the welcome; "into" with "not" is rejected. Purpose: build with talk
 * makes a collaborator, then build, then talk, then look. Interests never change the room.
 */
final class ThreeTapsRooms
{
    public const SCHEMA = 'three-taps-v1';
    public const TAG_PREFIX = 'room-';
    public const AI_ANSWERS = ['into', 'mixed', 'not'];
    public const HERE_ANSWERS = ['build', 'talk', 'look'];
    public const LIKES_ANSWERS = ['music', 'code', 'ideas'];
    public const OFFERS = ['agent', 'see-built', 'by-hand', 'introduce-work', 'introduce', 'none'];
    private const PURPOSES = ['builders', 'collaborators', 'talkers', 'lookers'];

    /**
     * @param array<string, array{key:string,text:string,answers:array<string,string>}> $questions
     * @param array<string, array{key:string,name:string,ai:string,purpose:string,offer:string,starter:bool,about:string}> $rooms
     */
    private function __construct(private readonly array $questions, private readonly array $rooms)
    {
    }

    public static function shippedPath(): string
    {
        return dirname(__DIR__, 3) . '/resources/three_taps.txt';
    }

    public static function shipped(): self
    {
        return self::fromFile(self::shippedPath());
    }

    public static function fromFile(string $path): self
    {
        $text = @file_get_contents($path);
        if (!is_string($text)) {
            throw new \RuntimeException('Three Taps definitions are missing: ' . $path);
        }
        return self::parse($text);
    }

    public static function parse(string $text): self
    {
        $questions = [];
        $rooms = [];
        $schema = null;
        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", $text)) ?: [] as $chunk) {
            $fields = [];
            foreach (explode("\n", $chunk) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $colon = strpos($line, ':');
                if ($colon === false) {
                    throw new \InvalidArgumentException('Three Taps line has no "Key:": ' . $line);
                }
                $fields[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
            }
            if ($fields === []) {
                continue;
            }
            if (isset($fields['schema'])) {
                $schema = $fields['schema'];
            } elseif (isset($fields['question'])) {
                $answers = [];
                foreach (explode(',', $fields['answers'] ?? '') as $pair) {
                    [$key, $label] = array_map('trim', explode('=', $pair, 2) + [1 => '']);
                    if ($key !== '' && $label !== '') {
                        $answers[$key] = $label;
                    }
                }
                $questions[$fields['question']] = ['key' => $fields['question'], 'text' => $fields['text'] ?? '', 'answers' => $answers];
            } elseif (isset($fields['room'])) {
                $room = [
                    'key' => $fields['room'],
                    'name' => $fields['name'] ?? '',
                    'ai' => $fields['ai'] ?? '',
                    'purpose' => $fields['purpose'] ?? '',
                    'offer' => $fields['offer'] ?? '',
                    'starter' => strtolower($fields['starter'] ?? 'no') === 'yes',
                    'about' => $fields['about'] ?? '',
                ];
                if (!in_array($room['ai'], self::AI_ANSWERS, true) || !in_array($room['purpose'], self::PURPOSES, true)
                    || !in_array($room['offer'], self::OFFERS, true) || $room['name'] === '' || $room['about'] === ''
                    || preg_match('/^[a-z0-9-]+$/', $room['key']) !== 1) {
                    throw new \InvalidArgumentException('Three Taps room is incomplete or invalid: ' . $room['key']);
                }
                $rooms[$room['key']] = $room;
            }
        }
        if ($schema !== self::SCHEMA) {
            throw new \InvalidArgumentException('Three Taps definitions need "Schema: ' . self::SCHEMA . '".');
        }
        foreach (['ai' => self::AI_ANSWERS, 'here' => self::HERE_ANSWERS, 'likes' => self::LIKES_ANSWERS] as $key => $expected) {
            if (!isset($questions[$key]) || array_keys($questions[$key]['answers']) !== $expected) {
                throw new \InvalidArgumentException('Three Taps question "' . $key . '" needs answers ' . implode(', ', $expected) . '.');
            }
        }
        $self = new self($questions, $rooms);
        foreach (self::AI_ANSWERS as $ai) {
            foreach (self::PURPOSES as $purpose) {
                if ($self->roomFor($ai, $purpose) === null) {
                    throw new \InvalidArgumentException('Three Taps has no room for ' . $ai . ' / ' . $purpose . '.');
                }
            }
        }
        return $self;
    }

    /** @return array<string, array{key:string,text:string,answers:array<string,string>}> */
    public function questions(): array
    {
        return $this->questions;
    }

    /** @return array<string, array{key:string,name:string,ai:string,purpose:string,offer:string,starter:bool,about:string}> */
    public function rooms(): array
    {
        return $this->rooms;
    }

    /** @return array{key:string,name:string,ai:string,purpose:string,offer:string,starter:bool,about:string}|null */
    public function room(string $key): ?array
    {
        return $this->rooms[$key] ?? null;
    }

    /**
     * Keep only known answers, in canonical order; null when a required question is empty
     * or the AI answers contradict each other. Interests may be empty.
     * @param list<string> $ai @param list<string> $here @param list<string> $likes
     * @return array{ai:list<string>,here:list<string>,likes:list<string>}|null
     */
    public static function normalize(array $ai, array $here, array $likes = []): ?array
    {
        $pick = static fn (array $given, array $allowed): array => array_values(array_intersect($allowed, array_map('strval', $given)));
        $answers = ['ai' => $pick($ai, self::AI_ANSWERS), 'here' => $pick($here, self::HERE_ANSWERS), 'likes' => $pick($likes, self::LIKES_ANSWERS)];
        if ($answers['ai'] === [] || $answers['here'] === [] || (in_array('into', $answers['ai'], true) && in_array('not', $answers['ai'], true))) {
            return null;
        }
        return $answers;
    }

    /** The room key for these answers, or null when they are invalid. @param list<string> $ai @param list<string> $here */
    public function assign(array $ai, array $here): ?string
    {
        $answers = self::normalize($ai, $here);
        if ($answers === null) {
            return null;
        }
        $group = in_array('into', $answers['ai'], true) ? 'into' : (in_array('not', $answers['ai'], true) ? 'not' : 'mixed');
        return $this->roomFor($group, self::purposeOf($answers['here']))['key'] ?? null;
    }

    /**
     * The other rooms these answers also fit: each AI answer given, crossed with each purpose
     * any of the purpose answers points to. @param list<string> $ai @param list<string> $here
     * @return list<string>
     */
    public function alsoFits(array $ai, array $here): array
    {
        $answers = self::normalize($ai, $here);
        if ($answers === null) {
            return [];
        }
        $primary = $this->assign($ai, $here);
        $purposes = [];
        foreach ($answers['here'] as $answer) {
            $purposes[] = ['build' => 'builders', 'talk' => 'talkers', 'look' => 'lookers'][$answer];
        }
        if (in_array('build', $answers['here'], true) && in_array('talk', $answers['here'], true)) {
            $purposes[] = 'collaborators';
        }
        $keys = [];
        foreach ($answers['ai'] as $group) {
            foreach (self::PURPOSES as $purpose) {
                $key = in_array($purpose, $purposes, true) ? ($this->roomFor($group, $purpose)['key'] ?? null) : null;
                if ($key !== null && $key !== $primary && !in_array($key, $keys, true)) {
                    $keys[] = $key;
                }
            }
        }
        return $keys;
    }

    /** @param list<string> $here */
    private static function purposeOf(array $here): string
    {
        $build = in_array('build', $here, true);
        $talk = in_array('talk', $here, true);
        return match (true) {
            $build && $talk => 'collaborators',
            $build => 'builders',
            $talk => 'talkers',
            default => 'lookers',
        };
    }

    /** @return array{key:string,name:string,ai:string,purpose:string,offer:string,starter:bool,about:string}|null */
    private function roomFor(string $ai, string $purpose): ?array
    {
        foreach ($this->rooms as $room) {
            if ($room['ai'] === $ai && $room['purpose'] === $purpose) {
                return $room;
            }
        }
        return null;
    }
}
