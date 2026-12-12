<?php $memberCount = count($users); ?>
<section class="stack users-page" data-users-directory<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
  <?= $partial('partials/dialog_pi.php', ['piId' => 'crew']) ?>
  <h1 class="visually-hidden">Users</h1>
  <div class="board-toolbar">
<?= $indent($partial('partials/users_tabs.php', ['usersTab' => 'members', 'pendingCount' => $pendingCount, 'memberOnly' => true]), 2) ?>
<?php if ($users !== []): ?>
<?= $indent($partial('partials/board_sort.php', ['sortOptions' => $sortOptions, 'sortLabel' => $sortLabel]), 2) ?>
    <input type="search" class="board-toolbar__search" data-users-search placeholder="Search <?= $e($memberCount) ?> members" aria-label="Search members" autocomplete="off" autocapitalize="none" spellcheck="false">
<?php endif; ?>
  </div>
<?php if ($users === []): ?>
  <article class="card">
    <p>No members yet.</p>
  </article>
<?php else: ?>
  <div class="thread-rows" data-users-list>
<?php foreach ($users as $user): ?>
<?= $partial('partials/member_row.php', ['user' => $user, 'identities' => !empty($layerPublicInformationEnabled) ? ($directoryIdentities[$user['username_token']] ?? []) : []]) ?>
<?php endforeach; ?>
  </div>
  <p class="meta" data-users-none hidden>No members match.</p>
  <script>
    // Search the list already on the page; without JavaScript the full list shows in the chosen sort order.
    (function (root) {
      var rows = Array.prototype.slice.call(root.querySelector('[data-users-list]').children);
      var search = root.querySelector('[data-users-search]');
      var none = root.querySelector('[data-users-none]');
      search.addEventListener('input', function () {
        var query = search.value.trim().toLowerCase();
        var shown = 0;
        rows.forEach(function (row) {
          row.hidden = query !== '' && row.dataset.userName.indexOf(query) === -1;
          shown += row.hidden ? 0 : 1;
        });
        none.hidden = shown > 0;
      });
    })(document.currentScript.closest('[data-users-directory]'));
  </script>
<?php endif; ?>
<?= $partial('partials/listing_query_footer.php', ['listingQuery' => $listingQuery ?? null]) ?>
</section>
