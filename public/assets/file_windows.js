(function () {
  'use strict';
  // On a post's details page, the file links (Source, Commit, Signature,
  // Public key) open their text in small windows over the page, each with a
  // Raw link to the same address and a Copy link that copies the text. Windows
  // are non-modal dialogs, so several can stay open; each theme dresses them as
  // it dresses its cards. Modified clicks, and any fetch that fails, follow the
  // link as usual.

  const STEP = 24;
  const EDGE = 8;
  const open = new Map();
  let opened = 0;

  function fileName(link) {
    const path = new URL(link.href).pathname;
    return decodeURIComponent(path.slice(path.lastIndexOf('/') + 1)) || link.textContent.trim();
  }

  function keepInView(dialog) {
    const box = dialog.getBoundingClientRect();
    const width = document.documentElement.clientWidth;
    const height = window.innerHeight;
    dialog.style.left = Math.round(Math.max(EDGE, Math.min(box.left, width - EDGE - box.width))) + 'px';
    dialog.style.top = Math.round(Math.max(EDGE, Math.min(box.top, height - EDGE - box.height))) + 'px';
  }

  // OpenPGP armor (keys, signatures) keeps its real lines instead of wrapping
  // into a zigzag on a phone: the text shrinks just enough for its widest line
  // to fit, never past its usual size. Measured in the theme's own font, again
  // whenever the browser window resizes. While the text has focus (a tap or
  // Tab), site.css shows it at the usual size, scrolling sideways.
  function fitArmor(text) {
    text.style.removeProperty('--file-window-fit');
    const need = text.scrollWidth;
    const room = text.clientWidth;
    if (!need || !room || need <= room) return;
    const usual = parseFloat(getComputedStyle(text).fontSize);
    text.style.setProperty('--file-window-fit', (Math.floor(usual * room / need * 100) / 100) + 'px');
  }

  function showText(dialog, value) {
    const text = dialog.querySelector('.file-window__text');
    text.textContent = value;
    const armor = /^\s*-----BEGIN PGP /.test(value);
    text.classList.toggle('file-window__text--armor', armor);
    if (armor) fitArmor(text);
  }

  // The window grows or shrinks as the text switches size; keep it on screen.
  document.addEventListener('focusin', settle);
  document.addEventListener('focusout', settle);
  function settle(event) {
    const dialog = event.target.classList && event.target.classList.contains('file-window__text--armor')
      ? event.target.closest('dialog.file-window') : null;
    if (dialog) keepInView(dialog);
  }

  window.addEventListener('resize', function () {
    open.forEach(function (dialog) {
      const text = dialog.querySelector('.file-window__text--armor');
      if (text) { fitArmor(text); keepInView(dialog); }
    });
  });

  // Copies through a hidden read-only field (selected with setSelectionRange,
  // which iPhone Safari needs; 16px so it doesn't zoom), as the Prompts page
  // does. Used without the Clipboard API (plain HTTP, older browsers).
  function copyThroughField(text) {
    const scratch = document.createElement('textarea');
    scratch.value = text;
    scratch.setAttribute('readonly', '');
    scratch.setAttribute('aria-hidden', 'true');
    scratch.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;font-size:16px';
    document.body.appendChild(scratch);
    let ok = false;
    try {
      scratch.focus();
      scratch.select();
      scratch.setSelectionRange(0, text.length);
      ok = typeof document.execCommand === 'function' && document.execCommand('copy');
    } catch (error) {
      ok = false;
    }
    scratch.remove();
    return ok;
  }

  // Copy is a link styled like Raw (each theme styles links its own way) that
  // acts as a button. Its label reads Copied for 1.5 s; if the browser refuses,
  // the text is selected and the label asks for a manual copy.
  function wireCopy(dialog) {
    const copy = dialog.querySelector('.file-window__copy');
    const text = dialog.querySelector('.file-window__text');
    let timer;
    function say(label) {
      clearTimeout(timer);
      copy.textContent = label;
      timer = setTimeout(function () { copy.textContent = 'Copy'; }, 1500);
    }
    function manual() {
      const range = document.createRange();
      range.selectNodeContents(text);
      const selection = window.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
      clearTimeout(timer);
      copy.textContent = 'Selected, copy it yourself';
      timer = setTimeout(function () { copy.textContent = 'Copy'; }, 4000);
    }
    function run() {
      const value = text.textContent;
      if (!navigator.clipboard || !navigator.clipboard.writeText) {
        if (copyThroughField(value)) say('Copied'); else manual();
        return;
      }
      navigator.clipboard.writeText(value).then(function () { say('Copied'); }, function () {
        if (copyThroughField(value)) say('Copied'); else manual();
      });
    }
    copy.addEventListener('click', function (event) {
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      run();
    });
    copy.addEventListener('keydown', function (event) {
      if (event.key === ' ') { event.preventDefault(); run(); }
    });
  }

  function close(dialog) {
    if (dialog.open) dialog.close();
  }

  function build(link) {
    const id = 'file-window-' + (++opened);
    const dialog = document.createElement('dialog');
    dialog.className = 'card file-window';
    dialog.setAttribute('aria-labelledby', id);
    dialog.innerHTML = [
      '<header class="file-window__head">',
      '  <h2 class="file-window__title"></h2>',
      '  <a class="file-window__copy" role="button" hidden>Copy</a>',
      '  <a class="file-window__raw">Raw</a>',
      '  <button type="button" class="file-window__close" aria-label="Close">×</button>',
      '</header>',
      '<pre class="file-window__text" tabindex="0">Loading…</pre>',
    ].join('\n');
    const title = dialog.querySelector('.file-window__title');
    title.id = id;
    title.textContent = fileName(link);
    dialog.querySelector('.file-window__raw').href = link.href;
    dialog.querySelector('.file-window__copy').href = link.href;
    wireCopy(dialog);
    dialog.querySelector('.file-window__close').addEventListener('click', function () { close(dialog); });
    dialog.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') { event.preventDefault(); close(dialog); }
    });
    dialog.addEventListener('close', function () {
      open.delete(link.href);
      dialog.remove();
      if (link.isConnected) link.focus();
    });
    return dialog;
  }

  async function show(link) {
    const existing = open.get(link.href);
    if (existing) {
      document.body.appendChild(existing);
      existing.querySelector('.file-window__close').focus();
      return;
    }
    const dialog = build(link);
    open.set(link.href, dialog);
    document.body.appendChild(dialog);
    // Below the table, under the link's column, so the other links stay
    // clickable; each further window a step down and to the right.
    const anchor = link.getBoundingClientRect();
    const table = (link.closest('[data-file-windows]') || link).getBoundingClientRect();
    const cascade = (open.size - 1) * STEP;
    dialog.style.left = Math.round(anchor.left + cascade) + 'px';
    dialog.style.top = Math.round(table.bottom + 6 + cascade) + 'px';
    dialog.show();
    keepInView(dialog);
    dialog.querySelector('.file-window__close').focus();
    try {
      const response = await fetch(link.href, { credentials: 'same-origin', headers: { Accept: 'text/plain' } });
      const type = response.headers.get('Content-Type') || '';
      if (!response.ok || !type.startsWith('text/plain')) throw new Error('not a text file');
      showText(dialog, await response.text());
      dialog.querySelector('.file-window__copy').hidden = false;
      keepInView(dialog);
    } catch (error) {
      close(dialog);
      window.location.href = link.href;
    }
  }

  document.addEventListener('click', function (event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest ? event.target.closest('[data-file-windows] a[href^="/source/"]') : null;
    if (!link || typeof HTMLDialogElement !== 'function') return;
    event.preventDefault();
    show(link);
  });
})();
