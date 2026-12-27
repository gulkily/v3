(function () {
  "use strict";

  // The welcome's "Become the operator" step (Getting started on the loopback dev server). One
  // click makes or reuses this browser's key, publishes it to this copy, then asks the copy to
  // seed it as the first operator (POST /local/ action=become_operator). Search: first operator.
  const item = document.querySelector("[data-first-operator]");
  if (!item) return;
  const button = item.querySelector("[data-first-operator-claim]");
  const status = item.querySelector("[data-first-operator-status]");
  let pending = false;

  function done(rootUrl) {
    const link = document.createElement("a");
    link.href = rootUrl;
    link.textContent = "You are the operator";
    item.replaceChildren(link);
    item.removeAttribute("data-first-operator");
    item.setAttribute("data-first-operator-done", "");
  }

  function currentIdentityId() {
    const identity = window.__forumBrowserIdentity;
    if (identity && typeof identity.currentAuthorIdentityId === "function") return identity.currentAuthorIdentityId();
    try {
      const fingerprint = (localStorage.getItem("forum_pki_fingerprint") || "").trim().toLowerCase();
      return fingerprint ? "openpgp:" + fingerprint : "";
    } catch (error) {
      return "";
    }
  }

  async function claim() {
    if (!window.ForumBrowserSigning || typeof window.ForumBrowserSigning.ensureActionIdentity !== "function") {
      throw new Error("Browser signing is unavailable. Reload and try again.");
    }
    await window.ForumBrowserSigning.ensureActionIdentity(null, null, { verifyPublishedIdentity: true });
    const identityId = currentIdentityId();
    if (!identityId) throw new Error("No key in this browser. Try again.");
    const response = await fetch("/local/", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded", "X-Requested-With": "ForumImport" },
      body: new URLSearchParams({ action: "become_operator", token: item.getAttribute("data-token") || "", identity_id: identityId }),
    });
    let payload = {};
    try { payload = await response.json(); } catch (error) {}
    if (response.ok && payload.status === "ok") return payload;
    const failure = new Error(payload.error || "Not done. Try again.");
    failure.details = { step: "become operator", status: response.status, key: identityId };
    failure.taken = payload.status === "taken";
    throw failure;
  }

  button.addEventListener("click", async function () {
    if (pending) return;
    pending = true;
    button.disabled = true;
    status.textContent = "Working…";
    if (window.ForumFailureDetails) window.ForumFailureDetails.clear(status);
    try {
      done((await claim()).root_url);
    } catch (error) {
      const failures = window.ForumFailureDetails;
      status.textContent = failures ? failures.message(error, "Not done. Try again.") : (error.message || "Not done. Try again.");
      if (error.taken) {
        button.remove();
        return;
      }
      button.textContent = "Retry";
      if (failures) failures.show(status, error, { terminal: "./v3 approval seed " + (currentIdentityId() || "openpgp:<fingerprint>") });
    } finally {
      pending = false;
      if (button.isConnected) button.disabled = false;
    }
  });
})();
