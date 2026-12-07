(function () {
  "use strict";

  const recentDestinationsStorageKey = "forum_recent_invitation_destinations";
  const maximumRecentDestinations = 8;

  function setFeedback(node, message, kind) {
    node.hidden = !message;
    node.textContent = message;
    node.dataset.status = kind || "ok";
  }

  function randomToken() {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, function (value) { return value.toString(16).padStart(2, "0"); }).join("");
  }

  async function verificationHash(token) {
    // Plain-HTTP pages have no SubtleCrypto; use the shared pure-JS SHA-256 there.
    if (typeof crypto !== "undefined" && crypto.subtle) {
      const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(token));
      return "sha256:" + Array.from(new Uint8Array(digest), function (value) { return value.toString(16).padStart(2, "0"); }).join("");
    }
    const shared = window.ForumPrivateMessageHistoryCrypto;
    if (!shared || typeof shared.digest !== "function") throw new Error("Unable to prepare invitation. Reload this page and try again.");
    return "sha256:" + shared.digest(token);
  }

  // Nothing waits forever: a request still open after 30 s is aborted and
  // fails like a lost connection (a lost finalization is checked, not redone).
  async function post(endpoint, values) {
    const controller = typeof AbortController === "function" ? new AbortController() : null;
    const timer = controller ? setTimeout(function () { controller.abort(); }, 30000) : null;
    try {
      const response = await fetch(endpoint, {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: new URLSearchParams(values).toString(),
        signal: controller ? controller.signal : undefined,
      });
      return await response.json();
    } finally {
      if (timer) clearTimeout(timer);
    }
  }

  async function copyInvitationLink(link) {
    if (!link || !link.value) {
      throw new Error("Generate an invitation before copying it.");
    }

    link.focus();
    link.select();
    if (typeof navigator !== "undefined"
      && navigator.clipboard
      && typeof navigator.clipboard.writeText === "function") {
      await navigator.clipboard.writeText(link.value);
      return;
    }

    if (typeof document.execCommand === "function" && document.execCommand("copy")) {
      return;
    }

    throw new Error("The invite link is selected. Copy it with your browser's copy command.");
  }

  async function ensureInvitationIdentity(root, feedback) {
    const signing = window.ForumBrowserSigning || null;
    if (!signing || typeof signing.ensureActionIdentity !== "function" || typeof signing.signCanonicalRecord !== "function") {
      throw new Error("Browser signing is unavailable.");
    }

    const ready = await signing.ensureActionIdentity(root, feedback, { existingIdentityOnly: true, verifyPublishedIdentity: true });
    if (ready === false) throw new Error("Your saved key is unavailable. Restore it on Account, then return here and try again.");
    const auth = window.PrivateSiteAuth;
    if (!auth || typeof auth.authenticate !== "function") throw new Error("Authentication is unavailable. Reload this page and try again.");
    const authenticated = await auth.authenticate({ force: true, navigate: false, existingIdentityOnly: true });
    if (authenticated.status === "not-configured") throw new Error("Your saved key is unavailable. Restore it on Account, then return here and try again.");
    if (authenticated.status !== "approved") throw new Error("Your current identity is not approved to create invitations. Use Account to restore your approved identity.");
    return { identityId: authenticated.identityId,
      signCanonicalRecord: record => signing.signCanonicalRecord(record, authenticated.identityId) };
  }

  async function prepareSignedInvitation(root, feedback, fields) {
    for (let attempt = 0; attempt < 2; attempt += 1) {
      try {
        const signing = await ensureInvitationIdentity(root, feedback);
        const prepared = await post("/api/prepare_invitation", fields);
        if (!prepared || prepared.status !== "ok") throw new Error(prepared && prepared.error || "Unable to prepare invitation. Try again.");
        const author = (String(prepared.canonical_record || "").match(/^Author-Identity-ID: (.+)$/m) || ["", ""])[1];
        if (!signing.identityId || author !== signing.identityId) {
          const error = new Error("Your browser identity changed. Try again when it has finished changing.");
          error.code = "identity_changed";
          throw error;
        }
        const signature = await signing.signCanonicalRecord(prepared.canonical_record);
        return { prepare_token: prepared.prepare_token, post_id: prepared.post_id, record_path: prepared.record_path,
          author_identity_id: author, canonical_record: prepared.canonical_record, detached_signature: signature };
      } catch (error) {
        if (attempt === 0 && error.code === "identity_changed") continue;
        throw error;
      }
    }
  }

  function invitationFailure(error) {
    const message = error && error.message || "Unable to create invitation. Check your connection and try again.";
    if (message.startsWith("Detached signature verification failed:")) {
      return "The invitation signature could not be verified. Your keys were kept. Retry; if it persists, restore your matching key on Account. (" + message + ")";
    }
    if (/saved.*key|private key|public key/i.test(message) && !/Restore it on Account/.test(message)) {
      return "Your saved keys could not be used. Restore your matching key on Account, then try again.";
    }
    return message;
  }

  // Creates one invitation, or, given `pending` from an earlier unconfirmed
  // attempt, checks that one instead of making another. Returns
  // { token, destination, link }. When finalization can't be confirmed it
  // throws with error.pending set; pass that back as `pending` to check.
  // Shared by the Invite page and Connect your agent.
  async function issueInvitation(root, feedback, options) {
    let step = "invite prepare";
    try {
      return await issueInvitationSteps(root, feedback, options, function (name) { step = name; });
    } catch (error) {
      // Details name the step that failed (CONTRIBUTING: error messages).
      if (error && !error.step) error.step = step;
      throw error;
    }
  }

  async function issueInvitationSteps(root, feedback, options, at) {
    const pending = options && options.pending || null;
    const token = pending ? pending.token : randomToken();
    const destination = pending ? pending.destination : String(options && options.destination || "");
    if (pending) {
      at("invite check");
      let inspected;
      try { inspected = await post("/api/inspect_invitation", { invite_token: token }); }
      catch (error) { throw new Error("Could not check the invitation. Keep this page open and check again when your connection returns."); }
      if (!inspected || inspected.status !== "ok" || inspected.state !== "available") {
        throw new Error("The invitation is not confirmed as available. Keep this page open and check again; another invitation has not been generated.");
      }
    } else {
      const days = options && options.days || 30;
      const maxRedemptions = options && options.maxRedemptions || 1;
      const prepared = await prepareSignedInvitation(root, feedback, Object.assign({
        action: "issue",
        verification_hash: await verificationHash(token),
        expires_at: new Date(Date.now() + days * 86400 * 1000).toISOString().replace(/\.\d{3}Z$/, "Z"),
        destination: destination,
      }, maxRedemptions > 1 ? { max_redemptions: maxRedemptions } : {}));
      let finalized;
      at("invite finalize");
      try {
        finalized = await post("/api/create_prepared_invitation", prepared);
        if (!finalized || !["ok", "error"].includes(finalized.status)) throw new Error("Unrecognized finalization response");
      } catch (error) {
        const uncertain = new Error("Could not confirm whether the invitation was created. Keep this page open and use Check invitation when your connection returns.");
        uncertain.pending = { token: token, destination: destination };
        throw uncertain;
      }
      if (!finalized || finalized.status !== "ok") throw new Error(finalized && finalized.error || "Unable to create invitation.");
    }
    return { token: token, destination: destination, link: window.location.origin + "/lobby/#invite=" + token };
  }

  window.ForumInvitationIssuer = { issue: issueInvitation, failure: invitationFailure };

  function renderInvitationQr(canvas, value) {
    window.ForumQrCanvas.render(canvas, value);
  }

  function validInvitationDestination(value) {
    const destination = String(value || "").trim();
    let decoded;
    try { decoded = decodeURIComponent(destination); } catch (error) { return ""; }
    if (destination === "" || destination.length > 500 || !/^\/(?!\/)/.test(decoded)
      || /[\u0000-\u0020\u007f\\]/.test(destination) || /[\u0000-\u001f\u007f\\]/.test(decoded)) {
      return "";
    }
    return destination;
  }

  function addDestinationOption(list, value) {
    const destination = validInvitationDestination(value);
    if (!list || destination === "") return;
    const options = list.querySelectorAll("[data-destination-value]");
    for (let index = 0; index < options.length; index += 1) {
      if (options[index].dataset.destinationValue === destination) return;
    }
    const option = document.createElement("button");
    option.type = "button";
    option.dataset.destinationValue = destination;
    option.textContent = destination;
    list.appendChild(option);
  }

  function recentInvitationDestinations() {
    try {
      const stored = JSON.parse(window.localStorage.getItem(recentDestinationsStorageKey) || "[]");
      if (!Array.isArray(stored)) return [];
      const destinations = [];
      stored.forEach(function (value) {
        const destination = validInvitationDestination(value);
        if (destination !== "" && destinations.indexOf(destination) === -1) destinations.push(destination);
      });
      return destinations.slice(0, maximumRecentDestinations);
    } catch (error) {
      return [];
    }
  }

  function rememberInvitationDestination(value) {
    const destination = validInvitationDestination(value);
    if (destination === "") return;
    const destinations = [destination].concat(recentInvitationDestinations().filter(function (item) {
      return item !== destination;
    })).slice(0, maximumRecentDestinations);
    try {
      window.localStorage.setItem(recentDestinationsStorageKey, JSON.stringify(destinations));
    } catch (error) {
      // Storage can be unavailable in private browsing contexts.
    }
  }

  document.addEventListener("DOMContentLoaded", function () {
    const root = document.querySelector("[data-invitation-page]");
    const form = root && root.querySelector("[data-invitation-issue-form]");
    if (!form) return;
    const feedback = root.querySelector("[data-role=invitation-feedback]");
    const result = root.querySelector("[data-role=invitation-result]");
    const link = root.querySelector("[data-role=invitation-link]");
    const qrResult = root.querySelector("[data-role=invitation-qr]");
    const qrCanvas = root.querySelector("[data-role=invitation-qr-code]");
    const includeDestination = form.elements.include_destination;
    const destination = form.elements.destination;
    const destinationFields = form.querySelector("[data-role=invitation-destination-fields]");
    const destinationMenu = form.querySelector("[data-role=invitation-destination-menu]");
    const destinationOptions = form.querySelector("[data-role=invitation-destination-options]");
    const copyButton = root.querySelector("[data-action=copy-invitation-link]");
    const newInvitationButton = root.querySelector("[data-action=new-invitation]");
    // Once an invite exists, only what the person being invited needs stays on screen.
    const issuerOnly = [root.querySelector("[data-role=invitation-setup]"), root.querySelector("[data-role=invitation-revoke]")];
    const showIssuerControls = function (visible) {
      issuerOnly.forEach(function (node) { if (node) node.hidden = !visible; });
    };
    // The site's invite settings (inviteMaxRedemptions, inviteDays), set on the page.
    const inviteSettings = root.dataset || {};
    const inviteDays = Number(inviteSettings.inviteDays) || 30;
    const inviteMaxRedemptions = Number(inviteSettings.inviteMaxRedemptions) || 1;
    // Options → People: how many people this link admits (1–1000; the site setting by default).
    const peopleField = form.elements.max_redemptions || null;
    const peopleCount = function () {
      if (!peopleField) return inviteMaxRedemptions;
      const text = String(peopleField.value || "").trim();
      const count = Number(text);
      return /^[0-9]+$/.test(text) && count >= 1 && count <= 1000 ? count : null;
    };
    const introGroup = root.querySelector("[data-invite-intro=group]");
    const introSingle = root.querySelector("[data-invite-intro=single]");
    const introCount = root.querySelector("[data-role=invite-people-count]");
    const peopleCaption = root.querySelector("[data-role=invite-people-caption]");
    const syncPeople = function () {
      const count = peopleCount();
      if (count === null) return;
      if (introGroup) introGroup.hidden = count <= 1;
      if (introSingle) introSingle.hidden = count > 1;
      if (introCount) introCount.textContent = String(count);
    };
    if (peopleField) peopleField.addEventListener("input", syncPeople);
    const qrUnavailable = "Invitation created. QR code unavailable; copy the invitation link instead. It expires in " + (inviteSettings.inviteValidity || inviteDays + " days") + ".";
    const issueButton = form.querySelector('button[type="submit"]');
    let issuing = false;
    let uncertainInvitation = null;
    const issueLabel = issueButton && issueButton.textContent;
    const refreshQr = function () {
      if (issuing || result.hidden || qrResult.hidden || !link.value) return;
      try {
        renderInvitationQr(qrCanvas, link.value);
      } catch (error) {
        qrResult.hidden = true;
        setFeedback(feedback, qrUnavailable, "ok");
      }
    };
    if (window.MutationObserver) {
      new window.MutationObserver(refreshQr).observe(document.documentElement, {
        attributes: true, attributeFilter: ["data-theme", "data-resolved-theme", "data-lcd-palette"]
      });
    }
    // Initial and automatic theme changes can precede stylesheet readiness.
    document.addEventListener("load", function (event) {
      if (event.target.tagName === "LINK" && event.target.rel === "stylesheet") refreshQr();
    }, true);
    const forcedColors = window.matchMedia && window.matchMedia("(forced-colors: active)");
    if (forcedColors && forcedColors.addEventListener) forcedColors.addEventListener("change", refreshQr);
    addDestinationOption(destinationOptions, destination.dataset.sourceDestination);
    recentInvitationDestinations().forEach(function (recentDestination) {
      addDestinationOption(destinationOptions, recentDestination);
    });
    let destinationInitialized = false;
    const syncDestination = function () {
      const isIncluded = includeDestination.checked;
      if (isIncluded && !destinationInitialized) {
        if (!destination.value) destination.value = validInvitationDestination(destination.dataset.sourceDestination);
        destinationInitialized = true;
      }
      destination.disabled = !isIncluded;
      if (destinationFields) destinationFields.hidden = !isIncluded;
      if (!isIncluded && destinationMenu) destinationMenu.open = false;
      includeDestination.setAttribute("aria-expanded", String(isIncluded));
    };
    includeDestination.addEventListener("change", syncDestination);
    syncDestination();
    if (destinationOptions) destinationOptions.addEventListener("click", function (event) {
      const option = event.target && event.target.closest ? event.target.closest("[data-destination-value]") : null;
      if (!option) return;
      destination.value = option.dataset.destinationValue;
      if (destinationMenu) destinationMenu.open = false;
      destination.focus();
    });
    const selectInvitationLink = function () {
      link.select();
    };
    link.addEventListener("focus", selectInvitationLink);
    link.addEventListener("click", selectInvitationLink);
    if (copyButton) copyButton.addEventListener("click", async function () {
      try {
        await copyInvitationLink(link);
        setFeedback(feedback, "Invitation link copied.", "ok");
      } catch (error) {
        setFeedback(feedback, error && error.message || "Unable to copy invitation link.", "error");
      }
    });
    if (newInvitationButton) newInvitationButton.addEventListener("click", function () {
      result.hidden = true;
      link.value = "";
      setFeedback(feedback, "", "ok");
      showIssuerControls(true);
      if (issueButton) issueButton.focus();
    });
    form.addEventListener("submit", async function (event) {
      event.preventDefault();
      if (issuing) return;
      // A pending invite was signed with its own count; a re-check keeps it.
      const maxRedemptions = uncertainInvitation ? uncertainInvitation.maxRedemptions : peopleCount();
      if (maxRedemptions === null) {
        setFeedback(feedback, "Enter a number of people from 1 to 1000 under Options.", "error");
        if (peopleField && peopleField.closest) {
          const options = peopleField.closest("details");
          if (options) options.open = true;
        }
        if (peopleField) peopleField.focus();
        return;
      }
      issuing = true;
      if (issueButton) issueButton.disabled = true;
      result.hidden = true;
      link.value = "";
      if (qrResult) qrResult.hidden = true;
      if (qrCanvas) qrCanvas.width = 0;
      setFeedback(feedback, uncertainInvitation ? "Checking invitation…" : "Creating invitation…", "ok");
      try {
        const issued = await issueInvitation(root, feedback, {
          pending: uncertainInvitation,
          destination: includeDestination.checked ? String(destination.value || "") : "",
          days: inviteDays,
          maxRedemptions: maxRedemptions,
        });
        if (peopleCaption) {
          peopleCaption.textContent = maxRedemptions > 1 ? " · up to " + maxRedemptions + " people" : "";
        }
        const selectedDestination = issued.destination;
        uncertainInvitation = null;
        rememberInvitationDestination(selectedDestination);
        addDestinationOption(destinationOptions, selectedDestination);
        link.value = issued.link;
        result.hidden = false;
        showIssuerControls(false);
        setFeedback(feedback, "", "ok");
        try {
          renderInvitationQr(qrCanvas, link.value);
          qrResult.hidden = false;
        } catch (error) {
          if (qrResult) qrResult.hidden = true;
          setFeedback(feedback, qrUnavailable, "ok");
        }
      } catch (error) {
        if (error && error.pending) uncertainInvitation = Object.assign({ maxRedemptions: maxRedemptions }, error.pending);
        setFeedback(feedback, invitationFailure(error), "error");
      } finally {
        issuing = false;
        if (peopleField) peopleField.disabled = !!uncertainInvitation;
        if (issueButton) {
          issueButton.disabled = false;
          issueButton.textContent = uncertainInvitation ? "Check invitation" : issueLabel;
        }
      }
    });

    const revokeForm = root.querySelector("[data-invitation-revoke-form]");
    let revoking = false;
    if (revokeForm) revokeForm.addEventListener("submit", async function (event) {
      event.preventDefault();
      if (revoking) return;
      revoking = true;
      try {
        const prepared = await prepareSignedInvitation(root, feedback, {
          action: "revoke", invitation_id: String(revokeForm.elements.invitation_id.value || ""),
          verification_hash: String(revokeForm.elements.verification_hash.value || ""),
        });
        let finalized;
        try { finalized = await post("/api/create_prepared_invitation", prepared); }
        catch (error) { throw new Error("Could not confirm revocation. Keep the invitation private and retry revocation when your connection returns."); }
        if (!finalized || finalized.status !== "ok") throw new Error(finalized && finalized.error || "Unable to revoke invitation.");
        setFeedback(feedback, "Invitation revoked.", "ok");
      } catch (error) {
        setFeedback(feedback, invitationFailure(error), "error");
      } finally {
        revoking = false;
      }
    });
  });
})();
