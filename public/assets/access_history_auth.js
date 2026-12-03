(function () {
  "use strict";
  // The page signs in quietly on load (private_site_auth.js); once that works, reload to show the history.
  // Not again on the load that reload produced, so a session that doesn't stick can't loop.
  var reloadKey = "access_history_auth_reload";
  var justReloaded = false;
  try {
    var mark = String(sessionStorage.getItem(reloadKey) || "").split("\n");
    justReloaded = mark[0] === window.location.href && Date.now() - Number(mark[1] || 0) < 10000;
    sessionStorage.removeItem(reloadKey);
  } catch (error) {
    justReloaded = true;
  }
  window.addEventListener("forum:authenticated-in-place", function () {
    if (justReloaded || !document.querySelector("[data-access-history-sign-in]")) return;
    try {
      sessionStorage.setItem(reloadKey, window.location.href + "\n" + Date.now());
    } catch (error) {
      return;
    }
    window.location.reload();
  });
  document.addEventListener("click", async function (event) {
    var button = event.target.closest("[data-access-history-sign-in]");
    if (!button || !window.PrivateSiteAuth) return;
    var state = button.closest("[data-private-site-auth-state]");
    var status = state.querySelector('[data-role="private-site-auth-status"]');
    button.disabled = true;
    try {
      var result = await window.PrivateSiteAuth.authenticate({ force: true, returnTo: state.dataset.authReturnTo });
      if (result.status === "not-configured") {
        status.hidden = false;
        status.textContent = "Restore or choose an operator account, then return here and try again.";
      }
    } catch (error) {
      // The canonical authentication helper renders the actionable failure.
    } finally {
      button.disabled = false;
    }
  });
})();
