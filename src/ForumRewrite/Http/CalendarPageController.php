<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use DateTimeImmutable;
use DateTimeZone;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Calendar\CalendarDays;
use ForumRewrite\Calendar\CalendarIcs;
use ForumRewrite\Calendar\CalendarQuery;
use ForumRewrite\Calendar\EventStatus;
use ForumRewrite\Calendar\EventTimes;
use ForumRewrite\SiteConfig;
use ForumRewrite\Support\EventStatusDirective;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\View\TemplateRenderer;

/**
 * /calendar and /calendar/<tag>: month grids over event threads. Two months show at a
 * time, starting with ?month=YYYY-MM or the current UTC month. The markup is the same
 * for every viewer; access follows the instance's own rule.
 */
final class CalendarPageController
{
    public const MONTHS_SHOWN = 2;
    public const ENTRIES_PER_CELL = 3;

    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $repositoryRoot,
    ) {
    }

    private function calendarConnection(?string $tag): \PDO
    {
        // All calendars check authored approval labels. Only a tag filter can match a derived label.
        return $tag === null ? $this->routeServices->pdoWithoutTagSetup() : $this->routeServices->pdo();
    }

    public function grid(?string $tag, mixed $month, ?string $today = null): string
    {
        $tag = $tag === null ? null : strtolower($tag);
        $base = self::basePath($tag);
        if (!$this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)) {
            return $this->render(['calendarEnabled' => false, 'calendarTag' => $tag, 'calendarBase' => $base], $tag);
        }

        $utc = new DateTimeZone('UTC');
        $first = self::monthStart(is_string($month) ? $month : null)
            ?? new DateTimeImmutable(substr($today ?? gmdate('Y-m-d'), 0, 7) . '-01', $utc);
        $last = $first->modify('+' . self::MONTHS_SHOWN . ' months')->modify('-1 day');
        $from = $first->format('Y-m-d');
        $to = $last->format('Y-m-d');

        $pdo = $this->calendarConnection($tag);
        $events = EventTimes::apply($pdo, $this->repositoryRoot, CalendarQuery::eventsBetween($pdo, $from, $to, $tag));
        $states = EventStatus::forThreads($pdo, $this->repositoryRoot, array_map('strval', array_column($events, 'root_post_id')));
        $days = CalendarDays::derive($events, $states, $from, $to);

        $weekStart = SiteProfileRegistry::calendarWeekStart();
        $months = [];
        for ($index = 0; $index < self::MONTHS_SHOWN; $index++) {
            $months[] = self::monthGrid($first->modify("+{$index} months"), $days, $weekStart);
        }

        return $this->render([
            'calendarEnabled' => true,
            'calendarTag' => $tag,
            'calendarBase' => $base,
            'calendarMonths' => $months,
            'calendarWeekStart' => $weekStart,
            'calendarPrevious' => $base . '?month=' . $first->modify('-1 month')->format('Y-m'),
            'calendarNext' => $base . '?month=' . $first->modify('+1 month')->format('Y-m'),
            'calendarEntriesPerCell' => self::ENTRIES_PER_CELL,
            'listingQuery' => \ForumRewrite\View\LayerSetting::enabled($this->routeServices->featureFlags()) && \ForumRewrite\SiteProfileRegistry::listingQuery()
                ? \ForumRewrite\Tools\ListingQuery::context('calendar-' . $from, 'Calendar' . ($tag === null ? '' : ' #' . $tag) . ', ' . $from . ' to ' . $to, ...CalendarQuery::eventsBetweenSql($from, $to, $tag))
                : null,
        ], $tag);
    }

    public const FEED_DAYS_BACK = 90;
    public const FEED_YEARS_AHEAD = 2;

    /**
     * /calendar.ics and /calendar/<tag>.ics: the calendar's events as an iCal feed,
     * from FEED_DAYS_BACK days ago, with the same selection as the grid. Declined
     * events are left out. Null while event support or the feed is off.
     */
    public function feed(?string $tag, ?string $today = null, ?string $siteUrl = null): ?string
    {
        $flags = $this->routeServices->featureFlags();
        if (!$flags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)
            || !$flags->isEnabled(FeatureFlagRegistry::CALENDAR_FEED_ENABLED)) {
            return null;
        }

        $tag = $tag === null ? null : strtolower($tag);
        $day = new DateTimeImmutable($today ?? gmdate('Y-m-d'), new DateTimeZone('UTC'));
        $from = $day->modify('-' . self::FEED_DAYS_BACK . ' days')->format('Y-m-d');
        $to = $day->modify('+' . self::FEED_YEARS_AHEAD . ' years')->format('Y-m-d');

        $pdo = $this->calendarConnection($tag);
        $events = EventTimes::apply($pdo, $this->repositoryRoot, CalendarQuery::eventsBetween($pdo, $from, $to, $tag));
        $states = EventStatus::forThreads($pdo, $this->repositoryRoot, array_map('strval', array_column($events, 'root_post_id')));
        $events = array_values(array_filter(
            $events,
            static fn (array $event): bool => ($states[(string) $event['root_post_id']] ?? null) !== EventStatusDirective::DECLINED,
        ));

        $name = SiteConfig::displayName() . ($tag === null ? '' : ' #' . $tag);

        return CalendarIcs::document($events, $states, self::origin($siteUrl), $name, timeZone: SiteProfileRegistry::calendarTimeZone());
    }

    /**
     * /threads/<id>.ics: one thread's event as an iCal file to add to a calendar. Null
     * while event support or the feed is off, or when the thread has no event.
     */
    public function eventFile(string $threadId, ?string $siteUrl = null): ?string
    {
        $flags = $this->routeServices->featureFlags();
        if (!$flags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)
            || !$flags->isEnabled(FeatureFlagRegistry::CALENDAR_FEED_ENABLED)) {
            return null;
        }
        $pdo = $this->routeServices->pdoWithoutTagSetup();
        $event = CalendarQuery::eventForThread($pdo, $threadId);
        if ($event === null) {
            return null;
        }
        [$event] = EventTimes::apply($pdo, $this->repositoryRoot, [$event]);
        $states = EventStatus::forThreads($pdo, $this->repositoryRoot, [$threadId]);

        return CalendarIcs::document([$event], $states, self::origin($siteUrl), CalendarIcs::title($event), timeZone: SiteProfileRegistry::calendarTimeZone());
    }

    private static function origin(?string $siteUrl): string
    {
        return $siteUrl ?? TemplateRenderer::absoluteOrigin();
    }

    /** /calendar/<date> and /calendar/<tag>/<date>; null for a date that does not exist. */
    public function day(?string $tag, string $date): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $match) !== 1 || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }
        $tag = $tag === null ? null : strtolower($tag);
        $base = self::basePath($tag);
        $data = ['calendarTag' => $tag, 'calendarBase' => $base, 'calendarDate' => $date];
        if (!$this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)) {
            return $this->renderDay($data + ['calendarEnabled' => false], $tag, $date);
        }

        $pdo = $this->calendarConnection($tag);
        $events = EventTimes::apply($pdo, $this->repositoryRoot, CalendarQuery::eventsBetween($pdo, $date, $date, $tag));
        $states = EventStatus::forThreads($pdo, $this->repositoryRoot, array_map('strval', array_column($events, 'root_post_id')));
        $day = CalendarDays::derive($events, $states, $date, $date)[$date];

        return $this->renderDay($data + [
            'calendarEnabled' => true,
            'calendarMonthLink' => $base . '?month=' . substr($date, 0, 7),
            'calendarDay' => $day,
            // The shared composer, as /compose/thread renders it, with the day fixed and the tag preset.
            'boardTags' => $tag ?? 'general',
            'subject' => '',
            'body' => '',
            'notice' => null,
            'error' => null,
            'eventDate' => $date,
            'eventEndDate' => '',
            'eventTime' => '',
            'eventLocation' => '',
            'eventLink' => '',
        ], $tag, $date);
    }

    public static function basePath(?string $tag): string
    {
        return $tag === null ? '/calendar' : '/calendar/' . $tag;
    }

    private static function monthStart(?string $month): ?DateTimeImmutable
    {
        if ($month === null || preg_match('/^(\d{4})-(\d{2})$/', $month, $match) !== 1) {
            return null;
        }
        $number = (int) $match[2];
        if ($number < 1 || $number > 12 || (int) $match[1] < 1) {
            return null;
        }

        return new DateTimeImmutable($month . '-01', new DateTimeZone('UTC'));
    }

    /**
     * Weeks start on $weekStart, 'sunday' or 'monday'; days outside the month are null.
     *
     * @param array<string, array{mark:string, entries:list<array<string, mixed>>}> $days
     * @return array{label:string, weeks:list<list<array{date:string, day:int, mark:string, entries:list<array<string, mixed>>}|null>>}
     */
    private static function monthGrid(DateTimeImmutable $first, array $days, string $weekStart): array
    {
        $cells = array_fill(0, $weekStart === 'monday' ? (int) $first->format('N') - 1 : (int) $first->format('w'), null);
        $count = (int) $first->format('t');
        for ($day = 1; $day <= $count; $day++) {
            $date = $first->format('Y-m-') . sprintf('%02d', $day);
            $cells[] = ['date' => $date, 'day' => $day] + ($days[$date] ?? ['mark' => CalendarDays::EMPTY, 'entries' => []]);
        }
        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }

        return ['label' => $first->format('F Y'), 'weeks' => array_chunk($cells, 7)];
    }

    /** @param array<string, mixed> $data */
    private function renderDay(array $data, ?string $tag, string $date): string
    {
        return $this->routeServices->renderPageTemplate(
            'calendar_day.php',
            $data,
            $date . ($tag === null ? '' : ' #' . $tag) . ' - Calendar',
            'calendar',
            ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/outbox_store.js', '/assets/outbox_storage.js', '/assets/outbox_compose.js'],
        );
    }

    /** @param array<string, mixed> $data */
    private function render(array $data, ?string $tag): string
    {
        return $this->routeServices->renderPageTemplate('calendar.php', $data, $tag === null ? 'Calendar' : '#' . $tag . ' - Calendar', 'calendar');
    }
}
