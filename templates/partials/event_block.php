<?php /* Generated from templates/definitions/event_block.html by ./v3 render-definitions. Edit the definition, not this file. */ use ForumRewrite\View\RenderDefinitions\Runtime as RD; ?>
<?php $eventDate = RD::s(($thread['event_date'] ?? null)); ?>
<?php $eventEndDate = RD::s(($thread['event_end_date'] ?? null)); ?>
<?php $eventTime = RD::eventTime(($thread ?? null), ($showEventTimeRange ?? null)); ?>
<?php $eventLocation = RD::s(($thread['event_location'] ?? null)); ?>
<?php $eventLink = RD::s(($thread['event_link'] ?? null)); ?>
<?php $eventWhen = ''; ?>
<?php if (RD::truthy(($eventWhenEnabled ?? null))): ?>
<?php $eventWhen = RD::s(($thread['event_when'] ?? null)); ?>
<?php endif; ?>
<?php if ((RD::truthy(($eventSupportEnabled ?? null)) && ($eventDate !== ''))): ?>
<p class="event-block" data-event-block>
  <span class="event-block__date">📅 <?= $e($eventDate) ?><?php if (($eventEndDate !== '')): ?> – <?= $e($eventEndDate) ?><?php endif; ?><?php if (($eventTime !== '')): ?> at <?= $e($eventTime) ?><?php endif; ?></span>
<?php if (($eventWhen !== '')): ?>
  <span class="event-block__when"> · “<?= $e($eventWhen) ?>”</span>
<?php endif; ?>
<?php if (($eventLocation !== '')): ?>
  <span class="event-block__location"> · <?= $e($eventLocation) ?></span>
<?php endif; ?>
<?php if (RD::truthy(RD::isHttp($eventLink))): ?>
  <span class="event-block__link"> · <a href="<?= $e($eventLink) ?>"><?= $e($eventLink) ?></a></span>
<?php elseif (($eventLink !== '')): ?>
  <span class="event-block__link"> · <?= $e($eventLink) ?></span>
<?php endif; ?>
</p>
<?php endif; ?>
