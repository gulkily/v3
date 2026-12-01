// Header status for the operator cockpit (FORUM_OPERATOR_COCKPIT_ENABLED): the most
// serious annunciator level, from /tools/status.txt. app_header.php fills it before
// paint from this browser's last check; this script refreshes it at most once a
// minute and keeps "seen" per browser. Seen leaves a dot; opening it lists why.
(() => {
  const KEY = 'forum_operator_status';
  const SEEN = 'forum_operator_status_seen';
  const REFRESH_MS = 60_000;
  const TIMEOUT_MS = 5_000;
  const WORDS = { warning: 'Warning', caution: 'Caution', todo: 'To do' };
  const root = document.querySelector('[data-operator-status]');
  if (!root) return;
  const count = root.querySelector('[data-operator-status-count]');
  const word = root.querySelector('[data-operator-status-word]');
  const list = root.querySelector('[data-operator-status-list]');
  const seenButton = root.querySelector('[data-operator-status-seen]');

  const read = (key) => { try { return window.localStorage.getItem(key); } catch { return null; } };
  const write = (key, value) => { try { if (value === null) window.localStorage.removeItem(key); else window.localStorage.setItem(key, value); } catch { /* storage unavailable */ } };
  const cached = () => { try { return JSON.parse(read(KEY) || 'null'); } catch { return null; } };

  const render = (status) => {
    if (!status || status.top === 'none') {
      root.hidden = true;
      return;
    }
    root.hidden = false;
    root.dataset.level = status.top;
    count.textContent = String(status.count);
    word.textContent = WORDS[status.top];
    if (read(SEEN) === status.sig) root.dataset.seen = ''; else delete root.dataset.seen;
    seenButton.hidden = 'seen' in root.dataset;
    root.querySelector('summary').setAttribute('aria-label', status.count + ' ' + WORDS[status.top] + ('seen' in root.dataset ? ', seen' : ''));
    list.replaceChildren(...status.items.map((item) => {
      const li = document.createElement('li');
      li.dataset.level = item.level;
      const name = document.createElement('strong');
      name.textContent = item.module.charAt(0).toUpperCase() + item.module.slice(1);
      const word = document.createElement('span');
      word.className = 'operator-status__word';
      word.textContent = WORDS[item.level];
      li.append(name, ' ', word, ' ' + item.value + (item.reason ? '. ' + item.reason : ''));
      return li;
    }));
  };

  // key=value blocks: a top= line, then one block per module (StatusBoard::toText()).
  const parse = (text) => {
    const blocks = text.trim().split(/\n\s*\n/).map((chunk) => Object.fromEntries(chunk.split('\n').map((line) => {
      const at = line.indexOf('=');
      return [line.slice(0, at), line.slice(at + 1)];
    })));
    const head = blocks.shift() || {};
    const items = blocks.filter((block) => block.level in WORDS).map(({ module, level, value, reason }) => ({ module, level, value, reason }));
    return { top: head.top || 'none', count: Number(head.top_count || 0), items, sig: items.map((item) => item.module + ':' + item.level + ':' + item.value).join('|'), at: Date.now() };
  };

  const refresh = async () => {
    const controller = new AbortController();
    const timer = window.setTimeout(() => controller.abort(), TIMEOUT_MS);
    try {
      const response = await fetch('/tools/status.txt', { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      if (response.status === 404) {
        write(KEY, null);
        render(null);
        return;
      }
      if (!response.ok) return;
      const status = parse(await response.text());
      write(KEY, JSON.stringify(status));
      render(status);
    } catch {
      // Keep the last known status; Tools and /tools/status.txt show the error details.
    } finally {
      window.clearTimeout(timer);
    }
  };

  seenButton.addEventListener('click', () => {
    const status = cached();
    if (!status) return;
    write(SEEN, status.sig);
    root.open = false;
    render(status);
  });

  const status = cached();
  render(status);
  if (!status || Date.now() - (status.at || 0) > REFRESH_MS) refresh();
})();
