(function () {
  'use strict';
  // One way to make requests that knows when the page is leaving.
  //
  // Firefox fails every in-flight fetch as soon as a link click starts loading the next page,
  // while the old page is still on screen and before `pagehide`. Without this, a page shows
  // "Couldn't …" for a request the click itself cut off. A failure while leaving is marked quiet
  // (`ForumRequest.quiet(error)`) and callers show nothing for it.
  //
  // kind 'background': a request the user didn't ask for (an unread check, a seen mark). A
  // failure with no answer retries once, after a short pause, before it counts.
  // kind 'action' (the default): something the user did, like Send. Never retried.
  const LEAVE_EXPIRY_MS = 3000;
  const RETRY_PAUSE_MS = 400;
  let leavingSince = 0;

  function leaving() {
    if (!leavingSince) return false;
    if (Date.now() - leavingSince > LEAVE_EXPIRY_MS) { leavingSince = 0; return false; }
    return true;
  }
  function stay() { leavingSince = 0; }
  function leave() { leavingSince = Date.now(); }

  // A click or a form starts leaving only when the browser will load another page in this tab.
  function clickLeaves(event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
    const link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
    if (!link || link.hasAttribute('download')) return false;
    const target = (link.getAttribute('target') || '').toLowerCase();
    if (target && target !== '_self' && target !== '_top' && target !== '_parent') return false;
    let url;
    try { url = new URL(link.href, location.href); } catch (error) { return false; }
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return false;
    // Same page, different hash: no load happens.
    if (url.hash && url.origin === location.origin && url.pathname === location.pathname && url.search === location.search) return false;
    return true;
  }

  function submitLeaves(event) {
    if (event.defaultPrevented) return false;
    const form = event.target;
    const sender = event.submitter;
    const setting = function (name) {
      const own = sender && sender.getAttribute ? sender.getAttribute('form' + name) : null;
      return ((own !== null ? own : form && form.getAttribute ? form.getAttribute(name) : '') || '').toLowerCase();
    };
    const target = setting('target');
    return (!target || target === '_self') && setting('method') !== 'dialog';
  }

  function leavesPage(event) { return event.type === 'submit' ? submitLeaves(event) : clickLeaves(event); }

  // Bubble phase on window, so scripts that handle a link themselves (preventDefault) run first.
  if (typeof window.addEventListener === 'function') {
    window.addEventListener('click', function (event) { if (clickLeaves(event)) leave(); });
    window.addEventListener('submit', function (event) { if (submitLeaves(event)) leave(); });
    window.addEventListener('pageshow', stay);
    window.addEventListener('focus', function () { if (leavingSince && Date.now() - leavingSince > 500) stay(); });
  }

  // True for a failure marked while leaving, and for any failure while the page is still leaving
  // (a response body cut off mid-read fails later than the fetch itself).
  function quiet(error) { return !!(error && error.quiet) || leaving(); }
  function markIfLeaving(error) {
    if (error && typeof error === 'object' && leaving()) {
      try { error.quiet = true; } catch (ignored) { /* frozen error: nothing to mark */ }
    }
    return error;
  }
  function noAnswer(error) {
    const details = window.ForumFailureDetails;
    return !!(details && details.network ? details.network(error, true) : error);
  }
  function pause(ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); }

  async function request(url, options, settings) {
    const kind = settings && settings.kind === 'background' ? 'background' : 'action';
    const signal = options && options.signal;
    for (let attempt = 0; ; attempt++) {
      try {
        return await fetch(url, options);
      } catch (error) {
        // Our own abort (the caller cancelled) is never retried.
        const cancelled = signal && signal.aborted;
        if (kind === 'background' && attempt === 0 && !cancelled && !leaving() && noAnswer(error)) {
          await pause(RETRY_PAUSE_MS);
          if (!leaving()) continue;
        }
        throw markIfLeaving(error);
      }
    }
  }

  window.ForumRequest = { fetch: request, leaving: leaving, quiet: quiet, markIfLeaving: markIfLeaving, leavesPage: leavesPage };
})();
