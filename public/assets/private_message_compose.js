(function () {
  "use strict";
  const draftPrefix = "forum_private_message_draft:";
  const attempts = new WeakMap();
  const controls = new WeakMap();

  function storage() {
    try { return window.localStorage; } catch (error) { return null; }
  }
  function token(root, name) {
    const value = String(root && root.dataset && root.dataset[name] || "").trim().toLowerCase();
    if (!/^[a-z0-9][a-z0-9._-]{0,63}$/.test(value)) throw new Error("An approved sender and recipient are required.");
    return value;
  }
  function draftKey(root) {
    return draftPrefix + token(root, "senderUsernameToken") + ":" + token(root, "recipientUsernameToken");
  }
  function senderKey() {
    try { return String(storage().getItem("forum_pki_public_key") || ""); } catch (error) { return ""; }
  }
  function newMessageId() {
    return "private-" + (window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : Date.now().toString(36) + "-" + Math.random().toString(36).slice(2));
  }
  function loadDraft(root) {
    try {
      const local = storage();
      const state = JSON.parse(local.getItem(draftKey(root)) || "null");
      if (state && typeof state.plaintext === "string" && state.senderKey === senderKey()) {
        if (state.attempt && (!/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/.test(state.attempt.messageId) || typeof state.attempt.encryptedEnvelope !== "string"
          || ![undefined, "waiting", "reencrypt"].includes(state.attempt.delivery))) state.attempt = null;
        return state;
      }
      // Legacy drafts have no sender scope. Only adopt when the saved identity agrees.
      if (local.getItem("forum_pki_username") === token(root, "senderUsernameToken")) {
        const legacy = JSON.parse(local.getItem(draftPrefix + token(root, "recipientUsernameToken")) || "null");
        if (legacy && typeof legacy.plaintext === "string") return { plaintext: legacy.plaintext, version: newMessageId(), legacy: true };
      }
    } catch (error) { /* Storage may be unavailable; the live draft remains usable. */ }
    return { plaintext: "", version: newMessageId() };
  }
  function setFeedback(node, message, kind) {
    if (!node) return;
    if (window.ForumFailureDetails) window.ForumFailureDetails.clear(node);
    node.textContent = message;
    node.className = "meta feedback feedback-" + kind;
    node.hidden = false;
  }
  async function ensureIdentity() {
    const identity = window.__forumBrowserIdentity;
    if (!identity || typeof identity.ensureActionIdentity !== "function") throw new Error("Browser identity support is unavailable. Refresh and try again.");
    await identity.ensureActionIdentity(null, null, { verifyPublishedIdentity: true });
  }
  async function submit(root, messageId, plaintext, onPrepared) {
    const initialKey = senderKey();
    await ensureIdentity();
    if (initialKey !== senderKey()) throw new Error("Your identity changed. Restore it before sending.");
    let attempt = attempts.get(root);
    if (!attempt || attempt.messageId !== messageId) {
      const messaging = window.ForumPrivateMessages;
      if (!messaging || !messaging.prepareEnvelope) throw new Error("Private-message encryption is unavailable. Refresh and try again.");
      // A connected local copy saves here, then sends through its source: encrypt for the source's
      // current keys, or with this copy's keys (marked to re-encrypt before sending) if the source is slow or down.
      const relay = window.ForumLocalRelay && window.ForumLocalRelay.connected() ? window.ForumLocalRelay : null;
      let current = null;
      if (relay) current = await relay.keys(token(root, "recipientUsernameToken")).catch(function () { return null; });
      const prepared = await messaging.prepareEnvelope(Object.assign({ plaintext: plaintext,
        senderUsernameToken: token(root, "senderUsernameToken"), recipientUsernameToken: token(root, "recipientUsernameToken") },
        current ? { senderKeys: current.senderKeys, recipientKeys: current.recipientKeys } : {}));
      if (initialKey !== senderKey()) throw new Error("Your identity changed. Restore it before sending.");
      attempt = { messageId: messageId, encryptedEnvelope: prepared.encryptedEnvelope, senderKey: senderKey(), plaintext: plaintext,
        delivery: relay ? (current ? "waiting" : "reencrypt") : undefined };
      attempts.set(root, attempt);
      if (onPrepared) onPrepared(attempt);
    }
    if (attempt.senderKey !== senderKey()) throw new Error("Restore the original sending identity to check this attempt.");
    const response = await window.ForumPrivateMessageAvailability.request("/api/private_messages", {
      method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(Object.assign({ message_id: attempt.messageId, recipient_username_token: token(root, "recipientUsernameToken"), encrypted_envelope: attempt.encryptedEnvelope },
        attempt.delivery ? { delivery: attempt.delivery } : {})),
    });
    const payload = await response.json().catch(function () { return null; });
    if (!response.ok || !payload || payload.status !== "ok") {
      const error = new Error(String(payload && payload.error || "Unable to confirm the private message."));
      // The server answered and refused: the message is not stored, so this is "Not sent", not "Not confirmed".
      error.refused = !response.ok && Boolean(payload && payload.error);
      throw error;
    }
    const message = payload.message;
    if (!message || message.message_id !== attempt.messageId || message.sender_username_token !== token(root, "senderUsernameToken") || message.recipient_username_token !== token(root, "recipientUsernameToken") || !message.created_at || Number.isNaN(new Date(message.created_at).getTime())) {
      throw new Error("The delivery confirmation did not match this attempt.");
    }
    return message;
  }
  function bind(root) {
    if (!root || !root.dataset || root.dataset.privateMessageComposerBound === "1") return false;
    const form = root.querySelector("[data-private-message-form]");
    const field = form && form.querySelector('[name="plaintext"]');
    const button = form && form.querySelector('button[type="submit"]');
    const feedback = root.querySelector('[data-role="private-message-feedback"]');
    const retry = root.querySelector('[data-role="private-message-send-retry"]');
    if (!form || !field) return false;
    root.dataset.privateMessageComposerBound = "1";
    // In a conversation, sending and its recovery are shown on the message itself
    // (see private_message_conversation.js); the composer only reports them.
    const inline = Boolean(root.closest && root.closest('[data-mailbox="conversation"]'));
    function report(type, detail) {
      if (root.dispatchEvent) root.dispatchEvent(new CustomEvent(type, { bubbles: true, detail: detail }));
    }
    const state = loadDraft(root);
    const originalKey = senderKey();
    if (field.value === "") field.value = state.plaintext;
    let version = state.version || newMessageId();
    let pending = state.attempt || null;
    let submitting = false;
    let saved = true;
    if (pending) attempts.set(root, pending);
    function persist() {
      try {
        const local = storage();
        if (!local) throw new Error("Storage unavailable");
        if (field.value === "" && !pending) local.removeItem(draftKey(root));
        // The saved attempt keeps only its ciphertext: the text of a sent message is never stored.
        else local.setItem(draftKey(root), JSON.stringify({ plaintext: field.value, version: version, senderKey: originalKey,
          attempt: pending && Object.assign({}, pending, { plaintext: undefined }) }));
        if (state.legacy) local.removeItem(draftPrefix + token(root, "recipientUsernameToken"));
        saved = true;
      } catch (error) { saved = false; }
      if (!saved) setFeedback(feedback, "Draft recovery is unavailable in this browser. Keep this page open until delivery is confirmed.", "error");
    }
    function recovery() {
      if (retry) { retry.hidden = inline || !pending; retry.disabled = submitting; }
    }
    function grow() {
      if (!field.style) return;
      const height = window.visualViewport ? window.visualViewport.height : window.innerHeight;
      const cap = Math.max(64, Math.min(180, height * .25));
      field.style.height = 'auto';
      field.style.height = Math.min(field.scrollHeight + 2, cap) + 'px';
      field.style.overflowY = field.scrollHeight > cap ? 'auto' : 'hidden';
    }
    field.addEventListener("input", function () { version = newMessageId(); persist(); grow(); });
    let composing = false;
    field.addEventListener('compositionstart', function () { composing = true; });
    field.addEventListener('compositionend', function () { composing = false; });
    field.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' && (event.ctrlKey || event.metaKey) && !event.shiftKey && !event.isComposing && !composing && event.keyCode !== 229) {
        event.preventDefault();
        if (!submitting) form.requestSubmit();
      }
    });
    grow();
    if (window.addEventListener) window.addEventListener('resize', grow);
    if (window.visualViewport) window.visualViewport.addEventListener('resize', grow);
    if (state.legacy) setFeedback(feedback, "An older draft was restored. Check the conversation before sending: its previous delivery cannot be confirmed automatically.", "error");
    if (pending && !inline) setFeedback(feedback, "A previous send is unconfirmed. Check it before sending again.", "error");
    recovery();
    // Say before typing when the recipient can't receive DMs: no key with private access, or keys that only sign.
    if (!pending && !state.legacy && window.ForumPrivateMessages && window.ForumPrivateMessages.receivability) {
      let recipient = "";
      try { recipient = token(root, "recipientUsernameToken"); } catch (error) { recipient = ""; }
      if (recipient) window.ForumPrivateMessages.receivability(recipient).then(function (result) {
        if (!result || result.canReceive !== false || submitting) return;
        const moved = result.renamedTo && result.renamedTo.username_token ? result.renamedTo : null;
        const message = moved
          ? "@" + recipient + " is now @" + moved.username_token + "."
          : result.reason === "signing_only"
          ? "@" + recipient + " can't receive private messages yet: their keys can sign but not decrypt. Ask them to turn private messages on."
          : "@" + recipient + " can't receive private messages yet: none of their keys has private access.";
        const error = new Error(message);
        error.details = { step: "recipient check", recipient: recipient, cause: result.reason, recipient_keys: result.keys, server_said: result.error, renamed_to: moved ? moved.username_token : undefined };
        setFeedback(feedback, message, "error");
        // The new name links to that conversation.
        if (moved && feedback && typeof document !== "undefined" && document.createElement && feedback.appendChild) {
          const link = document.createElement("a");
          link.href = "/messages/conversation/" + encodeURIComponent(moved.username_token);
          link.textContent = "@" + moved.username_token;
          feedback.textContent = "@" + recipient + " is now ";
          feedback.appendChild(link);
          feedback.appendChild(document.createTextNode("."));
        }
        if (window.ForumFailureDetails && feedback) window.ForumFailureDetails.show(feedback, error, {});
      });
    }
    async function send(event, retryOnly) {
      event.preventDefault();
      if (submitting || window.ForumPrivateMessageAvailability.isDisabled()) return;
      if (senderKey() !== originalKey) { setFeedback(feedback, "Your identity changed. Restore it or reload before sending.", "error"); return; }
      if (pending && !retryOnly && pending.snapshotVersion !== version) {
        setFeedback(feedback, "Check the previous send before sending your edited draft.", "error"); return;
      }
      const plaintext = String(field.value || "");
      if (!pending && plaintext.trim() === "") { setFeedback(feedback, "A private message cannot be empty.", "error"); return; }
      const snapshotVersion = pending ? pending.snapshotVersion : version;
      const messageId = pending ? pending.messageId : newMessageId();
      const focusedControl = document.activeElement;
      submitting = true;
      if (button) button.disabled = true;
      recovery();
      persist();
      report("private-message-sending", { messageId: messageId, plaintext: pending ? String(pending.plaintext || "") : plaintext, check: Boolean(pending) });
      if (inline) { if (feedback) feedback.hidden = true; }
      else setFeedback(feedback, pending ? "Checking previous delivery..." : "Encrypting and sending private message...", "ok");
      try {
        const message = await submit(root, messageId, plaintext, function (attempt) {
          pending = Object.assign(attempt, { snapshotVersion: snapshotVersion });
          persist();
          recovery();
        });
        const encryptedEnvelope = pending.encryptedEnvelope;
        pending = null;
        attempts.delete(root);
        if (version === snapshotVersion) { field.value = ""; version = newMessageId(); }
        grow();
        persist();
        if (!inline) setFeedback(feedback, saved ? "Private message sent." : "Private message sent. Your newer draft cannot be saved; keep this page open.", saved ? "ok" : "error");
        else if (!saved) setFeedback(feedback, "Your draft cannot be saved in this browser; keep this page open.", "error");
        const successUrl = String(root.dataset.privateMessageSuccessUrl || "");
        const handled = root.dispatchEvent && !root.dispatchEvent(new CustomEvent('private-message-sent', {
          bubbles: true, cancelable: true, detail: { message: message, encryptedEnvelope: encryptedEnvelope },
        }));
        if (!handled && successUrl && saved && window.location && window.location.assign) window.location.assign(successUrl);
      } catch (error) {
        const reason = error instanceof Error ? error.message : "";
        const details = [];
        if (reason && (!pending || reason !== "Unable to confirm the private message.")) details.push(reason);
        if (pending) {
          details.push(saved
            ? "Delivery is unconfirmed. Check previous send before sending again."
            : "Delivery is unconfirmed; recovery cannot be saved. Keep this page open and check previous send before sending again.");
        } else {
          if (!reason) details.push("Message not sent.");
          if (!saved) details.push("Draft cannot be saved; keep this page open.");
        }
        if (inline) {
          report("private-message-send-failed", { messageId: messageId, plaintext: pending ? String(pending.plaintext || plaintext) : plaintext, unconfirmed: Boolean(pending) && !(error && error.refused),
            reason: reason && reason !== "Unable to confirm the private message." ? reason : "", saved: saved, error: error });
        } else {
          setFeedback(feedback, details.join(" "), "error");
          if (error && error.details && window.ForumFailureDetails) window.ForumFailureDetails.show(feedback, error, { step: "send" });
        }
      } finally {
        submitting = false;
        if (button) button.disabled = false;
        recovery();
        if ((focusedControl === button || focusedControl === retry) && document.activeElement === document.body) {
          const target = focusedControl === retry && !pending ? button : focusedControl;
          if (target && target.focus) target.focus({ preventScroll: true });
        }
      }
    }
    form.addEventListener("submit", function (event) { return send(event, false); });
    if (retry) retry.addEventListener("click", function (event) { return send(event, true); });
    controls.set(root, {
      pending: function () { return pending ? { messageId: pending.messageId, plaintext: String(pending.plaintext || "") } : null; },
      check: function () { if (pending) return send({ preventDefault() {} }, true); },
      resend: function () { if (!submitting) form.requestSubmit(); },
    });
    return true;
  }
  window.ForumPrivateMessageComposer = { bind: bind, submit: submit, controls: function (root) { return controls.get(root) || null; } };
  document.addEventListener("DOMContentLoaded", function () { Array.from(document.querySelectorAll("[data-private-message-composer]")).forEach(bind); });
})();
