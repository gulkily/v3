// Celebrates a deploy that changed the code. deploy_prompt.js and deploy_control.js
// hand over the server's message and what the deploy shipped (the `shipped` part
// of the deploy reply) just before their success reload; the page that loads next
// opens a Deployed dialog once: old and new commit, the commits that shipped, a
// link to the change and to Tools → Deploy, with confetti falling inside it.
// The dialog stays until OK, Escape or a tap outside. Reduced motion keeps the
// dialog and skips the confetti.
(() => {
  const KEY = 'forum_deploy_celebrate';
  const SHOWN = 5;
  if (window.ForumDeployCelebrate) return;
  window.ForumDeployCelebrate = {
    // Called by the deploy scripts right before they reload.
    remember(message, shipped) {
      try {
        window.sessionStorage.setItem(KEY, JSON.stringify({ message: message || '', shipped: shipped || null }));
      } catch { /* storage unavailable: no party */ }
    },
  };

  let saved;
  try {
    saved = window.sessionStorage.getItem(KEY);
    if (saved === null) return;
    window.sessionStorage.removeItem(KEY);
  } catch { return; }
  // The code that ran the deploy may be older than this script and leave a bare message.
  let message = saved;
  let shipped = null;
  try {
    const parsed = JSON.parse(saved);
    if (parsed && typeof parsed === 'object') {
      message = typeof parsed.message === 'string' ? parsed.message : '';
      shipped = parsed.shipped && typeof parsed.shipped === 'object' ? parsed.shipped : null;
    }
  } catch { /* a bare message */ }

  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };
  const link = (href, text) => {
    const a = el('a', '', text);
    a.href = href;
    return a;
  };
  const short = (sha) => String(sha || '').slice(0, 8);

  const dialog = el('dialog', 'card deploy-celebration');
  dialog.setAttribute('aria-labelledby', 'deploy-celebration-title');
  const title = el('h2', '', 'Deployed!');
  title.id = 'deploy-celebration-title';
  dialog.append(title);

  const commits = shipped && Array.isArray(shipped.commits) ? shipped.commits : null;
  if (commits) {
    const total = commits.length + (Number(shipped.more) || 0);
    const range = el('p', 'deploy-celebration__range');
    range.append(el('code', '', short(shipped.old_commit)), ' → ', el('code', '', short(shipped.new_commit)));
    if (total > 0) range.append(` · ${total} ${total === 1 ? 'commit' : 'commits'}`);
    dialog.append(range);
    if (commits.length > 0) {
      const list = el('ul', 'deploy-celebration__commits');
      commits.slice(0, SHOWN).forEach((commit) => {
        const item = el('li');
        let hash = el('code', '', short(commit.commit));
        if (commit.url) {
          const a = link(commit.url, '');
          a.append(hash);
          hash = a;
        }
        item.append(hash, ' ', String(commit.subject || ''));
        list.append(item);
      });
      const rest = total - Math.min(commits.length, SHOWN);
      if (rest > 0) list.append(el('li', 'meta', `and ${rest} more`));
      dialog.append(list);
    }
    if (shipped.notes) dialog.append(el('p', 'deploy-celebration__notes', String(shipped.notes)));
  } else if (message) {
    dialog.append(el('p', 'deploy-celebration__notes', message));
  }

  const actions = el('div', 'deploy-celebration__actions');
  if (shipped && shipped.compare_url) actions.append(link(shipped.compare_url, 'See what changed'));
  if (window.location.pathname !== '/tools/deploy/') actions.append(link('/tools/deploy/', 'Deploy history'));
  const ok = el('button', '', 'OK');
  ok.type = 'button';
  actions.append(ok);
  dialog.append(actions);

  const close = () => { if (dialog.open) dialog.close(); dialog.remove(); };
  ok.addEventListener('click', close);
  // A tap on the backdrop lands on the dialog itself.
  dialog.addEventListener('click', (event) => { if (event.target === dialog) close(); });
  dialog.addEventListener('close', () => dialog.remove());
  document.body.append(dialog);
  if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
  ok.focus();

  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  // Confetti falls inside the dialog: a modal dialog sits in the top layer, above
  // anything on the page.
  const colors = ['var(--active-line, #4d79d8)', '#f2b705', '#e5487a', '#2bb673', '#8a5cf6', '#ff7a1a'];
  const layer = el('div', 'deploy-confetti');
  layer.setAttribute('aria-hidden', 'true');
  for (let i = 0; i < 60; i += 1) {
    const piece = el('i');
    const r = Math.random;
    piece.style.left = `${r() * 100}%`;
    piece.style.background = colors[i % colors.length];
    piece.style.setProperty('--drift', `${(r() - 0.5) * 8}rem`);
    piece.style.setProperty('--spin', `${(r() - 0.5) * 1440}deg`);
    piece.style.animationDelay = `${r() * 0.6}s`;
    piece.style.animationDuration = `${1.8 + r() * 1.4}s`;
    if (i % 3 === 0) piece.style.borderRadius = '50%';
    layer.append(piece);
  }
  dialog.prepend(layer);
  window.setTimeout(() => layer.remove(), 4000);
})();
