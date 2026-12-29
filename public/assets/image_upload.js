(function () {
  'use strict';
  function notify(form) { form.dispatchEvent(new CustomEvent('forum:image-state')); }
  function clear(form) {
    const old = form.__imageState;
    if (old && old.url) URL.revokeObjectURL(old.url);
    form.__imageState = null;
    form.__imageInputNotice = null;
    delete form.__pendingImagePost;
    const input = form.querySelector('[name="image"]');
    if (input) input.value = '';
    notify(form);
  }
  function select(form, file) {
    // A picker opened while eligible may return during a permission refresh.
    // Retain its selection even if permission was lost; never silently post text.
    if (form.__imageBusy) return;
    clear(form);
    if (!file) return;
    const state = {file:null,sourceFile:file,error:null,promise:null,url:null};
    form.__imageState = state;
    // Size choices (Full, Smaller, Smallest) when the preparer offers them; the chosen one is state.file.
    const prepare = window.ForumImagePrepare.prepareChoices || window.ForumImagePrepare.prepare;
    state.promise = prepare(file).then(prepared => {
      if (form.__imageState !== state) return;
      Object.assign(state, prepared);
      state.url = URL.createObjectURL(prepared.file);
    }).catch(error => {
      if (form.__imageState === state) state.error = error;
    }).finally(() => { if (form.__imageState === state) notify(form); });
    notify(form);
  }
  function choose(form, key) {
    const state = form.__imageState;
    const choice = state?.choices?.find(item => item.key === key);
    if (!choice || form.__imageBusy || state.choice === key) return;
    if (state.url) URL.revokeObjectURL(state.url);
    Object.assign(state, {file:choice.file, width:choice.width, height:choice.height, choice:key, url:URL.createObjectURL(choice.file)});
    notify(form);
  }
  function bind(form, identity) {
    const input = form.querySelector('[name="image"]');
    if (!input || form.__imageBound) return;
    form.__imageBound = true;
    input.addEventListener('click', () => { form.__imagePickerOpen = true; });
    input.addEventListener('change', () => {
      select(form, input.files && input.files[0]);
      form.__imagePickerOpen = false;
    });
    input.addEventListener('cancel', () => {
      form.__imagePickerOpen = false;
      const choose = form.querySelector('.image-upload-choose');
      const menu = choose?.closest('details');
      (menu && !menu.open ? menu.querySelector('summary') : choose)?.focus({preventScroll:true});
    });
    form.addEventListener('reset', () => { if (!form.__imageBusy) clear(form); });
    const fields = form.querySelector('.image-compose-fields');
    if (fields) {
      // A placement without the ··· menu has no Attach image: its page supplies the picture (select()).
      form.querySelector('.image-upload-choose')?.addEventListener('click', () => input.click());
      fields.querySelector('.image-upload-remove').addEventListener('click', () => { if (!form.__imageBusy) clear(form); });
      fields.querySelector('.image-size-choices')?.addEventListener('change', event => { if (event.target.name === 'image_size') choose(form, event.target.value); });
      form.querySelector('.image-upload-recovery button')?.addEventListener('click', () => { if (!form.__imageBusy) clear(form); });
      form.addEventListener('forum:image-state', () => render(form));
      const chooseFiles = files => {
        if (!form.__imageEligible || form.__imageBusy) return;
        if (files.length !== 1) { form.__imageInputNotice = 'Attach one image at a time.'; notify(form); return; }
        select(form, files[0]);
      };
      form.addEventListener('dragover', event => {
        if (Array.from(event.dataTransfer?.types || []).includes('Files')) {
          event.preventDefault();
          if (form.__imageEligible && !form.__imageBusy) fields.querySelector('.image-upload-dropzone').classList.add('is-dragging');
        }
      });
      form.addEventListener('dragleave', event => { if (!form.contains(event.relatedTarget)) fields.querySelector('.image-upload-dropzone').classList.remove('is-dragging'); });
      form.addEventListener('drop', event => {
        fields.querySelector('.image-upload-dropzone').classList.remove('is-dragging');
        if (event.dataTransfer?.files.length) { event.preventDefault(); chooseFiles(Array.from(event.dataTransfer.files)); }
      });
      form.addEventListener('paste', event => {
        if (event.clipboardData?.getData('text/plain')) return;
        const files = Array.from(event.clipboardData?.items || []).filter(item=>item.kind==='file').map(item=>item.getAsFile()).filter(Boolean);
        if (files.length && form.__imageEligible && !form.__imageBusy) { event.preventDefault(); chooseFiles(files); }
      });
      render(form);
    }
    if (identity) {
      form.__imageIdentity = identity;
      const invalidate = () => { void refreshEligibility(form); };
      const refresh = () => { void refreshEligibility(form, true); };
      ['forum:identity-changed','offline'].forEach(name => window.addEventListener(name, invalidate));
      // Other tabs write compose drafts to localStorage on every keystroke; only an identity
      // change (forum_pki_* keys, or a full clear) should re-check upload eligibility.
      window.addEventListener('storage', event => { if (event.key === null || event.key.startsWith('forum_pki_')) invalidate(); });
      ['online','focus'].forEach(name => window.addEventListener(name, refresh));
      document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
      invalidate();
    }
  }
  function render(form) {
    const fields = form.querySelector('.image-compose-fields');
    if (!fields) return;
    const state = form.__imageState, busy = Boolean(form.__imageBusy);
    // The area holds a preview and its status: shown only when there is one, so an eligible but
    // empty composer keeps no gap between the text and Post. Attach image lives in the ··· menu.
    fields.hidden = form.__imageEligible !== true || !(state || form.__imageInputNotice);
    const preview = fields.querySelector('.image-upload-preview');
    const img = preview.querySelector('img');
    preview.hidden = !state;
    img.hidden = !state?.url;
    if (state?.url) { if (img.getAttribute('src') !== state.url) img.src = state.url; }
    else img.removeAttribute('src');
    const status = fields.querySelector('.image-upload-status');
    // With a size row, each choice shows its own KiB, so the status line keeps only the dimensions.
    const sized = state?.file && state.choices?.length > 1;
    status.textContent = form.__imageInputNotice || state?.error?.message || (state ? (state.file ? `${state.width} × ${state.height}` + (sized ? '' : ` · ${kib(state.file)}`) : 'Preparing image on your device…') : '');
    status.dataset.error = String(Boolean(form.__imageInputNotice || state?.error));
    const choose = form.querySelector('.image-upload-choose');
    if (choose) {
      choose.textContent = state ? 'Replace image' : 'Attach image';
      // In the ··· menu the item stays listed while unavailable, disabled, with its reason under (i).
      // Elsewhere (the dropzone placement) it is offered only when eligible, as before.
      const why = form.querySelector('.image-upload-why');
      choose.hidden = why ? form.__imageReason === 'off' : form.__imageEligible !== true;
      choose.disabled = busy || form.__imageEligible !== true;
      if (why) renderReason(form, why, !choose.hidden && form.__imageEligible !== true);
    }
    const remove = fields.querySelector('.image-upload-remove');remove.hidden = !state;
    fields.querySelectorAll('button').forEach(button=>{button.disabled=busy || form.__imageEligible===false;});
    renderSizeChoices(fields, state, busy);
    renderPhotoDetails(form, fields, state, busy);
    const recovery = form.querySelector('.image-upload-recovery');
    if (recovery) { recovery.hidden = !state || form.__imageEligible !== false; recovery.querySelector('button').disabled = busy; }
  }
  const kib = file => Math.ceil(file.size / 1024) + ' KiB';
  // One radio per size choice, rebuilt once per prepared image; hidden when there is only one.
  function renderSizeChoices(fields, state, busy) {
    const row = fields.querySelector('.image-size-choices');
    if (!row) return;
    const choices = state?.file && Array.isArray(state.choices) ? state.choices : [];
    row.hidden = choices.length < 2;
    if (row.__sizeChoices !== choices) {
      row.__sizeChoices = choices;
      row.replaceChildren(...choices.map(choice => {
        const label = document.createElement('label');
        label.className = 'image-size-choice';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'image_size';
        radio.value = choice.key;
        const name = document.createElement('span');
        name.textContent = choice.label;
        const size = document.createElement('span');
        size.className = 'meta';
        size.textContent = kib(choice.file);
        label.append(radio, name, size);
        return label;
      }));
    }
    row.querySelectorAll('input').forEach(radio => { radio.checked = radio.value === state?.choice; radio.disabled = busy; });
  }
  // Why Attach image is unavailable, keyed by the check in refreshEligibility() that said no.
  const reasons = {
    checking: 'Checking whether this key can attach images…',
    offline: 'You’re offline. Attaching an image needs a connection.',
    insecure: 'Attaching an image needs the https:// address of this site.',
    nocrypto: 'This browser can’t sign images.',
    guest: 'Attaching an image needs a named key.',
    pending: 'This browser’s key is waiting for approval.',
    'not-allowed': 'This key isn’t allowed to attach images.',
    error: 'Couldn’t check whether this key can attach images. It checks again when you come back to this page.',
  };
  function renderReason(form, why, show) {
    why.hidden = !show;
    if (!show) { why.open = false; return; }
    const code = form.__imageReason || 'checking';
    if (why.dataset.reason === code && why.dataset.detail === (form.__imageReasonDetail || '')) return;
    why.dataset.reason = code;
    why.dataset.detail = form.__imageReasonDetail || '';
    const text = why.querySelector('[data-role="image-upload-why"]');
    text.replaceChildren(reasons[code] || reasons.checking);
    // With "Choose a name in the composer" on, the link opens the Name field in this composer
    // (compose_choose_name.js); the href is the no-script way to Account. Off: no link.
    if (code === 'guest' && document.body.getAttribute('data-compose-choose-name-state') !== '0') {
      const link = document.createElement('a');
      link.href = '/account/key/#choose-name';
      link.dataset.action = 'compose-choose-name';
      link.textContent = 'Choose a name';
      text.append(' ', link);
    }
    if (code === 'error' && form.__imageReasonDetail) {
      const details = document.createElement('details');
      const summary = document.createElement('summary');
      summary.textContent = 'Details';
      const pre = document.createElement('pre');
      pre.textContent = form.__imageReasonDetail;
      details.append(summary, pre);
      text.append(details);
    }
  }
  // Photo details: one unticked box per detail the photo carries; nothing is shared unless ticked.
  function renderPhotoDetails(form, fields, state, busy) {
    const details = fields.querySelector('.image-photo-details');
    if (!details) return;
    const found = state?.file && Array.isArray(state.details) ? state.details : [];
    details.hidden = found.length === 0;
    // Rebuild once per prepared file: the state object is filled in place when preparation finishes.
    const prepared = state?.file || null;
    if (details.__photoFile !== prepared) {
      details.__photoFile = prepared;
      details.open = false;
      const list = details.querySelector('.image-photo-details-list');
      list.replaceChildren(...found.map(detail => {
        const row = document.createElement('label');
        row.className = 'image-photo-detail';
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.dataset.photoDetail = detail.key;
        box.dataset.label = detail.label;
        const text = document.createElement('span');
        const name = document.createElement('span');
        name.className = 'image-photo-detail-name';
        name.textContent = detail.label;
        const value = document.createElement('span');
        value.className = 'meta';
        value.textContent = detail.display || detail.value;
        text.append(name, value);
        if (detail.key === 'location') {
          const warning = document.createElement('span');
          warning.className = 'meta image-photo-detail-warning';
          warning.textContent = 'Shows where this photo was taken.';
          text.append(warning);
        }
        row.append(box, text);
        return row;
      }));
      details.dispatchEvent(new Event('change'));
    }
    details.querySelectorAll('[data-photo-detail]').forEach(box => { box.disabled = busy; });
  }
  function chosenLines(form) {
    const state = form.__imageState;
    if (!state?.file || !Array.isArray(state.details)) return [];
    const chosen = new Set(Array.from(form.querySelectorAll('[data-photo-detail]:checked'), box => box.dataset.photoDetail));
    return state.details.filter(detail => chosen.has(detail.key)).map(detail => detail.line);
  }
  async function ready(form) {
    const state = form.__imageState;
    if (!state) throw new Error('Select an image first.');
    await state.promise;
    if (form.__imageState !== state) throw new Error('The attachment changed. Review the preview and try again.');
    if (state.error) throw state.error;
    if (!state.file) throw new Error('Image preparation has not completed.');
    return state;
  }
  function lock(form, busy) {
    form.__imageBusy = busy;
    const input = form.querySelector('[name="image"]');
    if (input) input.disabled = busy || form.__imageEligible === false;
    notify(form);
  }
  function displayEligibility(form, allowed, reason = 'checking', detail = '') {
    form.__imageEligible = allowed;
    form.__imageReason = allowed ? null : reason;
    form.__imageReasonDetail = allowed ? '' : detail;
    lock(form, Boolean(form.__imageBusy));
  }
  // The Details text for a check that could not finish (CONTRIBUTING: step, error, conditions).
  function checkDetail(error, startedAt) {
    return ['step: image eligibility check (GET /api/get_profile)',
      'error: ' + error,
      'waited: ' + Math.round(performance.now() - startedAt) + ' ms (limit 8000 ms)',
      'online: ' + navigator.onLine,
      'browser: ' + navigator.userAgent,
      'at: ' + new Date().toISOString()].join('\n');
  }
  // The identity last confirmed allowed. While this note names the browser's key, nothing asks the
  // server again: not the composer when it opens, not assertEligible() before an upload. The server
  // checks every upload itself, and its refusal ends the note (refused()), so the next look asks.
  // Not a forum_pki_ key, so writing it does not trigger other tabs' identity re-checks.
  const rememberedKey = 'forum_image_eligible_identity';
  function remembered() { try { return localStorage.getItem(rememberedKey) || ''; } catch { return ''; } }
  function remember(identity) {
    try { if (identity) localStorage.setItem(rememberedKey, identity); else localStorage.removeItem(rememberedKey); } catch {}
  }
  async function refreshEligibility(form, preserveCurrent = false) {
    const serial = form.__imageEligibilitySerial = (form.__imageEligibilitySerial || 0) + 1;
    // No "checking" in between while a note stands: it will most likely answer yes at once, and a
    // reset here would flash the recovery prompt over an attachment that is being sent.
    if (!preserveCurrent && !remembered()) displayEligibility(form, false);
    let timer, startedAt = performance.now();
    try {
      const unavailable = document.body.dataset.imageContentState !== '1' ? 'off'
        : !navigator.onLine ? 'offline'
        : !window.isSecureContext ? 'insecure'
        : !window.crypto?.subtle ? 'nocrypto' : '';
      if (unavailable) {
        displayEligibility(form, false, unavailable);
        return false;
      }
      const identity = await form.__imageIdentity();
      // The browser's note of a name allowed is the answer: no request (maintainer, 2026-12-29). The
      // permission rarely changes once given, and the server refuses an upload it doesn't allow;
      // that refusal ends the note (refused()). True whatever other check has started since.
      if (/^openpgp:[a-f0-9]{40,64}$/.test(identity) && identity === remembered()) {
        if (serial === form.__imageEligibilitySerial) {
          form.__imageEligibleIdentity = identity;
          if (form.__imageEligible !== true) displayEligibility(form, true);
        }
        return true;
      }
      if (serial !== form.__imageEligibilitySerial) return false;
      if (identity !== form.__imageEligibleIdentity) displayEligibility(form, false);
      if (!/^openpgp:[a-f0-9]{40,64}$/.test(identity)) { displayEligibility(form, false, 'guest'); return false; }
      const controller = new AbortController();
      startedAt = performance.now();
      timer = setTimeout(() => controller.abort(), 8000);
      const response = await fetch('/api/get_profile?profile_slug=' + encodeURIComponent(identity.replace(':','-')), {credentials:'same-origin',cache:'no-store',signal:controller.signal});
      const text = await response.text();
      const values = Object.fromEntries(text.split('\n').filter(line=>line.includes(': ')).map(line=>{const at=line.indexOf(': ');return [line.slice(0,at),line.slice(at+2)];}));
      const allowed = response.ok && values['Identity-ID'] === identity && values['Approved'] === 'yes' && values['Image-Upload-Allowed'] === 'yes';
      const currentIdentity = await form.__imageIdentity();
      if (serial !== form.__imageEligibilitySerial) return false;
      if (identity !== currentIdentity) { displayEligibility(form, false); return false; }
      form.__imageEligibleIdentity = allowed ? identity : null;
      if (allowed) remember(identity);
      else if (response.ok && remembered() === identity) remember('');
      const reason = !response.ok || values['Identity-ID'] !== identity ? 'error'
        : values['Approved'] !== 'yes' ? 'pending' : 'not-allowed';
      const detail = reason === 'error' ? checkDetail('HTTP ' + response.status + ' ' + (values['Error'] || text.slice(0, 200).trim()), startedAt) : '';
      displayEligibility(form, allowed, reason, detail);
      return allowed;
    } catch (error) {
      if (serial === form.__imageEligibilitySerial) {
        const what = error?.name === 'AbortError' ? 'timed out after 8000 ms' : (error?.name || 'Error') + ': ' + (error?.message || error);
        displayEligibility(form, false, 'error', checkDetail(what, startedAt));
      }
      return false;
    } finally { clearTimeout(timer); }
  }
  // The server refused an upload for want of permission: forget the note and ask it why.
  function refused(form) {
    remember('');
    return refreshEligibility(form);
  }
  async function assertEligible(form) {
    // Without first displaying "ineligible": the form is locked during the check, and a
    // pessimistic reset would hide the attachment and show the recovery prompt mid-upload.
    if (!await refreshEligibility(form, true)) throw new Error('Image uploading is unavailable for this identity or connection. Your draft is retained; reconnect or remove the attachment to post text.');
  }
  window.ForumImageUpload = {bind,select,choose,clear,ready,lock,assertEligible,refreshEligibility,refused,chosenLines,has:form=>Boolean(form.__imageState)};
})();
