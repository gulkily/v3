<?php
/**
 * Month grids over event threads. Every viewer gets the same markup.
 *
 * @var bool $calendarEnabled
 * @var ?string $calendarTag
 * @var string $calendarBase
 * @var string $calendarWeekStart the site's first day of the week, 'sunday' or 'monday'
 */
$mondayFirst = ($calendarWeekStart ?? 'sunday') === 'monday';
$weekdays = $mondayFirst ? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
?>
<section class="stack calendar"<?= !empty($layerPublicInformationEnabled) ? ' data-layer-calendar' : '' ?><?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?><?= $mondayFirst ? ' data-calendar-week-start="monday"' : '' ?>>
  <?= $partial('partials/dialog_pi.php', ['piId' => 'calendar']) ?>
<?php if ($calendarTag === null): ?>
  <h1 class="visually-hidden">Calendar</h1>
<?php endif; ?>
<?php if (!$calendarEnabled || $calendarTag !== null): ?>
  <article class="card">
<?php if ($calendarTag !== null): ?>
    <h1>#<?= $e($calendarTag) ?></h1>
<?php endif; ?>
<?php if (!$calendarEnabled): ?>
    <p>Events are off on this site. <a href="/tools/feature-flags/#flag-FORUM_EVENT_SUPPORT_ENABLED">Feature Flags</a></p>
<?php endif; ?>
  </article>
<?php endif; ?>
<?php if ($calendarEnabled): ?>
<script>
  // Week starts on (Preferences): this browser's choice of Sunday or Monday wins over the site's
  // order, which the server drew. When they differ, the grids stay hidden (calendar.css) while
  // the page loads, so the site's order never shows; the script after the last month moves the
  // day squares into the chosen weeks before paint.
  window.forumCalendarWeeks = (function () {
    var section = document.querySelector('.calendar');
    var site = section.getAttribute('data-calendar-week-start') === 'monday' ? 'monday' : 'sunday';
    var shown = site;
    var chosen = function () {
      var day = null;
      try { day = localStorage.getItem((window.forumBrowserRuntime || {}).weekStartStorageKey || ''); } catch (e) {}
      return day === 'sunday' || day === 'monday' ? day : site;
    };
    var blank = function (row) {
      row.appendChild(document.createElement('td')).className = 'calendar-day calendar-day--outside';
    };
    // Moves the existing squares, so links, marks and the today ring stay as they are.
    var layOut = function (table, day) {
      var names = table.tHead.rows[0];
      if (day === 'monday') names.appendChild(names.cells[0]);
      else names.insertBefore(names.cells[6], names.cells[0]);
      var squares = table.querySelectorAll('[data-calendar-day]');
      var date = squares[0].getAttribute('data-calendar-day').split('-');
      var before = (new Date(Date.UTC(+date[0], date[1] - 1, 1)).getUTCDay() + (day === 'monday' ? 6 : 0)) % 7;
      var weeks = document.createElement('tbody');
      var row = weeks.appendChild(document.createElement('tr'));
      for (var index = 0; index < before; index++) blank(row);
      for (var square = 0; square < squares.length; square++) {
        if (row.cells.length === 7) row = weeks.appendChild(document.createElement('tr'));
        row.appendChild(squares[square]);
      }
      while (row.cells.length < 7) blank(row);
      table.replaceChild(weeks, table.tBodies[0]);
    };
    if (chosen() !== site) section.setAttribute('data-calendar-weeks-pending', '');
    return function () {
      var day = chosen();
      if (day !== shown) {
        var tables = section.querySelectorAll('.calendar-grid');
        for (var index = 0; index < tables.length; index++) layOut(tables[index], day);
        shown = day;
      }
      section.removeAttribute('data-calendar-weeks-pending');
    };
  })();
</script>
<?php foreach ($calendarMonths as $monthIndex => $month): ?>
  <article class="card calendar-month">
<?php if ($monthIndex === array_key_first($calendarMonths)): ?>
    <nav class="calendar-nav meta" aria-label="Months">
      <a href="<?= $e($calendarPrevious) ?>" rel="prev">← Earlier</a>
      <a href="<?= $e($calendarBase) ?>" data-calendar-today hidden>Today</a>
      <a href="<?= $e($calendarNext) ?>" rel="next">Later →</a>
<?php if ($calendarTag !== null): ?>
      <a href="/calendar">All events</a>
<?php endif; ?>
      <a href="#" role="button" class="calendar-titles-toggle" data-calendar-titles aria-pressed="false" hidden>Show titles</a>
    </nav>
<?php if ($calendarFeedEnabled ?? false): ?>
<?php $calendarFeed = $calendarBase . '.ics'; ?>
    <details class="calendar-subscribe meta" data-calendar-subscribe<?= !empty($layerPublicInformationEnabled) ? \ForumRewrite\View\LayerSetting::expandAttribute() : '' ?>>
      <summary>Subscribe</summary>
      <p>
        <a href="<?= $e($calendarFeed) ?>" data-calendar-subscribe-google hidden>Add to Google Calendar</a>
        <a href="<?= $e($calendarFeed) ?>" data-calendar-subscribe-webcal hidden>Other calendar apps</a>
        <a href="<?= $e($calendarFeed) ?>" data-calendar-subscribe-file>.ics</a>
      </p>
      <input class="calendar-subscribe__url" type="text" readonly value="<?= $e($calendarFeed) ?>" aria-label="Calendar feed address" data-calendar-subscribe-url>
      <p>Google refreshes subscribed calendars every few hours.</p>
    </details>
<?php endif; ?>
<?php endif; ?>
    <?= \ForumRewrite\View\ZoomTable::open('calendar', 0, $month['label'], 'text') ?>
      <table class="calendar-grid">
        <caption><?= $e($month['label']) ?></caption>
        <thead>
          <tr><?php foreach ($weekdays as $weekday): ?><th scope="col"><?= $e($weekday) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
<?php foreach ($month['weeks'] as $week): ?>
          <tr>
<?php foreach ($week as $cell): ?>
<?php if ($cell === null): ?>
            <td class="calendar-day calendar-day--outside"></td>
<?php else: ?>
<?php
  // One-word lowercase all-day events name the day (DayLabel); they sit beside the date, not in the event slots.
  $labels = [];
  $dayEvents = [];
  foreach ($cell['entries'] as $entry) {
      if (\ForumRewrite\Calendar\DayLabel::applies($entry, $threadTitle($entry))) {
          $labels[] = $entry;
      } else {
          $dayEvents[] = $entry;
      }
  }
  $shown = array_slice($dayEvents, 0, $calendarEntriesPerCell);
  $more = count($dayEvents) - count($shown);
?>
            <td class="calendar-day calendar-day--<?= $e($cell['mark']) ?><?= $labels !== [] ? ' calendar-day--labelled' : '' ?>" data-calendar-day="<?= $e($cell['date']) ?>" data-calendar-mark="<?= $e($cell['mark']) ?>">
              <a class="calendar-day__number" href="<?= $e($calendarBase . '/' . $cell['date']) ?>" aria-label="<?= $e($cell['date'] . ($cell['mark'] === 'empty' ? '' : ', ' . $cell['mark'] . ', ' . count($cell['entries']) . (count($cell['entries']) === 1 ? ' event' : ' events'))) ?>"><?= (int) $cell['day'] ?><?php if ($dayEvents !== []): ?><span class="calendar-day__count" aria-hidden="true"><?= count($dayEvents) ?></span><?php endif; ?></a><?php if ($labels !== []): ?> <span class="calendar-day__labels"><?php foreach ($labels as $labelIndex => $label): ?><?= $labelIndex > 0 ? ' ' : '' ?><a class="calendar-day__label" href="/threads/<?= $e($label['root_post_id']) ?>"><?= $e($threadTitle($label)) ?></a><?php endforeach; ?></span><?php endif; ?>
<?php if ($shown !== []): ?>
              <ul class="calendar-day__entries">
<?php foreach ($shown as $entry): ?>
                <li class="calendar-entry<?= $entry['event_state'] === 'confirmed' ? ' calendar-entry--confirmed' : '' ?>"><a href="/threads/<?= $e($entry['root_post_id']) ?>"><?= $entry['event_state'] === 'confirmed' ? '<span class="calendar-entry__state" aria-label="confirmed">✓</span> ' : '' ?><?= $e($threadTitle($entry)) ?></a></li>
<?php endforeach; ?>
              </ul>
<?php endif; ?>
<?php if ($more > 0): ?>
              <a class="calendar-day__more meta" href="<?= $e($calendarBase . '/' . $cell['date']) ?>">+<?= $more ?> more</a>
<?php endif; ?>
            </td>
<?php endif; ?>
<?php endforeach; ?>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    <?= \ForumRewrite\View\ZoomTable::close() ?>
  </article>
<?php endforeach; ?>
<?php endif; ?>
<?php if (!empty($listingQuery)): ?>
  <?php // The months are separate cards, so View query gets a small card of its own (loose_elements). ?>
  <div class="card calendar-query<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
<?= $partial('partials/listing_query_footer.php', ['listingQuery' => $listingQuery]) ?>
  </div>
<?php endif; ?>
</section>
<?php if ($calendarEnabled): ?>
<script>
  forumCalendarWeeks();
  // Back to a calendar the browser kept in memory: the choice may have changed since.
  window.addEventListener('pageshow', function (event) { if (event.persisted) forumCalendarWeeks(); });
  // A phone shows counts by default; the viewer can switch to tiny titles, remembered in this browser.
  (function () {
    var section = document.querySelector('.calendar');
    var button = document.querySelector('[data-calendar-titles]');
    var key = 'calendar-titles';
    var show = function (on) {
      section.classList.toggle('calendar--titles', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
      button.textContent = on ? 'Hide titles' : 'Show titles';
    };
    // With the layered interface, the calendar's own π shows titles too (dialog_pi.js), without
    // touching the remembered preference.
    var pi = section.hasAttribute('data-layer-calendar') ? section.querySelector(':scope > [data-dialog-pi]') : null;
    var update = function () {
      var preferred = false;
      try { preferred = localStorage.getItem(key) === 'on'; } catch (e) {}
      var advanced = !!(pi && pi.checked);
      show(advanced || preferred);
      button.hidden = advanced;
    };
    update();
    if (pi) section.addEventListener('forum:pi-change', update);
    button.addEventListener('click', function (event) {
      event.preventDefault();
      var on = !section.classList.contains('calendar--titles');
      show(on);
      try { if (on) { localStorage.setItem(key, 'on'); } else { localStorage.removeItem(key); } } catch (e) {}
    });
  })();
  // Before paint: the feed links need this page's own origin (cached pages are the same for every
  // viewer), so they are filled here. Without script, the .ics link and the relative address remain.
  (function () {
    var panel = document.querySelector('[data-calendar-subscribe]');
    if (!panel) return;
    var file = panel.querySelector('[data-calendar-subscribe-file]');
    var feed = location.origin + file.getAttribute('href');
    var google = panel.querySelector('[data-calendar-subscribe-google]');
    var webcal = panel.querySelector('[data-calendar-subscribe-webcal]');
    google.href = 'https://calendar.google.com/calendar/render?cid=' + encodeURIComponent(feed);
    webcal.href = feed.replace(/^https?:/, 'webcal:');
    google.hidden = false;
    webcal.hidden = false;
    panel.querySelector('[data-calendar-subscribe-url]').value = feed;
  })();
  // Before paint, in the viewer's own time zone: mark today, or offer Today when its month is not shown.
  (function () {
    var now = new Date();
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var today = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    var cell = document.querySelector('[data-calendar-day="' + today + '"]');
    if (cell) {
      cell.classList.add('calendar-day--today');
      cell.querySelector('.calendar-day__number').setAttribute('aria-current', 'date');
      return;
    }
    var link = document.querySelector('[data-calendar-today]');
    link.setAttribute('href', link.getAttribute('href') + '?month=' + today.slice(0, 7));
    link.hidden = false;
  })();
</script>
<?php endif; ?>
