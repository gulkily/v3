<section class="stack three-taps" data-three-taps>
<script>document.currentScript.parentElement.setAttribute('data-three-taps-js', '');</script>
<?php if ($error !== null): ?>
  <p class="card three-taps-error" role="alert"><?= $e($error) ?></p>
<?php endif; ?>
  <form class="card stack" method="get" action="/find-your-people/" data-three-taps-form>
<?php $step = 0; foreach ($questions as $question): $step++; ?>
    <fieldset class="three-taps-step stack<?= $step === 1 ? ' is-current' : '' ?>" data-three-taps-step="<?= $step ?>">
      <legend><span class="meta"><?= $step ?> of 3</span> <?= $e($question['text']) ?></legend>
<?php foreach ($question['answers'] as $value => $label): ?>
      <label class="three-taps-choice"><input type="checkbox" name="<?= $e($question['key']) ?>[]" value="<?= $e($value) ?>"> <?= $e($label) ?></label>
<?php endforeach; ?>
      <p class="meta">Pick all that fit.</p>
      <div class="button-row" data-three-taps-next-row hidden><button type="button" data-three-taps-next disabled><?= $step === 3 ? 'Find your people' : 'Next' ?></button></div>
    </fieldset>
<?php endforeach; ?>
    <div class="button-row" data-three-taps-submit-row><button type="submit">Find your people</button></div>
    <div class="three-taps-progress stack" data-three-taps-progress hidden aria-live="polite"></div>
  </form>
  <ul hidden data-three-taps-routes>
<?php foreach ($routes as $route): ?>
    <li data-answers="<?= $e($route['answers']) ?>" data-room="<?= $e($route['room']) ?>" data-name="<?= $e($route['name']) ?>" data-href="<?= $e($route['href']) ?>"></li>
<?php endforeach; ?>
  </ul>
</section>
