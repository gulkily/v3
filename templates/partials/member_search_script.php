<?php
// Filters the member rows already on the page (Users, Agents): the closest [data-users-directory]
// holds [data-users-list], [data-users-search] and [data-users-none].
?>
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
