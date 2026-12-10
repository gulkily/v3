<?php
/**
 * Operator cockpit annunciator (FORUM_OPERATOR_COCKPIT_ENABLED): ten modules in
 * two fixed rows. Only warning, caution and advisory light a module; everything
 * else stays quiet. Each module reads as its name, a plain question and the answer;
 * the name links to where an operator acts on it. How each value is checked (its
 * source) sits behind the card's π. Rendered on the server, so it works without JavaScript.
 *
 * @var list<\ForumRewrite\Cockpit\StatusResult> $statusResults
 */
use ForumRewrite\Cockpit\StatusBoard;
use ForumRewrite\Cockpit\StatusModules;
use ForumRewrite\Cockpit\StatusResult;
?>
  <article class="card annunciator" aria-labelledby="annunciator-heading"<?= \ForumRewrite\View\LayerSetting::active() ? ' data-pi-scope' : '' ?>>
    <?= $partial('partials/dialog_pi.php', ['piId' => 'annunciator']) ?>
    <h2 class="visually-hidden" id="annunciator-heading">Status</h2>
<?php foreach (StatusBoard::AREAS as $areaKey => $areaLabel): ?>
<?php $areaResults = array_values(array_filter($statusResults, static fn (StatusResult $result): bool => $result->area === $areaKey)); ?>
    <section class="annunciator-row" aria-labelledby="annunciator-<?= $e($areaKey) ?>">
      <h3 class="annunciator-area" id="annunciator-<?= $e($areaKey) ?>"><?= $e($areaLabel) ?></h3>
      <ul class="annunciator-modules">
<?php foreach ($areaResults as $result): ?>
<?php $info = StatusModules::info($result->module); ?>
        <li class="annunciator-module" data-module="<?= $e($result->module) ?>" data-level="<?= $e($result->level) ?>">
          <div class="annunciator-module-head">
            <svg class="annunciator-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= $e($info['icon']) ?>"/></svg>
<?php $link = StatusModules::link($result); ?>
<?php if ($link !== null): ?>
            <a class="annunciator-name" href="<?= $e($link) ?>"><?= $e($info['label']) ?></a>
<?php else: ?>
            <span class="annunciator-name"><?= $e($info['label']) ?></span>
<?php endif; ?>
<?php if ($result->isLit()): ?>
            <span class="annunciator-pill" data-level="<?= $e($result->level) ?>"><?= $e(StatusModules::LEVEL_WORDS[$result->level]) ?></span>
<?php endif; ?>
          </div>
          <p class="annunciator-question"><?= $e($info['question']) ?></p>
          <p class="annunciator-value"><?= $e($result->value) ?></p>
<?php if ($result->isLit() && $result->reason !== ''): ?>
          <p class="annunciator-reason" title="<?= $e($result->reason) ?>"><?= $e($result->reason) ?></p>
<?php endif; ?>
<?php if ($result->level === StatusResult::FAILED): ?>
          <details class="annunciator-details"><summary>Details</summary><pre><?= $e($result->detail !== '' ? $result->detail : $result->reason) ?></pre></details>
<?php elseif ($result->level === StatusResult::NO_SOURCE && $result->reason !== ''): ?>
          <p class="annunciator-reason"><?= $e($result->reason) ?></p>
<?php endif; ?>
<?php if ($result->source !== 'none' && $result->level !== StatusResult::NO_SOURCE): ?>
          <code class="annunciator-source layer-advanced"><?= $e($result->source) ?></code>
<?php endif; ?>
        </li>
<?php endforeach; ?>
      </ul>
    </section>
<?php endforeach; ?>
  </article>
