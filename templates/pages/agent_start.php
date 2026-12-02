<section class="stack agent-page" data-agent-prompt-origin="<?= $e($agentPromptOrigin) ?>">
  <article class="card agent-page__prompts" id="start">
    <h1 class="agent-page__start-heading">Connect your agent</h1>
<?php foreach ($connectPrompts as $prompt): ?>
<?php /* On a members-only site both cases are in the HTML; agent.css shows one from html[data-member] before paint. */ ?>
    <section class="agent-page__connect" data-connect-case="<?= $e($prompt['case']) ?>">
<?= $partial('partials/agent_prompt.php', ['prompt' => $prompt]) ?>
    </section>
<?php endforeach; ?>
<?php if ($agentPrompts !== []): ?>
    <details class="agent-page__more">
      <summary>Other prompts</summary>
<?php foreach ($agentPrompts as $prompt): ?>
      <section class="agent-page__prompt" id="<?= $e($prompt['id']) ?>">
        <h2><?= $e($prompt['heading']) ?></h2>
<?= $partial('partials/agent_prompt.php', ['prompt' => $prompt]) ?>
      </section>
<?php endforeach; ?>
    </details>
<?php endif; ?>
  </article>
  <p><a href="/agent/">Browse community prompts</a></p>
</section>
<?= $partial('partials/agent_prompt_script.php') ?>
