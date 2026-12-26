(function () {
  'use strict';
  // Remembers whether this browser's current identity was last known approved,
  // so shared pages can show member-only navigation before paint (layout.php's
  // head script reads the same keys). It only decides visibility; every member
  // route still checks authorization on the server.
  const approvedKey = 'forum_pki_approved_fingerprint';
  const checkedKey = 'forum_pki_approval_checked';
  // Operator status for the same key (shared_post_controls): which fingerprint is an
  // operator, and which fingerprint's status is known at all (operator or not).
  const operatorKey = 'forum_pki_operator_fingerprint';
  const operatorKnownKey = 'forum_pki_operator_checked';
  const root = document.documentElement;

  function read(key, area) {
    try { return (area || window.localStorage).getItem(key) || ''; } catch (error) { return ''; }
  }
  function write(key, value, area) {
    try {
      const storage = area || window.localStorage;
      if (value) storage.setItem(key, value); else storage.removeItem(key);
    } catch (error) {}
  }
  function fingerprint() {
    const value = read('forum_pki_fingerprint').trim().toLowerCase();
    return /^[a-f0-9]{40}$/.test(value) && read('forum_pki_public_key') && read('forum_pki_private_key') ? value : '';
  }
  function isApproved() {
    const current = fingerprint();
    return current !== '' && read(approvedKey) === current;
  }
  function isOperator() {
    const current = fingerprint();
    return current !== '' && isApproved() && read(operatorKey) === current;
  }
  function apply() {
    // Unread's link needs only a saved key (layout.php's head script sets it first).
    if (fingerprint()) root.setAttribute('data-viewer-key', ''); else root.removeAttribute('data-viewer-key');
    const approved = isApproved();
    const operator = isOperator();
    const approvedChanged = (root.getAttribute('data-member') === 'approved') !== approved;
    const operatorChanged = (root.getAttribute('data-operator') !== null) !== operator;
    if (!approvedChanged && !operatorChanged) return false;
    if (approved) root.setAttribute('data-member', 'approved'); else root.removeAttribute('data-member');
    if (operator) root.setAttribute('data-operator', ''); else root.removeAttribute('data-operator');
    window.dispatchEvent(new CustomEvent('forum:member-approval-changed', { detail: { approved: approved, operator: operator } }));
    return true;
  }
  // Records what the server said about `identityFingerprint`. A response for an
  // identity the browser has since replaced is ignored.
  // `operator` is true, false, or undefined when the response didn't say.
  function record(identityFingerprint, approved, operator) {
    const value = String(identityFingerprint || '').trim().toLowerCase();
    if (!value || value !== fingerprint()) return;
    if (approved) write(approvedKey, value);
    else if (read(approvedKey) === value) write(approvedKey, '');
    if (!approved) recordOperator(value, false);
    else if (operator !== undefined) recordOperator(value, operator);
    apply();
  }
  function recordOperator(value, operator) {
    write(operatorKey, operator ? value : (read(operatorKey) === value ? '' : read(operatorKey)));
    write(operatorKnownKey, value);
  }
  // A refused Format or Retract means the remembered operator status is stale.
  function forgetOperator() {
    const current = fingerprint();
    if (!current) return;
    recordOperator(current, false);
    apply();
  }
  function forgetReplacedIdentity() {
    const stored = read(approvedKey);
    if (stored && stored !== fingerprint()) write(approvedKey, '');
    const storedOperator = read(operatorKey);
    if (storedOperator && storedOperator !== fingerprint()) write(operatorKey, '');
    if (read(operatorKnownKey) && read(operatorKnownKey) !== fingerprint()) write(operatorKnownKey, '');
    apply();
  }
  // Parses the operator= line of an auth response: true, false, or undefined.
  function operatorFrom(text) {
    const match = /^operator=([01])$/m.exec(String(text || ''));
    return match ? match[1] === '1' : undefined;
  }
  // A registered identity with no remembered status asks the server, so members
  // who signed in before this memory existed still get it. Each "not approved"
  // answer pushes the next question back with capped exponential backoff and
  // jitter (30 s, 1 min, 2 min ... up to 30 min, each delay drawn between half
  // and all of its step), so a member approved mid-visit is seen within a minute
  // or two early on, and a long wait costs at most one request per half hour per
  // tab. The schedule lives in sessionStorage as fingerprint@next-ms@attempt; a
  // new tab, a new identity or an approval starts over. A 401 can mean an
  // expired session, so it never clears a remembered approval.
  const backoffBaseMilliseconds = 30 * 1000;
  const backoffCapMilliseconds = 30 * 60 * 1000;
  function schedule(current) {
    const [value, next, attempt] = read(checkedKey, window.sessionStorage).split('@');
    const valid = value === current && /^\d+$/.test(next || '') && /^\d+$/.test(attempt || '');
    return valid ? { next: Number(next), attempt: Number(attempt) } : { next: 0, attempt: 0 };
  }
  function backoffDelay(attempt) {
    const step = Math.min(backoffCapMilliseconds, backoffBaseMilliseconds * 2 ** Math.min(attempt, 16));
    return step / 2 + Math.random() * (step / 2);
  }
  let asking = false;
  async function learn() {
    const current = fingerprint();
    // Approved members whose operator status isn't known yet ask once too.
    if (asking || !current || (read(approvedKey) === current && read(operatorKnownKey) === current)) return;
    if (root.dataset.approvedMembersOnly !== '1'
      && read('forum_pki_published_fingerprint').trim().toLowerCase() !== current) return;
    const { next, attempt } = schedule(current);
    if (Date.now() < next) return;
    // Book the next slot before asking, so reloads in this tab wait their turn.
    write(checkedKey, current + '@' + Math.round(Date.now() + backoffDelay(attempt)) + '@' + (attempt + 1), window.sessionStorage);
    asking = true;
    try {
      const response = await fetch('/api/auth_status', { credentials: 'same-origin', cache: 'no-store' });
      if (response.ok) {
        record(current, true, operatorFrom(typeof response.text === 'function' ? await response.text() : ''));
        write(checkedKey, '', window.sessionStorage);
      }
    } catch (error) {
    } finally {
      asking = false;
    }
  }

  // Messaging scripts are listed for every viewer but downloaded only once this
  // browser is remembered as approved. Messages pages already include them.
  const scriptLoads = new Map();
  function loadScript(path) {
    const url = new URL(path, window.location.href);
    if (url.origin !== window.location.origin || !url.pathname.startsWith('/assets/')) return Promise.reject(new Error('Invalid asset'));
    if (Array.from(document.scripts).some(script => script.src === url.href)) return Promise.resolve();
    if (!scriptLoads.has(url.href)) {
      scriptLoads.set(url.href, new Promise(function (resolve, reject) {
        const script = document.createElement('script');
        script.src = url.href;
        script.async = false;
        script.onload = resolve;
        script.onerror = function () { script.remove(); scriptLoads.delete(url.href); reject(new Error('Asset unavailable')); };
        document.head.appendChild(script);
      }));
    }
    return scriptLoads.get(url.href);
  }
  function syncMessaging() {
    const link = document.querySelector('[data-private-message-unread]');
    const paths = (window.__forumAssetPaths || {}).privateMessaging;
    if (!isApproved()) {
      if (window.ForumPrivateMessageUnread) window.ForumPrivateMessageUnread.stop();
      if (window.ForumPrivateMessageHistorySync) window.ForumPrivateMessageHistorySync.stop();
      return;
    }
    if (!link || !Array.isArray(paths)) return;
    paths.reduce((loaded, path) => loaded.then(() => loadScript(path)), Promise.resolve()).then(function () {
      if (!isApproved() || !link.isConnected) return;
      if (window.ForumPrivateMessageUnread) window.ForumPrivateMessageUnread.start(link);
      if (window.ForumPrivateMessageHistorySync) window.ForumPrivateMessageHistorySync.start(link);
    }).catch(function () {});
  }

  window.ForumMemberApproval = { fingerprint: fingerprint, record: record, isApproved: isApproved,
    isOperator: isOperator, forgetOperator: forgetOperator, operatorFrom: operatorFrom };
  window.addEventListener('forum:member-approval-changed', syncMessaging);
  window.addEventListener('forum:identity-changed', forgetReplacedIdentity);
  window.addEventListener('storage', function (event) {
    if (event.key === null || event.key === approvedKey || event.key === operatorKey || /^forum_pki_/.test(event.key)) forgetReplacedIdentity();
  });
  // Member pages (Messages, Inbox) are rendered only for an approved viewer and
  // name that viewer's key, so the browser can remember the approval at once.
  function rememberFromPage() {
    const page = document.querySelector('[data-approved-identity]');
    const value = page ? String(page.getAttribute('data-approved-identity') || '').replace(/^openpgp:/, '') : '';
    if (value) record(value, true);
  }
  // A change fires the event, which syncs messaging itself.
  if (!apply()) syncMessaging();
  rememberFromPage();
  learn();
  // A tab left open while approval happens asks again when the member returns to it.
  document.addEventListener('visibilitychange', function () { if (!document.hidden) learn(); });
})();
