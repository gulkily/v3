// Attached audio (MediaEmbedRenderer::renderAudio): swap the browser's own player for the site's
// play bar (play/pause, a seek line, elapsed and total time). One thing plays at a time: starting a
// recording pauses the others and closes any open embed player. Without this script the native
// controls stay, so audio always plays.
(function () {
  'use strict';
  function clock(seconds) {
    seconds = Math.max(0, Math.floor(seconds || 0));
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
  }
  function setup(root) {
    if (root.__audioReady) return;
    root.__audioReady = true;
    var audio = root.querySelector('audio');
    var bar = root.querySelector('.post-audio__bar');
    var play = root.querySelector('.post-audio__play');
    var seek = root.querySelector('.post-audio__seek');
    var elapsed = root.querySelector('[data-role="elapsed"]');
    if (!audio || !bar || !play || !seek) return;
    audio.controls = false;
    audio.hidden = true;
    bar.hidden = false;
    var label = play.getAttribute('aria-label') || 'Play';
    var dragging = false;
    function show() {
      var playing = !audio.paused && !audio.ended;
      play.firstElementChild.textContent = playing ? '❚❚' : '▶';
      play.setAttribute('aria-label', playing ? label.replace(/^Play/, 'Pause') : label);
      root.classList.toggle('is-playing', playing);
      if (!dragging) seek.value = String(Math.round(audio.currentTime * 1000));
      elapsed.textContent = clock(audio.currentTime);
    }
    play.addEventListener('click', function () {
      if (audio.paused || audio.ended) {
        audio.preload = 'auto';
        audio.play().catch(function () { audio.controls = true; audio.hidden = false; bar.hidden = true; });
      } else {
        audio.pause();
      }
    });
    seek.addEventListener('input', function () { dragging = true; elapsed.textContent = clock(Number(seek.value) / 1000); });
    seek.addEventListener('change', function () { dragging = false; audio.currentTime = Number(seek.value) / 1000; show(); });
    audio.addEventListener('play', function () {
      document.querySelectorAll('[data-post-audio] audio').forEach(function (other) { if (other !== audio) other.pause(); });
      document.querySelectorAll('details[data-media-embed-card][open]').forEach(function (details) { details.open = false; });
      show();
    });
    ['pause', 'ended', 'timeupdate', 'seeked'].forEach(function (name) { audio.addEventListener(name, show); });
    show();
  }
  function scan() { document.querySelectorAll('[data-post-audio]').forEach(setup); }
  scan();
  // Rows and replies can arrive later (pagination, optimistic replies).
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
})();
