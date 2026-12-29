<?php
/**
 * The one composer: body, then Post and the ··· menu, then Title and tools (full new post only).
 * Options (post format and theme) is a tool on the full composer and its own row on the others.
 * The body comes first so that on a phone it and Post fit above the keyboard; the optional Title and tags follow.
 * Attach image stays in the menu: it appears only once the browser knows the viewer may attach images,
 * and in the menu that never shifts the page.
 * thread_compose_form.php and reply_form.php set its options and include it (sharing their variables);
 * every composer on every site renders here.
 *
 * @var string $composerKind 'thread' | 'reply'
 */
$composerKind = (string) ($composerKind ?? 'thread');
$composerIsThread = $composerKind === 'thread';
$composerCompact = (bool) ($composerCompact ?? false);
$composerFull = $composerIsThread && !$composerCompact;
$composerAction = (string) ($composerAction ?? '');
$composerFormClass = (string) ($composerFormClass ?? 'stack');
$composerBodyRows = (int) ($composerBodyRows ?? 7);
$composerBodyPlaceholder = (string) ($composerBodyPlaceholder ?? '');
$composerSubmitLabel = (string) ($composerSubmitLabel ?? 'Post');
$composerAnonymousLabel = (string) ($composerAnonymousLabel ?? 'Post anonymously');
$composerMenuExtra = (string) ($composerMenuExtra ?? '');
$composerFormAttributes = (string) ($composerFormAttributes ?? '');
$composerHiddenFields = (string) ($composerHiddenFields ?? '');
// Fields a placement puts above the body, such as the pledge amount on a campaign thread.
$composerLeadFields = (string) ($composerLeadFields ?? '');
// Shown on the closed Tags tool as "#general #art"; compose_disclosure.js keeps it current.
$composerTagsSummary = implode(' ', array_map(static fn (string $tag): string => '#' . ltrim($tag, '#'), preg_split('/[\s,]+/', trim((string) $boardTags), -1, PREG_SPLIT_NO_EMPTY) ?: []));
$composerTagsOpen = $composerFull && ((string) $boardTags !== 'general' || ($error ?? null) !== null);
$composerEventSpan = (string) ($eventDate ?? '') !== '' && (string) ($eventEndDate ?? '') !== '' ? $eventDate . ' – ' . $eventEndDate : (string) ($eventDate ?? '');
$composerEventTime = (string) ($eventTime ?? '');
$composerEventEndTime = (string) ($eventEndTime ?? '');
$composerEventClock = $composerEventTime !== '' && $composerEventEndTime !== '' ? $composerEventTime . '–' . $composerEventEndTime : $composerEventTime;
$composerEventValues = array_values(array_filter([$composerEventSpan, $composerEventClock, (string) ($eventLocation ?? '')], static fn (string $value): bool => $value !== ''));
$composerEventOpen = $composerEventValues !== [] || $composerEventEndTime !== '' || (string) ($eventLink ?? '') !== '' || (string) ($eventWhen ?? '') !== '' || ($error ?? null) !== null;
$composerNormalizationStatus = static fn (string $field): string => <<<HTML
  <p class="meta compose-normalization-inline" data-role="compose-field-normalization-status" data-compose-field-status-for="{$field}" hidden>
    <span data-role="compose-field-normalization-message"></span>
    <button
      type="button"
      class="compose-normalization-inline-action"
      data-action="remove-unsupported-compose-characters"
      data-compose-field-remove-for="{$field}"
      hidden
    >Remove unsupported characters</button>
  </p>

HTML;
?>
<?php ob_start(); ?>
    <details class="compose-disclosure compose-tool compose-options" data-compose-disclosure="options">
      <summary>Options <span class="meta" data-role="compose-disclosure-summary"></span></summary>
      <div class="compose-options-list">
        <input type="hidden" name="body_format" value="plain">
        <label class="compose-options-row">
          <span class="compose-options-name">Formatted text <a class="compose-options-help" href="/docs/reference/markdown_syntax.md" target="_blank" rel="noopener" aria-label="Formatting help" title="Formatting help">?</a></span>
          <input type="checkbox" class="compose-switch" role="switch" name="body_format" value="markdown" data-role="markdown-toggle">
        </label>
        <label class="compose-options-row"<?= $composerIsThread ? '' : ' title="Counts only from the thread\'s author or an operator"' ?>>
          <span class="compose-options-name"><?= $composerIsThread ? 'Theme' : 'Thread theme' ?></span>
          <select name="theme" data-role="thread-theme-choice">
            <option value=""><?= $composerIsThread ? 'Site default' : 'Unchanged' ?></option>
<?php foreach (\ForumRewrite\View\ThreadTheme::choices($themeFlags) as $composerThemeChoice): ?>
            <option value="<?= $e($composerThemeChoice['name']) ?>"><?= $e($composerThemeChoice['label']) ?></option>
<?php endforeach; ?>
<?php if (!$composerIsThread): ?>
            <option value="none">Clear thread theme</option>
<?php endif; ?>
          </select>
        </label>
      </div>
    </details>
<?php $composerOptions = (string) ob_get_clean(); ?>
<?php
// A placement may be only the text and Post (a toy's panel): no ··· menu, so nothing to attach; no guest line, no Options.
// It may still take one picture that its page supplies ($composerPictureLabel): a checkbox, shown by
// that page's script, with the image fields under it for the preview and the upload.
$composerBodyOnly = (bool) ($composerBodyOnly ?? false);
$composerPictureLabel = $composerBodyOnly && ($imageContentEnabled ?? false) ? (string) ($composerPictureLabel ?? '') : '';
if ($composerBodyOnly) {
    $composerShowOptions = $audioContentEnabled = $postLocationEnabled = false;
    $imageContentEnabled = $composerPictureLabel !== '';
}
// A placement may leave Options out (the pledge form: a note has no format or theme to choose);
// the post is then plain, as an unticked Markdown box would make it.
if (!($composerShowOptions ?? true)) {
    $composerOptions = '    <input type="hidden" name="body_format" value="plain">' . "\n";
}
?>
<form method="post"<?= $composerAction !== '' ? ' action="' . $e($composerAction) . '"' : '' ?> class="<?= $e($composerFormClass) ?>" data-compose-form data-compose-kind="<?= $e($composerKind) ?>"<?= $composerFormAttributes ?>>
<?= $composerLeadFields ?>  <textarea name="body" data-compose-field-label="Body" rows="<?= $e($composerBodyRows) ?>" placeholder="<?= $e($composerBodyPlaceholder) ?>" aria-label="Body"><?= $e($body) ?></textarea>
<?= $composerNormalizationStatus('body') ?>
  <p class="meta compose-normalization-inline" data-role="compose-normalization-status" hidden>
    <span data-role="compose-normalization-message"></span>
  </p>
<?php if ($hashtagSelfTagsEnabled ?? false): ?>
<?php $composerSelfTags = \ForumRewrite\Support\ThreadLabels::selfTags((string) $body); ?>
  <p class="meta compose-tags-line" data-role="compose-tags"<?= $composerSelfTags === [] ? ' hidden' : '' ?>>Tags: <span data-role="compose-tags-list"><?= $e(implode(' ', array_map(static fn (string $label): string => '#' . $label, $composerSelfTags))) ?></span></p>
<?php endif; ?>
<?php if ($composerPictureLabel !== ''): ?>
  <label class="compose-picture" data-role="compose-picture" hidden><input type="checkbox" data-role="compose-picture-box"> <?= $e($composerPictureLabel) ?></label>
<?php endif; ?>
<?php if ($imageContentEnabled ?? false): ?>
<?= $partial('partials/image_compose_fields.php', ['imageChooseInMenu' => true]) ?>
<?php endif; ?>
<?php if ($audioContentEnabled ?? false): ?>
<?= $partial('partials/audio_compose_fields.php', []) ?>
<?php endif; ?>
<?php if ($postLocationEnabled ?? false): ?>
  <p class="meta post-location-status" role="status" aria-live="polite" hidden></p>
<?php endif; ?>
  <div class="compose-form-actions<?= $composerIsThread && $composerCompact ? ' compact-thread-compose-actions' : '' ?>">
    <button type="submit"><?= $e($composerSubmitLabel) ?></button>
<?php ob_start(); ?>
<?php if ($imageContentEnabled ?? false): ?>
        <button type="button" class="image-upload-choose" disabled>Attach image</button>
        <details class="image-upload-why">
          <summary aria-label="Why Attach image is unavailable" title="Why Attach image is unavailable"><span class="compose-options-help" aria-hidden="true">i</span></summary>
          <div class="meta" data-role="image-upload-why">Attaching an image needs JavaScript.</div>
        </details>
<?php endif; ?>
<?php if ($audioContentEnabled ?? false): ?>
        <button type="button" class="audio-upload-choose" disabled>Attach audio</button>
        <details class="audio-upload-why">
          <summary aria-label="Why Attach audio is unavailable" title="Why Attach audio is unavailable"><span class="compose-options-help" aria-hidden="true">i</span></summary>
          <div class="meta" data-role="audio-upload-why">Attaching audio needs JavaScript.</div>
        </details>
<?php endif; ?>
<?php if ($postLocationEnabled ?? false): ?>
        <button type="button" class="post-location-add" disabled>Add location</button>
        <details class="post-location-why">
          <summary aria-label="Why Add location is unavailable" title="Why Add location is unavailable"><span class="compose-options-help" aria-hidden="true">i</span></summary>
          <div class="meta" data-role="post-location-why">Adding a location needs JavaScript.</div>
        </details>
<?php endif; ?>
        <button type="submit" data-action="submit-anonymous-compose"><?= $e($composerAnonymousLabel) ?></button>
        <button type="button" data-action="save-compose-outbox" disabled>Save to Outbox</button>
<?= $composerMenuExtra ?>
        <button type="button" class="compose-clear-button" data-action="clear-compose-fields">Discard draft</button>
<?php $composerMenuItems = (string) ob_get_clean(); ?>
<?php if (!$composerBodyOnly): ?>
<?= $partial('partials/compose_action_menu.php', ['composeActionMenuItems' => $composerMenuItems]) ?>
<?php endif; ?>
  </div>
<?php if ($composerBodyOnly): ?>
<?php elseif ($composeChooseNameEnabled ?? true): ?>
  <p class="meta compose-guest-note">Posting as guest · <a href="/account/key/#choose-name" data-action="compose-choose-name">Choose a name</a></p>
<?php else: ?>
  <p class="meta compose-guest-note">Posting as guest</p>
<?php endif; ?>
<?php if ($composerFull): ?>
  <input type="text" name="subject" class="compose-title" data-compose-field-label="Subject" aria-label="Title" placeholder="Title — or we’ll use your first line" value="<?= $e($subject) ?>">
<?= $composerNormalizationStatus('subject') ?>
<?php endif; ?>
<?php if ($composerFull): ?>
  <div class="compose-tools">
    <details class="compose-disclosure compose-tool" data-compose-disclosure="tags"<?= $composerTagsOpen ? ' open' : '' ?>>
      <summary>Tags <span class="meta" data-role="compose-disclosure-summary"><?= $e($composerTagsSummary) ?></span></summary>
      <label>Tags<input type="text" name="board_tags" autocapitalize="none" value="<?= $e($boardTags) ?>"></label>
<?= $composerNormalizationStatus('board_tags') ?>
    </details>
<?php if ($eventSupportEnabled ?? false): ?>
    <details class="compose-disclosure compose-tool" data-compose-disclosure="event"<?= $composerEventOpen ? ' open' : '' ?>>
      <summary>Event <span class="meta" data-role="compose-disclosure-summary"><?= $e(implode(' · ', $composerEventValues)) ?></span></summary>
<?php if ($eventWhenEnabled ?? false): ?>
      <div class="compose-event-when" data-role="event-when">
        <label>When<input type="text" name="event_when" maxlength="<?= \ForumRewrite\Calendar\EventPhraseReader::MAX_LENGTH ?>" autocomplete="off" placeholder="next Friday at 7" value="<?= $e($eventWhen ?? '') ?>"></label>
        <button type="submit" name="event_when_fill" value="1" formnovalidate data-action="fill-event-when">Fill</button>
      </div>
      <p class="meta" data-role="event-when-status"<?= (string) ($eventWhenStatus ?? '') === '' ? ' hidden' : '' ?>><?= $e($eventWhenStatus ?? '') ?></p>
<?php if ($composerEventDateFixed ?? false): ?>
      <input type="hidden" name="event_date_fixed" value="1">
<?php endif; ?>
<?php endif; ?>
      <label>Date<input type="date" name="event_date" value="<?= $e($eventDate ?? '') ?>"<?= ($composerEventDateFixed ?? false) ? ' readonly' : '' ?>></label>
      <label>Until<input type="date" name="event_end_date" value="<?= $e($eventEndDate ?? '') ?>"></label>
      <div class="compose-event-times">
        <label>Time<input type="time" name="event_time" value="<?= $e($eventTime ?? '') ?>"></label>
        <label>Ends<input type="time" name="event_end_time" value="<?= $e($eventEndTime ?? '') ?>"></label>
      </div>
      <label>Place<input type="text" name="event_location" value="<?= $e($eventLocation ?? '') ?>"></label>
      <label>Link<input type="text" name="event_link" value="<?= $e($eventLink ?? '') ?>"></label>
    </details>
<?php endif; ?>
<?= $composerOptions ?>
  </div>
<?php else: ?>
<?= $composerOptions ?>
<?php endif; ?>
<?= $composerHiddenFields ?>
</form>
