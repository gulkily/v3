<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Http\ThreeTapsPageController;
use ForumRewrite\Support\ThreeTapsRoomSeeder;
use ForumRewrite\Support\ThreeTapsRooms;
use ForumRewrite\Write\LocalWriteService;

final class ThreeTapsPageTest
{
    public function testPageIsHiddenWhileTheFlagIsOff(): void
    {
        [$application] = self::site(false);
        putenv('FORUM_THREE_TAPS_ENABLED');
        $html = self::get($application, '/find-your-people/');
        assertFalse(str_contains($html, 'data-three-taps-form'));
    }

    public function testPlainFormListsTheQuestionsAndEveryRoute(): void
    {
        [$application, $threads] = self::site(true);
        putenv('FORUM_THREE_TAPS_ENABLED=1');
        try {
            $html = self::get($application, '/find-your-people/');
        } finally {
            putenv('FORUM_THREE_TAPS_ENABLED');
        }
        assertStringContains('action="/find-your-people/"', $html);
        assertStringContains('What is your relationship to AI?', $html);
        assertStringContains('name="here[]" value="look"', $html);
        assertStringContains('<button type="submit">Find your people</button>', $html);
        assertSame(35, substr_count($html, '<li data-answers='));
        assertStringContains('data-answers="mixed,not|talk,look" data-room="human-first-talkers" data-name="Human-first Talkers" data-href="/threads/' . $threads['human-first-talkers'] . '"', $html);
        assertTrue(preg_match('~/assets/three_taps[^"]*\.css~', $html) === 1, 'page stylesheet');
        assertTrue(preg_match('~/assets/three_taps[^"]*\.js~', $html) === 1, 'page script');
    }

    public function testSubmittedAnswersGoToTheRoomWithAReadableAddress(): void
    {
        [$application, $threads] = self::site(true);
        putenv('FORUM_THREE_TAPS_ENABLED=1');
        try {
            $form = self::get($application, '/find-your-people/?ai%5B%5D=not&ai%5B%5D=mixed&here%5B%5D=look&here%5B%5D=talk&likes%5B%5D=ideas');
            $bad = self::get($application, '/find-your-people/?ai=into,not&here=talk');
        } finally {
            putenv('FORUM_THREE_TAPS_ENABLED');
        }
        assertStringContains('/threads/' . $threads['human-first-talkers'] . '?ai=mixed,not&amp;here=talk,look&amp;likes=ideas', $form);
        assertStringContains('can&#039;t both be picked', $bad);
    }

    public function testRoomThreadCarriesItsOfferOnlyWhileTheFlagIsOn(): void
    {
        [$application, $threads] = self::site(true);
        putenv('FORUM_THREE_TAPS_ENABLED=1');
        try {
            $talkers = self::get($application, '/threads/' . $threads['curious-talkers'] . '?ai=mixed&here=talk');
            $builders = self::get($application, '/threads/' . $threads['agent-builders']);
            $room = self::get($application, '/find-your-people/rooms/quiet-readers');
            $unknown = self::get($application, '/find-your-people/rooms/nowhere');
        } finally {
            putenv('FORUM_THREE_TAPS_ENABLED');
        }
        $off = self::get(self::reopen($application), '/threads/' . $threads['curious-talkers']);
        assertStringContains('data-three-taps-room="curious-talkers" data-offer="introduce" hidden', $talkers);
        assertStringContains('data-three-taps-introduce', $talkers);
        assertSame(11, substr_count($talkers, 'href="/find-your-people/rooms/'));
        assertStringContains('href="/agent/start/">Connect your agent</a>', $builders);
        assertStringContains('/threads/' . $threads['quiet-readers'], $room);
        assertFalse(str_contains($unknown, 'Opening that room'), 'an unknown room is not found');
        assertFalse(str_contains($off, 'data-three-taps-room'), 'no room card while the flag is off');
    }

    public function testFirstVisitCardLinksTheFlowOnlyWhileTheFlagIsOn(): void
    {
        [$application] = self::site(false);
        putenv('FORUM_SITE_ID=zenmemes');
        putenv('FORUM_THREE_TAPS_ENABLED=1');
        try {
            $on = self::get(self::reopen($application), '/');
            putenv('FORUM_THREE_TAPS_ENABLED');
            $off = self::get(self::reopen($application), '/');
        } finally {
            putenv('FORUM_THREE_TAPS_ENABLED');
            putenv('FORUM_SITE_ID');
        }
        assertStringContains('data-visitor-intro', $on);
        assertStringContains('<a href="/find-your-people/">Find your people</a>', $on);
        assertStringContains('data-visitor-intro', $off);
        assertFalse(str_contains($off, '/find-your-people/'));
    }

    public function testAnswersFromQueryAcceptsBothShapes(): void
    {
        assertSame(null, ThreeTapsPageController::answersFromQuery(['view' => 'x']));
        assertSame(['ai' => ['mixed', 'not'], 'here' => ['talk'], 'likes' => []], ThreeTapsPageController::answersFromQuery(['ai' => 'mixed, not', 'here' => ['talk']]));
        assertSame('ai=mixed&here=build,look', ThreeTapsPageController::readableQuery(['ai' => ['mixed'], 'here' => ['build', 'look'], 'likes' => []]));
    }

    /** @return array{Application, array<string,string>} */
    private static function site(bool $seed): array
    {
        $suffix = bin2hex(random_bytes(6));
        $repositoryRoot = sys_get_temp_dir() . '/three-taps-page-repo-' . $suffix;
        $artifactRoot = sys_get_temp_dir() . '/three-taps-page-public-' . $suffix;
        $databasePath = sys_get_temp_dir() . '/three-taps-page-db-' . $suffix . '.sqlite3';
        mkdir($artifactRoot, 0777, true);
        exec('cp -R ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($repositoryRoot));
        exec('cd ' . escapeshellarg($repositoryRoot) . ' && git init -q && git config user.name "Forum Rewrite" && git config user.email "forum-rewrite@example.invalid" && git add . && git commit -q -m init');
        $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        self::get($application, '/');
        $threads = [];
        if ($seed) {
            $seeder = new ThreeTapsRoomSeeder(ThreeTapsRooms::shipped());
            $seeder->seedMissing(new PDO('sqlite:' . $databasePath), new LocalWriteService($repositoryRoot, $databasePath, $artifactRoot, new CanonicalRecordRepository($repositoryRoot)));
            $threads = $seeder->existing(new PDO('sqlite:' . $databasePath));
            $application = new Application(dirname(__DIR__), $repositoryRoot, $databasePath, $artifactRoot);
        }
        return [$application, $threads];
    }

    /** A fresh Application on the same site, so flags are read again. */
    private static function reopen(Application $application): Application
    {
        $property = static fn (string $name): string => (string) (new ReflectionProperty(Application::class, $name))->getValue($application);
        return new Application(dirname(__DIR__), $property('repositoryRoot'), $property('databasePath'), $property('artifactRoot'));
    }

    private static function get(Application $application, string $path): string
    {
        ob_start();
        $application->handle('GET', $path);
        return (string) ob_get_clean();
    }
}
