<!--[if lt IE 9]>
<style>
.account-menu__panel { position: static; }
.account-menu__more { display: none; }
</style>
<script>
(function () {
  var all = document.getElementsByTagName('*'), el, at, v;
  for (var i = 0; i < all.length; i++) {
    el = all[i];
    at = el.getAttributeNode ? el.getAttributeNode('hidden') : null;
    v = el.getAttribute('hidden');
    if ((at && at.specified) || (v !== null && typeof v !== 'undefined')) {
      el.style.display = 'none';
    }
  }
})();
</script>
<![endif]-->
