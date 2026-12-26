<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Calendar\CalendarDays;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Write\LocalWriteService;

final class CalendarPageTest
{
    private const OPERATOR = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';

    public function testDayStatesAcrossSpansMonthEdgesAndStates(): void
    {
        $event = static fn (string $id, string $first, ?string $last = null): array => ['root_post_id' => $id, 'event_date' => $first, 'event_end_date' => $last];
        $events = [
            $event('single', '2026-11-03'),
            $event('span', '2026-11-05', '2026-11-07'),
            $event('edge', '2026-10-30', '2026-11-02'),
            $event('late', '2026-11-29', '2026-12-03'),
            $event('confirmed', '2026-11-06'),
            $event('declined', '2026-11-10'),
            $event('declined-over-plain', '2026-11-05'),
        ];
        $states = ['confirmed' => 'confirmed', 'declined' => 'declined', 'declined-over-plain' => 'declined'];

        $days = CalendarDays::derive($events, $states, '2026-11-01', '2026-11-30');

        calendarAssertSame(30, count($days));
        $summary = [];
        foreach ($days as $date => $day) {
            if ($day['mark'] !== CalendarDays::EMPTY) {
                $summary[$date] = $day['mark'] . ':' . implode(',', array_column($day['entries'], 'root_post_id'));
            }
        }
        calendarAssertSame([
            '2026-11-01' => 'open:edge',
            '2026-11-02' => 'open:edge',
            '2026-11-03' => 'open:single',
            '2026-11-05' => 'open:span',
            '2026-11-06' => 'confirmed:span,confirmed',
            '2026-11-07' => 'open:span',
            '2026-11-29' => 'open:late',
            '2026-11-30' => 'open:late',
        ], $summary);
        calendarAssertSame('confirmed', $days['2026-11-06']['entries'][1]['event_state']);
        calendarAssertSame(['2026-02-28', '2026-03-01'], CalendarDays::dates('2026-02-28', '2026-03-01'));
        calendarAssertSame([], CalendarDays::dates('2026-03-02', '2026-03-01'));
    }

    public function testGridShowsEventsByDayWithTagCalendarsAndNavigation(): void
    {
        [$root, $service, $application] = $this->environment();
        $span = $this->event($service, 'couches', 'Spare room', 'Couch for three nights', '2026-11-29', '2026-12-02');
        $labelled = $this->event($service, 'general', 'Futon', "Futon available #couches", '2026-11-20');
        $cypher = $this->event($service, 'general', 'Cypher night', 'Doors at seven', '2026-11-14');
        $service->createReply(['thread_id' => $cypher, 'parent_id' => $cypher, 'body' => 'event: confirmed', 'author_identity_id' => self::OPERATOR]);
        $declined = $this->event($service, 'couches', 'Declined couch', 'Not this time', '2026-11-21');
        $service->createReply(['thread_id' => $declined, 'parent_id' => $declined, 'body' => 'event: declined', 'author_identity_id' => self::OPERATOR]);
        for ($n = 1; $n <= 5; $n++) {
            $this->event($service, 'general', 'Busy ' . $n, 'Same day', '2026-11-25');
        }

        $all = $this->render($application, '/calendar', ['month' => '2026-11']);
        calendarAssertSame([
            '2026-11-14' => 'confirmed', '2026-11-20' => 'open', '2026-11-25' => 'open',
            '2026-11-29' => 'open', '2026-11-30' => 'open', '2026-12-01' => 'open', '2026-12-02' => 'open',
        ], $this->marks($all));
        calendarAssertContains('<caption>November 2026</caption>', $all);
        calendarAssertContains('<caption>December 2026</caption>', $all);
        calendarAssertContains('href="/calendar?month=2026-10" rel="prev"', $all);
        calendarAssertContains('href="/calendar?month=2026-12" rel="next"', $all);
        calendarAssertContains('href="/threads/' . $span . '">Spare room</a>', $all);
        calendarAssertContains('href="/calendar/2026-11-14"', $all);
        calendarAssertContains('aria-label="confirmed">✓</span> Cypher night', $all);
        calendarAssertNotContains('Declined couch', $all);
        calendarAssertSame(3, substr_count($this->cell($all, '2026-11-25'), '<li class="calendar-entry'));
        calendarAssertContains('href="/calendar/2026-11-25">+2 more</a>', $this->cell($all, '2026-11-25'));
        calendarAssertNotContains('All events', $all);

        $couches = $this->render($application, '/calendar/couches', ['month' => '2026-11']);
        calendarAssertSame([
            '2026-11-20' => 'open', '2026-11-29' => 'open', '2026-11-30' => 'open', '2026-12-01' => 'open', '2026-12-02' => 'open',
        ], $this->marks($couches));
        calendarAssertContains('href="/threads/' . $labelled . '">Futon</a>', $couches);
        calendarAssertContains('href="/calendar/couches/2026-11-20"', $couches);
        calendarAssertContains('href="/calendar/couches?month=2026-10" rel="prev"', $couches);
        calendarAssertContains('<a href="/calendar">All events</a>', $couches);
        calendarAssertSame($couches, $this->render($application, '/calendar/Couches/', ['month' => '2026-11']));

        $current = $this->render($application, '/calendar', ['month' => 'not-a-month']);
        calendarAssertContains('<caption>' . gmdate('F Y') . '</caption>', $current);
        calendarAssertSame([], $this->marks($this->render($application, '/calendar/nothing-tagged', ['month' => '2026-11'])));
    }

    public function testWeeksStartOnTheSitesDayAndEveryDateSitsUnderItsWeekday(): void
    {
        [, , $application] = $this->environment();
        $sunday = $this->section($this->render($application, '/calendar', ['month' => '2026-11']));
        calendarAssertContains('<tr><th scope="col">Sun</th><th scope="col">Mon</th>', $sunday);
        foreach (['sunday', 'monday'] as $weekStart) {
            $this->withWeekStart($weekStart, function () use ($application, $weekStart, $sunday): void {
                for ($index = 0; $index < 24; $index += 2) {
                    $month = (new DateTimeImmutable('2026-01-01'))->modify("+{$index} months")->format('Y-m');
                    $html = $this->render($application, '/calendar', ['month' => $month]);
                    $this->assertDatesSitUnderTheirWeekdays($html, $weekStart === 'monday' ? 'Mon' : 'Sun');
                }
                $html = $this->render($application, '/calendar', ['month' => '2026-11']);
                calendarAssertSame($weekStart === 'monday', str_contains($html, '<section class="stack calendar" data-calendar-week-start="monday">'));
                if ($weekStart === 'sunday') {
                    calendarAssertSame($sunday, $this->section($html)); // an explicit sunday is the same page as no setting
                }
            });
        }
        try {
            $this->withWeekStart('tuesday', static function (): void {
            });
        } catch (RuntimeException $error) {
            calendarAssertContains('calendarWeekStart must be sunday or monday', $error->getMessage());

            return;
        }
        throw new RuntimeException('Another day must be refused.');
    }

    public function testZenmemesWeeksStartOnMonday(): void
    {
        [, , $application] = $this->environment();
        $this->onZenMemes(function () use ($application): void {
            $this->assertDatesSitUnderTheirWeekdays($this->render($application, '/calendar', ['month' => '2026-11']), 'Mon');
        });
    }

    public function testOneWordLowercaseAllDayEventsNameTheDayBesideTheDate(): void
    {
        [, $service, $application] = $this->environment();
        $vera = $this->event($service, 'general', 'vera', 'Staying in Vera', '2026-11-10', '2026-11-11');
        $digits = $this->event($service, 'general', 'somerville2', 'Second Somerville stay', '2026-11-12');
        $timed = $this->event($service, 'general', 'standup', 'Morning standup', '2026-11-12', null, self::OPERATOR, '09:00');
        $named = $this->event($service, 'general', 'Kendall', 'Capitalised, so an event', '2026-11-13');
        $words = $this->event($service, 'general', 'kendall square', 'Two words, so an event', '2026-11-13');
        for ($n = 1; $n <= 3; $n++) {
            $this->event($service, 'general', 'Busy ' . $n, 'Same day', '2026-11-10');
        }

        $all = $this->render($application, '/calendar', ['month' => '2026-11']);

        $first = $this->cell($all, '2026-11-10');
        calendarAssertContains('<span class="calendar-day__labels"><a class="calendar-day__label" href="/threads/' . $vera . '">vera</a></span>', $first);
        calendarAssertNotContains('<li class="calendar-entry"><a href="/threads/' . $vera . '"', $first);
        calendarAssertSame(3, substr_count($first, '<li class="calendar-entry'));
        calendarAssertNotContains('more</a>', $first);
        calendarAssertContains('<span class="calendar-day__count" aria-hidden="true">3</span>', $first);
        calendarAssertContains(', open, 4 events"', $first);
        calendarAssertContains('href="/threads/' . $vera . '">vera</a>', $this->cell($all, '2026-11-11'));
        calendarAssertNotContains('calendar-day__count', $this->cell($all, '2026-11-11'));

        $twelfth = $this->cell($all, '2026-11-12');
        calendarAssertContains('class="calendar-day__label" href="/threads/' . $digits . '">somerville2</a>', $twelfth);
        calendarAssertContains('<li class="calendar-entry"><a href="/threads/' . $timed . '">standup</a></li>', $twelfth);

        $thirteenth = $this->cell($all, '2026-11-13');
        calendarAssertNotContains('calendar-day__labels', $thirteenth);
        calendarAssertContains('href="/threads/' . $named . '">Kendall</a></li>', $thirteenth);
        calendarAssertContains('href="/threads/' . $words . '">kendall square</a></li>', $thirteenth);
    }

    public function testTodayLinkAndMarkAreLeftToTheViewersClock(): void
    {
        [, , $application] = $this->environment();
        $all = $this->render($application, '/calendar', ['month' => '2026-11']);
        calendarAssertContains('<a href="/calendar" data-calendar-today hidden>Today</a>', $all);
        calendarAssertContains("cell.classList.add('calendar-day--today')", $all);
        calendarAssertNotContains('calendar-day--today"', $all);
        calendarAssertContains('<a href="/calendar/couches" data-calendar-today hidden>Today</a>', $this->render($application, '/calendar/couches', ['month' => '2026-11']));

        [, , $off] = $this->environment(false);
        calendarAssertNotContains('data-calendar-today', $this->render($off, '/calendar'));
    }

    public function testMarkupIsTheSameForEveryViewer(): void
    {
        [, $service, $application] = $this->environment();
        $this->event($service, 'couches', 'Spare room', 'Couch', '2026-11-29');
        try {
            TestViewerSession::signedOut();
            $guest = $this->section($this->render($application, '/calendar', ['month' => '2026-11']));
            TestViewerSession::signIn(self::OPERATOR);
            $operator = $this->section($this->render($application, '/calendar', ['month' => '2026-11']));
        } finally {
            TestViewerSession::reset();
        }
        calendarAssertContains('Spare room', $guest);
        calendarAssertSame($guest, $operator);
    }

    public function testEventSupportOffShowsOnlyTheFlagLink(): void
    {
        [, , $application] = $this->environment(false);
        $html = $this->render($application, '/calendar');
        calendarAssertContains('href="/tools/feature-flags/#flag-FORUM_EVENT_SUPPORT_ENABLED"', $html);
        calendarAssertNotContains('calendar-grid', $html);
        calendarAssertNotContains('rel="next"', $html);
        // Markup only: the inlined critical CSS names every section that can hold a phone tab.
        calendarAssertNotContains('data-tab="calendar" data-phone', $this->render($application, '/'));
    }

    public function testNavLinksToTheCalendarWhileEventSupportIsOn(): void
    {
        [, , $application] = $this->environment();
        calendarAssertContains('data-tab="calendar" data-phone="tab" class="nav-link" href="/calendar"', $this->render($application, '/'));
        calendarAssertContains('data-tab="calendar" data-phone="tab" class="nav-link is-active" href="/calendar"', $this->render($application, '/calendar'));
    }

    public function testDayPageListsTheDayAndPostsThroughTheSharedComposer(): void
    {
        [$root, $service, $application] = $this->environment();
        $span = $this->event($service, 'couches', 'Spare room', 'Couch', '2026-11-29', '2026-12-02');
        $service->createReply(['thread_id' => $span, 'parent_id' => $span, 'body' => 'event: confirmed', 'author_identity_id' => self::OPERATOR]);
        $other = $this->event($service, 'general', 'Board game night', 'Bring snacks', '2026-11-30');
        $declined = $this->event($service, 'couches', 'Declined couch', 'No', '2026-11-30');
        $service->createReply(['thread_id' => $declined, 'parent_id' => $declined, 'body' => 'event: declined', 'author_identity_id' => self::OPERATOR]);

        $day = $this->render($application, '/calendar/couches/2026-11-30');
        calendarAssertSame(200, http_response_code());
        calendarAssertContains('<h1>2026-11-30 #couches</h1>', $day);
        calendarAssertContains('href="/calendar/couches?month=2026-11">← Calendar</a>', $day);
        calendarAssertContains('href="/threads/' . $span . '">Spare room</a>', $day);
        calendarAssertContains(' · 2026-11-29 – 2026-12-02 · Confirmed</span>', $day);
        calendarAssertNotContains('📅', $day);
        calendarAssertNotContains('Board game night', $day);
        calendarAssertNotContains('Declined couch', $day);
        calendarAssertContains('name="event_date" value="2026-11-30" readonly', $day);
        calendarAssertContains('name="event_end_date" value=""', $day);
        calendarAssertContains('name="board_tags" autocapitalize="none" value="couches"', $day);
        calendarAssertContains('data-compose-draft-scope="calendar:couches:2026-11-30"', $day);
        calendarAssertContains('action="/compose/thread"', $day);
        calendarAssertContains('data-compose-root', $day);
        calendarAssertContains('/assets/browser_signing', $day);

        $all = $this->render($application, '/calendar/2026-11-30');
        calendarAssertContains('Board game night', $all);
        calendarAssertContains('Spare room', $all);
        calendarAssertContains('name="board_tags" autocapitalize="none" value="general"', $all);
        calendarAssertContains('href="/calendar?month=2026-11">← Calendar</a>', $all);

        $this->render($application, '/calendar/2026-02-30');
        calendarAssertSame(404, http_response_code());

        // The form as a browser without JavaScript sends it.
        $_POST = ['body' => 'Futon, two nights', 'board_tags' => 'couches', 'subject' => 'Futon', 'event_date' => '2026-11-30',
            'event_end_date' => '2026-12-01', 'event_location' => 'Somerville', 'author_identity_id' => self::OPERATOR, 'return_to' => '', 'body_format' => 'plain'];
        try {
            ob_start();
            $application->handle('POST', '/compose/thread');
            ob_end_clean();
        } finally {
            $_POST = [];
        }
        $latest = trim((string) shell_exec('cd ' . escapeshellarg($root) . ' && git log -1 --name-only --format='));
        $record = (string) file_get_contents($root . '/' . strtok($latest, "\n"));
        calendarAssertContains("Board-Tags: couches\n", $record);
        calendarAssertContains("Event-Date: 2026-11-30\nEvent-End-Date: 2026-12-01\n", $record);
        calendarAssertContains("Event-Location: Somerville\n", $record);
        calendarAssertContains('Futon</a>', $this->render($application, '/calendar/couches/2026-12-01'));
        calendarAssertSame(['2026-11-29' => 'confirmed', '2026-11-30' => 'confirmed', '2026-12-01' => 'confirmed', '2026-12-02' => 'confirmed'],
            $this->marks($this->render($application, '/calendar/couches', ['month' => '2026-11'])));

        // A refused post keeps the draft and the day, as the composer already does.
        $_POST = ['body' => 'Keep me', 'board_tags' => 'couches', 'event_date' => '2026-11-30', 'event_end_date' => '2026-11-01'];
        try {
            ob_start();
            $application->handle('POST', '/compose/thread');
            $refused = (string) ob_get_clean();
        } finally {
            $_POST = [];
        }
        calendarAssertContains('event_end_date must not be before event_date.', $refused);
        calendarAssertContains('Keep me', $refused);
        calendarAssertContains('name="event_date" value="2026-11-30"', $refused);
    }

    public function testOnlyApprovedMembersPutEventsOnTheCalendar(): void
    {
        [$root, $service, $application] = $this->environment();
        $member = $this->event($service, 'couches', 'Member couch', 'Couch', '2026-11-29');
        $anonymous = $this->event($service, 'couches', 'Anonymous couch', 'Couch', '2026-11-29', null, '');

        foreach (['/calendar' => ['month' => '2026-11'], '/calendar/couches' => ['month' => '2026-11'], '/calendar/2026-11-29' => [], '/calendar/couches/2026-11-29' => []] as $path => $query) {
            $html = $this->render($application, $path, $query);
            calendarAssertContains('Member couch', $html);
            calendarAssertNotContains('Anonymous couch', $html);
        }
        // An event kept off the calendar is still saved and shown on its own thread.
        calendarAssertContains('data-event-block', $this->render($application, '/threads/' . $anonymous));

        // Approval is checked when the calendar is read: it follows the author's approval as it changes.
        $database = new PDO('sqlite:' . $root . '.sqlite3');
        $approve = $database->prepare('UPDATE profiles SET is_approved = :approved WHERE identity_id = :id');
        $approve->execute(['approved' => 0, 'id' => self::OPERATOR]);
        calendarAssertNotContains('Member couch', $this->render($application, '/calendar/couches', ['month' => '2026-11']));
        calendarAssertContains('data-event-block', $this->render($application, '/threads/' . $member));
        $approve->execute(['approved' => 1, 'id' => self::OPERATOR]);
        calendarAssertContains('Member couch', $this->render($application, '/calendar/couches', ['month' => '2026-11']));
    }

    public function testAnApprovedMembersApprovedLabelPutsAGuestEventOnTheCalendar(): void
    {
        [$root, $service, $application] = $this->environment();
        $guest = $this->event($service, 'couches', 'Guest couch', 'Couch', '2026-11-29', null, '');
        $other = $this->event($service, 'couches', 'Other guest couch', 'Couch', '2026-11-29', null, '');
        $onCalendar = fn (string $title): bool => str_contains($this->render($application, '/calendar/couches', ['month' => '2026-11']), $title);
        calendarAssertSame(false, $onCalendar('Guest couch'));

        // An unsigned reply's label has no approved writer, so it does not count.
        $service->createReply(['thread_id' => $guest, 'parent_id' => $guest, 'body' => '#approved', 'author_identity_id' => '']);
        calendarAssertSame(false, $onCalendar('Guest couch'));

        $service->createReply(['thread_id' => $guest, 'parent_id' => $guest, 'body' => '#approved', 'author_identity_id' => self::OPERATOR]);
        $service->createReply(['thread_id' => $other, 'parent_id' => $other, 'body' => '#approve', 'author_identity_id' => self::OPERATOR]);
        foreach (['/calendar' => ['month' => '2026-11'], '/calendar/couches' => ['month' => '2026-11'], '/calendar/2026-11-29' => [], '/calendar/couches/2026-11-29' => []] as $path => $query) {
            $html = $this->render($application, $path, $query);
            calendarAssertContains('Guest couch', $html);
            calendarAssertContains('Other guest couch', $html);
        }

        // The label counts only while its writer is approved, checked when the calendar is read.
        $database = new PDO('sqlite:' . $root . '.sqlite3');
        $approve = $database->prepare('UPDATE profiles SET is_approved = :approved WHERE identity_id = :id');
        $approve->execute(['approved' => 0, 'id' => self::OPERATOR]);
        calendarAssertSame(false, $onCalendar('Guest couch'));
        $approve->execute(['approved' => 1, 'id' => self::OPERATOR]);
        calendarAssertSame(true, $onCalendar('Guest couch'));

        // A label that is no longer on the thread (fully retracted) stops counting.
        $database->prepare("UPDATE threads SET thread_labels_json = '[]' WHERE root_post_id = ?")->execute([$guest]);
        calendarAssertSame(false, $onCalendar('Guest couch'));
        calendarAssertSame(true, $onCalendar('Other guest couch'));
    }

    public function testMembersOnlySiteKeepsTheCalendarFromUnapprovedVisitors(): void
    {
        [, $service, $application] = $this->environment();
        $this->event($service, 'couches', 'Private couch', 'Couch', '2026-11-29');
        try {
            putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
            TestViewerSession::signedOut();
            foreach (['/calendar', '/calendar/couches', '/calendar/couches/2026-11-29'] as $path) {
                $html = $this->render($application, $path, ['month' => '2026-11']);
                calendarAssertSame(true, http_response_code() !== 200);
                calendarAssertNotContains('Private couch', $html);
            }
            TestViewerSession::signIn(self::OPERATOR);
            calendarAssertContains('Private couch', $this->render($application, '/calendar/couches', ['month' => '2026-11']));
        } finally {
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
            TestViewerSession::reset();
        }
    }

    public function testFeedListsTheCalendarsEventsAndTagFeedsListTheirOwn(): void
    {
        [, $service, $application] = $this->environment();
        $day = static fn (int $offset): string => gmdate('Y-m-d', strtotime($offset . ' days'));
        $span = $this->event($service, 'couches', 'Spare room', 'Couch for three nights', $day(12), $day(14));
        $this->event($service, 'general', 'Futon', 'Futon available #couches', $day(3));
        $cypher = $this->event($service, 'general', 'Cypher night', 'Doors at seven', $day(5));
        $service->createReply(['thread_id' => $cypher, 'parent_id' => $cypher, 'body' => 'event: confirmed', 'author_identity_id' => self::OPERATOR]);
        $declined = $this->event($service, 'couches', 'Declined couch', 'Not this time', $day(4));
        $service->createReply(['thread_id' => $declined, 'parent_id' => $declined, 'body' => 'event: declined', 'author_identity_id' => self::OPERATOR]);
        $this->event($service, 'couches', 'Anonymous couch', 'Couch', $day(6), null, '');
        $this->event($service, 'couches', 'Long ago couch', 'Couch', $day(-200));

        $all = $this->render($application, '/calendar.ics');
        calendarAssertSame(200, http_response_code());
        calendarAssertSame(0, strpos($all, "BEGIN:VCALENDAR\r\n"));
        foreach (['Spare room', 'Futon', 'Cypher night'] as $title) {
            calendarAssertContains('SUMMARY:' . $title . "\r\n", $all);
        }
        foreach (['Declined couch', 'Anonymous couch', 'Long ago couch'] as $title) {
            calendarAssertNotContains($title, $all);
        }
        calendarAssertSame(3, substr_count($all, 'BEGIN:VEVENT'));
        calendarAssertContains("UID:{$cypher}@", $all);
        calendarAssertContains('DTSTART;VALUE=DATE:' . str_replace('-', '', $day(12)) . "\r\n", $all);
        calendarAssertContains('DTEND;VALUE=DATE:' . str_replace('-', '', $day(15)) . "\r\n", $all);
        calendarAssertContains("STATUS:CONFIRMED\r\n", $all);
        calendarAssertContains("STATUS:TENTATIVE\r\n", $all);
        calendarAssertContains("/threads/{$span}\r\n", $all);

        $couches = $this->render($application, '/calendar/couches.ics');
        calendarAssertSame(200, http_response_code());
        calendarAssertContains('SUMMARY:Spare room', $couches);
        calendarAssertContains('SUMMARY:Futon', $couches);
        calendarAssertNotContains('Cypher night', $couches);
        calendarAssertContains('#couches', $couches);
    }

    public function testFeedIsNotFoundWhileEventSupportOrTheFeedIsOff(): void
    {
        [, , $off] = $this->environment(false);
        $this->render($off, '/calendar.ics');
        calendarAssertSame(404, http_response_code());

        [, $service, $feedOff] = $this->environment(true, "FORUM_CALENDAR_FEED_ENABLED: false\n");
        $this->event($service, 'couches', 'Spare room', 'Couch', gmdate('Y-m-d', strtotime('+3 days')));
        foreach (['/calendar.ics', '/calendar/couches.ics'] as $path) {
            calendarAssertNotContains('BEGIN:VCALENDAR', $this->render($feedOff, $path));
            calendarAssertSame(404, http_response_code());
        }
        calendarAssertContains('Spare room', $this->render($feedOff, '/calendar/couches'));
    }

    public function testMembersOnlySiteKeepsTheFeedFromUnapprovedVisitors(): void
    {
        [, $service, $application] = $this->environment();
        $this->event($service, 'couches', 'Private couch', 'Couch', gmdate('Y-m-d', strtotime('+3 days')));
        try {
            putenv('FORUM_APPROVED_MEMBERS_ONLY=true');
            TestViewerSession::signedOut();
            $ics = $this->render($application, '/calendar.ics');
            calendarAssertSame(true, http_response_code() !== 200);
            calendarAssertNotContains('Private couch', $ics);
        } finally {
            putenv('FORUM_APPROVED_MEMBERS_ONLY');
            TestViewerSession::reset();
        }
    }

    public function testCalendarPagesOfferTheirOwnFeedInASubscribePanel(): void
    {
        [, , $application] = $this->environment();
        $all = $this->render($application, '/calendar');
        calendarAssertContains('data-calendar-subscribe', $all);
        calendarAssertContains('href="/calendar.ics" data-calendar-subscribe-file', $all);
        calendarAssertContains('value="/calendar.ics"', $all);
        calendarAssertSame(1, substr_count($all, '<details class="calendar-subscribe'));
        $couches = $this->render($application, '/calendar/couches');
        calendarAssertContains('href="/calendar/couches.ics" data-calendar-subscribe-file', $couches);

        [, , $feedOff] = $this->environment(true, "FORUM_CALENDAR_FEED_ENABLED: false\n");
        calendarAssertNotContains('<details class="calendar-subscribe', $this->render($feedOff, '/calendar'));
        [, , $eventsOff] = $this->environment(false);
        calendarAssertNotContains('<details class="calendar-subscribe', $this->render($eventsOff, '/calendar'));
    }

    public function testEventThreadOffersItsOwnCalendarFileAndGoogleLink(): void
    {
        [, $service, $application] = $this->environment();
        $date = gmdate('Y-m-d', strtotime('+3 days'));
        $event = $this->event($service, 'couches', '', 'somerville couch for the weekend', $date, null, '');
        $plain = (string) $service->createThread(['board_tags' => 'general', 'subject' => 'Plain', 'body' => 'No event', 'author_identity_id' => self::OPERATOR])['thread_id'];

        $page = $this->render($application, '/threads/' . $event);
        calendarAssertContains('data-event-calendar-links', $page);
        calendarAssertContains('https://calendar.google.com/calendar/render?action=TEMPLATE', $page);
        calendarAssertContains('href="/threads/' . $event . '.ics"', $page);
        calendarAssertNotContains('data-event-calendar-links', $this->render($application, '/threads/' . $plain));
        calendarAssertNotContains('data-event-calendar-links', $this->render($application, '/'));

        // Like the event block, the file does not need an approved author.
        $ics = $this->render($application, '/threads/' . $event . '.ics');
        calendarAssertSame(200, http_response_code());
        calendarAssertSame(1, substr_count($ics, 'BEGIN:VEVENT'));
        calendarAssertContains("SUMMARY:somerville couch for the weekend\r\n", $ics);
        calendarAssertContains('DTSTART;VALUE=DATE:' . str_replace('-', '', $date), $ics);

        calendarAssertNotContains('BEGIN:VCALENDAR', $this->render($application, '/threads/' . $plain . '.ics'));
        calendarAssertSame(404, http_response_code());
        calendarAssertNotContains('BEGIN:VCALENDAR', $this->render($application, '/threads/no-such-thread.ics'));
        calendarAssertSame(404, http_response_code());
    }

    public function testTimedEventExportsUseTheZenmemesTimeZone(): void
    {
        // ZenMemes sets the calendar time zone; the plain default exports floating local times.
        $this->onZenMemes(function (): void {
            [, $service, $application] = $this->environment();
            $zone = new DateTimeZone('America/New_York');
            $local = new DateTimeImmutable('+3 days', $zone);
            $date = $local->format('Y-m-d');
            $utc = new DateTimeZone('UTC');
            $start = $local->setTime(19, 0)->setTimezone($utc)->format('Ymd\THis\Z');
            $end = $local->setTime(20, 0)->setTimezone($utc)->format('Ymd\THis\Z');
            $thread = $this->event($service, 'couches', 'Concert', 'Concert', $date, time: '19:00');

            foreach (['/calendar.ics', '/calendar/couches.ics', '/threads/' . $thread . '.ics'] as $path) {
                $ics = $this->render($application, $path);
                calendarAssertContains("DTSTART:$start\r\nDTEND:$end\r\n", $ics);
            }
            calendarAssertContains("dates={$start}%2F{$end}", $this->render($application, '/threads/' . $thread));
        });
    }

    public function testVerifiedReplyCorrectsTheReportedThreeHourLectureAcrossExports(): void
    {
        // ZenMemes sets the calendar time zone; the plain default exports floating local times.
        $this->onZenMemes(function (): void {
            [$root, $service, $application] = $this->environment();
            $zone = new DateTimeZone('America/New_York');
            $local = new DateTimeImmutable('+3 days', $zone);
            $date = $local->format('Y-m-d');
            $thread = $this->event($service, 'couches', 'Lecture', 'Lecture, 1-4pm', $date, time: '13:00');
            $path = '/threads/' . $thread;
            $utc = new DateTimeZone('UTC');
            $start = $local->setTime(13, 0)->setTimezone($utc)->format('Ymd\THis\Z');
            $defaultEnd = $local->setTime(14, 0)->setTimezone($utc)->format('Ymd\THis\Z');
            $end = $local->setTime(16, 0)->setTimezone($utc)->format('Ymd\THis\Z');
            calendarAssertContains("DTSTART:$start\r\nDTEND:$defaultEnd\r\n", $this->render($application, $path . '.ics'));

            $reply = ['thread_id' => $thread, 'parent_id' => $thread, 'author_identity_id' => self::OPERATOR];
            $correction = $service->createReply($reply + ['body' => "> event-time: 02:00-03:00\nevent-time: 13:00-16:00\nevent-time: 13:00-17:00"]);
            $other = $service->createReply($reply + ['body' => 'event-time: 13:00-19:00']);
            $unverified = $service->createReply($reply + ['body' => 'event-time: 13:00-20:00']);
            // Exercise resolver authority against the same attribution fields populated by the read model.
            $pdo = new PDO('sqlite:' . $root . '.sqlite3');
            $pdo->prepare("UPDATE posts SET author_identity_id = 'openpgp:unrelated' WHERE post_id = ?")->execute([$other['post_id']]);
            $pdo->prepare('UPDATE posts SET attribution_verified = 0 WHERE post_id = ?')->execute([$unverified['post_id']]);

            foreach (['/calendar.ics', '/calendar/couches.ics', $path . '.ics'] as $export) {
                calendarAssertContains("DTSTART:$start\r\nDTEND:$end\r\n", $this->render($application, $export));
            }
            $page = $this->render($application, $path);
            calendarAssertContains("dates={$start}%2F{$end}", $page);
            calendarAssertContains('at 13:00–16:00</span>', $page);
            calendarAssertContains('13:00–16:00', $this->render($application, '/calendar/' . $date));

            $pdo->prepare("UPDATE posts SET retracted_at = '2026-11-25T15:00:00Z' WHERE post_id = ?")->execute([$correction['post_id']]);
            calendarAssertContains("DTEND:$defaultEnd\r\n", $this->render($application, $path . '.ics'));

            $guest = $this->event($service, 'couches', 'Guest lecture', 'Lecture, 1-4pm', $date, author: '', time: '13:00');
            $guestPath = '/threads/' . $guest . '.ics';
            $reply = ['thread_id' => $guest, 'parent_id' => $guest, 'author_identity_id' => self::OPERATOR];
            $service->createReply($reply + ['body' => 'event-time: 13:00-16:00']);
            calendarAssertContains("DTEND:$end\r\n", $this->render($application, $guestPath));
            $service->createReply($reply + ['body' => 'event-time: 13:00']);
            calendarAssertContains("DTEND:$defaultEnd\r\n", $this->render($application, $guestPath));
        });
    }

    public function testEventLinksAndFileAreGoneWhileTheFeedIsOff(): void
    {
        [, $service, $application] = $this->environment(true, "FORUM_CALENDAR_FEED_ENABLED: false\n");
        $event = $this->event($service, 'couches', 'Spare room', 'Couch', gmdate('Y-m-d', strtotime('+3 days')));
        $page = $this->render($application, '/threads/' . $event);
        calendarAssertContains('data-event-block', $page);
        calendarAssertNotContains('data-event-calendar-links', $page);
        calendarAssertNotContains('BEGIN:VCALENDAR', $this->render($application, '/threads/' . $event . '.ics'));
        calendarAssertSame(404, http_response_code());
    }

    /** @return array{string, LocalWriteService, Application} */
    /** Runs $test with every profile starting calendar weeks on $weekStart, then restores the real profiles. */
    private function withWeekStart(string $weekStart, callable $test): void
    {
        try {
            SiteProfileRegistry::setProfilesForTesting(array_map(static fn (array $profile): array => ['calendarWeekStart' => $weekStart] + $profile, SiteProfileRegistry::builtIn()));
            $test();
        } finally {
            SiteProfileRegistry::setProfilesForTesting(null);
        }
    }

    /** Checks both months' weekday row, that every row has seven squares, and that all the months' dates are there in the right columns. */
    private function assertDatesSitUnderTheirWeekdays(string $html, string $firstDay): void
    {
        preg_match_all('~<table class="calendar-grid">.*?</table>~s', $html, $tables);
        calendarAssertSame(2, count($tables[0]));
        foreach ($tables[0] as $table) {
            preg_match_all('~<th scope="col">(\w+)</th>~', $table, $names);
            calendarAssertSame($firstDay, $names[1][0]);
            calendarAssertSame(7, count(array_unique($names[1])));
            preg_match_all('~<tr>\s*(<td.*?)</tr>~s', $table, $rows);
            $dates = [];
            foreach ($rows[1] as $row) {
                $cells = preg_split('~(?=<td )~', $row, -1, PREG_SPLIT_NO_EMPTY);
                calendarAssertSame(7, count($cells));
                foreach ($cells as $column => $cell) {
                    if (preg_match('/data-calendar-day="([^"]+)"/', $cell, $match) === 1) {
                        calendarAssertSame((new DateTimeImmutable($match[1]))->format('D'), $names[1][$column]);
                        $dates[] = $match[1];
                    }
                }
            }
            calendarAssertSame(CalendarDays::dates($dates[0], (new DateTimeImmutable($dates[0]))->format('Y-m-t')), $dates);
            calendarAssertSame('01', substr($dates[0], 8));
        }
    }

    /** Runs $test with FORUM_SITE_ID=zenmemes, then restores the previous setting. */
    private function onZenMemes(callable $test): void
    {
        $before = getenv('FORUM_SITE_ID');
        putenv('FORUM_SITE_ID=zenmemes');
        try {
            $test();
        } finally {
            putenv($before === false ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $before);
        }
    }
    private function environment(bool $events = true, string $extraFlags = ''): array
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-calendar-repo-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);
        $this->copyDirectory(__DIR__ . '/fixtures/parity_minimal_v1', $root);
        file_put_contents($root . '/records/instance/feature-flags.txt', "Schema: site-feature-flags-v1\n\nFORUM_EVENT_SUPPORT_ENABLED: " . ($events ? 'true' : 'false') . "\n" . $extraFlags);
        foreach (['git init', 'git config user.name "Forum Rewrite"', 'git config user.email "forum-rewrite@example.invalid"', 'git add .', 'git -c commit.gpgsign=false commit -m init'] as $command) {
            exec('cd ' . escapeshellarg($root) . ' && ' . $command . ' 2>&1', $output, $status);
            if ($status !== 0) {
                throw new RuntimeException('Command failed: ' . $command);
            }
        }
        $database = $root . '.sqlite3';
        $artifacts = $root . '-public';
        mkdir($artifacts, 0777, true);
        $application = new Application(dirname(__DIR__), $root, $database, $artifacts);
        $this->render($application, '/');
        $service = new LocalWriteService($root, $database, $artifacts, new CanonicalRecordRepository($root), featureFlags: FeatureFlagEvaluator::forRepository($root));

        return [$root, $service, $application];
    }

    /** Events are authored by the approved fixture operator unless $author says otherwise ('' for anonymous). */
    private function event(LocalWriteService $service, string $tags, string $subject, string $body, string $first, ?string $last = null, string $author = self::OPERATOR, string $time = ''): string
    {
        return (string) $service->createThread([
            'board_tags' => $tags, 'subject' => $subject, 'body' => $body,
            'event_date' => $first, 'event_end_date' => $last ?? '', 'event_time' => $time, 'author_identity_id' => $author,
        ])['thread_id'];
    }

    /** @param array<string, string> $query */
    private function render(Application $application, string $path, array $query = []): string
    {
        // Application::handle() reads the query from the request URI, as a real request does; $_GET too, for callers that read it.
        $_GET = $query;
        http_response_code(200);
        ob_start();
        try {
            $application->handle('GET', $query === [] ? $path : $path . '?' . http_build_query($query));
        } finally {
            $html = (string) ob_get_clean();
            $_GET = [];
        }

        return $html;
    }

    /** @return array<string, string> */
    private function marks(string $html): array
    {
        preg_match_all('/data-calendar-day="([^"]+)" data-calendar-mark="(open|confirmed)"/', $html, $matches);

        return array_combine($matches[1], $matches[2]);
    }

    private function cell(string $html, string $date): string
    {
        $start = strpos($html, 'data-calendar-day="' . $date . '"');
        calendarAssertSame(true, $start !== false);

        return substr($html, $start, strpos($html, '</td>', $start) - $start);
    }

    private function section(string $html): string
    {
        $start = strpos($html, '<section class="stack calendar">');
        calendarAssertSame(true, $start !== false);

        return substr($html, $start, strpos($html, '</section>', $start) - $start);
    }

    private function copyDirectory(string $source, string $destination): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            $target = $destination . '/' . $items->getSubPathName();
            $item->isDir() ? (is_dir($target) || mkdir($target, 0777, true)) : copy($item->getPathname(), $target);
        }
    }
}

function calendarAssertSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Failed asserting identical values. Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function calendarAssertContains(string $needle, string $haystack): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException('Failed asserting that output contains: ' . $needle);
    }
}

function calendarAssertNotContains(string $needle, string $haystack): void
{
    if (str_contains($haystack, $needle)) {
        throw new RuntimeException('Failed asserting that output does not contain: ' . $needle);
    }
}
