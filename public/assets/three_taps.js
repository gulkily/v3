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

  // Overridden by the progress step once it is loaded; until then, go straight there.
  window.ThreeTaps = window.ThreeTaps || {};
  window.ThreeTaps.finish = window.ThreeTaps.finish || function (target) { window.location.href = target.href; };

  steps.forEach(function (step, i) {
    refresh(step);
    step.querySelector('[data-three-taps-next]').addEventListener('click', function () {
      if (i < steps.length - 1) {
        show(i + 1);
        return;
      }
      var target = roomAddress(answers());
      if (target) {
        window.ThreeTaps.finish(target, root);
      } else {
        form.submit();
      }
    });
  });
}());
