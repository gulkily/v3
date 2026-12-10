<?php
/**
 * A dialog's own π (dialog_pi cycle). Render it as the FIRST child of the element that carries
 * `data-pi-scope`: site.css hides that element's `.layer-advanced` parts while the box is off, and
 * dialog_pi.js turns every box off on each page load, Back/Forward included. No label text by design.
 *
 * @var string $piId unique on the page, e.g. 'board'
 */
if (!\ForumRewrite\View\LayerSetting::active()) {
    return;
}
$boxId = 'dialog-pi-' . preg_replace('/[^a-z0-9-]/', '-', strtolower((string) $piId));
?>
<input type="checkbox" class="dialog-pi__box" id="<?= $e($boxId) ?>" autocomplete="off" data-dialog-pi>
<label class="dialog-pi" for="<?= $e($boxId) ?>">π</label>
