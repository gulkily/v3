<?php
/**
 * View query for a list built from a database query, in its dialog's π layer (dialog_pi cycle).
 * Render inside the list's [data-pi-scope], after its π.
 *
 * @var ?array{queryKey:string,queryLabel:string,querySql:string} $listingQuery
 */
if (empty($listingQuery)) {
    return;
}
?>
  <footer class="listing-query-footer<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>">
<?= $partial('partials/query_action.php', $listingQuery) ?>
  </footer>
