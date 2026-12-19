// Audio attachments (docs/plans/audio_files): pick one MP3 or M4A, check it on this device before
// anything is signed or sent, and hand it to browser_signing.js. The server checks the same limits
// (AudioInspector), so this check is for a quick, kind answer, not for safety.
(function () {
  'use strict';
  var REFUSAL = 'Export as MP3 or M4A, at most 3 minutes and 8 MiB.';
  var MAX_BYTES = 8 * 1024 * 1024;
  var MAX_MS = 180000;

  function notify(form) { form.dispatchEvent(new CustomEvent('forum:audio-state')); }

  // The real type from the first bytes, never from the name.
  function sniff(bytes) {
    if (bytes.length >= 8 && String.fromCharCode(bytes[4], bytes[5], bytes[6], bytes[7]) === 'ftyp') return 'm4a';
    if (bytes.length >= 3 && String.fromCharCode(bytes[0], bytes[1], bytes[2]) === 'ID3') return 'mp3';
    if (bytes.length >= 2 && bytes[0] === 0xff && (bytes[1] & 0xe0) === 0xe0) return 'mp3';
    return null;
  }

  // An M4A's length from its movie header (moov > mvhd), as the server reads it; null if absent.
  function m4aMilliseconds(bytes) {
    var view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    function find(start, end, type) {
      var at = start;
      while (at + 8 <= end) {
        var size = view.getUint32(at), header = 8;
        if (size === 1) { if (at + 16 > end) return null; size = Number(view.getBigUint64(at + 8)); header = 16; }
        else if (size === 0) size = end - at;
        if (size < header || at + size > end) return null;
        if (String.fromCharCode(bytes[at + 4], bytes[at + 5], bytes[at + 6], bytes[at + 7]) === type) return {start: at + header, end: at + size};
        at += size;
      }
      return null;
    }
    var moov = find(0, bytes.length, 'moov');
    var mvhd = moov && find(moov.start, moov.end, 'mvhd');
    if (!mvhd) return null;
    var v1 = bytes[mvhd.start] === 1;
    if (mvhd.end - mvhd.start < (v1 ? 32 : 20)) return null;
    var scale = view.getUint32(mvhd.start + (v1 ? 20 : 12));
    var length = v1 ? Number(view.getBigUint64(mvhd.start + 24)) : view.getUint32(mvhd.start + 16);
    return scale > 0 ? Math.round(length * 1000 / scale) : null;
  }

  function duration(file) {
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file);
      var audio = document.createElement('audio');
      var done = function (ms) { URL.revokeObjectURL(url); audio.removeAttribute('src'); resolve(ms); };
      var timer = setTimeout(function () { done(null); }, 8000);
      audio.preload = 'metadata';
      audio.addEventListener('loadedmetadata', function () { clearTimeout(timer); done(isFinite(audio.duration) ? Math.round(audio.duration * 1000) : null); }, { once: true });
      audio.addEventListener('error', function () { clearTimeout(timer); done(null); }, { once: true });
      audio.src = url;
    });
  }

  function check(file, maxBytes, maxMilliseconds, mp3PaddingMilliseconds, refusal) {
    if (!file || file.size < 1 || file.size > maxBytes) return Promise.reject(new Error(refusal));
    return file.arrayBuffer().then(function (buffer) {
      var bytes = new Uint8Array(buffer);
      var type = sniff(bytes);
      if (!type) throw new Error(refusal);
      var header = type === 'm4a' ? m4aMilliseconds(bytes) : null;
      return (header !== null ? Promise.resolve(header) : duration(file)).then(function (ms) {
        // A length this browser can't read is left to the server, which reads it from the bytes.
        var maxDuration = maxMilliseconds + (type === 'mp3' ? mp3PaddingMilliseconds : 0);
        if (ms !== null && ms > maxDuration) throw new Error(refusal);
        return { file: file, type: type, milliseconds: ms };
      });
    });
  }

  function clear(form) {
    form.__audioState = null;
    delete form.__pendingImagePost;
    var input = form.querySelector('[name="audio"]');
    if (input) input.value = '';
    notify(form);
  }

  function select(form, file) {
    if (form.__audioBusy) return;
    clear(form);
    if (!file) return;
    var state = { file: null, name: file.name, error: null, promise: null };
    form.__audioState = state;
    var fields = form.querySelector('.audio-compose-fields');
    var maxBytes = Number(fields && fields.dataset.maxBytes) || MAX_BYTES;
    var maxMilliseconds = Number(fields && fields.dataset.maxMinutes) * 60000 || MAX_MS;
    var mp3PaddingMilliseconds = Number(fields && fields.dataset.mp3PaddingMilliseconds) || 0;
    var refusal = (fields && fields.dataset.uploadRefusal) || REFUSAL;
    state.promise = check(file, maxBytes, maxMilliseconds, mp3PaddingMilliseconds, refusal).then(function (checked) {
      if (form.__audioState === state) Object.assign(state, checked);
    }).catch(function (error) {
      if (form.__audioState === state) state.error = error;
    }).finally(function () { if (form.__audioState === state) notify(form); });
    notify(form);
  }

  function clock(ms) {
    var seconds = Math.round(ms / 1000);
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
  }

  var reasons = {
    checking: 'Checking whether this key can attach audio…',
    offline: 'You’re offline. Attaching audio needs a connection.',
    insecure: 'Attaching audio needs the https:// address of this site.',
    nocrypto: 'This browser can’t sign attachments.',
    guest: 'Attaching audio needs a named key.',
    pending: 'This browser’s key is waiting for approval.',
    'not-allowed': 'This key isn’t allowed to attach audio.',
    error: 'Couldn’t check whether this key can attach audio. It checks again when you come back to this page.'
  };

  function render(form) {
    var fields = form.querySelector('.audio-compose-fields');
    var choose = form.querySelector('.audio-upload-choose');
    if (!fields || !choose) return;
    var state = form.__audioState, busy = Boolean(form.__audioBusy);
    fields.hidden = !state;
    var row = fields.querySelector('.audio-upload-file');
    row.hidden = !state;
    fields.querySelector('[data-role="audio-upload-name"]').textContent = state ? state.name : '';
    fields.querySelector('[data-role="audio-upload-meta"]').textContent = state && state.file
      ? (state.milliseconds !== null ? clock(state.milliseconds) + ' · ' : '') + Math.ceil(state.file.size / 1024) + ' KiB'
      : '';
    var status = fields.querySelector('.audio-upload-status');
    status.textContent = state ? (state.error ? state.error.message : (state.file ? '' : 'Checking the file…')) : '';
    status.dataset.error = String(Boolean(state && state.error));
    fields.querySelector('.audio-upload-remove').disabled = busy;
    choose.textContent = state ? 'Replace audio' : 'Attach audio';
    choose.disabled = busy || form.__audioEligible !== true;
    var why = form.querySelector('.audio-upload-why');
    if (why) {
      var show = form.__audioEligible !== true;
      why.hidden = !show;
      if (show) {
        var text = why.querySelector('[data-role="audio-upload-why"]');
        text.replaceChildren(reasons[form.__audioReason || 'checking'] || reasons.checking);
        // Same link as the image note: opens the Name field in this composer while the flag is on.
        if (form.__audioReason === 'guest' && document.body.getAttribute('data-compose-choose-name-state') !== '0') {
          var link = document.createElement('a');
          link.href = '/account/key/#choose-name';
          link.setAttribute('data-action', 'compose-choose-name');
          link.textContent = 'Choose a name';
          text.append(' ', link);
        }
      } else {
        why.open = false;
      }
    }
  }

  function setEligibility(form, allowed, reason) {
    form.__audioEligible = allowed;
    form.__audioReason = allowed ? null : (reason || 'checking');
    var input = form.querySelector('[name="audio"]');
    if (input) input.disabled = Boolean(form.__audioBusy) || allowed !== true;
    notify(form);
  }

  async function refreshEligibility(form) {
    var serial = form.__audioEligibilitySerial = (form.__audioEligibilitySerial || 0) + 1;
    var unavailable = document.body.dataset.audioContentState !== '1' ? 'off'
      : !navigator.onLine ? 'offline'
      : !window.isSecureContext ? 'insecure'
      : !(window.crypto && window.crypto.subtle) ? 'nocrypto' : '';
    if (unavailable) { setEligibility(form, false, unavailable); return false; }
    try {
      var identity = await form.__audioIdentity();
      if (serial !== form.__audioEligibilitySerial) return false;
      if (!/^openpgp:[a-f0-9]{40,64}$/.test(identity)) { setEligibility(form, false, 'guest'); return false; }
      var controller = new AbortController();
      var timer = setTimeout(function () { controller.abort(); }, 8000);
      var response = await fetch('/api/get_profile?profile_slug=' + encodeURIComponent(identity.replace(':', '-')), { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      clearTimeout(timer);
      var values = {};
      (await response.text()).split('\n').forEach(function (line) {
        var at = line.indexOf(': ');
        if (at > 0) values[line.slice(0, at)] = line.slice(at + 2);
      });
      if (serial !== form.__audioEligibilitySerial) return false;
      var allowed = response.ok && values['Identity-ID'] === identity && values['Approved'] === 'yes' && values['Audio-Upload-Allowed'] === 'yes';
      setEligibility(form, allowed, !response.ok || values['Identity-ID'] !== identity ? 'error' : values['Approved'] !== 'yes' ? 'pending' : 'not-allowed');
      return allowed;
    } catch (error) {
      if (serial === form.__audioEligibilitySerial) setEligibility(form, false, 'error');
      return false;
    }
  }

  function bind(form, identity) {
    var input = form.querySelector('[name="audio"]');
    var choose = form.querySelector('.audio-upload-choose');
    if (!input || !choose || form.__audioBound) return;
    form.__audioBound = true;
    form.__audioIdentity = identity;
    choose.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () { select(form, input.files && input.files[0]); });
    form.querySelector('.audio-upload-remove').addEventListener('click', function () { if (!form.__audioBusy) clear(form); });
    form.addEventListener('reset', function () { if (!form.__audioBusy) clear(form); });
    form.addEventListener('forum:audio-state', function () { render(form); });
    var refresh = function () { void refreshEligibility(form); };
    ['forum:identity-changed', 'online', 'offline', 'focus'].forEach(function (name) { window.addEventListener(name, refresh); });
    window.addEventListener('storage', function (event) { if (event.key === null || event.key.indexOf('forum_pki_') === 0) refresh(); });
    setEligibility(form, false, 'checking');
    refresh();
  }

  async function ready(form) {
    var state = form.__audioState;
    if (!state) throw new Error('Select an audio file first.');
    await state.promise;
    if (form.__audioState !== state) throw new Error('The attachment changed. Review it and try again.');
    if (state.error) throw state.error;
    if (!state.file) throw new Error('The audio check has not finished.');
    return state;
  }

  function lock(form, busy) {
    form.__audioBusy = busy;
    var input = form.querySelector('[name="audio"]');
    if (input) input.disabled = busy || form.__audioEligible !== true;
    notify(form);
  }

  async function assertEligible(form) {
    if (!await refreshEligibility(form)) throw new Error('Audio uploading is unavailable for this identity or connection. Your draft is kept; reconnect or remove the audio to post text.');
  }

  window.ForumAudioUpload = {
    bind: bind, select: select, clear: clear, ready: ready, lock: lock, assertEligible: assertEligible,
    refreshEligibility: refreshEligibility, sniff: sniff, REFUSAL: REFUSAL,
    has: function (form) { return Boolean(form.__audioState); }
  };
})();
