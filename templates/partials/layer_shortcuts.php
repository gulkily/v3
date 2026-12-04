<?php
// Layered interface, beginner layer: plain links to what people usually want from the board
// controls (inventory item 16a). The ✕ turns beginner off ("I already know this stuff") and
// leaves advanced as it is; it works as a plain link, and layer_switch.js makes it instant.
use ForumRewrite\Http\BoardViewOptions;
?>
<nav class="layer-shortcuts layer-beginner" aria-label="Shortcuts">
  <a class="nav-link" href="<?= $e(BoardViewOptions::threadsHref('all', 'newest')) ?>">What's new</a>
  <a class="nav-link" href="<?= $e(BoardViewOptions::threadsHref('all', 'top')) ?>">Most liked</a>
  <a class="layer-dismiss" href="<?= $e($layerBeginnerOffHref) ?>" data-layer-beginner="0" aria-label="I already know this stuff" title="I already know this stuff">✕</a>
</nav>
