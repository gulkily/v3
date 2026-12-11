<?php
// Where to go on a new instance: shared by the getting started page (/start/) and the
// Local development page (/local/). $part is 'browse' (button row) or 'try' (forum actions);
// $compose false leaves out the compose line where the page already lists it.
?>
<?php if ($part === 'browse'): ?>
<div class="button-row button-row-natural">
  <a href="/threads/?view=all">Browse threads</a>
  <a href="/recent/">Recent posts</a>
  <a href="/themes/">Themes</a>
  <a href="/docs/">Documentation</a>
</div>
<?php else: ?>
<?php if ($compose ?? true): ?>
<p><a href="/compose/thread">Start a thread</a>, reply to a post, or <a href="/search/">search</a>.</p>
<?php endif; ?>
<p><?php if ($agentPageEnabled): ?><a href="/agent/start/">Connect your agent</a> · <?php endif; ?><a href="/tools/">Tools</a> · <a href="/about/">About the project</a></p>
<?php endif; ?>
