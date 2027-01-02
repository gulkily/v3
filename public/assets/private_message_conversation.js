(function () {
  "use strict";
  const presentations = new WeakMap(), groupStates = new WeakMap(), expanded = new WeakMap();
  let anchoringCount = 0, nativeAnchoring = '';
  function presentationFor(root, card) {
    const group = card && presentations.get(card);
    return group && group.node.isConnected && card.hidden ? group.node : card;
  }
  function regroup(root) {
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    const previous = groupStates.get(root) || [];
    const focused = document.activeElement;
    const focusedMessage = previous.find(group => group.button === focused)?.cards[0];
    const cards = Array.from(transcript.querySelectorAll('[data-private-message-id]'));
    const runs = [];
    let run = [], lastKey = '';
    cards.forEach(function (card) {
      presentations.delete(card);
      card.hidden = false;
      const date = new Date(card.dataset.createdAt);
      const eligible = ['unavailable', 'decryption-failed'].includes(card.dataset.readerState) && !Number.isNaN(date.getTime());
      const key = eligible ? card.dataset.sender + ':' + date.toDateString() : '';
      if (!key || key !== lastKey) { run = []; if (key) runs.push(run); }
      if (key) run.push(card);
      lastKey = key;
    });
    const groups = [];
    runs.filter(items => items.length >= 2).forEach(function (items) {
      let group = previous.find(candidate => !groups.includes(candidate) && candidate.cards.some(card => items.includes(card)));
      if (!group) {
        const node = document.createElement('div'), button = document.createElement('button');
        node.dataset.role = 'unavailable-group';
        button.type = 'button';
        node.appendChild(button);
        group = { node: node, button: button, cards: [] };
        button.addEventListener('click', function () {
          const open = button.getAttribute('aria-expanded') !== 'true';
          group.cards.forEach(card => expanded.set(card, open));
          regroup(root);
        });
      }
      group.cards = items;
      const open = items.some(card => expanded.get(card) || card.contains(document.activeElement));
      const first = items[0], last = items[items.length - 1];
      const sender = first.dataset.sender === root.dataset.viewerUsernameToken ? 'You' : first.dataset.sender;
      group.node.className = 'private-message unavailable-group' + (sender === 'You' ? ' is-outgoing' : '');
      group.button.textContent = 'Couldn’t decrypt ' + items.length + ' messages · ' + sender + ' · ' +
        new Date(first.dataset.createdAt).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) + '–' +
        new Date(last.dataset.createdAt).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
      group.button.title = new Date(first.dataset.createdAt).toLocaleString() + ' – ' + new Date(last.dataset.createdAt).toLocaleString();
      group.button.setAttribute('aria-expanded', String(open));
      items.forEach(function (card) {
        card.id = 'private-message-' + card.dataset.privateMessageId;
        card.hidden = !open;
        expanded.set(card, open);
        presentations.set(card, group);
      });
      group.button.setAttribute('aria-controls', items.map(card => card.id).join(' '));
      if (group.node.nextSibling !== first) transcript.insertBefore(group.node, first);
      groups.push(group);
    });
    previous.filter(group => !groups.includes(group)).forEach(group => group.node.remove());
    groupStates.set(root, groups);
    if (focused && focused.isConnected && document.activeElement !== focused) focused.focus({ preventScroll: true });
    else if (focusedMessage && focusedMessage.isConnected && !focused.isConnected) {
      const replacement = presentations.get(focusedMessage)?.button || focusedMessage;
      if (replacement === focusedMessage) replacement.tabIndex = -1;
      replacement.focus({ preventScroll: true });
    }
  }
  function messageCard(root, message) {
    const card = root.querySelector('[data-role="private-message-template"]').content.firstElementChild.cloneNode(true);
    card.dataset.privateMessageId = message.message_id;
    card.dataset.sender = message.sender_username_token;
    card.dataset.createdAt = message.created_at;
    // Saved in a connected local copy and not on the source yet: the same mark the server renders.
    if (message.delivery_state === 'waiting') {
      card.dataset.deliveryState = 'waiting';
      if (message.reencrypt || message.delivery_reencrypt) card.dataset.deliveryReencrypt = '1';
      card.classList.add('is-unsent');
      const status = document.createElement('p');
      status.dataset.role = 'send-status';
      status.className = 'private-message-send-status';
      const label = document.createElement('span');
      label.textContent = 'Not sent yet';
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'private-message-send-action';
      button.dataset.role = 'delivery-send-now';
      button.textContent = 'Send now';
      status.append(label, ' · ', button);
      card.appendChild(status);
    } else if (message.delivery_state === 'kept_local') {
      card.dataset.deliveryState = 'kept_local';
      const status = document.createElement('p');
      status.dataset.role = 'send-status';
      status.className = 'private-message-send-status';
      const label = document.createElement('span');
      label.textContent = 'Kept here only';
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'private-message-send-action';
      button.dataset.role = 'delivery-send-now';
      button.textContent = 'Send now';
      status.append(label, ' · ', button);
      card.appendChild(status);
    }
    return card;
  }
  function validHistoryPage(root, page) {
    if (!page || page.status !== 'ok' || !Array.isArray(page.messages) || page.messages.length > 25 ||
        typeof page.page_cursor !== 'string' || !page.page_cursor ||
        !(page.next_cursor === null || (typeof page.next_cursor === 'string' && page.next_cursor))) return false;
    const ids = new Set();
    return page.messages.every(function (message) {
      if (!message || typeof message.message_id !== 'string' || !/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/.test(message.message_id) || ids.has(message.message_id) ||
          typeof message.encrypted_envelope !== 'string' || typeof message.created_at !== 'string' || !message.created_at || Number.isNaN(new Date(message.created_at).getTime())) return false;
      ids.add(message.message_id);
      const viewer = root.dataset.viewerUsernameToken, other = root.dataset.counterpartUsernameToken;
      return (message.sender_username_token === viewer && message.recipient_username_token === other) ||
        (message.sender_username_token === other && message.recipient_username_token === viewer);
    });
  }
  function preserveReadingPosition(root) {
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    const viewport = window.visualViewport ? window.visualViewport.height : window.innerHeight;
    let summary = false;
    const visible = node => { const rect = node.getBoundingClientRect(); return rect.height > 0 && rect.bottom > 0 && rect.top < viewport; };
    const anchor = Array.from(transcript.querySelectorAll('[data-private-message-id]')).find(function (card) {
      const group = presentations.get(card);
      if (group && group.cards[0] === card && visible(group.node)) { summary = true; return true; }
      return visible(presentationFor(root, card));
    });
    if (!anchor) return { correct() {}, finish() {} };
    const representation = () => (summary && presentations.get(anchor)?.node) || presentationFor(root, anchor);
    const offset = representation().getBoundingClientRect().top;
    if (anchoringCount++ === 0) nativeAnchoring = document.documentElement.style.overflowAnchor;
    document.documentElement.style.overflowAnchor = 'none';
    let active = true;
    function correct() {
      if (!active || !anchor.isConnected) return;
      const shift = representation().getBoundingClientRect().top - offset;
      if (Math.abs(shift) > .5) window.scrollBy({ top: shift, behavior: 'instant' });
    }
    const observer = window.ResizeObserver ? new ResizeObserver(correct) : null;
    if (observer) observer.observe(transcript);
    function stop() {
      if (!active) return;
      active = false;
      if (observer) observer.disconnect();
      if (--anchoringCount === 0) document.documentElement.style.overflowAnchor = nativeAnchoring;
      ['wheel', 'touchstart', 'pointerdown', 'keydown', 'resize'].forEach(type => window.removeEventListener(type, navigate));
      root.removeEventListener('private-message-reveal-latest', stop);
    }
    function navigate(event) {
      if (event.type === 'keydown' && !['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', 'Tab', ' '].includes(event.key)) return;
      stop();
    }
    ['wheel', 'touchstart', 'pointerdown', 'keydown', 'resize'].forEach(type => window.addEventListener(type, navigate, { passive: true }));
    root.addEventListener('private-message-reveal-latest', stop);
    return { correct: correct, finish() { correct(); stop(); } };
  }
  function bindHistory(root) {
    const load = root.querySelector('[data-role="history-load"]');
    const restart = root.querySelector('[data-role="history-restart"]');
    const status = root.querySelector('[data-role="history-status"]');
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    if (!load || !status) return;
    let cursor = root.dataset.historyNextCursor || null;
    let loading = false;
    let generation = 0, request, activePosition;
    window.addEventListener('pagehide', function () {
      generation++;
      if (request) request.abort();
      if (activePosition) activePosition.finish();
      if (loading) status.textContent = 'History loading was interrupted. Retry to continue.';
      loading = false;
      root.dataset.historyLoading = '0';
      load.disabled = restart.disabled = false;
    });
    async function fetchHistory(fresh) {
      if (loading || (!fresh && !cursor)) return;
      const current = ++generation;
      const isCurrent = () => current === generation && root.isConnected;
      request = new AbortController();
      const priorIds = new Set(Array.from(transcript.querySelectorAll('[data-private-message-id]')).map(card => card.dataset.privateMessageId));
      let readingPosition = preserveReadingPosition(root);
      activePosition = readingPosition;
      loading = true;
      root.dataset.historyLoading = '1';
      load.disabled = true;
      restart.disabled = true;
      // Progress and success are announced but not shown; only failures are visible.
      status.className = 'meta visually-hidden';
      status.textContent = fresh ? 'Restarting history...' : 'Loading older messages...';
      readingPosition.correct();
      try {
        const response = await window.ForumPrivateMessageAvailability.request('/api/private_messages/conversation?username_token=' + encodeURIComponent(root.dataset.counterpartUsernameToken) + (fresh ? '' : '&cursor=' + encodeURIComponent(cursor)), {
          credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: request.signal,
        });
        const page = await response.json().catch(() => null);
        if (!isCurrent()) return;
        if (!response.ok) {
          const error = new Error('Unable to load history.');
          error.restart = response.status === 400 && page && page.restart === true;
          error.authorization = response.status === 401 || response.status === 403;
          error.detail = response.status === 400 && page && typeof page.error === 'string' ? page.error : '';
          throw error;
        }
        if (!validHistoryPage(root, page) || (!fresh && page.page_cursor !== cursor) ||
            page.next_cursor === page.page_cursor || (page.messages.length === 0 && page.next_cursor)) throw new Error('Invalid history response.');
        const known = new Map(Array.from(transcript.querySelectorAll('[data-private-message-id]')).map(card => [card.dataset.privateMessageId, card]));
        const fragment = document.createDocumentFragment();
        const added = [];
        const cards = [];
        page.messages.forEach(function (message) {
          if (known.has(message.message_id)) {
            if (fresh) {
              const card = known.get(message.message_id);
              cards.push(card);
              if (!card.querySelector('[data-role="private-message-reader-error"]').hidden) added.push({ card: card, message: message });
            }
            return;
          }
          const card = messageCard(root, message);
          cards.push(card);
          added.push({ card: card, message: message });
        });
        readingPosition.finish();
        readingPosition = preserveReadingPosition(root);
        activePosition = readingPosition;
        if (fresh) {
          // A send confirmation can arrive after this fresh snapshot was opened.
          const pageIds = new Set(page.messages.map(message => message.message_id));
          known.forEach(function (card, id) {
            if (!priorIds.has(id) && card.dataset.inlineReply === '1' && !pageIds.has(id)) cards.push(card);
          });
          cards.sort((a, b) => a.dataset.createdAt.localeCompare(b.dataset.createdAt));
          transcript.querySelectorAll('[data-private-message-id], [data-role="message-date"]').forEach(node => node.remove());
          root.dataset.historyPageCursor = page.page_cursor;
        }
        cards.forEach(card => fragment.appendChild(card));
        transcript.insertBefore(fragment, transcript.querySelector('[data-private-message-id]'));
        root.querySelector('[data-role="private-message-empty"]').hidden = transcript.querySelector('[data-private-message-id]') !== null;
        format(root);
        readingPosition.correct();
        cursor = page.next_cursor;
        root.dataset.historyNextCursor = cursor || '';
        await Promise.allSettled(added.map(item => window.ForumPrivateMessageReader.readCard('conversation', item.card, root.dataset.counterpartUsernameToken, item.message).finally(readingPosition.correct)));
        if (!isCurrent()) return;
        regroup(root);
        readingPosition.correct();
        status.textContent = cursor ? (fresh ? 'History restarted. Recent messages loaded.' : added.length + ' older messages loaded.') : 'All history loaded.';
        load.hidden = !cursor;
        load.textContent = 'Load older';
        restart.hidden = true;
        if (fresh) {
          root.querySelector('[data-role="private-message-read-token"]').value = page.read_token || '';
          root.dispatchEvent(new CustomEvent('private-message-window-settled', { detail: {
            readToken: page.read_token, latestId: page.messages.length ? page.messages[page.messages.length - 1].message_id : '',
          } }));
        }
      } catch (error) {
        if (!isCurrent()) return;
        if (window.ForumRequest && window.ForumRequest.quiet(error)) return;
        status.className = 'feedback feedback-error';
        status.textContent = error.code === 'messaging_disabled' ? error.message : error.restart
          ? 'This history position is no longer usable. Restart history to load a fresh recent window. Your conversation and draft are unchanged until it succeeds.'
          : error.authorization
            ? 'History access is unavailable. Check your sign-in and messaging eligibility, then retry. Your loaded conversation and draft are unchanged.'
            : (error.detail || 'Unable to ' + (fresh ? 'restart history' : 'load older messages') + '.') + ' Your conversation and draft are unchanged.';
        // Restart history only appears when it is the way out: a stale history position, or a failed restart.
        if (fresh || error.restart) restart.hidden = false;
        load.hidden = fresh || error.restart || !cursor;
        load.textContent = 'Retry loading older';
      } finally {
        if (readingPosition) readingPosition.finish();
        if (isCurrent()) {
          activePosition = null;
          loading = false;
          root.dataset.historyLoading = '0';
          load.disabled = false;
          restart.disabled = false;
        }
      }
    }
    load.addEventListener('click', function () { fetchHistory(false); });
    restart.addEventListener('click', function () { fetchHistory(true); });
  }
  function bindReadReconciliation(root) {
    const pending = new Map();
    root.addEventListener('private-message-before-read', function (event) {
      if (root.dataset.privateMessageReaderSettled !== '1' || root.dataset.historyLoading === '1') return;
      pending.set(event.target, { position: preserveReadingPosition(root), focused: event.target.contains(document.activeElement) });
    });
    root.addEventListener('private-message-read-state-changed', function (event) {
      const card = event.target, entry = pending.get(card);
      if (root.dataset.privateMessageReaderSettled !== '1') return;
      if (root.dataset.historyLoading === '1') {
        if (entry) { entry.position.finish(); pending.delete(card); }
        return;
      }
      const loading = card.dataset.readerState === 'loading';
      const restoreFocus = entry && entry.focused && (loading || card.contains(document.activeElement));
      regroup(root);
      if (restoreFocus) {
        const retry = card.querySelector('[data-role="private-message-read-retry"]');
        const target = !loading && !retry.hidden ? retry : card;
        if (target === card) card.tabIndex = -1;
        target.focus({ preventScroll: true });
      }
      if (entry) {
        if (loading) entry.position.correct();
        else { entry.position.finish(); pending.delete(card); }
      }
    });
    window.addEventListener('pagehide', function () {
      pending.forEach(entry => entry.position.finish());
      pending.clear();
    });
  }
  function format(root) {
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    transcript.querySelectorAll('[data-role="message-date"]').forEach(node => node.remove());
    let lastDate = "", lastSender = "";
    transcript.querySelectorAll('[data-private-message-id]').forEach(function (card) {
      const sender = card.dataset.sender;
      const outgoing = sender === root.dataset.viewerUsernameToken;
      const label = outgoing ? "You" : sender;
      card.classList.toggle('is-outgoing', outgoing);
      card.toggleAttribute('data-incoming', !outgoing);
      card.setAttribute('aria-label', 'Message from ' + label);
      card.querySelector('[data-role="message-sender"]').textContent = label;
      const date = new Date(card.dataset.createdAt);
      const day = date.toDateString();
      if (day !== lastDate && !Number.isNaN(date.getTime())) {
        const divider = document.createElement('p');
        divider.dataset.role = 'message-date';
        divider.className = 'private-message-date meta';
        divider.textContent = window.ForumMessageTime.day(card.dataset.createdAt);
        divider.title = date.toLocaleDateString(undefined, { dateStyle: 'full' });
        transcript.insertBefore(divider, card);
      }
      card.classList.toggle('is-grouped', sender === lastSender && day === lastDate);
      // Message times (dm_timestamps): with the feature on, a message shows the time of day only.
      window.ForumMessageTime[document.documentElement.hasAttribute('data-message-times') ? 'clock' : 'render'](card.querySelector('time'), card.dataset.createdAt);
      lastDate = day;
      lastSender = sender;
    });
    applyTimes(root);
    regroup(root);
  }
  // Message times (dm_timestamps). The root element carries the setting from before paint (layout.php):
  // 'on' draws every time, 'tap' draws the time of each message the reader tapped, 'off' draws none.
  // Tapped messages are remembered for this page view only, by message id, so a transcript refresh keeps them.
  const shownTimes = new WeakMap();
  function timesMode() { return document.documentElement.getAttribute('data-message-times') || ''; }
  function applyTimes(root) {
    const mode = timesMode(), shown = shownTimes.get(root);
    root.querySelectorAll('[data-role="private-message-transcript"] [data-private-message-id]').forEach(function (card) {
      card.classList.toggle('is-time-shown', mode === 'tap' && !!shown && shown.has(card.dataset.privateMessageId));
      // A message takes keyboard focus only while a key can do something on it.
      if (mode === 'tap') { if (!card.hasAttribute('tabindex')) card.tabIndex = 0; }
      else if (card.getAttribute('tabindex') === '0') card.removeAttribute('tabindex');
    });
  }
  function bindMessageTimes(root) {
    if (!timesMode()) return;
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    const shown = new Set();
    shownTimes.set(root, shown);
    function toggle(card) {
      const id = card.dataset.privateMessageId;
      if (!id) return;
      if (shown.has(id)) shown.delete(id); else shown.add(id);
      card.classList.toggle('is-time-shown', shown.has(id));
    }
    transcript.addEventListener('click', function (event) {
      if (timesMode() !== 'tap' || event.defaultPrevented) return;
      const target = event.target.closest ? event.target : event.target.parentElement;
      const card = target && target.closest('[data-private-message-id]');
      // Links and the message's own controls keep their tap; so does a tap that ends a text selection.
      if (!card || target.closest('a, button, summary, details, input, textarea, select, label')) return;
      const selection = window.getSelection && window.getSelection();
      if (selection && !selection.isCollapsed) return;
      toggle(card);
    });
    transcript.addEventListener('keydown', function (event) {
      if (timesMode() !== 'tap' || (event.key !== 'Enter' && event.key !== ' ')) return;
      if (!event.target.matches || !event.target.matches('[data-private-message-id]')) return;
      event.preventDefault();
      toggle(event.target);
    });
    // The clock button switches between On and On tap. Off is chosen, and left, in Preferences.
    const button = root.querySelector('[data-role="message-times-toggle"]');
    const storageKey = (window.forumBrowserRuntime || {}).messageTimesStorageKey || '';
    function setMode(mode) {
      // Going to On starts On tap afresh the next time: no tapped times are carried over.
      if (mode === 'on') shown.clear();
      document.documentElement.setAttribute('data-message-times', mode);
      if (button) button.setAttribute('aria-pressed', mode === 'on' ? 'true' : 'false');
      applyTimes(root);
    }
    if (button) button.addEventListener('click', function () {
      const mode = timesMode() === 'on' ? 'tap' : 'on';
      setMode(mode);
      // Not saved (private browsing, storage full): the choice still holds for this page.
      try {
        if (mode === 'tap') localStorage.removeItem(storageKey); else localStorage.setItem(storageKey, mode);
      } catch (error) {}
    });
    // A change made in Preferences or in another tab.
    window.addEventListener('storage', function (event) {
      if (!storageKey || (event.key !== null && event.key !== storageKey)) return;
      let saved = null;
      try { saved = localStorage.getItem(storageKey); } catch (error) {}
      const mode = saved === 'on' || saved === 'off' ? saved : 'tap';
      if (mode !== timesMode()) setMode(mode);
    });
    applyTimes(root);
  }
  function bind(root) {
    if (!root || root.dataset.conversationBound) return;
    root.dataset.conversationBound = '1';
    // This conversation restores position after decryption; native reload restoration
    // can otherwise override navigation while asynchronous content changes height.
    if (window.history && 'scrollRestoration' in window.history) window.history.scrollRestoration = 'manual';
    format(root);
    bindHistory(root);
    bindReadReconciliation(root);
    const composer = root.querySelector('[data-private-message-composer]');
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    const latest = root.querySelector('[data-role="private-message-latest"]');
    let navigated = false, followReply = false;
    function userNavigation(event) {
      if (event.type === 'keydown' && !['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', 'Tab', ' '].includes(event.key)) return;
      navigated = true;
      followReply = false;
    }
    ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach(type => window.addEventListener(type, userNavigation, { passive: true }));
    function viewportHeight() { return window.visualViewport ? window.visualViewport.height : window.innerHeight; }
    function layout() {
      const height = viewportHeight();
      const zoomed = window.visualViewport && window.visualViewport.scale > 1.25;
      const keyboard = height < window.innerHeight * .75;
      root.classList.toggle('composer-inline', height < 420 || keyboard || zoomed || composer.getBoundingClientRect().height > height * .45);
    }
    // Where the conversation stops being visible: the pinned composer sits above the site's bottom navigation, not at the screen edge.
    function visibleBottom() {
      return root.classList.contains('composer-inline') ? viewportHeight() : Math.min(viewportHeight(), composer.getBoundingClientRect().top);
    }
    function lastMessage() {
      return presentationFor(root, Array.from(transcript.querySelectorAll('[data-private-message-id], [data-pending-message-id]')).at(-1)) || transcript;
    }
    function revealLatest() {
      root.dispatchEvent(new CustomEvent('private-message-reveal-latest'));
      window.scrollBy({ top: lastMessage().getBoundingClientRect().bottom - visibleBottom() + 24, behavior: 'instant' });
      updateLatest();
    }
    // The ↓ button only appears when the newest message is out of view.
    let latestScheduled = 0;
    function updateLatest() {
      latestScheduled = 0;
      latest.hidden = lastMessage().getBoundingClientRect().bottom <= visibleBottom() + 8;
    }
    function scheduleLatest() { if (!latestScheduled) latestScheduled = requestAnimationFrame(updateLatest); }
    ['scroll', 'resize'].forEach(type => window.addEventListener(type, scheduleLatest, { passive: true }));
    if (window.visualViewport) window.visualViewport.addEventListener('resize', scheduleLatest);
    if (window.ResizeObserver) new ResizeObserver(scheduleLatest).observe(transcript);
    function initiallySettled() { regroup(root); layout(); if (!navigated) revealLatest(); }
    root.addEventListener('private-message-reader-settled', initiallySettled);
    root.addEventListener('private-message-cache-checked', initiallySettled);
    // Start at the newest message right away; settling repeats this once heights are final.
    initiallySettled();
    latest.addEventListener('click', function () { revealLatest(); });
    root.addEventListener('private-message-before-append', function () {
      followReply = transcript.getBoundingClientRect().bottom <= visibleBottom() + 96;
    });
    root.addEventListener('private-message-appended', function () { layout(); if (followReply) revealLatest(); });
    window.addEventListener('resize', layout);
    if (window.visualViewport) window.visualViewport.addEventListener('resize', layout);
    if (window.ResizeObserver) new ResizeObserver(layout).observe(composer);
    layout();
    bindSendStates(root, composer);
    bindMessageTimes(root);
    root.addEventListener('private-message-sent', function (event) {
      event.preventDefault();
      const detail = event.detail;
      const message = detail.message;
      const transcript = root.querySelector('[data-role="private-message-transcript"]');
      const pendingBubble = sendingBubble(root, message.message_id);
      const existing = Array.from(transcript.querySelectorAll('[data-private-message-id]')).find(card => card.dataset.privateMessageId === message.message_id);
      if (existing) {
        clearSendStatus(existing);
        if (pendingBubble) pendingBubble.remove();
        return;
      }
      root.dispatchEvent(new CustomEvent('private-message-before-append'));
      const card = messageCard(root, message);
      card.dataset.inlineReply = '1';
      // Stays out of view until read, so the faded bubble turns solid instead of showing "Decrypting".
      if (pendingBubble) card.classList.add('is-arriving');
      const later = Array.from(transcript.querySelectorAll('[data-private-message-id]')).find(item => item.dataset.createdAt > message.created_at);
      transcript.insertBefore(card, later || pendingBubble || null);
      root.querySelector('[data-role="private-message-empty"]').hidden = true;
      format(root);
      window.ForumPrivateMessageReader.readCard('conversation', card, root.dataset.counterpartUsernameToken,
        Object.assign({}, message, { encrypted_envelope: detail.encryptedEnvelope })).finally(function () {
        if (pendingBubble) pendingBubble.remove();
        card.classList.remove('is-arriving');
        root.dispatchEvent(new CustomEvent('private-message-appended', { detail: { card: card } }));
        if (card.dataset.deliveryState === 'waiting') root.dispatchEvent(new CustomEvent('private-message-deliver', { detail: { card: card } }));
      });
    });
  }
  // Sending and its recovery, shown on the message: a faded bubble while sending,
  // then "Not sent · Retry" or "Not confirmed · Check" (private_message_compose.js keeps the attempt).
  function sendingBubble(root, messageId) {
    return Array.from(root.querySelectorAll('[data-pending-message-id]')).find(node => node.dataset.pendingMessageId === messageId) || null;
  }
  function clearSendStatus(card) {
    card.classList.remove('is-pending', 'is-unsent');
    card.querySelectorAll('[data-role="send-status"]').forEach(node => node.remove());
  }
  function bindSendStates(root, composer) {
    const transcript = root.querySelector('[data-role="private-message-transcript"]');
    const composerControls = () => window.ForumPrivateMessageComposer && window.ForumPrivateMessageComposer.controls(composer);
    function delivered(messageId) {
      return Array.from(transcript.querySelectorAll('[data-private-message-id]')).find(card => card.dataset.privateMessageId === messageId) || null;
    }
    function bubble(messageId, plaintext) {
      let node = sendingBubble(root, messageId);
      if (node) return node;
      root.dispatchEvent(new CustomEvent('private-message-before-append'));
      node = root.querySelector('[data-role="private-message-template"]').content.firstElementChild.cloneNode(true);
      node.removeAttribute('data-private-message-id');
      node.dataset.pendingMessageId = messageId;
      node.classList.add('is-outgoing');
      node.setAttribute('aria-label', 'Message from You');
      node.querySelector('[data-role="message-sender"]').textContent = 'You';
      node.querySelector('time').hidden = true;
      node.querySelector('[data-role="private-message-reader-error"]').hidden = true;
      const text = node.querySelector('[data-role="private-message-plaintext"]');
      text.textContent = plaintext;
      text.hidden = plaintext === '';
      transcript.appendChild(node);
      root.querySelector('[data-role="private-message-empty"]').hidden = true;
      root.dispatchEvent(new CustomEvent('private-message-appended', { detail: { card: node } }));
      return node;
    }
    function showStatus(card, label, actionLabel, action, reason) {
      clearSendStatus(card);
      card.classList.add('is-unsent');
      const status = document.createElement('p');
      status.dataset.role = 'send-status';
      status.className = 'private-message-send-status';
      const text = document.createElement('span');
      text.textContent = label;
      status.appendChild(text);
      card.appendChild(status);
      if (!actionLabel) return null;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'private-message-send-action';
      button.textContent = actionLabel;
      button.addEventListener('click', action);
      status.append(' · ', button);
      if (reason) {
        const detail = document.createElement('p');
        detail.dataset.role = 'send-status';
        detail.className = 'meta private-message-send-reason';
        detail.textContent = reason;
        card.appendChild(detail);
      }
      return button;
    }
    function failed(detail) {
      const card = delivered(detail.messageId) || bubble(detail.messageId, detail.plaintext || '');
      // The status makes the message taller; keep it in view above the composer if the reader was following.
      root.dispatchEvent(new CustomEvent('private-message-before-append'));
      const reason = [detail.reason, detail.saved === false ? 'This browser can’t save the draft; keep this page open.' : ''].filter(Boolean).join(' ');
      const focused = card.contains(document.activeElement);
      const button = detail.unconfirmed
        ? showStatus(card, 'Not confirmed', 'Check', function () { const controls = composerControls(); if (controls) controls.check(); }, reason)
        : showStatus(card, 'Not sent', 'Retry', function () {
          const controls = composerControls();
          if (!controls) return;
          // A prepared attempt is resent as itself (same message ID, so never twice); otherwise the draft is sent again.
          if (controls.pending()) { controls.check(); return; }
          card.remove();
          controls.resend();
        }, reason);
      // A failure that carries details (e.g. a recipient whose keys can't decrypt) gets the Details disclosure.
      if (detail.error && detail.error.details && window.ForumFailureDetails) {
        const anchors = card.querySelectorAll('[data-role="send-status"]');
        const node = window.ForumFailureDetails.show(anchors[anchors.length - 1], detail.error, { step: 'send' });
        if (node) node.dataset.role = 'send-status';
      }
      if (focused && button) button.focus({ preventScroll: true });
      root.dispatchEvent(new CustomEvent('private-message-appended', { detail: { card: card } }));
    }
    // A connected local copy: deliver a saved message to the source. "Sending to …", then sent,
    // or "Not sent yet · Send now" with Details; the delivery record keeps it waiting across reloads.
    const relay = window.ForumLocalRelay && window.ForumLocalRelay.connected() ? window.ForumLocalRelay : null;
    function deliver(card) {
      if (!relay || card.dataset.delivering === '1') return;
      card.dataset.delivering = '1';
      const focused = card.contains(document.activeElement);
      showStatus(card, 'Sending to ' + relay.host() + '…');
      card.classList.remove('is-unsent');
      if (focused) { card.tabIndex = -1; card.focus({ preventScroll: true }); }
      // A message kept here becomes waiting again first, and is re-encrypted with this browser's keys.
      const kept = card.dataset.deliveryState === 'kept_local';
      const ready = kept ? relay.request({ action: 'send_kept', message_id: card.dataset.privateMessageId }).then(function () {
        card.dataset.deliveryState = 'waiting';
        card.dataset.deliveryReencrypt = '1';
      }) : Promise.resolve();
      ready.then(function () {
        return relay.deliver(card.dataset.privateMessageId, { reencrypt: card.dataset.deliveryReencrypt === '1' });
      }).then(function (result) {
        clearSendStatus(card);
        delete card.dataset.deliveryState;
        delete card.dataset.deliveryReencrypt;
        // Both copies now show the source's time.
        if (result.created_at && result.created_at !== card.dataset.createdAt) {
          card.dataset.createdAt = result.created_at;
          const time = card.querySelector('time');
          if (time) { time.dateTime = result.created_at; time.textContent = result.created_at; }
          format(root);
        }
        card.dispatchEvent(new CustomEvent('private-message-delivered', { bubbles: true, detail: { messageId: card.dataset.privateMessageId } }));
      }, function (error) {
        root.dispatchEvent(new CustomEvent('private-message-before-append'));
        // No key here opens it: keep it here again, with the reason, and say so.
        if (error.code === 'undecryptable') {
          relay.request({ action: 'keep_local', message_id: card.dataset.privateMessageId, reason: error.message }).catch(function () {});
          card.dataset.deliveryState = 'kept_local';
        }
        const button = showStatus(card, error.code === 'undecryptable' ? 'Kept here only' : 'Not sent yet', 'Send now', function () { deliver(card); }, null);
        card.appendChild(relay.detailsNode(error));
        if (focused && button) button.focus({ preventScroll: true });
        root.dispatchEvent(new CustomEvent('private-message-appended', { detail: { card: card } }));
      }).finally(function () { delete card.dataset.delivering; });
    }
    root.addEventListener('private-message-deliver', function (event) { deliver(event.detail.card); });
    transcript.addEventListener('click', function (event) {
      const button = event.target.closest && event.target.closest('[data-role="delivery-send-now"]');
      const card = button && button.closest('[data-private-message-id]');
      if (card) deliver(card);
    });
    root.addEventListener('private-message-sending', function (event) {
      const detail = event.detail;
      const card = delivered(detail.messageId);
      if (card) {
        const focused = card.contains(document.activeElement);
        showStatus(card, 'Checking…');
        card.classList.remove('is-unsent');
        if (focused) { card.tabIndex = -1; card.focus({ preventScroll: true }); }
        return;
      }
      const node = bubble(detail.messageId, detail.plaintext);
      clearSendStatus(node);
      node.classList.add('is-pending');
    });
    root.addEventListener('private-message-send-failed', function (event) { failed(event.detail); });
    const controls = composerControls();
    const restored = controls && controls.pending();
    if (restored) failed({ messageId: restored.messageId, plaintext: restored.plaintext, unconfirmed: true });
  }
  window.ForumPrivateMessageConversation = { bind: bind, format: format, regroup: regroup, presentationFor: presentationFor };
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-mailbox="conversation"]').forEach(bind);
  });
})();
