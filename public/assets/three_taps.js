// /find-your-people/ (Three Taps): one question at a time, then the room. The page's inline script
// marks the section before paint, so three_taps.css hides the later questions at once.
(function () {
  var root = document.querySelector('[data-three-taps]');
  if (!root) return;
  var form = root.querySelector('[data-three-taps-form]');
  var steps = Array.prototype.slice.call(root.querySelectorAll('[data-three-taps-step]'));
  var routes = {};
  Array.prototype.forEach.call(root.querySelectorAll('[data-three-taps-routes] li'), function (item) {
    routes[item.getAttribute('data-answers')] = { room: item.getAttribute('data-room'), name: item.getAttribute('data-name'), href: item.getAttribute('data-href') };
  });

  function picked(name) {
    return Array.prototype.map.call(form.querySelectorAll('input[name="' + name + '[]"]:checked'), function (input) { return input.value; });
  }

  function answers() {
    return { ai: picked('ai'), here: picked('here'), likes: picked('likes') };
  }

  function refresh(step) {
    var name = step.querySelector('input').name.replace('[]', '');
    step.querySelector('[data-three-taps-next]').disabled = name !== 'likes' && picked(name).length === 0;
  }

  // "Into it" and "Not for me" exclude each other; "Mixed feelings" goes with either.
  form.addEventListener('change', function (event) {
    var input = event.target;
    if (input.name === 'ai[]' && input.checked && (input.value === 'into' || input.value === 'not')) {
      var other = form.querySelector('input[name="ai[]"][value="' + (input.value === 'into' ? 'not' : 'into') + '"]');
      if (other) other.checked = false;
    }
    steps.forEach(refresh);
  });

  function show(index) {
    steps.forEach(function (step, i) { step.classList.toggle('is-current', i === index); });
    var first = steps[index].querySelector('input');
    if (first) first.focus();
  }

  function roomAddress(given) {
    var route = routes[given.ai.join(',') + '|' + given.here.join(',')];
    if (!route || !route.href) return null;
    var query = ['ai=' + given.ai.join(','), 'here=' + given.here.join(',')];
    if (given.likes.length) query.push('likes=' + given.likes.join(','));
    return { route: route, href: route.href + '?' + query.join('&') };
  }

  // "Finding your people": each line is ticked when its own work is done. The room thread
  // is really fetched (which also warms the cache for the visit), and its posts are counted.
  var TIMEOUT_MS = 8000;
  var progress = root.querySelector('[data-three-taps-progress]');

  var lines = null;

  function line(text) {
    var item = document.createElement('li');
    item.textContent = text;
    item.setAttribute('data-state', 'working');
    lines.appendChild(item);
    return item;
  }

  function fail(item, step, error, target) {
    item.setAttribute('data-state', 'failed');
    item.textContent = 'Your room didn’t load. ';
    var retry = document.createElement('button');
    retry.type = 'button';
    retry.textContent = 'Retry';
    retry.addEventListener('click', function () { finish(target); });
    var board = document.createElement('a');
    board.href = '/';
    board.textContent = 'Look around the board';
    var details = document.createElement('details');
    var summary = document.createElement('summary');
    summary.textContent = 'Details';
    var text = document.createElement('pre');
    text.textContent = 'Step: ' + step + '\nError: ' + error + '\nAddress: ' + target.href + '\nTimeout: ' + (TIMEOUT_MS / 1000) + ' s';
    details.appendChild(summary);
    details.appendChild(text);
    item.appendChild(retry);
    item.appendChild(document.createTextNode(' '));
    item.appendChild(board);
    item.appendChild(details);
  }

  function finish(target) {
    form.querySelectorAll('[data-three-taps-step]').forEach(function (step) { step.classList.remove('is-current'); });
    progress.hidden = false;
    progress.textContent = '';
    var heading = document.createElement('h2');
    heading.textContent = 'Finding your people…';
    lines = document.createElement('ul');
    progress.appendChild(heading);
    progress.appendChild(lines);
    line('Your answers match a room: ' + target.route.name).setAttribute('data-state', 'done');
    var opening = line('Opening ' + target.route.name);
    var controller = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = window.setTimeout(function () { if (controller) controller.abort(); }, TIMEOUT_MS);
    fetch(target.href, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.text();
      })
      .then(function (html) {
        window.clearTimeout(timer);
        opening.setAttribute('data-state', 'done');
        var counting = line('Counting posts there');
        var page = new DOMParser().parseFromString(html, 'text/html');
        var replies = Math.max(0, page.querySelectorAll('article.post-card[data-post-id]').length - 1);
        counting.textContent = replies === 0 ? 'No replies yet. You could be first.' : replies + (replies === 1 ? ' reply so far' : ' replies so far');
        counting.setAttribute('data-state', 'done');
        window.location.href = target.href;
      })
      .catch(function (error) {
        window.clearTimeout(timer);
        fail(opening, 'Opening ' + target.route.name, error && error.name === 'AbortError' ? 'Timed out' : String(error && error.message || error), target);
      });
  }

  window.ThreeTaps = { finish: finish };

  steps.forEach(function (step, i) {
    refresh(step);
    step.querySelector('[data-three-taps-next]').addEventListener('click', function () {
      if (i < steps.length - 1) {
        show(i + 1);
        return;
      }
      var target = roomAddress(answers());
      if (target) {
        finish(target);
      } else {
        form.submit();
      }
    });
  });
}());
