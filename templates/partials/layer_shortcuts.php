<?php
// Layered interface, beginner layer: plain links to what people usually want from the board
// controls (inventory item 16a). The ✕ turns beginner off ("I already know this stuff") and
// leaves advanced as it is; it works as a plain link, and layer_switch.js makes it instant.
// The shortcut matching the board's view, sort and tag is marked like board_sort.php's options.
use ForumRewrite\Http\BoardViewOptions;
$shortcutView = $view ?? '';
$shortcutTag = $tag ?? '';
$shortcuts = [['newest', "What's new"], ['top', 'Most liked']];
?>
<nav class="layer-shortcuts layer-beginner" aria-label="Shortcuts">
<?php foreach ($shortcuts as [$shortcutSort, $shortcutLabel]): ?>
<?php $shortcutActive = $shortcutView === 'all' && ($sort ?? '') === $shortcutSort && $shortcutTag === ''; ?>
  <a class="nav-link<?= $shortcutActive ? ' is-active' : '' ?>"<?= $shortcutActive ? ' aria-current="true"' : '' ?> href="<?= $e(BoardViewOptions::threadsHref('all', $shortcutSort)) ?>"><?= $shortcutLabel /* fixed text above */ ?></a>
<?php endforeach; ?>
  <a class="layer-dismiss" href="<?= $e($layerBeginnerOffHref) ?>" data-layer-beginner="0" aria-label="I already know this stuff" title="I already know this stuff">✕</a>
</nav>
