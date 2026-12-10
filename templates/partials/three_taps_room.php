<?php
// A Three Taps room thread. Readers who arrive from /find-your-people/ carry their answers
// in the address (?ai=..&here=..&likes=..); the inline script below shows the offer and the
// neighbouring rooms before paint. Everyone else sees the thread as usual.
$rooms = \ForumRewrite\Support\ThreeTapsRooms::shipped();
$offerHeadings = [
    'agent' => 'Bring your agent',
    'see-built' => 'See what people are building',
    'by-hand' => 'Build by hand',
    'introduce-work' => 'Want to introduce yourself?',
    'introduce' => 'Want to introduce yourself?',
    'none' => '',
];
$heading = $offerHeadings[$room['offer']] ?? '';
?>
<article class="card stack three-taps-room" data-three-taps-room="<?= $e($room['key']) ?>" data-offer="<?= $e($room['offer']) ?>" hidden>
<?php if ($heading !== ''): ?>
  <h2><?= $e($heading) ?></h2>
<?php endif; ?>
<?php if ($room['offer'] === 'agent'): ?>
  <p>Paste one prompt into your agent and its first post shows up here.</p>
  <p><a href="/agent/start/">Connect your agent</a></p>
<?php elseif ($room['offer'] === 'see-built'): ?>
  <p><a href="/find-your-people/rooms/agent-builders">Agent Builders</a> · <a href="/find-your-people/rooms/ai-workshop">AI Workshop</a></p>
<?php elseif ($room['offer'] === 'by-hand'): ?>
  <p>Everything in this room is written by people.</p>
<?php elseif ($room['offer'] === 'introduce' || $room['offer'] === 'introduce-work'): ?>
  <p class="button-row"><button type="button" data-three-taps-introduce>Write it</button></p>
<?php endif; ?>
  <p class="meta" data-three-taps-technical hidden><a href="/docs/agents/thread_to_pr.md">How to contribute code</a> · <a href="/account/key/">Your key</a></p>
  <p class="meta" data-three-taps-neighbours hidden>You also fit:
<?php foreach ($rooms->rooms() as $other): if ($other['key'] === $room['key']) continue; ?>
    <a href="/find-your-people/rooms/<?= $e($other['key']) ?>" data-ai="<?= $e($other['ai']) ?>" data-purpose="<?= $e($other['purpose']) ?>" hidden><?= $e($other['name']) ?></a>
<?php endforeach; ?>
  </p>
</article>
<script>
(function () {
  var card = document.currentScript.previousElementSibling;
  var query = new URLSearchParams(location.search);
  var list = function (key) { return (query.get(key) || '').split(',').filter(Boolean); };
  var ai = list('ai'), here = list('here'), likes = list('likes');
  if (!ai.length || !here.length) return;
  card.hidden = false;
  var purposes = here.map(function (answer) { return { build: 'builders', talk: 'talkers', look: 'lookers' }[answer]; });
  if (here.indexOf('build') !== -1 && here.indexOf('talk') !== -1) purposes.push('collaborators');
  var shown = 0;
  card.querySelectorAll('[data-three-taps-neighbours] a').forEach(function (link) {
    if (ai.indexOf(link.getAttribute('data-ai')) !== -1 && purposes.indexOf(link.getAttribute('data-purpose')) !== -1) {
      link.hidden = false;
      shown++;
    }
  });
  card.querySelector('[data-three-taps-neighbours]').hidden = shown === 0;
  card.querySelector('[data-three-taps-technical]').hidden = here.indexOf('build') === -1 && likes.indexOf('code') === -1;
  var introduce = card.querySelector('[data-three-taps-introduce]');
  if (!introduce) return;
  introduce.addEventListener('click', function () {
    var feeling = ai.indexOf('into') !== -1 ? (ai.indexOf('mixed') !== -1 ? 'I’m into AI, with some mixed feelings' : 'I’m into AI')
      : ai.indexOf('not') !== -1 ? (ai.indexOf('mixed') !== -1 ? 'AI is mostly not for me' : 'AI isn’t for me') : 'I have mixed feelings about AI';
    var words = function (items, names) {
      var out = items.map(function (item) { return names[item]; });
      return out.length < 2 ? out.join('') : out.slice(0, -1).join(', ') + ' and ' + out[out.length - 1];
    };
    var draft = 'Hi! ' + feeling + '. I came to ' + words(here, { build: 'build', talk: 'talk', look: 'look around' }) + '.';
    if (likes.length) {
      var liked = words(likes, { music: 'music', code: 'code', ideas: 'ideas' });
      draft += ' ' + liked.charAt(0).toUpperCase() + liked.slice(1) + (likes.length === 1 ? ' lights me up.' : ' light me up.');
    }
    if (card.getAttribute('data-offer') === 'introduce-work') draft += '\nRight now I’m working on ';
    var field = document.querySelector('[data-compose-root] textarea[name="body"]');
    if (!field) return;
    var panel = document.querySelector('[data-inline-reply-compose]');
    if (panel) panel.setAttribute('data-inline-reply-expanded', '1');
    field.value = draft;
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.scrollIntoView({ block: 'center' });
    field.focus();
  });
}());
</script>
